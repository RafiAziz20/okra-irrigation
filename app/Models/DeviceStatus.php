<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceStatus extends Model
{
    protected $table = 'device_statuses';

    protected $guarded = [];

    protected $casts = [
        'lora_online' => 'boolean',
        'mqtt_connected' => 'boolean',
        'rssi' => 'integer',
        'pump_on' => 'boolean',
        'valve_on' => 'boolean',
        'remaining_sec' => 'integer',
        'last_seen_at' => 'datetime',
    ];
}