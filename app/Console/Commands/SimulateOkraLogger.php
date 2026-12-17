<?php

namespace App\Console\Commands;

use App\Models\TelemetryReading;
use App\Services\LoggerIngestService;
use Illuminate\Console\Command;

class SimulateOkraLogger extends Command
{
    protected $signature = 'okra:simulate-logger {--steps=10 : Jumlah siklus simulasi} {--interval=5 : Jeda antar kirim dalam detik}';

    protected $description = 'Simulasi pengiriman data logger satu arah (telemetry, status, irrigation) untuk node okra-tpst-01';

    public function handle(LoggerIngestService $ingestService): int
    {
        $steps = (int) $this->option('steps');
        $interval = (int) $this->option('interval');
        $deviceId = 'okra-tpst-01';

        $latest = TelemetryReading::where('device_id', $deviceId)->latest('recorded_at')->first();
        $moisture = $latest ? (float) $latest->soil_moisture : 55.0;
        $totalVolume = $latest ? (float) $latest->total_volume_l : 7.0;

        $this->info("Memulai simulasi data logger {$deviceId} ({$steps} langkah, jeda {$interval} detik)...");

        for ($i = 1; $i <= $steps; $i++) {
            $light = rand(18000, 39000);
            $ph = round(6.3 + (rand(0, 4) / 10), 2);
            $irrigatedNow = false;

            if ($moisture < 40.0) {
                $moistureStart = $moisture;
                $duration = 35;
                $addedVolume = 3.20;
                $totalVolume = round($totalVolume + $addedVolume, 2);

                $ingestService->storeIrrigation([
                    'device_id' => $deviceId,
                    'mode' => 'AUTO',
                    'soil_moisture_start' => $moistureStart,
                    'light_intensity_start' => $light,
                    'duration_sec' => $duration,
                    'volume_liters' => $addedVolume,
                    'pump_used' => true,
                    'valve_used' => true,
                    'failsafe_state' => 'OK',
                    'status' => 'Selesai',
                    'started_at' => now()->subSeconds($duration),
                    'ended_at' => now(),
                ]);

                $moisture = round(min(62.0, $moisture + 16.5), 1);
                $irrigatedNow = true;
            } else {
                $moisture = round(max(35.0, $moisture - (rand(15, 35) / 10)), 1);
            }

            $moistureLabel = $moisture < 42 ? 'Kering' : ($moisture <= 60 ? 'Cukup' : 'Basah');
            $lightLabel = $light < 15000 ? 'Redup' : ($light <= 30000 ? 'Sedang' : 'Terang');
            $fuzzySec = $moistureLabel === 'Kering' ? 35 : ($moistureLabel === 'Cukup' ? 10 : 0);
            $rule = "R-SIM: IF Kelembapan={$moistureLabel} AND Cahaya={$lightLabel} THEN Durasi={$fuzzySec}s";

            $ingestService->storeTelemetry([
                'device_id' => $deviceId,
                'soil_moisture' => $moisture,
                'light_intensity' => $light,
                'soil_ph' => $ph,
                'flow_rate_lpm' => 0.0,
                'total_volume_l' => $totalVolume,
                'moisture_label' => $moistureLabel,
                'light_label' => $lightLabel,
                'active_rule' => $rule,
                'fuzzy_duration_sec' => $fuzzySec,
                'recorded_at' => now(),
            ]);

            $ingestService->updateStatus([
                'device_id' => $deviceId,
                'lora_online' => true,
                'mqtt_connected' => true,
                'rssi' => rand(-72, -62),
                'control_mode' => 'AUTO',
                'pump_on' => false,
                'valve_on' => false,
                'remaining_sec' => 0,
                'failsafe_state' => 'OK',
                'last_seen_at' => now(),
            ]);

            $note = $irrigatedNow ? ' [+Log Penyiraman]' : '';
            $this->line("[{$i}/{$steps}] Moisture: {$moisture}% | Cahaya: {$light} Lux | pH: {$ph}{$note}");

            if ($i < $steps) {
                sleep($interval);
            }
        }

        $this->info('Simulasi selesai.');
        return self::SUCCESS;
    }
}