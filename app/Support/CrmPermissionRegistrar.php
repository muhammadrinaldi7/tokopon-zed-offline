<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CrmPermissionRegistrar
{
    public const SYNC_CACHE_KEY = 'crm_permissions_synced_v3';

    public const UNIT_PRICING_BACKFILL_KEY = 'crm_unit_pricing_perm_backfilled_v1';

    /**
     * Tab domain besar untuk filter tampilan `/admin/roles`.
     *
     * @var array<string, array{label: string, icon: string}>
     */
    public const PERMISSION_SECTIONS = [
        'all' => ['label' => 'Semua Modul', 'icon' => '✨'],
        'crm_online' => ['label' => 'CS, CRM & Toko Online', 'icon' => '💬'],
        'erp_pos' => ['label' => 'POS, Gudang & Katalog', 'icon' => '🛒'],
        'reports_system' => ['label' => 'Laporan & Sistem', 'icon' => '📊'],
    ];

    /**
     * Definisi grup modul terstruktur untuk tampilan kartu akses `/admin/roles`.
     *
     * @var array<string, array{section: string, icon: string, badge: string, title: string, subtitle: string}>
     */
    public const PERMISSION_GROUPS = [
        'crm_chat_sales' => [
            'section' => 'crm_online',
            'icon' => '💬',
            'badge' => 'CRM & CS',
            'title' => 'Live Chat CS & Sales CRM',
            'subtitle' => 'Inbox chat pelanggan, kupon dadakan, papan Kanban pipeline & analitik closing CS',
        ],
        'crm_buyback' => [
            'section' => 'crm_online',
            'icon' => '🔄',
            'badge' => 'Buyback & Trade-In',
            'title' => 'Buyback & Trade-In',
            'subtitle' => 'Master harga terima beli, tier potongan kondisi, kalkulator simulasi & transaksi tukar tambah',
        ],
        'crm_marketing' => [
            'section' => 'crm_online',
            'icon' => '🎯',
            'badge' => 'Toko Online',
            'title' => 'Promosi, Konten & Ulasan Online',
            'subtitle' => 'Flash sale kilat, kode voucher, slider banner, pusat bantuan FAQ & Google Reviews',
        ],
        'crm_catalog_loyalty' => [
            'section' => 'crm_online',
            'icon' => '🛍️',
            'badge' => 'Toko Online',
            'title' => 'Katalog Online, Loyalty & Referral',
            'subtitle' => 'Kurasi foto & spesifikasi produk online, program poin member & komisi afiliasi',
        ],
        'crm_finance_settings' => [
            'section' => 'crm_online',
            'icon' => '🏦',
            'badge' => 'Pengaturan Online',
            'title' => 'Pembayaran & Konfigurasi Toko Online',
            'subtitle' => 'Rekening bank transfer online, jam operasional CS, kontak WA & asisten AI CS',
        ],
        'pos_orders_warranty' => [
            'section' => 'erp_pos',
            'icon' => '🛒',
            'badge' => 'POS & Transaksi',
            'title' => 'Kasir POS, Pesanan & Garansi',
            'subtitle' => 'Operasional mesin kasir, verifikasi pesanan, promo toko & layanan klaim garansi',
        ],
        'central_catalog_pricing' => [
            'section' => 'erp_pos',
            'icon' => '📦',
            'badge' => 'Katalog Pusat',
            'title' => 'Katalog Pusat, Harga IMEI & Accurate',
            'subtitle' => 'Master produk baru/second, kontrol harga jual per-IMEI & sinkronisasi Accurate',
        ],
        'warehouse_inbound_qc' => [
            'section' => 'erp_pos',
            'icon' => '🏭',
            'badge' => 'Gudang & QC',
            'title' => 'Gudang, Stok, Inbound & QC',
            'subtitle' => 'Cek stok lintas cabang, lacak lokasi IMEI/SN, stock opname, barang masuk & QC',
        ],
        'reports_finance' => [
            'section' => 'reports_system',
            'icon' => '📊',
            'badge' => 'Laporan',
            'title' => 'Laporan, Keuangan & Modal Brand',
            'subtitle' => 'Dashboard ringkasan, laporan penjualan, laba rugi, closing kasir & modal brand',
        ],
        'system_admin' => [
            'section' => 'reports_system',
            'icon' => '⚙️',
            'badge' => 'Sistem & Admin',
            'title' => 'Master Pengguna, Cakupan Cabang & Sistem',
            'subtitle' => 'Manajemen akun staf, role/akses, cakupan multi-unit/cabang & pengaturan sistem',
        ],
        'other' => [
            'section' => 'reports_system',
            'icon' => '🧩',
            'badge' => 'Lainnya',
            'title' => 'Permission Tambahan Lainnya',
            'subtitle' => 'Hak akses tambahan atau kustom yang didaftarkan melalui Master Data',
        ],
    ];

    /**
     * Daftar resmi permission seluruh menu CS, CRM, dan Toko Online beserta metadata UI `/admin/roles`.
     *
     * @var array<string, array{label: string, description: string, group: string}>
     */
    public const CRM_PERMISSIONS = [
        'access-cs-chat' => [
            'label' => 'Live Chat CS',
            'description' => 'Buka inbox chat, balas pesan, klaim, oper shift & WA handoff',
            'group' => 'crm_chat_sales',
        ],
        'use-cs-chat-ai' => [
            'label' => 'Gunakan Asisten AI di Live Chat',
            'description' => 'Buat draft balasan AI & jeda/aktifkan asisten AI pada percakapan CS',
            'group' => 'crm_chat_sales',
        ],
        'manage-chat-quick-replies' => [
            'label' => 'Kelola Template Balas Cepat',
            'description' => 'Tambah, ubah, dan hapus master template quick reply CS',
            'group' => 'crm_chat_sales',
        ],
        'clear-cs-chat' => [
            'label' => 'Bersihkan & Hapus Chat CS',
            'description' => 'Kosongkan isi pesan atau hapus percakapan pelanggan',
            'group' => 'crm_chat_sales',
        ],
        'create-cs-quick-voucher' => [
            'label' => 'Buat Kupon Diskon Dadakan di Chat',
            'description' => 'Terbitkan kode voucher custom closing langsung dari ruang chat',
            'group' => 'crm_chat_sales',
        ],
        'view-crm-pipeline' => [
            'label' => 'Akses Sales Pipeline',
            'description' => 'Buka papan Kanban prospek & kelola lead milik sendiri',
            'group' => 'crm_chat_sales',
        ],
        'view-all-crm-leads' => [
            'label' => 'Lihat Semua Lead & Export Pipeline',
            'description' => 'Pantau prospek seluruh CS, sinkronisasi massal & ekspor CSV',
            'group' => 'crm_chat_sales',
        ],
        'manage-crm-stages' => [
            'label' => 'Kelola Tahapan Kanban Pipeline',
            'description' => 'Tambah, ubah urutan, dan hapus kolom tahapan pipeline',
            'group' => 'crm_chat_sales',
        ],
        'view-cs-analytics' => [
            'label' => 'Analitik Performa & Closing CS',
            'description' => 'Lihat statistik omzet closing seluruh CS & ekspor laporan',
            'group' => 'crm_chat_sales',
        ],
        'use-buyback-estimator' => [
            'label' => 'Simulasi Harga Buyback (Kalkulator)',
            'description' => 'Gunakan halaman kalkulator estimasi harga beli & tukar tambah',
            'group' => 'crm_buyback',
        ],
        'manage-flash-sales' => [
            'label' => 'Kelola Flash Sale Kilat',
            'description' => 'Buat event promo kilat, kuota stok & harga diskon',
            'group' => 'crm_marketing',
        ],
        'manage-vouchers' => [
            'label' => 'Kelola Voucher & Kupon Promo',
            'description' => 'Buat, aktifkan/nonaktifkan & hapus kode kupon toko online',
            'group' => 'crm_marketing',
        ],
        'manage-banners' => [
            'label' => 'Kelola Banner Promo Web & App',
            'description' => 'Upload slider banner, urutan tampil & lokasi penempatan',
            'group' => 'crm_marketing',
        ],
        'manage-faqs' => [
            'label' => 'Kelola FAQ & Pusat Bantuan',
            'description' => 'Tambah, ubah & urutkan daftar tanya-jawab pelanggan',
            'group' => 'crm_marketing',
        ],
        'manage-google-reviews' => [
            'label' => 'Kelola Google Reviews Cabang',
            'description' => 'Atur Place ID cabang, sinkronisasi Google Places & kurasi ulasan',
            'group' => 'crm_marketing',
        ],
        'manage-ecommerce-catalog' => [
            'label' => 'Kelola Katalog Online, Foto & Pengecualian',
            'description' => 'Upload foto produk, spesifikasi teknis, featured & aturan sembunyi SKU',
            'group' => 'crm_catalog_loyalty',
        ],
        'manage-loyalty' => [
            'label' => 'Kelola Member Loyalty & Poin',
            'description' => 'Atur tier member, aturan poin & penyesuaian saldo poin pelanggan',
            'group' => 'crm_catalog_loyalty',
        ],
        'manage-referrals' => [
            'label' => 'Kelola Referral & Pencairan Komisi',
            'description' => 'Atur komisi afiliasi & setujui/tolak pencairan dana referral',
            'group' => 'crm_catalog_loyalty',
        ],
        'manage-payment-methods' => [
            'label' => 'Kelola Rekening Bank Online',
            'description' => 'Tambah, ubah & hapus nomor rekening bank tujuan transfer toko',
            'group' => 'crm_finance_settings',
        ],
        'manage-crm-settings' => [
            'label' => 'Pengaturan CRM, Toko Online & AI CS',
            'description' => 'Ubah jam kerja, nomor WA pusat, gudang online, trade-in & AI CS',
            'group' => 'crm_finance_settings',
        ],
    ];

    /**
     * Metadata label, deskripsi, dan pengelompokan untuk permission ERP/POS lintas branch
     * (`mobileapp-api` dan `stagging`).
     *
     * @var array<string, array{label: string, description: string, group: string}>
     */
    public const SYSTEM_PERMISSION_CATALOG = [
        // Buyback & Trade-In (ERP / Zoffline)
        'manage-buyback' => [
            'label' => 'Master Harga, Tier & Mapping Buyback',
            'description' => 'Kelola harga terima beli, aturan potongan kondisi & pemetaan SKU ke tier',
            'group' => 'crm_buyback',
        ],
        'trade-in' => [
            'label' => 'Transaksi Trade-In (Kasir / FL)',
            'description' => 'Input pengajuan tukar tambah perangkat pelanggan di cabang',
            'group' => 'crm_buyback',
        ],
        'sell-phone' => [
            'label' => 'Transaksi Beli Unit / Sell Phone',
            'description' => 'Proses pembelian unit HP bekas langsung dari pelanggan di cabang',
            'group' => 'crm_buyback',
        ],
        'sell-phone-history' => [
            'label' => 'Riwayat Pembelian Unit (Sell Phone)',
            'description' => 'Lihat histori transaksi pembelian HP bekas dan status pembayarannya',
            'group' => 'crm_buyback',
        ],
        'manage-trade-in' => [
            'label' => 'Kelola Pengajuan Trade-In Admin',
            'description' => 'Verifikasi, tinjau detail & tindak lanjuti transaksi tukar tambah',
            'group' => 'crm_buyback',
        ],
        'manage-sell-phone' => [
            'label' => 'Kelola Transaksi Sell Phone Admin',
            'description' => 'Kelola daftar, verifikasi & penyelesaian transaksi beli unit bekas',
            'group' => 'crm_buyback',
        ],
        'manage-sell-phone-issues' => [
            'label' => 'Kelola Kendala Sell Phone',
            'description' => 'Tinjau & selesaikan kasus selisih atau kendala transaksi beli unit',
            'group' => 'crm_buyback',
        ],
        'correct-sell-phone-bank' => [
            'label' => 'Koreksi Rekening Transfer Sell Phone',
            'description' => 'Perbarui data rekening tujuan transfer pelanggan pada transaksi beli unit',
            'group' => 'crm_buyback',
        ],

        // Kasir POS, Pesanan & Garansi
        'view-pos' => [
            'label' => 'Akses Kasir POS & Shift',
            'description' => 'Buka kasir POS, mulai shift, proses penjualan & tutup kasir',
            'group' => 'pos_orders_warranty',
        ],
        'view-riwayat-kasir' => [
            'label' => 'Riwayat Transaksi Kasir',
            'description' => 'Lihat daftar transaksi harian kasir dan cetak ulang struk',
            'group' => 'pos_orders_warranty',
        ],
        'monitoring-kasir' => [
            'label' => 'Monitoring Kasir Real-Time',
            'description' => 'Pantau shift aktif, transaksi berjalan & kondisi kas di outlet',
            'group' => 'pos_orders_warranty',
        ],
        'reopening-shiff-kasir' => [
            'label' => 'Buka Ulang Shift Kasir',
            'description' => 'Re-open shift kasir yang sudah ditutup untuk koreksi transaksi',
            'group' => 'pos_orders_warranty',
        ],
        'manage-orders' => [
            'label' => 'Kelola Pesanan & Verifikasi Pembayaran',
            'description' => 'Proses pesanan POS/Online, verifikasi transfer, SN & pengiriman',
            'group' => 'pos_orders_warranty',
        ],
        'edit-order-salesman' => [
            'label' => 'Ubah Salesman pada Pesanan',
            'description' => 'Ganti atribusi tenaga penjual pada pesanan yang sudah tercatat',
            'group' => 'pos_orders_warranty',
        ],
        'manage-promos' => [
            'label' => 'Kelola Promo & Diskon Manual POS',
            'description' => 'Atur promo penjualan toko offline serta aturan diskon manual kasir',
            'group' => 'pos_orders_warranty',
        ],
        'warranty-activation' => [
            'label' => 'Aktivasi & Klaim Garansi',
            'description' => 'Aktifkan masa garansi unit terjual dan input pengajuan klaim garansi',
            'group' => 'pos_orders_warranty',
        ],
        'switch-warranty' => [
            'label' => 'Pindah / Ganti Data Garansi',
            'description' => 'Alihkan catatan garansi antar unit atau IMEI pengganti',
            'group' => 'pos_orders_warranty',
        ],
        'edit_warranty_return_price' => [
            'label' => 'Ubah Harga Retur Garansi',
            'description' => 'Sesuaikan nominal nilai retur atau selisih tukar pada klaim garansi',
            'group' => 'pos_orders_warranty',
        ],

        // Katalog Pusat, Harga IMEI & Accurate
        'view-catalog-menu' => [
            'label' => 'Akses Menu Katalog Pusat',
            'description' => 'Tampilkan navigasi manajemen produk pusat di panel admin',
            'group' => 'central_catalog_pricing',
        ],
        'manage-new-catalog' => [
            'label' => 'Kelola Katalog Produk Baru',
            'description' => 'Tambah, ubah & kelola varian produk kondisi baru',
            'group' => 'central_catalog_pricing',
        ],
        'manage-second-catalog' => [
            'label' => 'Kelola Katalog Produk Second',
            'description' => 'Tambah, ubah & kelola varian produk kondisi bekas',
            'group' => 'central_catalog_pricing',
        ],
        'manage-second-unit-price' => [
            'label' => 'Kontrol Harga Jual Unit Second (IMEI)',
            'description' => 'Atur, import & export harga jual unit bekas per nomor IMEI',
            'group' => 'central_catalog_pricing',
        ],
        'cek-unit-rentang-harga' => [
            'label' => 'Cek Unit Berdasarkan Rentang Harga',
            'description' => 'Filter dan cari ketersediaan unit sesuai kisaran harga jual',
            'group' => 'central_catalog_pricing',
        ],
        'manage-categories' => [
            'label' => 'Kelola Kategori Produk',
            'description' => 'Tambah, ubah & atur hierarki kategori katalog pusat',
            'group' => 'central_catalog_pricing',
        ],
        'manage-brands' => [
            'label' => 'Kelola Merek / Brand Produk',
            'description' => 'Tambah, ubah & kelola daftar brand katalog pusat',
            'group' => 'central_catalog_pricing',
        ],
        'manage-accurate-products' => [
            'label' => 'Sinkronisasi Produk Accurate',
            'description' => 'Kelola mapping & sinkron data produk dengan sistem Accurate',
            'group' => 'central_catalog_pricing',
        ],
        'manage-accurate-customers' => [
            'label' => 'Sinkronisasi Pelanggan Accurate',
            'description' => 'Kelola daftar & sinkron data pelanggan dengan Accurate',
            'group' => 'central_catalog_pricing',
        ],

        // Gudang, Stok, Inbound & QC
        'view-stock' => [
            'label' => 'Cek Stok & Inventaris Cabang',
            'description' => 'Lihat ketersediaan stok barang cabang & akses penyesuaian inventaris',
            'group' => 'warehouse_inbound_qc',
        ],
        'cek-stock-all-bu' => [
            'label' => 'Cek Stok Semua Unit Usaha',
            'description' => 'Lihat ketersediaan stok lintas seluruh business unit (Syihab/GSK)',
            'group' => 'warehouse_inbound_qc',
        ],
        'view-warehouse-stocks' => [
            'label' => 'Lacak Lokasi IMEI / Stok Gudang',
            'description' => 'Cari posisi fisik gudang, status stok & histori mutasi serial number',
            'group' => 'warehouse_inbound_qc',
        ],
        'manage-stock-opname' => [
            'label' => 'Kelola Stock Opname',
            'description' => 'Buat sesi, scan & selesaikan perhitungan fisik stok gudang',
            'group' => 'warehouse_inbound_qc',
        ],
        'manage-inbound' => [
            'label' => 'Kelola Barang Masuk (Inbound PO)',
            'description' => 'Terima barang masuk dari purchase order & scan IMEI inbound',
            'group' => 'warehouse_inbound_qc',
        ],
        'correct-inbound-imei' => [
            'label' => 'Koreksi IMEI Inbound',
            'description' => 'Perbaiki salah input nomor IMEI/SN pada proses penerimaan barang',
            'group' => 'warehouse_inbound_qc',
        ],
        'edit-inbound-qty' => [
            'label' => 'Ubah Qty Penerimaan Inbound',
            'description' => 'Sesuaikan jumlah kuantitas penerimaan barang saat proses inbound',
            'group' => 'warehouse_inbound_qc',
        ],
        'manage-qc-inspections' => [
            'label' => 'Inspeksi QC & Passport Perangkat',
            'description' => 'Jalankan pengecekan kualitas unit fisik & lihat device passport',
            'group' => 'warehouse_inbound_qc',
        ],
        'manage-qc-templates' => [
            'label' => 'Kelola Template Checklist QC',
            'description' => 'Tambah, ubah & atur poin parameter pemeriksaan QC perangkat',
            'group' => 'warehouse_inbound_qc',
        ],

        // Laporan, Keuangan & Modal Brand
        'view_dashboard' => [
            'label' => 'Akses Dashboard Admin',
            'description' => 'Tampilkan halaman ringkasan utama panel admin',
            'group' => 'reports_finance',
        ],
        'view-reporting' => [
            'label' => 'Akses Menu Laporan',
            'description' => 'Buka pusat laporan penjualan, cek harga & laporan pembelian',
            'group' => 'reports_finance',
        ],
        'reporting-dashboard' => [
            'label' => 'Dashboard Statistik Laporan',
            'description' => 'Lihat ringkasan grafik performa penjualan pada modul laporan',
            'group' => 'reports_finance',
        ],
        'reporting-sales' => [
            'label' => 'Laporan Penjualan',
            'description' => 'Akses rincian omzet, transaksi & performa penjualan',
            'group' => 'reports_finance',
        ],
        'reporting-products' => [
            'label' => 'Laporan Performa Produk',
            'description' => 'Analisis produk terlaris, pergerakan SKU & stok terjual',
            'group' => 'reports_finance',
        ],
        'reporting-staff' => [
            'label' => 'Laporan Kinerja Staf',
            'description' => 'Evaluasi kontribusi penjualan dan aktivitas per karyawan',
            'group' => 'reports_finance',
        ],
        'laporan-sales-order' => [
            'label' => 'Laporan Sales Order',
            'description' => 'Lihat rekap pesanan penjualan (SO) dan status pemenuhannya',
            'group' => 'reports_finance',
        ],
        'laporan-cancel-order' => [
            'label' => 'Laporan Pembatalan Pesanan',
            'description' => 'Tinjau daftar transaksi batal beserta alasan pembatalannya',
            'group' => 'reports_finance',
        ],
        'laporan-garansi' => [
            'label' => 'Laporan Garansi & Klaim',
            'description' => 'Rekap unit bergaransi aktif dan histori klaim layanan',
            'group' => 'reports_finance',
        ],
        'closing-kasir-report' => [
            'label' => 'Laporan Closing Kasir',
            'description' => 'Rekap penutupan shift kasir, kas fisik & selisih setoran',
            'group' => 'reports_finance',
        ],
        'report-monitoring-kasir' => [
            'label' => 'Laporan Monitoring Kasir',
            'description' => 'Lihat histori dan audit laporan pemantauan aktivitas kasir',
            'group' => 'reports_finance',
        ],
        'view-stock-opname-report' => [
            'label' => 'Laporan Hasil Stock Opname',
            'description' => 'Tinjau hasil selisih dan rekap penyelesaian stock opname',
            'group' => 'reports_finance',
        ],
        'laba-rugi' => [
            'label' => 'Laporan Laba Rugi',
            'description' => 'Akses ringkasan pendapatan, HPP, biaya & margin keuntungan',
            'group' => 'reports_finance',
        ],
        'manage-brand-capital-target' => [
            'label' => 'Kelola Target & Laporan Modal Brand',
            'description' => 'Atur grup merek, target modal stok & sinkronisasi Accurate brand',
            'group' => 'reports_finance',
        ],

        // Master Pengguna, Cakupan Cabang & Sistem
        'manage-users' => [
            'label' => 'Kelola Pengguna, Role & Akses',
            'description' => 'Tambah staf operasional, ubah role & atur hak akses sistem',
            'group' => 'system_admin',
        ],
        'manage-settings' => [
            'label' => 'Pengaturan Sistem Utama',
            'description' => 'Ubah konfigurasi global POS, gudang, pengiriman, WA & reset data',
            'group' => 'system_admin',
        ],
        'view-all-bu' => [
            'label' => 'Akses Data Semua Unit Usaha',
            'description' => 'Izinkan melihat data lintas seluruh business unit tanpa batas akun',
            'group' => 'system_admin',
        ],
        'view-all-branches' => [
            'label' => 'Akses Data Semua Cabang',
            'description' => 'Izinkan melihat laporan dan transaksi seluruh cabang',
            'group' => 'system_admin',
        ],
        'view-message-logs' => [
            'label' => 'Lihat Log Pesan Notifikasi',
            'description' => 'Pantau histori pengiriman pesan WhatsApp / notifikasi sistem',
            'group' => 'system_admin',
        ],
        'sync-message-logs' => [
            'label' => 'Sinkronisasi Log Pesan',
            'description' => 'Jalankan sinkronisasi ulang status pengiriman pesan notifikasi',
            'group' => 'system_admin',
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
        'use-cs-chat-ai',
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
     * Gabungan seluruh metadata permission CRM & ERP/POS untuk UI `/admin/roles`.
     *
     * @return array<string, array{label: string, description: string, group: string}>
     */
    public static function getFullCatalog(): array
    {
        return array_merge(self::CRM_PERMISSIONS, self::SYSTEM_PERMISSION_CATALOG);
    }

    /**
     * Ambil metadata (label, deskripsi, group, urutan) untuk satu nama permission.
     * Permission kustom yang belum terdaftar di katalog otomatis dipetakan berdasarkan kata kunci.
     *
     * @return array{label: string, description: string, group: string, order: int}
     */
    public static function getPermissionMeta(string $permissionName): array
    {
        $catalog = self::getFullCatalog();
        if (isset($catalog[$permissionName])) {
            $keys = array_keys($catalog);
            $order = array_search($permissionName, $keys, true);
            $entry = $catalog[$permissionName];

            return [
                'label' => $entry['label'],
                'description' => $entry['description'],
                'group' => $entry['group'],
                'order' => $order === false ? 9999 : (int) $order,
            ];
        }

        return [
            'label' => ucwords(str_replace(['-', '_'], ' ', $permissionName)),
            'description' => '',
            'group' => self::inferGroupForUnknownPermission($permissionName),
            'order' => 10000,
        ];
    }

    /**
     * Hitung total permission per tab domain (`all`, `crm_online`, `erp_pos`, `reports_system`).
     *
     * @param iterable<int, mixed> $permissions
     * @return array<string, int>
     */
    public static function countSectionTotals(iterable $permissions): array
    {
        $totals = [];
        foreach (array_keys(self::PERMISSION_SECTIONS) as $sectionKey) {
            $totals[$sectionKey] = 0;
        }

        $seen = [];
        foreach ($permissions as $permission) {
            $name = self::extractPermissionName($permission);
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;

            $meta = self::getPermissionMeta($name);
            $groupId = isset(self::PERMISSION_GROUPS[$meta['group']]) ? $meta['group'] : 'other';
            $sectionKey = self::PERMISSION_GROUPS[$groupId]['section'] ?? 'reports_system';

            $totals['all']++;
            if (isset($totals[$sectionKey])) {
                $totals[$sectionKey]++;
            }
        }

        return $totals;
    }

    /**
     * Kelompokkan daftar permission ke dalam grup modul terstruktur dengan dukungan filter tab, status & pencarian.
     *
     * @param iterable<int, mixed> $permissions
     * @param array<int, string> $activePermissionNames
     * @return array<string, array{
     *     id: string,
     *     section: string,
     *     icon: string,
     *     badge: string,
     *     title: string,
     *     subtitle: string,
     *     total_count: int,
     *     active_count: int,
     *     all_active: bool,
     *     permission_names: array<int, string>,
     *     items: array<int, array{name: string, label: string, description: string, active: bool, order: int}>
     * }>
     */
    public static function groupPermissions(
        iterable $permissions,
        array $activePermissionNames = [],
        string $section = 'all',
        string $statusFilter = 'all',
        string $search = ''
    ): array {
        $activeLookup = array_fill_keys($activePermissionNames, true);
        $needle = self::toLower(trim($search));
        $normalizedSection = array_key_exists($section, self::PERMISSION_SECTIONS) ? $section : 'all';
        $normalizedStatus = in_array($statusFilter, ['all', 'active', 'inactive'], true) ? $statusFilter : 'all';

        $buckets = [];
        foreach (self::PERMISSION_GROUPS as $groupId => $groupDef) {
            $buckets[$groupId] = [
                'id' => $groupId,
                'section' => $groupDef['section'],
                'icon' => $groupDef['icon'],
                'badge' => $groupDef['badge'],
                'title' => $groupDef['title'],
                'subtitle' => $groupDef['subtitle'],
                'total_count' => 0,
                'active_count' => 0,
                'all_active' => false,
                'permission_names' => [],
                'items' => [],
            ];
        }

        $seen = [];
        foreach ($permissions as $permission) {
            $name = self::extractPermissionName($permission);
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;

            $meta = self::getPermissionMeta($name);
            $groupId = isset($buckets[$meta['group']]) ? $meta['group'] : 'other';
            $isActive = isset($activeLookup[$name]);

            $buckets[$groupId]['total_count']++;
            $buckets[$groupId]['permission_names'][] = $name;
            if ($isActive) {
                $buckets[$groupId]['active_count']++;
            }

            if ($normalizedSection !== 'all' && $buckets[$groupId]['section'] !== $normalizedSection) {
                continue;
            }

            if ($normalizedStatus === 'active' && !$isActive) {
                continue;
            }
            if ($normalizedStatus === 'inactive' && $isActive) {
                continue;
            }

            if ($needle !== '') {
                $haystack = self::toLower($name . ' ' . $meta['label'] . ' ' . $meta['description']);
                if (!str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $buckets[$groupId]['items'][] = [
                'name' => $name,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'active' => $isActive,
                'order' => $meta['order'],
            ];
        }

        $result = [];
        foreach ($buckets as $groupId => $bucket) {
            if (empty($bucket['items'])) {
                continue;
            }

            usort($bucket['items'], function (array $a, array $b): int {
                if ($a['order'] !== $b['order']) {
                    return $a['order'] <=> $b['order'];
                }

                return strcmp($a['name'], $b['name']);
            });

            $bucket['items'] = array_map(static function (array $item): array {
                unset($item['order']);

                return $item;
            }, $bucket['items']);

            $bucket['all_active'] = $bucket['total_count'] > 0 && $bucket['active_count'] === $bucket['total_count'];
            $result[$groupId] = $bucket;
        }

        return $result;
    }

    private static function extractPermissionName(mixed $permission): string
    {
        if (is_string($permission)) {
            return trim($permission);
        }
        if (is_object($permission) && isset($permission->name)) {
            return trim((string) $permission->name);
        }
        if (is_array($permission) && isset($permission['name'])) {
            return trim((string) $permission['name']);
        }

        return '';
    }

    private static function inferGroupForUnknownPermission(string $name): string
    {
        $lower = self::toLower($name);

        if (str_contains($lower, 'chat') || str_contains($lower, 'crm') || str_contains($lower, 'lead') || str_contains($lower, 'pipeline')) {
            return 'crm_chat_sales';
        }
        if (str_contains($lower, 'buyback') || str_contains($lower, 'trade') || str_contains($lower, 'sell-phone') || str_contains($lower, 'sell_phone')) {
            return 'crm_buyback';
        }
        if (str_contains($lower, 'banner') || str_contains($lower, 'voucher') || str_contains($lower, 'flash') || str_contains($lower, 'faq') || str_contains($lower, 'review')) {
            return 'crm_marketing';
        }
        if (str_contains($lower, 'loyalty') || str_contains($lower, 'referral') || str_contains($lower, 'ecommerce')) {
            return 'crm_catalog_loyalty';
        }
        if (str_contains($lower, 'payment')) {
            return 'crm_finance_settings';
        }
        if (str_contains($lower, 'report') || str_contains($lower, 'laporan') || str_contains($lower, 'closing') || str_contains($lower, 'laba') || str_contains($lower, 'capital')) {
            return 'reports_finance';
        }
        if (str_contains($lower, 'stock') || str_contains($lower, 'inbound') || str_contains($lower, 'qc') || str_contains($lower, 'warehouse') || str_contains($lower, 'opname')) {
            return 'warehouse_inbound_qc';
        }
        if (str_contains($lower, 'catalog') || str_contains($lower, 'product') || str_contains($lower, 'categor') || str_contains($lower, 'brand') || str_contains($lower, 'accurate') || str_contains($lower, 'price')) {
            return 'central_catalog_pricing';
        }
        if (str_contains($lower, 'pos') || str_contains($lower, 'kasir') || str_contains($lower, 'order') || str_contains($lower, 'promo') || str_contains($lower, 'warranty')) {
            return 'pos_orders_warranty';
        }
        if (str_contains($lower, 'user') || str_contains($lower, 'setting') || str_contains($lower, 'branch') || str_contains($lower, 'message')) {
            return 'system_admin';
        }

        return 'other';
    }

    private static function toLower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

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
