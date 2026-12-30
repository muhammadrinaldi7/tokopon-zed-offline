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
                if (!Schema::hasColumn('product_serial_numbers', 'label_printed_at')) {
                    $table->timestamp('label_printed_at')
                        ->nullable()
                        ->after('sell_price_updated_at');
                }
                if (!Schema::hasColumn('product_serial_numbers', 'label_printed_by')) {
                    $table->foreignId('label_printed_by')
                        ->nullable()
                        ->after('label_printed_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('product_serial_numbers', 'label_print_count')) {
                    $table->unsignedInteger('label_print_count')
                        ->default(0)
                        ->after('label_printed_by');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('product_serial_numbers')) {
            Schema::table('product_serial_numbers', function (Blueprint $table) {
                if (Schema::hasColumn('product_serial_numbers', 'label_printed_by')) {
                    $table->dropConstrainedForeignId('label_printed_by');
                }
                $dropCols = array_values(array_filter(
                    ['label_printed_at', 'label_print_count'],
                    fn($col) => Schema::hasColumn('product_serial_numbers', $col)
                ));
                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
