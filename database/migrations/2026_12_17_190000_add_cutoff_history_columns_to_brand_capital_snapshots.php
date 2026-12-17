<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_capital_accurate_snapshots', function (Blueprint $table) {
            $table->date('last_payment_date')->nullable()->after('trans_date')->index();
            $table->json('payment_history')->nullable()->after('status_name');
            $table->date('synced_cutoff_date')->nullable()->after('synced_at');
            $table->index(['business_unit_id', 'type', 'trans_date'], 'bc_snapshots_bu_type_trans_idx');
        });
    }

    public function down(): void
    {
        Schema::table('brand_capital_accurate_snapshots', function (Blueprint $table) {
            $table->dropIndex('bc_snapshots_bu_type_trans_idx');
            $table->dropColumn(['last_payment_date', 'payment_history', 'synced_cutoff_date']);
        });
    }
};
