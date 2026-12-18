<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleReview extends Model
{
    protected $fillable = [
        'google_review_location_id',
        'google_review_id',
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
        'is_visible',
        'is_featured',
        'raw_payload',
    ];

    protected $casts = [
        'rating' => 'integer',
        'published_at' => 'datetime',
        'is_visible' => 'boolean',
        'is_featured' => 'boolean',
        'raw_payload' => 'array',
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(GoogleReviewLocation::class, 'google_review_location_id');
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
