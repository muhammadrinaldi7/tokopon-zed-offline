<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\GoogleReview;
use App\Models\GoogleReviewLocation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class GoogleReviewService
{
    public const FIELD_MASK = 'id,displayName,formattedAddress,rating,userRatingCount,googleMapsUri,reviews';

    private const CACHE_VERSION_KEY = 'google_reviews:cache_version';

    private const CACHE_PREFIX = 'google_reviews:public:v1:';

    public function __construct(
        private readonly SettingService $settingService,
    ) {
    }

    /**
     * Ambil informasi Google Places API Key beserta sumber & bentuk masked yang aman untuk UI.
     *
     * @return array{key: ?string, source: string, masked: ?string}
     */
    public function getApiKeyInfo(): array
    {
        $envKey = trim((string) config('services.google_places.api_key', ''));
        if ($envKey !== '') {
            return [
                'key' => $envKey,
                'source' => 'env',
                'masked' => $this->maskApiKey($envKey),
            ];
        }

        $settingKey = '';
        if (Schema::hasTable('settings')) {
            $settingKey = trim((string) $this->settingService->get('google_places_api_key', ''));
        }

        if ($settingKey !== '') {
            return [
                'key' => $settingKey,
                'source' => 'setting',
                'masked' => $this->maskApiKey($settingKey),
            ];
        }

        return [
            'key' => null,
            'source' => 'none',
            'masked' => null,
        ];
    }

    public function getCacheTtlHours(): int
    {
        $default = (int) config('services.google_places.cache_ttl_hours', 12);
        $raw = Schema::hasTable('settings')
            ? $this->settingService->get('google_reviews_cache_ttl_hours', null)
            : null;

        $hours = ($raw !== null && $raw !== '') ? (int) $raw : $default;

        return max(1, min(168, $hours));
    }

    public function getLanguage(): string
    {
        $default = trim((string) config('services.google_places.language', 'id')) ?: 'id';
        $raw = Schema::hasTable('settings')
            ? $this->settingService->get('google_reviews_language', null)
            : null;

        $lang = trim((string) ($raw ?? ''));

        return $lang !== '' ? $lang : $default;
    }

    public function getDefaultMinRating(): int
    {
        $raw = Schema::hasTable('settings')
            ? $this->settingService->get('google_reviews_min_rating', 1)
            : 1;

        return max(1, min(5, (int) $raw));
    }

    public function isAutoSyncEnabled(): bool
    {
        $raw = Schema::hasTable('settings')
            ? $this->settingService->get('google_reviews_auto_sync_enabled', true)
            : true;

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Ambil ringkasan pengaturan Google Reviews yang aman dikirim ke UI CRM.
     *
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $apiKeyInfo = $this->getApiKeyInfo();

        return [
            'has_api_key' => !empty($apiKeyInfo['key']),
            'api_key_source' => $apiKeyInfo['source'],
            'api_key_masked' => $apiKeyInfo['masked'],
            'cache_ttl_hours' => $this->getCacheTtlHours(),
            'language' => $this->getLanguage(),
            'min_rating' => $this->getDefaultMinRating(),
            'auto_sync_enabled' => $this->isAutoSyncEnabled(),
        ];
    }

    /**
     * Simpan konfigurasi Google Reviews ke tabel settings & invalidasi cache publik.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveSettings(array $data): void
    {
        if (array_key_exists('cache_ttl_hours', $data)) {
            $ttl = max(1, min(168, (int) $data['cache_ttl_hours']));
            $this->settingService->set('google_reviews_cache_ttl_hours', $ttl, 'integer');
        }

        if (array_key_exists('language', $data) && trim((string) $data['language']) !== '') {
            $this->settingService->set('google_reviews_language', trim((string) $data['language']), 'string');
        }

        if (array_key_exists('min_rating', $data)) {
            $minRating = max(1, min(5, (int) $data['min_rating']));
            $this->settingService->set('google_reviews_min_rating', $minRating, 'integer');
        }

        if (array_key_exists('auto_sync_enabled', $data)) {
            $this->settingService->set(
                'google_reviews_auto_sync_enabled',
                filter_var($data['auto_sync_enabled'], FILTER_VALIDATE_BOOLEAN),
                'boolean'
            );
        }

        if (!empty($data['clear_api_key'])) {
            $this->settingService->delete('google_places_api_key');
        } elseif (isset($data['api_key']) && trim((string) $data['api_key']) !== '') {
            $this->settingService->set('google_places_api_key', trim((string) $data['api_key']), 'encrypted');
        }

        $this->bumpCacheVersion();
    }

    public function getCacheVersion(): int
    {
        return max(1, (int) Cache::get(self::CACHE_VERSION_KEY, 1));
    }

    public function bumpCacheVersion(): int
    {
        $next = $this->getCacheVersion() + 1;
        Cache::forever(self::CACHE_VERSION_KEY, $next);

        return $next;
    }

    /**
     * Inisialisasi lokasi cabang awal dari .env (`GOOGLE_PLACES_IDS`) bila tabel masih kosong.
     */
    public function bootstrapLocationsFromEnvIfEmpty(): int
    {
        if (!Schema::hasTable('google_review_locations')) {
            return 0;
        }

        if (GoogleReviewLocation::count() > 0) {
            return 0;
        }

        $raw = trim((string) config('services.google_places.default_place_ids', ''));
        if ($raw === '') {
            return 0;
        }

        $entries = $this->parseBootstrapEntries($raw);
        if (empty($entries)) {
            return 0;
        }

        $created = 0;
        $order = 1;

        foreach ($entries as $entry) {
            $placeId = GoogleReviewLocation::normalizePlaceId((string) ($entry['place_id'] ?? ''));
            if ($placeId === '') {
                continue;
            }

            $name = trim((string) ($entry['name'] ?? ''));
            if ($name === '') {
                $name = 'Cabang ' . $placeId;
            }

            $city = isset($entry['city']) && trim((string) $entry['city']) !== ''
                ? trim((string) $entry['city'])
                : null;

            $buId = !empty($entry['business_unit_id']) ? (int) $entry['business_unit_id'] : null;
            if ($buId === null && !empty($entry['business_unit'])) {
                $resolvedBuIds = $this->resolveBusinessUnitIds($entry['business_unit']);
                $buId = $resolvedBuIds[0] ?? null;
            }

            $location = GoogleReviewLocation::firstOrCreate(
                ['place_id' => $placeId],
                [
                    'business_unit_id' => $buId,
                    'name' => $name,
                    'city' => $city,
                    'write_review_uri' => 'https://search.google.com/local/writereview?placeid=' . rawurlencode($placeId),
                    'is_active' => true,
                    'sort_order' => $order++,
                ]
            );

            if ($location->wasRecentlyCreated) {
                $created++;
            }
        }

        if ($created > 0) {
            $this->bumpCacheVersion();
        }

        return $created;
    }

    /**
     * Tarik rating & maksimal 5 ulasan terbaru dari Google Places API (New) untuk 1 lokasi cabang.
     * Data ulasan lama tetap aman apabila request Google gagal.
     *
     * @return array<string, mixed>
     */
    public function syncLocation(GoogleReviewLocation $location, ?string $apiKeyOverride = null): array
    {
        $apiKey = trim((string) ($apiKeyOverride ?: ($this->getApiKeyInfo()['key'] ?? '')));
        if ($apiKey === '') {
            $message = 'GOOGLE_PLACES_API_KEY belum dikonfigurasi.';
            $location->update([
                'last_sync_status' => 'skipped',
                'last_sync_error' => $message,
            ]);

            return [
                'success' => false,
                'skipped' => true,
                'location_id' => $location->id,
                'location_name' => $location->name,
                'message' => $message,
            ];
        }

        $placeId = GoogleReviewLocation::normalizePlaceId((string) $location->place_id);
        $baseUrl = rtrim((string) config('services.google_places.base_url', 'https://places.googleapis.com/v1'), '/');
        $timeout = max(3, (int) config('services.google_places.timeout', 15));
        $language = $this->getLanguage();

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => self::FIELD_MASK,
                    'Accept' => 'application/json',
                ])
                ->get("{$baseUrl}/places/" . rawurlencode($placeId), [
                    'languageCode' => $language,
                ]);

            if ($response->failed()) {
                $apiError = $response->json('error.message')
                    ?? $response->json('message')
                    ?? ("HTTP {$response->status()} dari Google Places API");
                $errorMsg = mb_substr(trim((string) $apiError), 0, 500);

                $location->update([
                    'last_sync_status' => 'error',
                    'last_sync_error' => $errorMsg,
                ]);

                Log::warning('Google Places sync HTTP failed', [
                    'location_id' => $location->id,
                    'place_id' => $placeId,
                    'status' => $response->status(),
                    'error' => $errorMsg,
                ]);

                return [
                    'success' => false,
                    'skipped' => false,
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'message' => $errorMsg,
                ];
            }

            $payload = $response->json();
            if (!is_array($payload)) {
                throw new \RuntimeException('Respons Google Places API tidak valid.');
            }

            $displayName = trim((string) data_get($payload, 'displayName.text', ''));
            $formattedAddress = trim((string) data_get($payload, 'formattedAddress', ''));
            $ratingRaw = data_get($payload, 'rating');
            $rating = ($ratingRaw !== null && is_numeric($ratingRaw))
                ? round((float) $ratingRaw, 2)
                : $location->rating;
            $countRaw = data_get($payload, 'userRatingCount');
            $userRatingCount = ($countRaw !== null && is_numeric($countRaw))
                ? max(0, (int) $countRaw)
                : (int) ($location->user_rating_count ?? 0);
            $googleMapsUri = trim((string) data_get($payload, 'googleMapsUri', ''));
            $reviews = data_get($payload, 'reviews', []);
            if (!is_array($reviews)) {
                $reviews = [];
            }

            $upserted = DB::transaction(function () use (
                $location,
                $placeId,
                $displayName,
                $formattedAddress,
                $rating,
                $userRatingCount,
                $googleMapsUri,
                $reviews
            ) {
                $resolvedName = $location->name;
                if (
                    $displayName !== ''
                    && (trim((string) $location->name) === ''
                        || $location->name === $placeId
                        || $location->name === 'Cabang ' . $placeId)
                ) {
                    $resolvedName = mb_substr($displayName, 0, 150);
                }

                $location->update([
                    'name' => $resolvedName,
                    'formatted_address' => $formattedAddress !== '' ? $formattedAddress : $location->formatted_address,
                    'rating' => $rating,
                    'user_rating_count' => $userRatingCount,
                    'google_maps_uri' => $googleMapsUri !== '' ? $googleMapsUri : $location->resolvedGoogleMapsUri(),
                    'write_review_uri' => $location->resolvedWriteReviewUri(),
                    'last_synced_at' => now(),
                    'last_sync_status' => 'success',
                    'last_sync_error' => null,
                ]);

                $count = 0;
                foreach ($reviews as $rev) {
                    if (!is_array($rev)) {
                        continue;
                    }

                    $googleReviewId = trim((string) ($rev['name'] ?? ''));
                    if ($googleReviewId === '') {
                        $googleReviewId = 'hash:' . hash('sha256', json_encode([
                            data_get($rev, 'authorAttribution.displayName', ''),
                            $rev['publishTime'] ?? '',
                            $rev['rating'] ?? '',
                            data_get($rev, 'text.text', data_get($rev, 'originalText.text', '')),
                        ]));
                    }

                    $authorName = mb_substr(
                        trim((string) data_get($rev, 'authorAttribution.displayName', 'Pelanggan Google')),
                        0,
                        150
                    ) ?: 'Pelanggan Google';

                    $text = data_get($rev, 'text.text');
                    $originalText = data_get($rev, 'originalText.text');
                    if (($text === null || trim((string) $text) === '') && $originalText !== null) {
                        $text = $originalText;
                    }

                    $languageCode = data_get($rev, 'text.languageCode')
                        ?? data_get($rev, 'originalText.languageCode');

                    $publishedAt = null;
                    if (!empty($rev['publishTime'])) {
                        try {
                            $publishedAt = Carbon::parse((string) $rev['publishTime'])->utc();
                        } catch (\Throwable) {
                            $publishedAt = null;
                        }
                    }

                    $attributes = [
                        'author_name' => $authorName,
                        'author_uri' => $this->cleanNullableString(data_get($rev, 'authorAttribution.uri'), 500),
                        'author_photo_uri' => $this->cleanNullableString(data_get($rev, 'authorAttribution.photoUri'), 500),
                        'rating' => max(1, min(5, (int) ($rev['rating'] ?? 5))),
                        'text' => $text !== null ? (string) $text : null,
                        'original_text' => $originalText !== null ? (string) $originalText : null,
                        'language_code' => $this->cleanNullableString($languageCode, 16),
                        'relative_publish_time_description' => $this->cleanNullableString(
                            $rev['relativePublishTimeDescription'] ?? null,
                            100
                        ),
                        'published_at' => $publishedAt,
                        'google_maps_uri' => $this->cleanNullableString(
                            $rev['googleMapsUri'] ?? $location->resolvedGoogleMapsUri(),
                            500
                        ),
                        'raw_payload' => $rev,
                    ];

                    $existing = GoogleReview::where('google_review_location_id', $location->id)
                        ->where('google_review_id', $googleReviewId)
                        ->first();

                    if ($existing) {
                        // Pertahankan is_visible & is_featured hasil kurasi admin saat sinkronisasi ulang
                        $existing->update($attributes);
                    } else {
                        GoogleReview::create(array_merge($attributes, [
                            'google_review_location_id' => $location->id,
                            'google_review_id' => $googleReviewId,
                            'is_visible' => true,
                            'is_featured' => false,
                        ]));
                    }

                    $count++;
                }

                return $count;
            });

            $this->bumpCacheVersion();

            return [
                'success' => true,
                'skipped' => false,
                'location_id' => $location->id,
                'location_name' => $location->fresh()?->name ?? $location->name,
                'rating' => $rating,
                'user_rating_count' => $userRatingCount,
                'reviews_upserted' => $upserted,
                'message' => "Sinkronisasi {$location->name} berhasil ({$upserted} ulasan diperbarui).",
            ];
        } catch (\Throwable $e) {
            $errorMsg = mb_substr($e->getMessage(), 0, 500);
            $location->update([
                'last_sync_status' => 'error',
                'last_sync_error' => $errorMsg,
            ]);

            Log::warning('Google Places sync exception', [
                'location_id' => $location->id,
                'place_id' => $placeId,
                'error' => $errorMsg,
            ]);

            return [
                'success' => false,
                'skipped' => false,
                'location_id' => $location->id,
                'location_name' => $location->name,
                'message' => $errorMsg,
            ];
        }
    }

    /**
     * Sinkronisasi semua lokasi cabang aktif dengan penghormatan TTL cache bila !$force.
     *
     * @return array<string, mixed>
     */
    public function syncAllActive(bool $force = false, ?int $businessUnitId = null, ?string $placeId = null): array
    {
        if (!Schema::hasTable('google_review_locations')) {
            return [
                'synced' => 0,
                'skipped' => 0,
                'failed' => 0,
                'reviews_upserted' => 0,
                'errors' => [],
                'locations' => [],
            ];
        }

        $this->bootstrapLocationsFromEnvIfEmpty();

        $query = GoogleReviewLocation::active()
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($businessUnitId !== null) {
            $query->where('business_unit_id', $businessUnitId);
        }

        if ($placeId !== null && trim($placeId) !== '') {
            $query->where('place_id', GoogleReviewLocation::normalizePlaceId($placeId));
        }

        $locations = $query->get();
        $ttlHours = $this->getCacheTtlHours();
        $cutoff = now()->subHours($ttlHours);
        $apiKey = trim((string) ($this->getApiKeyInfo()['key'] ?? ''));

        $synced = 0;
        $skipped = 0;
        $failed = 0;
        $reviewsUpserted = 0;
        $errors = [];
        $results = [];

        foreach ($locations as $location) {
            if (!$force && $location->last_synced_at && $location->last_synced_at->gt($cutoff)) {
                $skipped++;
                $results[] = [
                    'success' => true,
                    'skipped' => true,
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'rating' => $location->rating,
                    'user_rating_count' => $location->user_rating_count,
                    'reviews_upserted' => 0,
                    'message' => "Dilewati (masih segar dalam batas cache {$ttlHours} jam).",
                ];
                continue;
            }

            if ($apiKey === '') {
                $skipped++;
                $results[] = [
                    'success' => false,
                    'skipped' => true,
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'message' => 'GOOGLE_PLACES_API_KEY belum dikonfigurasi.',
                ];
                continue;
            }

            $res = $this->syncLocation($location, $apiKey);
            $results[] = $res;

            if (!empty($res['success'])) {
                $synced++;
                $reviewsUpserted += (int) ($res['reviews_upserted'] ?? 0);
            } elseif (!empty($res['skipped'])) {
                $skipped++;
            } else {
                $failed++;
                $errors[] = "{$location->name}: " . ($res['message'] ?? 'Gagal sinkronisasi.');
            }
        }

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'failed' => $failed,
            'reviews_upserted' => $reviewsUpserted,
            'errors' => $errors,
            'locations' => $results,
        ];
    }

    /**
     * Konversi parameter business_unit (ID CSV, single ID, atau kode seperti syihab/second/gsk/syb) ke ID unit bisnis.
     *
     * @return array<int, int>
     */
    public function resolveBusinessUnitIds(mixed $raw): array
    {
        if ($raw === null || $raw === '' || !Schema::hasTable('business_units')) {
            return [];
        }

        $tokens = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = [];
        $codes = [];

        foreach ($tokens as $token) {
            $clean = trim((string) $token);
            if ($clean === '') {
                continue;
            }

            if (ctype_digit($clean)) {
                $id = (int) $clean;
                if ($id > 0) {
                    $ids[] = $id;
                }
                continue;
            }

            $lower = strtolower($clean);
            $codes[] = $lower;
            if ($lower === 'gsk') {
                $codes[] = 'second';
            } elseif ($lower === 'second') {
                $codes[] = 'gsk';
            } elseif ($lower === 'syb') {
                $codes[] = 'syihab';
            } elseif ($lower === 'syihab') {
                $codes[] = 'syb';
            }
        }

        $codes = array_values(array_unique($codes));
        if (!empty($codes)) {
            $matched = BusinessUnit::query()
                ->where(function ($q) use ($codes) {
                    $q->whereIn(DB::raw('LOWER(code)'), $codes)
                        ->orWhereIn(DB::raw('LOWER(COALESCE(prefix, \'\'))'), $codes);
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $ids = array_merge($ids, $matched);
        }

        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
    }

    /**
     * Bangun payload API publik ter-cache untuk `syihabstore-web` & Mobile App.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getPublicPayload(array $filters = []): array
    {
        $ttlHours = $this->getCacheTtlHours();

        if (!Schema::hasTable('google_review_locations') || !Schema::hasTable('google_reviews')) {
            return $this->emptyPublicPayload($ttlHours, 1, false, 15);
        }

        $this->bootstrapLocationsFromEnvIfEmpty();

        $buRaw = $filters['business_unit'] ?? $filters['business_unit_id'] ?? null;
        $buRawStr = is_array($buRaw) ? implode(',', $buRaw) : (string) ($buRaw ?? '');
        $buFilterActive = trim($buRawStr) !== '';
        $buIds = $buFilterActive ? $this->resolveBusinessUnitIds($buRaw) : [];

        $cities = $this->parseCsvList($filters['city'] ?? null);
        $placeIds = array_values(array_filter(array_map(
            fn ($p) => GoogleReviewLocation::normalizePlaceId($p),
            $this->parseCsvList($filters['place_id'] ?? null)
        )));

        $minRating = isset($filters['min_rating']) && is_numeric($filters['min_rating'])
            ? max(1, min(5, (int) $filters['min_rating']))
            : $this->getDefaultMinRating();

        $withTextOnly = array_key_exists('with_text_only', $filters) && $filters['with_text_only'] !== null
            ? filter_var($filters['with_text_only'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $hasPhotoOnly = array_key_exists('has_photo', $filters) && $filters['has_photo'] !== null
            ? filter_var($filters['has_photo'], FILTER_VALIDATE_BOOLEAN)
            : false;

        $rawSource = strtolower(trim((string) ($filters['source'] ?? 'all')));
        $allowedSources = array_merge(['all', 'manual'], array_keys(GoogleReview::SOURCE_LABELS));
        $sourceFilter = in_array($rawSource, $allowedSources, true) ? $rawSource : 'all';

        $limit = isset($filters['limit']) && is_numeric($filters['limit'])
            ? max(1, min(50, (int) $filters['limit']))
            : 15;

        $version = $this->getCacheVersion();
        $keyPayload = [
            'bu_active' => $buFilterActive,
            'bu_ids' => $buIds,
            'cities' => array_map('mb_strtolower', $cities),
            'place_ids' => $placeIds,
            'min_rating' => $minRating,
            'with_text_only' => $withTextOnly,
            'has_photo' => $hasPhotoOnly,
            'source' => $sourceFilter,
            'limit' => $limit,
        ];
        ksort($keyPayload);
        $cacheKey = self::CACHE_PREFIX . "v{$version}:" . md5(json_encode($keyPayload));

        return Cache::remember($cacheKey, now()->addHours($ttlHours), function () use (
            $buFilterActive,
            $buIds,
            $cities,
            $placeIds,
            $minRating,
            $withTextOnly,
            $hasPhotoOnly,
            $sourceFilter,
            $limit,
            $ttlHours
        ) {
            if ($buFilterActive && empty($buIds)) {
                return $this->emptyPublicPayload($ttlHours, $minRating, $withTextOnly, $limit, $sourceFilter, $hasPhotoOnly);
            }

            // Lazy sync sekali saja jika ada cabang aktif yang belum pernah tersinkron dan API key tersedia
            if (!empty($this->getApiKeyInfo()['key']) && $this->isAutoSyncEnabled()) {
                $hasUnsynced = GoogleReviewLocation::active()
                    ->whereNull('last_synced_at')
                    ->exists();

                if ($hasUnsynced) {
                    try {
                        Cache::lock('google_reviews:lazy_sync', 30)->get(function () {
                            $this->syncAllActive(false);
                        });
                    } catch (\Throwable $e) {
                        Log::warning('Google Reviews lazy sync skipped: ' . $e->getMessage());
                    }
                }
            }

            $locQuery = GoogleReviewLocation::active()
                ->with('businessUnit:id,code,name,mobile_display_name')
                ->orderBy('sort_order')
                ->orderBy('id');

            if ($buFilterActive) {
                $locQuery->whereIn('business_unit_id', $buIds);
            }

            if (!empty($cities)) {
                $lowerCities = array_map('mb_strtolower', $cities);
                $locQuery->where(function ($q) use ($lowerCities) {
                    $q->whereIn(DB::raw('LOWER(COALESCE(city, \'\'))'), $lowerCities);
                });
            }

            if (!empty($placeIds)) {
                $locQuery->whereIn('place_id', $placeIds);
            }

            $locations = $locQuery->get();

            $weightedSum = 0.0;
            $weightedCount = 0;
            $simpleRatings = [];
            $latestSyncedAt = null;

            foreach ($locations as $loc) {
                if ($loc->rating !== null) {
                    $simpleRatings[] = (float) $loc->rating;
                    if ((int) $loc->user_rating_count > 0) {
                        $weightedSum += ((float) $loc->rating) * ((int) $loc->user_rating_count);
                        $weightedCount += (int) $loc->user_rating_count;
                    }
                }

                if ($loc->last_synced_at && ($latestSyncedAt === null || $loc->last_synced_at->gt($latestSyncedAt))) {
                    $latestSyncedAt = $loc->last_synced_at;
                }
            }

            $totalReviews = (int) $locations->sum('user_rating_count');
            $averageRating = $weightedCount > 0
                ? round($weightedSum / $weightedCount, 2)
                : (!empty($simpleRatings) ? round(array_sum($simpleRatings) / count($simpleRatings), 2) : 0.0);

            $locationIds = $locations->pluck('id')->all();
            $hasLocationSpecificFilter = !empty($placeIds) || !empty($cities);
            $hasSourceCol = Schema::hasColumn('google_reviews', 'source');
            $hasBuCol = Schema::hasColumn('google_reviews', 'business_unit_id');
            $hasPhotosCol = Schema::hasColumn('google_reviews', 'photos');

            if ($hasLocationSpecificFilter && empty($locationIds)) {
                $reviews = collect();
                $manualReviewsCount = 0;
            } else {
                $baseScopeQuery = GoogleReview::query()
                    ->visible()
                    ->where(function ($q) use ($hasLocationSpecificFilter, $locationIds, $buFilterActive, $buIds, $hasBuCol) {
                        if ($hasLocationSpecificFilter) {
                            $q->whereIn('google_review_location_id', $locationIds);
                        } elseif ($buFilterActive) {
                            if ($hasBuCol) {
                                $q->whereIn('business_unit_id', $buIds);
                                if (!empty($locationIds)) {
                                    $q->orWhereIn('google_review_location_id', $locationIds);
                                }
                            } elseif (!empty($locationIds)) {
                                $q->whereIn('google_review_location_id', $locationIds);
                            } else {
                                $q->whereRaw('1 = 0');
                            }
                        } else {
                            $q->whereNull('google_review_location_id');
                            if (!empty($locationIds)) {
                                $q->orWhereIn('google_review_location_id', $locationIds);
                            }
                        }
                    });

                $manualReviewsCount = $hasSourceCol
                    ? (clone $baseScopeQuery)->where('source', '!=', 'google')->count()
                    : 0;

                $withRelations = [
                    'location:id,name,city,place_id,google_maps_uri,write_review_uri,business_unit_id',
                    'location.businessUnit:id,code,name,mobile_display_name',
                ];
                if ($hasBuCol) {
                    $withRelations[] = 'businessUnit:id,code,name,mobile_display_name';
                }

                $reviews = (clone $baseScopeQuery)
                    ->with($withRelations)
                    ->where('rating', '>=', $minRating)
                    ->when($withTextOnly, fn ($q) => $q->withText())
                    ->when($hasSourceCol && $sourceFilter === 'google', fn ($q) => $q->where('source', 'google'))
                    ->when($hasSourceCol && $sourceFilter === 'manual', fn ($q) => $q->where('source', '!=', 'google'))
                    ->when(
                        $hasSourceCol && !in_array($sourceFilter, ['all', 'google', 'manual'], true),
                        fn ($q) => $q->where('source', $sourceFilter)
                    )
                    ->when($hasPhotosCol && $hasPhotoOnly, function ($q) {
                        $q->whereNotNull('photos')
                            ->where('photos', '!=', '[]')
                            ->where('photos', '!=', '');
                    })
                    ->orderByDesc('is_featured')
                    ->orderByDesc('published_at')
                    ->orderByDesc('rating')
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get();
            }

            $branchesData = $locations->map(fn (GoogleReviewLocation $loc) => [
                'id' => $loc->id,
                'business_unit_id' => $loc->business_unit_id,
                'business_unit_code' => $loc->businessUnit?->code,
                'business_unit_name' => $loc->businessUnit?->mobile_display_name ?: $loc->businessUnit?->name,
                'warehouse_id' => $loc->warehouse_id,
                'name' => $loc->name,
                'city' => $loc->city,
                'place_id' => $loc->place_id,
                'rating' => $loc->rating !== null ? (float) $loc->rating : null,
                'user_rating_count' => (int) ($loc->user_rating_count ?? 0),
                'formatted_address' => $loc->formatted_address,
                'google_maps_uri' => $loc->resolvedGoogleMapsUri(),
                'write_review_uri' => $loc->resolvedWriteReviewUri(),
                'last_synced_at' => $loc->last_synced_at?->toIso8601String(),
            ])->values()->all();

            $reviewsData = $reviews->map(function (GoogleReview $rev) {
                $loc = $rev->location;
                $bu = $rev->businessUnit ?: $loc?->businessUnit;
                $photos = $rev->normalizedPhotos();

                return [
                    'id' => $rev->id,
                    'location_id' => $rev->google_review_location_id,
                    'branch_name' => $loc?->name,
                    'branch_city' => $loc?->city,
                    'business_unit_id' => $rev->business_unit_id ?: $loc?->business_unit_id,
                    'business_unit_code' => $bu?->code,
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
                    'photo_count' => count($photos),
                    'is_screenshot_only' => trim((string) ($rev->text ?? '')) === '' && count($photos) > 0,
                    'relative_time' => $rev->relative_publish_time_description,
                    'published_at' => $rev->published_at?->toIso8601String(),
                    'is_featured' => (bool) $rev->is_featured,
                    'google_maps_uri' => $rev->google_maps_uri ?: $loc?->resolvedGoogleMapsUri(),
                ];
            })->values()->all();

            return [
                'status' => 'success',
                'success' => true,
                'summary' => [
                    'average_rating' => $averageRating,
                    'total_reviews' => $totalReviews,
                    'manual_reviews_count' => $manualReviewsCount,
                    'total_branches' => $locations->count(),
                    'last_synced_at' => $latestSyncedAt?->toIso8601String(),
                ],
                'branches' => $branchesData,
                'reviews' => $reviewsData,
                'meta' => [
                    'source' => 'google_places_api',
                    'attribution' => 'Powered by Google',
                    'cache_ttl_hours' => $ttlHours,
                    'filters' => [
                        'min_rating' => $minRating,
                        'with_text_only' => $withTextOnly,
                        'has_photo' => $hasPhotoOnly,
                        'source' => $sourceFilter,
                        'limit' => $limit,
                    ],
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPublicPayload(
        int $ttlHours,
        int $minRating,
        bool $withTextOnly,
        int $limit,
        string $sourceFilter = 'all',
        bool $hasPhotoOnly = false
    ): array {
        return [
            'status' => 'success',
            'success' => true,
            'summary' => [
                'average_rating' => 0.0,
                'total_reviews' => 0,
                'manual_reviews_count' => 0,
                'total_branches' => 0,
                'last_synced_at' => null,
            ],
            'branches' => [],
            'reviews' => [],
            'meta' => [
                'source' => 'google_places_api',
                'attribution' => 'Powered by Google',
                'cache_ttl_hours' => $ttlHours,
                'filters' => [
                    'min_rating' => $minRating,
                    'with_text_only' => $withTextOnly,
                    'has_photo' => $hasPhotoOnly,
                    'source' => $sourceFilter,
                    'limit' => $limit,
                ],
            ],
        ];
    }

    private function maskApiKey(string $key): string
    {
        $len = strlen($key);
        if ($len >= 10) {
            return substr($key, 0, 4) . '••••••••' . substr($key, -4);
        }

        return '••••';
    }

    /**
     * @return array<int, string>
     */
    private function parseCsvList(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $clean = [];
        foreach ($parts as $part) {
            $trimmed = trim((string) $part);
            if ($trimmed !== '') {
                $clean[] = $trimmed;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseBootstrapEntries(string $raw): array
    {
        if (str_starts_with($raw, '[') || str_starts_with($raw, '{')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $list = array_is_list($decoded) ? $decoded : [$decoded];
                $out = [];
                foreach ($list as $item) {
                    if (is_string($item)) {
                        $out[] = $this->parseStringBootstrapItem($item);
                    } elseif (is_array($item) && !empty($item['place_id'])) {
                        $out[] = $item;
                    }
                }

                return $out;
            }
        }

        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }
            $out[] = $this->parseStringBootstrapItem($trimmed);
        }

        return $out;
    }

    /**
     * @return array<string, ?string>
     */
    private function parseStringBootstrapItem(string $raw): array
    {
        if (str_contains($raw, '|')) {
            $segments = array_map('trim', explode('|', $raw, 3));
            if (count($segments) === 2) {
                return ['name' => $segments[0], 'place_id' => $segments[1], 'city' => null];
            }

            return [
                'name' => $segments[0] ?? null,
                'place_id' => $segments[1] ?? '',
                'city' => $segments[2] ?? null,
            ];
        }

        return ['name' => null, 'place_id' => $raw, 'city' => null];
    }

    private function cleanNullableString(mixed $val, int $maxLength): ?string
    {
        if ($val === null) {
            return null;
        }

        $str = trim((string) $val);
        if ($str === '') {
            return null;
        }

        return mb_substr($str, 0, $maxLength);
    }
}
