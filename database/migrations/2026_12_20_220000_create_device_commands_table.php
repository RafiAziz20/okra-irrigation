<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_commands', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 64)->index();
            $table->string('cmd', 32);
            $table->json('payload_json');
            $table->string('status', 20)->default('pending')->index();
            $table->string('requested_by_ip', 45)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_commands');
    }
};
