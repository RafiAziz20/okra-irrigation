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
        });
    }

    public function down(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            if (Schema::hasColumn('ml_predictions', 'device_id')) {
                $table->dropIndex(['device_id']);
                $table->dropColumn('device_id');
            }
        });
    }
};