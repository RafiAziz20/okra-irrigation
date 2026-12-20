<?php

namespace App\Services;

use App\Models\DeviceStatus;
use App\Models\IrrigationLog;
use App\Models\TelemetryReading;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LoggerIngestService
{
    private function normalizeMode(?string $mode): string
    {
        $upper = strtoupper(trim((string) $mode));
        if (str_starts_with($upper, 'AUTO')) {
            return 'AUTO';
        }
        if ($upper === 'MANUAL') {
            return 'MANUAL';
        }

        return $upper !== '' ? substr($upper, 0, 16) : 'AUTO';
    }

    private function normalizeZones(mixed $zones): ?array
    {
        if (!is_array($zones)) {
            return null;
        }

        $normalized = [];
        foreach ($zones as $z) {
            if (!is_array($z) || !isset($z['id'])) {
                continue;
            }
            $ok = (bool) ($z['ok'] ?? false);
            $rules = [];
            if (is_array($z['rules'] ?? null)) {
                foreach ($z['rules'] as $rule) {
                    if (!is_array($rule) || !isset($rule['r'], $rule['a'])) {
                        continue;
                    }
                    $rNum = (int) $rule['r'];
                    $alpha = round((float) $rule['a'], 2);
                    if ($rNum >= 1 && $rNum <= 9 && $alpha > 0.0) {
                        $rules[] = ['r' => $rNum, 'a' => $alpha];
                    }
                }
                usort($rules, static fn ($a, $b) => $a['r'] <=> $b['r']);
            }

            $normalized[] = [
                'id' => (int) $z['id'],
                'ok' => $ok,
                'lembab' => ($ok && isset($z['lembab']) && $z['lembab'] !== null) ? round((float) $z['lembab'], 1) : null,
                'pwm' => isset($z['pwm']) ? max(0, min(255, (int) $z['pwm'])) : 0,
                'valve' => (bool) ($z['valve'] ?? false),
                'rules' => $rules,
            ];
        }

        usort($normalized, static fn ($a, $b) => $a['id'] <=> $b['id']);

        return $normalized;
    }

    public function storeTelemetry(array $payload): TelemetryReading
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $recordedAt = isset($payload['recorded_at'])
            ? Carbon::parse($payload['recorded_at'], $tz)->setTimezone($tz)
            : now($tz);

        $moisture1 = isset($payload['moisture_1']) ? (float) $payload['moisture_1'] : null;
        $moisture2 = isset($payload['moisture_2']) ? (float) $payload['moisture_2'] : null;
        $moisture3 = isset($payload['moisture_3']) ? (float) $payload['moisture_3'] : null;
        $moisture4 = isset($payload['moisture_4']) ? (float) $payload['moisture_4'] : null;

        if (array_key_exists('soil_moisture', $payload) && $payload['soil_moisture'] !== null) {
            $soilMoisture = (float) $payload['soil_moisture'];
        } else {
            $zones = array_filter(
                [$moisture1, $moisture2, $moisture3, $moisture4],
                static fn ($value) => $value !== null
            );

            $soilMoisture = !empty($zones)
                ? round(array_sum($zones) / count($zones), 2)
                : null;
        }

        return TelemetryReading::create([
            'device_id' => $payload['device_id'] ?? 'okra-tpst-01',
            'control_mode' => isset($payload['control_mode']) ? $this->normalizeMode($payload['control_mode']) : null,
            'moisture_1' => $moisture1,
            'moisture_2' => $moisture2,
            'moisture_3' => $moisture3,
            'moisture_4' => $moisture4,
            'soil_moisture' => $soilMoisture,
            'light_intensity' => isset($payload['light_intensity']) ? round((float) $payload['light_intensity'], 2) : null,
            'bh1750_ok' => array_key_exists('bh1750_ok', $payload) && $payload['bh1750_ok'] !== null ? (bool) $payload['bh1750_ok'] : null,
            'soil_ph' => isset($payload['soil_ph']) ? round((float) $payload['soil_ph'], 2) : null,
            'ph_ok' => array_key_exists('ph_ok', $payload) && $payload['ph_ok'] !== null ? (bool) $payload['ph_ok'] : null,
            'flow_rate_lpm' => isset($payload['flow_rate_lpm']) ? (float) $payload['flow_rate_lpm'] : 0.0,
            'total_volume_l' => isset($payload['total_volume_l']) ? (float) $payload['total_volume_l'] : 0.0,
            'pump_on' => array_key_exists('pump_on', $payload) && $payload['pump_on'] !== null ? (bool) $payload['pump_on'] : null,
            'pump_pwm' => isset($payload['pump_pwm']) ? (int) $payload['pump_pwm'] : null,
            'moisture_label' => $payload['moisture_label'] ?? null,
            'light_label' => $payload['light_label'] ?? null,
            'active_rule' => $payload['active_rule'] ?? null,
            'fuzzy_duration_sec' => isset($payload['fuzzy_duration_sec']) ? (int) $payload['fuzzy_duration_sec'] : 0,
            'fuzzy_output' => isset($payload['fuzzy_output']) ? (float) $payload['fuzzy_output'] : null,
            'zones_json' => $this->normalizeZones($payload['zones'] ?? null),
            'recorded_at' => $recordedAt,
        ]);
    }

    public function storeIrrigation(array $payload): IrrigationLog
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $startedAt = isset($payload['started_at'])
            ? Carbon::parse($payload['started_at'], $tz)->setTimezone($tz)
            : now($tz);

        $endedAt = isset($payload['ended_at'])
            ? Carbon::parse($payload['ended_at'], $tz)->setTimezone($tz)
            : now($tz);

        return IrrigationLog::create([
            'device_id' => $payload['device_id'] ?? 'okra-tpst-01',
            'mode' => $this->normalizeMode($payload['mode'] ?? 'AUTO'),
            'soil_moisture_start' => isset($payload['soil_moisture_start']) ? (float) $payload['soil_moisture_start'] : null,
            'light_intensity_start' => isset($payload['light_intensity_start']) ? round((float) $payload['light_intensity_start'], 2) : null,
            'duration_sec' => (int) ($payload['duration_sec'] ?? 0),
            'volume_liters' => round((float) ($payload['volume_liters'] ?? 0.0), 2),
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
        $tz = config('app.timezone', 'Asia/Jakarta');
        $deviceId = $payload['device_id'] ?? 'okra-tpst-01';
        $lastSeenAt = isset($payload['last_seen_at'])
            ? Carbon::parse($payload['last_seen_at'], $tz)->setTimezone($tz)
            : now($tz);

        return DB::transaction(function () use ($payload, $deviceId, $lastSeenAt, $tz) {
            $existing = DeviceStatus::where('device_id', $deviceId)->lockForUpdate()->first();

            $incomingTotal = isset($payload['total_volume_l']) ? (float) $payload['total_volume_l'] : null;
            $dailyVolume = $existing ? (float) ($existing->daily_volume_l ?? 0.0) : 0.0;

            $isNewDay = !$existing
                || !$existing->last_seen_at
                || $existing->last_seen_at->copy()->setTimezone($tz)->toDateString() !== $lastSeenAt->toDateString();

            if ($isNewDay) {
                $dailyVolume = 0.0;
            }

            if ($incomingTotal !== null && $existing && $existing->total_volume_l !== null) {
                $prevTotal = (float) $existing->total_volume_l;
                // Jika total_liter turun (ESP32 restart), hitung dari 0 lagi
                $delta = $incomingTotal >= $prevTotal
                    ? ($incomingTotal - $prevTotal)
                    : $incomingTotal;
                $dailyVolume = round($dailyVolume + max(0.0, $delta), 2);
            }

            $rawMode = $payload['raw_mode'] ?? $payload['control_mode'] ?? ($existing?->raw_mode);
            $controlMode = $this->normalizeMode($payload['control_mode'] ?? $rawMode ?? 'AUTO');

            $data = [
                'lora_online' => (bool) ($payload['lora_online'] ?? true),
                'mqtt_connected' => (bool) ($payload['mqtt_connected'] ?? true),
                'rssi' => isset($payload['rssi']) ? (int) $payload['rssi'] : ($existing?->rssi),
                'bh1750_ok' => array_key_exists('bh1750_ok', $payload) && $payload['bh1750_ok'] !== null ? (bool) $payload['bh1750_ok'] : $existing?->bh1750_ok,
                'ph_ok' => array_key_exists('ph_ok', $payload) && $payload['ph_ok'] !== null ? (bool) $payload['ph_ok'] : $existing?->ph_ok,
                'control_mode' => $controlMode,
                'raw_mode' => $rawMode ? substr((string) $rawMode, 0, 32) : null,
                'pump_on' => (bool) ($payload['pump_on'] ?? false),
                'pump_pwm' => isset($payload['pump_pwm']) ? max(0, min(255, (int) $payload['pump_pwm'])) : 0,
                'valve_on' => (bool) ($payload['valve_on'] ?? false),
                'zones_json' => array_key_exists('zones', $payload) ? $this->normalizeZones($payload['zones']) : $existing?->zones_json,
                'remaining_sec' => (int) ($payload['remaining_sec'] ?? 0),
                'total_volume_l' => $incomingTotal ?? $existing?->total_volume_l,
                'daily_volume_l' => $dailyVolume,
                'failsafe_state' => $payload['failsafe_state'] ?? 'OK',
                'last_seen_at' => $lastSeenAt,
            ];

            if ($existing) {
                $existing->update($data);
                return $existing->fresh();
            }

            return DeviceStatus::create(array_merge(['device_id' => $deviceId], $data));
        });
    }
}
