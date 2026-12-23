<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\ProductAccurate;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\ChatProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SharedProductMediaTest extends TestCase
{
    use RefreshDatabase;

    protected BusinessUnit $retailBu;
    protected Warehouse $retailWh;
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
        $perm = Permission::firstOrCreate(['name' => 'manage-ecommerce-catalog', 'guard_name' => 'web']);

        $this->retailBu = BusinessUnit::updateOrCreate(
            ['code' => 'syihab'],
            [
                'name' => 'Syihab Store',
                'mobile_category' => 'RETAIL',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        $this->retailWh = Warehouse::create([
            'warehouse_id' => 9301,
            'name' => 'Syihab Veteran',
            'business_unit_id' => $this->retailBu->id,
            'is_online_store' => true,
            'allow_online_delivery' => true,
            'allow_store_pickup' => true,
        ]);

        $this->adminUser = User::create([
            'name' => 'Admin Media Test',
            'email' => 'media.test@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->retailBu->id,
        ]);
        $this->adminUser->givePermissionTo($perm);
    }

    public function test_upload_once_and_share_across_same_model_and_color_memories_without_duplicating_files(): void
    {
        $sku256Orange = $this->createSku('ACC-IP17PM-256-ORG', 'HP IPHONE 17 PRO MAX - 256GB - ORANGE', 24999000);
        $sku512Orange = $this->createSku('ACC-IP17PM-512-ORG', 'HP IPHONE 17 PRO MAX - 512GB - ORANGE', 29499000);
        $sku1tbOrange = $this->createSku('ACC-IP17PM-1TB-ORG', 'HP IPHONE 17 PRO MAX - 1TB - ORANGE', 34999000);
        $sku2tbOrange = $this->createSku('ACC-IP17PM-2TB-ORG', 'HP IPHONE 17 PRO MAX - 2TB - ORANGE', 43249000);

        // Warna beda (BLACK) dan model beda (17 PRO tanpa MAX) tidak boleh ikut tersuggest pada auto-match 17 PRO MAX ORANGE
        $sku256Black = $this->createSku('ACC-IP17PM-256-BLK', 'HP IPHONE 17 PRO MAX - 256GB - BLACK', 24999000);
        $sku17ProOrange = $this->createSku('ACC-IP17P-512-ORG', 'HP IPHONE 17 PRO - 512GB - ORANGE', 27499000);

        // 1. Cek auto photo-targets dari 256GB Orange -> ketemu 512GB, 1TB, 2TB Orange; tidak ketemu Black atau 17 Pro
        $targetsResp = $this->actingAs($this->adminUser)
            ->getJson("/crm/products/{$sku256Orange->id}/photo-targets?auto=1");

        $targetsResp->assertStatus(200);
        $targetIdsReturned = collect($targetsResp->json('targets'))->pluck('id')->all();
        $this->assertContains($sku512Orange->id, $targetIdsReturned);
        $this->assertContains($sku1tbOrange->id, $targetIdsReturned);
        $this->assertContains($sku2tbOrange->id, $targetIdsReturned);
        $this->assertNotContains($sku256Black->id, $targetIdsReturned);
        $this->assertNotContains($sku17ProOrange->id, $targetIdsReturned);

        // 2. Upload cover + 1 gallery SEKALI saja di 256GB Orange dan centang 512GB + 1TB sekaligus
        $coverFile = UploadedFile::fake()->image('orange-cover.jpg', 800, 800);
        $galleryFile = UploadedFile::fake()->image('orange-side.jpg', 800, 800);

        $uploadResp = $this->actingAs($this->adminUser)
            ->postJson("/crm/products/{$sku256Orange->id}/photos", [
                'coverPhoto' => $coverFile,
                'galleryPhotos' => [$galleryFile],
                'target_ids' => [$sku512Orange->id, $sku1tbOrange->id],
            ]);

        $uploadResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('linked_count', 2);

        // Pastikan hanya ada 2 row media fisik (milik 256GB saja, 0 duplikasi file untuk 512GB & 1TB!)
        $this->assertSame(2, Media::where('model_type', ProductAccurate::class)->count());
        $this->assertSame($sku256Orange->id, $sku512Orange->fresh()->media_source_product_id);
        $this->assertSame($sku256Orange->id, $sku1tbOrange->fresh()->media_source_product_id);

        // 3. SKU 2TB Orange meminjam belakangan via endpoint "Pakai Foto dari SKU Lain" tanpa upload apa pun
        $sourcesResp = $this->actingAs($this->adminUser)
            ->getJson("/crm/products/photo-sources?exclude_id={$sku2tbOrange->id}&search=ORANGE");
        $sourcesResp->assertStatus(200)
            ->assertJsonFragment(['id' => $sku256Orange->id]);

        $linkResp = $this->actingAs($this->adminUser)
            ->postJson("/crm/products/{$sku2tbOrange->id}/link-photo-source", [
                'source_product_id' => $sku256Orange->id,
            ]);
        $linkResp->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSame($sku256Orange->id, $sku2tbOrange->fresh()->media_source_product_id);
        $this->assertSame(2, Media::where('model_type', ProductAccurate::class)->count());

        // 4. Verifikasi API Catalog Index, API Detail & ChatProductService mengembalikan URL foto milik 256GB untuk semua varian Orange
        $expectedCover = $sku256Orange->fresh()->getFirstMediaUrl('cover');
        $this->assertNotEmpty($expectedCover);

        $index512 = $this->getJson('/api/v1/catalog/products?search=512GB%20ORANGE');
        $index512->assertStatus(200)
            ->assertJsonFragment(['id' => $sku512Orange->id, 'image_url' => $expectedCover]);

        $detail512 = $this->getJson("/api/v1/catalog/products/{$sku512Orange->id}");
        $detail512->assertStatus(200)
            ->assertJsonPath('data.images.0', $expectedCover)
            ->assertJsonCount(2, 'data.images');

        $chatImg = app(ChatProductService::class)->resolvePrimaryImage($sku1tbOrange->fresh(['media', 'mediaSource.media']));
        $this->assertSame($expectedCover, $chatImg);

        // 5. Override: jika 512GB di-upload foto sendiri, pinjaman otomatis lepas & 512GB pakai fotonya sendiri
        $overrideCover = UploadedFile::fake()->image('512-special.jpg', 800, 800);
        $this->actingAs($this->adminUser)
            ->postJson("/crm/products/{$sku512Orange->id}/photos", [
                'coverPhoto' => $overrideCover,
            ])
            ->assertStatus(200);

        $this->assertNull($sku512Orange->fresh()->media_source_product_id);
        $this->assertNotSame($expectedCover, $sku512Orange->fresh()->getEffectiveCoverUrl());
        $this->assertSame($expectedCover, $sku1tbOrange->fresh()->getEffectiveCoverUrl());

        // 6. Verifikasi Trade-In API (/old-devices & /target-devices new/second) meresolusi foto pinjaman (media_source_product_id)
        $secondBu = BusinessUnit::updateOrCreate(
            ['code' => 'second'],
            [
                'name' => 'GSK Second',
                'mobile_category' => 'SECOND',
                'is_active' => true,
                'is_visible_mobile' => true,
            ]
        );

        // SKU target New di BU 1 dengan categoryName Handphone meminjam foto dari sku256Orange
        $newTradeTarget = ProductAccurate::create([
            'accurate_id' => 'ACC-TI-NEW-1',
            'database_source' => 'syihab',
            'item_no' => 'TI-NEW-IP17PM-1TB-ORG',
            'name' => 'IPHONE 17 PRO MAX 1TB ORANGE NEW',
            'brandName' => 'APPLE',
            'categoryName' => 'Handphone',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => 34999000,
            'media_source_product_id' => $sku256Orange->id,
        ]);

        // SKU old/second di BU 2 dengan categoryName HP SECOND meminjam foto dari sku256Orange
        $secondTradeUnit = ProductAccurate::create([
            'accurate_id' => 'ACC-TI-SEC-1',
            'database_source' => 'second',
            'item_no' => 'TI-SEC-IP17PM-256-ORG',
            'name' => 'HP 2ND IPHONE 17 PRO MAX 256GB ORANGE RESMI',
            'brandName' => 'APPLE',
            'categoryName' => 'HP SECOND',
            'business_unit_id' => $secondBu->id,
            'buy_price' => 19500000,
            'custom_sell_price' => 21900000,
            'base_price' => 21900000,
            'media_source_product_id' => $sku256Orange->id,
        ]);

        $expectedFullCover = $sku256Orange->fresh()->getFirstMedia('cover')->getFullUrl();

        $targetNewResp = $this->getJson('/api/v1/public/trade-in/target-devices?target_type=new&grouped=0&search=TI-NEW-IP17PM');
        $targetNewResp->assertStatus(200)
            ->assertJsonFragment([
                'id' => $newTradeTarget->id,
                'image_url' => $expectedFullCover,
            ]);

        $targetSecondResp = $this->getJson('/api/v1/public/trade-in/target-devices?target_type=second&grouped=0&search=TI-SEC-IP17PM');
        $targetSecondResp->assertStatus(200)
            ->assertJsonFragment([
                'id' => $secondTradeUnit->id,
                'image_url' => $expectedFullCover,
            ]);

        $oldDevicesResp = $this->getJson('/api/v1/public/trade-in/old-devices?grouped=0&search=TI-SEC-IP17PM');
        $oldDevicesResp->assertStatus(200)
            ->assertJsonFragment([
                'id' => $secondTradeUnit->id,
                'image_url' => $expectedFullCover,
            ]);
    }

    public function test_photo_targets_does_not_leak_unrelated_item_no_digits_or_different_model_tiers(): void
    {
        $sku18Pro256 = $this->createSku('100440', 'HP IPHONE 18 PRO - 256GB - SILVER', 21999000);
        $sku18Pro512 = $this->createSku('100441', 'HP IPHONE 18 PRO - 512GB - SILVER', 24999000);
        $sku18ProMax512 = $this->createSku('100444', 'HP IPHONE 18 PRO MAX - 512GB - SILVER', 27999000);
        // item_no mengandung angka '18', nama produknya IPHONE 11 PRO -> tidak boleh bocor masuk!
        $sku11ProBeacukai = $this->createSku('1782741896850', 'HP 2ND IPHONE 11 PRO - 256GB - SILVER - BEACUKAI', 7500000);

        $resp = $this->actingAs($this->adminUser)
            ->getJson("/crm/products/{$sku18Pro256->id}/photo-targets?auto=1");

        $resp->assertStatus(200);
        $ids = collect($resp->json('targets'))->pluck('id')->all();

        $this->assertContains($sku18Pro512->id, $ids);
        $this->assertNotContains($sku11ProBeacukai->id, $ids);
        $this->assertNotContains($sku18ProMax512->id, $ids);
    }

    protected function createSku(string $itemNo, string $name, float $price): ProductAccurate
    {
        $sku = ProductAccurate::create([
            'accurate_id' => 'ACC-' . $itemNo,
            'database_source' => 'syihab',
            'item_no' => $itemNo,
            'name' => $name,
            'brandName' => 'APPLE',
            'categoryName' => 'SMARTPHONE',
            'business_unit_id' => $this->retailBu->id,
            'base_price' => $price,
            'has_sn' => false,
        ]);

        WarehouseStock::create([
            'variant_id' => $sku->id,
            'variant_type' => ProductAccurate::class,
            'warehouse_id' => $this->retailWh->id,
            'stock' => 5,
        ]);

        return $sku;
    }
}
