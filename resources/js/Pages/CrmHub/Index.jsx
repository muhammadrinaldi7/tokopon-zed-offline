import React, { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    MessageSquare,
    Kanban,
    ShoppingBag,
    Zap,
    Search,
    Clock,
    ArrowUpRight,
    ExternalLink,
    Sparkles,
    Store,
    Tag,
    X,
} from 'lucide-react';
import { getAccessibleCategories, userCanAccessModule } from '@/Config/crmModules';

function getGreetingByTime() {
    const hour = new Date().getHours();
    if (hour >= 4 && hour < 11) return 'Selamat Pagi';
    if (hour >= 11 && hour < 15) return 'Selamat Siang';
    if (hour >= 15 && hour < 18) return 'Selamat Sore';
    return 'Selamat Malam';
}

export default function CrmHubIndex({ stats = {}, recentQueues = [] }) {
    const { auth, businessUnits } = usePage().props;
    const user = auth?.user || null;

    const [searchQuery, setSearchQuery] = useState('');
    const [selectedCategoryId, setSelectedCategoryId] = useState('all');

    const accessibleCategories = useMemo(() => getAccessibleCategories(user), [user]);

    const totalAccessibleModules = useMemo(
        () => accessibleCategories.reduce((sum, cat) => sum + cat.items.length, 0),
        [accessibleCategories]
    );

    const visibleCategories = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return accessibleCategories
            .filter((cat) => selectedCategoryId === 'all' || cat.id === selectedCategoryId)
            .map((cat) => {
                if (!q) return cat;
                return {
                    ...cat,
                    items: cat.items.filter(
                        (item) =>
                            item.label.toLowerCase().includes(q) ||
                            (item.description && item.description.toLowerCase().includes(q)) ||
                            cat.title.toLowerCase().includes(q)
                    ),
                };
            })
            .filter((cat) => cat.items.length > 0);
    }, [accessibleCategories, selectedCategoryId, searchQuery]);

    const firstName = useMemo(() => {
        const full = String(user?.name || 'Tim Online').trim();
        return full.split(/\s+/)[0] || 'Tim';
    }, [user]);

    const roleLabel = useMemo(() => {
        if (Array.isArray(user?.roles) && user.roles.length > 0) {
            return String(user.roles[0]).replaceAll('_', ' ');
        }
        return 'CS & Online Specialist';
    }, [user]);

    const activeBU = useMemo(
        () => businessUnits?.find((b) => b.id === user?.active_business_unit_id) || businessUnits?.[0],
        [businessUnits, user]
    );

    const canChat = userCanAccessModule(user, { permissions: ['access-cs-chat'] });
    const canPipeline = userCanAccessModule(user, { permissions: ['view-crm-pipeline'] });
    const canOrders = userCanAccessModule(user, { permissions: ['manage-orders'] });
    const canUnitPricing = userCanAccessModule(user, { permissions: ['manage-second-unit-price'] });
    const canFlashSale = userCanAccessModule(user, { permissions: ['manage-flash-sales'] });
    const hasAnyKpi = canChat || canPipeline || canOrders || canUnitPricing || canFlashSale;

    const greeting = getGreetingByTime();

    return (
        <EcommerceLayout title="Beranda CRM & Online Store">
            <Head title="Beranda CRM & Online Store" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* ─── 1. Classic Modern Light Hero Command Bar ─── */}
                <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#FFFFFF] via-[#FCFBF8] to-[#F3EFE6] text-[#1F242D] p-5 sm:p-7 border border-[#E5E1D6] shadow-[0_6px_24px_-16px_rgba(31,36,45,0.14)]">
                    <div className="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div className="space-y-2.5 max-w-2xl">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#F3F1EB] text-[#4B515C] border border-[#E2DFD5]">
                                    <Sparkles className="w-3 h-3 text-[#8E6930]" />
                                    Syihab Online &amp; CRM Suite
                                </span>
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC] capitalize">
                                    {roleLabel}
                                </span>
                                {activeBU && (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]">
                                        <Store className="w-3 h-3" />
                                        {activeBU.name}
                                    </span>
                                )}
                            </div>

                            <h1 className="font-editorial text-2xl sm:text-3xl font-medium tracking-tight text-[#1F242D] leading-snug">
                                {greeting}, {firstName}. Siap melayani pelanggan online hari ini.
                            </h1>
                            <p className="text-xs sm:text-sm text-[#5E646F] leading-relaxed">
                                Pusat kendali terpadu untuk tim CS, Sales Online, Promosi Marketing, Katalog Web/App, dan kontrol harga unit Second.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            {canChat && (
                                <Link
                                    href="/crm/chat"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] font-semibold text-xs sm:text-sm shadow-xs transition-all hover:-translate-y-0.5"
                                >
                                    <MessageSquare className="w-4 h-4 text-[#DCE2EC]" />
                                    <span>Buka Live Chat CS</span>
                                    {(stats.unassigned_chats ?? 0) > 0 && (
                                        <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#C86D5B] text-white">
                                            {stats.unassigned_chats}
                                        </span>
                                    )}
                                </Link>
                            )}
                            {canPipeline && (
                                <Link
                                    href="/crm/pipeline"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white hover:bg-[#F5F3EC] text-[#2C333F] font-semibold text-xs sm:text-sm border border-[#DBD7CC] shadow-2xs transition-all"
                                >
                                    <Kanban className="w-4 h-4 text-[#455A7C]" />
                                    <span>Sales Pipeline</span>
                                </Link>
                            )}
                        </div>
                    </div>
                </div>

                {/* ─── 2. 4 Operational KPI Summary Cards ─── */}
                {hasAnyKpi && (
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    {/* KPI 1: Inbox Live Chat */}
                    {canChat && (
                    <Link
                        href="/crm/chat"
                        className="group bg-white/95 rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] hover:border-[#CBC6B8] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] hover:shadow-[0_10px_24px_-14px_rgba(31,36,45,0.12)] transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                                Inbox Live Chat
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                    {stats.unassigned_chats ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-[#A84D3D]">
                                    menunggu klaim
                                </span>
                            </div>
                            <p className="text-xs text-[#6E747F] truncate">
                                <strong className="text-[#2C333F] font-semibold">{stats.my_open_chats ?? 0}</strong> chat aktif saya ·{' '}
                                <strong className="text-[#2C333F] font-semibold">{stats.total_open_chats ?? 0}</strong> total open
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#ECEFF5] text-[#455A7C] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <MessageSquare className="w-5 h-5" />
                        </div>
                    </Link>
                    )}

                    {/* KPI 2: Sales Pipeline */}
                    {canPipeline && (
                    <Link
                        href="/crm/pipeline"
                        className="group bg-white/95 rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] hover:border-[#CBC6B8] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] hover:shadow-[0_10px_24px_-14px_rgba(31,36,45,0.12)] transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                                Sales Pipeline
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                    {stats.active_leads ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-[#455A7C]">
                                    prospek aktif
                                </span>
                            </div>
                            <p className="text-xs text-[#6E747F] truncate">
                                <strong className={(stats.overdue_followups ?? 0) > 0 ? 'text-[#8E6930] font-semibold' : 'text-[#2C333F] font-semibold'}>
                                    {stats.overdue_followups ?? 0}
                                </strong>{' '}
                                follow-up jatuh tempo ·{' '}
                                <strong className="text-[#3F6B56] font-semibold">{stats.won_today ?? 0}</strong> won
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#EEF4F0] text-[#3F6B56] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <Kanban className="w-5 h-5" />
                        </div>
                    </Link>
                    )}

                    {/* KPI 3: Pesanan Online */}
                    {canOrders && (
                    <a
                        href="/admin/orders?channel=MOBILE_APP"
                        className="group bg-white/95 rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] hover:border-[#CBC6B8] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] hover:shadow-[0_10px_24px_-14px_rgba(31,36,45,0.12)] transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                                Pesanan Online
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                    {stats.waiting_verification_orders ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-[#3F6B56]">
                                    verifikasi bayar
                                </span>
                            </div>
                            <p className="text-xs text-[#6E747F] truncate">
                                <strong className="text-[#2C333F] font-semibold">{stats.pending_online_orders ?? 0}</strong> pesanan online berjalan
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#F8F1E3] text-[#8E6930] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <ShoppingBag className="w-5 h-5" />
                        </div>
                    </a>
                    )}

                    {/* KPI 4: Promo & Kontrol Harga Second */}
                    {canUnitPricing ? (
                        <a
                            href="/zoffline/unit-pricing"
                            className="group bg-white/95 rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] hover:border-[#CBC6B8] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] hover:shadow-[0_10px_24px_-14px_rgba(31,36,45,0.12)] transition-all flex items-start justify-between gap-3"
                        >
                            <div className="space-y-1.5 min-w-0">
                                <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                                    Promo &amp; Unit Second
                                </span>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                        {stats.unpriced_second_units ?? 0}
                                    </span>
                                    <span className="text-xs font-semibold text-[#8E6930]">
                                        IMEI belum harga
                                    </span>
                                </div>
                                <p className="text-xs text-[#6E747F] truncate">
                                    <strong className="text-[#2C333F] font-semibold">{stats.active_flash_sales ?? 0}</strong> Flash Sale ·{' '}
                                    <strong className="text-[#2C333F] font-semibold">{stats.active_coupons ?? 0}</strong> Kupon aktif
                                </p>
                            </div>
                            <div className="w-10 h-10 rounded-xl bg-[#F3EEF4] text-[#6B5072] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                <Tag className="w-5 h-5" />
                            </div>
                        </a>
                    ) : canFlashSale ? (
                        <Link
                            href="/crm/flash-sale"
                            className="group bg-white/95 rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] hover:border-[#CBC6B8] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] hover:shadow-[0_10px_24px_-14px_rgba(31,36,45,0.12)] transition-all flex items-start justify-between gap-3"
                        >
                            <div className="space-y-1.5 min-w-0">
                                <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                                    Kampanye Promo Aktif
                                </span>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                        {stats.active_flash_sales ?? 0}
                                    </span>
                                    <span className="text-xs font-semibold text-[#8E6930]">
                                        Flash Sale berjalan
                                    </span>
                                </div>
                                <p className="text-xs text-[#6E747F] truncate">
                                    <strong className="text-[#2C333F] font-semibold">{stats.active_coupons ?? 0}</strong> Kupon ·{' '}
                                    <strong className="text-[#2C333F] font-semibold">{stats.active_banners ?? 0}</strong> Banner tayang
                                </p>
                            </div>
                            <div className="w-10 h-10 rounded-xl bg-[#F3EEF4] text-[#6B5072] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                <Zap className="w-5 h-5" />
                            </div>
                        </Link>
                    ) : null}
                </div>
                )}

                {/* ─── 3. Live Waiting Chat Queue Strip ─── */}
                {recentQueues.length > 0 && (
                    <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 sm:p-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)] space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <span className="w-2 h-2 rounded-full bg-[#5B8A72] animate-pulse" />
                                <h2 className="text-xs font-bold uppercase tracking-wider text-[#4E545F]">
                                    Antrean Percakapan Terbaru
                                </h2>
                            </div>
                            <Link
                                href="/crm/chat"
                                className="text-xs font-semibold text-[#455A7C] hover:text-[#1F242D] inline-flex items-center gap-1 transition-colors"
                            >
                                <span>Lihat Semua di Inbox</span>
                                <ArrowUpRight className="w-3.5 h-3.5" />
                            </Link>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            {recentQueues.map((q) => (
                                <Link
                                    key={q.id}
                                    href={`/crm/chat?active=${q.id}`}
                                    className="group p-3.5 rounded-xl border border-[#EAE7DE] bg-[#FAF9F5] hover:bg-white hover:border-[#CFCBBF] transition-all flex flex-col justify-between gap-2.5"
                                >
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs font-bold text-[#1F242D] truncate">
                                                {q.customerName}
                                            </span>
                                            {q.isUnassigned ? (
                                                <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#FBF0ED] text-[#A84D3D] border border-[#EED3CC] shrink-0">
                                                    Belum Diklaim
                                                </span>
                                            ) : (
                                                <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC] truncate max-w-[95px]">
                                                    {q.assignedToName}
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-[11.5px] text-[#5E646F] line-clamp-2 leading-snug">
                                            {q.lastMessage}
                                        </p>
                                    </div>

                                    <div className="flex items-center justify-between pt-2 border-t border-[#EAE7DE] text-[10.5px]">
                                        <span className="text-[#858890] inline-flex items-center gap-1 truncate">
                                            <Clock className="w-3 h-3 shrink-0" />
                                            {q.updatedAtHuman} · {q.businessUnitName}
                                        </span>
                                        <span className="font-semibold text-[#455A7C] group-hover:text-[#1F242D] group-hover:translate-x-0.5 transition-all shrink-0">
                                            Balas →
                                        </span>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                {/* ─── 4. Search & Category Filter Bar ─── */}
                {/* <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-3.5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)] flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div className="relative flex-1 max-w-md">
                        <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Cari menu CRM, promo, katalog, stok, atau pengaturan..."
                            className="w-full pl-9 pr-8 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs sm:text-sm text-[#1F242D] placeholder-[#8C9099] focus:outline-none focus:border-[#8D95A5] focus:bg-white transition-all"
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={() => setSearchQuery('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#8C9099] hover:text-[#1F242D] cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        )}
                    </div>

                    <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5 md:pb-0">
                        <button
                            type="button"
                            onClick={() => setSelectedCategoryId('all')}
                            className={`px-3 py-1.5 rounded-xl text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                                selectedCategoryId === 'all'
                                    ? 'bg-[#2C333F] text-[#FAF9F6] shadow-2xs'
                                    : 'bg-[#F0EFEA] text-[#555B66] hover:bg-[#E6E3DA] hover:text-[#1F242D]'
                            }`}
                        >
                            Semua ({totalAccessibleModules})
                        </button>
                        {accessibleCategories.map((cat) => (
                            <button
                                key={cat.id}
                                type="button"
                                onClick={() => setSelectedCategoryId(cat.id)}
                                className={`px-3 py-1.5 rounded-xl text-xs font-semibold whitespace-nowrap transition-all cursor-pointer ${
                                    selectedCategoryId === cat.id
                                        ? 'bg-[#2C333F] text-[#FAF9F6] shadow-2xs'
                                        : 'bg-[#F0EFEA] text-[#555B66] hover:bg-[#E6E3DA] hover:text-[#1F242D]'
                                }`}
                            >
                                {cat.title}
                            </button>
                        ))}
                    </div>
                </div> */}

                {/* ─── 5. Categorized Module Directory ─── */}
                {/* <div className="space-y-7 pb-8">
                    {visibleCategories.map((category) => (
                        <section key={category.id} className="space-y-3">
                            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-1 px-1">
                                <div>
                                    <div className="flex items-center gap-2.5">
                                        <h2 className="font-editorial text-lg sm:text-xl font-medium text-[#1F242D] tracking-tight">
                                            {category.title}
                                        </h2>
                                        <span
                                            className={`text-[10.5px] font-semibold px-2.5 py-0.5 rounded-full border ${category.accentBg} ${category.accentText} ${category.accentBorder}`}
                                        >
                                            {category.items.length} modul
                                        </span>
                                    </div>
                                    <p className="text-xs text-[#6E747F] mt-0.5">
                                        {category.subtitle}
                                    </p>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                {category.items.map((item) => {
                                    const Icon = item.icon;
                                    const metricValue = item.metricKey ? stats[item.metricKey] ?? 0 : null;

                                    const cardContent = (
                                        <div className="h-full bg-white/95 rounded-2xl border border-[#E8E5DC] hover:border-[#CBC6B8] p-4 sm:p-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)] hover:shadow-[0_12px_26px_-16px_rgba(31,36,45,0.14)] transition-all duration-150 flex flex-col justify-between gap-4 group">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className={`w-11 h-11 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-105 ${category.iconBg}`}>
                                                    <Icon className="w-5 h-5" />
                                                </div>

                                                <div className="flex items-center gap-1.5 flex-wrap justify-end">
                                                    {metricValue !== null && metricValue > 0 && (
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-[#FBF0ED] text-[#A84D3D] border border-[#EED3CC]">
                                                            {metricValue} {item.metricLabel}
                                                        </span>
                                                    )}
                                                    {item.badge && (
                                                        <span
                                                            className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border ${
                                                                item.badgeType === 'live'
                                                                    ? 'bg-[#EEF4F0] text-[#3B6A53] border-[#D3E3D8]'
                                                                    : item.badgeType === 'promo'
                                                                    ? 'bg-[#F8F1E3] text-[#8E6930] border-[#EADBC0]'
                                                                    : 'bg-[#ECEFF5] text-[#455A7C] border-[#DCE2EC]'
                                                            }`}
                                                        >
                                                            {item.badgeType === 'live' && (
                                                                <span className="w-1.5 h-1.5 rounded-full bg-[#4C8266] animate-ping" />
                                                            )}
                                                            {item.badge}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="space-y-1 flex-1">
                                                <div className="flex items-center justify-between gap-2">
                                                    <h3 className="text-sm font-bold text-[#23272F] group-hover:text-[#1F242D] transition-colors">
                                                        {item.label}
                                                    </h3>
                                                    {item.isInertia ? (
                                                        <ArrowUpRight className="w-4 h-4 text-[#B6B9C0] group-hover:text-[#2C333F] group-hover:translate-x-0.5 group-hover:-translate-y-0.5 transition-all shrink-0" />
                                                    ) : (
                                                        <ExternalLink className="w-3.5 h-3.5 text-[#B6B9C0] group-hover:text-[#2C333F] transition-colors shrink-0" />
                                                    )}
                                                </div>
                                                <p className="text-xs text-[#6E747F] leading-relaxed">
                                                    {item.description}
                                                </p>
                                            </div>
                                        </div>
                                    );

                                    return item.isInertia ? (
                                        <Link key={item.id} href={item.href} className="block h-full">
                                            {cardContent}
                                        </Link>
                                    ) : (
                                        <a key={item.id} href={item.href} className="block h-full">
                                            {cardContent}
                                        </a>
                                    );
                                })}
                            </div>
                        </section>
                    ))}

                    {visibleCategories.length === 0 && (
                        <div className="bg-white rounded-2xl border border-[#E6E3DA] p-10 text-center space-y-2.5">
                            <p className="text-sm font-semibold text-[#3C424D]">
                                Tidak ada menu yang cocok dengan pencarian "{searchQuery}"
                            </p>
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchQuery('');
                                    setSelectedCategoryId('all');
                                }}
                                className="px-3.5 py-1.5 rounded-lg bg-[#F0EFEA] text-[#2C333F] text-xs font-semibold hover:bg-[#E6E3DA] border border-[#DEDBD2] cursor-pointer"
                            >
                                Reset Filter
                            </button>
                        </div>
                    )}
                </div> */}
            </div>
        </EcommerceLayout>
    );
}
