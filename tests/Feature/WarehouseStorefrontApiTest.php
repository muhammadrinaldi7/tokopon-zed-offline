<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WarehouseStorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $bu;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->adminUser = User::create([
            'name' => 'Admin Storefront Test',
            'email' => 'admin.storefront@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->bu->id,
        ]);
        $this->adminUser->assignRole($role);
    }

    public function test_catalog_and_mobile_warehouse_endpoints_return_storefront_metadata(): void
    {
        $wh = Warehouse::create([
            'warehouse_id' => 9201,
            'business_unit_id' => $this->bu->id,
            'name' => 'Banjarbaru',
            'slug' => 'banjarbaru',
            'display_name' => 'GSK Store Banjarbaru',
            'city' => 'Banjarbaru, Kalimantan Selatan',
            'address' => 'Jl. Ahmad Yani KM 35, Loktabat Utara, Kec. Banjarbaru Utara, Kota Banjarbaru',
            'phone' => '0811-5600-6464',
            'whatsapp' => '081156006464',
            'operating_hours' => 'Setiap Hari: 09.00 - 22.00 WITA',
            'latitude' => -3.4479209,
            'longitude' => 114.4551466,
            'maps_url' => 'https://maps.app.goo.gl/iLoX664nqKY3JDgv8',
            'embed_map_url' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d509772.32',
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
            'fulfillment_priority' => 1,
        ]);

        foreach (['/api/v1/catalog/warehouses', '/api/v1/mobile/warehouses'] as $endpoint) {
            $resp = $this->getJson($endpoint);
            $resp->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.0.id', $wh->id)
                ->assertJsonPath('data.0.slug', 'banjarbaru')
                ->assertJsonPath('data.0.name', 'Banjarbaru')
                ->assertJsonPath('data.0.display_name', 'GSK Store Banjarbaru')
                ->assertJsonPath('data.0.city', 'Banjarbaru, Kalimantan Selatan')
                ->assertJsonPath('data.0.address', 'Jl. Ahmad Yani KM 35, Loktabat Utara, Kec. Banjarbaru Utara, Kota Banjarbaru')
                ->assertJsonPath('data.0.phone', '0811-5600-6464')
                ->assertJsonPath('data.0.whatsapp', '081156006464')
                ->assertJsonPath('data.0.whatsapp_url', 'https://wa.me/6281156006464')
                ->assertJsonPath('data.0.operating_hours', 'Setiap Hari: 09.00 - 22.00 WITA')
                ->assertJsonPath('data.0.maps_url', 'https://maps.app.goo.gl/iLoX664nqKY3JDgv8')
                ->assertJsonPath('data.0.embed_map_url', 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d509772.32');
        }

        $withWaText = $this->getJson('/api/v1/catalog/warehouses?wa_text=' . urlencode('Halo GSK Store Banjarbaru'));
        $withWaText->assertStatus(200)
            ->assertJsonPath('data.0.whatsapp_url', 'https://wa.me/6281156006464?text=Halo%20GSK%20Store%20Banjarbaru');
    }

    public function test_warehouse_fallbacks_for_slug_whatsapp_and_maps_coordinates(): void
    {
        Warehouse::create([
            'warehouse_id' => 9202,
            'business_unit_id' => $this->bu->id,
            'name' => 'GSK Veteran',
            'phone' => '0811-5600-6464',
            'latitude' => -3.32,
            'longitude' => 114.59,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $resp = $this->getJson('/api/v1/catalog/warehouses');
        $resp->assertStatus(200)
            ->assertJsonPath('data.0.slug', 'gsk-veteran')
            ->assertJsonPath('data.0.display_name', 'GSK Veteran')
            ->assertJsonPath('data.0.whatsapp', '0811-5600-6464')
            ->assertJsonPath('data.0.whatsapp_url', 'https://wa.me/6281156006464')
            ->assertJsonPath('data.0.maps_url', 'https://www.google.com/maps/search/?api=1&query=-3.32,114.59')
            ->assertJsonPath('data.0.embed_map_url', null);
    }

    public function test_crm_settings_saves_and_exposes_warehouse_storefront_metadata(): void
    {
        $wh = Warehouse::create([
            'warehouse_id' => 9203,
            'business_unit_id' => $this->bu->id,
            'name' => 'Banjarbaru',
        ]);

        $resp = $this->actingAs($this->adminUser)
            ->post('/crm/settings/business-unit', [
                'business_unit_id' => $this->bu->id,
                'default_branch_name' => 'Banjarbaru',
                'active_categories' => [],
                'active_brands' => [],
                'online_warehouses' => [
                    [
                        'id' => $wh->id,
                        'allow_online_delivery' => true,
                        'allow_store_pickup' => true,
                        'fulfillment_priority' => 2,
                        'slug' => 'Banjarbaru Store',
                        'display_name' => 'GSK Store Banjarbaru',
                        'city' => 'Banjarbaru, Kalimantan Selatan',
                        'address' => 'Jl. Ahmad Yani KM 35',
                        'phone' => '0811-5600-6464',
                        'whatsapp' => '081156006464',
                        'latitude' => -3.44792,
                        'longitude' => 114.45514,
                        'operating_hours' => 'Setiap Hari: 09.00 - 22.00 WITA',
                        'maps_url' => 'https://maps.app.goo.gl/iLoX664nqKY3JDgv8',
                        'embed_map_url' => '<iframe src="https://www.google.com/maps/embed?pb=test123" width="600" height="450"></iframe>',
                    ],
                ],
            ]);

        $resp->assertRedirect();

        $wh->refresh();
        $this->assertTrue($wh->is_online_store);
        $this->assertSame('banjarbaru-store', $wh->slug);
        $this->assertSame('GSK Store Banjarbaru', $wh->display_name);
        $this->assertSame('0811-5600-6464', $wh->phone);
        $this->assertSame('081156006464', $wh->whatsapp);
        $this->assertSame('https://maps.app.goo.gl/iLoX664nqKY3JDgv8', $wh->maps_url);
        $this->assertSame('https://www.google.com/maps/embed?pb=test123', $wh->embed_map_url);

        $pageResp = $this->actingAs($this->adminUser)
            ->get('/crm/settings?bu=' . $this->bu->id);
        $pageResp->assertStatus(200);

        $propsWarehouses = $pageResp->original->getData()['page']['props']['warehouses'];
        $this->assertCount(1, $propsWarehouses);
        $this->assertSame('banjarbaru-store', $propsWarehouses[0]['slug']);
        $this->assertSame('GSK Store Banjarbaru', $propsWarehouses[0]['display_name']);
        $this->assertSame('081156006464', $propsWarehouses[0]['whatsapp']);
        $this->assertSame('https://maps.app.goo.gl/iLoX664nqKY3JDgv8', $propsWarehouses[0]['maps_url']);
        $this->assertSame('https://www.google.com/maps/embed?pb=test123', $propsWarehouses[0]['embed_map_url']);
    }
}
