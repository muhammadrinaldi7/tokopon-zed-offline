<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandCapitalAccurateItem extends Model
{
    protected $fillable = [
        'snapshot_id',
        'business_unit_id',
        'item_no',
        'item_name',
        'product_accurate_id',
        'proyek',
        'brand_group_id',
        'is_ldu',
        'quantity',
        'item_total_price',
        'allocated_owing',
    ];

    protected $casts = [
        'quantity' => 'float',
        'item_total_price' => 'float',
        'allocated_owing' => 'float',
        'is_ldu' => 'boolean',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BrandCapitalAccurateSnapshot::class, 'snapshot_id');
    }

    public function brandGroup(): BelongsTo
    {
        return $this->belongsTo(BrandCapitalGroup::class, 'brand_group_id');
    }

    public function productAccurate(): BelongsTo
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }
}
