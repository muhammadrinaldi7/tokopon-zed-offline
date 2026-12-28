<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TokoponBridgeFeeSummary extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'summary_date' => 'date',
        'breakdown_payload' => 'array',
    ];
}
