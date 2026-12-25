<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ecommerce_flash_sales')) {
            return;
        }

        if (!Schema::hasColumn('ecommerce_flash_sales', 'countdown_cycle_hours')) {
            Schema::table('ecommerce_flash_sales', function (Blueprint $table) {
                $table->unsignedSmallInteger('countdown_cycle_hours')->nullable()->after('end_time');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ecommerce_flash_sales')) {
            return;
        }

        if (Schema::hasColumn('ecommerce_flash_sales', 'countdown_cycle_hours')) {
            Schema::table('ecommerce_flash_sales', function (Blueprint $table) {
                $table->dropColumn('countdown_cycle_hours');
            });
        }
    }
};
