<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sell_phones', function (Blueprint $table) {
            if (!Schema::hasColumn('sell_phones', 'is_trade_in')) {
                $table->boolean('is_trade_in')->default(false)->after('status');
            }
            if (!Schema::hasColumn('sell_phones', 'trade_in_type')) {
                $table->string('trade_in_type', 20)->nullable()->after('is_trade_in'); // upgrade | downgrade | even
            }
            if (!Schema::hasColumn('sell_phones', 'linked_order_id')) {
                $table->unsignedBigInteger('linked_order_id')->nullable()->index()->after('trade_in_type');
            }
            if (!Schema::hasColumn('sell_phones', 'trade_in_applied_amount')) {
                $table->decimal('trade_in_applied_amount', 15, 2)->default(0)->after('linked_order_id');
            }
            if (!Schema::hasColumn('sell_phones', 'trade_in_refund_amount')) {
                $table->decimal('trade_in_refund_amount', 15, 2)->default(0)->after('trade_in_applied_amount');
            }
            if (!Schema::hasColumn('sell_phones', 'accurate_pp_clearing_no')) {
                $table->string('accurate_pp_clearing_no', 100)->nullable()->after('invoice_number');
            }
            if (!Schema::hasColumn('sell_phones', 'accurate_pp_cash_no')) {
                $table->string('accurate_pp_cash_no', 100)->nullable()->after('accurate_pp_clearing_no');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'linked_sell_phone_id')) {
                $table->unsignedBigInteger('linked_sell_phone_id')->nullable()->index()->after('accurate_so_number');
            }
            if (!Schema::hasColumn('orders', 'trade_in_amount')) {
                $table->decimal('trade_in_amount', 15, 2)->default(0)->after('linked_sell_phone_id');
            }
        });

        Schema::table('business_units', function (Blueprint $table) {
            if (!Schema::hasColumn('business_units', 'accurate_trade_in_bank_no')) {
                $table->string('accurate_trade_in_bank_no', 100)->nullable()->after('accurate_return_warehouse_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sell_phones', function (Blueprint $table) {
            $cols = array_filter([
                'is_trade_in',
                'trade_in_type',
                'linked_order_id',
                'trade_in_applied_amount',
                'trade_in_refund_amount',
                'accurate_pp_clearing_no',
                'accurate_pp_cash_no',
            ], fn($c) => Schema::hasColumn('sell_phones', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter([
                'linked_sell_phone_id',
                'trade_in_amount',
            ], fn($c) => Schema::hasColumn('orders', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('business_units', function (Blueprint $table) {
            if (Schema::hasColumn('business_units', 'accurate_trade_in_bank_no')) {
                $table->dropColumn('accurate_trade_in_bank_no');
            }
        });
    }
};
