<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('marketing_promo_skus');
        Schema::dropIfExists('marketing_promos');

        Schema::create('marketing_promos', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('business_unit_id')->nullable()->constrained('business_units')->nullOnDelete();
            $table->date('posted_at')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date');
            $table->string('scope', 10)->default('sku');
            $table->string('brand_name')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_promo_skus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marketing_promo_id')->constrained('marketing_promos')->cascadeOnDelete();
            $table->unsignedBigInteger('product_accurate_id')->index();
            $table->timestamps();

            $table->unique(['marketing_promo_id', 'product_accurate_id'], 'mkt_promo_skus_promo_product_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_promo_skus');
        Schema::dropIfExists('marketing_promos');
    }
};
