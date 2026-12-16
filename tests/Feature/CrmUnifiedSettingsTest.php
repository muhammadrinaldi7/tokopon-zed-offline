<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrmUnifiedSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected BusinessUnit $secondBu;

    protected function setUp(): void
    {
        parent::setUp();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->givePermissionTo($permChat);

        $this->secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->adminUser = User::create([
            'name' => 'Admin CRM Test',
            'email' => 'admin.crm@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
        ]);
        $this->adminUser->assignRole($role);
    }

    public function test_zoffline_ecommerce_settings_redirects_to_crm_settings(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->get('/zoffline/ecommerce/settings?tab=curation');

        $response->assertRedirect(route('crm.settings', ['tab' => 'curation']));
    }

    public function test_crm_settings_saves_minimum_stock_threshold_and_syncs_active_brands_for_catalog_api(): void
    {
        $wh = Warehouse::create([
            'warehouse_id' => 9101,
            'name' => 'GSK Online Store',
            'business_unit_id' => $this->secondBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        // Simpan pengaturan global (termasuk minimum_stock_threshold) dari /crm/settings/global
        $globalResp = $this->actingAs($this->adminUser)
            ->post('/crm/settings/global', [
                'cs_phone' => '081234567890',
                'dynamic_shipping' => false,
                'instant_payment' => false,
                'ecommerce_second_display_mode' => 'per_imei',
                'minimum_stock_threshold' => 3,
            ]);

        $globalResp->assertRedirect();

        $settingService = app(SettingService::class);
        $this->assertSame(3, (int) $settingService->get('minimum_stock_threshold'));

        // Simpan kurasi brand (APPLE + SAMSUNG) via /crm/settings/business-unit
        $buResp = $this->actingAs($this->adminUser)
            ->post('/crm/settings/business-unit', [
                'business_unit_id' => $this->secondBu->id,
                'online_warehouse_id' => $wh->id,
                'default_branch_name' => 'Banjarbaru',
                'active_categories' => ['HP SECOND'],
                'active_brands' => ['APPLE', 'SAMSUNG'],
            ]);

        $buResp->assertRedirect();

        // Pastikan terbaca ke kedua key (ecommerce_active_brands_* yang dipakai ProductController dan key legacy)
        $this->assertSame(['APPLE', 'SAMSUNG'], $settingService->get("ecommerce_active_brands_{$this->secondBu->id}"));
        $this->assertSame(['APPLE', 'SAMSUNG'], $settingService->get("ecommerce_brands_{$this->secondBu->id}"));
        $this->assertSame(['HP SECOND'], $settingService->get("ecommerce_active_categories_{$this->secondBu->id}"));

        // Pastikan endpoint /api/v1/catalog/brands memunculkan APPLE & SAMSUNG untuk produk non-second atau unit ber-harga
        ProductAccurate::create([
            'accurate_id' => 'ACC-TEST-SAM-1',
            'database_source' => 'second',
            'item_no' => 'SAM-S24-2ND',
            'name' => 'HP 2ND SAMSUNG S24 256GB',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HP SECOND',
            'base_price' => 9500000,
            'stock' => 1,
            'has_sn' => false,
            'business_unit_id' => $this->secondBu->id,
        ]);

        // Gunakan BU non-second reguler atau cek helper ProductController via catalog API dengan produk reguler di second
        // Buat produk non-SN di warehouse online agar langsung lolos ATP stock
        $whStockProduct = ProductAccurate::create([
            'accurate_id' => 'ACC-TEST-APL-1',
            'database_source' => 'second',
            'item_no' => 'APL-CASE-01',
            'name' => 'APPLE WATCH CASE',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'base_price' => 250000,
            'stock' => 2,
            'has_sn' => false,
            'business_unit_id' => $this->secondBu->id,
        ]);

        \App\Models\WarehouseStock::create([
            'warehouse_id' => $wh->id,
            'variant_id' => $whStockProduct->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 2,
        ]);

        $samProduct = ProductAccurate::where('item_no', 'SAM-S24-2ND')->firstOrFail();
        \App\Models\WarehouseStock::create([
            'warehouse_id' => $wh->id,
            'variant_id' => $samProduct->id,
            'variant_type' => ProductAccurate::class,
            'stock' => 1,
        ]);

        $brandsResp = $this->getJson('/api/v1/catalog/products/brands?business_unit_id=' . $this->secondBu->id);
        $brandsResp->assertStatus(200);
        $returnedBrands = $brandsResp->json('data');
        $this->assertContains('APPLE', $returnedBrands);
        $this->assertContains('SAMSUNG', $returnedBrands);

        // Pastikan props halaman /crm/settings mengembalikan minimum_stock_threshold dan active_brands yang sudah disimpan
        $settingsPageResp = $this->actingAs($this->adminUser)
            ->get('/crm/settings?bu=' . $this->secondBu->id);
        $settingsPageResp->assertStatus(200);
        $this->assertSame(3, $settingsPageResp->original->getData()['page']['props']['globalSettings']['minimum_stock_threshold']);
        $this->assertSame(['APPLE', 'SAMSUNG'], $settingsPageResp->original->getData()['page']['props']['buSettings']['active_brands']);
    }
}
