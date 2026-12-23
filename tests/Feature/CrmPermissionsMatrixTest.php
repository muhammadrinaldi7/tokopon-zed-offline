<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CrmPermissionRegistrar;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CrmPermissionsMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->seed(PermissionSeeder::class);
    }

    public function test_customer_without_staff_permissions_is_blocked_from_crm_hub_and_modules(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get('/')
            ->assertRedirect();

        $this->actingAs($customer)
            ->get('/crm/chat')
            ->assertRedirect();
    }

    public function test_default_cs_role_only_accesses_daily_cs_menus_and_is_blocked_from_sensitive_modules(): void
    {
        $csUser = User::factory()->create();
        $csUser->assignRole('cs');

        // Diizinkan untuk role CS default
        $this->actingAs($csUser)->get('/')->assertOk();
        $this->actingAs($csUser)->get('/crm/chat')->assertOk();
        $this->actingAs($csUser)->get('/crm/pipeline')->assertOk();
        $this->actingAs($csUser)->get('/zoffline/estimasi-harga-beli')->assertOk();

        // Diblokir (403) untuk role CS default
        $blockedGets = [
            '/crm/payments',
            '/crm/settings',
            '/crm/referral',
            '/crm/loyalty',
            '/crm/products',
            '/crm/flash-sale',
            '/crm/vouchers',
            '/crm/banners',
            '/crm/faqs',
            '/crm/google-reviews',
            '/crm/analytics',
            '/crm/pipeline/export',
            '/zoffline/unit-pricing',
        ];

        foreach ($blockedGets as $path) {
            $this->actingAs($csUser)
                ->get($path)
                ->assertStatus(403, "Expected 403 for CS role on GET {$path}");
        }

        // Pembuatan kupon diskon dadakan di chat wajib permission create-cs-quick-voucher
        $this->actingAs($csUser)
            ->postJson(route('crm.chat.quick-voucher'), [
                'discount_amount' => 50000,
                'min_order_amount' => 500000,
                'discount_type' => 'FIXED',
            ])
            ->assertStatus(403);
    }

    public function test_non_cs_specialists_can_access_assigned_crm_modules_without_access_cs_chat(): void
    {
        $marketing = User::factory()->create();
        $marketing->givePermissionTo(['manage-banners', 'manage-flash-sales']);

        $this->actingAs($marketing)->get('/')->assertOk();
        $this->actingAs($marketing)->get('/crm/banners')->assertOk();
        $this->actingAs($marketing)->get('/crm/flash-sale')->assertOk();
        $this->actingAs($marketing)->get('/crm/chat')->assertStatus(403);
        $this->actingAs($marketing)->get('/crm/payments')->assertStatus(403);

        $finance = User::factory()->create();
        $finance->givePermissionTo(['manage-payment-methods', 'manage-referrals']);

        $this->actingAs($finance)->get('/crm/payments')->assertOk();
        $this->actingAs($finance)->get('/crm/referral')->assertOk();
        $this->actingAs($finance)->get('/crm/chat')->assertStatus(403);
        $this->actingAs($finance)->get('/crm/banners')->assertStatus(403);
    }

    public function test_quick_voucher_and_unit_pricing_strictly_follow_permissions(): void
    {
        $csLeader = User::factory()->create();
        $csLeader->assignRole('cs');
        $csLeader->givePermissionTo('create-cs-quick-voucher');

        $this->actingAs($csLeader)
            ->postJson(route('crm.chat.quick-voucher'), [
                'discount_amount' => 50000,
                'min_order_amount' => 500000,
                'discount_type' => 'FIXED',
                'title' => 'Promo Khusus Leader',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // FL tanpa manage-second-unit-price harus 403 (tidak ada lagi hardcode bypass role)
        $flRole = Role::firstOrCreate(['name' => 'fl', 'guard_name' => 'web']);
        $flRole->revokePermissionTo('manage-second-unit-price');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $flUser = User::factory()->create();
        $flUser->assignRole('fl');

        $this->actingAs($flUser)
            ->get('/zoffline/unit-pricing')
            ->assertStatus(403);

        // Pastikan seluruh permission CRM terdaftar oleh registrar
        foreach (array_keys(CrmPermissionRegistrar::CRM_PERMISSIONS) as $permName) {
            $this->assertTrue(
                Permission::where('name', $permName)->where('guard_name', 'web')->exists(),
                "Missing permission {$permName}"
            );
        }
    }
}
