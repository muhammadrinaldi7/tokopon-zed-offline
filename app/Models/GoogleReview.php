<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleReview extends Model
{
    public const SOURCE_LABELS = [
        'google' => 'Google Maps',
        'google_screenshot' => 'Screenshot Google Review',
        'manual' => 'Testimoni Pelanggan',
        'whatsapp' => 'Testimoni WhatsApp',
        'instagram' => 'Testimoni Instagram',
        'tiktok' => 'Testimoni TikTok',
        'tokopedia' => 'Ulasan Tokopedia',
        'shopee' => 'Ulasan Shopee',
        'store_visit' => 'Foto Serah Terima Toko',
    ];

    public const MANUAL_SOURCES = [
        'google_screenshot',
        'manual',
        'whatsapp',
        'instagram',
        'tiktok',
        'tokopedia',
        'shopee',
        'store_visit',
    ];

    protected $fillable = [
        'google_review_location_id',
        'business_unit_id',
        'google_review_id',
        'source',
        'product_name',
        'author_name',
        'author_uri',
        'author_photo_uri',
        'rating',
        'text',
        'original_text',
        'language_code',
        'relative_publish_time_description',
        'published_at',
        'google_maps_uri',
        'photos',
        'is_visible',
        'is_featured',
        'raw_payload',
    ];

    protected $casts = [
        'business_unit_id' => 'integer',
        'rating' => 'integer',
        'published_at' => 'datetime',
        'photos' => 'array',
        'is_visible' => 'boolean',
        'is_featured' => 'boolean',
        'raw_payload' => 'array',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(GoogleReviewLocation::class, 'google_review_location_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    public function isManual(): bool
    {
        return ($this->source ?: 'google') !== 'google';
    }

    public function sourceLabel(): string
    {
        $source = $this->source ?: 'google';

        return self::SOURCE_LABELS[$source] ?? 'Testimoni Pelanggan';
    }

    /**
     * @return array<int, string>
     */
    public function normalizedPhotos(): array
    {
        $raw = is_array($this->photos) ? $this->photos : [];

        return array_values(array_filter(array_map(
            static fn ($url) => is_string($url) ? trim($url) : '',
            $raw
        ), static fn (string $url) => $url !== ''));
    }

    public function scopeVisible($query)
    {
        return $query->where('is_visible', true);
    }

    public function scopeWithText($query)
    {
        return $query->whereNotNull('text')->where('text', '!=', '');
    }
}
