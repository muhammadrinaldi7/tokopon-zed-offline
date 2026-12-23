<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\GoogleReview;
use App\Models\GoogleReviewLocation;
use App\Models\User;
use App\Services\BannerImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ManualReviewsTest extends TestCase
{
    use RefreshDatabase;

    private BusinessUnit $syihabBu;

    private BusinessUnit $secondBu;

    private User $marketingUser;

    private GoogleReviewLocation $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
        config(['media-library.disk_name' => 'public']);
        Storage::fake('public');

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $manageReviews = Permission::firstOrCreate(['name' => 'manage-google-reviews', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => 'marketing', 'guard_name' => 'web']);
        $role->syncPermissions([$accessCsChat, $manageReviews]);

        $this->marketingUser = User::factory()->create();
        $this->marketingUser->assignRole($role);

        $this->syihabBu = BusinessUnit::where('code', 'syihab')->first()
            ?? BusinessUnit::create([
                'code' => 'syihab',
                'name' => 'Syihab Store',
                'mobile_display_name' => 'Syihab Store',
                'is_active' => true,
            ]);

        $this->secondBu = BusinessUnit::where('code', 'second')->first()
            ?? BusinessUnit::create([
                'code' => 'second',
                'name' => 'GSK Second',
                'mobile_display_name' => 'GSK Second',
                'mobile_category' => 'SECOND',
                'is_active' => true,
            ]);

        $this->location = GoogleReviewLocation::create([
            'business_unit_id' => $this->syihabBu->id,
            'name' => 'Syihab Banjarmasin',
            'city' => 'Banjarmasin',
            'place_id' => 'ChIJManualTest01',
            'rating' => 4.9,
            'user_rating_count' => 150,
            'is_active' => true,
            'last_synced_at' => now(),
            'last_sync_status' => 'ok',
        ]);
    }

    public function test_manual_review_crud_and_public_api_filters_without_distorting_google_rating(): void
    {
        // 1. Seed 1 review hasil sync Google
        $googleRev = GoogleReview::create([
            'google_review_location_id' => $this->location->id,
            'business_unit_id' => $this->syihabBu->id,
            'google_review_id' => 'places/ChIJManualTest01/reviews/g-1',
            'source' => 'google',
            'author_name' => 'Reviewer Google',
            'rating' => 5,
            'text' => 'Mantap pelayanan cabang.',
            'published_at' => now()->subDay(),
            'is_visible' => true,
        ]);

        // 2. Buat review manual tanpa lokasi cabang (online) + tanpa file tmp sandbox
        $this->actingAs($this->marketingUser)
            ->post('/crm/google-reviews/reviews', [
                'author_name' => 'Rizky Pratama',
                'rating' => 5,
                'source' => 'whatsapp',
                'product_name' => 'iPhone 15 Pro Max 256GB',
                'business_unit_id' => $this->syihabBu->id,
                'text' => 'Barang ori segel resmi, respon CS super cepat!',
                'published_at' => now()->format('Y-m-d'),
                'is_visible' => true,
                'is_featured' => true,
            ])
            ->assertRedirect();

        $manualRev = GoogleReview::where('source', 'whatsapp')->first();
        $this->assertNotNull($manualRev);
        $this->assertTrue($manualRev->isManual());
        $this->assertNull($manualRev->google_review_location_id);

        // Simpan foto contoh via BannerImageService (dir = reviews) ke field photos untuk verifikasi API has_photo
        $manualRev->update([
            'photos' => ['https://media.test/reviews/review-sample-1.webp'],
        ]);

        // 3. Cek endpoint /api/v1/public/google-reviews dan alias /api/v1/public/reviews
        $allResp = $this->getJson('/api/v1/public/google-reviews?business_unit=syihab');
        $allResp->assertOk()
            ->assertJsonPath('summary.average_rating', 4.9)
            ->assertJsonPath('summary.total_reviews', 150)
            ->assertJsonPath('summary.manual_reviews_count', 1)
            ->assertJsonCount(2, 'reviews')
            ->assertJsonPath('reviews.0.id', $manualRev->id)
            ->assertJsonPath('reviews.0.is_manual', true)
            ->assertJsonPath('reviews.0.source', 'whatsapp')
            ->assertJsonPath('reviews.0.source_label', 'Testimoni WhatsApp')
            ->assertJsonPath('reviews.0.product_name', 'iPhone 15 Pro Max 256GB')
            ->assertJsonPath('reviews.0.photos.0', 'https://media.test/reviews/review-sample-1.webp');

        // Filter ?source=manual&has_photo=1 lewat alias /api/v1/public/reviews
        $this->getJson('/api/v1/public/reviews?source=manual&has_photo=1')
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.id', $manualRev->id);

        // Filter ?source=google hanya mengembalikan ulasan Google
        $this->getJson('/api/v1/public/reviews?source=google')
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.id', $googleRev->id)
            ->assertJsonPath('reviews.0.is_manual', false);

        // 4. Update review manual (pertahankan existing_photos)
        $this->actingAs($this->marketingUser)
            ->post('/crm/google-reviews/reviews/' . $manualRev->id, [
                'author_name' => 'Rizky P.',
                'rating' => 5,
                'source' => 'instagram',
                'product_name' => 'iPhone 16 Pro Max 256GB',
                'business_unit_id' => $this->secondBu->id,
                'text' => 'Sudah update testimoni Instagram.',
                'existing_photos' => ['https://media.test/reviews/review-sample-1.webp'],
                'is_visible' => true,
                'is_featured' => true,
            ])
            ->assertRedirect();

        $manualRev->refresh();
        $this->assertSame('instagram', $manualRev->source);
        $this->assertSame('iPhone 16 Pro Max 256GB', $manualRev->product_name);
        $this->assertSame($this->secondBu->id, $manualRev->business_unit_id);
        $this->assertSame(['https://media.test/reviews/review-sample-1.webp'], $manualRev->photos);

        // Filter business_unit=second tetap mengembalikan review manual walau tanpa google_review_location_id
        $this->getJson('/api/v1/public/reviews?business_unit=second')
            ->assertOk()
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.id', $manualRev->id);

        // 5. Sync Google tidak menghapus atau menimpa review manual
        config()->set('services.google_places.api_key', 'AIzaTestKey');
        Http::fake([
            'https://places.googleapis.com/v1/places/ChIJManualTest01*' => Http::response([
                'id' => 'ChIJManualTest01',
                'rating' => 4.9,
                'userRatingCount' => 151,
                'reviews' => [],
            ], 200),
        ]);

        $this->actingAs($this->marketingUser)
            ->postJson('/crm/google-reviews/locations/' . $this->location->id . '/sync')
            ->assertOk();

        $this->assertDatabaseHas('google_reviews', ['id' => $manualRev->id, 'source' => 'instagram']);

        // 6. Hapus ulasan Google harus ditolak (422), hapus manual berhasil
        $this->actingAs($this->marketingUser)
            ->deleteJson('/crm/google-reviews/reviews/' . $googleRev->id)
            ->assertStatus(422);

        $this->assertDatabaseHas('google_reviews', ['id' => $googleRev->id]);

        $this->actingAs($this->marketingUser)
            ->deleteJson('/crm/google-reviews/reviews/' . $manualRev->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('google_reviews', ['id' => $manualRev->id]);
    }

    public function test_banner_image_service_stores_review_images_in_custom_directory(): void
    {
        $service = app(BannerImageService::class);
        $img = imagecreatetruecolor(200, 120);
        $tmpFile = storage_path('framework/testing_review_upload.jpg');
        imagejpeg($img, $tmpFile, 90);
        imagedestroy($img);

        $uploaded = new UploadedFile($tmpFile, 'testimoni.jpg', 'image/jpeg', null, true);
        $url = $service->storeCompressed($uploaded, 'public', 'reviews', 'review');

        @unlink($tmpFile);

        $this->assertStringContainsString('/reviews/review-', $url);
    }

    public function test_bulk_screenshot_upload_creates_multiple_reviews_and_exposes_in_public_api(): void
    {
        // Pastikan route menolak request tanpa screenshots (validasi aktif)
        $this->actingAs($this->marketingUser)
            ->postJson('/crm/google-reviews/reviews/bulk-screenshots', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['screenshots']);

        $tmp1 = storage_path('framework/testing_ss_1.jpg');
        $tmp2 = storage_path('framework/testing_ss_2.jpg');

        $img1 = imagecreatetruecolor(240, 420);
        imagejpeg($img1, $tmp1, 90);
        imagedestroy($img1);

        $img2 = imagecreatetruecolor(240, 420);
        imagejpeg($img2, $tmp2, 90);
        imagedestroy($img2);

        $file1 = new UploadedFile($tmp1, 'ss1.jpg', 'image/jpeg', null, true);
        $file2 = new UploadedFile($tmp2, 'ss2.jpg', 'image/jpeg', null, true);

        // Windows sandbox membuat is_readable() false di Symfony FileinfoMimeTypeGuesser saat HTTP upload;
        // eksekusi controller secara langsung menggunakan file nyata agar tetap menguji kompresi BannerImageService & simpan DB.
        $request = \Mockery::mock(\Illuminate\Http\Request::class)->makePartial();
        $request->initialize(
            [],
            [
                'source' => 'google_screenshot',
                'google_review_location_id' => $this->location->id,
                'rating' => 5,
                'is_visible' => true,
            ],
            [],
            [],
            ['screenshots' => [$file1, $file2]],
            ['HTTP_ACCEPT' => 'application/json']
        );
        $request->shouldReceive('validate')->once()->andReturn([
            'source' => 'google_screenshot',
            'google_review_location_id' => $this->location->id,
            'rating' => 5,
            'is_visible' => true,
        ]);

        $controller = app(\App\Http\Controllers\Crm\GoogleReviewController::class);
        $resp = $controller->storeBulkScreenshots(
            $request,
            app(\App\Services\GoogleReviewService::class),
            app(BannerImageService::class)
        );

        @unlink($tmp1);
        @unlink($tmp2);

        $this->assertSame(200, $resp->getStatusCode());
        $payload = $resp->getData(true);
        $this->assertTrue($payload['success']);
        $this->assertSame(2, $payload['created_count']);

        $created = GoogleReview::where('source', 'google_screenshot')->get();
        $this->assertCount(2, $created);
        foreach ($created as $rev) {
            $this->assertSame('Screenshot Syihab Banjarmasin', $rev->author_name);
            $this->assertSame($this->syihabBu->id, $rev->business_unit_id);
            $this->assertCount(1, $rev->normalizedPhotos());
            $this->assertStringContainsString('/reviews/screenshots/review-ss-', $rev->normalizedPhotos()[0]);
        }

        // Endpoint publik mengekspos screenshot-only reviews dengan flag is_screenshot_only = true
        $publicResp = $this->getJson('/api/v1/public/reviews?source=google_screenshot&has_photo=1');
        $publicResp->assertOk()
            ->assertJsonCount(2, 'reviews')
            ->assertJsonPath('reviews.0.is_screenshot_only', true)
            ->assertJsonPath('reviews.0.source', 'google_screenshot');

        // Edit screenshot-only review tanpa teks tetap diizinkan
        $first = $created->first();
        $this->actingAs($this->marketingUser)
            ->post('/crm/google-reviews/reviews/' . $first->id, [
                'author_name' => 'Review Cabang BJM',
                'rating' => 5,
                'source' => 'google_screenshot',
                'text' => '',
                'existing_photos' => $first->normalizedPhotos(),
                'is_visible' => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Review Cabang BJM', $first->fresh()->author_name);
    }
}
