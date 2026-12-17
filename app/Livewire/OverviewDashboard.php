<?php

namespace App\Livewire;

use App\Models\DeviceStatus;
use App\Models\IrrigationLog;
use App\Models\MlPrediction;
use App\Models\TelemetryReading;
use Livewire\Component;

class OverviewDashboard extends Component
{
    public string $deviceId = 'okra-tpst-01';
    public string $locationLabel = 'Lahan Okra – TPST Undip (7m × 0,7m)';
    public string $lastUpdate = '-';

    public bool $loraOnline = false;
    public bool $mqttConnected = false;
    public int $rssi = 0;

    public ?float $moisture1 = null;
    public ?float $moisture2 = null;
    public ?float $moisture3 = null;
    public ?float $moisture4 = null;

    public float $soilMoisture = 0.0;
    public float $lightIntensity = 0.0;
    public float $soilPh = 0.0;
    public float $flowRateLpm = 0.0;
    public float $totalVolumeTodayL = 0.0;

    public string $moistureLabel = '-';
    public string $lightLabel = '-';
    public string $activeRule = '-';
    public ?float $fuzzyOutput = null;
    public string $fuzzyOutputLabel = '-';
    public int $fuzzyDurationSec = 0;

    public string $controlMode = 'AUTO';
    public bool $pumpOn = false;
    public bool $valveOn = false;
    public int $remainingSec = 0;
    public string $failsafeState = 'OK';
    public int $manualDurationSec = 30;

    public array $recentIrrigations = [];
    public ?array $latestPrediction = null;

    public function mount(): void
    {
        $this->refreshDashboardData();
    }

    private function resolveFuzzyOutputLabel(?float $fuzzyOutput): string
    {
        if ($fuzzyOutput === null) {
            return '-';
        }

        if ($fuzzyOutput >= 180.0) {
            return 'Kencang';
        }

        if ($fuzzyOutput >= 60.0) {
            return 'Sedang';
        }

        return 'Mati';
    }

