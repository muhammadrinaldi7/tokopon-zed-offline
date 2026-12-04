<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_reset_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('order_reset_logs', 'action_type')) {
                $table->string('action_type', 50)->default('RESET_TO_DRAFT')->after('order_id');
            }
            if (!Schema::hasColumn('order_reset_logs', 'new_status')) {
                $table->string('new_status', 50)->nullable()->after('previous_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_reset_logs', function (Blueprint $table) {
            foreach (['action_type', 'new_status'] as $col) {
                if (Schema::hasColumn('order_reset_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
