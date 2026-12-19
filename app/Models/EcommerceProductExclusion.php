<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EcommerceProductExclusion extends Model
{
    public const TYPE_PRODUCT = 'product';

    public const TYPE_KEYWORD = 'keyword';

    public const MATCH_FIELDS = ['name', 'item_no', 'category'];

    protected $fillable = [
        'business_unit_id',
        'rule_type',
        'product_accurate_id',
        'match_field',
        'keyword',
        'reason',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'business_unit_id' => 'integer',
        'product_accurate_id' => 'integer',
        'is_active' => 'boolean',
        'created_by' => 'integer',
    ];

    public function productAccurate(): BelongsTo
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
