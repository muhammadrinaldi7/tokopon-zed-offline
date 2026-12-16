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
}
