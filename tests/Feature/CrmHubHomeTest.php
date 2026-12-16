<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrmHubHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $viewPipeline = Permission::firstOrCreate(['name' => 'view-crm-pipeline', 'guard_name' => 'web']);
        $manageOrders = Permission::firstOrCreate(['name' => 'manage-orders', 'guard_name' => 'web']);
        $viewStock = Permission::firstOrCreate(['name' => 'view-stock', 'guard_name' => 'web']);

        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat, $viewPipeline, $manageOrders, $viewStock]);
    }

    public function test_home_route_renders_crm_hub_inertia_page_with_live_stats_and_queues(): void
    {
        $secondBu = BusinessUnit::where('code', 'second')->first()
            ?? BusinessUnit::create(['code' => 'second', 'name' => 'GSK Second', 'is_active' => true]);

        $csUser = User::create([
            'name' => 'Rina CS Online',
            'email' => 'rina.cs@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $secondBu->id,
        ]);
        $csUser->assignRole('cs');

        $customer = User::create([
            'name' => 'Budi Pelanggan',
            'email' => 'budi.customer@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);

        $conv = Conversation::create([
            'user_id' => $customer->id,
            'business_unit_id' => $secondBu->id,
            'status' => 'open',
            'assigned_to_user_id' => null,
        ]);

        Message::create([
            'conversation_id' => $conv->id,
            'user_id' => $customer->id,
            'sender_type' => 'customer',
            'message' => 'Kak unit iPhone 15 second ready warna apa?',
        ]);

        $response = $this->actingAs($csUser)->get(route('zoffline'));

        $response->assertStatus(200)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('CrmHub/Index')
                ->has('stats.unassigned_chats')
                ->has('stats.my_open_chats')
                ->has('stats.total_open_chats')
                ->has('stats.active_leads')
                ->has('stats.overdue_followups')
                ->has('stats.won_today')
                ->has('stats.pending_online_orders')
                ->has('stats.waiting_verification_orders')
                ->has('stats.unpriced_second_units')
                ->has('stats.active_flash_sales')
                ->has('stats.active_coupons')
                ->has('stats.active_banners')
                ->has('stats.pending_withdrawals')
                ->where('stats.unassigned_chats', 1)
                ->has('recentQueues', 1)
                ->where('recentQueues.0.customerName', 'Budi Pelanggan')
                ->where('recentQueues.0.isUnassigned', true)
            );
    }

    public function test_legacy_pos_home_remains_accessible_at_dedicated_route(): void
    {
        $csUser = User::create([
            'name' => 'Staff Operasional',
            'email' => 'staff.ops@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $csUser->assignRole('cs');

        $this->actingAs($csUser)
            ->get(route('zoffline.pos-home'))
            ->assertStatus(200);
    }
}
