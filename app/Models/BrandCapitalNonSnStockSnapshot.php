<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot stok non-SN per tanggal cut-off dari Accurate (/item/list-stock.do).
 */
class BrandCapitalNonSnStockSnapshot extends Model
{
    protected $fillable = [
        'business_unit_id',
        'proyek',
        'snapshot_date',
        'product_accurate_id',
        'item_no',
        'item_name',
        'qty_total',
        'qty_excluded',
        'qty_active',
        'unit_cost',
        'total_value',
        'synced_at',
    ];

    protected $casts = [
        'snapshot_date' => 'date',
        'synced_at' => 'datetime',
        'qty_total' => 'float',
        'qty_excluded' => 'float',
        'qty_active' => 'float',
        'unit_cost' => 'float',
        'total_value' => 'float',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function productAccurate(): BelongsTo
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }
}
