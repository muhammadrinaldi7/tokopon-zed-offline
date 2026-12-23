<?php

namespace Tests\Feature;

use App\Livewire\Zoffline\Ecommerce\ProductCuration;
use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\ProductSerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductSpecificationsTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $retailBu;
    protected BusinessUnit $secondBu;
    protected Warehouse $retailWh;
    protected Warehouse $secondWh;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->retailBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'mobile_category' => 'RETAIL',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'mobile_category' => 'SECOND',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->retailWh = Warehouse::create([
            'warehouse_id' => 9201,
            'name' => 'Syihab Veteran',
            'business_unit_id' => $this->retailBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->secondWh = Warehouse::create([
            'warehouse_id' => 9202,
            'name' => 'GSK Veteran',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->adminUser = User::create([
            'name' => 'Admin Kurasi Test',
            'email' => 'kurasi.test@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->retailBu->id,
        ]);
    }

    public function test_admin_can_manage_specifications_and_copy_to_variant_skus_and_expose_via_api(): void
    {
        $skuBlack = ProductAccurate::create([
            'accurate_id' => 'ACC-SPEC-1',
            'database_source' => 'syihab',
            'item_no' => 'IP15-128-BLK',
            'name' => 'IPHONE 15 128GB BLACK RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 12499000,
            'stock' => 3,
            'has_sn' => false,
        ]);

        $skuPink = ProductAccurate::create([
            'accurate_id' => 'ACC-SPEC-2',
            'database_source' => 'syihab',
            'item_no' => 'IP15-128-PNK',
            'name' => 'IPHONE 15 128GB PINK RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 12499000,
            'stock' => 2,
            'has_sn' => false,
        ]);

        // Second SKU dengan base_price = 0 tapi punya unit ber-sell_price > 0 harus tetap muncul dan bisa disalin
        $skuSecondBlue = ProductAccurate::create([
            'accurate_id' => 'ACC-SPEC-3',
            'database_source' => 'second',
            'item_no' => 'SEC-IP15-256-BLU',
            'name' => 'HP 2ND IPHONE 15 256GB BLUE RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $this->secondBu->id,
            'base_price' => 0,
            'has_sn' => true,
        ]);

        $secondUnit = ProductSerialNumber::create([
            'product_accurate_id' => $skuSecondBlue->id,
            'item_no' => $skuSecondBlue->item_no,
            'business_unit_id' => $this->secondBu->id,
            'warehouse_id' => $this->secondWh->id,
            'serial_number' => '351234567890111',
            'status' => 'Available',
            'sell_price' => 10900000,
        ]);

        WarehouseStock::create([
            'variant_id' => $skuBlack->id,
            'variant_type' => ProductAccurate::class,
            'warehouse_id' => $this->retailWh->id,
            'stock' => 3,
        ]);

        // 1. Buka ProductCuration, isi spec via preset, lalu simpan & salin ke skuPink + skuSecondBlue
        $component = Livewire::actingAs($this->adminUser)
            ->test(ProductCuration::class)
            ->call('openSpecModal', $skuBlack->id)
            ->assertSet('showSpecModal', true)
            ->call('applySpecPreset', 'smartphone');

        $variantTargets = collect($component->get('variantTargetOptions'))->pluck('id')->all();
        $this->assertContains($skuPink->id, $variantTargets);
        $this->assertContains($skuSecondBlue->id, $variantTargets);

        $component
            ->set('editDescription', 'iPhone 15 dengan Dynamic Island dan port USB-C.')
            ->set('specRows', [
                ['key' => 'Layar', 'value' => '6.1 inci Super Retina XDR OLED'],
                ['key' => 'Chipset / Prosesor', 'value' => 'Apple A16 Bionic'],
                ['key' => 'Kamera Belakang', 'value' => '48MP + 12MP Ultra Wide'],
            ])
            ->set('selectedTargetIds', [$skuPink->id, $skuSecondBlue->id])
            ->set('alsoCopyDescription', true)
            ->call('saveSpecifications')
            ->assertSet('showSpecModal', false);

        // Pastikan ketiga SKU (utama + 2 varian target) tersimpan
        foreach ([$skuBlack, $skuPink, $skuSecondBlue] as $sku) {
            $fresh = $sku->fresh();
            $this->assertSame('iPhone 15 dengan Dynamic Island dan port USB-C.', $fresh->description);
            $this->assertSame([
                'Layar' => '6.1 inci Super Retina XDR OLED',
                'Chipset / Prosesor' => 'Apple A16 Bionic',
                'Kamera Belakang' => '48MP + 12MP Ultra Wide',
            ], $fresh->specifications);
        }

        // 2. Pastikan SKU lain bisa menyalin spesifikasi DARI skuBlack via copySpecsFromSource
        $otherSku = ProductAccurate::create([
            'accurate_id' => 'ACC-SPEC-4',
            'database_source' => 'syihab',
            'item_no' => 'IP15-512-BLK',
            'name' => 'IPHONE 15 512GB BLACK',
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 15499000,
        ]);

        Livewire::actingAs($this->adminUser)
            ->test(ProductCuration::class)
            ->call('openSpecModal', $otherSku->id)
            ->call('copySpecsFromSource', $skuBlack->id)
            ->call('saveSpecifications');

        $this->assertSame('Apple A16 Bionic', $otherSku->fresh()->specifications['Chipset / Prosesor']);

        // 3. Cek API Detail Produk (show & showSecondUnit) mengeluarkan description, specifications, dan specification_items
        $showResp = $this->getJson("/api/v1/catalog/products/{$skuPink->id}");
        $showResp->assertStatus(200)
            ->assertJsonPath('data.description', 'iPhone 15 dengan Dynamic Island dan port USB-C.')
            ->assertJsonPath('data.specifications.Chipset / Prosesor', 'Apple A16 Bionic')
            ->assertJsonCount(3, 'data.specification_items')
            ->assertJsonPath('data.specification_items.0.key', 'Layar');

        $unitResp = $this->getJson("/api/v1/catalog/second-units/{$secondUnit->id}");
        $unitResp->assertStatus(200)
            ->assertJsonPath('data.description', 'iPhone 15 dengan Dynamic Island dan port USB-C.')
            ->assertJsonPath('data.specifications.Kamera Belakang', '48MP + 12MP Ultra Wide')
            ->assertJsonCount(3, 'data.specification_items');
    }

    public function test_crm_inertia_products_can_save_and_copy_specifications_and_filter(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $perm = Permission::firstOrCreate(['name' => 'manage-ecommerce-catalog', 'guard_name' => 'web']);
        $this->adminUser->givePermissionTo($perm);

        $skuBlack = ProductAccurate::create([
            'accurate_id' => 'ACC-CRM-1',
            'database_source' => 'syihab',
            'item_no' => 'CRM-S24-BLK',
            'name' => 'SAMSUNG S24 ULTRA 256GB TITANIUM BLACK RESMI',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 18999000,
            'has_sn' => false,
        ]);

        $skuGray = ProductAccurate::create([
            'accurate_id' => 'ACC-CRM-2',
            'database_source' => 'syihab',
            'item_no' => 'CRM-S24-GRY',
            'name' => 'SAMSUNG S24 ULTRA 512GB TITANIUM GRAY RESMI',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 20999000,
            'has_sn' => false,
        ]);

        WarehouseStock::create([
            'variant_id' => $skuBlack->id,
            'variant_type' => ProductAccurate::class,
            'warehouse_id' => $this->retailWh->id,
            'stock' => 2,
        ]);

        WarehouseStock::create([
            'variant_id' => $skuGray->id,
            'variant_type' => ProductAccurate::class,
            'warehouse_id' => $this->retailWh->id,
            'stock' => 1,
        ]);

        // 1. Buka halaman CRM /crm/products dan pastikan Inertia page & specPresets dikirim
        $indexResp = $this->actingAs($this->adminUser)->get('/crm/products');
        $indexResp->assertStatus(200);

        // 2. Endpoint JSON target varian sejenis otomatis mendeteksi S24 Ultra 512GB Gray
        $targetsResp = $this->actingAs($this->adminUser)
            ->getJson("/crm/products/{$skuBlack->id}/spec-targets?auto=1");
        $targetsResp->assertStatus(200)
            ->assertJsonFragment(['id' => $skuGray->id, 'has_specs' => false]);

        // 3. Simpan spesifikasi pada skuBlack dan salin sekaligus ke skuGray
        $saveResp = $this->actingAs($this->adminUser)
            ->postJson("/crm/products/{$skuBlack->id}/specifications", [
                'description' => 'Flagship Galaxy AI dengan S-Pen terintegrasi.',
                'rows' => [
                    ['key' => 'Layar', 'value' => '6.8" Dynamic AMOLED 2X 120Hz'],
                    ['key' => 'Chipset / Prosesor', 'value' => 'Snapdragon 8 Gen 3'],
                ],
                'target_ids' => [$skuGray->id],
                'also_copy_description' => true,
            ]);

        $saveResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('copied_count', 1)
            ->assertJsonPath('specifications.Layar', '6.8" Dynamic AMOLED 2X 120Hz');

        $this->assertSame('Snapdragon 8 Gen 3', $skuBlack->fresh()->specifications['Chipset / Prosesor']);
        $this->assertSame('Snapdragon 8 Gen 3', $skuGray->fresh()->specifications['Chipset / Prosesor']);
        $this->assertSame('Flagship Galaxy AI dengan S-Pen terintegrasi.', $skuGray->fresh()->description);

        // 4. Endpoint JSON spec-sources memunculkan skuBlack sebagai sumber salinan
        $sourcesResp = $this->actingAs($this->adminUser)
            ->getJson("/crm/products/spec-sources?search=S24&exclude_id={$skuGray->id}");
        $sourcesResp->assertStatus(200)
            ->assertJsonFragment(['id' => $skuBlack->id, 'spec_count' => 2]);

        // 5. Validasi error 422 jika salah satu key/value kosong
        $invalidResp = $this->actingAs($this->adminUser)
            ->postJson("/crm/products/{$skuBlack->id}/specifications", [
                'rows' => [
                    ['key' => 'Baterai', 'value' => ''],
                ],
            ]);
        $invalidResp->assertStatus(422);
    }
}
