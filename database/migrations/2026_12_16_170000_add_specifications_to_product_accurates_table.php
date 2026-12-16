<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_accurates')) {
            Schema::table('product_accurates', function (Blueprint $table) {
                if (!Schema::hasColumn('product_accurates', 'description')) {
                    $table->text('description')->nullable()->after('os');
                }
                if (!Schema::hasColumn('product_accurates', 'specifications')) {
                    $table->json('specifications')->nullable()->after('description');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_accurates')) {
            Schema::table('product_accurates', function (Blueprint $table) {
                if (Schema::hasColumn('product_accurates', 'specifications')) {
                    $table->dropColumn('specifications');
                }
                if (Schema::hasColumn('product_accurates', 'description')) {
                    $table->dropColumn('description');
                }
            });
        }
    }
};

