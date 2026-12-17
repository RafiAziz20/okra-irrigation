<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('irrigation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->default('okra-tpst-01')->index();
            $table->string('mode', 16)->default('AUTO');         // AUTO | MANUAL
            $table->decimal('soil_moisture_start', 5, 2)->nullable();
            $table->unsignedInteger('light_intensity_start')->nullable();
            $table->unsignedInteger('duration_sec')->default(0);
            $table->decimal('volume_liters', 7, 2)->default(0);
            $table->boolean('pump_used')->default(true);
            $table->boolean('valve_used')->default(true);
            $table->string('failsafe_state', 20)->default('OK');
            $table->string('status', 30)->default('Selesai');
            $table->timestamp('started_at')->useCurrent()->index();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('irrigation_logs');
    }
};