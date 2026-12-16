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
    const canPipeline = userCanAccessModule(user, { permissions: ['view-crm-pipeline', 'access-cs-chat'] });
    const canUnitPricing = userCanAccessModule(user, {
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
    });

    const greeting = getGreetingByTime();

    return (
        <EcommerceLayout title="Beranda CRM & Online Store">
            <Head title="Beranda CRM & Online Store" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* ─── 1. Hero Command Bar ─── */}
                <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#0F172A] via-[#1E1B4B] to-[#312E81] text-white p-5 sm:p-6 shadow-lg border border-indigo-900/50">
                    <div className="absolute -right-12 -top-12 w-56 h-56 rounded-full bg-indigo-500/20 blur-3xl pointer-events-none" />
                    <div className="absolute right-24 -bottom-16 w-44 h-44 rounded-full bg-purple-500/20 blur-3xl pointer-events-none" />

                    <div className="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div className="space-y-2 max-w-2xl">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-500/25 text-indigo-200 border border-indigo-400/30">
                                    <Sparkles className="w-3 h-3 text-amber-300" />
                                    Tokopon Online &amp; CRM Suite
                                </span>
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-white/10 text-slate-200 capitalize">
                                    {roleLabel}
                                </span>
                                {activeBU && (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-500/20 text-emerald-200 border border-emerald-400/30">
                                        <Store className="w-3 h-3" />
                                        {activeBU.name}
                                    </span>
                                )}
                            </div>

                            <h1 className="text-xl sm:text-2xl font-extrabold tracking-tight text-white">
                                {greeting}, {firstName}! Siap melayani pelanggan online hari ini.
                            </h1>
                            <p className="text-xs sm:text-sm text-indigo-100/80 leading-relaxed">
                                Pusat kendali terpadu untuk tim CS, Sales Online, Promosi Marketing, Katalog Web/App, dan kontrol harga unit Second.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            {canChat && (
                                <Link
                                    href="/crm/chat"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-indigo-950 hover:bg-indigo-50 font-bold text-xs sm:text-sm shadow-md transition-all hover:-translate-y-0.5"
                                >
                                    <MessageSquare className="w-4 h-4 text-indigo-600" />
                                    <span>Buka Live Chat CS</span>
                                    {(stats.unassigned_chats ?? 0) > 0 && (
                                        <span className="px-2 py-0.5 rounded-full text-[11px] font-black bg-rose-500 text-white">
                                            {stats.unassigned_chats}
                                        </span>
                                    )}
                                </Link>
                            )}
                            {canPipeline && (
                                <Link
                                    href="/crm/pipeline"
                                    className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white font-semibold text-xs sm:text-sm border border-white/20 backdrop-blur-xs transition-all"
                                >
                                    <Kanban className="w-4 h-4 text-indigo-300" />
                                    <span>Sales Pipeline</span>
                                </Link>
                            )}
                        </div>
                    </div>
                </div>

                {/* ─── 2. 4 Operational KPI Summary Cards ─── */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    {/* KPI 1: Inbox Live Chat */}
                    <Link
                        href="/crm/chat"
                        className="group bg-white rounded-2xl p-4 border border-slate-200/80 hover:border-indigo-300 shadow-2xs hover:shadow-md transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Inbox Live Chat
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-black text-slate-900 tabular-nums">
                                    {stats.unassigned_chats ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-rose-600">
                                    menunggu klaim
                                </span>
                            </div>
                            <p className="text-xs text-slate-500 truncate">
                                <strong className="text-slate-700">{stats.my_open_chats ?? 0}</strong> chat aktif saya ·{' '}
                                <strong className="text-slate-700">{stats.total_open_chats ?? 0}</strong> total open
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <MessageSquare className="w-5 h-5" />
                        </div>
                    </Link>

                    {/* KPI 2: Sales Pipeline */}
                    <Link
                        href="/crm/pipeline"
                        className="group bg-white rounded-2xl p-4 border border-slate-200/80 hover:border-indigo-300 shadow-2xs hover:shadow-md transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Sales Pipeline
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-black text-slate-900 tabular-nums">
                                    {stats.active_leads ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-indigo-600">
                                    prospek aktif
                                </span>
                            </div>
                            <p className="text-xs text-slate-500 truncate">
                                <strong className={(stats.overdue_followups ?? 0) > 0 ? 'text-amber-600' : 'text-slate-700'}>
                                    {stats.overdue_followups ?? 0}
                                </strong>{' '}
                                follow-up jatuh tempo ·{' '}
                                <strong className="text-emerald-600">{stats.won_today ?? 0}</strong> won
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <Kanban className="w-5 h-5" />
                        </div>
                    </Link>

                    {/* KPI 3: Pesanan Online */}
                    <a
                        href="/admin/orders?channel=MOBILE_APP"
                        className="group bg-white rounded-2xl p-4 border border-slate-200/80 hover:border-emerald-300 shadow-2xs hover:shadow-md transition-all flex items-start justify-between gap-3"
                    >
                        <div className="space-y-1.5 min-w-0">
                            <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Pesanan Online
                            </span>
                            <div className="flex items-baseline gap-2">
                                <span className="text-2xl font-black text-slate-900 tabular-nums">
                                    {stats.waiting_verification_orders ?? 0}
                                </span>
                                <span className="text-xs font-semibold text-emerald-600">
                                    verifikasi bayar
                                </span>
                            </div>
                            <p className="text-xs text-slate-500 truncate">
                                <strong className="text-slate-700">{stats.pending_online_orders ?? 0}</strong> pesanan online berjalan
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                            <ShoppingBag className="w-5 h-5" />
                        </div>
                    </a>

                    {/* KPI 4: Promo & Kontrol Harga Second */}
                    {canUnitPricing ? (
                        <a
                            href="/zoffline/unit-pricing"
                            className="group bg-white rounded-2xl p-4 border border-slate-200/80 hover:border-amber-300 shadow-2xs hover:shadow-md transition-all flex items-start justify-between gap-3"
                        >
                            <div className="space-y-1.5 min-w-0">
                                <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                    Promo &amp; Unit Second
                                </span>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-black text-slate-900 tabular-nums">
                                        {stats.unpriced_second_units ?? 0}
                                    </span>
                                    <span className="text-xs font-semibold text-amber-600">
                                        IMEI belum harga
                                    </span>
                                </div>
                                <p className="text-xs text-slate-500 truncate">
                                    <strong className="text-slate-700">{stats.active_flash_sales ?? 0}</strong> Flash Sale ·{' '}
                                    <strong className="text-slate-700">{stats.active_coupons ?? 0}</strong> Kupon aktif
                                </p>
                            </div>
                            <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                <Tag className="w-5 h-5" />
                            </div>
                        </a>
                    ) : (
                        <Link
                            href="/crm/flash-sale"
                            className="group bg-white rounded-2xl p-4 border border-slate-200/80 hover:border-amber-300 shadow-2xs hover:shadow-md transition-all flex items-start justify-between gap-3"
                        >
                            <div className="space-y-1.5 min-w-0">
                                <span className="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                    Kampanye Promo Aktif
                                </span>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-black text-slate-900 tabular-nums">
                                        {stats.active_flash_sales ?? 0}
                                    </span>
                                    <span className="text-xs font-semibold text-amber-600">
                                        Flash Sale berjalan
                                    </span>
                                </div>
                                <p className="text-xs text-slate-500 truncate">
                                    <strong className="text-slate-700">{stats.active_coupons ?? 0}</strong> Kupon ·{' '}
                                    <strong className="text-slate-700">{stats.active_banners ?? 0}</strong> Banner tayang
                                </p>
                            </div>
                            <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                <Zap className="w-5 h-5" />
                            </div>
                        </Link>
                    )}
                </div>

                {/* ─── 3. Live Waiting Chat Queue Strip ─── */}
                {recentQueues.length > 0 && (
                    <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs space-y-3">
                        <div className="flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <span className="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" />
                                <h2 className="text-xs font-extrabold uppercase tracking-wider text-slate-700">
                                    Antrean Percakapan Terbaru
                                </h2>
                            </div>
                            <Link
                                href="/crm/chat"
                                className="text-xs font-bold text-indigo-600 hover:text-indigo-700 inline-flex items-center gap-1"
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
                                    className="group p-3 rounded-xl border border-slate-200/80 bg-slate-50/60 hover:bg-indigo-50/50 hover:border-indigo-300 transition-all flex flex-col justify-between gap-2"
                                >
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-xs font-bold text-slate-900 truncate">
                                                {q.customerName}
                                            </span>
                                            {q.isUnassigned ? (
                                                <span className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 shrink-0">
                                                    Belum Diklaim
                                                </span>
                                            ) : (
                                                <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 truncate max-w-[90px]">
                                                    {q.assignedToName}
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-[11.5px] text-slate-600 line-clamp-2 leading-snug">
                                            {q.lastMessage}
                                        </p>
                                    </div>

                                    <div className="flex items-center justify-between pt-1.5 border-t border-slate-200/60 text-[10.5px]">
                                        <span className="text-slate-400 inline-flex items-center gap-1 truncate">
                                            <Clock className="w-3 h-3 shrink-0" />
                                            {q.updatedAtHuman} · {q.businessUnitName}
                                        </span>
                                        <span className="font-bold text-indigo-600 group-hover:translate-x-0.5 transition-transform shrink-0">
                                            Balas →
                                        </span>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                {/* ─── 4. Search & Category Filter Bar ─── */}
                <div className="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div className="relative flex-1 max-w-md">
                        <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Cari menu CRM, promo, katalog, stok, atau pengaturan..."
                            className="w-full pl-9 pr-8 py-2 rounded-xl border border-slate-200 bg-slate-50/70 text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-indigo-500 focus:bg-white transition-all"
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={() => setSearchQuery('')}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        )}
                    </div>

                    <div className="flex items-center gap-1.5 overflow-x-auto pb-0.5 md:pb-0">
                        <button
                            type="button"
                            onClick={() => setSelectedCategoryId('all')}
                            className={`px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all cursor-pointer ${
                                selectedCategoryId === 'all'
                                    ? 'bg-slate-900 text-white shadow-xs'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80'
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
                                        ? 'bg-indigo-600 text-white shadow-xs'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80'
                                }`}
                            >
                                {cat.title}
                            </button>
                        ))}
                    </div>
                </div>

                {/* ─── 5. Categorized Module Directory ─── */}
                <div className="space-y-7 pb-8">
                    {visibleCategories.map((category) => (
                        <section key={category.id} className="space-y-3">
                            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-1 px-1">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <h2 className="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">
                                            {category.title}
                                        </h2>
                                        <span
                                            className={`text-[10.5px] font-bold px-2 py-0.5 rounded-full border ${category.accentBg} ${category.accentText} ${category.accentBorder}`}
                                        >
                                            {category.items.length} modul
                                        </span>
                                    </div>
                                    <p className="text-xs text-slate-500 mt-0.5">
                                        {category.subtitle}
                                    </p>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                {category.items.map((item) => {
                                    const Icon = item.icon;
                                    const metricValue = item.metricKey ? stats[item.metricKey] ?? 0 : null;

                                    const cardContent = (
                                        <div className="h-full bg-white rounded-2xl border border-slate-200/80 hover:border-indigo-300 p-4 sm:p-5 shadow-2xs hover:shadow-md transition-all duration-150 flex flex-col justify-between gap-4 group">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className={`w-11 h-11 rounded-xl flex items-center justify-center shrink-0 transition-transform group-hover:scale-105 ${category.iconBg}`}>
                                                    <Icon className="w-5 h-5" />
                                                </div>

                                                <div className="flex items-center gap-1.5 flex-wrap justify-end">
                                                    {metricValue !== null && metricValue > 0 && (
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                            {metricValue} {item.metricLabel}
                                                        </span>
                                                    )}
                                                    {item.badge && (
                                                        <span
                                                            className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold ${
                                                                item.badgeType === 'live'
                                                                    ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                                                    : item.badgeType === 'promo'
                                                                    ? 'bg-amber-50 text-amber-700 border border-amber-200'
                                                                    : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                                                            }`}
                                                        >
                                                            {item.badgeType === 'live' && (
                                                                <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping" />
                                                            )}
                                                            {item.badge}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="space-y-1 flex-1">
                                                <div className="flex items-center justify-between gap-2">
                                                    <h3 className="text-sm font-extrabold text-slate-900 group-hover:text-indigo-700 transition-colors">
                                                        {item.label}
                                                    </h3>
                                                    {item.isInertia ? (
                                                        <ArrowUpRight className="w-4 h-4 text-slate-300 group-hover:text-indigo-600 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 transition-all shrink-0" />
                                                    ) : (
                                                        <ExternalLink className="w-3.5 h-3.5 text-slate-300 group-hover:text-indigo-600 transition-colors shrink-0" />
                                                    )}
                                                </div>
                                                <p className="text-xs text-slate-500 leading-relaxed">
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
                        <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-2">
                            <p className="text-sm font-bold text-slate-700">
                                Tidak ada menu yang cocok dengan pencarian "{searchQuery}"
                            </p>
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchQuery('');
                                    setSelectedCategoryId('all');
                                }}
                                className="px-3.5 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-bold hover:bg-indigo-100 cursor-pointer"
                            >
                                Reset Filter
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </EcommerceLayout>
    );
}
