<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BrandCapitalGroup extends Model
{
    protected $fillable = [
        'business_unit_id',
        'proyek',
        'name',
        'sort_order',
        'rules',
        'target_amount',
        'target_updated_by',
        'target_updated_at',
        'is_active',
    ];

    protected $casts = [
        'rules' => 'array',
        'target_amount' => 'float',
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
}
