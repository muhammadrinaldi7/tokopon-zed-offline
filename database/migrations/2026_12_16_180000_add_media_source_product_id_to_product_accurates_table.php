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
                if (!Schema::hasColumn('product_accurates', 'media_source_product_id')) {
                    $table->unsignedBigInteger('media_source_product_id')
                        ->nullable()
                        ->after('specifications')
                        ->index('idx_product_accurates_media_source');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_accurates')) {
            Schema::table('product_accurates', function (Blueprint $table) {
                if (Schema::hasColumn('product_accurates', 'media_source_product_id')) {
                    $table->dropIndex('idx_product_accurates_media_source');
                    $table->dropColumn('media_source_product_id');
                }
            });
        }
    }
};
