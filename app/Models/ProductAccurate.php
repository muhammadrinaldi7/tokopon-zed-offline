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
        'has_sn' => 'boolean',
        'is_addon' => 'boolean',
        'business_unit_id' => 'integer',
    ];

    public function registerMediaCollections(): void
    {
        $catalogDisk = config('media-library.catalog_disk_name', 'public');

        $this->addMediaCollection('cover')
            ->useDisk($catalogDisk)
            ->singleFile();

        $this->addMediaCollection('gallery')
            ->useDisk($catalogDisk);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->width(300)
            ->height(300);
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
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
}
