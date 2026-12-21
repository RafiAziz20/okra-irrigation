<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            if (!Schema::hasColumn('ml_predictions', 'dry_threshold_pct')) {
                $table->decimal('dry_threshold_pct', 5, 2)->nullable()->default(45.00)->after('horizon_minutes');
            }
            if (!Schema::hasColumn('ml_predictions', 'zones_prediction_json')) {
                $table->json('zones_prediction_json')->nullable()->after('dry_threshold_pct');
            }
            if (!Schema::hasColumn('ml_predictions', 'training_progress_json')) {
                $table->json('training_progress_json')->nullable()->after('zones_prediction_json');
            }
            if (!Schema::hasColumn('ml_predictions', 'metrics_json')) {
                $table->json('metrics_json')->nullable()->after('training_progress_json');
            }
            if (!Schema::hasColumn('ml_predictions', 'status_note')) {
                $table->string('status_note', 255)->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            $drops = [];
            foreach ([
                'dry_threshold_pct',
                'zones_prediction_json',
                'training_progress_json',
                'metrics_json',
                'status_note',
            ] as $col) {
                if (Schema::hasColumn('ml_predictions', $col)) {
                    $drops[] = $col;
                }
            }
            if (!empty($drops)) {
                $table->dropColumn($drops);
            }
        });
    }
};
