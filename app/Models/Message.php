<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Message extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const MEDIA_MODEL_TYPES = [
        self::class,
        'Message',
    ];

    protected $fillable = [
        'conversation_id',
        'user_id',
        'sender_type',
        'message',
        'product_accurate_id',
        'product_serial_number_id',
        'metadata',
        'read_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'read_at' => 'datetime',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments');
    }

    protected static function booted(): void
    {
        static::created(function (self $message): void {
            if (!$message->id || !Schema::hasTable('media')) {
                return;
            }

            DB::table('media')
                ->whereIn('model_type', self::MEDIA_MODEL_TYPES)
                ->where('model_id', $message->id)
                ->delete();

            $message->unsetRelation('media');
        });
    }

    public function getValidAttachments(): Collection
    {
        $msgCreatedAt = $this->created_at;

        return $this->getMedia('attachments')
            ->filter(function ($media) use ($msgCreatedAt): bool {
                if ($msgCreatedAt && $media->created_at) {
                    return $media->created_at->gte($msgCreatedAt->copy()->subMinutes(5));
                }

                return true;
            })
            ->values();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function productAccurate()
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }

    public function productSerialNumber()
    {
        return $this->belongsTo(ProductSerialNumber::class, 'product_serial_number_id');
    }

    public function isFromGuest(): bool
    {
        return $this->sender_type === 'guest';
    }

    public function isFromCustomer(): bool
    {
        return $this->sender_type === 'customer';
    }

    public function isFromCs(): bool
    {
        return $this->sender_type === 'cs';
    }

    public function isRead(): bool
    {
        return !is_null($this->read_at);
    }
}
