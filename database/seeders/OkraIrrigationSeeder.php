<?php

namespace Database\Seeders;

use App\Models\DeviceStatus;
use App\Models\IrrigationLog;
use App\Models\TelemetryReading;
use Illuminate\Database\Seeder;

class OkraIrrigationSeeder extends Seeder
{
    public function run(): void
    {
        $deviceId = 'okra-tpst-01';

        DeviceStatus::updateOrCreate(
            ['device_id' => $deviceId],
            [
                'lora_online' => true,
                'mqtt_connected' => true,
                'rssi' => -68,
                'control_mode' => 'AUTO',
                'pump_on' => false,
                'valve_on' => false,
                'remaining_sec' => 0,
                'failsafe_state' => 'OK',
                'last_seen_at' => now(),
            ]
        );

        $samples = [
            [
                'soil_moisture' => 36.5,
                'light_intensity' => 34500,
                'soil_ph' => 6.4,
                'flow_rate_lpm' => 0.0,
                'total_volume_l' => 4.2,
                'moisture_label' => 'Kering',
                'light_label' => 'Terang',
                'active_rule' => 'R1: IF Kelembapan=Kering AND Cahaya=Terang THEN Durasi=Lama',
                'fuzzy_duration_sec' => 45,
                'recorded_at' => now()->subMinutes(20),
            ],
            [
                'soil_moisture' => 48.0,
                'light_intensity' => 28000,
                'soil_ph' => 6.5,
                'flow_rate_lpm' => 0.0,
                'total_volume_l' => 7.0,
                'moisture_label' => 'Cukup',
                'light_label' => 'Terang',
                'active_rule' => 'R4: IF Kelembapan=Cukup AND Cahaya=Terang THEN Durasi=Sedang',
                'fuzzy_duration_sec' => 25,
                'recorded_at' => now()->subMinutes(10),
            ],
            [
                'soil_moisture' => 56.2,
                'light_intensity' => 21400,
                'soil_ph' => 6.5,
                'flow_rate_lpm' => 0.0,
                'total_volume_l' => 7.0,
                'moisture_label' => 'Cukup',
                'light_label' => 'Sedang',
                'active_rule' => 'R5: IF Kelembapan=Cukup AND Cahaya=Sedang THEN Durasi=Singkat',
                'fuzzy_duration_sec' => 10,
                'recorded_at' => now(),
            ],
        ];

        foreach ($samples as $item) {
            TelemetryReading::create(array_merge($item, [
                'device_id' => $deviceId,
            ]));
        }

        IrrigationLog::create([
            'device_id' => $deviceId,
            'mode' => 'AUTO',
            'soil_moisture_start' => 36.5,
            'light_intensity_start' => 34500,
            'duration_sec' => 45,
            'volume_liters' => 4.20,
            'pump_used' => true,
            'valve_used' => true,
            'failsafe_state' => 'OK',
            'status' => 'Selesai',
            'started_at' => now()->subMinutes(20),
            'ended_at' => now()->subMinutes(19),
        ]);

        IrrigationLog::create([
            'device_id' => $deviceId,
            'mode' => 'AUTO',
            'soil_moisture_start' => 48.0,
            'light_intensity_start' => 28000,
            'duration_sec' => 25,
            'volume_liters' => 2.80,
            'pump_used' => true,
            'valve_used' => true,
            'failsafe_state' => 'OK',
            'status' => 'Selesai',
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(9),
        ]);
    }
}