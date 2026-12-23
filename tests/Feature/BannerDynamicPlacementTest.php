<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\EcommerceBanner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BannerDynamicPlacementTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config([
            'filesystems.default' => 'public',
            'media-library.disk_name' => 'public',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $perm = Permission::firstOrCreate(['name' => 'manage-banners', 'guard_name' => 'web']);

        $bu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'mobile_category' => 'RETAIL',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->adminUser = User::create([
            'name' => 'Admin Banner Test',
            'email' => 'banner.test@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $bu->id,
        ]);
        $this->adminUser->givePermissionTo($perm);
    }

    public function test_admin_can_create_edit_delete_custom_placements_and_expose_via_api(): void
    {
        // 1. Tambah lokasi penempatan section baru untuk frontend
        $createPlacement = $this->actingAs($this->adminUser)
            ->postJson('/crm/banners/placements', [
                'key' => 'Home Promo Tengah!',
                'label' => 'Promo Tengah Beranda',
                'size_hint' => '1200 x 400 px',
            ]);

        $createPlacement->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('placement.key', 'home_promo_tengah')
            ->assertJsonPath('placement.is_system', false);

        // Tidak boleh duplikasi key atau memakai kata kunci terlarang
        $this->actingAs($this->adminUser)
            ->postJson('/crm/banners/placements', [
                'key' => 'home_promo_tengah',
                'label' => 'Duplikat',
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminUser)
            ->postJson('/crm/banners/placements', [
                'key' => 'any',
                'label' => 'Reserved',
            ])
            ->assertStatus(422);

        // 2. Upload banner baru memakai custom placement tersebut + 1 banner global ('all')
        $bannerFile = UploadedFile::fake()->image('mid-promo.jpg', 1200, 400);
        $storeBanner = $this->actingAs($this->adminUser)
            ->post('/crm/banners', [
                'title' => 'Banner Mid Ramadhan',
                'imageFile' => $bannerFile,
                'placement' => 'home_promo_tengah',
                'target_type' => 'none',
                'is_active' => 1,
            ]);
        $storeBanner->assertRedirect();

        $midBanner = EcommerceBanner::where('placement', 'home_promo_tengah')->first();
        $this->assertNotNull($midBanner);

        $globalBanner = EcommerceBanner::create([
            'title' => 'Banner Global All',
            'image_url' => '/storage/banners/global.webp',
            'placement' => EcommerceBanner::PLACEMENT_ALL,
            'target_type' => 'none',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Placement tidak terdaftar tetap ditolak validasi
        $invalidBanner = $this->actingAs($this->adminUser)
            ->postJson('/crm/banners', [
                'title' => 'Banner Invalid',
                'imageFile' => UploadedFile::fake()->image('invalid.jpg', 800, 400),
                'placement' => 'section_liar_tidak_terdaftar',
                'target_type' => 'none',
            ]);
        $invalidBanner->assertStatus(422);

        // 3. Cek API publik: normal menyertakan 'all', strict=1 hanya mengembalikan custom section tsb
        $apiDefault = $this->getJson('/api/v1/catalog/banners?placement=home_promo_tengah');
        $apiDefault->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $apiStrict = $this->getJson('/api/v1/catalog/banners?placement=home_promo_tengah&strict=1');
        $apiStrict->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $midBanner->id)
            ->assertJsonPath('data.0.placement', 'home_promo_tengah');

        // 4. Edit label & size_hint custom placement
        $this->actingAs($this->adminUser)
            ->putJson('/crm/banners/placements/home_promo_tengah', [
                'label' => 'Promo Tengah Update',
                'size_hint' => '1600 x 500 px',
            ])
            ->assertStatus(200)
            ->assertJsonPath('placement.label', 'Promo Tengah Update');

        // 5. Hapus custom placement gagal jika masih ada banner yang memakainya
        $this->actingAs($this->adminUser)
            ->deleteJson('/crm/banners/placements/home_promo_tengah')
            ->assertStatus(422);

        // Lokasi bawaan sistem tidak boleh dihapus
        $this->actingAs($this->adminUser)
            ->deleteJson('/crm/banners/placements/home')
            ->assertStatus(422);

        // Hapus banner dulu -> barulah custom placement bisa dihapus bersih
        $midBanner->delete();
        $this->actingAs($this->adminUser)
            ->deleteJson('/crm/banners/placements/home_promo_tengah')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertNotContains('home_promo_tengah', EcommerceBanner::allowedPlacementKeys());
        $this->assertTrue($globalBanner->exists);

        // Pastikan halaman Inertia /crm/banners merender 200
        $this->actingAs($this->adminUser)->get('/crm/banners')->assertStatus(200);
    }
}
