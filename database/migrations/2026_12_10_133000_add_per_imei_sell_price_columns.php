<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('product_serial_numbers')) {
            Schema::table('product_serial_numbers', function (Blueprint $table) {
                if (!Schema::hasColumn('product_serial_numbers', 'sell_price')) {
                    $table->decimal('sell_price', 15, 2)->nullable()->after('hpp');
                }
                if (!Schema::hasColumn('product_serial_numbers', 'price_notes')) {
                    $table->string('price_notes', 500)->nullable()->after('sell_price');
                }
                if (!Schema::hasColumn('product_serial_numbers', 'sell_price_updated_by')) {
                    $table->foreignId('sell_price_updated_by')
                        ->nullable()
                        ->after('price_notes')
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('product_serial_numbers', 'sell_price_updated_at')) {
                    $table->timestamp('sell_price_updated_at')->nullable()->after('sell_price_updated_by');
                }
            });

            Schema::table('product_serial_numbers', function (Blueprint $table) {
                if (!Schema::hasIndex('product_serial_numbers', 'idx_psn_pa_status_wh_price')) {
                    $table->index(
                        ['product_accurate_id', 'status', 'warehouse_id', 'sell_price'],
                        'idx_psn_pa_status_wh_price'
                    );
                }
                if (!Schema::hasIndex('product_serial_numbers', 'idx_psn_item_bu_status_price')) {
                    $table->index(
                        ['item_no', 'business_unit_id', 'status', 'sell_price'],
                        'idx_psn_item_bu_status_price'
                    );
                }
            });
        }

        if (Schema::hasTable('sell_phones')) {
            Schema::table('sell_phones', function (Blueprint $table) {
                if (!Schema::hasColumn('sell_phones', 'target_sell_price')) {
                    $table->decimal('target_sell_price', 15, 2)->nullable()->after('appraised_value');
                }
            });
        }

        // Daftarkan permission baru agar portal Zoffline bisa langsung digunakan tanpa perlu seed ulang manual
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $permission = Permission::firstOrCreate([
                'name' => 'manage-second-unit-price',
                'guard_name' => 'web',
            ]);

            $targetRoles = [
                'superadmin',
                'admin',
                'fl',
                'fl_gsk',
                'fl_sju',
                'bm',
                'bm_gsk',
                'manager_operasional',
                'manager_operasional_gsk',
            ];

            foreach ($targetRoles as $roleName) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if ($role) {
                    $role->givePermissionTo($permission);
                }
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('sell_phones') && Schema::hasColumn('sell_phones', 'target_sell_price')) {
            Schema::table('sell_phones', function (Blueprint $table) {
                $table->dropColumn('target_sell_price');
            });
        }

        if (Schema::hasTable('product_serial_numbers')) {
            Schema::table('product_serial_numbers', function (Blueprint $table) {
                if (Schema::hasIndex('product_serial_numbers', 'idx_psn_pa_status_wh_price')) {
                    $table->dropIndex('idx_psn_pa_status_wh_price');
                }
                if (Schema::hasIndex('product_serial_numbers', 'idx_psn_item_bu_status_price')) {
                    $table->dropIndex('idx_psn_item_bu_status_price');
                }
                if (Schema::hasColumn('product_serial_numbers', 'sell_price_updated_by')) {
                    $table->dropConstrainedForeignId('sell_price_updated_by');
                }
                $dropCols = array_values(array_filter(
                    ['sell_price', 'price_notes', 'sell_price_updated_at'],
                    fn($col) => Schema::hasColumn('product_serial_numbers', $col)
                ));
                if (!empty($dropCols)) {
                    $table->dropColumn($dropCols);
                }
            });
        }
    }
};
