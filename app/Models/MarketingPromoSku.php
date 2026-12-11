<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingPromoSku extends Model
{
    protected $guarded = ['id'];

    public function promo()
    {
        return $this->belongsTo(MarketingPromo::class, 'marketing_promo_id');
    }

    public function product()
    {
        return $this->belongsTo(ProductAccurate::class, 'product_accurate_id');
    }
}
