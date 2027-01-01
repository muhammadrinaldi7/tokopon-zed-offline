<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('undian_config')) {
            Schema::create('undian_config', function (Blueprint $table) {
                $table->string('id', 32)->primary();
                $table->longText('prizes');
                $table->string('active_prize_id', 128)->default('');
                $table->longText('settings');
                $table->bigInteger('config_version')->default(1);
                $table->bigInteger('participants_version')->default(1);
                $table->bigInteger('winners_version')->default(1);
                $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            });
        }

        if (!Schema::hasTable('undian_participants')) {
            Schema::create('undian_participants', function (Blueprint $table) {
                $table->string('id', 128)->primary();
                $table->string('nokedatangan', 64);
                $table->string('nama', 255);
                $table->string('nohp', 64)->default('');
                $table->string('status', 32)->default('eligible');
                $table->string('won_prize_id', 128)->nullable();
                $table->string('won_at', 64)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['sort_order', 'created_at'], 'idx_undian_participants_order');
            });
        }

        if (!Schema::hasTable('undian_winners')) {
            Schema::create('undian_winners', function (Blueprint $table) {
                $table->string('id', 128)->primary();
                $table->string('prize_id', 128);
                $table->string('prize_name', 255);
                $table->integer('unit_index')->default(1);
                $table->string('participant_id', 128);
                $table->string('nokedatangan', 64);
                $table->string('nama', 255);
                $table->string('nohp', 64)->default('');
                $table->string('won_at', 64);
                $table->string('status', 32)->default('valid');

                $table->index(['won_at'], 'idx_undian_winners_won_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('undian_winners');
        Schema::dropIfExists('undian_participants');
        Schema::dropIfExists('undian_config');
    }
};
