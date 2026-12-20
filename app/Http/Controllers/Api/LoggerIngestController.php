<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LoggerIngestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoggerIngestController extends Controller
{
    public function __construct(
        private readonly LoggerIngestService $ingestService
    ) {}

    private function zoneRules(): array
    {
        return [
            'zones' => ['nullable', 'array', 'max:4'],
            'zones.*.id' => ['required_with:zones', 'integer', 'between:1,4'],
            'zones.*.ok' => ['required_with:zones', 'boolean'],
            'zones.*.lembab' => ['nullable', 'numeric', 'between:0,100'],
            'zones.*.pwm' => ['nullable', 'integer', 'between:0,255'],
            'zones.*.valve' => ['required_with:zones', 'boolean'],
            'zones.*.rules' => ['nullable', 'array', 'max:9'],
            'zones.*.rules.*.r' => ['required_with:zones.*.rules', 'integer', 'between:1,9'],
            'zones.*.rules.*.a' => ['required_with:zones.*.rules', 'numeric', 'between:0,1'],
        ];
    }

    public function telemetry(Request $request): JsonResponse
    {
        $validated = $request->validate(array_merge([
            'device_id' => ['nullable', 'string', 'max:64'],
            'control_mode' => ['nullable', 'string', 'max:20'],
            'recorded_at' => ['nullable', 'date'],
            'moisture_1' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_2' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_3' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_4' => ['nullable', 'numeric', 'between:0,100'],
            'soil_moisture' => ['nullable', 'numeric', 'between:0,100'],
            'light_intensity' => ['nullable', 'numeric', 'min:0'],
            'bh1750_ok' => ['nullable', 'boolean'],
            'soil_ph' => ['nullable', 'numeric', 'between:0,14'],
            'ph_ok' => ['nullable', 'boolean'],
            'flow_rate_lpm' => ['nullable', 'numeric', 'min:0'],
            'total_volume_l' => ['nullable', 'numeric', 'min:0'],
            'pump_on' => ['nullable', 'boolean'],
            'pump_pwm' => ['nullable', 'integer', 'between:0,255'],
            'moisture_label' => ['nullable', 'string', 'max:30'],
            'light_label' => ['nullable', 'string', 'max:30'],
            'active_rule' => ['nullable', 'string', 'max:255'],
            'fuzzy_duration_sec' => ['nullable', 'integer', 'min:0'],
            'fuzzy_output' => ['nullable', 'numeric', 'between:0,255'],
        ], $this->zoneRules()));

        $record = $this->ingestService->storeTelemetry($validated);

        return response()->json([
            'ok' => true,
            'type' => 'telemetry',
            'id' => $record->id,
        ], 201);
    }

    public function irrigation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['nullable', 'string', 'max:64'],
            'mode' => ['nullable', 'string', 'max:20'],
            'soil_moisture_start' => ['nullable', 'numeric', 'between:0,100'],
            'light_intensity_start' => ['nullable', 'numeric', 'min:0'],
            'duration_sec' => ['required', 'integer', 'min:0'],
            'volume_liters' => ['required', 'numeric', 'min:0'],
            'pump_used' => ['nullable', 'boolean'],
            'valve_used' => ['nullable', 'boolean'],
            'failsafe_state' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', 'max:30'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date'],
        ]);

        $record = $this->ingestService->storeIrrigation($validated);

        return response()->json([
            'ok' => true,
            'type' => 'irrigation',
            'id' => $record->id,
        ], 201);
    }

    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate(array_merge([
            'device_id' => ['nullable', 'string', 'max:64'],
            'lora_online' => ['required', 'boolean'],
            'mqtt_connected' => ['required', 'boolean'],
            'rssi' => ['nullable', 'integer'],
            'bh1750_ok' => ['nullable', 'boolean'],
            'ph_ok' => ['nullable', 'boolean'],
            'control_mode' => ['nullable', 'string', 'max:20'],
            'raw_mode' => ['nullable', 'string', 'max:32'],
            'pump_on' => ['required', 'boolean'],
            'pump_pwm' => ['nullable', 'integer', 'between:0,255'],
            'valve_on' => ['required', 'boolean'],
            'remaining_sec' => ['nullable', 'integer', 'min:0'],
            'total_volume_l' => ['nullable', 'numeric', 'min:0'],
            'failsafe_state' => ['nullable', 'string', 'max:20'],
            'last_seen_at' => ['nullable', 'date'],
        ], $this->zoneRules()));

        $record = $this->ingestService->updateStatus($validated);

        return response()->json([
            'ok' => true,
            'type' => 'status',
            'id' => $record->id,
        ]);
    }
}
