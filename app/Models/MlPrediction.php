<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MlPrediction extends Model
{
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
        'dry_threshold_pct',
        'zones_prediction_json',
        'training_progress_json',
        'metrics_json',
        'model_version',
        'status',
        'status_note',
    ];

    protected $casts = [
        'predicted_at' => 'datetime',
        'target_time' => 'datetime',
        'soil_moisture' => 'float',
        'light_intensity' => 'float',
        'soil_ph' => 'float',
        'flow_rate_lpm' => 'float',
        'predicted_water_liters' => 'float',
        'predicted_duration_sec' => 'integer',
        'fuzzy_duration_sec' => 'integer',
        'fuzzy_output' => 'float',
        'predicted_soil_moisture' => 'float',
        'moisture_drop_pct' => 'float',
        'horizon_minutes' => 'integer',
        'dry_threshold_pct' => 'float',
        'zones_prediction_json' => 'array',
        'training_progress_json' => 'array',
        'metrics_json' => 'array',
    ];
}
