<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IrrigationLog extends Model
{
    protected $table = 'irrigation_logs';

    protected $guarded = [];

    protected $casts = [
        'soil_moisture_start' => 'float',
        'light_intensity_start' => 'integer',
        'duration_sec' => 'integer',
        'volume_liters' => 'float',
        'pump_used' => 'boolean',
        'valve_used' => 'boolean',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];
}