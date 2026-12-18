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
        if (!Schema::hasTable('ecommerce_faqs')) {
            Schema::create('ecommerce_faqs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_unit_id')
                    ->nullable()
                    ->constrained('business_units')
                    ->nullOnDelete();
                $table->string('category', 60)->default('umum');
                $table->string('question', 500);
                $table->text('answer');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'category', 'sort_order'], 'idx_efaq_active_cat_sort');
                $table->index(['business_unit_id', 'is_active', 'sort_order'], 'idx_efaq_bu_active_sort');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_faqs');
    }
};
