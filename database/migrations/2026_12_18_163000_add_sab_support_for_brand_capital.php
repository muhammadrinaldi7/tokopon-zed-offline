<?php

use App\Models\BrandCapitalGroup;
use App\Models\BusinessUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('brand_capital_groups', 'margin_split_mode')) {
            Schema::table('brand_capital_groups', function (Blueprint $table) {
                $table->string('margin_split_mode', 32)
                    ->default('percentage_sales')
                    ->after('margin_split_percentage');
            });
        }

        if (!Schema::hasTable('brand_capital_non_sn_stock_snapshots')) {
            Schema::create('brand_capital_non_sn_stock_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_unit_id');
                $table->string('proyek', 50);
                $table->date('snapshot_date');
                $table->unsignedBigInteger('product_accurate_id');
                $table->string('item_no', 100);
                $table->string('item_name', 255)->nullable();
                $table->decimal('qty_total', 18, 4)->default(0);
                $table->decimal('qty_excluded', 18, 4)->default(0);
                $table->decimal('qty_active', 18, 4)->default(0);
                $table->decimal('unit_cost', 18, 2)->default(0);
                $table->decimal('total_value', 18, 2)->default(0);
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->unique(
                    ['business_unit_id', 'proyek', 'snapshot_date', 'product_accurate_id'],
                    'bc_nonsn_snap_unique'
                );
                $table->index(
                    ['business_unit_id', 'proyek', 'snapshot_date'],
                    'bc_nonsn_snap_lookup'
                );
            });
        }

        $syihab = BusinessUnit::where('code', 'syihab')->first();
        if ($syihab) {
            $sabGroup = BrandCapitalGroup::where('business_unit_id', $syihab->id)
                ->where('proyek', 'SAB')
                ->where('name', 'SAB')
                ->first();

            $rules = [
                'match_all' => true,
                'brands' => [],
                'categories' => [],
                'excluded_brands' => [],
                'excluded_categories' => [],
                'ldu_keywords' => [],
            ];

            if (!$sabGroup) {
                $sabGroup = BrandCapitalGroup::create([
                    'business_unit_id' => $syihab->id,
                    'proyek' => 'SAB',
                    'name' => 'SAB',
                    'sort_order' => 1,
                    'rules' => $rules,
                    'target_amount' => 0,
                    'margin_split_percentage' => 0,
                    'margin_split_mode' => BrandCapitalGroup::MARGIN_MODE_GROSS_MARGIN,
                    'is_active' => true,
                ]);
            } else {
                $sabGroup->update([
                    'rules' => $rules,
                    'margin_split_mode' => BrandCapitalGroup::MARGIN_MODE_GROSS_MARGIN,
                    'is_active' => true,
                ]);
            }

            DB::table('brand_capital_accurate_items')
                ->where('business_unit_id', $syihab->id)
                ->whereRaw('UPPER(proyek) = ?', ['SAB'])
                ->whereNull('brand_group_id')
                ->update([
                    'brand_group_id' => $sabGroup->id,
                    'is_ldu' => false,
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_capital_non_sn_stock_snapshots');

        if (Schema::hasColumn('brand_capital_groups', 'margin_split_mode')) {
            Schema::table('brand_capital_groups', function (Blueprint $table) {
                $table->dropColumn('margin_split_mode');
            });
        }
    }
};
