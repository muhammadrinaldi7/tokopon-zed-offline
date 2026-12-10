<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductSerialNumber extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'hpp' => 'decimal:2',
        'sell_price' => 'decimal:2',
        'sell_price_updated_at' => 'datetime',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function getVariantAttribute()
    {
        $variant = \App\Models\ProductVariant::with('product')->where('sku', $this->item_no)->first();
        if ($variant) {
            return $variant;
        }

        return \App\Models\SecondProductVariant::with('secondProduct')->where('sku', $this->item_no)->first();
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'id');
    }

    public function productAccurate()
    {
        return $this->belongsTo(ProductAccurate::class);
    }

    public function sellPriceUpdatedBy()
    {
        return $this->belongsTo(User::class, 'sell_price_updated_by');
    }

    public function inspections()
    {
        return $this->hasMany(DeviceInspection::class, 'imei', 'serial_number');
    }

    public function sellPhone()
    {
        return $this->hasOne(SellPhone::class, 'imei', 'serial_number')->latestOfMany();
    }

    public function approvalRequests()
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable');
    }

    /**
     * Cek apakah unit IMEI ini sudah memiliki harga jual khusus yang valid (> 0).
     */
    public function hasCustomSellPrice(): bool
    {
        return $this->sell_price !== null && (float) $this->sell_price > 0;
    }

    /**
     * Harga jual efektif unit: utamakan sell_price per IMEI, fallback ke base_price SKU.
     */
    public function getEffectiveSellPriceAttribute(): float
    {
        if ($this->hasCustomSellPrice()) {
            return (float) $this->sell_price;
        }

        return (float) $this->base_price;
    }

    /**
     * Scope unit fisik yang sudah siap ditayangkan online (sell_price sudah diisi > 0).
     */
    public function scopePricedForOnline($query)
    {
        return $query->whereNotNull('product_serial_numbers.sell_price')
            ->where('product_serial_numbers.sell_price', '>', 0);
    }

    public function getProductNameAttribute()
    {
        // 1. Cek dari relasi ProductAccurate
        if ($this->relationLoaded('productAccurate') && $this->productAccurate) {
            return $this->productAccurate->name;
        }

        if ($this->product_accurate_id && $this->productAccurate) {
            return $this->productAccurate->name;
        }

        $accurate = \App\Models\ProductAccurate::where('item_no', $this->item_no)->first();
        if ($accurate) {
            return $accurate->name;
        }

        // 2. Cek dari katalog lokal ProductVariant
        $variant = \App\Models\ProductVariant::with('product')->where('sku', $this->item_no)->first();
        if ($variant && $variant->product) {
            return $variant->product->name . ($variant->name && $variant->name !== 'Default' ? ' - ' . $variant->name : '');
        }

        // 3. Cek dari katalog SecondProductVariant
        $secondVariant = \App\Models\SecondProductVariant::with('secondProduct')->where('sku', $this->item_no)->first();
        if ($secondVariant && $secondVariant->secondProduct) {
            return $secondVariant->secondProduct->name . ($secondVariant->name ? ' - ' . $secondVariant->name : '');
        }

        return null;
    }

    public function getProyekAttribute()
    {
        if ($this->relationLoaded('productAccurate') && $this->productAccurate) {
            return $this->productAccurate->proyek;
        }

        if ($this->product_accurate_id && $this->productAccurate) {
            return $this->productAccurate->proyek;
        }

        return \App\Models\ProductAccurate::where('item_no', $this->item_no)->value('proyek');
    }

    public function getBasePriceAttribute()
    {
        if ($this->relationLoaded('productAccurate') && $this->productAccurate) {
            return (float) ($this->productAccurate->base_price ?? 0);
        }

        if ($this->product_accurate_id && $this->productAccurate) {
            return (float) ($this->productAccurate->base_price ?? 0);
        }

        $accurate = \App\Models\ProductAccurate::where('item_no', $this->item_no)->first();
        if ($accurate) {
            return (float) ($accurate->base_price ?? 0);
        }

        return 0;
    }
}
