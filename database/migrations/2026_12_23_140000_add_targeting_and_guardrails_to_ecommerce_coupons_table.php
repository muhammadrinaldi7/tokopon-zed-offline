<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ecommerce_coupons')) {
            return;
        }

        Schema::table('ecommerce_coupons', function (Blueprint $table) {
            if (!Schema::hasColumn('ecommerce_coupons', 'is_public')) {
                $table->boolean('is_public')
                    ->default(true)
                    ->after('is_active')
                    ->index('ec_is_public_idx');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'source')) {
                $table->string('source', 24)
                    ->default('marketing')
                    ->after('is_public')
                    ->index('ec_source_idx');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'scope_type')) {
                $table->string('scope_type', 24)
                    ->default('all')
                    ->after('source');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'scope_values')) {
                $table->json('scope_values')
                    ->nullable()
                    ->after('scope_type');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'allow_stack_flash_sale')) {
                $table->boolean('allow_stack_flash_sale')
                    ->default(false)
                    ->after('scope_values');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'fulfillment_scope')) {
                $table->string('fulfillment_scope', 24)
                    ->default('all')
                    ->after('allow_stack_flash_sale');
            }

            if (!Schema::hasColumn('ecommerce_coupons', 'first_order_only')) {
                $table->boolean('first_order_only')
                    ->default(false)
                    ->after('fulfillment_scope');
            }
        });

        // Backfill kupon closing CS lama agar tidak bocor ke endpoint publik
        if (Schema::hasColumn('ecommerce_coupons', 'is_public') && Schema::hasColumn('ecommerce_coupons', 'source')) {
            DB::table('ecommerce_coupons')
                ->where('code', 'like', 'CSDEAL-%')
                ->update([
                    'is_public' => false,
                    'source' => 'cs_quick',
                ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ecommerce_coupons')) {
            return;
        }

        Schema::table('ecommerce_coupons', function (Blueprint $table) {
            if (Schema::hasColumn('ecommerce_coupons', 'first_order_only')) {
                $table->dropColumn('first_order_only');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'fulfillment_scope')) {
                $table->dropColumn('fulfillment_scope');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'allow_stack_flash_sale')) {
                $table->dropColumn('allow_stack_flash_sale');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'scope_values')) {
                $table->dropColumn('scope_values');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'scope_type')) {
                $table->dropColumn('scope_type');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'source')) {
                $table->dropIndex('ec_source_idx');
                $table->dropColumn('source');
            }

            if (Schema::hasColumn('ecommerce_coupons', 'is_public')) {
                $table->dropIndex('ec_is_public_idx');
                $table->dropColumn('is_public');
            }
        });
    }
};
