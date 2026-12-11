<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingPromo extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'posted_at' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function skus()
    {
        return $this->hasMany(MarketingPromoSku::class);
    }

    public function products()
    {
        return $this->belongsToMany(
            ProductAccurate::class,
            'marketing_promo_skus',
            'marketing_promo_id',
            'product_accurate_id'
        )->withTimestamps();
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
