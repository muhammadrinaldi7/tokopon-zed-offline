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
        Schema::table('warehouses', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouses', 'slug')) {
                $table->string('slug', 80)->nullable()->after('name');
                $table->index('slug', 'idx_warehouses_slug');
            }
            if (!Schema::hasColumn('warehouses', 'display_name')) {
                $table->string('display_name', 150)->nullable()->after('slug');
            }
            if (!Schema::hasColumn('warehouses', 'whatsapp')) {
                $table->string('whatsapp', 30)->nullable()->after('phone');
            }
            if (!Schema::hasColumn('warehouses', 'maps_url')) {
                $table->string('maps_url', 500)->nullable()->after('operating_hours');
            }
            if (!Schema::hasColumn('warehouses', 'embed_map_url')) {
                $table->text('embed_map_url')->nullable()->after('maps_url');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (Schema::hasColumn('warehouses', 'slug')) {
                $table->dropIndex('idx_warehouses_slug');
            }

            $cols = array_values(array_filter(
                ['slug', 'display_name', 'whatsapp', 'maps_url', 'embed_map_url'],
                fn($col) => Schema::hasColumn('warehouses', $col)
            ));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
