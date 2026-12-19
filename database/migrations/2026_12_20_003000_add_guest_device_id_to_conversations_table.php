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
        if (Schema::hasTable('conversations') && !Schema::hasColumn('conversations', 'guest_device_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->string('guest_device_id', 120)->nullable()->after('guest_token');
                $table->index(['guest_device_id', 'user_id', 'status'], 'idx_conv_guest_device_user_status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'guest_device_id')) {
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropIndex('idx_conv_guest_device_user_status');
                $table->dropColumn('guest_device_id');
            });
        }
    }
};
