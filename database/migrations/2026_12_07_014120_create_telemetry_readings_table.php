<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telemetry_readings', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->default('okra-tpst-01')->index();
            $table->decimal('soil_moisture', 5, 2);             // % (Input Fuzzy)
            $table->unsignedInteger('light_intensity');          // Lux (Input Fuzzy)
            $table->decimal('soil_ph', 4, 2);                  // pH (Monitoring, acuan okra 6,0-6,8)
            $table->decimal('flow_rate_lpm', 6, 2)->default(0); // L/menit
            $table->decimal('total_volume_l', 8, 2)->default(0); // Akumulasi liter
            $table->string('moisture_label', 30)->nullable();
            $table->string('light_label', 30)->nullable();
            $table->string('active_rule', 100)->nullable();
            $table->unsignedInteger('fuzzy_duration_sec')->default(0);
            $table->timestamp('recorded_at')->useCurrent()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telemetry_readings');
    }
};