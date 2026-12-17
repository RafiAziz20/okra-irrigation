<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MlPrediction extends Model
{
    use HasFactory;

    protected $table = 'ml_predictions';

    protected $fillable = [
        'device_id',
        'predicted_at',
        'target_time',
        'soil_moisture',
        'light_intensity',
        'soil_ph',
        'flow_rate_lpm',
        'predicted_water_liters',
        'predicted_duration_sec',
        'fuzzy_duration_sec',
        'fuzzy_output',
        'predicted_soil_moisture',
        'moisture_drop_pct',
        'horizon_minutes',
        'model_version',
        'status',
    ];

    protected $casts = [
        'predicted_at' => 'datetime',
        'target_time' => 'datetime',
        'soil_moisture' => 'decimal:2',
        'light_intensity' => 'decimal:2',
        'soil_ph' => 'decimal:2',
        'flow_rate_lpm' => 'decimal:3',
        'predicted_water_liters' => 'decimal:3',
        'predicted_duration_sec' => 'integer',
        'fuzzy_duration_sec' => 'integer',
        'fuzzy_output' => 'decimal:2',
        'predicted_soil_moisture' => 'decimal:2',
        'moisture_drop_pct' => 'decimal:2',
        'horizon_minutes' => 'integer',
    ];
}