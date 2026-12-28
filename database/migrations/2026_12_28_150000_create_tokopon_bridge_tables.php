<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tokopon_bridge_order_links')) {
            Schema::create('tokopon_bridge_order_links', function (Blueprint $table) {
                $table->id();
                $table->string('idempotency_key', 120)->unique();
                $table->string('external_seller_order_id', 64)->unique();
                $table->string('external_order_number', 64)->index();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->unsignedBigInteger('business_unit_id')->nullable()->index();
                $table->string('payment_ref', 120)->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->json('request_payload')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tokopon_bridge_fee_summaries')) {
            Schema::create('tokopon_bridge_fee_summaries', function (Blueprint $table) {
                $table->id();
                $table->string('idempotency_key', 120)->unique();
                $table->date('summary_date')->unique();
                $table->string('currency', 8)->default('IDR');
                $table->bigInteger('merchant_commission_total')->default(0);
                $table->bigInteger('buyer_service_fee_total')->default(0);
                $table->bigInteger('ad_boost_revenue_total')->default(0);
                $table->bigInteger('o2o_qc_fee_total')->default(0);
                $table->bigInteger('gross_platform_revenue')->default(0);
                $table->unsignedInteger('settled_orders_count')->default(0);
                $table->json('breakdown_payload')->nullable();
                $table->string('accurate_journal_ref', 80)->nullable();
                $table->string('sync_status', 24)->default('RECORDED');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tokopon_bridge_fee_summaries');
        Schema::dropIfExists('tokopon_bridge_order_links');
    }
};
