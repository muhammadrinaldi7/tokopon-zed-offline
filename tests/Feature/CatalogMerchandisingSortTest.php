<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\CatalogMerchandisingHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CatalogMerchandisingSortTest extends TestCase
{
    use RefreshDatabase;

    private BusinessUnit $syihabBu;
    private BusinessUnit $secondBu;
    private Warehouse $syihabWh;
    private Warehouse $secondWh;
    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $perm = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $this->adminUser = User::factory()->create();
        $this->adminUser->assignRole($role);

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

        $this->syihabWh = Warehouse::create([
            'warehouse_id' => 7001,
            'name' => 'Syihab Banjarmasin',
            'business_unit_id' => $this->syihabBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);

        $this->secondWh = Warehouse::create([
            'warehouse_id' => 7002,
            'name' => 'GSK Banjarmasin',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'city' => 'Banjarmasin',
        ]);
    }

    private function seedProduct(array $attrs, int $stock = 5, ?Warehouse $wh = null): ProductAccurate
    {
        $wh ??= $this->syihabWh;
        $product = ProductAccurate::create(array_merge([
            'accurate_id' => 'ACC-' . uniqid(),
            'database_source' => 'syihab',
            'item_no' => 'SKU-' . uniqid(),
            'business_unit_id' => $this->syihabBu->id,
            'stock' => $stock,
            'has_sn' => false,
            'is_addon' => false,
            'is_featured' => false,
        ], $attrs));

        if ($stock > 0 && !$product->has_sn) {
            WarehouseStock::create([
                'warehouse_id' => $wh->id,
                'variant_id' => $product->id,
                'variant_type' => ProductAccurate::class,
                'stock' => $stock,
            ]);
        }

        return $product;
    }

    private function attachFakeMediaRow(ProductAccurate $product, string $fileName): void
    {
        DB::table('media')->insert([
            'model_type' => ProductAccurate::class,
            'model_id' => $product->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'collection_name' => 'cover',
            'name' => pathinfo($fileName, PATHINFO_FILENAME),
            'file_name' => $fileName,
            'mime_type' => 'image/jpeg',
            'disk' => 'public',
            'conversions_disk' => 'public',
            'size' => 1234,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_default_recommended_sort_orders_featured_brand_photo_phone_and_flagship_ahead_of_newer_tecno(): void
    {
        // Urutan pembuatan: APPLE dulu (ID kecil), SAMSUNG, lalu TECNO paling akhir (ID terbesar)
        $appleEntry = $this->seedProduct([
            'name' => 'HP APPLE IPHONE 13 - 128GB - BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 9500000,
        ]);

        $appleNoPhoto = $this->seedProduct([
            'name' => 'HP APPLE IPHONE 17 PRO MAX - 1TB - TITANIUM',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 30000000,
        ]);

        $appleTablet = $this->seedProduct([
            'name' => 'IPAD PRO M4 - 256GB - SILVER',
            'brandName' => 'APPLE',
            'categoryName' => 'TABLET',
            'base_price' => 18000000,
        ]);
        $this->attachFakeMediaRow($appleTablet, 'ipad.jpg');

        $appleFlagship = $this->seedProduct([
            'name' => 'HP APPLE IPHONE 16 PRO MAX - 256GB - DESERT',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 24000000,
        ]);
        $this->attachFakeMediaRow($appleFlagship, 'ip16pm.jpg');

        $samsung = $this->seedProduct([
            'name' => 'HP SAMSUNG S25 ULTRA - 256GB - GRAY',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 21000000,
        ]);

        $tecnoNewest = $this->seedProduct([
            'name' => 'HP TECNO SPARK GO - 64GB - BLUE',
            'brandName' => 'TECNO',
            'categoryName' => 'HANDPHONE',
            'base_price' => 1200000,
        ]);

        // Pin satu unit sebagai Unggulan (misal Xiaomi) -> harus selalu paling atas
        $xiaomiPinned = $this->seedProduct([
            'name' => 'HP XIAOMI 15 ULTRA - 512GB - BLACK',
            'brandName' => 'XIAOMI',
            'categoryName' => 'HANDPHONE',
            'base_price' => 16999000,
            'is_featured' => true,
            'featured_order' => 1,
        ]);

        // Default tanpa query sort -> recommended
        $resp = $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id);
        $resp->assertOk()
            ->assertJsonPath('meta.applied_filters.sort', 'recommended');

        $orderedIds = collect($resp->json('data'))->pluck('id')->all();

        $this->assertSame([
            $xiaomiPinned->id,   // 1. Dipin is_featured
            $appleFlagship->id,  // 2. APPLE + punya foto + HP + flagship
            $appleTablet->id,    // 3. APPLE + punya foto (di atas yg tanpa foto)
            $appleNoPhoto->id,   // 4. APPLE + tanpa foto + HP + harga lebih tinggi
            $appleEntry->id,     // 5. APPLE + tanpa foto + HP + harga lebih rendah
            $samsung->id,        // 6. SAMSUNG
            $tecnoNewest->id,    // 7. TECNO (paling belakang walau baru masuk)
        ], $orderedIds);

        // Pastikan sort=latest eksplisit tetap mengurutkan id DESC (xiaomiPinned terakhir dibuat -> paling atas)
        $latestResp = $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id . '&sort=latest');
        $latestResp->assertOk()
            ->assertJsonPath('meta.applied_filters.sort', 'latest');

        $latestIds = collect($latestResp->json('data'))->pluck('id')->all();
        $this->assertSame($xiaomiPinned->id, $latestIds[0]);
        $this->assertSame($tecnoNewest->id, $latestIds[1]);
        $this->assertSame($samsung->id, $latestIds[2]);
    }

    public function test_saving_brand_priority_updates_config_brands_and_product_order(): void
    {
        $apple = $this->seedProduct([
            'name' => 'HP APPLE IPHONE 15 - 128GB - BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HANDPHONE',
            'base_price' => 14000000,
        ]);
        $oppo = $this->seedProduct([
            'name' => 'HP OPPO RENO 13 - 256GB - BLUE',
            'brandName' => 'OPPO',
            'categoryName' => 'HANDPHONE',
            'base_price' => 6500000,
        ]);
        $samsung = $this->seedProduct([
            'name' => 'HP SAMSUNG A55 - 256GB - NAVY',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HANDPHONE',
            'base_price' => 5999000,
        ]);

        // Simpan prioritas custom: OPPO paling atas
        $this->actingAs($this->adminUser)
            ->post('/crm/settings/business-unit', [
                'business_unit_id' => $this->syihabBu->id,
                'active_categories' => ['HANDPHONE'],
                'active_brands' => ['APPLE', 'OPPO', 'SAMSUNG'],
                'brand_priority' => ['OPPO', 'SAMSUNG', 'APPLE'],
            ])
            ->assertRedirect();

        $this->assertSame(
            ['OPPO', 'SAMSUNG', 'APPLE'],
            array_slice(CatalogMerchandisingHelper::getBrandPriorityForBu($this->syihabBu->id), 0, 3)
        );

        // /config mengembalikan brand_priority.new
        $configResp = $this->getJson('/api/v1/mobile/config');
        $configResp->assertOk();
        $this->assertSame('OPPO', $configResp->json('data.brand_priority.new.0'));
        $this->assertSame('SAMSUNG', $configResp->json('data.brand_priority.new.1'));

        // /products/brands mengikuti urutan prioritas
        $brandsResp = $this->getJson('/api/v1/mobile/products/brands?business_unit_id=' . $this->syihabBu->id);
        $brandsResp->assertOk()
            ->assertJsonPath('data', ['OPPO', 'SAMSUNG', 'APPLE']);

        // /products default sort mengikuti prioritas OPPO -> SAMSUNG -> APPLE
        $productsResp = $this->getJson('/api/v1/mobile/products?business_unit_id=' . $this->syihabBu->id);
        $productsResp->assertOk();
        $this->assertSame(
            [$oppo->id, $samsung->id, $apple->id],
            collect($productsResp->json('data'))->pluck('id')->all()
        );
    }

    public function test_toggle_featured_pins_and_unpins_in_products_and_second_units_api(): void
    {
        $secondApple = ProductAccurate::create([
            'accurate_id' => 'ACC-2ND-APP',
            'database_source' => 'second',
            'item_no' => '2ND-APP-1',
            'name' => 'HP 2ND IPHONE 14 - 128GB - BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 8500000,
            'stock' => 1,
            'has_sn' => true,
            'is_featured' => false,
        ]);

        $secondOppo = ProductAccurate::create([
            'accurate_id' => 'ACC-2ND-OPP',
            'database_source' => 'second',
            'item_no' => '2ND-OPP-1',
            'name' => 'HP 2ND OPPO RENO 12 - 256GB - SILVER',
            'brandName' => 'OPPO',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 4500000,
            'stock' => 1,
            'has_sn' => true,
            'is_featured' => false,
        ]);

        $snApple = ProductSerialNumber::create([
            'serial_number' => '351111111111111',
            'item_no' => $secondApple->item_no,
            'product_accurate_id' => $secondApple->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'status' => 'Available',
            'hpp' => 7000000,
            'sell_price' => 8500000,
        ]);

        $snOppo = ProductSerialNumber::create([
            'serial_number' => '352222222222222',
            'item_no' => $secondOppo->item_no,
            'product_accurate_id' => $secondOppo->id,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'status' => 'Available',
            'hpp' => 3500000,
            'sell_price' => 4500000,
        ]);

        // Awalnya: APPLE di atas OPPO pada /second-units
        $before = $this->getJson('/api/v1/mobile/second-units?business_unit_id=' . $this->secondBu->id);
        $before->assertOk();
        $this->assertSame([$snApple->id, $snOppo->id], collect($before->json('data'))->pluck('unit_id')->all());

        // Pin OPPO via CRM toggle-featured
        $this->actingAs($this->adminUser)
            ->post('/crm/products/' . $secondOppo->id . '/toggle-featured')
            ->assertRedirect();

        $this->assertTrue($secondOppo->fresh()->is_featured);

        // Sekarang OPPO naik paling atas di /second-units dan is_featured = true
        $afterPin = $this->getJson('/api/v1/mobile/second-units?business_unit_id=' . $this->secondBu->id);
        $afterPin->assertOk()
            ->assertJsonPath('data.0.unit_id', $snOppo->id)
            ->assertJsonPath('data.0.is_featured', true)
            ->assertJsonPath('data.1.unit_id', $snApple->id)
            ->assertJsonPath('data.1.is_featured', false);

        // Lepas pin OPPO
        $this->actingAs($this->adminUser)
            ->post('/crm/products/' . $secondOppo->id . '/toggle-featured')
            ->assertRedirect();

        $this->assertFalse($secondOppo->fresh()->is_featured);

        // Kembali APPLE di atas OPPO
        $afterUnpin = $this->getJson('/api/v1/mobile/second-units?business_unit_id=' . $this->secondBu->id);
        $afterUnpin->assertOk();
        $this->assertSame([$snApple->id, $snOppo->id], collect($afterUnpin->json('data'))->pluck('unit_id')->all());
    }
}
