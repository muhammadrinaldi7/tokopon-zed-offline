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
        if (Schema::hasTable('product_serial_numbers')) {
            Schema::table('product_serial_numbers', function (Blueprint $table) {
                if (!Schema::hasColumn('product_serial_numbers', 'label_meta')) {
                    $table->json('label_meta')
                        ->nullable()
                        ->after('label_print_count');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('product_serial_numbers') && Schema::hasColumn('product_serial_numbers', 'label_meta')) {
            Schema::table('product_serial_numbers', function (Blueprint $table) {
                $table->dropColumn('label_meta');
            });
        }
    }
};
