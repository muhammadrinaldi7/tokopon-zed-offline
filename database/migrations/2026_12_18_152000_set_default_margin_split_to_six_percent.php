<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE brand_capital_groups MODIFY margin_split_percentage DECIMAL(5,2) NOT NULL DEFAULT 6.00');
        }

        DB::table('brand_capital_groups')
            ->where('margin_split_percentage', 0)
            ->update(['margin_split_percentage' => 6.00]);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE brand_capital_groups MODIFY margin_split_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00');
        }
    }
};
