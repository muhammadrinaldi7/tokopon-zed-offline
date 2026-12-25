<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('conversations')) {
            return;
        }

        if (!Schema::hasColumn('conversations', 'qontak_room_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->string('qontak_room_id', 100)->nullable()->index()->after('push_token');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('conversations')) {
            return;
        }

        if (Schema::hasColumn('conversations', 'qontak_room_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropIndex(['qontak_room_id']);
                $table->dropColumn('qontak_room_id');
            });
        }
    }
};
