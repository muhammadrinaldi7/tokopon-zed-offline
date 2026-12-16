<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('conversations') && !Schema::hasColumn('conversations', 'product_serial_number_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->foreignId('product_serial_number_id')
                    ->nullable()
                    ->after('product_accurate_id')
                    ->constrained('product_serial_numbers')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('messages') && !Schema::hasColumn('messages', 'product_serial_number_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->foreignId('product_serial_number_id')
                    ->nullable()
                    ->after('product_accurate_id')
                    ->constrained('product_serial_numbers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('messages') && Schema::hasColumn('messages', 'product_serial_number_id')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropForeign(['product_serial_number_id']);
                $table->dropColumn('product_serial_number_id');
            });
        }

        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'product_serial_number_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropForeign(['product_serial_number_id']);
                $table->dropColumn('product_serial_number_id');
            });
        }
    }
};
