<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QontakRoomMapping extends Model
{
    protected $fillable = [
        'phone',
        'room_id',
        'customer_name',
        'channel',
        'channel_integration_id',
        'last_event',
        'last_event_at',
    ];

    protected $casts = [
        'last_event_at' => 'datetime',
    ];
}
