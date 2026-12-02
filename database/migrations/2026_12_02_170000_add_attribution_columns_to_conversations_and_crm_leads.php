<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = ['conversations', 'crm_leads'];

        foreach ($tables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (!Schema::hasColumn($tableName, 'utm_source')) {
                    $table->string('utm_source', 80)->nullable()->index();
                }
                if (!Schema::hasColumn($tableName, 'utm_medium')) {
                    $table->string('utm_medium', 80)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'utm_campaign')) {
                    $table->string('utm_campaign', 120)->nullable()->index();
                }
                if (!Schema::hasColumn($tableName, 'utm_content')) {
                    $table->string('utm_content', 120)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'referrer_url')) {
                    $table->string('referrer_url', 500)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'landing_page')) {
                    $table->string('landing_page', 500)->nullable();
                }
                if (!Schema::hasColumn($tableName, 'device_type')) {
                    $table->string('device_type', 20)->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        $cols = [
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_content',
            'referrer_url',
            'landing_page',
            'device_type',
        ];

        foreach (['conversations', 'crm_leads'] as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $cols) {
                $existing = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($tableName, $c)));
                if (!empty($existing)) {
                    $table->dropColumn($existing);
                }
            });
        }
    }
};
