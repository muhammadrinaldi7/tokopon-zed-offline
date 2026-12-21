<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ProductAccurate extends Model implements HasMedia
{
    use InteractsWithMedia;

    // Now using auto-increment ID
    protected $guarded = ['id'];

    protected $casts = [
        'raw_data' => 'array',
        'specifications' => 'array',
        'base_price' => 'decimal:2',
        'base_cost' => 'decimal:2',
        'buy_price' => 'integer',
        'custom_sell_price' => 'integer',
        'has_sn' => 'boolean',
        'is_addon' => 'boolean',
        'is_featured' => 'boolean',
        'featured_order' => 'integer',
        'business_unit_id' => 'integer',
        'media_source_product_id' => 'integer',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')
            ->singleFile();

        $this->addMediaCollection('gallery');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(300)
            ->height(300);
    }

    public function product()
    {
        return $this->hasOneThrough(Product::class, ProductVariant::class, 'product_accurate_id', 'id', 'id', 'product_id');
    }

    public function productVariants()
    {
        return $this->hasMany(ProductVariant::class, 'product_accurate_id', 'id');
    }

    public function secondProductVariants()
    {
        return $this->hasMany(SecondProductVariant::class, 'product_accurate_id', 'id');
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function warehouseStocks()
    {
        return $this->morphMany(WarehouseStock::class, 'variant', 'variant_type', 'variant_id');
    }

    public function productSerialNumbers()
    {
        return $this->hasMany(ProductSerialNumber::class, 'product_accurate_id', 'id');
    }

    public function buybackDevice()
    {
        return $this->hasOne(BuybackDevice::class, 'product_accurate_id', 'id');
    }

    /**
     * SKU induk tempat produk ini meminjam foto cover/galeri (menghindari duplikasi upload untuk varian memori/kapasitas sama).
     */
    public function mediaSource()
    {
        return $this->belongsTo(self::class, 'media_source_product_id');
    }

    /**
     * Daftar SKU varian lain yang sedang meminjam foto dari SKU ini.
     */
    public function mediaBorrowers()
    {
        return $this->hasMany(self::class, 'media_source_product_id');
    }

    /**
     * Ambil model sumber foto langsung jika SKU ini meminjam dari SKU lain (1 hop aman tanpa loop).
     */
    public function resolveDirectMediaSource(): ?self
    {
        if (!$this->media_source_product_id || (int) $this->media_source_product_id === (int) $this->id) {
            return null;
        }

        $source = $this->mediaSource;
        if (!$source || (int) $source->id === (int) $this->id) {
            return null;
        }

        return $source;
    }

    /**
     * Ambil URL thumbnail/cover efektif dengan prioritas:
     * 1) Cover milik SKU ini sendiri
     * 2) Media dari SKU sumber (mediaSource) bila ditautkan
     * 3) Fallback Product lama / ProductVariant milik SKU ini
     */
    public function getEffectiveCoverUrl(?string $default = null): ?string
    {
        if ($this->hasMedia('cover')) {
            return $this->getFirstMediaUrl('cover');
        }

        if ($source = $this->resolveDirectMediaSource()) {
            $sourceCover = self::extractNodeCoverUrl($source);
            if ($sourceCover !== null) {
                return $sourceCover;
            }
        }

        return self::extractNodeCoverUrl($this) ?? $default;
    }

    /**
     * Ambil seluruh daftar URL foto (cover + galeri + legacy/variant fallback) untuk detail produk & gallery API.
     *
     * @return array<int, string>
     */
    public function getEffectiveImageUrls(): array
    {
        $images = [];

        if ($this->hasMedia('cover') || $this->hasMedia('gallery')) {
            $images = array_merge($images, self::extractNodeDirectMediaUrls($this));
        } elseif ($source = $this->resolveDirectMediaSource()) {
            $images = array_merge($images, self::extractNodeAllImageUrls($source));
        }

        // Lengkapi dengan fallback Product lama & variant dari SKU ini
        $images = array_merge($images, self::extractNodeFallbackMediaUrls($this));

        return array_values(array_unique(array_filter($images)));
    }

    /**
     * Ambil item galeri efektif untuk UI kurasi (termasuk penanda apakah dipinjam dari SKU lain).
     *
     * @return array<int, array{id:int, url:string, is_borrowed:bool}>
     */
    public function getEffectiveGalleryItems(): array
    {
        $isBorrowed = false;
        $target = $this;

        if (!$this->hasMedia('cover') && !$this->hasMedia('gallery')) {
            if ($source = $this->resolveDirectMediaSource()) {
                $target = $source;
                $isBorrowed = true;
            }
        }

        $items = [];
        foreach ($target->getMedia('gallery') as $media) {
            $items[] = [
                'id' => $media->id,
                'url' => $media->getFullUrl(),
                'is_borrowed' => $isBorrowed,
            ];
        }

        return $items;
    }

    /**
     * Ekstrak cover URL dari 1 node ProductAccurate beserta fallback Product/Variant-nya.
     */
    protected static function extractNodeCoverUrl(self $node): ?string
    {
        if ($node->hasMedia('cover')) {
            return $node->getFirstMediaUrl('cover');
        }
        if ($node->hasMedia('gallery')) {
            return $node->getFirstMediaUrl('gallery');
        }

        if ($node->product && $node->product->hasMedia('cover')) {
            return $node->product->getFirstMediaUrl('cover');
        }
        if ($node->productVariants && $node->productVariants->isNotEmpty()) {
            $firstVariant = $node->productVariants->first();
            if ($firstVariant && $firstVariant->hasMedia('variant_image')) {
                return $firstVariant->getFirstMediaUrl('variant_image');
            }
        }
        if ($node->secondProductVariants && $node->secondProductVariants->isNotEmpty()) {
            $firstSecondVariant = $node->secondProductVariants->first();
            if ($firstSecondVariant && $firstSecondVariant->hasMedia('variant_image')) {
                return $firstSecondVariant->getFirstMediaUrl('variant_image');
            }
        }

        return null;
    }

    /**
     * Ekstrak URL cover & gallery yang terunggah langsung di node ProductAccurate.
     */
    protected static function extractNodeDirectMediaUrls(self $node): array
    {
        $urls = [];
        if ($node->hasMedia('cover')) {
            $urls[] = $node->getFirstMediaUrl('cover');
        }
        if ($node->hasMedia('gallery')) {
            foreach ($node->getMedia('gallery') as $media) {
                $urls[] = $media->getFullUrl();
            }
        }
        return $urls;
    }

    /**
     * Ekstrak URL fallback dari relasi Product lama & Variant pada node ProductAccurate.
     */
    protected static function extractNodeFallbackMediaUrls(self $node): array
    {
        $urls = [];
        if ($node->product) {
            foreach ($node->product->getMedia('cover') as $media) {
                $urls[] = $media->getFullUrl();
            }
            foreach ($node->product->getMedia('gallery') as $media) {
                $urls[] = $media->getFullUrl();
            }
        }
        foreach ($node->productVariants as $variant) {
            if ($variant->hasMedia('variant_image')) {
                $urls[] = $variant->getFirstMediaUrl('variant_image');
            }
        }
        foreach ($node->secondProductVariants as $variant) {
            if ($variant->hasMedia('variant_image')) {
                $urls[] = $variant->getFirstMediaUrl('variant_image');
            }
        }
        return $urls;
    }

    /**
     * Gabungkan media langsung + fallback dari 1 node ProductAccurate.
     */
    protected static function extractNodeAllImageUrls(self $node): array
    {
        return array_merge(
            self::extractNodeDirectMediaUrls($node),
            self::extractNodeFallbackMediaUrls($node)
        );
    }

    /**
     * Ambil deskripsi efektif (prioritas deskripsi lokal di ProductAccurate, lalu Product lama, lalu Accurate detailNotes).
     */
    public function getEffectiveDescription(): ?string
    {
        $ownDesc = trim((string) ($this->description ?? ''));
        if ($ownDesc !== '') {
            return $ownDesc;
        }

        $legacyDesc = trim((string) ($this->product?->description ?? ''));
        if ($legacyDesc !== '') {
            return $legacyDesc;
        }

        $rawNotes = trim((string) ($this->raw_data['detailNotes'] ?? ''));
        return $rawNotes !== '' ? $rawNotes : null;
    }

    /**
     * Ambil peta spesifikasi efektif (`key => value`) dengan fallback ke Product lama bila ada.
     *
     * @return array<string, string>
     */
    public function getEffectiveSpecifications(): array
    {
        $source = is_array($this->specifications) && !empty($this->specifications)
            ? $this->specifications
            : (is_array($this->product?->specifications) ? $this->product->specifications : []);

        $normalized = [];
        foreach ($source as $key => $val) {
            $k = trim((string) $key);
            $v = trim((string) $val);
            if ($k !== '' && $v !== '') {
                $normalized[$k] = $v;
            }
        }

        return $normalized;
    }

    /**
     * Self-referencing relationship for polymorphic compatibility with ProductVariant/SecondProductVariant
     */
    public function accurateData()
    {
        return $this->belongsTo(self::class, 'id', 'id');
    }

    /**
     * Accessor fallback so $variant->accurateData always returns self when variant is ProductAccurate
     */
    public function getAccurateDataAttribute()
    {
        return $this;
    }

    /**
     * Hitung harga jual efektif untuk fitur Trade-In berdasarkan pengaturan sumber harga BU Second.
     * Jika mengambil harga dari Accurate (`base_price`), dapat diberikan persentase up harga (markup)
     * serta pembulatan kelipatan (misal Rp 10.000 / Rp 50.000 / Rp 100.000) secara dinamis dari Pengaturan.
     *
     * @param string $secondPriceSource     'custom_fallback' | 'custom_only' | 'accurate_only'
     * @param float  $accurateMarkupPercent Persentase up harga khusus saat memakai harga Accurate (0 = tanpa up)
     * @param int    $roundingStep          Kelipatan pembulatan ke atas saat markup aktif (0 = tanpa pembulatan kelipatan)
     * @return float
     */
    public function getEffectiveTradeInSellPrice(
        string $secondPriceSource = 'custom_fallback',
        float $accurateMarkupPercent = 0.0,
        int $roundingStep = 0
    ): float {
        if ((int) $this->business_unit_id !== 2) {
            return (float) ($this->base_price ?? 0);
        }

        $custom = (float) ($this->custom_sell_price ?? 0);
        $accurate = (float) ($this->base_price ?? 0);

        $markedUpAccurate = 0.0;
        if ($accurate > 0) {
            $safeMarkup = max(0.0, $accurateMarkupPercent);
            $calculated = round($accurate * (1 + ($safeMarkup / 100)));

            if ($safeMarkup > 0 && $roundingStep > 0) {
                $calculated = ceil($calculated / $roundingStep) * $roundingStep;
            }

            $markedUpAccurate = (float) $calculated;
        }

        return match ($secondPriceSource) {
            'custom_only' => $custom > 0 ? $custom : 0.0,
            'accurate_only' => $markedUpAccurate,
            default => $custom > 0 ? $custom : $markedUpAccurate,
        };
    }

    /**
     * Ekstrak atribut Model, RAM/Storage, Warna, dan Nama Tanpa Warna dari nama produk Accurate.
     *
     * Mendukung pola standar Accurate:
     * - "HP INFINIX GT 30 - 8/128GB - BLADE WHITE"
     * - "HP 2ND ASUS ROG PHONE 7 - 12/256GB - PHANTOM BLACK"
     * - "HP 2ND IPHONE 11 - 128GB - BLACK - INTER"
     * Maupun pola tanpa tanda hubung:
     * - "Apple iPhone 13 128GB Black (RESMI)"
     */
    public static function parseTradeInAttributes(?string $rawName, ?string $proyek = null, ?int $businessUnitId = null): array
    {
        $rawName = trim((string) $rawName);
        $normalizedProyek = strtoupper(trim((string) ($proyek ?: 'NON-PROYEK')));

        $prefix = '';
        if (preg_match('/^(HP\s+2ND|HP\s+SECOND)\s+/i', $rawName)) {
            $prefix = 'HP 2ND';
        } elseif (preg_match('/^HP\s+/i', $rawName)) {
            $prefix = 'HP';
        }

        $clean = trim((string) preg_replace('/^(HP\s+2ND\s+|HP\s+SECOND\s+|HP\s+)/i', '', $rawName));

        $ignoredTrailingTokens = array_filter([
            'RESMI',
            'INTER',
            'INTERNASIONAL',
            'BEACUKAI',
            'NON-PROYEK',
            'SECOND',
            '2ND',
            $normalizedProyek !== 'NON-PROYEK' ? $normalizedProyek : null,
        ]);

        $model = $clean;
        $storage = '';
        $color = null;

        if (str_contains($clean, ' - ')) {
            $segments = array_values(array_filter(array_map('trim', explode(' - ', $clean)), fn($s) => $s !== ''));

            $storageIdx = null;
            foreach ($segments as $idx => $seg) {
                if ($idx === 0) {
                    continue;
                }
                if (preg_match('/^(?:\d+\s*\/\s*)?\d+\s*(?:GB|TB)$/i', $seg) || preg_match('/^\d+\s*\/\s*\d+(?:GB|TB)?$/i', $seg)) {
                    $storageIdx = $idx;
                    break;
                }
            }

            if ($storageIdx !== null) {
                $model = implode(' - ', array_slice($segments, 0, $storageIdx));
                $storage = strtoupper((string) preg_replace('/\s+/', '', $segments[$storageIdx]));

                $tailSegments = array_slice($segments, $storageIdx + 1);
                $colorParts = [];
                foreach ($tailSegments as $tail) {
                    $tailUpper = strtoupper(trim($tail, " ()\t\n\r\0\x0B"));
                    if (in_array($tailUpper, $ignoredTrailingTokens, true)) {
                        continue;
                    }
                    $colorParts[] = $tail;
                }
                $color = !empty($colorParts) ? implode(' - ', $colorParts) : null;
            } elseif (count($segments) >= 2) {
                $model = $segments[0];
                $tailSegments = array_slice($segments, 1);
                $colorParts = [];
                foreach ($tailSegments as $tail) {
                    $tailUpper = strtoupper(trim($tail, " ()\t\n\r\0\x0B"));
                    if (in_array($tailUpper, $ignoredTrailingTokens, true)) {
                        continue;
                    }
                    $colorParts[] = $tail;
                }
                $color = !empty($colorParts) ? implode(' - ', $colorParts) : null;
            }
        } else {
            // Format spasi tanpa " - ", misal: "Apple iPhone 13 128GB Black (RESMI)"
            $stripped = (string) preg_replace('/\s*\((?:RESMI|INTER|INTERNASIONAL|BEACUKAI|SECOND|2ND)\)\s*/i', ' ', $clean);
            $stripped = trim((string) preg_replace('/\s+\b(?:RESMI|INTER|INTERNASIONAL|BEACUKAI|SECOND|2ND)\b$/i', '', trim($stripped)));

            if (preg_match('/^(.*?)\s+((?:\d+\/)?\d+\s*(?:GB|TB))(?:\s+(.*))?$/i', $stripped, $matches)) {
                $model = trim($matches[1]);
                $storage = strtoupper((string) preg_replace('/\s+/', '', $matches[2]));
                $afterStorage = trim($matches[3] ?? '');
                if ($afterStorage !== '') {
                    $afterUpper = strtoupper(trim($afterStorage, " ()\t\n\r\0\x0B"));
                    if (!in_array($afterUpper, $ignoredTrailingTokens, true)) {
                        $color = $afterStorage;
                    }
                }
            } else {
                $model = $stripped !== '' ? $stripped : $clean;
            }
        }

        $shortName = $storage !== '' ? "{$model} - {$storage}" : $model;
        $groupedName = $prefix !== '' ? "{$prefix} {$shortName}" : $shortName;

        $buPart = $businessUnitId !== null ? (string) $businessUnitId : '0';
        $modelKey = strtoupper((string) preg_replace('/\s+/', ' ', trim($model)));
        $groupKey = "{$buPart}|{$modelKey}|{$storage}|{$normalizedProyek}";

        return [
            'prefix' => $prefix,
            'model' => $model,
            'storage' => $storage,
            'color' => $color,
            'proyek' => $normalizedProyek,
            'short_name' => $shortName,
            'grouped_name' => $groupedName,
            'group_key' => $groupKey,
        ];
    }

    /**
     * Dapatkan group key tanpa warna (Business Unit + Model + Storage + Proyek).
     */
    public function getTradeInGroupKey(): string
    {
        return self::parseTradeInAttributes($this->name, $this->proyek, $this->business_unit_id)['group_key'];
    }
}
