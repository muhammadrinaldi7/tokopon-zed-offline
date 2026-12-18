<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandCapitalGroup extends Model
{
    public const MARGIN_MODE_PERCENTAGE_SALES = 'percentage_sales';
    public const MARGIN_MODE_GROSS_MARGIN = 'gross_margin';

    protected $fillable = [
        'business_unit_id',
        'proyek',
        'name',
        'sort_order',
        'rules',
        'target_amount',
        'margin_split_percentage',
        'margin_split_mode',
        'target_updated_by',
        'target_updated_at',
        'is_active',
    ];

    public function isGrossMarginMode(): bool
    {
        return $this->margin_split_mode === self::MARGIN_MODE_GROSS_MARGIN;
    }

    protected $casts = [
        'rules' => 'array',
        'target_amount' => 'float',
        'margin_split_percentage' => 'float',
        'is_active' => 'boolean',
        'target_updated_at' => 'datetime',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function targetUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_updated_by');
    }

    public function accurateItems(): HasMany
    {
        return $this->hasMany(BrandCapitalAccurateItem::class, 'brand_group_id');
    }

    public function openingBalances(): HasMany
    {
        return $this->hasMany(BrandCapitalOpeningBalance::class, 'brand_group_id');
    }
}
