<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\EcommerceFlashSale;
use App\Models\EcommerceFlashSaleItem;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\FlashSalePricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FlashSaleMultiVariantAndSecondTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $syihabBu;
    protected BusinessUnit $secondBu;
    protected Warehouse $syihabWarehouse;
    protected Warehouse $secondWarehouse;
    protected User $admin;
    protected EcommerceFlashSale $syihabSession;
    protected EcommerceFlashSale $secondSession;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $perm = Permission::firstOrCreate([
            'name' => 'manage-flash-sales',
            'guard_name' => 'web',
        ]);
        $role = Role::firstOrCreate(['name' => 'flash_sale_tester', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $this->syihabBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab',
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
            'name' => 'Syihab Pusat',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);

        $this->secondWarehouse = Warehouse::create([
            'warehouse_id' => 8102,
            'name' => 'GSK Banjarmasin',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);

        $this->admin = User::create([
            'name' => 'Admin Flash Sale',
            'email' => 'admin.fs@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->syihabBu->id,
        ]);
        $this->admin->assignRole($role);

        $this->syihabSession = EcommerceFlashSale::create([
            'title' => 'Flash Sale HP Baru',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHours(5),
            'is_active' => true,
        ]);

        $this->secondSession = EcommerceFlashSale::create([
            'title' => 'Flash Sale GSK Second',
            'business_unit_id' => $this->secondBu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHours(5),
            'is_active' => true,
        ]);
    }

    public function test_variant_targets_and_sku_batch_save_multiple_colors_with_shared_batch_key(): void
    {
        $orange = ProductAccurate::create([
            'accurate_id' => 'FS-17PM-ORG-256',
            'database_source' => 'syihab',
            'item_no' => 'IPH17PM-256-ORG',
            'name' => 'HP IPHONE 17 PRO MAX - 256GB - ORANGE',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 24000000,
            'base_cost' => 21500000,
            'stock' => 5,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $silver = ProductAccurate::create([
            'accurate_id' => 'FS-17PM-SLV-256',
            'database_source' => 'syihab',
            'item_no' => 'IPH17PM-256-SLV',
            'name' => 'HP IPHONE 17 PRO MAX - 256GB - SILVER',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 24000000,
            'base_cost' => 21500000,
            'stock' => 4,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        // Memori berbeda (512GB) -> tidak boleh ikut saat filter storage sama
        $silver512 = ProductAccurate::create([
            'accurate_id' => 'FS-17PM-SLV-512',
            'database_source' => 'syihab',
            'item_no' => 'IPH17PM-512-SLV',
            'name' => 'HP IPHONE 17 PRO MAX - 512GB - SILVER',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 28000000,
            'base_cost' => 25000000,
            'stock' => 2,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        foreach ([$orange, $silver, $silver512] as $p) {
            WarehouseStock::create([
                'warehouse_id' => $this->syihabWarehouse->id,
                'variant_id' => $p->id,
                'variant_type' => ProductAccurate::class,
                'stock' => $p->stock,
            ]);
        }

        // Cek endpoint variant-targets mengembalikan warna lain dg memori sama (256GB)
        $targetsResp = $this->actingAs($this->admin)
            ->getJson('/crm/flash-sale/variant-targets?product_id=' . $orange->id);

        $targetsResp->assertStatus(200)
            ->assertJsonPath('storage', '256GB');

        $targetIds = collect($targetsResp->json('targets'))->pluck('id')->all();
        $this->assertContains($silver->id, $targetIds);
        $this->assertNotContains($silver512->id, $targetIds);

        // Simpan batch multi-warna (Orange & Silver) sekaligus
        $batchResp = $this->actingAs($this->admin)
            ->postJson('/crm/flash-sale/items/batch', [
                'flash_sale_id' => $this->syihabSession->id,
                'target_mode' => 'sku_batch',
                'pricing_type' => 'fixed_price',
                'pricing_value' => 22999000,
                'quota_stock' => 3,
                'product_ids' => [$orange->id, $silver->id],
            ]);

        $batchResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('below_hpp_override', false);

        $batchKey = $batchResp->json('batch_group_key');
        $this->assertNotEmpty($batchKey);

        $savedItems = EcommerceFlashSaleItem::where('flash_sale_id', $this->syihabSession->id)->get();
        $this->assertCount(2, $savedItems);
        foreach ($savedItems as $item) {
            $this->assertSame($batchKey, $item->batch_group_key);
            $this->assertEquals(22999000.0, (float) $item->flash_sale_price);
            $this->assertSame(3, (int) $item->quota_stock);
            $this->assertNull($item->product_serial_number_id);
        }
    }

    public function test_second_units_batch_forces_quota_one_and_enforces_hpp_guardrail(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'FS-2ND-IPH14',
            'database_source' => 'second',
            'item_no' => '2ND-IPH14-128',
            'name' => 'HP 2ND IPHONE 14 - 128GB - BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 9500000,
            'stock' => 2,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $unitA = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '359000000001111',
            'status' => 'Available',
            'hpp' => 8600000,
            'sell_price' => 9000000,
        ]);

        $unitB = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '359000000002222',
            'status' => 'Available',
            'hpp' => 8800000,
            'sell_price' => 9600000,
        ]);

        // Cek search-second-units mengembalikan IMEI tersamar (masked)
        $searchResp = $this->actingAs($this->admin)
            ->getJson('/crm/flash-sale/search-second-units?business_unit_id=' . $this->secondBu->id);
        $searchResp->assertStatus(200)
            ->assertJsonCount(2);
        $this->assertStringNotContainsString('359000000001111', json_encode($searchResp->json()));

        // Potongan Rp 600.000: unitA -> 8.400.000 (< HPP 8.600.000!), unitB -> 9.000.000 (>= HPP 8.800.000)
        // Tanpa allow_below_hpp -> ditolak HTTP 422 hpp_warning
        $blockedResp = $this->actingAs($this->admin)
            ->postJson('/crm/flash-sale/items/batch', [
                'flash_sale_id' => $this->secondSession->id,
                'target_mode' => 'second_units',
                'pricing_type' => 'discount_amount',
                'pricing_value' => 600000,
                'quota_stock' => 9, // Harus dipaksa jadi 1 untuk second_units
                'unit_ids' => [$unitA->id, $unitB->id],
                'allow_below_hpp' => false,
            ]);

        $blockedResp->assertStatus(422)
            ->assertJsonPath('code', 'hpp_warning')
            ->assertJsonCount(1, 'below_hpp_items')
            ->assertJsonPath('below_hpp_items.0.id', $unitA->id);

        // Dengan allow_below_hpp = true -> berhasil & quota_stock tetap 1
        $overrideResp = $this->actingAs($this->admin)
            ->postJson('/crm/flash-sale/items/batch', [
                'flash_sale_id' => $this->secondSession->id,
                'target_mode' => 'second_units',
                'pricing_type' => 'discount_amount',
                'pricing_value' => 600000,
                'quota_stock' => 9,
                'unit_ids' => [$unitA->id, $unitB->id],
                'allow_below_hpp' => true,
            ]);

        $overrideResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('below_hpp_override', true);

        $itemA = EcommerceFlashSaleItem::where('product_serial_number_id', $unitA->id)->firstOrFail();
        $itemB = EcommerceFlashSaleItem::where('product_serial_number_id', $unitB->id)->firstOrFail();

        $this->assertEquals(8400000.0, (float) $itemA->flash_sale_price);
        $this->assertSame(1, (int) $itemA->quota_stock);
        $this->assertFalse((bool) $itemA->min_margin_guard);
        $this->assertSame(EcommerceFlashSaleItem::PRICING_DISCOUNT_AMOUNT, $itemA->pricing_type);
        $this->assertEquals(600000.0, (float) $itemA->discount_value);

        $this->assertEquals(9000000.0, (float) $itemB->flash_sale_price);
        $this->assertSame(1, (int) $itemB->quota_stock);
    }

    public function test_pricing_service_priority_and_never_raises_cheaper_unit_price(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'FS-2ND-IPH13',
            'database_source' => 'second',
            'item_no' => '2ND-IPH13-128',
            'name' => 'HP 2ND IPHONE 13 - 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 8000000,
            'stock' => 3,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        // Unit murah (harga 7.200.000) -> SKU fixed_price 7.500.000 tidak boleh menaikkan harganya!
        $cheapUnit = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '358000000001001',
            'status' => 'Available',
            'hpp' => 6500000,
            'sell_price' => 7200000,
        ]);

        // Unit normal (harga 8.000.000) -> kena SKU fixed_price 7.500.000
        $normalUnit = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '358000000001002',
            'status' => 'Available',
            'hpp' => 7000000,
            'sell_price' => 8000000,
        ]);

        // Unit premium (harga 8.500.000) -> punya promo per-IMEI override 7.000.000
        $overrideUnit = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '358000000001003',
            'status' => 'Available',
            'hpp' => 6800000,
            'sell_price' => 8500000,
        ]);

        // SKU-level fixed_price 7.500.000
        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->secondSession->id,
            'product_accurate_id' => $sku->id,
            'product_serial_number_id' => null,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 7500000,
            'original_price' => 8000000,
            'quota_stock' => 5,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        // Per-IMEI override pada overrideUnit: diskon 10% dari 8.500.000 = 7.650.000 (atau fixed 7.000.000)
        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->secondSession->id,
            'product_accurate_id' => $sku->id,
            'product_serial_number_id' => $overrideUnit->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 7000000,
            'original_price' => 8500000,
            'quota_stock' => 1,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        $resolved = app(FlashSalePricingService::class)->resolveForSecondUnits([
            ['unit_id' => $cheapUnit->id, 'product_accurate_id' => $sku->id, 'normal_price' => 7200000],
            ['unit_id' => $normalUnit->id, 'product_accurate_id' => $sku->id, 'normal_price' => 8000000],
            ['unit_id' => $overrideUnit->id, 'product_accurate_id' => $sku->id, 'normal_price' => 8500000],
        ]);

        // Cheap unit tidak mendapat promo fixed_price 7.5jt (tidak boleh naik harga)
        $this->assertArrayNotHasKey($cheapUnit->id, $resolved);

        // Normal unit mendapat promo SKU-level 7.5jt
        $this->assertArrayHasKey($normalUnit->id, $resolved);
        $this->assertFalse($resolved[$normalUnit->id]['is_unit_specific']);
        $this->assertEquals(7500000.0, (float) $resolved[$normalUnit->id]['flash_sale_price']);

        // Override unit mendapat promo per-IMEI 7.0jt (prioritas #1)
        $this->assertArrayHasKey($overrideUnit->id, $resolved);
        $this->assertTrue($resolved[$overrideUnit->id]['is_unit_specific']);
        $this->assertEquals(7000000.0, (float) $resolved[$overrideUnit->id]['flash_sale_price']);
    }

    public function test_mobile_flash_sales_and_second_unit_endpoints_hide_sold_sn_and_expose_promo_fields(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'FS-2ND-IPH15',
            'database_source' => 'second',
            'item_no' => '2ND-IPH15-128',
            'name' => 'HP 2ND IPHONE 15 - 128GB',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 11500000,
            'stock' => 2,
            'has_sn' => true,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $availableUnit = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '357000000009991',
            'status' => 'Available',
            'hpp' => 9800000,
            'sell_price' => 11000000,
        ]);

        $soldUnit = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '357000000009992',
            'status' => 'Sold',
            'hpp' => 9800000,
            'sell_price' => 11200000,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->secondSession->id,
            'product_accurate_id' => $sku->id,
            'product_serial_number_id' => $availableUnit->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_DISCOUNT_PERCENT,
            'discount_value' => 5,
            'flash_sale_price' => 10450000,
            'original_price' => 11000000,
            'quota_stock' => 1,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->secondSession->id,
            'product_accurate_id' => $sku->id,
            'product_serial_number_id' => $soldUnit->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_DISCOUNT_PERCENT,
            'discount_value' => 5,
            'flash_sale_price' => 10640000,
            'original_price' => 11200000,
            'quota_stock' => 1,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        // 1. Mobile Flash Sale API menyembunyikan SN Sold & tidak membocorkan IMEI asli maupun HPP
        $fsResp = $this->getJson('/api/v1/mobile/flash-sales?business_unit_id=' . $this->secondBu->id);
        $fsResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.unit_id', $availableUnit->id)
            ->assertJsonPath('data.items.0.unit_code', 'UNIT-' . $availableUnit->id)
            ->assertJsonPath('data.items.0.is_second_unit', true)
            ->assertJsonPath('data.items.0.pricing_type', 'discount_percent')
            ->assertJsonPath('data.items.0.flash_sale_price', 10450000);

        $rawFsJson = json_encode($fsResp->json());
        $this->assertStringNotContainsString('357000000009991', $rawFsJson);
        $this->assertStringNotContainsString('9800000', $rawFsJson);

        // 2. /api/v1/catalog/second-units mengembalikan field Flash Sale
        $mode2Resp = $this->getJson('/api/v1/catalog/second-units?business_unit_id=' . $this->secondBu->id);
        $mode2Resp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.unit_id', $availableUnit->id)
            ->assertJsonPath('data.0.is_flash_sale', true)
            ->assertJsonPath('data.0.is_unit_specific_flash_sale', true)
            ->assertJsonPath('data.0.flash_sale_price', 10450000)
            ->assertJsonPath('data.0.discount_percent', 5);

        // 3. /api/v1/catalog/products/{id}/units mengembalikan field Flash Sale
        $unitsResp = $this->getJson('/api/v1/catalog/products/' . $sku->id . '/units');
        $unitsResp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.unit_id', $availableUnit->id)
            ->assertJsonPath('data.0.is_flash_sale', true)
            ->assertJsonPath('data.0.flash_sale_price', 10450000)
            ->assertJsonPath('data.0.original_price', 11000000);
    }

    public function test_update_flash_sale_item_supports_pricing_modes_quota_guard_and_hpp_guardrail(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'FS-EDIT-SKU',
            'database_source' => 'syihab',
            'item_no' => 'EDIT-SKU-01',
            'name' => 'HP SAMSUNG A56 - 256GB - BLACK',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 6000000,
            'base_cost' => 5200000,
            'stock' => 10,
            'has_sn' => false,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $skuItem = EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->syihabSession->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 5700000,
            'original_price' => 6000000,
            'quota_stock' => 5,
            'sold_stock' => 3,
            'is_active' => true,
        ]);

        // 1. Update valid (mode potongan nominal + ubah kuota + toggle nonaktif)
        $this->actingAs($this->admin)
            ->putJson("/crm/flash-sale/item/{$skuItem->id}", [
                'pricing_type' => 'discount_amount',
                'pricing_value' => 500000,
                'quota_stock' => 8,
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('item.flash_sale_price', 5500000)
            ->assertJsonPath('item.pricing_type', 'discount_amount')
            ->assertJsonPath('item.discount_value', 500000)
            ->assertJsonPath('item.quota_stock', 8)
            ->assertJsonPath('item.is_active', false);

        // 2. Tolak quota_stock < sold_stock (3)
        $this->actingAs($this->admin)
            ->putJson("/crm/flash-sale/item/{$skuItem->id}", [
                'pricing_type' => 'fixed_price',
                'pricing_value' => 5500000,
                'quota_stock' => 2,
            ])
            ->assertStatus(422);

        // 3. Guardrail HPP: harga 5.000.000 < HPP 5.200.000 -> HTTP 422 hpp_warning
        $this->actingAs($this->admin)
            ->putJson("/crm/flash-sale/item/{$skuItem->id}", [
                'pricing_type' => 'fixed_price',
                'pricing_value' => 5000000,
                'quota_stock' => 8,
                'allow_below_hpp' => false,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'hpp_warning');

        // Override HPP -> berhasil
        $this->actingAs($this->admin)
            ->putJson("/crm/flash-sale/item/{$skuItem->id}", [
                'pricing_type' => 'fixed_price',
                'pricing_value' => 5000000,
                'quota_stock' => 8,
                'is_active' => true,
                'allow_below_hpp' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('item.flash_sale_price', 5000000)
            ->assertJsonPath('item.is_active', true);

        $this->assertFalse((bool) $skuItem->fresh()->min_margin_guard);

        // 4. Unit per-IMEI Second selalu memaksa quota_stock = 1
        $sn = ProductSerialNumber::create([
            'item_no' => $sku->item_no,
            'product_accurate_id' => $sku->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'serial_number' => '351112223334445',
            'status' => 'Available',
            'hpp' => 4500000,
            'sell_price' => 5500000,
        ]);

        $unitItem = EcommerceFlashSaleItem::create([
            'flash_sale_id' => $this->secondSession->id,
            'product_accurate_id' => $sku->id,
            'product_serial_number_id' => $sn->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 5200000,
            'original_price' => 5500000,
            'quota_stock' => 1,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/crm/flash-sale/item/{$unitItem->id}", [
                'pricing_type' => 'discount_percent',
                'pricing_value' => 10,
                'quota_stock' => 9,
                'is_active' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('item.flash_sale_price', 4950000)
            ->assertJsonPath('item.quota_stock', 1);
    }

    public function test_mobile_flash_sales_prioritizes_earliest_end_time_and_positive_seconds_remaining(): void
    {
        $sku = $this->createSku($this->syihabBu, 'IPH15-URGENT', 'iPhone 15 128GB Urgent', 12000000, 10000000);

        $urgentSession = EcommerceFlashSale::create([
            'title' => 'Flash Sale 3 Jam',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHours(2),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $urgentSession->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 11500000,
            'original_price' => 12000000,
            'quota_stock' => 5,
            'sold_stock' => 1,
            'is_active' => true,
        ]);

        $longSession = EcommerceFlashSale::create([
            'title' => 'Promo Mingguan 7 Hari',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subMinutes(5), // start_time lebih baru!
            'end_time' => now()->addDays(7),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $longSession->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 11600000,
            'original_price' => 12000000,
            'quota_stock' => 10,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        $resp = $this->getJson('/api/v1/mobile/flash-sales?business_unit_id=' . $this->syihabBu->id);
        $resp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $urgentSession->id)
            ->assertJsonPath('data.is_ending_soon', true)
            ->assertJsonPath('data.is_rolling_countdown', false);

        $seconds = (int) $resp->json('data.seconds_remaining');
        $this->assertGreaterThan(0, $seconds);
        $this->assertLessThanOrEqual(7200, $seconds);
    }

    public function test_mobile_flash_sales_falls_back_when_earliest_session_is_sold_out(): void
    {
        $sku = $this->createSku($this->syihabBu, 'IPH15-FALLBACK', 'iPhone 15 128GB Fallback', 12000000, 10000000);

        $soldOutUrgent = EcommerceFlashSale::create([
            'title' => 'Sesi Kilat Sold Out',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $soldOutUrgent->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 11000000,
            'original_price' => 12000000,
            'quota_stock' => 3,
            'sold_stock' => 3, // habis terjual
            'is_active' => true,
        ]);

        $nextAvailable = EcommerceFlashSale::create([
            'title' => 'Sesi Tersedia Berikutnya',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subMinutes(10),
            'end_time' => now()->addHours(5),
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $nextAvailable->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 11400000,
            'original_price' => 12000000,
            'quota_stock' => 5,
            'sold_stock' => 0,
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/mobile/flash-sales?business_unit_id=' . $this->syihabBu->id)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $nextAvailable->id)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_mobile_flash_sales_supports_rolling_countdown_cycle(): void
    {
        $sku = $this->createSku($this->syihabBu, 'IPH15-ROLLING', 'iPhone 15 128GB Rolling', 12000000, 10000000);

        $rollingSession = EcommerceFlashSale::create([
            'title' => 'Promo 7 Hari Rolling 3 Jam',
            'business_unit_id' => $this->syihabBu->id,
            'start_time' => now()->subHours(4),
            'end_time' => now()->addDays(7),
            'countdown_cycle_hours' => 3,
            'is_active' => true,
        ]);

        EcommerceFlashSaleItem::create([
            'flash_sale_id' => $rollingSession->id,
            'product_accurate_id' => $sku->id,
            'pricing_type' => EcommerceFlashSaleItem::PRICING_FIXED,
            'flash_sale_price' => 11300000,
            'original_price' => 12000000,
            'quota_stock' => 8,
            'sold_stock' => 6,
            'is_active' => true,
        ]);

        $resp = $this->getJson('/api/v1/mobile/flash-sales?business_unit_id=' . $this->syihabBu->id);
        $resp->assertStatus(200)
            ->assertJsonPath('data.id', $rollingSession->id)
            ->assertJsonPath('data.is_rolling_countdown', true)
            ->assertJsonPath('data.countdown_cycle_hours', 3)
            ->assertJsonPath('data.is_ending_soon', true)
            ->assertJsonPath('data.items.0.is_almost_sold_out', true);

        $this->assertNotSame($resp->json('data.end_time'), $resp->json('data.real_end_time'));
        $seconds = (int) $resp->json('data.seconds_remaining');
        $this->assertGreaterThan(0, $seconds);
        $this->assertLessThanOrEqual(10800, $seconds);
    }
}
