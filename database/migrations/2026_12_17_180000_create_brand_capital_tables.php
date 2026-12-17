<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_capital_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_unit_id')->index();
            $table->string('proyek', 50)->default('SJU')->index();
            $table->string('name', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('rules')->nullable();
            $table->decimal('target_amount', 18, 2)->default(0);
            $table->unsignedBigInteger('target_updated_by')->nullable();
            $table->timestamp('target_updated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_unit_id', 'proyek', 'name'], 'bc_groups_bu_proyek_name_unique');
        });

        Schema::create('brand_capital_accurate_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_unit_id')->index();
            $table->string('type', 20); // 'receivable' | 'payable'
            $table->unsignedBigInteger('accurate_id');
            $table->string('doc_number', 100);
            $table->date('trans_date')->nullable();
            $table->string('counterparty_name')->nullable();
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->decimal('prime_owing', 18, 2)->default(0);
            $table->string('status_name', 100)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['business_unit_id', 'type', 'accurate_id'], 'bc_snapshots_bu_type_acc_unique');
            $table->index(['business_unit_id', 'type', 'prime_owing'], 'bc_snapshots_bu_type_owing_idx');
        });

        Schema::create('brand_capital_accurate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')
                ->constrained('brand_capital_accurate_snapshots')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('business_unit_id')->index();
            $table->string('item_no', 100)->nullable();
            $table->string('item_name')->nullable();
            $table->unsignedBigInteger('product_accurate_id')->nullable();
            $table->string('proyek', 50)->nullable();
            $table->unsignedBigInteger('brand_group_id')->nullable()->index();
            $table->boolean('is_ldu')->default(false);
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('item_total_price', 18, 2)->default(0);
            $table->decimal('allocated_owing', 18, 2)->default(0);
            $table->timestamps();

            $table->index(['business_unit_id', 'proyek', 'brand_group_id'], 'bc_items_bu_proyek_group_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_capital_accurate_items');
        Schema::dropIfExists('brand_capital_accurate_snapshots');
        Schema::dropIfExists('brand_capital_groups');
    }
};
