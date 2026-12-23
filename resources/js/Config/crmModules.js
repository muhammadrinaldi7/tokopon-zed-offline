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
    Repeat,
    Sliders,
    Layers,
    Award,
    HelpCircle,
    Building2,
} from 'lucide-react';

export const CRM_CATEGORIES = [
    {
        id: 'crm_service',
        title: 'Layanan Pelanggan & Sales CRM',
        subtitle: 'Komunikasi pelanggan real-time, pelacakan prospek, dan evaluasi closing',
        badgeColor: 'indigo',
        accentBg: 'bg-[#F2F4F8]',
        accentText: 'text-[#455A7C]',
        accentBorder: 'border-[#DCE2EC]',
        iconBg: 'bg-[#ECEFF5] text-[#455A7C]',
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
                permissions: ['view-crm-pipeline'],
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
                permissions: ['view-cs-analytics'],
                description: 'Performa konversi CS, omzet closing & ekspor laporan',
            },
        ],
    },
    {
        id: 'online_ops',
        title: 'Operasional & Alat Bantu CS',
        subtitle: 'Verifikasi order online, kontrol harga second per-IMEI & pelacakan stok cabang',
        badgeColor: 'emerald',
        accentBg: 'bg-[#F1F6F3]',
        accentText: 'text-[#3F6B56]',
        accentBorder: 'border-[#D7E6DC]',
        iconBg: 'bg-[#ECF3EE] text-[#3F6B56]',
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
                permissions: ['manage-second-unit-price'],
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
        ],
    },
    {
        id: 'buyback_tradein',
        title: 'Buyback & Trade-In Online',
        subtitle: 'Atur harga terima beli, harga custom trade-in, tier potongan kondisi & mapping perangkat',
        badgeColor: 'clay',
        accentBg: 'bg-[#FAF1EE]',
        accentText: 'text-[#8F5343]',
        accentBorder: 'border-[#EBD6CE]',
        iconBg: 'bg-[#F6EAE5] text-[#8F5343]',
        items: [
            {
                id: 'buyback_devices',
                label: 'Harga Buyback & Trade-In',
                href: '/crm/buyback/devices',
                isInertia: true,
                icon: Repeat,
                metricKey: 'buyback_priced_devices',
                metricLabel: 'SKU terisi',
                permissions: ['manage-buyback'],
                description: 'Kelola Buy Price & Custom Sell Price Trade-In, sinkron grup warna, serta Import/Export Excel',
            },
            {
                id: 'buyback_tiers',
                label: 'Buyback Tier & Aturan Potongan',
                href: '/crm/buyback/tiers',
                isInertia: true,
                icon: Sliders,
                metricKey: 'buyback_tiers_count',
                metricLabel: 'tier aktif',
                permissions: ['manage-buyback'],
                description: 'Atur tier klasifikasi minus fisik, baterai & kelengkapan beserta nominal potongannya',
            },
            {
                id: 'buyback_mapped',
                label: 'Mapping Perangkat ke Tier',
                href: '/crm/buyback/mapped-devices',
                isInertia: true,
                icon: Layers,
                metricKey: 'buyback_mapped_count',
                metricLabel: 'ter-mapping',
                permissions: ['manage-buyback'],
                description: 'Petakan SKU atau grup perangkat ke Buyback Tier + Import/Export Excel massal',
            },
            {
                id: 'buyback_estimator',
                label: 'Simulasi Harga Buyback',
                href: '/zoffline/estimasi-harga-beli',
                isInertia: false,
                icon: Calculator,
                permissions: ['use-buyback-estimator'],
                description: 'Kalkulator cepat estimasi harga terima jual HP & tukar tambah untuk CS/FL',
            },
        ],
    },
    {
        id: 'marketing',
        title: 'Promosi & Kampanye Marketing',
        subtitle: 'Pengelolaan promo kilat, kode voucher, dan banner tampilan Web/App',
        badgeColor: 'amber',
        accentBg: 'bg-[#FAF5EB]',
        accentText: 'text-[#8E6930]',
        accentBorder: 'border-[#EADBC0]',
        iconBg: 'bg-[#F8F1E3] text-[#8E6930]',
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
                permissions: ['manage-flash-sales'],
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
                permissions: ['manage-vouchers'],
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
                permissions: ['manage-banners'],
                description: 'Kelola slider banner beranda Web, Mobile App & halaman Trade-In',
            },
            {
                id: 'faqs',
                label: 'FAQ & Pusat Bantuan',
                href: '/crm/faqs',
                isInertia: true,
                icon: HelpCircle,
                metricKey: 'active_faqs',
                metricLabel: 'FAQ aktif',
                permissions: ['manage-faqs'],
                description: 'Kelola tanya jawab dinamis Web Syihab, GSK Store & aplikasi mobile',
            },
        ],
    },
    {
        id: 'catalog_loyalty',
        title: 'Katalog, Member & Afiliasi',
        subtitle: 'Kurasi konten produk online, program loyalitas poin & komisi referral',
        badgeColor: 'violet',
        accentBg: 'bg-[#F7F3F8]',
        accentText: 'text-[#6B5072]',
        accentBorder: 'border-[#E5DAE8]',
        iconBg: 'bg-[#F3EEF4] text-[#6B5072]',
        items: [
            {
                id: 'products',
                label: 'Katalog Produk & Foto',
                href: '/crm/products',
                isInertia: true,
                icon: PackageCheck,
                permissions: ['manage-ecommerce-catalog'],
                description: 'Atur galeri foto produk, spesifikasi teknis & kurasi katalog online',
            },
            {
                id: 'loyalty',
                label: 'Member Loyalty & Poin',
                href: '/crm/loyalty',
                isInertia: true,
                icon: Crown,
                permissions: ['manage-loyalty'],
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
                permissions: ['manage-referrals'],
                description: 'Program afiliasi pelanggan & persetujuan pencairan komisi',
            },
        ],
    },
    {
        id: 'settings_finance',
        title: 'Pembayaran & Konfigurasi Sistem',
        subtitle: 'Rekening bank tujuan transfer online & pengaturan inti aplikasi Web/Mobile',
        badgeColor: 'slate',
        accentBg: 'bg-[#F5F4F0]',
        accentText: 'text-[#55534B]',
        accentBorder: 'border-[#E2DFD5]',
        iconBg: 'bg-[#F0EFEA] text-[#55534B]',
        items: [
            {
                id: 'payments',
                label: 'Rekening Bank Online',
                href: '/crm/payments',
                isInertia: true,
                icon: CreditCard,
                permissions: ['manage-payment-methods'],
                description: 'Kelola rekening transfer manual & visibilitas pembayaran di aplikasi',
            },
            {
                id: 'settings',
                label: 'Pengaturan CRM & App',
                href: '/crm/settings',
                isInertia: true,
                icon: Settings,
                permissions: ['manage-crm-settings'],
                description: 'Konfigurasi jam operasional CS, kontak WA, pengiriman & toko online',
            },
            {
                id: 'google_reviews',
                label: 'Google Reviews Cabang',
                href: '/crm/google-reviews',
                isInertia: true,
                icon: Award,
                metricKey: 'google_review_locations_count',
                metricLabel: 'cabang aktif',
                permissions: ['manage-google-reviews'],
                description: 'Kelola Place ID cabang, sinkronisasi harian Google Places API & kurasi ulasan web',
            },
            {
                id: 'about_profile',
                label: 'Profil & Tentang Kami',
                href: '/crm/about-profile',
                isInertia: true,
                icon: Building2,
                permissions: ['manage-crm-settings', 'manage-banners', 'manage-faqs'],
                description: 'Kelola cerita toko, link sosmed, showcase metode pembayaran/cicilan, keunggulan & kontak pusat',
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

    if (userRoles.includes('superadmin') || userRoles.includes('admin')) {
        return true;
    }

    const reqPerms = Array.isArray(item.permissions) ? item.permissions : [];
    const reqRoles = Array.isArray(item.roles) ? item.roles : [];

    if (reqPerms.length === 0 && reqRoles.length === 0) {
        return false;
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
