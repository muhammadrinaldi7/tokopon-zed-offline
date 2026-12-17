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
        if (Schema::hasTable('sell_phones')) {
            Schema::table('sell_phones', function (Blueprint $table) {
                if (!Schema::hasIndex('sell_phones', 'idx_sell_phones_bu_imei')) {
                    $table->index(['business_unit_id', 'imei'], 'idx_sell_phones_bu_imei');
                }
                if (!Schema::hasIndex('sell_phones', 'idx_sell_phones_imei')) {
                    $table->index('imei', 'idx_sell_phones_imei');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('sell_phones')) {
            Schema::table('sell_phones', function (Blueprint $table) {
                if (Schema::hasIndex('sell_phones', 'idx_sell_phones_bu_imei')) {
                    $table->dropIndex('idx_sell_phones_bu_imei');
                }
                if (Schema::hasIndex('sell_phones', 'idx_sell_phones_imei')) {
                    $table->dropIndex('idx_sell_phones_imei');
                }
            });
        }
    }
};
