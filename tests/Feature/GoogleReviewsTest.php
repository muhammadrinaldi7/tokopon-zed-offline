<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\GoogleReview;
use App\Models\GoogleReviewLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class GoogleReviewsTest extends TestCase
{
    use RefreshDatabase;

    private BusinessUnit $syihabBu;

    private BusinessUnit $secondBu;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $accessCsChat = Permission::firstOrCreate(['name' => 'access-cs-chat', 'guard_name' => 'web']);
        $manageReviews = Permission::firstOrCreate(['name' => 'manage-google-reviews', 'guard_name' => 'web']);
        $csRole = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $csRole->syncPermissions([$accessCsChat, $manageReviews]);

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
    }

    public function test_sync_fetches_places_api_stores_reviews_and_serves_cached_public_endpoint(): void
    {
        config()->set('services.google_places.api_key', 'AIzaTestGooglePlacesKey999');

        GoogleReviewLocation::create([
            'business_unit_id' => $this->syihabBu->id,
            'name' => 'Syihab Store Banjarmasin',
            'city' => 'Banjarmasin',
            'place_id' => 'ChIJSyihabBjm01',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        GoogleReviewLocation::create([
            'business_unit_id' => $this->secondBu->id,
            'name' => 'GSK Banjarbaru',
            'city' => 'Banjarbaru',
            'place_id' => 'ChIJGskBjb02',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        Http::fake([
            'https://places.googleapis.com/v1/places/ChIJSyihabBjm01*' => Http::response([
                'id' => 'ChIJSyihabBjm01',
                'displayName' => ['text' => 'Syihab Store Banjarmasin', 'languageCode' => 'id'],
                'formattedAddress' => 'Jl. Ahmad Yani KM 5, Banjarmasin',
                'rating' => 4.9,
                'userRatingCount' => 200,
                'googleMapsUri' => 'https://maps.google.com/?cid=101',
                'reviews' => [
                    [
                        'name' => 'places/ChIJSyihabBjm01/reviews/rev-1',
                        'rating' => 5,
                        'text' => ['text' => 'Pelayanan cepat, iPhone garansi resmi aman.', 'languageCode' => 'id'],
                        'authorAttribution' => [
                            'displayName' => 'Ahmad Fauzi',
                            'uri' => 'https://www.google.com/maps/contrib/1',
                            'photoUri' => 'https://lh3.googleusercontent.com/a/avatar1',
                        ],
                        'relativePublishTimeDescription' => 'seminggu lalu',
                        'publishTime' => '2026-12-10T08:00:00Z',
                    ],
                ],
            ], 200),
            'https://places.googleapis.com/v1/places/ChIJGskBjb02*' => Http::response([
                'id' => 'ChIJGskBjb02',
                'displayName' => ['text' => 'GSK Banjarbaru', 'languageCode' => 'id'],
                'formattedAddress' => 'Jl. Panglima Batur, Banjarbaru',
                'rating' => 4.7,
                'userRatingCount' => 100,
                'googleMapsUri' => 'https://maps.google.com/?cid=202',
                'reviews' => [
                    [
                        'name' => 'places/ChIJGskBjb02/reviews/rev-2',
                        'rating' => 5,
                        'text' => ['text' => 'Unit second mulus BH tinggi dan bisa tukar tambah!', 'languageCode' => 'id'],
                        'authorAttribution' => [
                            'displayName' => 'Rizky Pratama',
                        ],
                        'relativePublishTimeDescription' => '2 minggu lalu',
                        'publishTime' => '2026-12-03T10:30:00Z',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('google-reviews:sync --force')
            ->assertSuccessful();

        Http::assertSent(function ($request) {
            $fieldMask = implode(',', (array) $request->header('X-Goog-FieldMask'));

            return $request->hasHeader('X-Goog-Api-Key', 'AIzaTestGooglePlacesKey999')
                && $request->hasHeader('X-Goog-FieldMask')
                && str_contains($fieldMask, 'reviews');
        });

        $this->assertDatabaseCount('google_reviews', 2);

        $response = $this->getJson('/api/v1/public/google-reviews');

        $response->assertOk()
            ->assertHeader('Cache-Control')
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_branches', 2)
            ->assertJsonPath('summary.total_reviews', 300)
            ->assertJsonPath('summary.average_rating', 4.83)
            ->assertJsonPath('meta.source', 'google_places_api')
            ->assertJsonCount(2, 'branches')
            ->assertJsonCount(2, 'reviews')
            ->assertJsonPath('reviews.0.author_name', 'Ahmad Fauzi');

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=300', $cacheControl);
        $this->assertStringContainsString('public', $cacheControl);
    }

    public function test_public_api_supports_filters_and_mobile_alias(): void
    {
        $syihabLoc = GoogleReviewLocation::create([
            'business_unit_id' => $this->syihabBu->id,
            'name' => 'Syihab Banjarmasin',
            'city' => 'Banjarmasin',
            'place_id' => 'ChIJSyihab01',
            'rating' => 4.9,
            'user_rating_count' => 120,
            'is_active' => true,
            'last_synced_at' => now(),
        ]);

        $secondLoc = GoogleReviewLocation::create([
            'business_unit_id' => $this->secondBu->id,
            'name' => 'GSK Banjarbaru',
            'city' => 'Banjarbaru',
            'place_id' => 'ChIJGsk01',
            'rating' => 4.8,
            'user_rating_count' => 80,
            'is_active' => true,
            'last_synced_at' => now(),
        ]);

        GoogleReview::create([
            'google_review_location_id' => $syihabLoc->id,
            'google_review_id' => 'rev-s1',
            'author_name' => 'Siti Aisyah',
            'rating' => 5,
            'text' => 'Mantap pelayanan ramah.',
            'published_at' => now()->subDays(1),
            'is_visible' => true,
        ]);

        GoogleReview::create([
            'google_review_location_id' => $secondLoc->id,
            'google_review_id' => 'rev-g1',
            'author_name' => 'Budi Santoso',
            'rating' => 4,
            'text' => null,
            'published_at' => now()->subDays(2),
            'is_visible' => true,
        ]);

        GoogleReview::create([
            'google_review_location_id' => $secondLoc->id,
            'google_review_id' => 'rev-g2',
            'author_name' => 'Dewi Lestari',
            'rating' => 5,
            'text' => 'Trade in iPhone prosesnya cepat.',
            'published_at' => now()->subHours(5),
            'is_visible' => true,
        ]);

        // Filter business_unit=second + with_text_only=1
        $this->getJson('/api/v1/public/google-reviews?business_unit=second&with_text_only=1&min_rating=5')
            ->assertOk()
            ->assertJsonPath('summary.total_branches', 1)
            ->assertJsonPath('summary.total_reviews', 80)
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.author_name', 'Dewi Lestari');

        // Filter kota + alias mobile endpoint
        $this->getJson('/api/v1/mobile/google-reviews?city=Banjarmasin')
            ->assertOk()
            ->assertJsonPath('summary.total_branches', 1)
            ->assertJsonCount(1, 'reviews')
            ->assertJsonPath('reviews.0.author_name', 'Siti Aisyah');
    }

    public function test_sync_respects_cache_ttl_and_preserves_existing_reviews_when_google_fails(): void
    {
        config()->set('services.google_places.api_key', 'AIzaTestGooglePlacesKey999');

        $location = GoogleReviewLocation::create([
            'business_unit_id' => $this->syihabBu->id,
            'name' => 'Syihab Martapura',
            'city' => 'Martapura',
            'place_id' => 'ChIJMartapura01',
            'is_active' => true,
        ]);

        Http::fake([
            'https://places.googleapis.com/v1/places/ChIJMartapura01*' => Http::sequence()
                ->push([
                    'id' => 'ChIJMartapura01',
                    'displayName' => ['text' => 'Syihab Martapura'],
                    'rating' => 4.9,
                    'userRatingCount' => 55,
                    'reviews' => [
                        [
                            'name' => 'places/ChIJMartapura01/reviews/r1',
                            'rating' => 5,
                            'text' => ['text' => 'Recommended store!'],
                            'authorAttribution' => ['displayName' => 'Hendra'],
                            'publishTime' => '2026-12-11T09:00:00Z',
                        ],
                    ],
                ], 200)
                ->push([
                    'error' => ['message' => 'Internal error from Google'],
                ], 500),
        ]);

        // Sinkronisasi pertama
        $this->artisan('google-reviews:sync --force')->assertSuccessful();
        Http::assertSentCount(1);

        // Sinkronisasi kedua tanpa --force harus skip karena masih dalam batas TTL
        $this->artisan('google-reviews:sync')->assertSuccessful();
        Http::assertSentCount(1);

        // Sinkronisasi ketiga dengan --force memicu respons HTTP 500 -> ulasan lama wajib tetap utuh
        $this->artisan('google-reviews:sync --force')->assertSuccessful();

        $location->refresh();
        $this->assertSame('error', $location->last_sync_status);
        $this->assertStringContainsString('Internal error from Google', (string) $location->last_sync_error);
        $this->assertSame(1, GoogleReview::where('google_review_location_id', $location->id)->count());
    }

    public function test_crm_routes_manage_locations_and_preserve_curation_across_resync(): void
    {
        config()->set('services.google_places.api_key', 'AIzaTestGooglePlacesKey999');

        $csUser = User::create([
            'name' => 'CS Manager',
            'email' => 'cs.manager@tokopon.internal',
            'password' => bcrypt('secret123'),
            'business_unit_id' => $this->syihabBu->id,
        ]);
        $csUser->assignRole('cs');

        $this->actingAs($csUser)
            ->get(route('crm.google-reviews'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('GoogleReviews/Index'));

        Http::fake([
            'https://places.googleapis.com/v1/places/ChIJCustom01*' => Http::response([
                'id' => 'ChIJCustom01',
                'displayName' => ['text' => 'Syihab Sampit'],
                'rating' => 5.0,
                'userRatingCount' => 42,
                'reviews' => [
                    [
                        'name' => 'places/ChIJCustom01/reviews/rev-curated',
                        'rating' => 5,
                        'text' => ['text' => 'Staf sangat membantu memilih HP.'],
                        'authorAttribution' => ['displayName' => 'Nadia Putri'],
                        'publishTime' => '2026-12-12T10:00:00Z',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($csUser)
            ->post(route('crm.google-reviews.locations.store'), [
                'name' => 'Syihab Store Sampit',
                'city' => 'Sampit',
                'place_id' => 'places/ChIJCustom01',
                'business_unit_id' => $this->syihabBu->id,
                'is_active' => true,
                'sync_now' => true,
            ])
            ->assertRedirect();

        $location = GoogleReviewLocation::where('place_id', 'ChIJCustom01')->firstOrFail();
        $review = GoogleReview::where('google_review_location_id', $location->id)->firstOrFail();

        // Pastikan tampil di endpoint publik awal
        $this->getJson('/api/v1/public/google-reviews')
            ->assertOk()
            ->assertJsonCount(1, 'reviews');

        // Sembunyikan ulasan via CRM -> cache langsung terinvalidasi
        $this->actingAs($csUser)
            ->postJson(route('crm.google-reviews.reviews.toggle-visibility', $review))
            ->assertOk()
            ->assertJsonPath('is_visible', false);

        $this->getJson('/api/v1/public/google-reviews')
            ->assertOk()
            ->assertJsonCount(0, 'reviews');

        // Tampilkan lagi + tandai sebagai Featured
        $this->actingAs($csUser)
            ->postJson(route('crm.google-reviews.reviews.toggle-visibility', $review))
            ->assertOk()
            ->assertJsonPath('is_visible', true);

        $this->actingAs($csUser)
            ->postJson(route('crm.google-reviews.reviews.toggle-featured', $review))
            ->assertOk()
            ->assertJsonPath('is_featured', true);

        // Sinkron ulang -> kurasi admin (is_visible & is_featured) wajib tetap terjaga
        $this->artisan('google-reviews:sync --force')->assertSuccessful();

        $review->refresh();
        $this->assertTrue($review->is_visible);
        $this->assertTrue($review->is_featured);

        // Hapus lokasi
        $this->actingAs($csUser)
            ->delete(route('crm.google-reviews.locations.destroy', $location))
            ->assertRedirect();

        $this->assertDatabaseMissing('google_review_locations', ['id' => $location->id]);
    }

    public function test_bootstrap_locations_from_env_when_table_is_empty(): void
    {
        config()->set('services.google_places.api_key', '');
        config()->set(
            'services.google_places.default_place_ids',
            'Syihab Banjarmasin|ChIJBoot01|Banjarmasin,GSK Banjarbaru|ChIJBoot02|Banjarbaru'
        );

        $response = $this->getJson('/api/v1/public/google-reviews');

        $response->assertOk()
            ->assertJsonPath('summary.total_branches', 2);

        $this->assertDatabaseHas('google_review_locations', [
            'place_id' => 'ChIJBoot01',
            'name' => 'Syihab Banjarmasin',
            'city' => 'Banjarmasin',
        ]);
        $this->assertDatabaseHas('google_review_locations', [
            'place_id' => 'ChIJBoot02',
            'name' => 'GSK Banjarbaru',
            'city' => 'Banjarbaru',
        ]);
    }
}
