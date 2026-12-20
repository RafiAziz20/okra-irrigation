<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Ubah tipe & nullability kolom yang sudah ada
        Schema::table('telemetry_readings', function (Blueprint $table) {
            $table->decimal('soil_moisture', 5, 2)->nullable()->change();
            $table->decimal('light_intensity', 7, 2)->nullable()->change();
            $table->decimal('soil_ph', 4, 2)->nullable()->change();
            $table->string('active_rule', 255)->nullable()->change();
        });

        // 2. Tambah kolom baru untuk status sensor, aktuator PWM, dan detail zona
        Schema::table('telemetry_readings', function (Blueprint $table) {
            if (!Schema::hasColumn('telemetry_readings', 'control_mode')) {
                $table->string('control_mode', 20)->nullable()->after('device_id');
            }
            if (!Schema::hasColumn('telemetry_readings', 'bh1750_ok')) {
                $table->boolean('bh1750_ok')->nullable()->after('light_intensity');
            }
            if (!Schema::hasColumn('telemetry_readings', 'ph_ok')) {
                $table->boolean('ph_ok')->nullable()->after('soil_ph');
            }
            if (!Schema::hasColumn('telemetry_readings', 'pump_on')) {
                $table->boolean('pump_on')->nullable()->after('total_volume_l');
            }
            if (!Schema::hasColumn('telemetry_readings', 'pump_pwm')) {
                $table->unsignedSmallInteger('pump_pwm')->nullable()->after('pump_on');
            }
            if (!Schema::hasColumn('telemetry_readings', 'zones_json')) {
                $table->json('zones_json')->nullable()->after('fuzzy_output');
            }
        });

        // 3. Presisi desimal cahaya pada log penyiraman
        Schema::table('irrigation_logs', function (Blueprint $table) {
            $table->decimal('light_intensity_start', 7, 2)->nullable()->change();
        });

        // 4. Tambah kolom status real-time zona, PWM, sensor & delta air harian
        Schema::table('device_statuses', function (Blueprint $table) {
            if (!Schema::hasColumn('device_statuses', 'raw_mode')) {
                $table->string('raw_mode', 32)->nullable()->after('control_mode');
            }
            if (!Schema::hasColumn('device_statuses', 'bh1750_ok')) {
                $table->boolean('bh1750_ok')->nullable()->after('rssi');
            }
            if (!Schema::hasColumn('device_statuses', 'ph_ok')) {
                $table->boolean('ph_ok')->nullable()->after('bh1750_ok');
            }
            if (!Schema::hasColumn('device_statuses', 'pump_pwm')) {
                $table->unsignedSmallInteger('pump_pwm')->default(0)->after('pump_on');
            }
            if (!Schema::hasColumn('device_statuses', 'zones_json')) {
                $table->json('zones_json')->nullable()->after('valve_on');
            }
            if (!Schema::hasColumn('device_statuses', 'total_volume_l')) {
                $table->decimal('total_volume_l', 8, 2)->nullable()->after('remaining_sec');
            }
            if (!Schema::hasColumn('device_statuses', 'daily_volume_l')) {
                $table->decimal('daily_volume_l', 8, 2)->default(0)->after('total_volume_l');
            }
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_readings', function (Blueprint $table) {
            foreach (['control_mode', 'bh1750_ok', 'ph_ok', 'pump_on', 'pump_pwm', 'zones_json'] as $col) {
                if (Schema::hasColumn('telemetry_readings', $col)) {
                    $table->dropColumn($col);
                }
            }
            $table->string('active_rule', 100)->nullable()->change();
        });

        Schema::table('device_statuses', function (Blueprint $table) {
            foreach (['raw_mode', 'bh1750_ok', 'ph_ok', 'pump_pwm', 'zones_json', 'total_volume_l', 'daily_volume_l'] as $col) {
                if (Schema::hasColumn('device_statuses', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
