<?php

namespace App\Livewire;

use App\Models\DeviceCommand;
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
    public string $lastSeenHuman = '-';
    public ?int $secondsSinceLastSeen = null;

    public bool $nodeOnline = false;
    public bool $loraOnline = false;
    public bool $mqttConnected = false;

    public ?float $moisture1 = null;
    public ?float $moisture2 = null;
    public ?float $moisture3 = null;
    public ?float $moisture4 = null;

    public ?float $soilMoisture = null;
    public ?float $lightIntensity = null;
    public ?int $estLightLux = null;
    public ?bool $bh1750Ok = null;
    public ?float $soilPh = null;
    public ?bool $phOk = null;
    public float $flowRateLpm = 0.0;
    public float $totalVolumeTodayL = 0.0;

    public string $moistureLabel = '-';
    public string $lightLabel = '-';
    public string $activeRule = '-';
    public ?float $fuzzyOutput = null;
    public string $fuzzyOutputLabel = '-';

    public string $controlMode = 'AUTO';
    public string $rawMode = '-';
    public bool $pumpOn = false;
    public int $pumpPwm = 0;
    public bool $valveOn = false;
    public bool $anyValveOpen = false;
    public bool $hasSensorError = false;
    public string $failsafeState = 'OK';

    public array $zones = [];
    public ?int $selectedZoneId = null;

    public ?string $controlFeedback = null;
    public string $controlFeedbackType = 'info';
    public ?int $controlFeedbackExpiresAt = null;
    public array $recentCommands = [];

    public array $fuzzyRulesMeta = [
        1 => ['light' => 'Mendung', 'moisture' => 'Basah', 'output' => 'Mati'],
        2 => ['light' => 'Mendung', 'moisture' => 'Lembab', 'output' => 'Mati'],
        3 => ['light' => 'Mendung', 'moisture' => 'Kering', 'output' => 'Sedang'],
        4 => ['light' => 'Cerah', 'moisture' => 'Basah', 'output' => 'Mati'],
        5 => ['light' => 'Cerah', 'moisture' => 'Lembab', 'output' => 'Sedang'],
        6 => ['light' => 'Cerah', 'moisture' => 'Kering', 'output' => 'Kencang'],
        7 => ['light' => 'Terik', 'moisture' => 'Basah', 'output' => 'Mati'],
        8 => ['light' => 'Terik', 'moisture' => 'Lembab', 'output' => 'Sedang'],
        9 => ['light' => 'Terik', 'moisture' => 'Kering', 'output' => 'Kencang'],
    ];

    public array $recentIrrigations = [];
    public ?array $latestPrediction = null;

    public function mount(): void
    {
        $this->refreshDashboardData();
    }

    public function selectZone(int $zoneId): void
    {
        if ($zoneId >= 1 && $zoneId <= 4) {
            $this->selectedZoneId = $zoneId;
        }
    }

    public function closeZoneModal(): void
    {
        $this->selectedZoneId = null;
    }

    public function clearControlFeedback(): void
    {
        $this->controlFeedback = null;
        $this->controlFeedbackExpiresAt = null;
    }

    private function setFeedback(string $type, string $message): void
    {
        $this->controlFeedbackType = $type;
        $this->controlFeedback = $message;
        $this->controlFeedbackExpiresAt = time() + 12;
    }

    private function enqueueCommand(string $cmd, array $payload, string $summary, bool $requiresManual = false): void
    {
        $this->refreshDashboardData();

        if (!$this->nodeOnline) {
            $this->setFeedback(
                'error',
                "Node ESP32 sedang offline (>15 dtk). Perintah {$summary} dibatalkan agar tidak tereksekusi tertunda."
            );
            return;
        }

        if ($requiresManual && $this->controlMode === 'AUTO') {
            $this->setFeedback(
                'error',
                "Aktifkan Mode MANUAL terlebih dahulu sebelum menjalankan {$summary}."
            );
            return;
        }

        $record = DeviceCommand::create([
            'device_id' => $this->deviceId,
            'cmd' => $cmd,
            'payload_json' => $payload,
            'status' => 'pending',
            'requested_by_ip' => request()->ip(),
            'note' => $summary,
        ]);

        $this->setFeedback(
            'success',
            "Perintah {$summary} masuk antrean (#{$record->id}) menuju smartirrigation/projek01/cmd."
        );
        $this->loadRecentCommands();
    }

    public function sendModeAuto(): void
    {
        $this->enqueueCommand('MODE_AUTO', ['cmd' => 'MODE_AUTO'], 'Mode AUTO', false);
    }

    public function sendModeManual(): void
    {
        $this->enqueueCommand('MODE_MANUAL', ['cmd' => 'MODE_MANUAL'], 'Mode MANUAL (matikan aktuator)', false);
    }

    public function sendZoneIrrigation(int $zoneId, bool $state): void
    {
        if ($zoneId < 1 || $zoneId > 4) {
            return;
        }
        $label = $state ? 'ON' : 'OFF';
        $this->enqueueCommand(
            'IRIGASI_ZONA',
            ['cmd' => 'IRIGASI_ZONA', 'id' => $zoneId, 'state' => $state],
            "Irigasi Z{$zoneId} {$label}",
            true
        );
    }

    public function sendValve(int $zoneId, bool $state): void
    {
        if ($zoneId < 1 || $zoneId > 4) {
            return;
        }
        $label = $state ? 'BUKA' : 'TUTUP';
        $this->enqueueCommand(
            'SET_VALVE',
            ['cmd' => 'SET_VALVE', 'id' => $zoneId, 'state' => $state],
            "Valve V{$zoneId} {$label}",
            true
        );
    }

    public function sendPump(bool $state): void
    {
        $label = $state ? 'ON (PWM 255)' : 'OFF';
        $this->enqueueCommand(
            'SET_POMPA',
            ['cmd' => 'SET_POMPA', 'state' => $state],
            "Pompa {$label}",
            true
        );
    }

    public function sendResetFlow(): void
    {
        $this->enqueueCommand('RESET_FLOW', ['cmd' => 'RESET_FLOW'], 'Reset Flow (0.00 L)', false);
    }

    private function formatCommandDetail(DeviceCommand $row): string
    {
        $p = is_array($row->payload_json) ? $row->payload_json : [];
        $cmd = (string) $row->cmd;

        if ($cmd === 'IRIGASI_ZONA') {
            $id = (int) ($p['id'] ?? 0);
            $st = !empty($p['state']) ? 'ON' : 'OFF';
            return "Z{$id} + Pompa → {$st}";
        }
        if ($cmd === 'SET_VALVE') {
            $id = (int) ($p['id'] ?? 0);
            $st = !empty($p['state']) ? 'BUKA' : 'TUTUP';
            return "V{$id} → {$st}";
        }
        if ($cmd === 'SET_POMPA') {
            return !empty($p['state']) ? 'Pompa → ON (255)' : 'Pompa → OFF (0)';
        }
        if ($cmd === 'MODE_AUTO') {
            return 'Pindah ke MENU_AUTO';
        }
        if ($cmd === 'MODE_MANUAL') {
            return 'MENU_MANUAL (stop semua)';
        }
        if ($cmd === 'RESET_FLOW') {
            return 'total_liter → 0.00 L';
        }

        return '-';
    }

    private function loadRecentCommands(): void
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $this->recentCommands = DeviceCommand::where('device_id', $this->deviceId)
            ->latest('id')
            ->take(5)
            ->get()
            ->map(function (DeviceCommand $row) use ($tz) {
                return [
                    'id' => $row->id,
                    'time' => optional($row->created_at)->copy()->setTimezone($tz)->format('H:i:s') ?? '-',
                    'cmd' => (string) $row->cmd,
                    'detail' => $this->formatCommandDetail($row),
                    'status' => (string) $row->status,
                    'note' => (string) ($row->note ?? ''),
                ];
            })
            ->toArray();
    }

    private function trapmf(float $x, float $a, float $b, float $c, float $d): float
    {
        if ($x <= $a || $x >= $d) {
            return 0.0;
        }
        if ($x >= $b && $x <= $c) {
            return 1.0;
        }
        if ($x > $a && $x < $b) {
            return ($x - $a) / ($b - $a);
        }

        return ($d - $x) / ($d - $c);
    }

    private function trimf(float $x, float $a, float $b, float $c): float
    {
        if ($x <= $a || $x >= $c) {
            return 0.0;
        }
        if ($x == $b) {
            return 1.0;
        }
        if ($x > $a && $x < $b) {
            return ($x - $a) / ($b - $a);
        }

        return ($c - $x) / ($c - $b);
    }

    private function resolveMoistureLabel(?float $moisture): string
    {
        if ($moisture === null) {
            return '-';
        }
        $x = max(0.0, min(100.0, $moisture));
        $scores = [
            'Kering' => $this->trapmf($x, 0, 0, 25, 45),
            'Lembab' => $this->trimf($x, 35, 55, 75),
            'Basah' => $this->trapmf($x, 65, 80, 100, 100),
        ];
        arsort($scores);

        return (string) array_key_first($scores);
    }

    private function resolveLightLabel(?float $cahayaW): string
    {
        if ($cahayaW === null) {
            return '-';
        }
        $x = max(0.0, min(1000.0, $cahayaW));
        $scores = [
            'Mendung' => $this->trapmf($x, 0, 0, 100, 300),
            'Cerah' => $this->trimf($x, 200, 450, 700),
            'Terik' => $this->trapmf($x, 600, 800, 1000, 1000),
        ];
        arsort($scores);

        return (string) array_key_first($scores);
    }

    private function resolveFuzzyOutputLabel(?float $fuzzyOutput): string
    {
        if ($fuzzyOutput === null) {
            return '-';
        }
        if ($fuzzyOutput >= 180.0) {
            return 'Kencang';
        }
        if ($fuzzyOutput >= 65.0) {
            return 'Sedang';
        }

        return 'Mati';
    }

    private function formatElapsed(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        if ($seconds < 60) {
            return $seconds . ' dtk lalu';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . ' mnt lalu';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' jam lalu';
        }

        return floor($seconds / 86400) . ' hari lalu';
    }

    private function buildMlViewState(?MlPrediction $row, string $tz): ?array
    {
        if (!$row) {
            return null;
        }

        $horizon = (int) ($row->horizon_minutes ?? 60);
        $dryThreshold = $row->dry_threshold_pct !== null ? (float) $row->dry_threshold_pct : 45.0;
        $rawZones = is_array($row->zones_prediction_json) ? $row->zones_prediction_json : [];
        $progress = is_array($row->training_progress_json) ? $row->training_progress_json : [];
        $metrics = is_array($row->metrics_json) ? $row->metrics_json : [];

        $zonesOut = [];
        $indexed = [];
        foreach ($rawZones as $rz) {
            if (is_array($rz) && isset($rz['id'])) {
                $indexed[(int) $rz['id']] = $rz;
            }
        }

        $fastestEta = null;
        $fastestZone = null;
        for ($i = 1; $i <= 4; $i++) {
            $item = $indexed[$i] ?? [];
            $pItem = is_array($item['progress'] ?? null)
                ? $item['progress']
                : (is_array(($progress['zones'] ?? null)[(string) $i] ?? null) ? $progress['zones'][(string) $i] : []);
            $mItem = is_array($item['metrics'] ?? null) ? $item['metrics'] : [];

            $etaStatus = (string) ($item['eta_status'] ?? 'unavailable');
            $etaMinutes = isset($item['eta_minutes']) && $item['eta_minutes'] !== null ? (int) $item['eta_minutes'] : null;
            if (($etaStatus === 'already_dry' || $etaStatus === 'countdown') && $etaMinutes !== null) {
                if ($fastestEta === null || $etaMinutes < $fastestEta) {
                    $fastestEta = $etaMinutes;
                    $fastestZone = "M{$i}";
                }
            }

            $zonesOut[] = [
                'id' => $i,
                'status' => (string) ($item['status'] ?? 'insufficient_data'),
                'current_moisture' => isset($item['current_moisture']) && $item['current_moisture'] !== null
                    ? (float) $item['current_moisture']
                    : null,
                'predicted_moisture' => isset($item['predicted_moisture']) && $item['predicted_moisture'] !== null
                    ? (float) $item['predicted_moisture']
                    : null,
                'drop_pct' => isset($item['drop_pct']) && $item['drop_pct'] !== null
                    ? (float) $item['drop_pct']
                    : null,
                'rate_per_hour' => isset($item['rate_per_hour']) && $item['rate_per_hour'] !== null
                    ? (float) $item['rate_per_hour']
                    : null,
                'eta_status' => $etaStatus,
                'eta_minutes' => $etaMinutes,
                'eta_label' => (string) ($item['eta_label'] ?? '-'),
                'lag_fallback' => (bool) ($item['lag_fallback'] ?? false),
                'mae' => isset($mItem['mae']) && $mItem['mae'] !== null ? (float) $mItem['mae'] : null,
                'baseline_zero_mae' => isset($mItem['baseline_zero_mae']) && $mItem['baseline_zero_mae'] !== null
                    ? (float) $mItem['baseline_zero_mae']
                    : null,
                'r2' => isset($mItem['r2']) && $mItem['r2'] !== null ? (float) $mItem['r2'] : null,
                'beats_zero_baseline' => $mItem['beats_zero_baseline'] ?? null,
                'test_samples' => isset($mItem['test_samples']) && $mItem['test_samples'] !== null
                    ? (int) $mItem['test_samples']
                    : null,
                'ready_windows' => (int) ($pItem['ready_windows'] ?? 0),
                'natural_windows' => (int) ($pItem['natural_windows'] ?? 0),
                'irrigated_windows' => (int) ($pItem['irrigated_windows'] ?? 0),
                'min_required' => (int) ($pItem['min_required'] ?? ($progress['min_zone_samples'] ?? 36)),
                'pct' => (int) ($pItem['pct'] ?? 0),
                'model_ready' => (bool) ($pItem['model_ready'] ?? false),
            ];
        }

        return [
            'status' => (string) ($row->status ?? 'insufficient_data'),
            'status_note' => (string) ($row->status_note ?? ''),
            'model_version' => (string) ($row->model_version ?? '-'),
            'predicted_at' => optional($row->predicted_at)->copy()->setTimezone($tz)->format('d M Y H:i:s') ?? '-',
            'target_time' => optional($row->target_time)->copy()->setTimezone($tz)->format('H:i:s') ?? '-',
            'horizon_minutes' => $horizon,
            'dry_threshold_pct' => $dryThreshold,
            'avg_predicted_moisture' => $row->predicted_soil_moisture !== null
                ? number_format((float) $row->predicted_soil_moisture, 1) . '%'
                : '-',
            'avg_drop_pct' => $row->moisture_drop_pct !== null
                ? number_format((float) $row->moisture_drop_pct, 2) . '%'
                : '-',
            'fastest_zone' => $fastestZone,
            'fastest_eta_minutes' => $fastestEta,
            'zones_trained' => (int) ($metrics['zones_trained'] ?? 0),
            'avg_mae' => isset($metrics['avg_mae']) && $metrics['avg_mae'] !== null
                ? number_format((float) $metrics['avg_mae'], 2)
                : null,
            'avg_baseline_zero_mae' => isset($metrics['avg_baseline_zero_mae']) && $metrics['avg_baseline_zero_mae'] !== null
                ? number_format((float) $metrics['avg_baseline_zero_mae'], 2)
                : null,
            'avg_r2' => isset($metrics['avg_r2']) && $metrics['avg_r2'] !== null
                ? number_format((float) $metrics['avg_r2'], 2)
                : null,
            'total_telemetry_rows' => (int) ($progress['total_telemetry_rows'] ?? 0),
            'total_grid_bins' => (int) ($progress['total_grid_bins'] ?? 0),
            'last_trained_at' => (string) ($progress['last_trained_at'] ?? ''),
            'zones' => $zonesOut,
        ];
    }

    public function refreshDashboardData(): void
    {
        if ($this->controlFeedbackExpiresAt !== null && time() > $this->controlFeedbackExpiresAt) {
            $this->clearControlFeedback();
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $status = DeviceStatus::where('device_id', $this->deviceId)->first();
        $latestTelemetry = TelemetryReading::where('device_id', $this->deviceId)
            ->latest('recorded_at')
            ->latest('id')
            ->first();

        $lastSeenAt = $status?->last_seen_at
            ? $status->last_seen_at->copy()->setTimezone($tz)
            : ($latestTelemetry?->recorded_at ? $latestTelemetry->recorded_at->copy()->setTimezone($tz) : null);

        if ($lastSeenAt) {
            $nowLocal = now($tz);
            $this->secondsSinceLastSeen = $lastSeenAt->greaterThan($nowLocal)
                ? 0
                : (int) floor($lastSeenAt->diffInSeconds($nowLocal, true));
            $this->lastSeenHuman = $this->formatElapsed($this->secondsSinceLastSeen);
            $this->lastUpdate = $lastSeenAt->format('d M Y H:i:s') . ' WIB';
        } else {
            $this->secondsSinceLastSeen = null;
            $this->lastSeenHuman = '-';
            $this->lastUpdate = 'Menunggu data';
        }

        $this->nodeOnline = $this->secondsSinceLastSeen !== null && $this->secondsSinceLastSeen <= 15;
        $this->loraOnline = $this->nodeOnline;
        $this->mqttConnected = $status ? ((bool) $status->mqtt_connected && $this->nodeOnline) : false;

        if ($status) {
            $this->controlMode = (string) ($status->control_mode ?? 'AUTO');
            $this->rawMode = (string) ($status->raw_mode ?? $this->controlMode);
            $this->pumpOn = (bool) $status->pump_on;
            $this->pumpPwm = (int) ($status->pump_pwm ?? 0);
            $this->valveOn = (bool) $status->valve_on;
            $this->bh1750Ok = $status->bh1750_ok;
            $this->phOk = $status->ph_ok;
        }

        if ($latestTelemetry) {
            $this->moisture1 = $latestTelemetry->moisture_1 !== null ? (float) $latestTelemetry->moisture_1 : null;
            $this->moisture2 = $latestTelemetry->moisture_2 !== null ? (float) $latestTelemetry->moisture_2 : null;
            $this->moisture3 = $latestTelemetry->moisture_3 !== null ? (float) $latestTelemetry->moisture_3 : null;
            $this->moisture4 = $latestTelemetry->moisture_4 !== null ? (float) $latestTelemetry->moisture_4 : null;

            $this->soilMoisture = $latestTelemetry->soil_moisture !== null ? (float) $latestTelemetry->soil_moisture : null;
            $this->lightIntensity = $latestTelemetry->light_intensity !== null ? (float) $latestTelemetry->light_intensity : null;
            $this->soilPh = $latestTelemetry->soil_ph !== null ? (float) $latestTelemetry->soil_ph : null;
            $this->flowRateLpm = (float) ($latestTelemetry->flow_rate_lpm ?? 0.0);

            if ($this->bh1750Ok === null) {
                $this->bh1750Ok = $latestTelemetry->bh1750_ok;
            }
            if ($this->phOk === null) {
                $this->phOk = $latestTelemetry->ph_ok;
            }

            $this->moistureLabel = (string) ($latestTelemetry->moisture_label ?: $this->resolveMoistureLabel($this->soilMoisture));
            $this->lightLabel = ($this->bh1750Ok === false)
                ? 'ERR'
                : (string) ($latestTelemetry->light_label ?: $this->resolveLightLabel($this->lightIntensity));

            $this->activeRule = $this->controlMode === 'AUTO'
                ? (string) ($latestTelemetry->active_rule ?? '-')
                : 'Nonaktif (Mode bukan AUTO)';

            $this->fuzzyOutput = $this->controlMode === 'AUTO'
                ? ($status ? (float) $this->pumpPwm : ($latestTelemetry->fuzzy_output !== null ? (float) $latestTelemetry->fuzzy_output : null))
                : null;
            $this->fuzzyOutputLabel = $this->resolveFuzzyOutputLabel($this->fuzzyOutput);
        } else {
            $this->moisture1 = $this->moisture2 = $this->moisture3 = $this->moisture4 = null;
            $this->soilMoisture = null;
            $this->lightIntensity = null;
            $this->soilPh = null;
            $this->moistureLabel = '-';
            $this->lightLabel = '-';
            $this->activeRule = '-';
            $this->fuzzyOutput = null;
            $this->fuzzyOutputLabel = '-';
        }

        $this->estLightLux = ($this->bh1750Ok !== false && $this->lightIntensity !== null)
            ? (int) round($this->lightIntensity * 120.0)
            : null;

        $rawZones = $status?->zones_json;
        if (!is_array($rawZones) || empty($rawZones)) {
            $rawZones = $latestTelemetry?->zones_json;
        }

        $indexedRaw = [];
        if (is_array($rawZones)) {
            foreach ($rawZones as $rz) {
                if (isset($rz['id'])) {
                    $indexedRaw[(int) $rz['id']] = $rz;
                }
            }
        }

        $fallbackMoistures = [
            1 => $this->moisture1,
            2 => $this->moisture2,
            3 => $this->moisture3,
            4 => $this->moisture4,
        ];

        $zonesBuilt = [];
        $anySoilError = false;
        $anyOpen = false;
        for ($i = 1; $i <= 4; $i++) {
            $rz = $indexedRaw[$i] ?? null;
            $ok = $rz !== null ? (bool) ($rz['ok'] ?? false) : null;
            $lembab = $rz !== null
                ? ($ok && isset($rz['lembab']) && $rz['lembab'] !== null ? (float) $rz['lembab'] : null)
                : $fallbackMoistures[$i];
            $pwm = $rz !== null ? (int) ($rz['pwm'] ?? 0) : 0;
            $valve = $rz !== null ? (bool) ($rz['valve'] ?? false) : false;
            $rules = ($rz !== null && $this->controlMode === 'AUTO' && is_array($rz['rules'] ?? null))
                ? $rz['rules']
                : [];

            if ($ok === false) {
                $anySoilError = true;
            }
            if ($valve) {
                $anyOpen = true;
            }

            $zonesBuilt[$i] = [
                'id' => $i,
                'ok' => $ok,
                'lembab' => $lembab,
                'label' => $ok === false ? 'ERR' : $this->resolveMoistureLabel($lembab),
                'pwm' => $pwm,
                'pwm_label' => $this->resolveFuzzyOutputLabel((float) $pwm),
                'valve' => $valve,
                'rules' => $rules,
            ];
        }
        $this->zones = $zonesBuilt;
        $this->anyValveOpen = $anyOpen;

        $this->hasSensorError = ($this->bh1750Ok === false) || ($this->phOk === false) || $anySoilError;
        if (!$this->nodeOnline) {
            $this->failsafeState = $this->pumpOn ? 'OFFLINE (POMPA ON!)' : 'NODE OFFLINE';
        } elseif ($this->hasSensorError) {
            $this->failsafeState = 'SENSOR ERR';
        } else {
            $this->failsafeState = 'OK';
        }

        $todayLogVolume = (float) IrrigationLog::where('device_id', $this->deviceId)
            ->whereDate('started_at', today($tz))
            ->sum('volume_liters');

        $statusDailyVolume = 0.0;
        if ($status && $status->last_seen_at && $status->last_seen_at->copy()->setTimezone($tz)->isToday()) {
            $statusDailyVolume = (float) ($status->daily_volume_l ?? 0.0);
        }

        $this->totalVolumeTodayL = round(max($todayLogVolume, $statusDailyVolume), 2);

        $this->recentIrrigations = IrrigationLog::where('device_id', $this->deviceId)
            ->latest('started_at')
            ->latest('id')
            ->take(10)
            ->get()
            ->map(function (IrrigationLog $log) use ($tz) {
                $modeStr = strtoupper((string) $log->mode);
                return [
                    'time' => optional($log->started_at)->copy()->setTimezone($tz)->format('H:i:s') ?? '-',
                    'mode' => str_starts_with($modeStr, 'AUTO') ? 'AUTO' : $modeStr,
                    'moisture' => $log->soil_moisture_start !== null ? number_format((float) $log->soil_moisture_start, 1) . '%' : '-',
                    'light' => $log->light_intensity_start !== null ? number_format((float) $log->light_intensity_start, 1) . ' W/m²' : '-',
                    'duration' => $log->duration_sec . ' dtk',
                    'volume' => number_format((float) $log->volume_liters, 2) . ' L',
                    'status' => $log->status,
                ];
            })
            ->toArray();

        $this->loadRecentCommands();

        $latestPredictionRow = MlPrediction::query()
            ->where('device_id', $this->deviceId)
            ->orderByDesc('predicted_at')
            ->orderByDesc('id')
            ->first();

        $this->latestPrediction = $this->buildMlViewState($latestPredictionRow, $tz);
    }

    public function render()
    {
        return view('livewire.overview-dashboard')
            ->layout('layouts.app');
    }
}
