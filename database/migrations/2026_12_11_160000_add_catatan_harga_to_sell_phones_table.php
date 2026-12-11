<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sell_phones', function (Blueprint $table) {
            $table->text('catatan_harga')->nullable()->after('minus_desc');
        });
    }

    public function down(): void
    {
        Schema::table('sell_phones', function (Blueprint $table) {
            $table->dropColumn('catatan_harga');
        });
    }
};
