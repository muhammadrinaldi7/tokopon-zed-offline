<?php

namespace Tests\Feature;

use App\Exports\CatalogMissingPhotoExport;
use App\Models\BusinessUnit;
use App\Models\EcommerceProductExclusion;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductMissingPhotoExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected BusinessUnit $bu;
    protected Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($permChat);

        $this->bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->warehouse = Warehouse::create([
            'warehouse_id' => 9401,
            'business_unit_id' => $this->bu->id,
            'name' => 'Syihab Banjarbaru',
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->adminUser = User::create([
            'name' => 'Admin Export Test',
            'email' => 'admin.export@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->bu->id,
        ]);
        $this->adminUser->assignRole($role);
    }

    public function test_export_missing_photos_only_includes_visible_in_stock_products_without_effective_media(): void
    {
        EcommerceCatalogExclusionService::clearCache();

        // 1. Produk tampil, stok ready, tanpa foto -> HARUS MASUK export
        $missingPhoto = ProductAccurate::create([
            'accurate_id' => 'ACC-EXP-1',
            'database_source' => 'syihab',
            'item_no' => 'SKU-MISS-01',
            'name' => 'IPHONE 16 PRO 256GB BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'proyek' => 'RESMI',
            'base_price' => 19500000,
            'stock' => 3,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->bu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $missingPhoto->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 3,
        ]);

        // 2. Sumber foto + produk meminjam foto (shared media) -> TIDAK BOLEH MASUK export
        $mediaOwner = ProductAccurate::create([
            'accurate_id' => 'ACC-EXP-2',
            'database_source' => 'syihab',
            'item_no' => 'SKU-OWNER-01',
            'name' => 'IPHONE 15 PRO 128GB SILVER',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 15500000,
            'stock' => 2,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->bu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $mediaOwner->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);
        Media::create([
            'model_type' => ProductAccurate::class,
            'model_id' => $mediaOwner->id,
            'uuid' => (string) Str::uuid(),
            'collection_name' => 'cover',
            'name' => 'cover',
            'file_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 1024,
            'manipulations' => [],
            'custom_properties' => [],
            'generated_conversions' => [],
            'responsive_images' => [],
        ]);

        $borrowedMedia = ProductAccurate::create([
            'accurate_id' => 'ACC-EXP-3',
            'database_source' => 'syihab',
            'item_no' => 'SKU-BORROW-01',
            'name' => 'IPHONE 15 PRO 256GB SILVER',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 17500000,
            'stock' => 1,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->bu->id,
            'media_source_product_id' => $mediaOwner->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $borrowedMedia->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 1,
        ]);

        // 3. Produk dikecualikan dari katalog, tanpa foto -> TIDAK BOLEH MASUK export
        $excluded = ProductAccurate::create([
            'accurate_id' => 'ACC-EXP-4',
            'database_source' => 'syihab',
            'item_no' => 'SKU-EXCL-01',
            'name' => 'UNIT DEMO TIDAK DIJUAL',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 10000000,
            'stock' => 2,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->bu->id,
        ]);
        WarehouseStock::create([
            'warehouse_id' => $this->warehouse->id,
            'variant_id' => $excluded->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);
        EcommerceProductExclusion::create([
            'type' => 'sku',
            'product_accurate_id' => $excluded->id,
            'is_active' => true,
            'reason' => 'Unit demo',
        ]);
        EcommerceCatalogExclusionService::clearCache();

        // 4. Produk stok kosong, tanpa foto -> TIDAK BOLEH MASUK export
        ProductAccurate::create([
            'accurate_id' => 'ACC-EXP-5',
            'database_source' => 'syihab',
            'item_no' => 'SKU-OOS-01',
            'name' => 'IPHONE KOSONG STOK',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'base_price' => 12000000,
            'stock' => 0,
            'has_sn' => false,
            'is_addon' => false,
            'business_unit_id' => $this->bu->id,
        ]);

        $capturedFilename = null;
        $capturedExport = null;
        Excel::shouldReceive('download')
            ->once()
            ->withArgs(function ($export, $filename) use (&$capturedExport, &$capturedFilename) {
                $capturedExport = $export;
                $capturedFilename = $filename;
                return $export instanceof CatalogMissingPhotoExport && is_string($filename);
            })
            ->andReturn(response('xlsx-content', 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]));

        $response = $this->actingAs($this->adminUser)
            ->get('/crm/products/export-missing-photos');

        $response->assertStatus(200);
        $this->assertMatchesRegularExpression('/^katalog_produk_tanpa_gambar_\d{8}_\d{6}\.xlsx$/', (string) $capturedFilename);
        $this->assertInstanceOf(CatalogMissingPhotoExport::class, $capturedExport);
        $this->assertSame('Produk Tanpa Gambar', $capturedExport->title());
        $this->assertCount(12, $capturedExport->headings());

        $rows = $capturedExport->array();
        $this->assertCount(1, $rows);
        $this->assertSame($missingPhoto->id, $rows[0][1]);
        $this->assertSame('SKU-MISS-01', $rows[0][2]);
        $this->assertSame('IPHONE 16 PRO 256GB BLACK', $rows[0][4]);
        $this->assertSame(19500000, $rows[0][8]);
        $this->assertSame(3, $rows[0][9]);
        $this->assertSame('Belum Ada Gambar', $rows[0][11]);
    }

    public function test_multi_select_category_and_brand_filters_work_for_index_and_export(): void
    {
        $createStocked = function (string $sku, string $name, string $category, string $brand) {
            $prod = ProductAccurate::create([
                'accurate_id' => 'ACC-' . $sku,
                'database_source' => 'syihab',
                'item_no' => $sku,
                'name' => $name,
                'brandName' => $brand,
                'categoryName' => $category,
                'base_price' => 5000000,
                'stock' => 2,
                'has_sn' => false,
                'is_addon' => false,
                'business_unit_id' => $this->bu->id,
            ]);
            WarehouseStock::create([
                'warehouse_id' => $this->warehouse->id,
                'variant_id' => $prod->id,
                'variant_type' => ProductAccurate::class,
                'stock' => 2,
            ]);
            return $prod;
        };

        $matchApple = $createStocked('MS-1', 'IPHONE 15', 'SMARTPHONE', 'APPLE');
        $matchSamsung = $createStocked('MS-2', 'GALAXY TAB S9', 'TABLET', 'SAMSUNG');
        $wrongBrand = $createStocked('MS-3', 'OPPO RENO 11', 'SMARTPHONE', 'OPPO');
        $wrongCategory = $createStocked('MS-4', 'APPLE AIRPODS', 'ACCESSORIES', 'APPLE');

        // 1. Index dengan query array categories[] dan brands[]
        $indexResp = $this->actingAs($this->adminUser)
            ->get('/crm/products?categories[]=SMARTPHONE&categories[]=TABLET&brands[]=APPLE&brands[]=SAMSUNG');

        $indexResp->assertStatus(200);
        $props = $indexResp->original->getData()['page']['props'];
        $returnedIds = collect($props['products']['data'])->pluck('id')->all();

        $this->assertContains($matchApple->id, $returnedIds);
        $this->assertContains($matchSamsung->id, $returnedIds);
        $this->assertNotContains($wrongBrand->id, $returnedIds);
        $this->assertNotContains($wrongCategory->id, $returnedIds);
        $this->assertSame(['SMARTPHONE', 'TABLET'], $props['filters']['categories']);
        $this->assertSame(['APPLE', 'SAMSUNG'], $props['filters']['brands']);

        // 2. Export dengan query CSV categories & brands
        $capturedExport = null;
        Excel::shouldReceive('download')
            ->once()
            ->withArgs(function ($export) use (&$capturedExport) {
                $capturedExport = $export;
                return $export instanceof CatalogMissingPhotoExport;
            })
            ->andReturn(response('xlsx-content', 200));

        $exportResp = $this->actingAs($this->adminUser)
            ->get('/crm/products/export-missing-photos?categories=SMARTPHONE,TABLET&brands=APPLE,SAMSUNG');

        $exportResp->assertStatus(200);
        $exportedIds = collect($capturedExport->array())->pluck(1)->all();

        $this->assertEqualsCanonicalizing([$matchApple->id, $matchSamsung->id], $exportedIds);
    }

    public function test_visible_tab_and_export_respect_bu_active_categories_and_brands_settings(): void
    {
        $settingService = app(SettingService::class);
        $settingService->set("ecommerce_active_categories_{$this->bu->id}", ['SMARTPHONE'], 'json');
        $settingService->set("ecommerce_active_brands_{$this->bu->id}", ['APPLE'], 'json');

        $createStocked = function (string $sku, string $name, string $category, string $brand) {
            $prod = ProductAccurate::create([
                'accurate_id' => 'ACC-' . $sku,
                'database_source' => 'syihab',
                'item_no' => $sku,
                'name' => $name,
                'brandName' => $brand,
                'categoryName' => $category,
                'base_price' => 5000000,
                'stock' => 2,
                'has_sn' => false,
                'is_addon' => false,
                'business_unit_id' => $this->bu->id,
            ]);
            WarehouseStock::create([
                'warehouse_id' => $this->warehouse->id,
                'variant_id' => $prod->id,
                'variant_type' => ProductAccurate::class,
                'stock' => 2,
            ]);
            return $prod;
        };

        $curatedProduct = $createStocked('CUR-1', 'IPHONE 15 PRO', 'SMARTPHONE', 'APPLE');
        $aksesorisProduct = $createStocked('CUR-2', 'CHARGER 20W', 'AKSESORIS', 'APPLE');
        $otherBrandProduct = $createStocked('CUR-3', 'OPPO RENO 12', 'SMARTPHONE', 'OPPO');

        // Tab "Tayang" hanya menampilkan SMARTPHONE + APPLE sesuai settingan BU
        $visibleResp = $this->actingAs($this->adminUser)
            ->get('/crm/products?visibility=visible');
        $visibleResp->assertStatus(200);
        $visibleProps = $visibleResp->original->getData()['page']['props'];
        $visibleIds = collect($visibleProps['products']['data'])->pluck('id')->all();

        $this->assertSame([$curatedProduct->id], $visibleIds);
        $this->assertSame(['SMARTPHONE'], $visibleProps['categories']);
        $this->assertSame(['APPLE'], $visibleProps['brands']);

        // Tab "Semua" tetap menampilkan aksesoris & brand lain
        $allResp = $this->actingAs($this->adminUser)
            ->get('/crm/products?visibility=all');
        $allResp->assertStatus(200);
        $allIds = collect($allResp->original->getData()['page']['props']['products']['data'])->pluck('id')->all();
        $this->assertContains($curatedProduct->id, $allIds);
        $this->assertContains($aksesorisProduct->id, $allIds);
        $this->assertContains($otherBrandProduct->id, $allIds);

        // Export Tanpa Gambar juga mengikuti kurasi tayang BU
        $capturedExport = null;
        Excel::shouldReceive('download')
            ->once()
            ->withArgs(function ($export) use (&$capturedExport) {
                $capturedExport = $export;
                return $export instanceof CatalogMissingPhotoExport;
            })
            ->andReturn(response('xlsx-content', 200));

        $exportResp = $this->actingAs($this->adminUser)
            ->get('/crm/products/export-missing-photos');
        $exportResp->assertStatus(200);
        $exportedIds = collect($capturedExport->array())->pluck(1)->all();
        $this->assertSame([$curatedProduct->id], $exportedIds);
    }
}
