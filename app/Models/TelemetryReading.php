<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelemetryReading extends Model
{
    protected $table = 'telemetry_readings';

    protected $guarded = [];

    protected $casts = [
        'moisture_1' => 'float',
        'moisture_2' => 'float',
        'moisture_3' => 'float',
        'moisture_4' => 'float',
        'soil_moisture' => 'float',
        'light_intensity' => 'float',
        'bh1750_ok' => 'boolean',
        'soil_ph' => 'float',
        'ph_ok' => 'boolean',
        'flow_rate_lpm' => 'float',
        'total_volume_l' => 'float',
        'pump_on' => 'boolean',
        'pump_pwm' => 'integer',
        'fuzzy_duration_sec' => 'integer',
        'fuzzy_output' => 'float',
        'zones_json' => 'array',
        'recorded_at' => 'datetime',
    ];
}
