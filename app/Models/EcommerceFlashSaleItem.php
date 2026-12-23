<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceFlashSaleItem extends Model
{
    public const PRICING_FIXED = 'fixed_price';
    public const PRICING_DISCOUNT_AMOUNT = 'discount_amount';
    public const PRICING_DISCOUNT_PERCENT = 'discount_percent';

    public const VALID_PRICING_TYPES = [
        self::PRICING_FIXED,
        self::PRICING_DISCOUNT_AMOUNT,
        self::PRICING_DISCOUNT_PERCENT,
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'product_serial_number_id' => 'integer',
        'flash_sale_price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'discount_value' => 'decimal:2',
        'min_margin_guard' => 'boolean',
        'quota_stock' => 'integer',
        'sold_stock' => 'integer',
        'is_active' => 'boolean',
    ];

    public function flashSale(): BelongsTo
    {
        return $this->belongsTo(EcommerceFlashSale::class, 'flash_sale_id');
    }

    public function productAccurate(): BelongsTo
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }

    public function productSerialNumber(): BelongsTo
    {
        return $this->belongsTo(ProductSerialNumber::class, 'product_serial_number_id');
    }

    public function getDiscountPercentAttribute(): int
    {
        if (!$this->original_price || $this->original_price <= $this->flash_sale_price) {
            return 0;
        }
        return (int) round((($this->original_price - $this->flash_sale_price) / $this->original_price) * 100);
    }

    public function getNormalizedPricingType(): string
    {
        $type = (string) ($this->pricing_type ?: self::PRICING_FIXED);
        return in_array($type, self::VALID_PRICING_TYPES, true) ? $type : self::PRICING_FIXED;
    }

    /**
     * Hitung harga promo efektif berdasarkan harga normal target (SKU atau unit IMEI).
     * Guard: promo fixed_price di level SKU tidak akan pernah menaikkan harga unit yang lebih murah.
     *
     * @return array{flash_sale_price: float, original_price: float, discount_percent: int, applied: bool, pricing_type: string, discount_value: float|null}
     */
    public function resolveEffectivePrice(float $normalPrice): array
    {
        $pricingType = $this->getNormalizedPricingType();
        $discountVal = $this->discount_value !== null ? (float) $this->discount_value : null;
        $orig = $normalPrice > 0
            ? $normalPrice
            : (float) ($this->original_price ?: $this->flash_sale_price);

        if ($orig <= 0) {
            return [
                'flash_sale_price' => (float) $this->flash_sale_price,
                'original_price' => (float) ($this->original_price ?: $this->flash_sale_price),
                'discount_percent' => 0,
                'applied' => false,
                'pricing_type' => $pricingType,
                'discount_value' => $discountVal,
            ];
        }

        if ($pricingType === self::PRICING_DISCOUNT_AMOUNT && $discountVal !== null && $discountVal > 0) {
            $sale = round($orig - $discountVal, 0);
        } elseif ($pricingType === self::PRICING_DISCOUNT_PERCENT && $discountVal !== null && $discountVal > 0) {
            $pct = min(99.0, max(0.0, $discountVal));
            $sale = round($orig * (1 - ($pct / 100)), 0);
        } else {
            $sale = (float) $this->flash_sale_price;
        }

        if ($sale <= 0 || $sale >= $orig) {
            return [
                'flash_sale_price' => $orig,
                'original_price' => $orig,
                'discount_percent' => 0,
                'applied' => false,
                'pricing_type' => $pricingType,
                'discount_value' => $discountVal,
            ];
        }

        return [
            'flash_sale_price' => $sale,
            'original_price' => $orig,
            'discount_percent' => (int) round((($orig - $sale) / $orig) * 100),
            'applied' => true,
            'pricing_type' => $pricingType,
            'discount_value' => $discountVal,
        ];
    }
}
