<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TokoponBridgeOrderLink extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'paid_at' => 'datetime',
        'request_payload' => 'array',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
