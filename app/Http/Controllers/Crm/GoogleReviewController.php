<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\BusinessUnit;
use App\Models\GoogleReview;
use App\Models\GoogleReviewLocation;
use App\Models\Warehouse;
use App\Services\BannerImageService;
use App\Services\GoogleReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GoogleReviewController extends Controller
{
    public function index(Request $request, GoogleReviewService $googleReviewService): Response
    {
        $googleReviewService->bootstrapLocationsFromEnvIfEmpty();

        $locationIdFilter = $request->query('location_id', '');
        $ratingFilter = $request->query('rating', '');
        $visibilityFilter = (string) $request->query('visibility', 'all');
        if (!in_array($visibilityFilter, ['all', 'visible', 'hidden', 'featured'], true)) {
            $visibilityFilter = 'all';
        }
        $sourceFilter = strtolower(trim((string) $request->query('source', 'all')));
        $allowedSourceFilters = array_merge(['all', 'manual'], array_keys(GoogleReview::SOURCE_LABELS));
        if (!in_array($sourceFilter, $allowedSourceFilters, true)) {
            $sourceFilter = 'all';
        }
        $searchFilter = trim((string) $request->query('search', ''));
        $tabFilter = (string) $request->query('tab', 'locations');
        if (!in_array($tabFilter, ['locations', 'reviews', 'settings'], true)) {
            $tabFilter = 'locations';
        }

        $locations = collect();
        if (Schema::hasTable('google_review_locations')) {
            $locations = GoogleReviewLocation::query()
                ->with([
                    'businessUnit:id,name,code,mobile_display_name',
                    'warehouse:id,name,city,business_unit_id',
                ])
                ->withCount(['reviews', 'visibleReviews'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (GoogleReviewLocation $loc) => [
                    'id' => $loc->id,
                    'business_unit_id' => $loc->business_unit_id,
                    'business_unit_name' => $loc->businessUnit?->mobile_display_name ?: $loc->businessUnit?->name,
                    'business_unit_code' => $loc->businessUnit?->code,
                    'warehouse_id' => $loc->warehouse_id,
                    'warehouse_name' => $loc->warehouse?->name,
                    'name' => $loc->name,
                    'city' => $loc->city,
                    'place_id' => $loc->place_id,
                    'google_maps_uri' => $loc->resolvedGoogleMapsUri(),
                    'write_review_uri' => $loc->resolvedWriteReviewUri(),
                    'formatted_address' => $loc->formatted_address,
                    'rating' => $loc->rating !== null ? (float) $loc->rating : null,
                    'user_rating_count' => (int) ($loc->user_rating_count ?? 0),
                    'reviews_count' => (int) ($loc->reviews_count ?? 0),
                    'visible_reviews_count' => (int) ($loc->visible_reviews_count ?? 0),
                    'is_active' => (bool) $loc->is_active,
                    'sort_order' => (int) $loc->sort_order,
                    'last_synced_at' => $loc->last_synced_at?->toIso8601String(),
                    'last_synced_human' => $loc->last_synced_at?->diffForHumans(),
                    'last_sync_status' => $loc->last_sync_status,
                    'last_sync_error' => $loc->last_sync_error,
                ])
                ->values();
        }

        $reviews = [
            'data' => [],
            'current_page' => 1,
            'last_page' => 1,
            'total' => 0,
            'from' => null,
            'to' => null,
            'links' => [],
        ];

        $storedReviewsCount = 0;
        $hiddenReviewsCount = 0;
        $manualReviewsCount = 0;

        if (Schema::hasTable('google_reviews')) {
            $hasSourceCol = Schema::hasColumn('google_reviews', 'source');
            $hasBuCol = Schema::hasColumn('google_reviews', 'business_unit_id');

            $storedReviewsCount = GoogleReview::count();
            $hiddenReviewsCount = GoogleReview::where('is_visible', false)->count();
            $manualReviewsCount = $hasSourceCol ? GoogleReview::where('source', '!=', 'google')->count() : 0;

            $withRelations = [
                'location:id,name,city,place_id,google_maps_uri,business_unit_id',
                'location.businessUnit:id,name,code,mobile_display_name',
            ];
            if ($hasBuCol) {
                $withRelations[] = 'businessUnit:id,name,code,mobile_display_name';
            }

            $reviewsQuery = GoogleReview::query()
                ->with($withRelations)
                ->when(is_numeric($locationIdFilter) && (int) $locationIdFilter > 0, fn ($q) => $q->where('google_review_location_id', (int) $locationIdFilter))
                ->when(is_numeric($ratingFilter) && (int) $ratingFilter >= 1, fn ($q) => $q->where('rating', (int) $ratingFilter))
                ->when($visibilityFilter === 'visible', fn ($q) => $q->where('is_visible', true))
                ->when($visibilityFilter === 'hidden', fn ($q) => $q->where('is_visible', false))
                ->when($visibilityFilter === 'featured', fn ($q) => $q->where('is_featured', true))
                ->when($hasSourceCol && $sourceFilter === 'google', fn ($q) => $q->where('source', 'google'))
                ->when($hasSourceCol && $sourceFilter === 'manual', fn ($q) => $q->where('source', '!=', 'google'))
                ->when(
                    $hasSourceCol && !in_array($sourceFilter, ['all', 'google', 'manual'], true),
                    fn ($q) => $q->where('source', $sourceFilter)
                )
                ->when($searchFilter !== '', function ($q) use ($searchFilter) {
                    $q->where(function ($sub) use ($searchFilter) {
                        $sub->where('author_name', 'like', "%{$searchFilter}%")
                            ->orWhere('text', 'like', "%{$searchFilter}%")
                            ->orWhere('product_name', 'like', "%{$searchFilter}%");
                    });
                })
                ->orderByDesc('is_featured')
                ->orderByDesc('published_at')
                ->orderByDesc('id');

            $reviews = $reviewsQuery->paginate(12)->withQueryString()->through(function (GoogleReview $rev) {
                $loc = $rev->location;
                $bu = $rev->businessUnit ?: $loc?->businessUnit;
                $photos = $rev->normalizedPhotos();

                return [
                    'id' => $rev->id,
                    'google_review_location_id' => $rev->google_review_location_id,
                    'business_unit_id' => $rev->business_unit_id ?: $loc?->business_unit_id,
                    'location_name' => $loc?->name ?: ($rev->isManual() ? 'Umum / Online' : 'Cabang'),
                    'location_city' => $loc?->city,
                    'business_unit_name' => $bu?->mobile_display_name ?: $bu?->name,
                    'source' => $rev->source ?: 'google',
                    'source_label' => $rev->sourceLabel(),
                    'is_manual' => $rev->isManual(),
                    'product_name' => $rev->product_name,
                    'author_name' => $rev->author_name,
                    'author_uri' => $rev->author_uri,
                    'author_photo_uri' => $rev->author_photo_uri,
                    'rating' => (int) $rev->rating,
                    'text' => $rev->text,
                    'photos' => $photos,
                    'relative_publish_time_description' => $rev->relative_publish_time_description,
                    'published_at' => $rev->published_at?->toIso8601String(),
                    'published_date' => $rev->published_at?->format('Y-m-d'),
                    'published_human' => $rev->published_at?->diffForHumans(),
                    'google_maps_uri' => $rev->google_maps_uri ?: $loc?->resolvedGoogleMapsUri(),
                    'is_visible' => (bool) $rev->is_visible,
                    'is_featured' => (bool) $rev->is_featured,
                ];
            });
        }

        // Hitung ringkasan gabungan cabang aktif
        $activeLocations = $locations->where('is_active', true);
        $weightedSum = 0.0;
        $weightedCount = 0;
        $simpleRatings = [];
        foreach ($activeLocations as $loc) {
            if ($loc['rating'] !== null) {
                $simpleRatings[] = (float) $loc['rating'];
                if ($loc['user_rating_count'] > 0) {
                    $weightedSum += ((float) $loc['rating']) * ((int) $loc['user_rating_count']);
                    $weightedCount += (int) $loc['user_rating_count'];
                }
            }
        }
        $avgRating = $weightedCount > 0
            ? round($weightedSum / $weightedCount, 2)
            : (!empty($simpleRatings) ? round(array_sum($simpleRatings) / count($simpleRatings), 2) : 0.0);

        $warehouses = Schema::hasTable('warehouses')
            ? Warehouse::query()
                ->where(function ($q) {
                    $q->where('is_online_store', true)
                        ->orWhere('allow_store_pickup', true)
                        ->orWhere('allow_online_delivery', true);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'city', 'business_unit_id'])
            : collect();

        return Inertia::render('GoogleReviews/Index', [
            'locations' => $locations,
            'reviews' => $reviews,
            'summary' => [
                'average_rating' => $avgRating,
                'total_google_reviews' => (int) $activeLocations->sum('user_rating_count'),
                'active_branches_count' => $activeLocations->count(),
                'total_branches_count' => $locations->count(),
                'stored_reviews_count' => $storedReviewsCount,
                'hidden_reviews_count' => $hiddenReviewsCount,
                'manual_reviews_count' => $manualReviewsCount,
            ],
            'settings' => $googleReviewService->getSettings(),
            'warehouses' => $warehouses,
            'businessUnitsList' => Schema::hasTable('business_units')
                ? BusinessUnit::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'mobile_display_name'])
                : collect(),
            'sourceOptions' => GoogleReview::SOURCE_LABELS,
            'filters' => [
                'tab' => $tabFilter,
                'location_id' => (string) $locationIdFilter,
                'rating' => (string) $ratingFilter,
                'visibility' => $visibilityFilter,
                'source' => $sourceFilter,
                'search' => $searchFilter,
            ],
            'endpoints' => [
                'public_url' => url('/api/v1/public/google-reviews'),
                'public_reviews_url' => url('/api/v1/public/reviews'),
                'mobile_url' => url('/api/v1/mobile/google-reviews'),
            ],
        ]);
    }

    public function storeLocation(Request $request, GoogleReviewService $googleReviewService): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'place_id' => 'required|string|max:255',
            'city' => 'nullable|string|max:100',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'google_maps_uri' => 'nullable|url|max:500',
            'write_review_uri' => 'nullable|url|max:500',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'boolean',
            'sync_now' => 'boolean',
        ]);

        $placeId = GoogleReviewLocation::normalizePlaceId($validated['place_id']);
        if ($placeId === '') {
            throw ValidationException::withMessages(['place_id' => 'Google Place ID wajib diisi.']);
        }

        if (GoogleReviewLocation::where('place_id', $placeId)->exists()) {
            throw ValidationException::withMessages(['place_id' => 'Place ID ini sudah terdaftar di daftar cabang.']);
        }

        $location = GoogleReviewLocation::create([
            'name' => trim($validated['name']),
            'place_id' => $placeId,
            'city' => !empty($validated['city']) ? trim($validated['city']) : null,
            'business_unit_id' => !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null,
            'warehouse_id' => !empty($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
            'google_maps_uri' => !empty($validated['google_maps_uri']) ? trim($validated['google_maps_uri']) : null,
            'write_review_uri' => !empty($validated['write_review_uri'])
                ? trim($validated['write_review_uri'])
                : 'https://search.google.com/local/writereview?placeid=' . rawurlencode($placeId),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $googleReviewService->bumpCacheVersion();

        $message = "Cabang '{$location->name}' berhasil ditambahkan.";
        if (!empty($validated['sync_now']) && !empty($googleReviewService->getApiKeyInfo()['key'])) {
            $syncRes = $googleReviewService->syncLocation($location);
            $message .= !empty($syncRes['success'])
                ? " Berhasil sinkron {$syncRes['reviews_upserted']} ulasan."
                : ' Namun sinkronisasi awal gagal: ' . ($syncRes['message'] ?? 'Unknown error');
        }

        return redirect()->back()->with('success', $message);
    }

    public function updateLocation(
        Request $request,
        GoogleReviewLocation $location,
        GoogleReviewService $googleReviewService
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'place_id' => 'required|string|max:255',
            'city' => 'nullable|string|max:100',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'google_maps_uri' => 'nullable|url|max:500',
            'write_review_uri' => 'nullable|url|max:500',
            'sort_order' => 'nullable|integer|min:0|max:9999',
            'is_active' => 'boolean',
        ]);

        $placeId = GoogleReviewLocation::normalizePlaceId($validated['place_id']);
        if ($placeId === '') {
            throw ValidationException::withMessages(['place_id' => 'Google Place ID wajib diisi.']);
        }

        $duplicate = GoogleReviewLocation::where('place_id', $placeId)
            ->where('id', '!=', $location->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['place_id' => 'Place ID ini sudah dipakai cabang lain.']);
        }

        $location->update([
            'name' => trim($validated['name']),
            'place_id' => $placeId,
            'city' => !empty($validated['city']) ? trim($validated['city']) : null,
            'business_unit_id' => !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null,
            'warehouse_id' => !empty($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
            'google_maps_uri' => !empty($validated['google_maps_uri']) ? trim($validated['google_maps_uri']) : null,
            'write_review_uri' => !empty($validated['write_review_uri'])
                ? trim($validated['write_review_uri'])
                : 'https://search.google.com/local/writereview?placeid=' . rawurlencode($placeId),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $googleReviewService->bumpCacheVersion();

        return redirect()->back()->with('success', "Data cabang '{$location->name}' berhasil diperbarui.");
    }

    public function destroyLocation(
        GoogleReviewLocation $location,
        GoogleReviewService $googleReviewService
    ): RedirectResponse {
        $name = $location->name;
        $location->delete();
        $googleReviewService->bumpCacheVersion();

        return redirect()->back()->with('success', "Cabang '{$name}' dan ulasannya telah dihapus.");
    }

    public function syncLocation(
        GoogleReviewLocation $location,
        GoogleReviewService $googleReviewService
    ): JsonResponse {
        $res = $googleReviewService->syncLocation($location);

        if (!empty($res['success'])) {
            return response()->json($res);
        }

        $status = !empty($res['skipped']) ? 422 : 502;

        return response()->json($res, $status);
    }

    public function syncAll(Request $request, GoogleReviewService $googleReviewService): JsonResponse
    {
        if (empty($googleReviewService->getApiKeyInfo()['key'])) {
            return response()->json([
                'success' => false,
                'message' => 'GOOGLE_PLACES_API_KEY belum dikonfigurasi di .env atau tab Konfigurasi Sinkronisasi.',
            ], 422);
        }

        $force = $request->boolean('force', true);
        $summary = $googleReviewService->syncAllActive($force);

        $message = sprintf(
            'Sinkronisasi selesai: %d cabang diperbarui (%d ulasan), %d dilewati, %d gagal.',
            $summary['synced'],
            $summary['reviews_upserted'],
            $summary['skipped'],
            $summary['failed']
        );

        return response()->json(array_merge($summary, [
            'success' => $summary['failed'] === 0,
            'message' => $message,
        ]), $summary['failed'] > 0 && $summary['synced'] === 0 ? 502 : 200);
    }

    public function toggleReviewVisibility(
        GoogleReview $review,
        GoogleReviewService $googleReviewService
    ): JsonResponse {
        $review->update(['is_visible' => !$review->is_visible]);
        $googleReviewService->bumpCacheVersion();

        return response()->json([
            'success' => true,
            'is_visible' => (bool) $review->is_visible,
            'message' => $review->is_visible
                ? 'Ulasan ditampilkan ke API publik & website.'
                : 'Ulasan disembunyikan dari API publik & website.',
        ]);
    }

    public function toggleReviewFeatured(
        GoogleReview $review,
        GoogleReviewService $googleReviewService
    ): JsonResponse {
        $review->update(['is_featured' => !$review->is_featured]);
        $googleReviewService->bumpCacheVersion();

        return response()->json([
            'success' => true,
            'is_featured' => (bool) $review->is_featured,
            'message' => $review->is_featured
                ? 'Ulasan ditandai sebagai Sorotan (tampil paling atas).'
                : 'Status Sorotan dihapus dari ulasan.',
        ]);
    }

    public function storeManualReview(
        Request $request,
        GoogleReviewService $googleReviewService,
        BannerImageService $imageService
    ): RedirectResponse {
        $validated = $request->validate([
            'author_name' => 'required|string|max:150',
            'rating' => 'required|integer|min:1|max:5',
            'text' => 'required|string|max:2000',
            'source' => 'required|string|in:' . implode(',', GoogleReview::MANUAL_SOURCES),
            'product_name' => 'nullable|string|max:180',
            'google_review_location_id' => 'nullable|integer|exists:google_review_locations,id',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'published_at' => 'nullable|date',
            'is_visible' => 'boolean',
            'is_featured' => 'boolean',
            'avatar_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'photo_files' => 'nullable|array|max:4',
            'photo_files.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $locationId = !empty($validated['google_review_location_id']) ? (int) $validated['google_review_location_id'] : null;
        $businessUnitId = !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null;

        if ($businessUnitId === null && $locationId !== null) {
            $businessUnitId = GoogleReviewLocation::where('id', $locationId)->value('business_unit_id');
        }

        $avatarUrl = null;
        if ($request->hasFile('avatar_file')) {
            $avatarUrl = $imageService->storeCompressed($request->file('avatar_file'), 'public', 'reviews', 'review-avatar');
        }

        $photoUrls = [];
        if ($request->hasFile('photo_files')) {
            foreach ($request->file('photo_files') as $photoFile) {
                if (count($photoUrls) >= 4) {
                    break;
                }
                $photoUrls[] = $imageService->storeCompressed($photoFile, 'public', 'reviews', 'review');
            }
        }

        $publishedAt = !empty($validated['published_at'])
            ? Carbon::parse($validated['published_at'])
            : now();

        GoogleReview::create([
            'google_review_location_id' => $locationId,
            'business_unit_id' => $businessUnitId,
            'google_review_id' => 'manual_' . Str::uuid(),
            'source' => $validated['source'],
            'product_name' => !empty($validated['product_name']) ? trim($validated['product_name']) : null,
            'author_name' => trim($validated['author_name']),
            'author_photo_uri' => $avatarUrl,
            'rating' => (int) $validated['rating'],
            'text' => trim($validated['text']),
            'original_text' => trim($validated['text']),
            'language_code' => 'id',
            'published_at' => $publishedAt,
            'photos' => $photoUrls,
            'is_visible' => $validated['is_visible'] ?? true,
            'is_featured' => $validated['is_featured'] ?? false,
        ]);

        $googleReviewService->bumpCacheVersion();

        return redirect()->back()->with('success', 'Review testimoni manual berhasil ditambahkan & tayang di API publik.');
    }

    /**
     * Unggah banyak screenshot ulasan sekaligus (1 gambar = 1 record review) tanpa wajib mengisi teks/nama per ulasan.
     */
    public function storeBulkScreenshots(
        Request $request,
        GoogleReviewService $googleReviewService,
        BannerImageService $imageService
    ): RedirectResponse|JsonResponse {
        $validated = $request->validate([
            'screenshots' => 'required|array|min:1|max:20',
            'screenshots.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'source' => 'nullable|string|in:' . implode(',', GoogleReview::MANUAL_SOURCES),
            'google_review_location_id' => 'nullable|integer|exists:google_review_locations,id',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'rating' => 'nullable|integer|min:1|max:5',
            'author_label' => 'nullable|string|max:120',
            'caption' => 'nullable|string|max:500',
            'is_visible' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
        ], [
            'screenshots.required' => 'Pilih minimal 1 gambar screenshot terlebih dahulu.',
            'screenshots.*.image' => 'Salah satu file yang dipilih bukan gambar yang valid.',
            'screenshots.*.mimes' => 'Format gambar harus JPG, PNG, atau WebP.',
            'screenshots.*.max' => 'Ukuran setiap gambar maksimal 10 MB.',
        ]);

        $source = !empty($validated['source']) ? $validated['source'] : 'google_screenshot';
        $locationId = !empty($validated['google_review_location_id']) ? (int) $validated['google_review_location_id'] : null;
        $businessUnitId = !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null;
        $location = $locationId ? GoogleReviewLocation::find($locationId) : null;

        if ($businessUnitId === null && $location) {
            $businessUnitId = $location->business_unit_id;
        }

        $authorName = !empty($validated['author_label'])
            ? trim($validated['author_label'])
            : ($location
                ? 'Screenshot ' . $location->name
                : (GoogleReview::SOURCE_LABELS[$source] ?? 'Screenshot Google Review'));

        $caption = isset($validated['caption']) ? trim((string) $validated['caption']) : '';
        $rating = isset($validated['rating']) ? (int) $validated['rating'] : 5;
        $isVisible = array_key_exists('is_visible', $validated) && $validated['is_visible'] !== null
            ? (bool) $validated['is_visible']
            : true;
        $isFeatured = !empty($validated['is_featured']);

        $createdCount = 0;
        $now = now();

        foreach ($request->file('screenshots', []) as $file) {
            if (!$file) {
                continue;
            }
            $photoUrl = $imageService->storeCompressed($file, 'public', 'reviews/screenshots', 'review-ss');

            GoogleReview::create([
                'google_review_location_id' => $locationId,
                'business_unit_id' => $businessUnitId,
                'google_review_id' => 'manual_ss_' . Str::uuid(),
                'source' => $source,
                'author_name' => $authorName,
                'rating' => $rating,
                'text' => $caption !== '' ? $caption : '',
                'original_text' => $caption !== '' ? $caption : '',
                'language_code' => 'id',
                'published_at' => $now,
                'photos' => [$photoUrl],
                'is_visible' => $isVisible,
                'is_featured' => $isFeatured,
            ]);
            $createdCount++;
        }

        $googleReviewService->bumpCacheVersion();

        $msg = "{$createdCount} screenshot ulasan berhasil diunggah & disimpan.";
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'created_count' => $createdCount,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    public function updateManualReview(
        Request $request,
        GoogleReview $review,
        GoogleReviewService $googleReviewService,
        BannerImageService $imageService
    ): RedirectResponse {
        if (!$review->isManual()) {
            return redirect()->back()->with('error', 'Ulasan hasil sinkronisasi Google tidak dapat diedit. Gunakan tombol Sembunyikan jika diperlukan.');
        }

        $validated = $request->validate([
            'author_name' => 'required|string|max:150',
            'rating' => 'required|integer|min:1|max:5',
            'text' => 'nullable|required_without_all:existing_photos,photo_files|string|max:2000',
            'source' => 'required|string|in:' . implode(',', GoogleReview::MANUAL_SOURCES),
            'product_name' => 'nullable|string|max:180',
            'google_review_location_id' => 'nullable|integer|exists:google_review_locations,id',
            'business_unit_id' => 'nullable|integer|exists:business_units,id',
            'published_at' => 'nullable|date',
            'is_visible' => 'boolean',
            'is_featured' => 'boolean',
            'avatar_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_avatar' => 'boolean',
            'existing_photos' => 'nullable|array|max:4',
            'existing_photos.*' => 'string|max:1000',
            'photo_files' => 'nullable|array|max:4',
            'photo_files.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $locationId = !empty($validated['google_review_location_id']) ? (int) $validated['google_review_location_id'] : null;
        $businessUnitId = !empty($validated['business_unit_id']) ? (int) $validated['business_unit_id'] : null;
        if ($businessUnitId === null && $locationId !== null) {
            $businessUnitId = GoogleReviewLocation::where('id', $locationId)->value('business_unit_id');
        }

        $avatarUrl = $review->author_photo_uri;
        if (!empty($validated['remove_avatar'])) {
            $avatarUrl = null;
        }
        if ($request->hasFile('avatar_file')) {
            $avatarUrl = $imageService->storeCompressed($request->file('avatar_file'), 'public', 'reviews', 'review-avatar');
        }

        $photoUrls = array_values(array_filter(
            array_map(static fn ($u) => trim((string) $u), $validated['existing_photos'] ?? [])
        ));
        if ($request->hasFile('photo_files')) {
            foreach ($request->file('photo_files') as $photoFile) {
                if (count($photoUrls) >= 4) {
                    break;
                }
                $photoUrls[] = $imageService->storeCompressed($photoFile, 'public', 'reviews', 'review');
            }
        }
        $photoUrls = array_slice($photoUrls, 0, 4);

        $review->update([
            'google_review_location_id' => $locationId,
            'business_unit_id' => $businessUnitId,
            'source' => $validated['source'],
            'product_name' => !empty($validated['product_name']) ? trim($validated['product_name']) : null,
            'author_name' => trim($validated['author_name']),
            'author_photo_uri' => $avatarUrl,
            'rating' => (int) $validated['rating'],
            'text' => trim((string) ($validated['text'] ?? '')),
            'original_text' => trim((string) ($validated['text'] ?? '')),
            'published_at' => !empty($validated['published_at'])
                ? Carbon::parse($validated['published_at'])
                : ($review->published_at ?: now()),
            'photos' => $photoUrls,
            'is_visible' => $validated['is_visible'] ?? $review->is_visible,
            'is_featured' => $validated['is_featured'] ?? $review->is_featured,
        ]);

        $googleReviewService->bumpCacheVersion();

        return redirect()->back()->with('success', 'Review testimoni manual berhasil diperbarui.');
    }

    public function destroyReview(
        Request $request,
        GoogleReview $review,
        GoogleReviewService $googleReviewService
    ): RedirectResponse|JsonResponse {
        if (!$review->isManual()) {
            $msg = 'Ulasan hasil sinkronisasi Google tidak dapat dihapus (akan tertarik ulang saat sync). Gunakan tombol Sembunyikan.';
            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $review->delete();
        $googleReviewService->bumpCacheVersion();

        $msg = 'Review testimoni manual berhasil dihapus.';
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return redirect()->back()->with('success', $msg);
    }

    public function saveSettings(Request $request, GoogleReviewService $googleReviewService): RedirectResponse
    {
        $validated = $request->validate([
            'cache_ttl_hours' => 'required|integer|min:1|max:168',
            'language' => 'required|in:id,en',
            'min_rating' => 'required|integer|min:1|max:5',
            'auto_sync_enabled' => 'boolean',
            'api_key' => 'nullable|string|max:255',
            'clear_api_key' => 'boolean',
        ]);

        $googleReviewService->saveSettings($validated);

        return redirect()->back()->with('success', 'Konfigurasi sinkronisasi Google Reviews berhasil disimpan.');
    }
}
