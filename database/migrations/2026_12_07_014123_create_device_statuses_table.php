<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('device_id')->unique();
            $table->boolean('lora_online')->default(false);
            $table->boolean('mqtt_connected')->default(false);
            $table->integer('rssi')->nullable();
            $table->string('control_mode', 16)->default('AUTO'); // AUTO | MANUAL
            $table->boolean('pump_on')->default(false);
            $table->boolean('valve_on')->default(false);
            $table->unsignedInteger('remaining_sec')->default(0);
            $table->string('failsafe_state', 20)->default('OK');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_statuses');
    }
};