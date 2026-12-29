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
        Schema::create('sell_phone_minus_desc_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sell_phone_id')->constrained('sell_phones')->cascadeOnDelete();
            $table->string('imei', 100)->nullable()->index();
            $table->text('previous_minus_desc')->nullable();
            $table->text('new_minus_desc')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('UI'); // UI | IMPORT
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sell_phone_minus_desc_logs');
    }
};
