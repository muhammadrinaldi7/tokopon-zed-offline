<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_capital_groups', function (Blueprint $table) {
            $table->decimal('margin_split_percentage', 5, 2)->default(0)->after('target_amount');
        });

        Schema::create('brand_capital_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_unit_id')->index();
            $table->foreignId('brand_group_id')
                ->constrained('brand_capital_groups')
                ->cascadeOnDelete();
            $table->date('effective_date')->index();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->boolean('is_correction')->default(false);
            $table->string('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_unit_id', 'brand_group_id', 'effective_date'], 'bc_opening_bu_group_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_capital_opening_balances');

        Schema::table('brand_capital_groups', function (Blueprint $table) {
            $table->dropColumn('margin_split_percentage');
        });
    }
};
