<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Warehouse extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_online_store' => 'boolean',
        'allow_online_delivery' => 'boolean',
        'allow_store_pickup' => 'boolean',
        'fulfillment_priority' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function scopeOnlineStore($query)
    {
        return $query->where(function ($q) {
            $q->where('is_online_store', true)
                ->orWhere('allow_online_delivery', true)
                ->orWhere('allow_store_pickup', true);
        });
    }

    public function scopeOnlineDelivery($query)
    {
        return $query->where(function ($q) {
            $q->where('allow_online_delivery', true)
                ->orWhere(function ($legacy) {
                    $legacy->where('is_online_store', true)
                        ->where('allow_store_pickup', false);
                });
        });
    }

    public function scopeStorePickup($query)
    {
        return $query->where('allow_store_pickup', true);
    }

    /**
     * Nama tampil cabang di storefront web/mobile (fallback ke name internal).
     */
    public function resolvedDisplayName(): string
    {
        $display = trim((string) ($this->display_name ?? ''));
        return $display !== '' ? $display : trim((string) $this->name);
    }

    /**
     * Slug stabil cabang untuk kebutuhan frontend routing / identifier.
     */
    public function resolvedSlug(): string
    {
        $slug = trim((string) ($this->slug ?? ''));
        return $slug !== '' ? $slug : Str::slug($this->resolvedDisplayName());
    }

    /**
     * Nomor WhatsApp terformat internasional (62...), fallback ke kolom phone.
     */
    public function resolvedWhatsappNumber(): ?string
    {
        $raw = trim((string) ($this->whatsapp ?? ''));
        if ($raw === '') {
            $raw = trim((string) ($this->phone ?? ''));
        }
        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    /**
     * URL WhatsApp (wa.me/62...) siap pakai frontend.
     */
    public function resolvedWhatsappUrl(?string $message = null): ?string
    {
        $number = $this->resolvedWhatsappNumber();
        if ($number === null) {
            return null;
        }

        $url = 'https://wa.me/' . $number;
        $trimmedMessage = $message !== null ? trim($message) : '';
        if ($trimmedMessage !== '') {
            $url .= '?text=' . rawurlencode($trimmedMessage);
        }

        return $url;
    }

    /**
     * URL Google Maps cabang (fallback ke koordinat lat/lng bila maps_url belum diisi).
     */
    public function resolvedMapsUrl(): ?string
    {
        $mapsUrl = trim((string) ($this->maps_url ?? ''));
        if ($mapsUrl !== '') {
            return $mapsUrl;
        }

        if ($this->latitude !== null && $this->longitude !== null) {
            return 'https://www.google.com/maps/search/?api=1&query=' . $this->latitude . ',' . $this->longitude;
        }

        return null;
    }

    /**
     * Ekstrak src URL bila admin mem-paste tag <iframe> Google Maps embed.
     */
    public static function normalizeEmbedMapUrl(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/<iframe\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $trimmed, $matches)) {
            $extracted = html_entity_decode(trim($matches[1]), ENT_QUOTES, 'UTF-8');
            return $extracted !== '' ? $extracted : null;
        }

        return $trimmed;
    }

    /**
     * Metadata storefront cabang terstandar untuk API catalog, mobile, dan stock breakdown.
     */
    public function toStorefrontMetadata(?string $whatsappMessage = null): array
    {
        $whatsapp = trim((string) ($this->whatsapp ?? ''));
        if ($whatsapp === '') {
            $whatsapp = trim((string) ($this->phone ?? ''));
        }

        return [
            'slug' => $this->resolvedSlug(),
            'display_name' => $this->resolvedDisplayName(),
            'city' => $this->city,
            'address' => $this->address,
            'phone' => $this->phone,
            'whatsapp' => $whatsapp !== '' ? $whatsapp : null,
            'whatsapp_url' => $this->resolvedWhatsappUrl($whatsappMessage),
            'operating_hours' => $this->operating_hours,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'maps_url' => $this->resolvedMapsUrl(),
            'embed_map_url' => $this->embed_map_url ?: null,
        ];
    }
}
