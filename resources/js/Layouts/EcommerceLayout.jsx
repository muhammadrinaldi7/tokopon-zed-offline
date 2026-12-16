import React, { useState, useEffect, useRef, useMemo } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    MessageSquare,
    Kanban,
    TrendingUp,
    ArrowLeft,
    Volume2,
    VolumeX,
    Bell,
    CheckCircle2,
    AlertCircle,
    Info,
    Store,
    Menu,
    X,
    Search,
    ExternalLink,
    Power,
    User,
} from 'lucide-react';
import {
    findCategoryByUrl,
    getAccessibleCategories,
    userCanAccessModule,
} from '@/Config/crmModules';

function HomeIconSvg({ className = 'w-4 h-4' }) {
    return (
        <svg viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
            <path d="M3 10.5L12 3l9 7.5" />
            <path d="M5 9.5V20a1 1 0 0 0 1 1h4.5v-5.5a1 1 0 0 1 1-1h1a1 1 0 0 1 1 1V21H18a1 1 0 0 0 1-1V9.5" />
        </svg>
    );
}

function GridLauncherSvg({ className = 'w-4 h-4' }) {
    return (
        <svg viewBox="0 0 24 24" className={className} fill="currentColor">
            <rect x="3" y="3" width="4.5" height="4.5" rx="1.2" />
            <rect x="9.75" y="3" width="4.5" height="4.5" rx="1.2" />
            <rect x="16.5" y="3" width="4.5" height="4.5" rx="1.2" />
            <rect x="3" y="9.75" width="4.5" height="4.5" rx="1.2" />
            <rect x="9.75" y="9.75" width="4.5" height="4.5" rx="1.2" />
            <rect x="16.5" y="9.75" width="4.5" height="4.5" rx="1.2" />
            <rect x="3" y="16.5" width="4.5" height="4.5" rx="1.2" />
            <rect x="9.75" y="16.5" width="4.5" height="4.5" rx="1.2" />
            <rect x="16.5" y="16.5" width="4.5" height="4.5" rx="1.2" />
        </svg>
    );
}

