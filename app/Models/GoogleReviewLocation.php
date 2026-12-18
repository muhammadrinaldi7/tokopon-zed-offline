<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoogleReviewLocation extends Model
{
    protected $fillable = [
        'business_unit_id',
        'warehouse_id',
        'name',
        'city',
        'place_id',
        'google_maps_uri',
        'write_review_uri',
        'formatted_address',
        'rating',
        'user_rating_count',
        'is_active',
        'sort_order',
        'last_synced_at',
        'last_sync_status',
        'last_sync_error',
    ];

    protected $casts = [
        'rating' => 'float',
        'user_rating_count' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(GoogleReview::class, 'google_review_location_id');
    }

    public function visibleReviews(): HasMany
    {
        return $this->hasMany(GoogleReview::class, 'google_review_location_id')
            ->where('is_visible', true);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Normalisasi Place ID dengan menghapus spasi serta prefix "places/" jika ada.
     */
    public static function normalizePlaceId(string $raw): string
    {
        $trimmed = trim($raw);
        if (str_starts_with($trimmed, 'places/')) {
            return trim(substr($trimmed, 7));
        }

        return $trimmed;
    }

    public function resolvedGoogleMapsUri(): string
    {
        if (!empty($this->google_maps_uri)) {
            return $this->google_maps_uri;
        }

        return 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode((string) $this->place_id);
    }

    public function resolvedWriteReviewUri(): string
    {
        if (!empty($this->write_review_uri)) {
            return $this->write_review_uri;
        }

        return 'https://search.google.com/local/writereview?placeid=' . rawurlencode((string) $this->place_id);
    }
}
