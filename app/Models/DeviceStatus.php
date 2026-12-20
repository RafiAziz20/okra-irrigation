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
        'bh1750_ok' => 'boolean',
        'ph_ok' => 'boolean',
        'pump_on' => 'boolean',
        'pump_pwm' => 'integer',
        'valve_on' => 'boolean',
        'zones_json' => 'array',
        'remaining_sec' => 'integer',
        'total_volume_l' => 'float',
        'daily_volume_l' => 'float',
        'last_seen_at' => 'datetime',
    ];
}
