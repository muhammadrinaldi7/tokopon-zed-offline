<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_banners') && !Schema::hasColumn('ecommerce_banners', 'placement')) {
            Schema::table('ecommerce_banners', function (Blueprint $table) {
                $table->string('placement', 40)->default('home')->after('image_url')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ecommerce_banners') && Schema::hasColumn('ecommerce_banners', 'placement')) {
            Schema::table('ecommerce_banners', function (Blueprint $table) {
                $table->dropIndex(['placement']);
                $table->dropColumn('placement');
            });
        }
    }
};
