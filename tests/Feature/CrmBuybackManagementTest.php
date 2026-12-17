<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BuybackDevice;
use App\Models\BuybackTier;
use App\Models\ProductAccurate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrmBuybackManagementTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $secondBu;
    protected BusinessUnit $syihabBu;
    protected User $adminUser;
    protected User $csUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $manageBuyback = Permission::firstOrCreate(['name' => 'manage-buyback', 'guard_name' => 'web']);
        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $adminRole->syncPermissions([$manageBuyback, $accessCsChat]);

        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat]);

        $this->syihabBu = BusinessUnit::where('code', 'syihab')->first()
            ?? BusinessUnit::create(['code' => 'syihab', 'name' => 'Syihab', 'is_active' => true]);

        $this->secondBu = BusinessUnit::where('code', 'second')->first()
            ?? BusinessUnit::create(['code' => 'second', 'name' => 'GSK Second', 'is_active' => true]);

        $this->adminUser = User::create([
            'name' => 'Admin Buyback',
            'email' => 'admin.buyback@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
        ]);
        $this->adminUser->assignRole('admin');

        $this->csUser = User::create([
            'name' => 'CS Biasa',
            'email' => 'cs.biasa@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->secondBu->id,
        ]);
        $this->csUser->assignRole('cs');
    }

    public function test_buyback_routes_require_manage_buyback_permission(): void
    {
        $this->actingAs($this->csUser)
            ->get(route('crm.buyback.devices'))
            ->assertStatus(403);

        $this->actingAs($this->adminUser)
            ->get(route('crm.buyback.devices'))
            ->assertStatus(200)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Buyback/Devices')
                ->has('devices.data')
                ->has('stats.total_skus')
                ->where('activeBusinessUnitId', $this->secondBu->id)
            );
    }

    public function test_admin_can_update_device_buy_price_and_sync_color_group_within_bu(): void
    {
        $blackSku = ProductAccurate::create([
            'accurate_id' => 'ACC-BB-01',
            'database_source' => 'second',
            'item_no' => 'IPH15-128-BLK',
            'name' => 'HP 2ND IPHONE 15 - 128GB - BLACK - RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'proyek' => 'RESMI',
            'os' => 'IOS',
            'base_price' => 11500000,
            'buy_price' => 0,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $blueSibling = ProductAccurate::create([
            'accurate_id' => 'ACC-BB-02',
            'database_source' => 'second',
            'item_no' => 'IPH15-128-BLU',
            'name' => 'HP 2ND IPHONE 15 - 128GB - BLUE - RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'proyek' => 'RESMI',
            'os' => 'IOS',
            'base_price' => 11500000,
            'buy_price' => 0,
            'business_unit_id' => $this->secondBu->id,
        ]);

        // SKU di BU lain tidak boleh ikut berubah saat sync color group
        $otherBuSku = ProductAccurate::create([
            'accurate_id' => 'ACC-BB-03',
            'database_source' => 'syihab',
            'item_no' => 'SYB-IPH15-128-BLK',
            'name' => 'HP 2ND IPHONE 15 - 128GB - BLACK - RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'proyek' => 'RESMI',
            'os' => 'IOS',
            'base_price' => 11500000,
            'buy_price' => 1000000,
            'business_unit_id' => $this->syihabBu->id,
        ]);

        $resp = $this->actingAs($this->adminUser)
            ->putJson(route('crm.buyback.devices.update', $blackSku->id), [
                'bu' => $this->secondBu->id,
                'buy_price' => 8900000,
                'custom_sell_price' => 10800000,
                'apply_to_color_group' => true,
            ]);

        $resp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('synced_siblings', 1);

        $this->assertEquals(8900000.0, (float) $blackSku->fresh()->buy_price);
        $this->assertEquals(10800000.0, (float) $blackSku->fresh()->custom_sell_price);

        $this->assertEquals(8900000.0, (float) $blueSibling->fresh()->buy_price);
        $this->assertEquals(10800000.0, (float) $blueSibling->fresh()->custom_sell_price);

        $this->assertEquals(1000000.0, (float) $otherBuSku->fresh()->buy_price);
    }

    public function test_admin_can_create_duplicate_and_delete_buyback_tiers(): void
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'ACC-TIER-01',
            'database_source' => 'second',
            'item_no' => 'IPH14PRO-256',
            'name' => 'HP 2ND IPHONE 14 PRO - 256GB - PURPLE - RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'os' => 'IOS',
            'base_price' => 12000000,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $createResp = $this->actingAs($this->adminUser)
            ->postJson(route('crm.buyback.tiers.store'), [
                'name' => 'Tier iPhone Flagship',
                'mapping_os' => 'IOS',
                'selected_product_ids' => [$sku->id],
                'rule_categories' => [
                    [
                        'category' => 'Layar',
                        'is_multiple' => false,
                        'items' => [
                            ['name' => 'Retak Halus', 'type' => 'fixed', 'value' => 450000, 'description' => 'Gores dalam'],
                        ],
                    ],
                ],
            ]);

        $createResp->assertStatus(201)->assertJsonPath('success', true);
        $tierId = $createResp->json('tier_id');

        $this->assertDatabaseHas('buyback_tiers', ['id' => $tierId, 'name' => 'Tier iPhone Flagship']);
        $this->assertDatabaseHas('buyback_devices', ['buyback_tier_id' => $tierId, 'product_accurate_id' => $sku->id]);
        $this->assertDatabaseHas('buyback_devices', ['buyback_tier_id' => $tierId, 'product_accurate_id' => null, 'os_name' => 'IOS']);

        $dupResp = $this->actingAs($this->adminUser)
            ->postJson(route('crm.buyback.tiers.duplicate', $tierId));
        $dupResp->assertStatus(200)->assertJsonPath('success', true);

        $this->assertDatabaseHas('buyback_tiers', ['name' => 'Tier iPhone Flagship (Salinan)']);

        $delResp = $this->actingAs($this->adminUser)
            ->deleteJson(route('crm.buyback.tiers.destroy', $tierId));
        $delResp->assertStatus(200)->assertJsonPath('success', true);

        $this->assertDatabaseMissing('buyback_tiers', ['id' => $tierId]);
        $this->assertDatabaseMissing('buyback_devices', ['buyback_tier_id' => $tierId]);
    }

    public function test_admin_can_view_assign_and_delete_mapped_devices(): void
    {
        $tier = BuybackTier::create([
            'name' => 'Tier Android Flagship',
            'rules' => [],
        ]);

        $sku = ProductAccurate::create([
            'accurate_id' => 'ACC-MAP-01',
            'database_source' => 'second',
            'item_no' => 'S24U-256-GRY',
            'name' => 'HP 2ND SAMSUNG S24 ULTRA - 256GB - GRAY - RESMI',
            'brandName' => 'SAMSUNG',
            'categoryName' => 'HP SECOND',
            'os' => 'ANDROID',
            'base_price' => 13500000,
            'buy_price' => 10500000,
            'business_unit_id' => $this->secondBu->id,
        ]);

        $assignResp = $this->actingAs($this->adminUser)
            ->postJson(route('crm.buyback.mapped-devices.assign'), [
                'buyback_tier_id' => $tier->id,
                'product_accurate_ids' => [$sku->id],
            ]);

        $assignResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('assigned_count', 1);

        $mapping = BuybackDevice::where('buyback_tier_id', $tier->id)
            ->where('product_accurate_id', $sku->id)
            ->firstOrFail();

        $this->actingAs($this->adminUser)
            ->get(route('crm.buyback.mapped-devices'))
            ->assertStatus(200)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Buyback/MappedDevices')
                ->has('tiers', 1)
                ->where('tiers.0.specific_devices.0.product_accurate_id', $sku->id)
            );

        $this->actingAs($this->adminUser)
            ->deleteJson(route('crm.buyback.mapped-devices.destroy', $mapping->id))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('buyback_devices', ['id' => $mapping->id]);
    }
}
