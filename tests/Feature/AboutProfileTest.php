<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AboutProfileTest extends TestCase
{
    use RefreshDatabase;

    protected User $allowedUser;
    protected User $deniedUser;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $bannerPerm = Permission::firstOrCreate(['name' => 'manage-banners', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'marketing_about', 'guard_name' => 'web']);
        $role->givePermissionTo($bannerPerm);

        $this->allowedUser = User::create([
            'name' => 'Marketing User',
            'email' => 'marketing.about@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $this->allowedUser->assignRole($role);

        $this->deniedUser = User::create([
            'name' => 'Regular User',
            'email' => 'regular.about@tokopon.internal',
            'password' => bcrypt('secret123'),
        ]);
        $otherPerm = Permission::firstOrCreate(['name' => 'view-stock', 'guard_name' => 'web']);
        $this->deniedUser->givePermissionTo($otherPerm);
    }

    public function test_public_and_mobile_about_endpoints_return_structured_defaults(): void
    {
        $publicResp = $this->getJson('/api/v1/public/about');
        $publicResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'profile' => ['brand_name', 'tagline', 'headline', 'story', 'vision', 'mission', 'stats'],
                    'socials',
                    'payment_showcase',
                    'payment_showcase_grouped',
                    'highlights',
                    'contact' => ['whatsapp', 'phone', 'email', 'operating_hours', 'head_office_address', 'maps_url'],
                    'active_stores_count',
                ],
            ]);

        $mobileResp = $this->getJson('/api/v1/mobile/about');
        $mobileResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.profile.brand_name', 'Syihab & GSK Store');
    }

    public function test_access_control_allows_manage_banners_and_blocks_unauthorized_user(): void
    {
        $this->actingAs($this->deniedUser)
            ->get('/crm/about-profile')
            ->assertStatus(403);

        $this->actingAs($this->allowedUser)
            ->get('/crm/about-profile')
            ->assertStatus(200);
    }

    public function test_crm_can_save_profile_socials_payments_highlights_and_seed_defaults(): void
    {
        // 1. Save Profile
        $this->actingAs($this->allowedUser)
            ->post('/crm/about-profile/profile', [
                'brand_name' => 'Syihab Retail Official',
                'tagline' => 'Toko Gadget No.1',
                'headline' => 'Belanja Tenang',
                'founded_year' => '2019',
                'story' => 'Cerita singkat toko.',
                'vision' => 'Visi baru.',
                'mission' => 'Misi baru.',
                'stats' => [
                    ['value' => '15.000+', 'label' => 'Unit Terjual'],
                ],
            ])
            ->assertSessionHasNoErrors();

        // 2. Save Socials (1 active, 1 inactive -> public API only exposes active sorted)
        $this->actingAs($this->allowedUser)
            ->post('/crm/about-profile/socials', [
                'socials' => [
                    [
                        'platform' => 'shopee',
                        'label' => 'Shopee Official',
                        'handle' => 'syihabstore',
                        'url' => 'https://shopee.co.id/syihabstore',
                        'description' => 'Toko resmi Shopee',
                        'is_active' => true,
                    ],
                    [
                        'platform' => 'threads',
                        'label' => 'Threads Hidden',
                        'handle' => '@syihab',
                        'url' => 'https://threads.net/@syihab',
                        'is_active' => false,
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        // 3. Save Payment Showcase (grouped & active filter)
        $this->actingAs($this->allowedUser)
            ->post('/crm/about-profile/payments', [
                'payments' => [
                    [
                        'category' => 'qris_ewallet',
                        'name' => 'QRIS All Bank',
                        'description' => 'Gratis biaya admin',
                        'is_active' => true,
                    ],
                    [
                        'category' => 'installment',
                        'name' => 'Indodana Paylater',
                        'description' => 'Tenor hingga 12 bulan',
                        'is_active' => true,
                    ],
                    [
                        'category' => 'bank_transfer',
                        'name' => 'Bank Nonaktif',
                        'description' => 'Disembunyikan',
                        'is_active' => false,
                    ],
                ],
            ])
            ->assertSessionHasNoErrors();

        // 4. Save Highlights & Contact
        $this->actingAs($this->allowedUser)
            ->post('/crm/about-profile/highlights-contact', [
                'highlights' => [
                    [
                        'icon' => 'shield',
                        'title' => 'Garansi Resmi',
                        'description' => 'Dijamin original',
                        'is_active' => true,
                    ],
                ],
                'contact' => [
                    'whatsapp' => '6281111222233',
                    'phone' => '0811-1122-2233',
                    'email' => 'halo@syihabstore.id',
                    'operating_hours' => '09.00 - 21.00 WITA',
                    'head_office_address' => 'Banjarmasin',
                    'maps_url' => 'https://maps.google.com/?q=banjarmasin',
                ],
            ])
            ->assertSessionHasNoErrors();

        $resp = $this->getJson('/api/v1/public/about');
        $resp->assertStatus(200)
            ->assertJsonPath('data.profile.brand_name', 'Syihab Retail Official')
            ->assertJsonCount(1, 'data.profile.stats')
            ->assertJsonCount(1, 'data.socials')
            ->assertJsonPath('data.socials.0.platform', 'shopee')
            ->assertJsonCount(2, 'data.payment_showcase')
            ->assertJsonCount(2, 'data.payment_showcase_grouped')
            ->assertJsonCount(1, 'data.highlights')
            ->assertJsonPath('data.contact.email', 'halo@syihabstore.id');

        // 5. Seed Defaults resets to starter template
        $this->actingAs($this->allowedUser)
            ->post('/crm/about-profile/seed-defaults')
            ->assertSessionHasNoErrors();

        $this->getJson('/api/v1/public/about')
            ->assertStatus(200)
            ->assertJsonPath('data.profile.brand_name', 'Syihab & GSK Store')
            ->assertJsonCount(3, 'data.socials');
    }
}
