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

    public function telemetry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['nullable', 'string', 'max:64'],
            'recorded_at' => ['nullable', 'date'],
            'moisture_1' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_2' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_3' => ['nullable', 'numeric', 'between:0,100'],
            'moisture_4' => ['nullable', 'numeric', 'between:0,100'],
            'soil_moisture' => ['nullable', 'numeric', 'between:0,100'],
            'light_intensity' => ['nullable', 'numeric', 'min:0'],
            'soil_ph' => ['nullable', 'numeric', 'between:0,14'],
            'flow_rate_lpm' => ['nullable', 'numeric', 'min:0'],
            'total_volume_l' => ['nullable', 'numeric', 'min:0'],
            'moisture_label' => ['nullable', 'string', 'max:50'],
            'light_label' => ['nullable', 'string', 'max:50'],
            'active_rule' => ['nullable', 'string', 'max:255'],
            'fuzzy_duration_sec' => ['nullable', 'integer', 'min:0'],
            'fuzzy_output' => ['nullable', 'numeric', 'between:0,255'],
        ]);

        $hasMoisture1To4 = isset($validated['moisture_1'])
            || isset($validated['moisture_2'])
            || isset($validated['moisture_3'])
            || isset($validated['moisture_4']);

        if (!isset($validated['soil_moisture']) && !$hasMoisture1To4) {
            return response()->json([
                'ok' => false,
                'message' => 'Minimal soil_moisture atau salah satu moisture_1..moisture_4 harus dikirim.',
            ], 422);
        }

        if (!isset($validated['soil_moisture']) && $hasMoisture1To4) {
            $zones = array_filter([
                $validated['moisture_1'] ?? null,
                $validated['moisture_2'] ?? null,
                $validated['moisture_3'] ?? null,
                $validated['moisture_4'] ?? null,
            ], static fn ($val) => $val !== null);

            if (!empty($zones)) {
                $validated['soil_moisture'] = round(array_sum($zones) / count($zones), 2);
            }
        }

        $validated['light_intensity'] = $validated['light_intensity'] ?? 0;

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
            'failsafe_state' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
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
        $validated = $request->validate([
            'device_id' => ['nullable', 'string', 'max:64'],
            'lora_online' => ['required', 'boolean'],
            'mqtt_connected' => ['required', 'boolean'],
            'rssi' => ['nullable', 'integer'],
            'control_mode' => ['nullable', 'string', 'max:20'],
            'pump_on' => ['required', 'boolean'],
            'valve_on' => ['required', 'boolean'],
            'remaining_sec' => ['nullable', 'integer', 'min:0'],
            'failsafe_state' => ['nullable', 'string', 'max:50'],
            'last_seen_at' => ['nullable', 'date'],
        ]);

        $record = $this->ingestService->updateStatus($validated);

        return response()->json([
            'ok' => true,
            'type' => 'status',
            'id' => $record->id,
        ]);
    }
}