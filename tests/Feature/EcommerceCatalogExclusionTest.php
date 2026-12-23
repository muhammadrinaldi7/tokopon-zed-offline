<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\EcommerceFlashSale;
use App\Models\EcommerceFlashSaleItem;
use App\Models\EcommerceProductExclusion;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\EcommerceCatalogExclusionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EcommerceCatalogExclusionTest extends TestCase
{
    use RefreshDatabase;

    private BusinessUnit $syihabBu;

    private BusinessUnit $secondBu;

    private Warehouse $syihabWarehouse;

    private Warehouse $secondWarehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
        EcommerceCatalogExclusionService::clearCache();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $manageCatalog = Permission::firstOrCreate(['name' => 'manage-ecommerce-catalog', 'guard_name' => 'web']);
        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat, $manageCatalog]);

        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'BARU',
            ]
        );

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'is_visible_mobile' => true,
                'mobile_category' => 'SECOND',
            ]
        );

        $this->syihabWarehouse = Warehouse::create([
            'warehouse_id' => 8101,
            'name' => 'Syihab Banjarmasin',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 1,
        ]);

        $this->secondWarehouse = Warehouse::create([
            'warehouse_id' => 8102,
            'name' => 'GSK Banjarmasin',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
            'fulfillment_priority' => 1,
        ]);
    }

    public function test_keyword_rule_excludes_bundling_sku_from_catalog_filters_detail_and_warehouse_counts(): void
    {
        $normal = ProductAccurate::create([
            'accurate_id' => 'ACC-EXCL-01',
            'database_source' => 'syihab',
            'item_no' => 'IPH15-128-BLK',
            'name' => 'IPHONE 15 128GB BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12500000,
            'stock' => 5,
            'has_sn' => true,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $bundling = ProductAccurate::create([
            'accurate_id' => 'ACC-EXCL-02',
            'database_source' => 'syihab',
            'item_no' => 'IPH15-128-BLK-BDL',
            'name' => 'IPHONE 15 128GB BLACK BUNDLING',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12900000,
            'stock' => 5,
            'has_sn' => true,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        WarehouseStock::create([
            'warehouse_id' => $this->syihabWarehouse->id,
            'variant_id' => $normal->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 5,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->syihabWarehouse->id,
            'variant_id' => $bundling->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 5,
        ]);

        EcommerceProductExclusion::create([
            'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
            'match_field' => 'name',
            'keyword' => 'BUNDLING',
            'reason' => 'Duplikat bundling POS',
            'is_active' => true,
        ]);
        EcommerceCatalogExclusionService::clearCache();

        // /products hanya mengembalikan SKU reguler
        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $normal->id);

        // /products/filters menghitung count akurat = 1
        $this->getJson('/api/v1/mobile/products/filters?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('data.categories.0.count', 1)
            ->assertJsonPath('data.brands.0.count', 1);

        // /categories & /brands?with_count=1
        $this->getJson('/api/v1/mobile/products/categories?with_count=1&business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('data.0.count', 1);

        $this->getJson('/api/v1/mobile/products/brands?with_count=1&business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('data.0.count', 1);

        // Detail SKU bundling mengembalikan 404, SKU normal tetap 200
        $this->getJson('/api/v1/mobile/products/' . $bundling->id)->assertNotFound();
        $this->getJson('/api/v1/mobile/products/' . $normal->id)->assertOk();

        // /warehouses?with_product_count=1 ikut mengecualikan bundling
        $this->getJson('/api/v1/mobile/warehouses?with_product_count=1&business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('data.0.product_count', 1);
    }

    public function test_product_rule_and_bu_scoped_keyword_and_second_unit_endpoints(): void
    {
        $visibleSecond = ProductAccurate::create([
            'accurate_id' => 'ACC-SEC-EXCL-01',
            'database_source' => 'second',
            'item_no' => 'IPH13-2ND-128',
            'name' => 'HP 2ND IPHONE 13 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 7500000,
            'stock' => 1,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $hiddenSecond = ProductAccurate::create([
            'accurate_id' => 'ACC-SEC-EXCL-02',
            'database_source' => 'second',
            'item_no' => 'IPH13-2ND-128-BDL',
            'name' => 'HP 2ND IPHONE 13 128GB BUNDLING',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 7900000,
            'stock' => 1,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $visibleSn = ProductSerialNumber::create([
            'item_no' => $visibleSecond->item_no,
            'product_accurate_id' => $visibleSecond->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '352222222222201',
            'status' => 'Available',
            'hpp' => 6500000,
            'sell_price' => 7500000,
        ]);

        $hiddenSn = ProductSerialNumber::create([
            'item_no' => $hiddenSecond->item_no,
            'product_accurate_id' => $hiddenSecond->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '352222222222202',
            'status' => 'Available',
            'hpp' => 6800000,
            'sell_price' => 7900000,
        ]);

        // Kecualikan langsung SKU second ke-2
        EcommerceProductExclusion::create([
            'rule_type' => EcommerceProductExclusion::TYPE_PRODUCT,
            'product_accurate_id' => $hiddenSecond->id,
            'reason' => 'Sembunyikan SKU second duplikat',
            'is_active' => true,
        ]);

        // Rule keyword "13" khusus Syihab -> TIDAK boleh memblokir iPhone 13 di BU GSK Second
        EcommerceProductExclusion::create([
            'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
            'business_unit_id' => $this->syihabBu->id,
            'match_field' => 'name',
            'keyword' => '13',
            'is_active' => true,
        ]);
        EcommerceCatalogExclusionService::clearCache();

        // /second-units hanya mengembalikan unit dari SKU yang tidak dikecualikan
        $this->getJson('/api/v1/mobile/second-units?business_unit_id=' . $this->secondBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.unit_id', $visibleSn->id);

        $this->getJson('/api/v1/mobile/products/' . $hiddenSecond->id . '/serial-numbers')->assertNotFound();
        $this->getJson('/api/v1/mobile/second-units/' . $hiddenSn->id)->assertNotFound();
        $this->getJson('/api/v1/mobile/second-units/' . $visibleSn->id)->assertOk();
    }

    public function test_crm_exclusion_endpoints_invalidate_cache_immediately(): void
    {
        $csUser = User::create([
            'name' => 'Admin Kurasi',
            'email' => 'kurasi.cs@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->syihabBu->id,
        ]);
        $csUser->assignRole('cs');

        $normal = ProductAccurate::create([
            'accurate_id' => 'ACC-CRM-01',
            'database_source' => 'syihab',
            'item_no' => 'SAM-S24-256',
            'name' => 'SAMSUNG S24 256GB',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 11000000,
            'stock' => 3,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $bundling = ProductAccurate::create([
            'accurate_id' => 'ACC-CRM-02',
            'database_source' => 'syihab',
            'item_no' => 'SAM-S24-256-BDL',
            'name' => 'SAMSUNG S24 256GB BUNDLING',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 11500000,
            'stock' => 3,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        foreach ([$normal, $bundling] as $p) {
            WarehouseStock::create([
                'warehouse_id' => $this->syihabWarehouse->id,
                'variant_id' => $p->id,
                'variant_type' => ProductAccurate::class,
                'stock' => 3,
            ]);
        }

        // Awal: 2 produk tampil
        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Render CRM page
        $this->actingAs($csUser)
            ->get(route('crm.products'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Products/Index')
                ->has('exclusions')
                ->has('exclusionStats')
            );

        // Live preview keyword BUNDLING
        $this->actingAs($csUser)
            ->getJson(route('crm.products.exclusions.preview', ['keyword' => 'BUNDLING']))
            ->assertOk()
            ->assertJsonPath('total_matched', 1)
            ->assertJsonPath('samples.0.id', $bundling->id);

        // Simpan keyword rule via CRM -> cache langsung terinvalidasi
        $storeResp = $this->actingAs($csUser)
            ->postJson(route('crm.products.exclusions.store'), [
                'rule_type' => 'keyword',
                'match_field' => 'name',
                'keyword' => 'BUNDLING',
                'reason' => 'Tahan SKU bundling',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $ruleId = (int) $storeResp->json('exclusion.id');

        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        // Nonaktifkan keyword rule -> kembali 2 produk
        $this->actingAs($csUser)
            ->postJson(route('crm.products.exclusions.toggle', $ruleId))
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Sembunyikan 1-klik SKU bundling -> turun ke 1 produk
        $this->actingAs($csUser)
            ->postJson(route('crm.products.toggle-exclusion', $bundling->id))
            ->assertOk()
            ->assertJsonPath('is_excluded', true);

        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        // Tampilkan kembali 1-klik -> kembali 2 produk
        $this->actingAs($csUser)
            ->postJson(route('crm.products.toggle-exclusion', $bundling->id))
            ->assertOk()
            ->assertJsonPath('is_excluded', false);

        $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // Hapus aturan keyword
        $this->actingAs($csUser)
            ->deleteJson(route('crm.products.exclusions.destroy', $ruleId))
            ->assertOk();

        $this->assertDatabaseMissing('ecommerce_product_exclusions', ['id' => $ruleId]);
    }

    public function test_flash_sale_omits_excluded_products(): void
    {
        $normal = ProductAccurate::create([
            'accurate_id' => 'ACC-FS-01',
            'database_source' => 'syihab',
            'item_no' => 'FS-IPH15',
            'name' => 'IPHONE 15 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12000000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $bundling = ProductAccurate::create([
            'accurate_id' => 'ACC-FS-02',
            'database_source' => 'syihab',
            'item_no' => 'FS-IPH15-BDL',
            'name' => 'IPHONE 15 128GB BUNDLING',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 12500000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $flashSale = EcommerceFlashSale::create([
            'title' => 'Promo Akhir Tahun',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $flashSale->id,
            'product_accurate_id' => $normal->id,
            'flash_sale_price' => 11500000,
            'original_price' => 12000000,
            'quota_stock' => 2,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $flashSale->id,
            'product_accurate_id' => $bundling->id,
            'flash_sale_price' => 11900000,
            'original_price' => 12500000,
            'quota_stock' => 2,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        EcommerceProductExclusion::create([
            'rule_type' => EcommerceProductExclusion::TYPE_KEYWORD,
            'match_field' => 'name',
            'keyword' => 'BUNDLING',
            'is_active' => true,
        ]);
        EcommerceCatalogExclusionService::clearCache();

        $this->getJson('/api/v1/mobile/flash-sales?business_unit_id=' . $this->syihabBu->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.product_id', $normal->id);
    }
}
