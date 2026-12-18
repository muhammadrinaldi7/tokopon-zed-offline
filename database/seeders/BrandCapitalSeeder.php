<?php

namespace Database\Seeders;

use App\Models\BrandCapitalGroup;
use App\Models\BusinessUnit;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BrandCapitalSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'manage-brand-capital-target',
            'guard_name' => 'web',
        ]);

        $superadmin = Role::where('name', 'superadmin')->where('guard_name', 'web')->first();
        if ($superadmin && !$superadmin->hasPermissionTo($permission)) {
            $superadmin->givePermissionTo($permission);
        }

        $syihab = BusinessUnit::where('code', 'syihab')->first();
        if (!$syihab) {
            $this->command?->warn('BusinessUnit syihab tidak ditemukan. Seeder grup merek dilewati.');
            return;
        }

        $groups = [
            [
                'name' => 'APPLE',
                'sort_order' => 1,
                'rules' => [
                    'brands' => ['APPLE'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['APPLE', 'IPHONE', 'IPAD', 'MACBOOK', 'AIRPODS'],
                ],
            ],
            [
                'name' => 'SAMSUNG',
                'sort_order' => 2,
                'rules' => [
                    'brands' => ['SAMSUNG'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['SAMSUNG', 'GALAXY'],
                ],
            ],
            [
                'name' => 'OPPO',
                'sort_order' => 3,
                'rules' => [
                    'brands' => ['OPPO'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['OPPO', 'RENO', 'FIND X'],
                ],
            ],
            [
                'name' => 'VIVO',
                'sort_order' => 4,
                'rules' => [
                    'brands' => ['VIVO', 'IQOO'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['VIVO', 'IQOO'],
                ],
            ],
            [
                'name' => 'INFINIX',
                'sort_order' => 5,
                'rules' => [
                    'brands' => ['INFINIX'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => ['LAPTOP'],
                    'ldu_keywords' => ['INFINIX', 'HOT 70', 'HOT 60', 'HOT 50', 'NOTE 50', 'ZERO '],
                ],
            ],
            [
                'name' => 'XIAOMI',
                'sort_order' => 6,
                'rules' => [
                    'brands' => ['XIAOMI', 'REDMI', 'POCO'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['XIAOMI', 'REDMI', 'POCO', 'SMART BAND'],
                ],
            ],
            [
                'name' => 'TECNO',
                'sort_order' => 7,
                'rules' => [
                    'brands' => ['TECNO'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['TECNO', 'CAMON', 'SPARK', 'POVA', 'PHANTOM'],
                ],
            ],
            [
                'name' => 'REALME',
                'sort_order' => 8,
                'rules' => [
                    'brands' => ['REALME'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['REALME'],
                ],
            ],
            [
                'name' => 'HUAWEI',
                'sort_order' => 9,
                'rules' => [
                    'brands' => ['HUAWEI'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['HUAWEI', 'MATEPAD'],
                ],
            ],
            [
                'name' => 'ITEL',
                'sort_order' => 10,
                'rules' => [
                    'brands' => ['ITEL'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => [],
                    'ldu_keywords' => ['ITEL'],
                ],
            ],
            [
                'name' => 'LENOVO X MOTO',
                'sort_order' => 11,
                'rules' => [
                    'brands' => ['MOTOROLA', 'LENOVO'],
                    'categories' => [],
                    'excluded_brands' => [],
                    'excluded_categories' => ['LAPTOP'],
                    'ldu_keywords' => ['LENOVO', 'MOTO', 'MOTOROLA'],
                ],
            ],
            [
                'name' => 'LAPTOP',
                'sort_order' => 12,
                'rules' => [
                    'brands' => [],
                    'categories' => ['LAPTOP'],
                    'excluded_brands' => ['APPLE'],
                    'excluded_categories' => [],
                    'ldu_keywords' => [
                        'LAPTOP - ASUS',
                        'LAPTOP - ACER',
                        'LAPTOP - LENOVO',
                        'LAPTOP - HP',
                        'LAPTOP - AXIOO',
                        'LAPTOP - INFINIX',
                        'LAPTOP - ADVAN',
                        'LAPTOP - ZYREX',
                        'LAPTOP - MSI',
                    ],
                ],
            ],
        ];

        foreach ($groups as $groupData) {
            $existing = BrandCapitalGroup::where('business_unit_id', $syihab->id)
                ->where('proyek', 'SJU')
                ->where('name', $groupData['name'])
                ->first();

            if ($existing) {
                $existing->update([
                    'sort_order' => $groupData['sort_order'],
                    'rules' => $groupData['rules'],
                    'is_active' => true,
                ]);
            } else {
                BrandCapitalGroup::create([
                    'business_unit_id' => $syihab->id,
                    'proyek' => 'SJU',
                    'name' => $groupData['name'],
                    'sort_order' => $groupData['sort_order'],
                    'rules' => $groupData['rules'],
                    'target_amount' => 0,
                    'margin_split_percentage' => 6.00,
                    'margin_split_mode' => BrandCapitalGroup::MARGIN_MODE_PERCENTAGE_SALES,
                    'is_active' => true,
                ]);
            }
        }

        // Seed default SAB group (1 baris gabungan, margin aktual = Penjualan Bersih - HPP)
        $sabRules = [
            'match_all' => true,
            'brands' => [],
            'categories' => [],
            'excluded_brands' => [],
            'excluded_categories' => [],
            'ldu_keywords' => [],
        ];

        $existingSab = BrandCapitalGroup::where('business_unit_id', $syihab->id)
            ->where('proyek', 'SAB')
            ->where('name', 'SAB')
            ->first();

        if ($existingSab) {
            $existingSab->update([
                'sort_order' => 1,
                'rules' => $sabRules,
                'margin_split_mode' => BrandCapitalGroup::MARGIN_MODE_GROSS_MARGIN,
                'is_active' => true,
            ]);
        } else {
            BrandCapitalGroup::create([
                'business_unit_id' => $syihab->id,
                'proyek' => 'SAB',
                'name' => 'SAB',
                'sort_order' => 1,
                'rules' => $sabRules,
                'target_amount' => 0,
                'margin_split_percentage' => 0,
                'margin_split_mode' => BrandCapitalGroup::MARGIN_MODE_GROSS_MARGIN,
                'is_active' => true,
            ]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->command?->info('BrandCapitalSeeder: permission, 12 grup SJU, & grup SAB berhasil di-seed.');
    }
}
