<?php

namespace App\Livewire;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class AdminSidebar extends Component
{
    public $unreadCount = 0;
    public $userId;

    public function mount()
    {
        $this->userId = Auth::id();
        $this->updateUnreadCount();
    }

    #[On('echo-private:user.{userId},MessageSent')]
    public function updateUnreadCount($event = null)
    {
        // Placeholder listener untuk notifikasi pesan
    }

    /**
     * Hitung antrean order COMPLETED 7 hari terakhir yang belum tersinkron ke Accurate.
     * Mematuhi isolasi tenant business_unit_id.
     */
    protected function getPendingAccurateSalesCount(?User $user): int
    {
        if (!$user || !$user->can('manage-orders')) {
            return 0;
        }

        try {
            $buId = method_exists($user, 'getActiveBusinessUnitId')
                ? $user->getActiveBusinessUnitId()
                : ($user->business_unit_id ?? null);

            return Order::where('order_status', 'COMPLETED')
                ->when($buId, fn ($q) => $q->where('business_unit_id', $buId))
                ->where(function ($q) {
                    $q->whereNull('accurate_invoice_no')
                        ->orWhere('accurate_invoice_no', '')
                        ->orWhere('accurate_sync_status', 'PENDING');
                })
                ->where('created_at', '>=', now()->subDays(7))
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Single source of truth katalog menu Admin (5 pilar bisnis).
     * Dipakai oleh sidebar, filter cepat, Ctrl+K command palette, topbar breadcrumb, & sub-tabs.
     */
    public static function menuCatalog(?User $user = null, int $pendingSalesCount = 0): array
    {
        if (!$user) {
            return [];
        }

        $pendingBadge = $pendingSalesCount > 0
            ? ($pendingSalesCount > 99 ? '99+' : (string) $pendingSalesCount)
            : null;

        $makeLink = static function (
            string $label,
            string $routeName,
            array $activePatterns,
            string $icon = 'dot',
            array $extra = []
        ): array {
            return array_merge([
                'type' => 'link',
                'label' => $label,
                'url' => route($routeName),
                'active' => request()->routeIs(...$activePatterns),
                'icon' => $icon,
                'badge' => null,
                'badgeTone' => 'amber',
                'tag' => null,
                'tagTone' => 'blue',
                'danger' => false,
            ], $extra);
        };

        $makeGroup = static function (
            string $key,
            string $label,
            string $icon,
            array $children,
            array $extra = []
        ): ?array {
            $children = array_values(array_filter($children));
            if (empty($children)) {
                return null;
            }

            $isActive = false;
            foreach ($children as $child) {
                if (!empty($child['active'])) {
                    $isActive = true;
                    break;
                }
            }

            return array_merge([
                'type' => 'accordion',
                'key' => $key,
                'label' => $label,
                'icon' => $icon,
                'active' => $isActive,
                'badge' => null,
                'badgeTone' => 'amber',
                'children' => $children,
            ], $extra);
        };

        $rawSections = [];

        // ─── 1. Ringkasan ─────────────────────────────────────────────────
        $ringkasanItems = [
            $makeLink('Dashboard Admin', 'admin.dashboard', ['admin.dashboard'], 'home'),
        ];
        if ($user->can('view-reporting')) {
            $ringkasanItems[] = $makeLink('Pusat Laporan', 'admin.reporting.index', ['admin.reporting.*', 'zoffline.reporting*', 'reporting.*'], 'chart-bar');
        }
        if ($user->can('manage-settings')) {
            $ringkasanItems[] = $makeLink('AI Assistant', 'admin.ai-assistant.index', ['admin.ai-assistant.*'], 'sparkles');
        }
        $ringkasanItems[] = $makeLink('Beranda POS Hub', 'zoffline', ['zoffline'], 'storefront');

        $rawSections[] = [
            'label' => 'Ringkasan',
            'items' => $ringkasanItems,
        ];

        // ─── 2. Penjualan & Keuangan ──────────────────────────────────────
        $salesItems = [];
        if ($user->can('view-pos')) {
            $salesItems[] = $makeLink('Kasir (POS)', 'zoffline.pos', ['zoffline.pos*'], 'calculator');
        }
        if ($user->can('manage-orders')) {
            $salesItems[] = $makeGroup('orders', 'Pesanan & SO', 'shopping-bag', [
                $makeLink('Kelola Transaksi', 'admin.orders.management', ['admin.orders.management', 'admin.orders.import-draft']),
                $makeLink('Pesanan & Tagihan (SO)', 'admin.sales-orders.index', ['admin.sales-orders.*']),
                $makeLink('Deposit Pelanggan', 'admin.customer-deposits.index', ['admin.customer-deposits.*']),
                $makeLink('Kendala Pesanan', 'admin.orders.issues', ['admin.orders.issues']),
                $makeLink('Reset ke Draft', 'admin.orders.reset-to-draft', ['admin.orders.reset-to-draft']),
            ]);
        }
        if ($user->can('manage-promos')) {
            $salesItems[] = $makeGroup('promos', 'Promo & Diskon', 'tag', [
                $makeLink('Promo & Voucher', 'admin.promos.index', ['admin.promos.*']),
                $makeLink('Promo Internal Diskon', 'admin.manual-discount.index', ['admin.manual-discount.*']),
            ]);
        }
        if ($user->can('manage-orders') || $user->hasRole('superadmin')) {
            $financeChildren = [];
            if ($user->can('manage-orders')) {
                $financeChildren[] = $makeLink('Proses Pembelian', 'admin.finance.sell-phone', ['admin.finance.sell-phone*', 'zoffline.sell-phone']);
                $financeChildren[] = $makeLink('Proses Garansi / Retur', 'admin.finance.warranty-return', ['admin.finance.warranty-return*']);
            }
            if ($user->hasRole('superadmin')) {
                $financeChildren[] = $makeLink('Margin & Saldo Merek', 'admin.brand-capital.settings', ['admin.brand-capital.settings']);
            }
            $salesItems[] = $makeGroup('finance', 'Finance & Modal', 'currency', $financeChildren);
        }
        $rawSections[] = [
            'label' => 'Penjualan & Keuangan',
            'items' => array_values(array_filter($salesItems)),
        ];

        // ─── 3. Katalog & Inventaris ──────────────────────────────────────
        $catalogItems = [];
        if ($user->can('view-catalog-menu')) {
            $catalogChildren = [];
            if ($user->can('manage-new-catalog')) {
                $catalogChildren[] = $makeLink('Katalog Baru', 'admin.products', ['admin.products', 'admin.products.variants']);
            }
            if ($user->can('manage-second-catalog')) {
                $catalogChildren[] = $makeLink('Katalog Second', 'admin.second-products', ['admin.second-products', 'admin.second-products.variants']);
            }
            if ($user->can('manage-categories')) {
                $catalogChildren[] = $makeLink('Master Kategori', 'admin.categories', ['admin.categories']);
            }
            if ($user->can('manage-brands')) {
                $catalogChildren[] = $makeLink('Master Merek', 'admin.brands', ['admin.brands']);
            }
            if ($user->can('view-warehouse-stocks')) {
                $catalogChildren[] = $makeLink('Stok Gudang', 'admin.warehouse-stocks', ['admin.warehouse-stocks']);
            }
            $catalogItems[] = $makeGroup('catalog', 'Katalog Pusat', 'cube', $catalogChildren);
        }

        $inventoryChildren = [];
        if ($user->can('view-stock')) {
            $inventoryChildren[] = $makeLink('Cek Stock', 'admin.inventory.cek-stock', ['admin.inventory.cek-stock', 'admin.inventory.check-serial-number', 'admin.inventory.sn-history', 'zoffline.cek-stock']);
            $inventoryChildren[] = $makeLink('Pemakaian Inventaris', 'admin.adjustment.index', ['admin.adjustment.*', 'zoffline.pemakaian-inventaris']);
        }
        if ($user->canAny(['view-pos', 'view-stock'])) {
            $inventoryChildren[] = $makeLink('Stock Opname', 'admin.stock-opname.index', ['admin.stock-opname.*', 'zoffline.stock-opname.*']);
        }
        $inventoryChildren[] = $makeLink('Device Passport', 'admin.device-passport', ['admin.device-passport', 'zoffline.device-passport', 'admin.qc.device-passport']);
        $catalogItems[] = $makeGroup('inventory', 'Inventaris & Opname', 'clipboard-check', $inventoryChildren);

        $rawSections[] = [
            'label' => 'Katalog & Inventaris',
            'items' => array_values(array_filter($catalogItems)),
        ];

        // ─── 4. Layanan & Purna Jual ──────────────────────────────────────
        $afterSalesItems = [];
        if ($user->canAny(['manage-trade-in', 'manage-buyback'])) {
            $buybackChildren = [];
            if ($user->can('manage-trade-in')) {
                $buybackChildren[] = $makeLink('Pembelian HP', 'admin.sell-phones.index', ['admin.sell-phones.index', 'admin.sell-phones.show']);
                $buybackChildren[] = $makeLink('Kendala Penjualan HP', 'admin.sell-phones.issues', ['admin.sell-phones.issues']);
            }
            if ($user->can('manage-buyback')) {
                $buybackChildren[] = $makeLink('Harga Beli Dasar', 'admin.buyback.index', ['admin.buyback.index']);
                $buybackChildren[] = $makeLink('Perangkat Tertaut', 'admin.buyback.mapped-devices', ['admin.buyback.mapped-devices*', 'admin.buyback.create']);
                $buybackChildren[] = $makeLink('Aturan Harga Beli', 'admin.buyback.tiers', ['admin.buyback.tiers']);
                if ($user->can('sell-phone')) {
                    $buybackChildren[] = $makeLink('Estimasi Harga Beli', 'admin.buyback.estimator', ['admin.buyback.estimator', 'zoffline.estimasi-harga-beli']);
                }
            }
            $afterSalesItems[] = $makeGroup('buyback', 'Buyback & Pembelian HP', 'document-text', $buybackChildren);
        }

        if ($user->canAny(['manage-orders', 'manage-settings'])) {
            $warrantyChildren = [
                $makeLink('Kebijakan Garansi', 'admin.warranty.policies', ['admin.warranty.policies']),
            ];
            if ($user->can('manage-orders')) {
                $warrantyChildren[] = $makeLink('Klaim Garansi Masuk', 'admin.warranty.claims', ['admin.warranty.claims']);
                $warrantyChildren[] = $makeLink('Generate Garansi (Gantung)', 'admin.warranty.pending-activations', ['admin.warranty.pending-activations']);
            }
            $afterSalesItems[] = $makeGroup('warranty', 'Garansi & Klaim', 'shield-check', $warrantyChildren);
        }

        if ($user->canAny(['manage-qc-templates', 'manage-qc-inspections'])) {
            $qcChildren = [];
            if ($user->can('manage-qc-inspections')) {
                $qcChildren[] = $makeLink('Pemeriksaan Perangkat', 'admin.qc.device-search', ['admin.qc.device-search', 'admin.qc.inspect']);
            }
            if ($user->can('manage-qc-templates')) {
                $qcChildren[] = $makeLink('Templates QC', 'admin.qc.templates', ['admin.qc.templates']);
            }
            $afterSalesItems[] = $makeGroup('qc', 'QC & Inspeksi', 'clipboard-list', $qcChildren);
        }

        $rawSections[] = [
            'label' => 'Layanan & Purna Jual',
            'items' => array_values(array_filter($afterSalesItems)),
        ];

        // ─── 5. ERP & Sistem ──────────────────────────────────────────────
        $sysItems = [];
        if ($user->can('manage-orders')) {
            $sysItems[] = $makeGroup('accurate', 'Integrasi Accurate', 'arrows-switch', [
                $makeLink('Faktur Penjualan', 'admin.accurate.sales-invoices', ['admin.accurate.sales-invoices'], 'dot', ['tag' => 'SI', 'tagTone' => 'blue']),
                $makeLink('Faktur Pembelian', 'admin.accurate.purchase-invoices', ['admin.accurate.purchase-invoices'], 'dot', ['tag' => 'PI', 'tagTone' => 'amber']),
                $makeLink('Kendali Dokumen', 'admin.accurate.document-control', ['admin.accurate.document-control'], 'dot', ['tag' => '2-Arah', 'tagTone' => 'purple']),
                $makeLink('Log & Antrean', 'admin.accurate.sales-sync-logs', ['admin.accurate.sales-sync-logs'], 'dot', ['badge' => $pendingBadge, 'badgeTone' => 'amber']),
                $makeLink('Sync Issues', 'admin.accurate.sync-issues', ['admin.accurate.sync-issues']),
                $makeLink('Audit SN & HPP', 'admin.accurate-sync-sn', ['admin.accurate-sync-sn']),
                $makeLink('Produk Accurate', 'admin.accurate-products', ['admin.accurate-products']),
                $makeLink('Pelanggan Accurate', 'admin.accurate-customers', ['admin.accurate-customers']),
            ], [
                'badge' => $pendingBadge,
                'badgeTone' => 'amber',
            ]);
        }

        if ($user->canAny(['manage-users', 'manage-orders', 'manage-settings'])) {
            $approvalChildren = [
                $makeLink('Antrean Persetujuan', 'admin.approvals.index', ['admin.approvals.*']),
            ];
            if ($user->can('manage-settings')) {
                $approvalChildren[] = $makeLink('Aturan Persetujuan', 'admin.settings.approval-rules', ['admin.settings.approval-rules']);
            }
            $sysItems[] = $makeGroup('approvals', 'Persetujuan (Approval)', 'check-circle', $approvalChildren);
        }

        if ($user->can('manage-users')) {
            $sysItems[] = $makeGroup('users', 'Pengguna & Akses', 'users', [
                $makeLink('Kelola Pengguna', 'admin.users', ['admin.users']),
                $makeLink('User Operational', 'admin.user.operational', ['admin.user.operational']),
                $makeLink('Duplikat Pengguna', 'admin.users.duplicates', ['admin.users.duplicates*']),
                $makeLink('Karyawan', 'admin.user.employes', ['admin.user.employes']),
                $makeLink('Vendor', 'admin.user.vendors', ['admin.user.vendors']),
                $makeLink('Kelola Role & Akses', 'admin.roles', ['admin.roles']),
            ]);
        }

        if ($user->can('manage-settings')) {
            $sysItems[] = $makeGroup('settings', 'Pengaturan Sistem', 'cog', [
                $makeLink('Unit Usaha', 'admin.settings.business-units', ['admin.settings.business-units']),
                $makeLink('Pengaturan Gudang', 'admin.settings.warehouse', ['admin.settings.warehouse']),
                $makeLink('List Bank & Pembayaran', 'admin.settings.payment-methods', ['admin.settings.payment-methods']),
                $makeLink('Integrasi WhatsApp', 'admin.settings.whatsapp', ['admin.settings.whatsapp']),
                $makeLink('Integrasi Telegram', 'admin.settings.telegram', ['admin.settings.telegram']),
                $makeLink('Import Purchase Invoice', 'admin.purchase.invoice.export', ['admin.purchase.invoice.export']),
                $makeLink('System Reset', 'admin.settings.system-reset', ['admin.settings.system-reset'], 'dot', ['danger' => true]),
            ]);
        }

        $rawSections[] = [
            'label' => 'ERP & Sistem',
            'items' => array_values(array_filter($sysItems)),
        ];

        return array_values(array_filter(
            $rawSections,
            static fn (array $section) => !empty($section['items'])
        ));
    }

    /**
     * Resolusi judul halaman, breadcrumb kategori, & horizontal sub-tabs modul aktif.
     *
     * @return array{title: string, section: string, subTabs: array}
     */
    public static function resolvePageContext(?string $explicitTitle = null): array
    {
        $cleanExplicit = null;
        if ($explicitTitle !== null && trim($explicitTitle) !== '') {
            $stripped = preg_replace('/\s*[-–|]\s*TokoPun\s*$/i', '', trim($explicitTitle));
            $stripped = preg_replace('/\s*[-–|]\s*Tokopon\s*$/i', '', (string) $stripped);
            $stripped = trim((string) $stripped);
            if ($stripped !== '' && strtolower($stripped) !== 'admin dashboard') {
                $cleanExplicit = $stripped;
            }
        }

        $matchedLabel = null;
        $matchedGroupLabel = null;
        $subTabs = [];

        try {
            $groups = self::menuCatalog(Auth::user());
            foreach ($groups as $group) {
                foreach ($group['items'] as $item) {
                    if ($item['type'] === 'link' && !empty($item['active'])) {
                        $matchedLabel = $item['label'];
                        $matchedGroupLabel = $group['label'];
                        break 2;
                    }
                    if ($item['type'] === 'accordion') {
                        foreach ($item['children'] as $child) {
                            if (!empty($child['active'])) {
                                $matchedLabel = $child['label'];
                                $matchedGroupLabel = $item['label'];
                                if (count($item['children']) > 1) {
                                    $subTabs = $item['children'];
                                }
                                break 3;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback diam bila route/permission tidak tersedia
        }

        return [
            'title' => $cleanExplicit ?: $matchedLabel ?: 'Dashboard Admin',
            'section' => $matchedGroupLabel ?: 'Admin Panel',
            'subTabs' => $subTabs,
        ];
    }

    public function render()
    {
        $user = Auth::user();
        $pendingSalesCount = $this->getPendingAccurateSalesCount($user);
        $menuGroups = self::menuCatalog($user, $pendingSalesCount);

        $searchableItems = [];
        foreach ($menuGroups as $group) {
            foreach ($group['items'] as $item) {
                if ($item['type'] === 'link') {
                    $searchableItems[] = [
                        'label' => $item['label'],
                        'group' => $group['label'],
                        'url' => $item['url'],
                        'active' => (bool) $item['active'],
                        'danger' => (bool) ($item['danger'] ?? false),
                    ];
                } elseif ($item['type'] === 'accordion') {
                    foreach ($item['children'] as $child) {
                        $searchableItems[] = [
                            'label' => $child['label'],
                            'group' => $item['label'],
                            'url' => $child['url'],
                            'active' => (bool) $child['active'],
                            'danger' => (bool) ($child['danger'] ?? false),
                        ];
                    }
                }
            }
        }

        return view('livewire.admin-sidebar', [
            'menuGroups' => $menuGroups,
            'searchableItems' => $searchableItems,
        ]);
    }
}
