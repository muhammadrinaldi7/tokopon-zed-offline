import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    TrendingUp,
    Users,
    CheckCircle2,
    Clock,
    XCircle,
    DollarSign,
    Award,
    Calendar,
    Filter,
    Store,
    ArrowUpRight,
    ShoppingBag,
    Percent,
    Crown,
    ChevronRight,
    MessageCircle,
    Target,
    Zap,
    AlertTriangle,
    Flame,
    Package,
    Repeat,
    Radio,
    Download,
    Megaphone,
    Smartphone,
    ChevronDown
} from 'lucide-react';

const formatFrtLabel = (minutes) => {
    if (minutes === null || minutes === undefined) return '-';
    const m = Number(minutes);
    if (Number.isNaN(m)) return '-';
    if (m < 1) return '< 1 mnt';
    if (m < 60) return `${m} mnt`;
    const hrs = Math.floor(m / 60);
    const rem = Math.round(m % 60);
    return rem > 0 ? `${hrs}j ${rem}m` : `${hrs} jam`;
};

export default function ClosingAnalyticsIndex({
    metrics = {},
    slaMetrics = {},
    productDemand = [],
    peakHours = {},
    buComparison = [],
    retentionMetrics = {},
    channelBreakdown = [],
    attributionMetrics = {},
    csLeaderboard = [],
    recentDeals = [],
    funnelStages = [],
    pipelineMetrics = {},
    topLostReasons = [],
    filters = {}
}) {
    const { businessUnits } = usePage().props;
    const [selectedPeriod, setSelectedPeriod] = useState(filters?.period || 'this_month');
    const [selectedBu, setSelectedBu] = useState(filters?.bu || '');
    const [selectedSource, setSelectedSource] = useState(filters?.source || '');
    const [isExportOpen, setIsExportOpen] = useState(false);

    const navigateFilters = (nextPeriod, nextBu, nextSource) => {
        router.get(
            '/crm/analytics',
            {
                period: nextPeriod,
                bu: nextBu,
                source: nextSource,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const handlePeriodChange = (p) => {
        setSelectedPeriod(p);
        navigateFilters(p, selectedBu, selectedSource);
    };

    const handleBuChange = (buId) => {
        setSelectedBu(buId);
        navigateFilters(selectedPeriod, buId, selectedSource);
    };

    const handleSourceChange = (src) => {
        setSelectedSource(src);
        navigateFilters(selectedPeriod, selectedBu, src);
    };

    const buildExportUrl = (type) => {
        const params = new URLSearchParams();
        params.set('type', type);
        params.set('period', selectedPeriod);
        if (selectedBu) params.set('bu', selectedBu);
        if (selectedSource) params.set('source', selectedSource);
        return `/crm/analytics/export?${params.toString()}`;
    };

    const periodLabels = {
        today: 'Hari Ini',
        this_week: 'Minggu Ini',
        this_month: 'Bulan Ini',
        all: 'Semua Waktu',
    };

    return (
        <EcommerceLayout title="Analitik Closing & Performa CS">
            <Head title="Analitik Closing & Performa CS" />

            <div className="p-5 md:p-6 max-w-7xl mx-auto space-y-6">
                {/* 1. Header Toolbar & Filters */}
                <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                            <span className="p-2 rounded-xl bg-emerald-500/10 text-emerald-600">
                                <TrendingUp className="w-6 h-6" />
                            </span>
                            Analitik Closing & Performa CS
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Pantau rasio konversi chat ke penjualan (*closing rate*) dan omset yang dihasilkan tim CS.
                        </p>
                    </div>

                    <div className="flex items-center gap-2.5 flex-wrap">
                        {/* Period Pills */}
                        <div className="flex items-center gap-1 bg-white p-1 rounded-xl border border-slate-200/80 shadow-2xs text-xs font-bold text-slate-600">
                            {['today', 'this_week', 'this_month', 'all'].map((pKey) => (
                                <button
                                    key={pKey}
                                    onClick={() => handlePeriodChange(pKey)}
                                    className={`px-3 py-1.5 rounded-lg transition-all ${
                                        selectedPeriod === pKey
                                            ? 'bg-emerald-600 text-white shadow-2xs'
                                            : 'hover:text-slate-900 hover:bg-slate-50'
                                    }`}
                                >
                                    {periodLabels[pKey]}
                                </button>
                            ))}
                        </div>

                        {/* Store / BU Selector */}
                        <select
                            value={selectedBu}
                            onChange={(e) => handleBuChange(e.target.value)}
                            className="bg-white border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2 shadow-2xs focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                        >
                            <option value="">Semua Store (Syihab & GSK)</option>
                            <option value="unassigned">Umum / Belum Ditandai</option>
                            {businessUnits?.map((bu) => (
                                <option key={bu.id} value={bu.id}>
                                    {bu.name}
                                </option>
                            ))}
                        </select>

                        {/* Channel / UTM Source Filter */}
                        <select
                            value={selectedSource}
                            onChange={(e) => handleSourceChange(e.target.value)}
                            className="bg-white border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2 shadow-2xs focus:outline-none focus:ring-2 focus:ring-emerald-500/20"
                        >
                            <option value="">Semua Sumber / Channel</option>
                            <option value="web_syihab">Web Syihab Store</option>
                            <option value="web_gsk">Web GSK</option>
                            <option value="mobile_chat">Aplikasi Mobile</option>
                            <option value="tiktok">UTM: TikTok</option>
                            <option value="instagram">UTM: Instagram</option>
                            <option value="facebook">UTM: Facebook</option>
                            <option value="google">UTM: Google</option>
                            <option value="whatsapp">WhatsApp</option>
                        </select>

                        {/* Export CSV / Excel Dropdown */}
                        <div className="relative">
                            <button
                                type="button"
                                onClick={() => setIsExportOpen((prev) => !prev)}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-2xs transition-colors cursor-pointer"
                            >
                                <Download className="w-3.5 h-3.5" />
                                <span>Export CSV</span>
                                <ChevronDown className="w-3.5 h-3.5 opacity-80" />
                            </button>

                            {isExportOpen && (
                                <div
                                    className="absolute right-0 mt-1.5 w-60 bg-white rounded-xl shadow-xl border border-slate-200 py-1.5 z-30 text-xs"
                                    onMouseLeave={() => setIsExportOpen(false)}
                                >
                                    <a
                                        href={buildExportUrl('deals')}
                                        onClick={() => setIsExportOpen(false)}
                                        className="block px-3.5 py-2 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-semibold"
                                    >
                                        Detail Transaksi Closing (WON)
                                    </a>
                                    <a
                                        href={buildExportUrl('cs')}
                                        onClick={() => setIsExportOpen(false)}
                                        className="block px-3.5 py-2 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-semibold"
                                    >
                                        Ringkasan Performa CS & SLA
                                    </a>
                                    <a
                                        href={buildExportUrl('attribution')}
                                        onClick={() => setIsExportOpen(false)}
                                        className="block px-3.5 py-2 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-semibold"
                                    >
                                        Laporan Jangkauan UTM & Campaign
                                    </a>
                                    <a
                                        href={buildExportUrl('products')}
                                        onClick={() => setIsExportOpen(false)}
                                        className="block px-3.5 py-2 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700 font-semibold"
                                    >
                                        Top Produk Demand Gap
                                    </a>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* 2. Hero KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                    {/* Total Omset Closing */}
                    <div className="bg-gradient-to-br from-emerald-600 to-teal-700 text-white p-5 rounded-2xl shadow-sm sm:col-span-2 relative overflow-hidden flex flex-col justify-between">
                        <div className="absolute right-0 top-0 translate-x-4 -translate-y-4 opacity-10 pointer-events-none">
                            <DollarSign className="w-40 h-40" />
                        </div>

                        <div>
                            <div className="text-xs font-extrabold uppercase tracking-wider text-emerald-100 flex items-center gap-1.5">
                                <span>⚡ Total Omset Closing CS</span>
                            </div>
                            <div className="text-3xl lg:text-4xl font-black mt-2 tracking-tight">
                                {metrics?.formatted_revenue || 'Rp 0'}
                            </div>
                        </div>

                        <div className="mt-4 pt-3 border-t border-emerald-500/40 flex items-center justify-between text-xs text-emerald-100">
                            <span>Rata-rata per Deal:</span>
                            <span className="font-extrabold text-white">
                                {metrics?.formatted_avg_deal_size || 'Rp 0'}
                            </span>
                        </div>
                    </div>

                    {/* Total Deals Closed */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Deals</span>
                            <span className="p-2 rounded-xl bg-emerald-50 text-emerald-600">
                                <CheckCircle2 className="w-4 h-4" />
                            </span>
                        </div>
                        <div className="mt-3">
                            <div className="text-3xl font-black text-slate-900">{metrics?.total_deals ?? 0}</div>
                            <div className="text-xs text-emerald-600 font-bold mt-1 flex items-center gap-1">
                                <span>Berhasil Closing</span>
                            </div>
                        </div>
                    </div>

                    {/* Conversion Rate */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-bold text-slate-400 uppercase tracking-wider">Closing Rate</span>
                            <span className="p-2 rounded-xl bg-indigo-50 text-indigo-600">
                                <Target className="w-4 h-4" />
                            </span>
                        </div>
                        <div className="mt-3">
                            <div className="text-3xl font-black text-indigo-600">
                                {metrics?.conversion_rate ?? 0}%
                            </div>
                            <div className="text-xs text-slate-400 font-medium mt-1">
                                Dari {metrics?.total_chats ?? 0} total leads
                            </div>
                        </div>
                    </div>

                    {/* Antrean Follow-Up & Lost */}
                    <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-col justify-between">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-bold text-slate-400 uppercase tracking-wider">Follow Up / Lost</span>
                            <span className="p-2 rounded-xl bg-amber-50 text-amber-600">
                                <Clock className="w-4 h-4" />
                            </span>
                        </div>
                        <div className="mt-3">
                            <div className="text-2xl font-black text-slate-900">
                                {metrics?.total_follow_ups ?? 0}{' '}
                                <span className="text-xs font-medium text-slate-400">/ {metrics?.total_lost ?? 0} lost</span>
                            </div>
                            <div className="text-xs text-amber-600 font-bold mt-1">
                                Perlu tindak lanjut CS
                            </div>
                        </div>
                    </div>
                </div>

                {/* 3. Conversion Pipeline Funnel Bar */}
                <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <span className="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                Sales Conversion Funnel ({periodLabels[selectedPeriod]})
                            </h3>
                        </div>
                        <span className="text-xs font-bold text-slate-500">
                            Efektivitas Closing: <span className="text-emerald-600">{metrics?.conversion_rate ?? 0}%</span>
                        </span>
                    </div>

                    {/* Stacked Funnel Bar */}
                    <div className="w-full bg-slate-100 h-3 rounded-full overflow-hidden flex">
                        <div
                            className="bg-emerald-500 h-full transition-all"
                            style={{
                                width: `${metrics?.total_chats > 0 ? (metrics?.total_deals / metrics?.total_chats) * 100 : 0}%`,
                            }}
                            title={`Deals: ${metrics?.total_deals}`}
                        />
                        <div
                            className="bg-amber-400 h-full transition-all"
                            style={{
                                width: `${metrics?.total_chats > 0 ? (metrics?.total_follow_ups / metrics?.total_chats) * 100 : 0}%`,
                            }}
                            title={`Follow Up: ${metrics?.total_follow_ups}`}
                        />
                        <div
                            className="bg-rose-400 h-full transition-all"
                            style={{
                                width: `${metrics?.total_chats > 0 ? (metrics?.total_lost / metrics?.total_chats) * 100 : 0}%`,
                            }}
                            title={`Lost: ${metrics?.total_lost}`}
                        />
                    </div>

                    {/* Legend */}
                    <div className="flex items-center justify-between text-xs text-slate-500 pt-1 flex-wrap gap-2">
                        <div className="flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <span>Deals Closed ({metrics?.total_deals ?? 0})</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                            <span>Follow Up Pending ({metrics?.total_follow_ups ?? 0})</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="w-2.5 h-2.5 rounded-full bg-rose-400"></span>
                            <span>Lost / Batal ({metrics?.total_lost ?? 0})</span>
                        </div>
                        <div className="flex items-center gap-1.5 text-slate-400 font-semibold">
                            <span>Total Leads: {metrics?.total_chats ?? 0}</span>
                        </div>
                    </div>
                </div>

                {/* 4. CS Leaderboard & Recent Deals Grid */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* CS Leaderboard Table (2 Kolom) */}
                    <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <span className="p-1.5 rounded-lg bg-amber-50 text-amber-600">
                                    <Crown className="w-4 h-4" />
                                </span>
                                <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                    Leaderboard Performa Staf CS
                                </h3>
                            </div>
                            <span className="text-xs text-slate-400 font-medium">Diurutkan berdasarkan total omset</span>
                        </div>

                        {csLeaderboard.length === 0 ? (
                            <div className="p-8 text-center text-slate-400">
                                <Users className="w-8 h-8 mx-auto text-slate-300 mb-2" />
                                <p className="text-xs font-medium">Belum ada data closing CS pada periode ini.</p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr className="bg-slate-50/80 border-b border-slate-100 text-slate-400 uppercase tracking-wider text-[10.5px]">
                                            <th className="py-3 px-4 font-bold">Peringkat & Staf CS</th>
                                            <th className="py-3 px-3 font-bold text-center">Chat Handled</th>
                                            <th className="py-3 px-3 font-bold text-center">Deals</th>
                                            <th className="py-3 px-3 font-bold text-center">Closing Rate</th>
                                            <th className="py-3 px-3 font-bold text-center">Rata-rata FRT</th>
                                            <th className="py-3 px-4 font-bold text-right">Total Omset</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {csLeaderboard.map((cs) => {
                                            const medal =
                                                cs.rank === 1
                                                    ? '🥇'
                                                    : cs.rank === 2
                                                    ? '🥈'
                                                    : cs.rank === 3
                                                    ? '🥉'
                                                    : `#${cs.rank}`;

                                            return (
                                                <tr key={cs.user_id} className="hover:bg-slate-50/60 transition-colors">
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-3">
                                                            <span className="text-sm font-black w-6 text-center">
                                                                {medal}
                                                            </span>
                                                            <div className="w-8 h-8 rounded-full bg-slate-100 text-slate-700 font-extrabold flex items-center justify-center shrink-0 border border-slate-200">
                                                                {cs.agent_avatar ? (
                                                                    <img
                                                                        src={cs.agent_avatar}
                                                                        alt={cs.agent_name}
                                                                        className="w-full h-full rounded-full object-cover"
                                                                    />
                                                                ) : (
                                                                    cs.agent_name.slice(0, 1)
                                                                )}
                                                            </div>
                                                            <div>
                                                                <div className="font-bold text-slate-900">
                                                                    {cs.agent_name}
                                                                </div>
                                                                <div className="text-[10.5px] text-slate-400">
                                                                    {cs.agent_email || 'Staf CS'}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="py-3 px-3 text-center font-semibold text-slate-700">
                                                        {cs.total_handled}
                                                    </td>
                                                    <td className="py-3 px-3 text-center font-bold text-emerald-600">
                                                        {cs.deal_count}
                                                    </td>
                                                    <td className="py-3 px-3 text-center">
                                                        <span className="px-2 py-0.5 rounded-full text-[11px] font-extrabold bg-indigo-50 text-indigo-600 border border-indigo-100">
                                                            {cs.rate}%
                                                        </span>
                                                    </td>
                                                    <td className="py-3 px-3 text-center">
                                                        {cs.avg_frt_minutes !== null && cs.avg_frt_minutes !== undefined ? (
                                                            <span
                                                                className={`px-2 py-0.5 rounded-full text-[11px] font-bold border ${
                                                                    cs.avg_frt_minutes <= 5
                                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                                        : cs.avg_frt_minutes <= 15
                                                                        ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                                        : 'bg-rose-50 text-rose-700 border-rose-200'
                                                                }`}
                                                            >
                                                                {formatFrtLabel(cs.avg_frt_minutes)}
                                                            </span>
                                                        ) : (
                                                            <span className="text-slate-400">-</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-right font-black text-slate-900">
                                                        {cs.formatted_omset}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    {/* 15 Transaksi Closing Terakhir (1 Kolom) */}
                    <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col">
                        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <span className="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                                    <ShoppingBag className="w-4 h-4" />
                                </span>
                                <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                    Transaksi Closing Terbaru
                                </h3>
                            </div>
                            <span className="text-[11px] font-bold text-emerald-600">Live Feed</span>
                        </div>

                        <div className="p-3 divide-y divide-slate-100 overflow-y-auto max-h-[460px] flex-1">
                            {recentDeals.length === 0 ? (
                                <div className="p-8 text-center text-slate-400">
                                    <p className="text-xs font-medium">Belum ada transaksi closing terbaru.</p>
                                </div>
                            ) : (
                                recentDeals.map((deal) => (
                                    <div key={deal.id} className="py-3 first:pt-1 last:pb-1 text-xs space-y-1">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <div className="font-extrabold text-slate-900">
                                                    {deal.customer_name}
                                                </div>
                                                <div className="text-[10.5px] text-slate-400 font-mono">
                                                    {deal.customer_phone}
                                                </div>
                                            </div>
                                            <div className="font-black text-emerald-600 text-sm text-right">
                                                {deal.formatted_amount}
                                            </div>
                                        </div>

                                        {deal.product_name && (
                                            <div className="text-[11px] text-slate-600 font-medium truncate flex items-center gap-1">
                                                <span className="text-slate-400">📦 Unit:</span>
                                                <span>{deal.product_name}</span>
                                            </div>
                                        )}

                                        <div className="flex items-center justify-between text-[10.5px] text-slate-400 pt-0.5">
                                            <span>
                                                CS: <strong className="text-slate-600">{deal.closed_by_name}</strong>
                                            </span>
                                            <span>{deal.closed_at}</span>
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>

                {/* 4. Fase 3: Funnel Kualifikasi CRM & Analisis Alasan Batal */}
                {funnelStages.length > 0 && (
                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
                        {/* Funnel Conversion Card (2 Kolom) */}
                        <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                <div>
                                    <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                        <Target className="w-4 h-4 text-indigo-600" />
                                        <span>Funnel Kualifikasi Customer (Lead → WON)</span>
                                    </h3>
                                    <p className="text-xs text-slate-500 mt-0.5">
                                        Potensi Pipeline Aktif: <strong className="text-indigo-700">{pipelineMetrics?.formatted_pipeline_value || 'Rp 0'}</strong>
                                        {' '}• Rata-rata Waktu Closing: <strong className="text-slate-800">{pipelineMetrics?.avg_hours_to_win || 0} jam</strong>
                                        {' '}• Overdue Follow-Up: <strong className="text-rose-600">{pipelineMetrics?.overdue_follow_ups || 0}</strong>
                                    </p>
                                </div>
                                <Link
                                    href="/crm/pipeline"
                                    className="px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold inline-flex items-center gap-1 shrink-0"
                                >
                                    <span>Buka Papan Pipeline</span>
                                    <ChevronRight className="w-3.5 h-3.5" />
                                </Link>
                            </div>

                            <div className="space-y-3">
                                {funnelStages.map((stage) => {
                                    const barColor =
                                        stage.stageType === 'won'
                                            ? 'bg-emerald-500'
                                            : stage.stageType === 'lost'
                                            ? 'bg-rose-400'
                                            : 'bg-indigo-500';
                                    const widthPct = Math.max(stage.count > 0 ? 6 : 0, Math.min(100, stage.share_percent || 0));

                                    return (
                                        <div key={stage.id} className="space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <div className="font-bold text-slate-800 flex items-center gap-2">
                                                    <span>{stage.name}</span>
                                                    <span className="text-[10px] font-extrabold px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">
                                                        {stage.count} customer ({stage.share_percent}%)
                                                    </span>
                                                </div>
                                                <span className="font-mono font-bold text-slate-700">
                                                    {stage.formatted_value}
                                                </span>
                                            </div>
                                            <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                                <div
                                                    className={`h-full rounded-full transition-all duration-500 ${barColor}`}
                                                    style={{ width: `${widthPct}%` }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Top Alasan Batal (Lost Reasons) */}
                        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                            <div className="border-b border-slate-100 pb-3">
                                <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <XCircle className="w-4 h-4 text-rose-600" />
                                    <span>Top Alasan Batal (LOST)</span>
                                </h3>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Total {pipelineMetrics?.lost_leads_count || 0} prospek gagal closing
                                </p>
                            </div>

                            {topLostReasons.length === 0 ? (
                                <div className="py-10 text-center text-xs text-slate-400">
                                    Belum ada data alasan batal pada periode ini.
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {topLostReasons.map((item, idx) => (
                                        <div key={idx} className="space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="font-bold text-slate-700 truncate pr-2">
                                                    {item.reason}
                                                </span>
                                                <span className="font-extrabold text-rose-600 shrink-0">
                                                    {item.count} ({item.percent}%)
                                                </span>
                                            </div>
                                            <div className="w-full h-2 bg-rose-50 rounded-full overflow-hidden">
                                                <div
                                                    className="h-full bg-rose-500 rounded-full"
                                                    style={{ width: `${Math.max(8, item.percent)}%` }}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* 5. SLA Kecepatan Respon CS & Retensi Pelanggan */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
                    {/* SLA Kecepatan Respon (2 Kolom) */}
                    <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <Zap className="w-4 h-4 text-amber-500" />
                                    <span>SLA Kecepatan Respon CS (Manusia)</span>
                                </h3>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Dihitung murni dari balasan staf CS (mengabaikan auto-greeting & away bot)
                                </p>
                            </div>
                            <span className="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 shrink-0">
                                {slaMetrics?.responded_chats_count || 0} chat terbalas CS
                            </span>
                        </div>

                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span className="text-[10.5px] font-bold uppercase text-slate-400 block">
                                    Rata-rata FRT
                                </span>
                                <span className="text-xl font-black text-slate-900 mt-1 block">
                                    {formatFrtLabel(slaMetrics?.avg_frt_minutes ?? 0)}
                                </span>
                                <span className="text-[10.5px] text-slate-500">
                                    Median: {formatFrtLabel(slaMetrics?.median_frt_minutes ?? 0)}
                                </span>
                            </div>

                            <div className="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200/70">
                                <span className="text-[10.5px] font-bold uppercase text-emerald-700 block">
                                    Respon {'<'} 5 Menit
                                </span>
                                <span className="text-xl font-black text-emerald-700 mt-1 block">
                                    {slaMetrics?.fast_reply_under_5m_percent ?? 0}%
                                </span>
                                <span className="text-[10.5px] text-emerald-700/80">
                                    {'<'} 15 mnt: {slaMetrics?.fast_reply_under_15m_percent ?? 0}%
                                </span>
                            </div>

                            <div className="p-3.5 rounded-xl bg-indigo-50/60 border border-indigo-200/60">
                                <span className="text-[10.5px] font-bold uppercase text-indigo-700 block">
                                    Rata-rata ART
                                </span>
                                <span className="text-xl font-black text-indigo-700 mt-1 block">
                                    {formatFrtLabel(slaMetrics?.avg_art_minutes ?? 0)}
                                </span>
                                <span className="text-[10.5px] text-indigo-700/70">
                                    Jeda antar balasan
                                </span>
                            </div>

                            <div
                                className={`p-3.5 rounded-xl border ${
                                    (slaMetrics?.waiting_over_15m_count || 0) > 0
                                        ? 'bg-rose-50/80 border-rose-200'
                                        : 'bg-slate-50 border-slate-200/70'
                                }`}
                            >
                                <span className="text-[10.5px] font-bold uppercase text-slate-500 block">
                                    Menunggu Balasan
                                </span>
                                <span
                                    className={`text-xl font-black mt-1 block ${
                                        (slaMetrics?.waiting_over_15m_count || 0) > 0
                                            ? 'text-rose-600'
                                            : 'text-slate-900'
                                    }`}
                                >
                                    {slaMetrics?.waiting_now_count ?? 0} chat
                                </span>
                                <span className="text-[10.5px] text-rose-600 font-semibold">
                                    {slaMetrics?.waiting_over_15m_count ?? 0} chat {'>'} 15 mnt
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Retensi & Sumber Channel (1 Kolom) */}
                    <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                        <div className="border-b border-slate-100 pb-3">
                            <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                <Repeat className="w-4 h-4 text-indigo-600" />
                                <span>Retensi & Sumber Channel</span>
                            </h3>
                            <p className="text-xs text-slate-500 mt-0.5">
                                Komposisi Member vs Guest & repeat buyer
                            </p>
                        </div>

                        <div className="grid grid-cols-2 gap-2.5 text-xs">
                            <div className="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <span className="text-[10px] font-bold uppercase text-slate-400 block">
                                    Member vs Guest
                                </span>
                                <span className="text-sm font-black text-slate-900 mt-0.5 block">
                                    {retentionMetrics?.member_share_percent ?? 0}% Member
                                </span>
                                <span className="text-[10.5px] text-slate-500">
                                    {retentionMetrics?.member_chats ?? 0} member / {retentionMetrics?.guest_chats ?? 0} guest
                                </span>
                            </div>
                            <div className="p-2.5 rounded-xl bg-emerald-50/60 border border-emerald-200/70">
                                <span className="text-[10px] font-bold uppercase text-emerald-700 block">
                                    Repeat Buyer
                                </span>
                                <span className="text-sm font-black text-emerald-700 mt-0.5 block">
                                    {retentionMetrics?.repeat_buyer_rate ?? 0}%
                                </span>
                                <span className="text-[10.5px] text-emerald-700/80">
                                    {retentionMetrics?.repeat_buyers ?? 0} dari {retentionMetrics?.unique_buyers ?? 0} pembeli
                                </span>
                            </div>
                        </div>

                        {channelBreakdown.length > 0 && (
                            <div className="space-y-2 pt-1">
                                <div className="text-[10.5px] font-bold uppercase tracking-wider text-slate-400 flex items-center gap-1">
                                    <Radio className="w-3 h-3 text-indigo-500" />
                                    <span>Breakdown Channel Masuk</span>
                                </div>
                                {channelBreakdown.map((ch) => (
                                    <div
                                        key={ch.source}
                                        className="flex items-center justify-between text-xs py-1.5 border-b border-slate-100 last:border-0"
                                    >
                                        <div className="min-w-0 pr-2">
                                            <span className="font-bold text-slate-800 block truncate">
                                                {ch.label}
                                            </span>
                                            <span className="text-[10.5px] text-slate-400">
                                                {ch.leads_count} leads • {ch.won_count} WON ({ch.conversion_rate}%)
                                            </span>
                                        </div>
                                        <span className="font-mono font-bold text-emerald-700 shrink-0">
                                            {ch.formatted_revenue}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                {/* 6. Perbandingan Side-by-Side Antar Unit Bisnis (Toko) */}
                {buComparison.length > 0 && (
                    <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                        <div className="p-4 border-b border-slate-100 flex items-center justify-between flex-wrap gap-2">
                            <div className="flex items-center gap-2">
                                <span className="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                    <Store className="w-4 h-4" />
                                </span>
                                <div>
                                    <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                        Perbandingan Performa Antar Unit Bisnis ({periodLabels[selectedPeriod]})
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Komparasi langsung volume chat, kecepatan respon, rasio closing & omset lintas toko
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr className="bg-slate-50/80 border-b border-slate-100 text-slate-400 uppercase tracking-wider text-[10.5px]">
                                        <th className="py-3 px-4 font-bold">Unit Bisnis / Toko</th>
                                        <th className="py-3 px-3 font-bold text-center">Total Chat</th>
                                        <th className="py-3 px-3 font-bold text-center">Leads</th>
                                        <th className="py-3 px-3 font-bold text-center">WON</th>
                                        <th className="py-3 px-3 font-bold text-center">Closing Rate</th>
                                        <th className="py-3 px-3 font-bold text-center">Rata-rata FRT</th>
                                        <th className="py-3 px-4 font-bold text-right">Omset Closing</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {buComparison.map((bu) => (
                                        <tr key={String(bu.bu_id)} className="hover:bg-slate-50/60">
                                            <td className="py-3 px-4 font-bold text-slate-900">{bu.bu_name}</td>
                                            <td className="py-3 px-3 text-center font-semibold text-slate-700">{bu.chats_count}</td>
                                            <td className="py-3 px-3 text-center font-semibold text-slate-700">{bu.leads_count}</td>
                                            <td className="py-3 px-3 text-center font-bold text-emerald-600">{bu.won_count}</td>
                                            <td className="py-3 px-3 text-center">
                                                <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700">
                                                    {bu.conversion_rate}%
                                                </span>
                                            </td>
                                            <td className="py-3 px-3 text-center text-slate-600 font-semibold">
                                                {formatFrtLabel(bu.avg_frt_minutes)}
                                            </td>
                                            <td className="py-3 px-4 text-right font-black text-slate-900">
                                                {bu.formatted_revenue}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* 7. Top 10 Produk Paling Ditanyakan vs Closing (Product Demand Gap) */}
                <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                    <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <span className="p-1.5 rounded-lg bg-amber-50 text-amber-600">
                                <Package className="w-4 h-4" />
                            </span>
                            <div>
                                <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                    Top 10 Produk Paling Ditanyakan vs Closing (Demand Gap)
                                </h3>
                                <p className="text-[11px] text-slate-500">
                                    Identifikasi produk laris ditanya tetapi gagal closing atau stok kosong (peluang restock & evaluasi harga)
                                </p>
                            </div>
                        </div>
                    </div>

                    {productDemand.length === 0 ? (
                        <div className="p-8 text-center text-xs text-slate-400">
                            Belum ada produk yang disematkan dalam percakapan pada periode ini.
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr className="bg-slate-50/80 border-b border-slate-100 text-slate-400 uppercase tracking-wider text-[10.5px]">
                                        <th className="py-3 px-4 font-bold">Produk & Unit Bisnis</th>
                                        <th className="py-3 px-3 font-bold text-center">Stok Live</th>
                                        <th className="py-3 px-3 font-bold text-center">Ditanyakan</th>
                                        <th className="py-3 px-3 font-bold text-center">WON / LOST</th>
                                        <th className="py-3 px-3 font-bold text-center">Konversi</th>
                                        <th className="py-3 px-4 font-bold text-right">Omset / Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {productDemand.map((prod) => (
                                        <tr key={prod.product_id} className="hover:bg-slate-50/60">
                                            <td className="py-3 px-4 max-w-xs">
                                                <div className="font-bold text-slate-900 truncate">{prod.name}</div>
                                                <div className="text-[10.5px] text-slate-400 flex items-center gap-1.5 mt-0.5">
                                                    <span>{prod.business_unit}</span>
                                                    <span>•</span>
                                                    <span className="font-mono">{prod.formatted_price}</span>
                                                </div>
                                                {prod.top_lost_reason && (
                                                    <div className="text-[10px] text-rose-600 font-medium mt-0.5">
                                                        Alasan batal terbanyak: {prod.top_lost_reason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 px-3 text-center">
                                                <span
                                                    className={`px-2 py-0.5 rounded-full text-[10.5px] font-bold border ${
                                                        prod.current_stock > 0
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : 'bg-rose-50 text-rose-700 border-rose-200'
                                                    }`}
                                                >
                                                    {prod.current_stock > 0 ? `${prod.current_stock} unit` : 'Habis'}
                                                </span>
                                            </td>
                                            <td className="py-3 px-3 text-center font-bold text-slate-800">
                                                {prod.inquiry_count} chat
                                            </td>
                                            <td className="py-3 px-3 text-center">
                                                <span className="font-bold text-emerald-600">{prod.won_count}</span>
                                                <span className="text-slate-400"> / </span>
                                                <span className="font-semibold text-rose-600">{prod.lost_count}</span>
                                            </td>
                                            <td className="py-3 px-3 text-center">
                                                <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700">
                                                    {prod.conversion_rate}%
                                                </span>
                                            </td>
                                            <td className="py-3 px-4 text-right">
                                                <div className="font-black text-slate-900">{prod.formatted_revenue}</div>
                                                {prod.is_missed_opportunity && (
                                                    <span className="inline-flex items-center gap-1 text-[10px] font-bold text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded mt-0.5">
                                                        <AlertTriangle className="w-3 h-3" />
                                                        Peluang Terlewat
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>

                {/* 8. Heatmap Jam Sibuk (00-23) & Hari Ramai */}
                {Array.isArray(peakHours?.hourly) && peakHours.hourly.length > 0 && (
                    <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-5 space-y-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <Flame className="w-4 h-4 text-orange-500" />
                                    <span>Distribusi Jam Sibuk & Hari Ramai Chat Masuk</span>
                                </h3>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Jam tersibuk: <strong className="text-slate-800">{peakHours.peak_hour_label}</strong>
                                    {' '}• Hari tersibuk: <strong className="text-slate-800">{peakHours.peak_day_label}</strong>
                                    {' '}• Chat di luar jam kerja ({peakHours.operational_hours_label}):{' '}
                                    <strong className="text-amber-700">
                                        {peakHours.off_hours_messages || 0} pesan ({peakHours.off_hours_percent || 0}%)
                                    </strong>
                                </p>
                            </div>
                            <div className="flex items-center gap-3 text-[11px] text-slate-500 shrink-0">
                                <span className="inline-flex items-center gap-1">
                                    <span className="w-2.5 h-2.5 rounded-sm bg-indigo-500" />
                                    Jam Kerja
                                </span>
                                <span className="inline-flex items-center gap-1">
                                    <span className="w-2.5 h-2.5 rounded-sm bg-amber-400" />
                                    Luar Jam Kerja
                                </span>
                            </div>
                        </div>

                        {/* Bar Chart 24 Jam */}
                        <div className="pt-2 overflow-x-auto">
                            <div className="flex items-end gap-1 h-36 min-w-[560px]">
                                {peakHours.hourly.map((h) => {
                                    const maxVal = peakHours.max_hour_count || 1;
                                    const heightPct = h.messages_count > 0 ? Math.max(10, Math.round((h.messages_count / maxVal) * 100)) : 4;
                                    return (
                                        <div
                                            key={h.hour}
                                            className="flex-1 min-w-0 flex flex-col items-center justify-end h-full group"
                                            title={`${h.label}: ${h.messages_count} pesan masuk (${h.is_off_hours ? 'Luar jam kerja' : 'Jam kerja'})`}
                                        >
                                            <div className="text-[9px] font-bold text-slate-500 opacity-0 group-hover:opacity-100 transition-opacity mb-0.5">
                                                {h.messages_count}
                                            </div>
                                            <div
                                                className={`w-full rounded-t-md transition-all ${
                                                    h.messages_count === 0
                                                        ? 'bg-slate-100'
                                                        : h.is_off_hours
                                                        ? 'bg-amber-400 hover:bg-amber-500'
                                                        : 'bg-indigo-500 hover:bg-indigo-600'
                                                }`}
                                                style={{ height: `${heightPct}%` }}
                                            />
                                            <span className="text-[9px] font-mono text-slate-400 mt-1">
                                                {String(h.hour).padStart(2, '0')}
                                            </span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Ringkasan Hari (Senin - Minggu) */}
                        {Array.isArray(peakHours.daily) && (
                            <div className="grid grid-cols-7 gap-2 pt-2 border-t border-slate-100">
                                {peakHours.daily.map((d) => (
                                    <div
                                        key={d.day_iso}
                                        className="p-2 rounded-xl bg-slate-50 border border-slate-200/70 text-center"
                                    >
                                        <div className="text-[10.5px] font-bold text-slate-500">{d.label}</div>
                                        <div className="text-sm font-black text-slate-900 mt-0.5">
                                            {d.messages_count}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* 9. Fase 2: Jangkauan & Marketing ROI (Sumber Trafik UTM, Top Campaign Iklan & Perangkat) */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
                    {/* Tabel Performa per Sumber Trafik UTM (2 Kolom) */}
                    <div className="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
                        <div className="p-4 border-b border-slate-100 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <span className="p-1.5 rounded-lg bg-indigo-50 text-indigo-600">
                                    <Megaphone className="w-4 h-4" />
                                </span>
                                <div>
                                    <h3 className="text-sm font-extrabold text-slate-900 tracking-tight">
                                        Jangkauan & ROI per Sumber Trafik (UTM / Channel)
                                    </h3>
                                    <p className="text-[11px] text-slate-500">
                                        Ukur efektivitas iklan TikTok, Instagram, Google, QR Store, & Direct hingga nilai closing
                                    </p>
                                </div>
                            </div>
                        </div>

                        {!attributionMetrics?.utm_sources || attributionMetrics.utm_sources.length === 0 ? (
                            <div className="p-8 text-center text-xs text-slate-400">
                                Belum ada data atribusi trafik pada periode ini.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr className="bg-slate-50/80 border-b border-slate-100 text-slate-400 uppercase tracking-wider text-[10.5px]">
                                            <th className="py-3 px-4 font-bold">Sumber Trafik</th>
                                            <th className="py-3 px-3 font-bold text-center">Chat</th>
                                            <th className="py-3 px-3 font-bold text-center">Leads</th>
                                            <th className="py-3 px-3 font-bold text-center">WON</th>
                                            <th className="py-3 px-3 font-bold text-center">Closing Rate</th>
                                            <th className="py-3 px-4 font-bold text-right">Total Omset</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {attributionMetrics.utm_sources.map((src) => (
                                            <tr key={src.source_key} className="hover:bg-slate-50/60">
                                                <td className="py-3 px-4">
                                                    <div className="font-bold text-slate-900">{src.label}</div>
                                                    <div className="text-[10px] font-mono text-slate-400">
                                                        {src.source_key}
                                                    </div>
                                                </td>
                                                <td className="py-3 px-3 text-center font-semibold text-slate-700">
                                                    {src.chats_count}
                                                </td>
                                                <td className="py-3 px-3 text-center font-semibold text-slate-700">
                                                    {src.leads_count}
                                                </td>
                                                <td className="py-3 px-3 text-center font-bold text-emerald-600">
                                                    {src.won_count}
                                                </td>
                                                <td className="py-3 px-3 text-center">
                                                    <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700">
                                                        {src.conversion_rate}%
                                                    </span>
                                                </td>
                                                <td className="py-3 px-4 text-right font-black text-slate-900">
                                                    {src.formatted_revenue}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    {/* Top Campaign & Breakdown Perangkat (1 Kolom) */}
                    <div className="space-y-5">
                        {/* Top Campaign Iklan */}
                        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                            <div className="border-b border-slate-100 pb-2.5">
                                <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <TrendingUp className="w-4 h-4 text-emerald-600" />
                                    <span>Top Campaign Iklan (UTM)</span>
                                </h3>
                                <p className="text-[11px] text-slate-500 mt-0.5">
                                    Otomatis tertangkap dari parameter <code className="text-[10px] bg-slate-100 px-1 rounded">?utm_campaign=</code>
                                </p>
                            </div>

                            {!attributionMetrics?.campaigns || attributionMetrics.campaigns.length === 0 ? (
                                <p className="text-xs text-slate-400 py-4 text-center">
                                    Belum ada trafik dengan parameter <span className="font-mono">utm_campaign</span> pada periode ini.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    {attributionMetrics.campaigns.map((camp, idx) => (
                                        <div
                                            key={idx}
                                            className="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="font-bold text-slate-900 truncate">
                                                    {camp.campaign}
                                                </div>
                                                <div className="text-[10.5px] text-slate-500">
                                                    {camp.utm_source} • {camp.leads_count} leads • {camp.won_count} WON ({camp.conversion_rate}%)
                                                </div>
                                            </div>
                                            <span className="font-mono font-bold text-emerald-700 shrink-0">
                                                {camp.formatted_revenue}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Breakdown Perangkat */}
                        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-2xs p-4 space-y-3">
                            <div className="border-b border-slate-100 pb-2.5">
                                <h3 className="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                                    <Smartphone className="w-4 h-4 text-indigo-600" />
                                    <span>Perangkat Pengunjung</span>
                                </h3>
                            </div>

                            {!attributionMetrics?.devices || attributionMetrics.devices.length === 0 ? (
                                <p className="text-xs text-slate-400 py-3 text-center">Belum ada data perangkat.</p>
                            ) : (
                                <div className="space-y-2.5">
                                    {attributionMetrics.devices.map((dev) => (
                                        <div key={dev.device_key} className="space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="font-bold text-slate-800">{dev.label}</span>
                                                <span className="text-slate-500 font-semibold">
                                                    {dev.chats_count} ({dev.share_percent}%) • {dev.won_count} WON
                                                </span>
                                            </div>
                                            <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                                <div
                                                    className="h-full bg-indigo-500 rounded-full"
                                                    style={{ width: `${Math.max(6, dev.share_percent)}%` }}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </EcommerceLayout>
    );
}
