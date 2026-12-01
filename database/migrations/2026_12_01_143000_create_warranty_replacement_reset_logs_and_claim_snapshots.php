<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_replacement_reset_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warranty_claim_id')->constrained('warranty_claims')->cascadeOnDelete();
            $table->string('action_type', 50); // ROLLBACK_REPLACEMENT | CORRECTION_PRICE
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_request_id')->nullable()->constrained('approval_requests')->nullOnDelete();
            $table->text('reason');

            $table->string('previous_status', 50)->nullable();
            $table->string('new_status', 50)->nullable();
            $table->string('previous_resolution_type', 50)->nullable();
            $table->string('new_resolution_type', 50)->nullable();

            $table->string('old_imei', 100)->nullable();
            $table->string('previous_replacement_imei', 100)->nullable();
            $table->string('previous_item_no', 100)->nullable();

            $table->decimal('previous_price', 15, 2)->nullable();
            $table->decimal('new_price', 15, 2)->nullable();
            $table->decimal('previous_diff', 15, 2)->nullable();
            $table->decimal('new_diff', 15, 2)->nullable();

            $table->boolean('is_finance_order')->default(false);
            $table->string('finance_customer_no', 100)->nullable();

            $table->json('deleted_accurate_docs_snapshot')->nullable();
            $table->json('created_accurate_docs_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::table('warranty_claims', function (Blueprint $table) {
            if (!Schema::hasColumn('warranty_claims', 'previous_warranty_order_item_id')) {
                $table->unsignedBigInteger('previous_warranty_order_item_id')->nullable()->after('warranty_id');
            }
            if (!Schema::hasColumn('warranty_claims', 'previous_warranty_activated_at')) {
                $table->timestamp('previous_warranty_activated_at')->nullable()->after('previous_warranty_order_item_id');
            }
            if (!Schema::hasColumn('warranty_claims', 'previous_warranty_expires_at')) {
                $table->timestamp('previous_warranty_expires_at')->nullable()->after('previous_warranty_activated_at');
            }
            if (!Schema::hasColumn('warranty_claims', 'downgrade_refund_sr_no')) {
                $table->string('downgrade_refund_sr_no', 100)->nullable()->after('payment_receipt_path');
            }
            if (!Schema::hasColumn('warranty_claims', 'downgrade_refund_sr_id')) {
                $table->string('downgrade_refund_sr_id', 100)->nullable()->after('downgrade_refund_sr_no');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_replacement_reset_logs');

        Schema::table('warranty_claims', function (Blueprint $table) {
            $cols = [
                'previous_warranty_order_item_id',
                'previous_warranty_activated_at',
                'previous_warranty_expires_at',
                'downgrade_refund_sr_no',
                'downgrade_refund_sr_id',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('warranty_claims', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
