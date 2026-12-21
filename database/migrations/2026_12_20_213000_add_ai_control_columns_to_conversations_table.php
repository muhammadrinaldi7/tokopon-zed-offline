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
        if (Schema::hasTable('conversations')) {
            Schema::table('conversations', function (Blueprint $table) {
                if (!Schema::hasColumn('conversations', 'ai_paused')) {
                    $table->boolean('ai_paused')->default(false);
                }
                if (!Schema::hasColumn('conversations', 'ai_paused_reason')) {
                    $table->string('ai_paused_reason', 120)->nullable();
                }
                if (!Schema::hasColumn('conversations', 'ai_reply_count')) {
                    $table->unsignedSmallInteger('ai_reply_count')->default(0);
                }
                if (!Schema::hasColumn('conversations', 'last_ai_reply_at')) {
                    $table->timestamp('last_ai_reply_at')->nullable();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('conversations')) {
            $cols = ['ai_paused', 'ai_paused_reason', 'ai_reply_count', 'last_ai_reply_at'];
            Schema::table('conversations', function (Blueprint $table) use ($cols) {
                $existing = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('conversations', $c)));
                if (!empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
