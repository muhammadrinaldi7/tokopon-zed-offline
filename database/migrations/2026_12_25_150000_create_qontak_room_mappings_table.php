<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('qontak_room_mappings')) {
            Schema::create('qontak_room_mappings', function (Blueprint $table) {
                $table->id();
                $table->string('phone', 30)->unique();
                $table->string('room_id', 100)->index();
                $table->string('customer_name', 150)->nullable();
                $table->string('channel', 50)->nullable();
                $table->string('channel_integration_id', 100)->nullable();
                $table->string('last_event', 80)->nullable();
                $table->timestamp('last_event_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qontak_room_mappings');
    }
};
