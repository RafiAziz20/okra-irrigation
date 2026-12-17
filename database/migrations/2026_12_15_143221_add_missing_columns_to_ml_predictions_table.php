<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            if (!Schema::hasColumn('ml_predictions', 'device_id')) {
                $table->string('device_id')->default('okra-tpst-01')->index()->after('id');
            }
            if (!Schema::hasColumn('ml_predictions', 'predicted_at')) {
                $table->timestamp('predicted_at')->nullable()->after('device_id');
            }
            if (!Schema::hasColumn('ml_predictions', 'target_time')) {
                $table->timestamp('target_time')->nullable()->after('predicted_at');
            }
            if (!Schema::hasColumn('ml_predictions', 'soil_moisture')) {
                $table->decimal('soil_moisture', 5, 2)->nullable()->after('target_time');
            }
            if (!Schema::hasColumn('ml_predictions', 'light_intensity')) {
                $table->decimal('light_intensity', 10, 2)->nullable()->after('soil_moisture');
            }
            if (!Schema::hasColumn('ml_predictions', 'soil_ph')) {
                $table->decimal('soil_ph', 4, 2)->nullable()->after('light_intensity');
            }
            if (!Schema::hasColumn('ml_predictions', 'flow_rate_lpm')) {
                $table->decimal('flow_rate_lpm', 8, 3)->nullable()->after('soil_ph');
            }
            if (!Schema::hasColumn('ml_predictions', 'predicted_water_liters')) {
                $table->decimal('predicted_water_liters', 8, 3)->nullable()->after('flow_rate_lpm');
            }
            if (!Schema::hasColumn('ml_predictions', 'predicted_duration_sec')) {
                $table->integer('predicted_duration_sec')->nullable()->after('predicted_water_liters');
            }
            if (!Schema::hasColumn('ml_predictions', 'fuzzy_duration_sec')) {
                $table->integer('fuzzy_duration_sec')->nullable()->after('predicted_duration_sec');
            }
            if (!Schema::hasColumn('ml_predictions', 'predicted_soil_moisture')) {
                $table->decimal('predicted_soil_moisture', 5, 2)->nullable()->after('fuzzy_duration_sec');
            }
            if (!Schema::hasColumn('ml_predictions', 'moisture_drop_pct')) {
                $table->decimal('moisture_drop_pct', 5, 2)->nullable()->after('predicted_soil_moisture');
            }
            if (!Schema::hasColumn('ml_predictions', 'horizon_minutes')) {
                $table->integer('horizon_minutes')->nullable()->after('moisture_drop_pct');
            }
            if (!Schema::hasColumn('ml_predictions', 'model_version')) {
                $table->string('model_version')->nullable()->after('horizon_minutes');
            }
            if (!Schema::hasColumn('ml_predictions', 'status')) {
                $table->string('status')->default('ready')->after('model_version');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            $columns = [
                'device_id',
                'predicted_at',
                'target_time',
                'soil_moisture',
                'light_intensity',
                'soil_ph',
                'flow_rate_lpm',
                'predicted_water_liters',
                'predicted_duration_sec',
                'fuzzy_duration_sec',
                'predicted_soil_moisture',
                'moisture_drop_pct',
                'horizon_minutes',
                'model_version',
                'status',
            ];

            foreach ($columns as $col) {
                if (Schema::hasColumn('ml_predictions', $col)) {
                    if ($col === 'device_id') {
                        $table->dropIndex(['device_id']);
                    }
                    $table->dropColumn($col);
                }
            }
        });
    }
};