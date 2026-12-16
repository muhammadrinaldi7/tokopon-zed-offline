import {
    MessageSquare,
    Kanban,
    TrendingUp,
    ShoppingBag,
    Tag,
    Package,
    Smartphone,
    Calculator,
    Zap,
    Ticket,
    Image,
    PackageCheck,
    Crown,
    Users,
    CreditCard,
    Settings,
} from 'lucide-react';

export const CRM_CATEGORIES = [
    {
        id: 'crm_service',
        title: 'Layanan Pelanggan & Sales CRM',
        subtitle: 'Komunikasi pelanggan real-time, pelacakan prospek, dan evaluasi closing',
        badgeColor: 'indigo',
        accentBg: 'bg-indigo-50',
        accentText: 'text-indigo-600',
        accentBorder: 'border-indigo-200/80',
        iconBg: 'bg-indigo-100/80 text-indigo-600',
        items: [
            {
                id: 'chat',
                label: 'Live Chat CS',
                href: '/crm/chat',
                isInertia: true,
                icon: MessageSquare,
                badge: 'LIVE',
                badgeType: 'live',
                metricKey: 'unassigned_chats',
                metricLabel: 'menunggu',
                permissions: ['access-cs-chat'],
                description: 'Inbox pelanggan real-time, kirim produk, kupon cepat & handoff WA',
            },
            {
                id: 'pipeline',
                label: 'Sales Pipeline',
                href: '/crm/pipeline',
                isInertia: true,
                icon: Kanban,
                badge: 'CRM',
                badgeType: 'indigo',
                metricKey: 'active_leads',
                metricLabel: 'leads aktif',
                permissions: ['view-crm-pipeline', 'access-cs-chat'],
                description: 'Kanban follow-up prospek kualifikasi pelanggan sampai WON',
            },
            {
                id: 'analytics',
                label: 'Analitik Closing',
                href: '/crm/analytics',
                isInertia: true,
                icon: TrendingUp,
                metricKey: 'won_today',
                metricLabel: 'closing hari ini',
                permissions: ['access-cs-chat'],
                description: 'Performa konversi CS, omzet closing & ekspor laporan',
            },
        ],
    },
    {
        id: 'online_ops',
        title: 'Operasional & Alat Bantu CS',
        subtitle: 'Verifikasi order online, kontrol harga second per-IMEI, cek stok & simulasi buyback',
        badgeColor: 'emerald',
        accentBg: 'bg-emerald-50',
        accentText: 'text-emerald-600',
        accentBorder: 'border-emerald-200/80',
        iconBg: 'bg-emerald-100/80 text-emerald-600',
        items: [
            {
                id: 'online_orders',
                label: 'Pesanan Online & Verifikasi',
                href: '/admin/orders?channel=MOBILE_APP',
                isInertia: false,
                icon: ShoppingBag,
                metricKey: 'waiting_verification_orders',
                metricLabel: 'perlu verifikasi',
                permissions: ['manage-orders'],
                description: 'Verifikasi bukti transfer pesanan Web/App, alokasi SN & input resi',
            },
            {
                id: 'unit_pricing',
                label: 'Kontrol Harga Unit (IMEI)',
                href: '/zoffline/unit-pricing',
                isInertia: false,
                icon: Tag,
                metricKey: 'unpriced_second_units',
                metricLabel: 'belum set harga',
                permissions: ['manage-second-unit-price', 'sell-phone'],
                roles: [
                    'superadmin',
                    'admin',
                    'director',
                    'fl',
                    'fl_gsk',
                    'fl_sju',
                    'bm',
                    'bm_gsk',
                    'manager_operasional',
                    'manager_operasional_gsk',
                ],
                description: 'Atur harga jual unit second per IMEI agar siap tayang online',
            },
            {
                id: 'check_stock',
                label: 'Cek Stok Lintas Cabang',
                href: '/zoffline/cek-stock',
                isInertia: false,
                icon: Package,
                permissions: ['view-stock'],
                description: 'Cek stok produk real-time per cabang & ketersediaan gudang online',
            },
            {
                id: 'check_sn',
                label: 'Lacak Lokasi IMEI / SN',
                href: '/zoffline/check-serial-number',
                isInertia: false,
                icon: Smartphone,
                permissions: ['view-warehouse-stocks'],
                description: 'Cari posisi gudang unit fisik & riwayat mutasi serial number',
            },
            {
                id: 'buyback_estimator',
                label: 'Simulasi Harga Buyback',
                href: '/zoffline/estimasi-harga-beli',
                isInertia: false,
                icon: Calculator,
                permissions: [],
                description: 'Kalkulator estimasi harga terima jual HP & tukar tambah pelanggan',
            },
        ],
    },
    {
        id: 'marketing',
        title: 'Promosi & Kampanye Marketing',
        subtitle: 'Pengelolaan promo kilat, kode voucher, dan banner tampilan Web/App',
        badgeColor: 'amber',
        accentBg: 'bg-amber-50',
        accentText: 'text-amber-600',
        accentBorder: 'border-amber-200/80',
        iconBg: 'bg-amber-100/80 text-amber-600',
        items: [
            {
                id: 'flash_sale',
                label: 'Flash Sale Kilat',
                href: '/crm/flash-sale',
                isInertia: true,
                icon: Zap,
                badge: 'HOT',
                badgeType: 'promo',
                metricKey: 'active_flash_sales',
                metricLabel: 'event aktif',
                permissions: ['access-cs-chat'],
                description: 'Kelola sesi promo kilat berbatas waktu & kuota stok diskon',
            },
            {
                id: 'vouchers',
                label: 'Voucher & Kupon',
                href: '/crm/vouchers',
                isInertia: true,
                icon: Ticket,
                metricKey: 'active_coupons',
                metricLabel: 'kupon aktif',
                permissions: ['access-cs-chat'],
                description: 'Buat kode kupon potongan harga produk, ongkir & histori klaim',
            },
            {
                id: 'banners',
                label: 'Banner Promo',
                href: '/crm/banners',
                isInertia: true,
                icon: Image,
                metricKey: 'active_banners',
                metricLabel: 'banner tayang',
                permissions: ['access-cs-chat'],
                description: 'Kelola slider banner beranda Web, Mobile App & halaman Trade-In',
            },
        ],
    },
    {
        id: 'catalog_loyalty',
        title: 'Katalog, Member & Afiliasi',
        subtitle: 'Kurasi konten produk online, program loyalitas poin & komisi referral',
        badgeColor: 'violet',
        accentBg: 'bg-violet-50',
        accentText: 'text-violet-600',
        accentBorder: 'border-violet-200/80',
        iconBg: 'bg-violet-100/80 text-violet-600',
        items: [
            {
                id: 'products',
                label: 'Kurasi Produk & Foto',
                href: '/crm/products',
                isInertia: true,
                icon: PackageCheck,
                permissions: ['access-cs-chat'],
                description: 'Atur galeri foto produk, spesifikasi teknis & kurasi katalog online',
            },
            {
                id: 'loyalty',
                label: 'Member Loyalty & Poin',
                href: '/crm/loyalty',
                isInertia: true,
                icon: Crown,
                permissions: ['access-cs-chat'],
                description: 'Kelola tier member, aturan perolehan poin & penyesuaian saldo',
            },
            {
                id: 'referral',
                label: 'Referral & Komisi',
                href: '/crm/referral',
                isInertia: true,
                icon: Users,
                metricKey: 'pending_withdrawals',
                metricLabel: 'pengajuan cair',
                permissions: ['access-cs-chat'],
                description: 'Program afiliasi pelanggan & persetujuan pencairan komisi',
            },
        ],
    },
    {
        id: 'settings_finance',
        title: 'Pembayaran & Konfigurasi Sistem',
        subtitle: 'Rekening bank tujuan transfer online & pengaturan inti aplikasi Web/Mobile',
        badgeColor: 'slate',
        accentBg: 'bg-slate-100',
        accentText: 'text-slate-700',
        accentBorder: 'border-slate-200',
        iconBg: 'bg-slate-100 text-slate-700',
        items: [
            {
                id: 'payments',
                label: 'Rekening Bank Online',
                href: '/crm/payments',
                isInertia: true,
                icon: CreditCard,
                permissions: ['access-cs-chat'],
                description: 'Kelola rekening transfer manual & visibilitas pembayaran di aplikasi',
            },
            {
                id: 'settings',
                label: 'Pengaturan CRM & App',
                href: '/crm/settings',
                isInertia: true,
                icon: Settings,
                permissions: ['access-cs-chat'],
                description: 'Konfigurasi jam operasional CS, kontak WA, pengiriman & toko online',
            },
        ],
    },
];