    public function refreshDashboardData(): void
    {
        $status = DeviceStatus::where('device_id', $this->deviceId)->first();
        $latestTelemetry = TelemetryReading::where('device_id', $this->deviceId)
            ->latest('recorded_at')
            ->latest('id')
            ->first();

        if ($status) {
            $this->loraOnline = (bool) $status->lora_online;
            $this->mqttConnected = (bool) $status->mqtt_connected;
            $this->rssi = (int) ($status->rssi ?? 0);
            $this->controlMode = (string) ($status->control_mode ?? 'AUTO');
            $this->pumpOn = (bool) $status->pump_on;
            $this->valveOn = (bool) $status->valve_on;
            $this->remainingSec = (int) ($status->remaining_sec ?? 0);
            $this->failsafeState = (string) ($status->failsafe_state ?? 'OK');
        }

        if ($latestTelemetry) {
            $this->moisture1 = $latestTelemetry->moisture_1 !== null ? (float) $latestTelemetry->moisture_1 : null;
            $this->moisture2 = $latestTelemetry->moisture_2 !== null ? (float) $latestTelemetry->moisture_2 : null;
            $this->moisture3 = $latestTelemetry->moisture_3 !== null ? (float) $latestTelemetry->moisture_3 : null;
            $this->moisture4 = $latestTelemetry->moisture_4 !== null ? (float) $latestTelemetry->moisture_4 : null;

            $this->soilMoisture = (float) $latestTelemetry->soil_moisture;
            $this->lightIntensity = (float) $latestTelemetry->light_intensity;
            $this->soilPh = (float) $latestTelemetry->soil_ph;
            $this->flowRateLpm = (float) $latestTelemetry->flow_rate_lpm;
            $this->moistureLabel = (string) ($latestTelemetry->moisture_label ?? '-');
            $this->lightLabel = (string) ($latestTelemetry->light_label ?? '-');
            $this->activeRule = (string) ($latestTelemetry->active_rule ?? '-');
            $this->fuzzyOutput = $latestTelemetry->fuzzy_output !== null ? (float) $latestTelemetry->fuzzy_output : null;
            $this->fuzzyOutputLabel = $this->resolveFuzzyOutputLabel($this->fuzzyOutput);
            $this->fuzzyDurationSec = (int) ($latestTelemetry->fuzzy_duration_sec ?? 0);
            $this->lastUpdate = optional($latestTelemetry->recorded_at)->format('d M Y H:i:s') ?? now()->format('d M Y H:i:s');
        } else {
            $this->moisture1 = null;
            $this->moisture2 = null;
            $this->moisture3 = null;
            $this->moisture4 = null;
            $this->fuzzyOutput = null;
            $this->fuzzyOutputLabel = '-';
            $this->lastUpdate = 'Menunggu data';
        }

        $todayVolume = IrrigationLog::where('device_id', $this->deviceId)
            ->whereDate('started_at', today())
            ->sum('volume_liters');

        $this->totalVolumeTodayL = round((float) $todayVolume, 2);

        $this->recentIrrigations = IrrigationLog::where('device_id', $this->deviceId)
            ->latest('started_at')
            ->latest('id')
            ->take(10)
            ->get()
            ->map(function (IrrigationLog $log) {
                return [
                    'time' => optional($log->started_at)->format('H:i:s') ?? '-',
                    'mode' => $log->mode,
                    'moisture' => $log->soil_moisture_start !== null ? number_format((float) $log->soil_moisture_start, 1) . '%' : '-',
                    'light' => $log->light_intensity_start !== null ? (float) $log->light_intensity_start . ' Lux' : '-',
                    'duration' => $log->duration_sec . ' dtk',
                    'volume' => number_format((float) $log->volume_liters, 2) . ' L',
                    'status' => $log->status,
                ];
            })
            ->toArray();

        $latestPrediction = MlPrediction::query()
            ->where('device_id', $this->deviceId)
            ->orderByDesc('predicted_at')
            ->orderByDesc('id')
            ->first();

        if ($latestPrediction) {
            $predFuzzyOut = $latestPrediction->fuzzy_output !== null
                ? (float) $latestPrediction->fuzzy_output
                : $this->fuzzyOutput;

            $this->latestPrediction = [
                'status' => (string) ($latestPrediction->status ?? 'insufficient_data'),
                'model_version' => (string) ($latestPrediction->model_version ?? '-'),
                'predicted_at' => optional($latestPrediction->predicted_at)->format('d M Y H:i:s') ?? '-',
                'target_time' => optional($latestPrediction->target_time)->format('H:i:s') ?? '-',
                'horizon_minutes' => (int) ($latestPrediction->horizon_minutes ?? 30),
                'predicted_water_liters' => $latestPrediction->predicted_water_liters !== null
                    ? number_format((float) $latestPrediction->predicted_water_liters, 3) . ' L'
                    : '-',
                'predicted_duration_sec' => $latestPrediction->predicted_duration_sec !== null
                    ? (int) $latestPrediction->predicted_duration_sec . ' dtk'
                    : '-',
                'fuzzy_output' => $predFuzzyOut !== null
                    ? number_format($predFuzzyOut, 1) . ' / 255'
                    : '-',
                'fuzzy_duration_sec' => $latestPrediction->fuzzy_duration_sec !== null
                    ? (int) $latestPrediction->fuzzy_duration_sec . ' dtk'
                    : $this->fuzzyDurationSec . ' dtk',
                'predicted_soil_moisture' => $latestPrediction->predicted_soil_moisture !== null
                    ? number_format((float) $latestPrediction->predicted_soil_moisture, 2) . '%'
                    : '-',
                'moisture_drop_pct' => $latestPrediction->moisture_drop_pct !== null
                    ? number_format((float) $latestPrediction->moisture_drop_pct, 2) . '%'
                    : '-',
            ];
        } else {
            $this->latestPrediction = null;
        }
    }

    public function render()
    {
        return view('livewire.overview-dashboard')
            ->layout('layouts.app');
    }
}