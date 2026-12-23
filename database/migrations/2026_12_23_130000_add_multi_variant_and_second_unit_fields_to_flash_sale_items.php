<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ecommerce_flash_sale_items')) {
            return;
        }

        Schema::table('ecommerce_flash_sale_items', function (Blueprint $table) {
            if (!Schema::hasColumn('ecommerce_flash_sale_items', 'product_serial_number_id')) {
                $table->unsignedBigInteger('product_serial_number_id')
                    ->nullable()
                    ->after('product_accurate_id')
                    ->index('efsi_sn_id_idx');
            }

            if (!Schema::hasColumn('ecommerce_flash_sale_items', 'pricing_type')) {
                $table->string('pricing_type', 24)
                    ->default('fixed_price')
                    ->after('product_serial_number_id');
            }

            if (!Schema::hasColumn('ecommerce_flash_sale_items', 'discount_value')) {
                $table->decimal('discount_value', 15, 2)
                    ->nullable()
                    ->after('pricing_type');
            }

            if (!Schema::hasColumn('ecommerce_flash_sale_items', 'min_margin_guard')) {
                $table->boolean('min_margin_guard')
                    ->default(true)
                    ->after('discount_value');
            }

            if (!Schema::hasColumn('ecommerce_flash_sale_items', 'batch_group_key')) {
                $table->string('batch_group_key', 80)
                    ->nullable()
                    ->after('min_margin_guard')
                    ->index('efsi_batch_group_idx');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ecommerce_flash_sale_items')) {
            return;
        }

        Schema::table('ecommerce_flash_sale_items', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_flash_sale_items', 'batch_group_key')) {
                $table->dropIndex('efsi_batch_group_idx');
                $table->dropColumn('batch_group_key');
            }

            if (Schema::hasColumn('ecommerce_flash_sale_items', 'min_margin_guard')) {
                $table->dropColumn('min_margin_guard');
            }

            if (Schema::hasColumn('ecommerce_flash_sale_items', 'discount_value')) {
                $table->dropColumn('discount_value');
            }

            if (Schema::hasColumn('ecommerce_flash_sale_items', 'pricing_type')) {
                $table->dropColumn('pricing_type');
            }

            if (Schema::hasColumn('ecommerce_flash_sale_items', 'product_serial_number_id')) {
                $table->dropIndex('efsi_sn_id_idx');
                $table->dropColumn('product_serial_number_id');
            }
        });
    }
};
