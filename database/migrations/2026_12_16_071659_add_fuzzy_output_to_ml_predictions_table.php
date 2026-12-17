<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            if (!Schema::hasColumn('ml_predictions', 'fuzzy_output')) {
                $table->decimal('fuzzy_output', 6, 2)->nullable()->after('fuzzy_duration_sec');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ml_predictions', function (Blueprint $table) {
            if (Schema::hasColumn('ml_predictions', 'fuzzy_output')) {
                $table->dropColumn('fuzzy_output');
            }
        });
    }
};