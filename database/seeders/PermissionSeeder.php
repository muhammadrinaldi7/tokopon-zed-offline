<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Define all permissions
        $permissions = [
            // Transaksi & Komunikasi
            'view-pos',
            'view-stock',
            'cek-stock-all-bu',
            'manage-orders',
            'access-cs-chat',
            'view-crm-pipeline',
            'view-all-crm-leads',
            'manage-crm-stages',

            // Promo
            'manage-promos',

            // Katalog Pusat
            'view-catalog-menu',
            'manage-new-catalog',
            'manage-second-catalog',
            'manage-categories',
            'manage-brands',
            'manage-accurate-products',
            'manage-accurate-customers',
            'view-warehouse-stocks',
            'manage-second-unit-price',

            // Inbound & QC
            'manage-inbound',
            'manage-qc-inspections',
            'manage-qc-templates',

            // Laporan
            'view-reporting',
            'reporting-dashboard',
            'reporting-sales',
            'reporting-products',
            'reporting-staff',
            'laporan-garansi',
            'laporan-sales-order',
            'laba-rugi',
            'closing-kasir-report',
            'reopening-shiff-kasir',
            'laporan-cancel-order',

            // Pendukung Lainnya
            'manage-trade-in',
            'manage-second-unit-price',
            'manage-sell-phone-issues',
            'correct-sell-phone-bank',
            'manage-buyback',
            'manage-users',
            'manage-settings',
            'view_dashboard',

            // Client / Frontend (Zoffline)
            'trade-in',
            'sell-phone',
            'warranty-activation',
            'view-riwayat-kasir'
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // 2. Create Roles
        $superadmin = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $cs = Role::firstOrCreate(['name' => 'cs', 'guard_name' => 'web']);
        $fl = Role::firstOrCreate(['name' => 'fl', 'guard_name' => 'web']);

        // 3. Assign Permissions to Roles

        // Superadmin gets everything
        $superadmin->syncPermissions($permissions);

        // Admin gets most operational tasks but not users/settings
        $admin->syncPermissions([
            'access-cs-chat',
            'view-crm-pipeline',
            'view-all-crm-leads',
            'manage-crm-stages',
            'view-pos',
            'view-riwayat-kasir',
            'sell-phone',
            'trade-in',
            'warranty-activation',
            'view-stock',
            'manage-orders',
            'manage-promos',
            'view-catalog-menu',
            'manage-new-catalog',
            'manage-second-catalog',
            'manage-categories',
            'manage-brands',
            'manage-accurate-products',
            'manage-accurate-customers',
            'view-warehouse-stocks',
            'manage-second-unit-price',
            'manage-inbound',
            'manage-qc-inspections',
            'manage-qc-templates',
            'view-reporting',
            'reporting-dashboard',
            'reporting-sales',
            'reporting-products',
            'reporting-staff',
            'laporan-garansi',
            'laporan-sales-order',
            'laba-rugi',
            'closing-kasir-report',
            'laporan-cancel-order',
            'manage-trade-in',
            'manage-second-unit-price',
            'manage-sell-phone-issues',
            'correct-sell-phone-bank',
            'manage-buyback',
            'view_dashboard'
        ]);

        // CS gets chat, promo (optional), and stock view
        $cs->syncPermissions([
            'access-cs-chat',
            'view-crm-pipeline',
            'view-stock',
            'manage-orders',
            'manage-promos'
        ]);

        // FL (Frontliner) gets POS, Stock, and basic sales
        $fl->syncPermissions([
            'view-pos',
            'view-riwayat-kasir',
            'view-stock',
            'manage-orders',
            'sell-phone',
            'trade-in',
            'warranty-activation',
            'manage-sell-phone-issues',
            'correct-sell-phone-bank'
        ]);

        $this->command->info('Base permissions seeded and assigned to roles successfully.');
    }
}
