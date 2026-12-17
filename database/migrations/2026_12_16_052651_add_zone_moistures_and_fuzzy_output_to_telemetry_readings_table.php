<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telemetry_readings', function (Blueprint $table) {
            if (!Schema::hasColumn('telemetry_readings', 'moisture_1')) {
                $table->decimal('moisture_1', 5, 2)->nullable()->after('device_id');
            }
            if (!Schema::hasColumn('telemetry_readings', 'moisture_2')) {
                $table->decimal('moisture_2', 5, 2)->nullable()->after('moisture_1');
            }
            if (!Schema::hasColumn('telemetry_readings', 'moisture_3')) {
                $table->decimal('moisture_3', 5, 2)->nullable()->after('moisture_2');
            }
            if (!Schema::hasColumn('telemetry_readings', 'moisture_4')) {
                $table->decimal('moisture_4', 5, 2)->nullable()->after('moisture_3');
            }
            if (!Schema::hasColumn('telemetry_readings', 'fuzzy_output')) {
                $table->decimal('fuzzy_output', 6, 2)->nullable()->after('fuzzy_duration_sec');
            }
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_readings', function (Blueprint $table) {
            foreach (['moisture_1', 'moisture_2', 'moisture_3', 'moisture_4', 'fuzzy_output'] as $col) {
                if (Schema::hasColumn('telemetry_readings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};