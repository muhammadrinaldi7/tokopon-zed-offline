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
        Schema::create('sell_phone_sales_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sell_phone_id')->constrained('sell_phones')->cascadeOnDelete();
            $table->foreignId('previous_sales_id')->nullable()->constrained('employes')->nullOnDelete();
            $table->foreignId('new_sales_id')->constrained('employes')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sell_phone_sales_logs');
    }
};
