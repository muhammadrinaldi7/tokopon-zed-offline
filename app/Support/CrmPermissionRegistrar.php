<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CrmPermissionRegistrar
{
    public const SYNC_CACHE_KEY = 'crm_permissions_synced_v1';

    public const UNIT_PRICING_BACKFILL_KEY = 'crm_unit_pricing_perm_backfilled_v1';

    /**
     * Daftar resmi permission seluruh menu CS, CRM, dan Toko Online beserta label UI `/admin/roles`.
     *
     * @var array<string, array{label: string, description: string}>
     */
    public const CRM_PERMISSIONS = [
        'access-cs-chat' => [
            'label' => 'Live Chat CS',
            'description' => 'Buka inbox chat, balas pesan, klaim, oper shift, AI draft & WA handoff',
        ],
        'manage-chat-quick-replies' => [
            'label' => 'Kelola Template Balas Cepat',
            'description' => 'Tambah, ubah, dan hapus master template quick reply CS',
        ],
        'clear-cs-chat' => [
            'label' => 'Bersihkan & Hapus Chat CS',
            'description' => 'Kosongkan isi pesan atau hapus percakapan pelanggan',
        ],
        'create-cs-quick-voucher' => [
            'label' => 'Buat Kupon Diskon Dadakan di Chat',
            'description' => 'Terbitkan kode voucher custom closing langsung dari ruang chat',
        ],
        'view-crm-pipeline' => [
            'label' => 'Akses Sales Pipeline',
            'description' => 'Buka papan Kanban prospek & kelola lead milik sendiri',
        ],
        'view-all-crm-leads' => [
            'label' => 'Lihat Semua Lead & Export Pipeline',
            'description' => 'Pantau prospek seluruh CS, sinkronisasi massal & ekspor CSV',
        ],
        'manage-crm-stages' => [
            'label' => 'Kelola Tahapan Kanban Pipeline',
            'description' => 'Tambah, ubah urutan, dan hapus kolom tahapan pipeline',
        ],
        'view-cs-analytics' => [
            'label' => 'Analitik Performa & Closing CS',
            'description' => 'Lihat statistik omzet closing seluruh CS & ekspor laporan',
        ],
        'use-buyback-estimator' => [
            'label' => 'Simulasi Harga Buyback (Kalkulator)',
            'description' => 'Gunakan halaman kalkulator estimasi harga beli & tukar tambah',
        ],
        'manage-flash-sales' => [
            'label' => 'Kelola Flash Sale Kilat',
            'description' => 'Buat event promo kilat, kuota stok & harga diskon',
        ],
        'manage-vouchers' => [
            'label' => 'Kelola Voucher & Kupon Promo',
            'description' => 'Buat, aktifkan/nonaktifkan & hapus kode kupon toko online',
        ],
        'manage-banners' => [
            'label' => 'Kelola Banner Promo Web & App',
            'description' => 'Upload slider banner, urutan tampil & lokasi penempatan',
        ],
        'manage-faqs' => [
            'label' => 'Kelola FAQ & Pusat Bantuan',
            'description' => 'Tambah, ubah & urutkan daftar tanya-jawab pelanggan',
        ],
        'manage-ecommerce-catalog' => [
            'label' => 'Kelola Katalog Online, Foto & Pengecualian',
            'description' => 'Upload foto produk, spesifikasi teknis, featured & aturan sembunyi SKU',
        ],
        'manage-loyalty' => [
            'label' => 'Kelola Member Loyalty & Poin',
            'description' => 'Atur tier member, aturan poin & penyesuaian saldo poin pelanggan',
        ],
        'manage-referrals' => [
            'label' => 'Kelola Referral & Pencairan Komisi',
            'description' => 'Atur komisi afiliasi & setujui/tolak pencairan dana referral',
        ],
        'manage-payment-methods' => [
            'label' => 'Kelola Rekening Bank Online',
            'description' => 'Tambah, ubah & hapus nomor rekening bank tujuan transfer toko',
        ],
        'manage-crm-settings' => [
            'label' => 'Pengaturan CRM, Toko Online & AI CS',
            'description' => 'Ubah jam kerja, nomor WA pusat, gudang online, trade-in & AI CS',
        ],
        'manage-google-reviews' => [
            'label' => 'Kelola Google Reviews Cabang',
            'description' => 'Atur Place ID cabang, sinkronisasi Google Places & kurasi ulasan',
        ],
    ];

    /**
     * Permission yang default diberikan ke role `admin` (selain superadmin yang selalu penuh).
     * Sengaja mengecualikan `manage-payment-methods` & `manage-crm-settings` (tetap bisa dinyalakan di /admin/roles).
     *
     * @var array<int, string>
     */
    public const ADMIN_DEFAULT_PERMISSIONS = [
        'access-cs-chat',
        'manage-chat-quick-replies',
        'clear-cs-chat',
        'create-cs-quick-voucher',
        'view-crm-pipeline',
        'view-all-crm-leads',
        'manage-crm-stages',
        'view-cs-analytics',
        'use-buyback-estimator',
        'manage-flash-sales',
        'manage-vouchers',
        'manage-banners',
        'manage-faqs',
        'manage-ecommerce-catalog',
        'manage-loyalty',
        'manage-referrals',
        'manage-google-reviews',
    ];

    /**
     * Role operasional lama yang sebelumnya memakai hardcode bypass di SecondUnitPricing.
     * Di-backfill 1x dengan `manage-second-unit-price` agar tidak terkunci saat bypass dicabut.
     *
     * @var array<int, string>
     */
    private const UNIT_PRICING_BACKFILL_ROLES = [
        'fl',
        'fl_gsk',
        'fl_sju',
        'bm',
        'bm_gsk',
        'manager_operasional',
        'manager_operasional_gsk',
        'director',
    ];

    /**
     * Pastikan seluruh permission CS/CRM/Online Store terdaftar di DB secara idempotent.
     */
    public static function ensureSynced(bool $force = false): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }

        $isTesting = app()->environment('testing');
        if (!$force && !$isTesting && Cache::get(self::SYNC_CACHE_KEY)) {
            return;
        }

        $allNames = array_values(array_unique(array_merge(
            array_keys(self::CRM_PERMISSIONS),
            ['manage-second-unit-price']
        )));

        $newlyCreated = [];
        foreach ($allNames as $permName) {
            $perm = Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
            if ($perm->wasRecentlyCreated) {
                $newlyCreated[] = $permName;
            }
        }

        if (!empty($newlyCreated)) {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            if ($superadmin = Role::where('name', 'superadmin')->where('guard_name', 'web')->first()) {
                $superadmin->givePermissionTo($newlyCreated);
            }

            $adminGrants = array_values(array_intersect($newlyCreated, self::ADMIN_DEFAULT_PERMISSIONS));
            if (!empty($adminGrants) && ($admin = Role::where('name', 'admin')->where('guard_name', 'web')->first())) {
                $admin->givePermissionTo($adminGrants);
            }

            if (in_array('use-buyback-estimator', $newlyCreated, true)) {
                foreach (['cs', 'fl'] as $roleName) {
                    if ($role = Role::where('name', $roleName)->where('guard_name', 'web')->first()) {
                        $role->givePermissionTo('use-buyback-estimator');
                    }
                }
            }
        }

        if (!$isTesting && !Cache::get(self::UNIT_PRICING_BACKFILL_KEY)) {
            $pricingPerm = Permission::where('name', 'manage-second-unit-price')
                ->where('guard_name', 'web')
                ->first();

            if ($pricingPerm) {
                $roles = Role::whereIn('name', self::UNIT_PRICING_BACKFILL_ROLES)
                    ->where('guard_name', 'web')
                    ->get();

                $grantedAny = false;
                foreach ($roles as $role) {
                    if (!$role->hasPermissionTo($pricingPerm)) {
                        $role->givePermissionTo($pricingPerm);
                        $grantedAny = true;
                    }
                }
                if ($grantedAny) {
                    app()[PermissionRegistrar::class]->forgetCachedPermissions();
                }
            }

            Cache::forever(self::UNIT_PRICING_BACKFILL_KEY, true);
        }

        if (!$isTesting) {
            Cache::put(self::SYNC_CACHE_KEY, true, 3600);
        }
    }
}
