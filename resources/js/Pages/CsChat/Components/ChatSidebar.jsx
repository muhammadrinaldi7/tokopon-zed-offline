import React, { useState, useEffect, useMemo } from 'react';
import { router } from '@inertiajs/react';
import { Search, X, Loader2, Store, Tag, Clock, ArrowUpDown, Trash2 } from 'lucide-react';

const formatWaitLabel = (minutes) => {
    if (minutes < 1) return '<1m';
    if (minutes < 60) return `${minutes}m`;
    const h = Math.floor(minutes / 60);
    if (h < 24) return `${h}j`;
    const d = Math.floor(h / 24);
    return `${d}h`;
};

export default function ChatSidebar({
    conversations = [],
    activeId,
    businessUnits = [],
    pipelineStages = [],
    queueCounts = {},
    filters = {},
    onSelectChat,
    canClearChat = false,
    onOpenBulkClear,
}) {
    const [searchTerm, setSearchTerm] = useState(filters?.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const [sortByWait, setSortByWait] = useState(false);
    const [nowMs, setNowMs] = useState(() => Date.now());

    // Update live timer tunggu SLA setiap 30 detik
    useEffect(() => {
        const iv = setInterval(() => setNowMs(Date.now()), 30000);
        return () => clearInterval(iv);
    }, []);

    const getLiveWaitMinutes = (conv) => {
        if (!conv.awaitingReply) return 0;
        if (conv.waitingSinceIso) {
            const parsed = Date.parse(conv.waitingSinceIso);
            if (!Number.isNaN(parsed)) {
                return Math.max(0, Math.floor((nowMs - parsed) / 60000));
            }
        }
        return Number(conv.waitingMinutes || 0);
    };

    const sortedConversations = useMemo(() => {
        if (!sortByWait) return conversations;
        return [...conversations].sort((a, b) => {
            const aWaiting = a.awaitingReply && a.stageType !== 'won' && a.stageType !== 'lost';
            const bWaiting = b.awaitingReply && b.stageType !== 'won' && b.stageType !== 'lost';
            if (aWaiting !== bWaiting) return aWaiting ? -1 : 1;
            if (aWaiting && bWaiting) {
                return getLiveWaitMinutes(b) - getLiveWaitMinutes(a);
            }
            return 0;
        });
    }, [conversations, sortByWait, nowMs]);

    const awaitingCount = useMemo(
        () =>
            conversations.filter(
                (c) => c.awaitingReply && c.stageType !== 'won' && c.stageType !== 'lost'
            ).length,
        [conversations]
    );

    const activeTab = ['all', 'my_chats', 'unassigned'].includes(filters?.tab)
        ? filters.tab
        : 'all';
    const activeBu = filters?.bu || '';
    const activeStage = filters?.stage || '';

    // Debounce search update ke server
    useEffect(() => {
        const timer = setTimeout(() => {
            if (searchTerm !== (filters?.search || '')) {
                setIsSearching(true);
                router.get(
                    '/crm/chat',
                    {
                        ...filters,
                        search: searchTerm,
                        active: activeId,
                    },
                    {
                        preserveState: true,
                        preserveScroll: true,
                        onFinish: () => setIsSearching(false),
                    }
                );
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [searchTerm]);

    const applyFilter = (patch) => {
        router.get(
            '/crm/chat',
            { ...filters, ...patch, active: activeId },
            { preserveState: true, preserveScroll: true }
        );
    };

    const clearSearch = () => {
        setSearchTerm('');
        applyFilter({ search: '' });
    };

    const queueTabs = [
        { key: 'all', label: 'Semua', count: queueCounts?.all },
        { key: 'my_chats', label: 'Saya', count: queueCounts?.my_chats },
        { key: 'unassigned', label: 'Bebas', count: queueCounts?.unassigned },
    ];

    const getStageDotClass = (conv) => {
        if (conv.stageType === 'won' || conv.closingStatus === 'deal') return 'bg-emerald-500';
        if (conv.stageType === 'lost' || conv.closingStatus === 'lost') return 'bg-rose-500';
        if (conv.stageColor === 'amber' || conv.closingStatus === 'follow_up') return 'bg-amber-500';
        if (conv.stageColor === 'violet') return 'bg-violet-500';
        if (conv.stageColor === 'sky') return 'bg-sky-500';
        return 'bg-indigo-500';
    };

    const getStageTextClass = (conv) => {
        if (conv.stageType === 'won' || conv.closingStatus === 'deal') return 'text-emerald-700';
        if (conv.stageType === 'lost' || conv.closingStatus === 'lost') return 'text-rose-600';
        if (conv.stageColor === 'amber' || conv.closingStatus === 'follow_up') return 'text-amber-700';
        return 'text-slate-600';
    };

    const getStageLabel = (conv) => {
        if (conv.stageName) return conv.stageName;
        if (conv.closingStatus === 'deal') return 'Deal';
        if (conv.closingStatus === 'follow_up') return 'Follow Up';
        if (conv.closingStatus === 'lost') return 'Batal';
        return 'Aktif';
    };

    return (
        <aside className="w-full bg-white flex flex-col shrink-0 h-full overflow-hidden">
            {/* Header Filter Area: Search + 3 Segmented Queue Tabs + 2 Compact Dropdowns (Zero Horizontal Scroll) */}
            <div className="p-3 border-b border-slate-200/80 bg-white space-y-2 shrink-0">
                {/* Search Input + Bulk Clear Button (Permission-Gated) */}
                <div className="flex items-center gap-1.5">
                    <div className="relative flex-1 min-w-0">
                        <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="text"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Cari nama, no HP, produk..."
                            className="w-full pl-8 pr-7 py-1.5 bg-slate-100/90 border border-transparent rounded-lg text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500/30 transition-all outline-none"
                        />
                        {isSearching ? (
                            <Loader2 className="w-3.5 h-3.5 text-indigo-500 animate-spin absolute right-2.5 top-1/2 -translate-y-1/2" />
                        ) : (
                            searchTerm && (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    className="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-0.5 cursor-pointer"
                                    title="Hapus pencarian"
                                >
                                    <X className="w-3.5 h-3.5" />
                                </button>
                            )
                        )}
                    </div>
                    {canClearChat && (
                        <button
                            type="button"
                            onClick={onOpenBulkClear}
                            className="p-1.5 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 transition-colors shrink-0 cursor-pointer"
                            title="Bersihkan Chat (Bulk)"
                        >
                            <Trash2 className="w-3.5 h-3.5" />
                        </button>
                    )}
                </div>

                {/* Segmented Queue Tabs (Pas 1 baris, 0 scrollbar) */}
                <div className="grid grid-cols-3 p-0.5 bg-slate-100 rounded-lg border border-slate-200/60">
                    {queueTabs.map((tab) => {
                        const isActive = activeTab === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => applyFilter({ tab: tab.key })}
                                className={`py-1 px-1.5 rounded-md text-[11px] font-semibold transition-all flex items-center justify-center gap-1 cursor-pointer ${
                                    isActive
                                        ? 'bg-white text-slate-900 shadow-2xs'
                                        : 'text-slate-500 hover:text-slate-800'
                                }`}
                            >
                                <span>{tab.label}</span>
                                {typeof tab.count === 'number' && (
                                    <span
                                        className={`text-[10px] px-1 rounded-full leading-tight ${
                                            isActive
                                                ? tab.key === 'unassigned' && tab.count > 0
                                                    ? 'bg-amber-100 text-amber-800 font-bold'
                                                    : 'bg-indigo-50 text-indigo-700 font-bold'
                                                : 'text-slate-400'
                                        }`}
                                    >
                                        {tab.count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* 2 Compact Filter Dropdowns: Toko + Tahap Pipeline */}
                <div className="grid grid-cols-2 gap-1.5">
                    <div className="relative flex items-center">
                        <Store className="w-3 h-3 text-slate-400 absolute left-2 pointer-events-none" />
                        <select
                            value={activeBu}
                            onChange={(e) => applyFilter({ bu: e.target.value })}
                            title="Filter berdasarkan Unit Usaha / Toko"
                            className="w-full pl-6 pr-2 py-1 text-[11px] font-medium bg-slate-50 hover:bg-slate-100 border border-slate-200/80 rounded-lg outline-none focus:border-indigo-400 cursor-pointer text-slate-700 truncate"
                        >
                            <option value="">Semua Toko</option>
                            <option value="unassigned">Umum</option>
                            {businessUnits?.map((bu) => (
                                <option key={bu.id} value={bu.id}>
                                    {bu.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="relative flex items-center">
                        <Tag className="w-3 h-3 text-slate-400 absolute left-2 pointer-events-none" />
                        <select
                            value={activeStage}
                            onChange={(e) => applyFilter({ stage: e.target.value })}
                            title="Filter berdasarkan Tahap Kualifikasi CRM"
                            className="w-full pl-6 pr-2 py-1 text-[11px] font-medium bg-slate-50 hover:bg-slate-100 border border-slate-200/80 rounded-lg outline-none focus:border-indigo-400 cursor-pointer text-slate-700 truncate"
                        >
                            <option value="">Semua Tahap</option>
                            {pipelineStages?.map((st) => (
                                <option key={st.id} value={st.id}>
                                    {st.name}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {/* SLA Priority Sort Toggle (Ringkas) */}
                {awaitingCount > 0 && (
                    <div className="flex items-center justify-between pt-0.5 text-[10.5px]">
                        <span className="text-slate-500 flex items-center gap-1">
                            <Clock className="w-3 h-3 text-amber-500" />
                            <span>
                                <strong className="text-slate-700">{awaitingCount}</strong> menunggu balasan
                            </span>
                        </span>
                        <button
                            type="button"
                            onClick={() => setSortByWait((prev) => !prev)}
                            className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md font-semibold transition-colors cursor-pointer ${
                                sortByWait
                                    ? 'bg-amber-100 text-amber-800'
                                    : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'
                            }`}
                            title="Urutkan pelanggan yang paling lama menunggu balasan di paling atas"
                        >
                            <ArrowUpDown className="w-2.5 h-2.5" />
                            <span>{sortByWait ? 'Prioritas SLA' : 'Terbaru'}</span>
                        </button>
                    </div>
                )}
            </div>

            {/* Daftar Percakapan (Kartu 3 Baris Rapi & Mudah Di-scan) */}
            <div className="flex-1 overflow-y-auto divide-y divide-slate-100">
                {sortedConversations.length === 0 ? (
                    <div className="p-8 text-center text-slate-400 text-xs">
                        <p className="font-semibold text-slate-500">Tidak ada percakapan.</p>
                        <p className="text-[11px] mt-1">
                            Coba ubah filter antrean, toko, atau kata kunci.
                        </p>
                    </div>
                ) : (
                    sortedConversations.map((conv) => {
                        const isSelected = parseInt(activeId) === parseInt(conv.id);
                        const unread = conv.unreadCount || 0;
                        const isClosedStage = conv.stageType === 'won' || conv.stageType === 'lost';
                        const showWaitTimer = Boolean(conv.awaitingReply) && !isClosedStage;
                        const waitMinutes = showWaitTimer ? getLiveWaitMinutes(conv) : 0;
                        const displayName =
                            typeof conv.userName === 'object' && conv.userName !== null
                                ? conv.userName.name || 'Pelanggan'
                                : conv.userName || 'Pelanggan';
                        const initial = (
                            typeof conv.userInitial === 'string' && conv.userInitial.length > 0
                                ? conv.userInitial
                                : displayName.charAt(0) || 'P'
                        ).toUpperCase();

                        return (
                            <div
                                key={conv.id}
                                onClick={() => onSelectChat(conv.id)}
                                className={`px-3 py-2.5 cursor-pointer transition-colors relative border-l-[3px] ${
                                    isSelected
                                        ? 'bg-indigo-50/50 border-indigo-600'
                                        : 'hover:bg-slate-50 border-transparent'
                                }`}
                            >
                                <div className="flex items-start gap-2.5">
                                    {/* Avatar */}
                                    <div
                                        className={`w-9 h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0 mt-0.5 ${
                                            conv.isGuest
                                                ? 'bg-amber-100/90 text-amber-800'
                                                : 'bg-indigo-100 text-indigo-700'
                                        }`}
                                    >
                                        {initial}
                                    </div>

                                    <div className="flex-1 min-w-0">
                                        {/* Baris 1: Nama + Guest tag kecil + Jam */}
                                        <div className="flex items-center justify-between gap-1.5">
                                            <div className="flex items-center gap-1.5 min-w-0">
                                                <span
                                                    className={`text-[12.5px] truncate ${
                                                        unread > 0 || isSelected
                                                            ? 'font-bold text-slate-900'
                                                            : 'font-semibold text-slate-800'
                                                    }`}
                                                >
                                                    {displayName}
                                                </span>
                                                {conv.isGuest && (
                                                    <span className="text-[9.5px] text-slate-500 bg-slate-100 px-1 py-0.2 rounded font-medium shrink-0">
                                                        Guest
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-1.5 shrink-0">
                                                {showWaitTimer && (
                                                    <span
                                                        className={`inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded text-[9.5px] font-bold ${
                                                            waitMinutes >= 15
                                                                ? 'bg-rose-100 text-rose-700'
                                                                : waitMinutes >= 5
                                                                ? 'bg-amber-100 text-amber-800'
                                                                : 'bg-slate-100 text-slate-500'
                                                        }`}
                                                        title={`Menunggu balasan CS selama ${waitMinutes} menit`}
                                                    >
                                                        <Clock className="w-2.5 h-2.5" />
                                                        {formatWaitLabel(waitMinutes)}
                                                    </span>
                                                )}
                                                <span
                                                    className={`text-[10px] font-mono ${
                                                        unread > 0
                                                            ? 'text-indigo-600 font-bold'
                                                            : 'text-slate-400'
                                                    }`}
                                                >
                                                    {conv.lastTime || conv.lastMessageTime || ''}
                                                </span>
                                            </div>
                                        </div>

                                        {/* Baris 2: Preview Pesan + Unread Badge */}
                                        <div className="flex items-center justify-between gap-2 mt-0.5">
                                            <p
                                                className={`text-[11.5px] truncate ${
                                                    unread > 0
                                                        ? 'text-slate-800 font-medium'
                                                        : 'text-slate-500'
                                                }`}
                                            >
                                                {conv.lastMessage || 'Belum ada pesan'}
                                            </p>
                                            {unread > 0 && (
                                                <span className="bg-indigo-600 text-white text-[10px] font-bold px-1.5 py-0.2 rounded-full shrink-0 min-w-[18px] text-center leading-4">
                                                    {unread}
                                                </span>
                                            )}
                                        </div>

                                        {/* Baris 3: Indikator Mikro (Tahap • Handle CS | Toko) — Tanpa Clutter Kotak/Emoji */}
                                        <div className="flex items-center justify-between gap-2 mt-1.5 text-[10.5px]">
                                            <div className="flex items-center gap-2 min-w-0 truncate">
                                                <span
                                                    className={`inline-flex items-center gap-1 font-medium truncate ${getStageTextClass(
                                                        conv
                                                    )}`}
                                                >
                                                    <span
                                                        className={`w-1.5 h-1.5 rounded-full shrink-0 ${getStageDotClass(
                                                            conv
                                                        )}`}
                                                    />
                                                    <span className="truncate">
                                                        {getStageLabel(conv)}
                                                    </span>
                                                </span>

                                                <span className="text-slate-300">•</span>

                                                {conv.assignedToName ? (
                                                    <span
                                                        className={`truncate ${
                                                            conv.isAssignedToMe
                                                                ? 'text-indigo-600 font-semibold'
                                                                : 'text-slate-500'
                                                        }`}
                                                    >
                                                        {conv.isAssignedToMe
                                                            ? 'Saya'
                                                            : conv.assignedToName}
                                                    </span>
                                                ) : (
                                                    <span className="text-amber-600 font-medium shrink-0">
                                                        Bebas
                                                    </span>
                                                )}
                                            </div>

                                            <span className="text-[10px] text-slate-400 font-medium shrink-0 truncate max-w-[72px]">
                                                {conv.businessUnitName || 'Umum'}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        );
                    })
                )}
            </div>
        </aside>
    );
}