export default function EcommerceLayout({ children, title = 'E-Commerce & CRM Suite' }) {
    const page = usePage();
    const { auth, businessUnits, flash } = page.props || {};
    const user = auth?.user || null;
    const rawUrl = page.url || (typeof window !== 'undefined' ? window.location.pathname : '/');
    const cleanUrl = String(rawUrl).split('?')[0] || '/';
    const isHubPage = cleanUrl === '/' || cleanUrl === '';
    const isChatPage = cleanUrl.startsWith('/crm/chat');

    const [soundEnabled, setSoundEnabled] = useState(true);
    const [toast, setToast] = useState(null);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [isLauncherOpen, setIsLauncherOpen] = useState(false);
    const [isAccountOpen, setIsAccountOpen] = useState(false);
    const [launcherSearch, setLauncherSearch] = useState('');
    const [unreadAlertCount, setUnreadAlertCount] = useState(0);

    const canChat = useMemo(() => {
        if (!user) return false;
        const roles = Array.isArray(user.roles) ? user.roles : [];
        const perms = Array.isArray(user.permissions) ? user.permissions : [];
        return roles.includes('superadmin') || perms.includes('access-cs-chat');
    }, [user]);

    const accessibleCategories = useMemo(() => getAccessibleCategories(user), [user]);

    const { category: activeCategory, item: activeModule } = useMemo(
        () => findCategoryByUrl(cleanUrl),
        [cleanUrl]
    );

    const launcherFilteredCategories = useMemo(() => {
        const q = launcherSearch.trim().toLowerCase();
        if (!q) return accessibleCategories;
        return accessibleCategories
            .map((cat) => ({
                ...cat,
                items: cat.items.filter(
                    (item) =>
                        item.label.toLowerCase().includes(q) ||
                        (item.description && item.description.toLowerCase().includes(q)) ||
                        cat.title.toLowerCase().includes(q)
                ),
            }))
            .filter((cat) => cat.items.length > 0);
    }, [accessibleCategories, launcherSearch]);

    const coreRailItems = useMemo(() => {
        const defs = [
            {
                id: 'chat',
                label: 'Live Chat CS',
                href: '/crm/chat',
                icon: MessageSquare,
                badge: 'LIVE',
                permissions: ['access-cs-chat'],
            },
            {
                id: 'pipeline',
                label: 'Sales Pipeline',
                href: '/crm/pipeline',
                icon: Kanban,
                permissions: ['view-crm-pipeline', 'access-cs-chat'],
            },
            {
                id: 'analytics',
                label: 'Analitik Closing',
                href: '/crm/analytics',
                icon: TrendingUp,
                permissions: ['access-cs-chat'],
            },
        ];
        return defs.filter((item) => userCanAccessModule(user, item));
    }, [user]);

    const showContextModuleIcon =
        activeModule && !['chat', 'pipeline', 'analytics'].includes(activeModule.id);

    // Tutup overlay & reset counter unread saat pindah ke halaman chat
    useEffect(() => {
        setMobileOpen(false);
        setIsLauncherOpen(false);
        setIsAccountOpen(false);
        if (cleanUrl.startsWith('/crm/chat')) {
            setUnreadAlertCount(0);
        }
    }, [cleanUrl]);

    // Keyboard shortcuts: Ctrl+K / Cmd+K untuk App Launcher, Escape untuk menutup popover
    useEffect(() => {
        const handleKeyDown = (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setIsLauncherOpen((prev) => !prev);
                setIsAccountOpen(false);
            } else if (e.key === 'Escape') {
                setIsLauncherOpen(false);
                setIsAccountOpen(false);
                setMobileOpen(false);
            }
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    useEffect(() => {
        if (isLauncherOpen) {
            const t = setTimeout(() => {
                document.getElementById('crm-launcher-search')?.focus();
            }, 40);
            return () => clearTimeout(t);
        }
        setLauncherSearch('');
    }, [isLauncherOpen]);

    // State Izin Desktop Notification Browser & Audio Context
    const [desktopNotifStatus, setDesktopNotifStatus] = useState('default');
    const sharedAudioCtxRef = useRef(null);
    const titleFlashingTimerRef = useRef(null);
    const seenMessageIdsRef = useRef(new Set());
    const lastPolledIdRef = useRef(0);
    const lastChimeTimeRef = useRef(0);

    const initAudioContext = () => {
        try {
            if (!sharedAudioCtxRef.current && typeof window !== 'undefined' && (window.AudioContext || window.webkitAudioContext)) {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                sharedAudioCtxRef.current = new AudioCtx();
            }
            if (sharedAudioCtxRef.current && sharedAudioCtxRef.current.state === 'suspended') {
                sharedAudioCtxRef.current.resume();
            }
        } catch (e) {
            console.warn('AudioContext init error:', e);
        }
        return sharedAudioCtxRef.current;
    };

    // Sintesis lonceng cadangan via Web Audio API jika audio tag diblokir browser
    const playSynthChime = () => {
        try {
            const ctx = initAudioContext();
            if (!ctx) return;
            const now = ctx.currentTime;

            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, now);
            gain1.gain.setValueAtTime(0.25, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.3);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.3);

            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880, now + 0.1);
            gain2.gain.setValueAtTime(0.3, now + 0.1);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.65);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.1);
            osc2.stop(now + 0.65);
        } catch (e) {
            console.warn('Fallback synthesizer warning:', e);
        }
    };

    // Mainkan audio lonceng saat ada pesan baru (debounce 600ms)
    const playChime = () => {
        if (!soundEnabled) return;
        const now = Date.now();
        if (now - lastChimeTimeRef.current < 600) {
            return;
        }
        lastChimeTimeRef.current = now;

        try {
            const audio = document.getElementById('global-chat-chime');
            if (audio) {
                audio.currentTime = 0;
                audio.volume = 0.9;
                const p = audio.play();
                if (p !== undefined) {
                    p.catch(() => playSynthChime());
                    return;
                }
            }
            playSynthChime();
        } catch (e) {
            playSynthChime();
        }
    };

    const triggerDesktopNotification = (sender, message, conversationId) => {
        if (typeof window === 'undefined' || !('Notification' in window) || Notification.permission !== 'granted') {
            return;
        }
        try {
            const notif = new Notification(`💬 ${sender || 'Pesan Baru'}`, {
                body: message || 'Membalas percakapan Anda...',
                icon: '/favicon.ico',
                tag: conversationId ? `tokopon-conv-${conversationId}` : 'tokopon-cs',
                renotify: true,
                requireInteraction: true,
            });

            notif.onclick = () => {
                window.focus();
                if (conversationId && typeof window !== 'undefined' && !window.location.pathname.startsWith('/crm/chat')) {
                    router.get('/crm/chat', { active: conversationId }, { preserveState: true, preserveScroll: true });
                }
                notif.close();
            };
        } catch (err) {
            console.warn('Desktop notification error:', err);
        }
    };

    const requestDesktopNotificationPermission = () => {
        playChime();
        if (!('Notification' in window)) {
            alert('Browser Anda tidak mendukung Web Notifications API.');
            return;
        }

        if (Notification.permission === 'default') {
            Notification.requestPermission().then((permission) => {
                setDesktopNotifStatus(permission);
                if (permission === 'granted') {
                    triggerDesktopNotification(
                        'Tokopon Live Chat CS',
                        'Notifikasi desktop aktif! Anda akan mendapatkan popup di Windows setiap ada pesan baru dari pelanggan.',
                        null
                    );
                }
            });
        } else if (Notification.permission === 'granted') {
            triggerDesktopNotification(
                'Tokopon Live Chat (Tes)',
                'Bunyi dan notifikasi desktop aktif! Popup ini akan muncul walau Anda membuka tab lain.',
                null
            );
        } else {
            alert('Izin notifikasi diblokir di browser. Silakan klik ikon setelan/gembok di sebelah URL bar dan ubah izin Notifikasi ke "Izinkan / Allow".');
        }
    };

    const originalTitle = `${title} - Tokopon CRM`;
    const startFlashingTitle = (sender) => {
        if (typeof document === 'undefined' || !document.hidden) return;
        let isAlert = true;
        if (titleFlashingTimerRef.current) clearInterval(titleFlashingTimerRef.current);
        titleFlashingTimerRef.current = setInterval(() => {
            document.title = isAlert ? `🔔 (1) Pesan Baru: ${sender || 'Pelanggan'}!` : originalTitle;
            isAlert = !isAlert;
        }, 1000);
    };

    const stopFlashingTitle = () => {
        if (titleFlashingTimerRef.current) {
            clearInterval(titleFlashingTimerRef.current);
            titleFlashingTimerRef.current = null;
        }
        document.title = originalTitle;
    };

    useEffect(() => {
        if (typeof window !== 'undefined' && 'Notification' in window) {
            setDesktopNotifStatus(Notification.permission);
        } else {
            setDesktopNotifStatus('unsupported');
        }

        const unlockAllAudio = () => {
            const audio = document.getElementById('global-chat-chime');
            if (audio) {
                audio.muted = true;
                const p = audio.play();
                if (p !== undefined) {
                    p.then(() => {
                        audio.pause();
                        audio.currentTime = 0;
                        audio.muted = false;
                    }).catch(() => {});
                }
            }
            initAudioContext();
            document.removeEventListener('click', unlockAllAudio);
            document.removeEventListener('keydown', unlockAllAudio);
        };
        document.addEventListener('click', unlockAllAudio, { passive: true });
        document.addEventListener('keydown', unlockAllAudio, { passive: true });

        const handleFocus = () => stopFlashingTitle();
        const handleVisibilityChange = () => {
            if (!document.hidden) stopFlashingTitle();
        };

        window.addEventListener('focus', handleFocus);
        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            document.removeEventListener('click', unlockAllAudio);
            document.removeEventListener('keydown', unlockAllAudio);
            window.removeEventListener('focus', handleFocus);
            document.removeEventListener('visibilitychange', handleVisibilityChange);
            stopFlashingTitle();
        };
    }, [title]);

    const handleIncomingCustomerMessage = (payload) => {
        if (!payload) return;

        const msgId = payload.id;
        const convId = payload.conversationId || 0;
        const senderName =
            typeof payload.user === 'object' && payload.user !== null
                ? payload.user.name || 'Pelanggan'
                : payload.user || payload.sender || 'Pelanggan';
        const messageText = (payload.message || payload.text || 'Mengirim pesan baru...').trim();

        const dedupKeys = [];
        if (msgId) dedupKeys.push(`id-${msgId}`);
        if (convId && messageText) dedupKeys.push(`sig-${convId}-${messageText}`);

        if (dedupKeys.some((k) => seenMessageIdsRef.current.has(k))) {
            return;
        }

        dedupKeys.forEach((k) => seenMessageIdsRef.current.add(k));

        if (msgId && msgId > lastPolledIdRef.current) {
            lastPolledIdRef.current = msgId;
        }

        if (!isChatPage) {
            setUnreadAlertCount((prev) => prev + 1);
        }

        playChime();
        triggerDesktopNotification(senderName, messageText, convId);
        startFlashingTitle(senderName);

        setToast({
            type: 'info',
            title: `Pesan Baru: ${senderName}`,
            message: messageText,
        });

        if (typeof window !== 'undefined') {
            window.dispatchEvent(
                new CustomEvent('tokopon:incoming-message', {
                    detail: {
                        ...payload,
                        id: msgId,
                        conversationId: convId,
                        sender: senderName,
                        user: senderName,
                        message: messageText,
                        text: messageText,
                    },
                })
            );
        }
    };

    // Dengarkan WebSocket Reverb hanya untuk user yang punya akses CS Chat
    useEffect(() => {
        if (!canChat || !window.Echo) return;

        const channel = window.Echo.private('cs-chats');
        const handleMessage = (e) => {
            if (e.senderType === 'customer' || e.senderType === 'guest') {
                handleIncomingCustomerMessage(e);
            }
        };

        channel.listen('.message.sent', handleMessage);

        return () => {
            channel.stopListening('.message.sent', handleMessage);
        };
    }, [canChat, soundEnabled, desktopNotifStatus, isChatPage]);

    // Polling cadangan tiap 3.5 detik hanya untuk user dengan akses CS Chat
    useEffect(() => {
        if (!canChat) return;

        let isPolling = false;
        const pollInterval = setInterval(() => {
            if (isPolling) return;
            isPolling = true;

            const activeConvId = (typeof window !== 'undefined' && window.__tokoponActiveConvId) || 0;

            window.axios
                .get('/crm/chat/poll-messages', {
                    params: {
                        after_id: lastPolledIdRef.current,
                        active_conv_id: activeConvId,
                    },
                })
                .then((res) => {
                    if (res.data?.maxId) {
                        if (lastPolledIdRef.current === 0 || res.data.maxId > lastPolledIdRef.current) {
                            lastPolledIdRef.current = res.data.maxId;
                        }
                    }

                    if (res.data?.messages && Array.isArray(res.data.messages)) {
                        res.data.messages.forEach((msg) => {
                            handleIncomingCustomerMessage(msg);
                        });
                    }
                })
                .catch(() => {})
                .finally(() => {
                    isPolling = false;
                });
        }, 3500);

        return () => clearInterval(pollInterval);
    }, [canChat, soundEnabled, desktopNotifStatus, isChatPage]);

    useEffect(() => {
        if (flash?.success) {
            setToast({ type: 'success', title: 'Berhasil', message: flash.success });
        } else if (flash?.error) {
            setToast({ type: 'error', title: 'Peringatan', message: flash.error });
        } else if (flash?.info) {
            setToast({ type: 'info', title: 'Informasi', message: flash.info });
        }
    }, [flash]);

    useEffect(() => {
        if (toast) {
            const timer = setTimeout(() => setToast(null), 4000);
            return () => clearTimeout(timer);
        }
    }, [toast]);

    const handleLogout = () => {
        router.post('/logout');
    };

    const activeBU =
        businessUnits?.find((b) => b.id === user?.active_business_unit_id) || businessUnits?.[0];

    const primaryRole =
        Array.isArray(user?.roles) && user.roles.length > 0
            ? String(user.roles[0]).replaceAll('_', ' ')
            : 'Tim Online & CRM';

    return (
        <div className="flex h-screen bg-[#F8FAFC] overflow-hidden text-slate-800 font-sans antialiased selection:bg-indigo-500 selection:text-white">
            {/* Audio chime tag */}
            <audio id="global-chat-chime" preload="auto" src="/sounds/notification.mp3" className="hidden" />

            {/* Mobile Drawer Backdrop */}
            {mobileOpen && (
                <div
                    onClick={() => setMobileOpen(false)}
                    className="fixed inset-0 bg-slate-950/65 backdrop-blur-xs z-40 md:hidden animate-in fade-in duration-200"
                />
            )}

            {/* Mobile Slide-Over Menu (< md) */}
            <aside
                className={`md:hidden fixed inset-y-0 left-0 z-50 w-[285px] bg-[#0B0F19] text-slate-300 border-r border-slate-800 flex flex-col transition-transform duration-200 ease-out shadow-2xl ${
                    mobileOpen ? 'translate-x-0' : '-translate-x-full'
                }`}
            >
                <div className="h-14 px-4 border-b border-slate-800/80 flex items-center justify-between shrink-0">
                    <Link href="/" onClick={() => setMobileOpen(false)} className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-600 to-purple-500 flex items-center justify-center text-white">
                            <HomeIconSvg className="w-4 h-4" />
                        </div>
                        <div>
                            <div className="flex items-center gap-1.5">
                                <span className="font-extrabold text-white text-xs tracking-tight">TOKOPON</span>
                                <span className="text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                                    CRM
                                </span>
                            </div>
                            <span className="text-[10px] text-slate-400 block">Online Store Suite</span>
                        </div>
                    </Link>
                    <button
                        type="button"
                        onClick={() => setMobileOpen(false)}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto px-3 py-3 space-y-4">
                    <div>
                        <Link
                            href="/"
                            onClick={() => setMobileOpen(false)}
                            className={`flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-xs font-bold transition-all ${
                                isHubPage
                                    ? 'bg-indigo-600 text-white shadow-sm'
                                    : 'text-slate-300 hover:bg-slate-800/70'
                            }`}
                        >
                            <HomeIconSvg className="w-4 h-4 shrink-0" />
                            <span>Beranda Command Center</span>
                        </Link>
                    </div>

                    {accessibleCategories.map((cat) => (
                        <div key={cat.id} className="space-y-1">
                            <div className="px-2 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                {cat.title}
                            </div>
                            {cat.items.map((item) => {
                                const Icon = item.icon;
                                const itemPath = String(item.href).split('?')[0];
                                const active = cleanUrl === itemPath || (itemPath !== '/' && cleanUrl.startsWith(`${itemPath}/`));
                                const cls = `flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-all ${
                                    active
                                        ? 'bg-indigo-500/20 text-white font-semibold border-l-2 border-indigo-400'
                                        : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
                                }`;

                                return item.isInertia ? (
                                    <Link key={item.id} href={item.href} onClick={() => setMobileOpen(false)} className={cls}>
                                        <Icon className="w-4 h-4 shrink-0" />
                                        <span className="truncate flex-1">{item.label}</span>
                                        {item.badge && (
                                            <span className="text-[9px] font-bold px-1.5 py-0.5 rounded bg-indigo-500/25 text-indigo-300">
                                                {item.badge}
                                            </span>
                                        )}
                                    </Link>
                                ) : (
                                    <a key={item.id} href={item.href} className={cls}>
                                        <Icon className="w-4 h-4 shrink-0" />
                                        <span className="truncate flex-1">{item.label}</span>
                                        <ExternalLink className="w-3 h-3 text-slate-500 shrink-0" />
                                    </a>
                                );
                            })}
                        </div>
                    ))}
                </nav>

                <div className="p-3 border-t border-slate-800 bg-[#080C14] space-y-2.5 shrink-0">
                    <div className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-indigo-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
                            {user?.name ? user.name.charAt(0).toUpperCase() : 'C'}
                        </div>
                        <div className="min-w-0 flex-1">
                            <div className="text-xs font-semibold text-white truncate">{user?.name || 'Tim Online CRM'}</div>
                            <div className="text-[10px] text-slate-400 capitalize truncate">{primaryRole}</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={handleLogout}
                        className="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-rose-300 bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/20 transition-colors cursor-pointer"
                    >
                        <Power className="w-3.5 h-3.5" />
                        <span>Keluar Aplikasi</span>
                    </button>
                </div>
            </aside>

            {/* ═══════════════════════════════════════════════════════════════
                1. ULTRA-SLIM LEFT WORKSPACE RAIL (64px — Modern CRM Standard)
               ═══════════════════════════════════════════════════════════════ */}
            <aside className="hidden md:flex md:w-[64px] bg-[#0B0F19] text-slate-300 border-r border-slate-800/80 flex-col items-center justify-between py-3 shrink-0 z-40 select-none">
                {/* Top: Brand Mark + Core CRM Shortcuts */}
                <div className="flex flex-col items-center gap-2 w-full px-2">
                    {/* Brand Logo */}
                    <Link
                        href="/"
                        className="relative group mb-1 flex items-center justify-center w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-600 via-indigo-500 to-purple-500 p-0.5 shadow-lg shadow-indigo-600/25 hover:scale-105 transition-transform"
                        title="Beranda CRM & Online Hub"
                    >
                        <div className="w-full h-full bg-[#0B0F19]/20 rounded-[10px] flex items-center justify-center">
                            <svg
                                viewBox="0 0 24 24"
                                className="w-5 h-5 text-white"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2.2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                            >
                                <path d="M12 2L2 7l10 5 10-5-10-5z" />
                                <path d="M2 17l10 5 10-5" />
                                <path d="M2 12l10 5 10-5" />
                            </svg>
                        </div>
                        <span className="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-400 border-2 border-[#0B0F19]" />
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-[11px] font-bold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700">
                            TOKOPON CRM Hub
                        </div>
                    </Link>

                    <div className="w-8 h-px bg-slate-800/90 my-0.5" />

                    {/* Beranda Hub */}
                    <div className="relative group">
                        <Link
                            href="/"
                            className={`w-10 h-10 rounded-xl flex items-center justify-center transition-all ${
                                isHubPage
                                    ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30'
                                    : 'text-slate-400 hover:text-white hover:bg-slate-800/80'
                            }`}
                        >
                            <HomeIconSvg className="w-[18px] h-[18px]" />
                        </Link>
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-xs font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700">
                            Beranda Hub
                        </div>
                    </div>

                    {/* Core CRM Icons (Chat, Pipeline, Analytics) */}
                    {coreRailItems.map((item) => {
                        const Icon = item.icon;
                        const active = cleanUrl.startsWith(item.href);
                        const isChatItem = item.id === 'chat';

                        return (
                            <div key={item.id} className="relative group">
                                <Link
                                    href={item.href}
                                    preserveScroll
                                    className={`relative w-10 h-10 rounded-xl flex items-center justify-center transition-all ${
                                        active
                                            ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30'
                                            : 'text-slate-400 hover:text-white hover:bg-slate-800/80'
                                    }`}
                                >
                                    <Icon className="w-[18px] h-[18px]" />
                                    {isChatItem && unreadAlertCount > 0 && (
                                        <span className="absolute -top-1 -right-1 min-w-[17px] h-[17px] px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center border-2 border-[#0B0F19]">
                                            {unreadAlertCount > 9 ? '9+' : unreadAlertCount}
                                        </span>
                                    )}
                                </Link>
                                <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-xs font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700 flex items-center gap-2">
                                    <span>{item.label}</span>
                                    {item.badge && (
                                        <span className="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                                            {item.badge}
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}

                    {/* Contextual Active Module Icon (when opening Banners, Flash Sale, Products, etc.) */}
                    {showContextModuleIcon && (
                        <>
                            <div className="w-7 h-px bg-slate-800/90 my-0.5" />
                            <div className="relative group">
                                {(() => {
                                    const CtxIcon = activeModule.icon;
                                    return (
                                        <Link
                                            href={activeModule.href}
                                            className="w-10 h-10 rounded-xl flex items-center justify-center bg-indigo-500/20 text-indigo-300 border border-indigo-500/40"
                                        >
                                            <CtxIcon className="w-[18px] h-[18px]" />
                                        </Link>
                                    );
                                })()}
                                <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-xs font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700">
                                    {activeModule.label}
                                </div>
                            </div>
                        </>
                    )}

                    <div className="w-8 h-px bg-slate-800/90 my-0.5" />

                    {/* 9-Dots App Switcher Button */}
                    <div className="relative group">
                        <button
                            type="button"
                            onClick={() => {
                                setIsLauncherOpen((prev) => !prev);
                                setIsAccountOpen(false);
                            }}
                            className={`w-10 h-10 rounded-xl flex items-center justify-center transition-all cursor-pointer ${
                                isLauncherOpen
                                    ? 'bg-slate-800 text-indigo-300 ring-1 ring-indigo-500/50'
                                    : 'text-slate-400 hover:text-white hover:bg-slate-800/80'
                            }`}
                        >
                            <GridLauncherSvg className="w-[18px] h-[18px]" />
                        </button>
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-xs font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700 flex items-center gap-2">
                            <span>Semua Modul</span>
                            <kbd className="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">
                                Ctrl+K
                            </kbd>
                        </div>
                    </div>
                </div>

                {/* Bottom: Store Indicator + User Account Popover */}
                <div className="flex flex-col items-center gap-2.5 w-full px-2">
                    <div className="relative group">
                        <div className="w-9 h-9 rounded-xl bg-slate-900 border border-slate-800 flex items-center justify-center text-indigo-400">
                            <Store className="w-4 h-4" />
                        </div>
                        <span className="absolute -bottom-0.5 -right-0.5 w-2 h-2 rounded-full bg-emerald-400 border border-[#0B0F19]" />
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-slate-900 text-white text-[11px] font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl z-50 border border-slate-700">
                            {activeBU?.name || 'Toko Online Aktif'}
                        </div>
                    </div>

                    <div className="relative">
                        <button
                            type="button"
                            onClick={() => {
                                setIsAccountOpen((prev) => !prev);
                                setIsLauncherOpen(false);
                            }}
                            className={`w-9 h-9 rounded-xl bg-gradient-to-tr from-indigo-600 via-indigo-700 to-purple-600 text-white font-bold text-xs flex items-center justify-center shadow-xs transition-all cursor-pointer ${
                                isAccountOpen ? 'ring-2 ring-indigo-400' : 'ring-1 ring-white/15 hover:ring-indigo-400/70'
                            }`}
                            title={user?.name || 'Akun Saya'}
                        >
                            {user?.name ? user.name.charAt(0).toUpperCase() : 'C'}
                        </button>

                        {isAccountOpen && (
                            <>
                                <div
                                    className="fixed inset-0 z-40"
                                    onClick={() => setIsAccountOpen(false)}
                                />
                                <div className="absolute left-full bottom-0 ml-3 w-64 bg-white rounded-2xl shadow-2xl border border-slate-200 p-3 text-slate-800 z-50 animate-in fade-in duration-150">
                                    <div className="flex items-center gap-2.5 pb-2.5 border-b border-slate-100">
                                        <div className="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 font-extrabold text-sm flex items-center justify-center shrink-0">
                                            {user?.name ? user.name.charAt(0).toUpperCase() : <User className="w-4 h-4" />}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="text-xs font-bold text-slate-900 truncate">
                                                {user?.name || 'Staf Online CRM'}
                                            </div>
                                            <div className="text-[11px] text-slate-500 capitalize truncate">
                                                {primaryRole}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="py-2 space-y-1">
                                        <div className="px-2.5 py-1.5 rounded-lg bg-slate-50 text-[11px] text-slate-600 flex items-center justify-between">
                                            <span>Unit Bisnis:</span>
                                            <span className="font-bold text-slate-800 truncate max-w-[130px]">
                                                {activeBU?.name || 'Semua Toko'}
                                            </span>
                                        </div>
                                        <Link
                                            href="/"
                                            onClick={() => setIsAccountOpen(false)}
                                            className="flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-semibold text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 transition-colors"
                                        >
                                            <HomeIconSvg className="w-3.5 h-3.5" />
                                            <span>Beranda Command Center</span>
                                        </Link>
                                    </div>

                                    <div className="pt-2 border-t border-slate-100">
                                        <button
                                            type="button"
                                            onClick={handleLogout}
                                            className="w-full flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-bold text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        >
                                            <Power className="w-3.5 h-3.5" />
                                            <span>Keluar Aplikasi</span>
                                        </button>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            </aside>

            {/* ═══════════════════════════════════════════════════════════════
                2. MAIN CONTENT AREA (Contextual Header + Sub-Tabs + Workspace)
               ═══════════════════════════════════════════════════════════════ */}
            <div className="flex-1 flex flex-col min-w-0 overflow-hidden bg-[#F8FAFC]">
                {/* Header Toolbar */}
                <header
                    className={`${
                        isChatPage ? 'h-12 px-3 md:px-4' : 'h-14 px-4 md:px-6'
                    } bg-white border-b border-slate-200/80 flex items-center justify-between gap-3 shrink-0 z-20`}
                >
                    {/* Left: Mobile Drawer Trigger, Breadcrumb / Back */}
                    <div className="flex items-center gap-2.5 min-w-0">
                        <button
                            type="button"
                            onClick={() => setMobileOpen(true)}
                            className="md:hidden p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors shrink-0"
                            title="Buka Menu"
                        >
                            <Menu className="w-4 h-4" />
                        </button>

                        {!isHubPage && (
                            <Link
                                href="/"
                                className={`hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 hover:text-indigo-600 font-semibold transition-colors shrink-0 ${
                                    isChatPage ? 'px-2 py-1 text-[11px]' : 'px-2.5 py-1.5 text-xs'
                                }`}
                                title="Kembali ke Beranda Kategori CRM"
                            >
                                <ArrowLeft className="w-3.5 h-3.5" />
                                <span>Beranda</span>
                            </Link>
                        )}

                        {isChatPage ? (
                            <div className="flex items-center gap-2 min-w-0">
                                <h1 className="text-sm font-bold text-slate-900 tracking-tight truncate">
                                    Live Chat CS
                                </h1>
                                <span className="hidden sm:inline-block text-[11px] text-slate-400 font-medium truncate">
                                    Inbox Omnichannel
                                </span>
                            </div>
                        ) : isHubPage ? (
                            <div className="flex items-center gap-2.5 min-w-0">
                                <span className="text-sm font-extrabold text-slate-900 tracking-tight truncate">
                                    Tokopon CRM &amp; Online Store
                                </span>
                                <span className="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                                    Command Center
                                </span>
                            </div>
                        ) : (
                            <div className="min-w-0">
                                <div className="flex items-center gap-1.5 text-[11px] font-medium text-slate-400 truncate">
                                    <Link href="/" className="hover:text-indigo-600 transition-colors">
                                        CRM Hub
                                    </Link>
                                    {activeCategory && (
                                        <>
                                            <span>/</span>
                                            <span className="text-slate-600 font-semibold truncate">
                                                {activeCategory.title}
                                            </span>
                                        </>
                                    )}
                                </div>
                                <h1 className="text-sm md:text-[15px] font-extrabold text-slate-900 tracking-tight leading-tight truncate">
                                    {title}
                                </h1>
                            </div>
                        )}
                    </div>

                    {/* Right: Quick Launcher, Reverb Badge, Notif & Sound Controls */}
                    <div className="flex items-center gap-1.5 shrink-0">
                        {!isChatPage && (
                            <button
                                type="button"
                                onClick={() => setIsLauncherOpen(true)}
                                className="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-semibold transition-colors cursor-pointer"
                                title="Buka semua modul (Ctrl+K)"
                            >
                                <Search className="w-3.5 h-3.5 text-slate-400" />
                                <span className="hidden lg:inline">Cari Modul</span>
                                <kbd className="text-[10px] font-mono px-1.5 py-0.2 rounded bg-white text-slate-500 border border-slate-200">
                                    Ctrl+K
                                </kbd>
                            </button>
                        )}

                        {canChat && (
                            <>
                                <div
                                    className={`hidden sm:flex items-center gap-1.5 rounded-lg border text-emerald-700 font-semibold ${
                                        isChatPage
                                            ? 'px-2 py-1 bg-emerald-50/70 border-emerald-200/60 text-[11px]'
                                            : 'px-2.5 py-1.5 bg-emerald-50/80 border-emerald-200/60 text-xs'
                                    }`}
                                    title="Reverb WebSocket terhubung secara real-time"
                                >
                                    <span className="relative flex h-2 w-2">
                                        <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75" />
                                        <span className="relative inline-flex rounded-full h-2 w-2 bg-emerald-500" />
                                    </span>
                                    <span className="tracking-tight">
                                        {isChatPage ? 'Live' : 'Reverb Live'}
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    onClick={requestDesktopNotificationPermission}
                                    className={`relative rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all shrink-0 cursor-pointer ${
                                        isChatPage
                                            ? desktopNotifStatus === 'granted'
                                                ? 'p-1.5 bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                                                : desktopNotifStatus === 'denied'
                                                ? 'p-1.5 bg-rose-50 border-rose-200 text-rose-600'
                                                : 'px-2 py-1 bg-amber-50 border-amber-300 text-amber-800 hover:bg-amber-100'
                                            : desktopNotifStatus === 'granted'
                                            ? 'px-2.5 py-1.5 bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100'
                                            : desktopNotifStatus === 'denied'
                                            ? 'px-2.5 py-1.5 bg-rose-50 border-rose-300 text-rose-700'
                                            : 'px-2.5 py-1.5 bg-amber-500 hover:bg-amber-600 text-white animate-pulse'
                                    }`}
                                    title={
                                        desktopNotifStatus === 'granted'
                                            ? 'Notifikasi Desktop aktif! Klik untuk tes notifikasi.'
                                            : desktopNotifStatus === 'denied'
                                            ? 'Notifikasi diblokir browser.'
                                            : 'Aktifkan notifikasi desktop agar pesan masuk muncul di Windows.'
                                    }
                                >
                                    <Bell className={`w-3.5 h-3.5 ${desktopNotifStatus === 'granted' ? 'text-emerald-600' : ''}`} />
                                    {isChatPage ? (
                                        desktopNotifStatus === 'default' && (
                                            <span className="text-[11px] hidden lg:inline">Aktifkan Notif</span>
                                        )
                                    ) : (
                                        <span className="text-[11.5px] hidden md:inline">
                                            {desktopNotifStatus === 'granted'
                                                ? 'Notif: Aktif'
                                                : desktopNotifStatus === 'denied'
                                                ? 'Notif Diblokir'
                                                : 'Izinkan Notif'}
                                        </span>
                                    )}
                                </button>

                                <button
                                    type="button"
                                    onClick={() => {
                                        setSoundEnabled(!soundEnabled);
                                        if (!soundEnabled) playChime();
                                    }}
                                    className={`rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all shrink-0 cursor-pointer ${
                                        isChatPage ? 'p-1.5' : 'px-2.5 py-1.5'
                                    } ${
                                        soundEnabled
                                            ? 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                                            : 'bg-rose-50 border-rose-200 text-rose-600'
                                    }`}
                                    title={soundEnabled ? 'Suara notifikasi aktif' : 'Suara notifikasi bisu'}
                                >
                                    {soundEnabled ? (
                                        <>
                                            <Volume2 className="w-3.5 h-3.5 text-indigo-600" />
                                            {!isChatPage && (
                                                <span className="text-[11.5px] hidden md:inline">Suara: On</span>
                                            )}
                                        </>
                                    ) : (
                                        <>
                                            <VolumeX className="w-3.5 h-3.5 text-rose-500" />
                                            {!isChatPage && (
                                                <span className="text-[11.5px] hidden md:inline">Mute</span>
                                            )}
                                        </>
                                    )}
                                </button>
                            </>
                        )}
                    </div>
                </header>

                {/* Contextual Sibling Tabs Bar (khusus halaman modul CRM non-chat & non-home) */}
                {!isHubPage && !isChatPage && activeCategory && activeCategory.items.length > 1 && (
                    <div className="bg-white/95 border-b border-slate-200/80 px-4 md:px-6 py-1.5 flex items-center gap-1.5 overflow-x-auto shrink-0">
                        <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-400 mr-1.5 shrink-0">
                            {activeCategory.title}:
                        </span>
                        {activeCategory.items
                            .filter((item) => userCanAccessModule(user, item))
                            .map((item) => {
                                const Icon = item.icon;
                                const itemPath = String(item.href).split('?')[0];
                                const active = cleanUrl === itemPath || cleanUrl.startsWith(`${itemPath}/`);
                                const tabCls = `inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all ${
                                    active
                                        ? 'bg-indigo-600 text-white shadow-xs'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                }`;

                                return item.isInertia ? (
                                    <Link key={item.id} href={item.href} className={tabCls}>
                                        <Icon className="w-3.5 h-3.5" />
                                        <span>{item.label}</span>
                                    </Link>
                                ) : (
                                    <a key={item.id} href={item.href} className={tabCls}>
                                        <Icon className="w-3.5 h-3.5" />
                                        <span>{item.label}</span>
                                        <ExternalLink className="w-3 h-3 opacity-60" />
                                    </a>
                                );
                            })}
                    </div>
                )}

                {/* Main Content Workspace */}
                <main className={`flex-1 relative min-h-0 ${isChatPage ? 'overflow-hidden flex flex-col' : 'overflow-y-auto'}`}>
                    {children}

                    {/* Global Floating Toast Alert */}
                    {toast && (
                        <div className="fixed bottom-5 right-5 z-50 max-w-sm animate-in slide-in-from-bottom duration-200">
                            <div
                                className={`p-3.5 rounded-xl shadow-xl border flex items-start gap-3 bg-white ${
                                    toast.type === 'success'
                                        ? 'border-emerald-300'
                                        : toast.type === 'error'
                                        ? 'border-rose-300'
                                        : 'border-indigo-300'
                                }`}
                            >
                                <div className="mt-0.5">
                                    {toast.type === 'success' ? (
                                        <CheckCircle2 className="w-5 h-5 text-emerald-600" />
                                    ) : toast.type === 'error' ? (
                                        <AlertCircle className="w-5 h-5 text-rose-600" />
                                    ) : (
                                        <Info className="w-5 h-5 text-indigo-600" />
                                    )}
                                </div>
                                <div className="flex-1 min-w-0">
                                    <h4 className="text-xs font-bold text-slate-900">{toast.title}</h4>
                                    <p className="text-xs text-slate-600 mt-0.5 leading-relaxed truncate">{toast.message}</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setToast(null)}
                                    className="text-slate-400 hover:text-slate-600 text-xs font-bold ml-1 cursor-pointer"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>
                    )}
                </main>
            </div>

            {/* ═══════════════════════════════════════════════════════════════
                3. FLOATING 9-DOTS APP LAUNCHER MODAL (Ctrl+K)
               ═══════════════════════════════════════════════════════════════ */}
            {isLauncherOpen && (
                <div className="fixed inset-0 z-50 flex items-start justify-center pt-14 md:pt-20 px-4">
                    <div
                        className="fixed inset-0 bg-slate-950/55 backdrop-blur-xs"
                        onClick={() => setIsLauncherOpen(false)}
                    />
                    <div className="relative w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden z-10 flex flex-col max-h-[80vh]">
                        {/* Search Bar */}
                        <div className="px-4 py-3 border-b border-slate-200/80 flex items-center gap-3 bg-slate-50/70 shrink-0">
                            <Search className="w-4 h-4 text-slate-400 shrink-0" />
                            <input
                                id="crm-launcher-search"
                                type="text"
                                value={launcherSearch}
                                onChange={(e) => setLauncherSearch(e.target.value)}
                                placeholder="Cari modul CRM, pesanan online, kupon, harga IMEI, atau pengaturan..."
                                className="flex-1 bg-transparent text-sm text-slate-800 placeholder-slate-400 focus:outline-none"
                            />
                            <button
                                type="button"
                                onClick={() => setIsLauncherOpen(false)}
                                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {/* Categorized Modules Grid */}
                        <div className="overflow-y-auto p-4 md:p-5 space-y-5">
                            {launcherFilteredCategories.map((cat) => (
                                <div key={cat.id} className="space-y-2.5">
                                    <div className="flex items-center justify-between px-1">
                                        <h3 className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                            {cat.title}
                                        </h3>
                                        <span className="text-[10.5px] font-semibold text-slate-400">
                                            {cat.items.length} menu
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                                        {cat.items.map((item) => {
                                            const Icon = item.icon;
                                            const cardCls =
                                                'flex items-center gap-3 p-2.5 rounded-xl border border-slate-200/80 hover:border-indigo-300 hover:bg-indigo-50/40 transition-all group';
                                            const inner = (
                                                <>
                                                    <div className={`w-9 h-9 rounded-lg flex items-center justify-center shrink-0 ${cat.iconBg}`}>
                                                        <Icon className="w-4 h-4" />
                                                    </div>
                                                    <div className="min-w-0 flex-1">
                                                        <div className="text-xs font-bold text-slate-800 group-hover:text-indigo-700 truncate flex items-center gap-1.5">
                                                            <span className="truncate">{item.label}</span>
                                                            {!item.isInertia && (
                                                                <ExternalLink className="w-3 h-3 text-slate-400 shrink-0" />
                                                            )}
                                                        </div>
                                                        <p className="text-[10.5px] text-slate-500 truncate mt-0.5">
                                                            {item.description}
                                                        </p>
                                                    </div>
                                                </>
                                            );

                                            return item.isInertia ? (
                                                <Link
                                                    key={item.id}
                                                    href={item.href}
                                                    onClick={() => setIsLauncherOpen(false)}
                                                    className={cardCls}
                                                >
                                                    {inner}
                                                </Link>
                                            ) : (
                                                <a
                                                    key={item.id}
                                                    href={item.href}
                                                    onClick={() => setIsLauncherOpen(false)}
                                                    className={cardCls}
                                                >
                                                    {inner}
                                                </a>
                                            );
                                        })}
                                    </div>
                                </div>
                            ))}

                            {launcherFilteredCategories.length === 0 && (
                                <div className="text-center py-10 text-sm text-slate-500">
                                    Tidak ditemukan modul yang cocok dengan "{launcherSearch}".
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
