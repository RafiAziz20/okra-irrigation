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
        'soil_ph' => 'float',
        'flow_rate_lpm' => 'float',
        'total_volume_l' => 'float',
        'fuzzy_duration_sec' => 'integer',
        'fuzzy_output' => 'float',
        'recorded_at' => 'datetime',
    ];
}