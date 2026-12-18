<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandCapitalOpeningBalance extends Model
{
    protected $fillable = [
        'business_unit_id',
        'brand_group_id',
        'effective_date',
        'opening_balance',
        'is_correction',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'opening_balance' => 'float',
        'is_correction' => 'boolean',
    ];

    public function brandGroup(): BelongsTo
    {
        return $this->belongsTo(BrandCapitalGroup::class, 'brand_group_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