export function userCanAccessModule(user, item) {
    if (!user) {
        return false;
    }

    const userRoles = Array.isArray(user.roles) ? user.roles : [];
    const userPerms = Array.isArray(user.permissions) ? user.permissions : [];

    if (userRoles.includes('superadmin')) {
        return true;
    }

    const reqPerms = Array.isArray(item.permissions) ? item.permissions : [];
    const reqRoles = Array.isArray(item.roles) ? item.roles : [];

    if (reqPerms.length === 0 && reqRoles.length === 0) {
        return true;
    }

    if (reqPerms.some((p) => userPerms.includes(p))) {
        return true;
    }

    if (reqRoles.some((r) => userRoles.includes(r))) {
        return true;
    }

    return false;
}

export function getAccessibleCategories(user) {
    return CRM_CATEGORIES.map((category) => ({
        ...category,
        items: category.items.filter((item) => userCanAccessModule(user, item)),
    })).filter((category) => category.items.length > 0);
}

export function findCategoryByUrl(url) {
    if (!url) {
        return { category: null, item: null };
    }

    const cleanUrl = String(url).split('?')[0];

    for (const category of CRM_CATEGORIES) {
        for (const item of category.items) {
            const itemPath = String(item.href).split('?')[0];
            if (cleanUrl === itemPath || (itemPath !== '/' && cleanUrl.startsWith(`${itemPath}/`))) {
                return { category, item };
            }
        }
    }

    return { category: null, item: null };
}
