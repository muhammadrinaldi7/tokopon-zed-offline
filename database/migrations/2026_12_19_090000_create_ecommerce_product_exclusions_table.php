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
        if (!Schema::hasTable('ecommerce_product_exclusions')) {
            Schema::create('ecommerce_product_exclusions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_unit_id')->nullable()->constrained('business_units')->nullOnDelete();
                $table->string('rule_type', 20)->default('product'); // 'product' | 'keyword'
                $table->foreignId('product_accurate_id')->nullable()->constrained('product_accurates')->cascadeOnDelete();
                $table->string('match_field', 20)->default('name'); // 'name' | 'item_no' | 'category'
                $table->string('keyword', 150)->nullable();
                $table->string('reason', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['is_active', 'rule_type', 'business_unit_id'], 'idx_epe_active_type_bu');
                $table->index(['product_accurate_id', 'is_active'], 'idx_epe_product_active');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_product_exclusions');
    }
};
