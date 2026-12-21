<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('product_accurates')) {
            return;
        }

        Schema::table('product_accurates', function (Blueprint $table) {
            if (!Schema::hasColumn('product_accurates', 'is_featured')) {
                $table->boolean('is_featured')->default(false)->index();
            }
            if (!Schema::hasColumn('product_accurates', 'featured_order')) {
                $table->unsignedSmallInteger('featured_order')->nullable()->default(null);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('product_accurates')) {
            return;
        }

        Schema::table('product_accurates', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('product_accurates', 'is_featured')) {
                $drop[] = 'is_featured';
            }
            if (Schema::hasColumn('product_accurates', 'featured_order')) {
                $drop[] = 'featured_order';
            }
            if (!empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
