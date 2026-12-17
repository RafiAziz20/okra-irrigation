<?php

namespace App\Services;

use App\Models\DeviceStatus;
use App\Models\IrrigationLog;
use App\Models\TelemetryReading;
use Illuminate\Support\Carbon;

class LoggerIngestService
{
    public function storeTelemetry(array $payload): TelemetryReading
    {
        $recordedAt = isset($payload['recorded_at'])
            ? Carbon::parse($payload['recorded_at'])
            : now();

        $moisture1 = isset($payload['moisture_1']) ? (float) $payload['moisture_1'] : null;
        $moisture2 = isset($payload['moisture_2']) ? (float) $payload['moisture_2'] : null;
        $moisture3 = isset($payload['moisture_3']) ? (float) $payload['moisture_3'] : null;
        $moisture4 = isset($payload['moisture_4']) ? (float) $payload['moisture_4'] : null;

        if (isset($payload['soil_moisture'])) {
            $soilMoisture = (float) $payload['soil_moisture'];
        } else {
            $zones = array_filter(
                [$moisture1, $moisture2, $moisture3, $moisture4],
                static fn ($value) => $value !== null
            );

            $soilMoisture = !empty($zones)
                ? round(array_sum($zones) / count($zones), 2)
                : 0.0;
        }

        return TelemetryReading::create([
            'device_id' => $payload['device_id'] ?? 'okra-tpst-01',
            'moisture_1' => $moisture1,
            'moisture_2' => $moisture2,
            'moisture_3' => $moisture3,
            'moisture_4' => $moisture4,
            'soil_moisture' => $soilMoisture,
            'light_intensity' => isset($payload['light_intensity']) ? (float) $payload['light_intensity'] : 0.0,
            'soil_ph' => isset($payload['soil_ph']) ? (float) $payload['soil_ph'] : null,
            'flow_rate_lpm' => isset($payload['flow_rate_lpm']) ? (float) $payload['flow_rate_lpm'] : 0.0,
            'total_volume_l' => isset($payload['total_volume_l']) ? (float) $payload['total_volume_l'] : 0.0,
            'moisture_label' => $payload['moisture_label'] ?? null,
            'light_label' => $payload['light_label'] ?? null,
            'active_rule' => $payload['active_rule'] ?? null,
            'fuzzy_duration_sec' => isset($payload['fuzzy_duration_sec']) ? (int) $payload['fuzzy_duration_sec'] : 0,
            'fuzzy_output' => isset($payload['fuzzy_output']) ? (float) $payload['fuzzy_output'] : null,
            'recorded_at' => $recordedAt,
        ]);
    }

    public function storeIrrigation(array $payload): IrrigationLog
    {
        $startedAt = isset($payload['started_at'])
            ? Carbon::parse($payload['started_at'])
            : now();

        $endedAt = isset($payload['ended_at'])
            ? Carbon::parse($payload['ended_at'])
            : now();

        return IrrigationLog::create([
            'device_id' => $payload['device_id'] ?? 'okra-tpst-01',
            'mode' => strtoupper($payload['mode'] ?? 'AUTO'),
            'soil_moisture_start' => isset($payload['soil_moisture_start']) ? (float) $payload['soil_moisture_start'] : null,
            'light_intensity_start' => isset($payload['light_intensity_start']) ? (float) $payload['light_intensity_start'] : null,
            'duration_sec' => (int) ($payload['duration_sec'] ?? 0),
            'volume_liters' => (float) ($payload['volume_liters'] ?? 0.0),
            'pump_used' => (bool) ($payload['pump_used'] ?? true),
            'valve_used' => (bool) ($payload['valve_used'] ?? true),
            'failsafe_state' => $payload['failsafe_state'] ?? 'OK',
            'status' => $payload['status'] ?? 'Selesai',
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
        ]);
    }

    public function updateStatus(array $payload): DeviceStatus
    {
        $lastSeenAt = isset($payload['last_seen_at'])
            ? Carbon::parse($payload['last_seen_at'])
            : now();

        return DeviceStatus::updateOrCreate(
            ['device_id' => $payload['device_id'] ?? 'okra-tpst-01'],
            [
                'lora_online' => (bool) ($payload['lora_online'] ?? true),
                'mqtt_connected' => (bool) ($payload['mqtt_connected'] ?? true),
                'rssi' => isset($payload['rssi']) ? (int) $payload['rssi'] : null,
                'control_mode' => strtoupper($payload['control_mode'] ?? 'AUTO'),
                'pump_on' => (bool) ($payload['pump_on'] ?? false),
                'valve_on' => (bool) ($payload['valve_on'] ?? false),
                'remaining_sec' => (int) ($payload['remaining_sec'] ?? 0),
                'failsafe_state' => $payload['failsafe_state'] ?? 'OK',
                'last_seen_at' => $lastSeenAt,
            ]
        );
    }
}