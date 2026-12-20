<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('conversation_assignment_logs')) {
            Schema::create('conversation_assignment_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
                $table->string('action', 24); // 'claimed' | 'taken_over' | 'released' | 'transferred'
                $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('note', 500)->nullable();
                $table->timestamps();

                $table->index(['conversation_id', 'created_at'], 'idx_cal_conv_created');
                $table->index(['to_user_id', 'created_at'], 'idx_cal_to_user_created');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversation_assignment_logs');
    }
};
