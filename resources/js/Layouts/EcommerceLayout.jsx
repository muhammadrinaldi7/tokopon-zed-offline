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
        <svg viewBox="0 0 24 24" className={className} fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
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

    useEffect(() => {
        setMobileOpen(false);
        setIsLauncherOpen(false);
        setIsAccountOpen(false);
        if (cleanUrl.startsWith('/crm/chat')) {
            setUnreadAlertCount(0);
        }
    }, [cleanUrl]);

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
        <div className="flex h-screen bg-[#F7F6F2] overflow-hidden text-[#23272F] font-sans antialiased selection:bg-[#2C333F] selection:text-[#FAF9F6]">
            {/* Audio chime tag */}
            <audio id="global-chat-chime" preload="auto" src="/sounds/notification.mp3" className="hidden" />

            {/* Mobile Drawer Backdrop */}
            {mobileOpen && (
                <div
                    onClick={() => setMobileOpen(false)}
                    className="fixed inset-0 bg-[#1F242D]/30 backdrop-blur-[2px] z-40 md:hidden animate-in fade-in duration-200"
                />
            )}

            {/* Mobile Slide-Over Menu (< md) — Soft Warm Stone */}
            <aside
                className={`md:hidden fixed inset-y-0 left-0 z-50 w-[285px] bg-[#F0EFEA] text-[#4E545F] border-r border-[#E4E1D8] flex flex-col transition-transform duration-200 ease-out shadow-xl ${
                    mobileOpen ? 'translate-x-0' : '-translate-x-full'
                }`}
            >
                <div className="h-14 px-4 border-b border-[#E4E1D8] flex items-center justify-between shrink-0 bg-[#F4F3EE]">
                    <Link href="/" onClick={() => setMobileOpen(false)} className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-[#2C333F] flex items-center justify-center text-[#FAF9F6] shadow-xs">
                            <HomeIconSvg className="w-4 h-4" />
                        </div>
                        <div>
                            <div className="flex items-center gap-1.5">
                                <span className="font-extrabold text-[#1F242D] text-xs tracking-tight">TOKOPON</span>
                                <span className="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC]">
                                    CRM
                                </span>
                            </div>
                            <span className="text-[10px] text-[#7A7E87] block">Online Store Suite</span>
                        </div>
                    </Link>
                    <button
                        type="button"
                        onClick={() => setMobileOpen(false)}
                        className="p-1.5 rounded-lg text-[#686E78] hover:text-[#1F242D] hover:bg-[#E4E1D8]/70"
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
                                    ? 'bg-white text-[#1F242D] border border-[#DCD9CE] shadow-2xs'
                                    : 'text-[#4E545F] hover:bg-[#E6E3DA]/70 hover:text-[#1F242D]'
                            }`}
                        >
                            <HomeIconSvg className="w-4 h-4 shrink-0" />
                            <span>Beranda Command Center</span>
                        </Link>
                    </div>

                    {accessibleCategories.map((cat) => (
                        <div key={cat.id} className="space-y-1">
                            <div className="px-2 text-[10px] font-bold uppercase tracking-wider text-[#858890]">
                                {cat.title}
                            </div>
                            {cat.items.map((item) => {
                                const Icon = item.icon;
                                const itemPath = String(item.href).split('?')[0];
                                const active = cleanUrl === itemPath || (itemPath !== '/' && cleanUrl.startsWith(`${itemPath}/`));
                                const cls = `flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-all ${
                                    active
                                        ? 'bg-white text-[#1F242D] font-semibold border border-[#DCD9CE] shadow-2xs'
                                        : 'text-[#5C626D] hover:text-[#1F242D] hover:bg-[#E6E3DA]/65'
                                }`;

                                return item.isInertia ? (
                                    <Link key={item.id} href={item.href} onClick={() => setMobileOpen(false)} className={cls}>
                                        <Icon className="w-4 h-4 shrink-0" />
                                        <span className="truncate flex-1">{item.label}</span>
                                        {item.badge && (
                                            <span className="text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC]">
                                                {item.badge}
                                            </span>
                                        )}
                                    </Link>
                                ) : (
                                    <a key={item.id} href={item.href} className={cls}>
                                        <Icon className="w-4 h-4 shrink-0" />
                                        <span className="truncate flex-1">{item.label}</span>
                                        <ExternalLink className="w-3 h-3 text-[#8C9099] shrink-0" />
                                    </a>
                                );
                            })}
                        </div>
                    ))}
                </nav>

                <div className="p-3 border-t border-[#E4E1D8] bg-[#EAE8E1] space-y-2.5 shrink-0">
                    <div className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-[#2C333F] text-[#FAF9F6] font-bold text-xs flex items-center justify-center shrink-0">
                            {user?.name ? user.name.charAt(0).toUpperCase() : 'C'}
                        </div>
                        <div className="min-w-0 flex-1">
                            <div className="text-xs font-semibold text-[#1F242D] truncate">{user?.name || 'Tim Online CRM'}</div>
                            <div className="text-[10px] text-[#686E78] capitalize truncate">{primaryRole}</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={handleLogout}
                        className="w-full flex items-center justify-center gap-2 px-3 py-2 rounded-lg text-xs font-semibold text-[#A84D3D] bg-[#FBF0ED] hover:bg-[#F7E3DD] border border-[#EED3CC] transition-colors cursor-pointer"
                    >
                        <Power className="w-3.5 h-3.5" />
                        <span>Keluar Aplikasi</span>
                    </button>
                </div>
            </aside>

            {/* ═══════════════════════════════════════════════════════════════
                1. ULTRA-SLIM SOFT WORKSPACE RAIL (64px — Classic Modern Warm Stone)
               ═══════════════════════════════════════════════════════════════ */}
            <aside className="hidden md:flex md:w-[64px] bg-[#F0EFEA] text-[#555B66] border-r border-[#E4E1D8] flex-col items-center justify-between py-3.5 shrink-0 z-40 select-none">
                {/* Top: Classic Monogram + Core Shortcuts */}
                <div className="flex flex-col items-center gap-2 w-full px-2">
                    <Link
                        href="/"
                        className="relative group mb-1 flex items-center justify-center w-10 h-10 rounded-xl bg-[#2C333F] text-[#FAF9F6] border border-[#23272F]/10 shadow-xs hover:bg-[#1F242D] transition-all"
                        title="Beranda CRM & Online Hub"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            className="w-[18px] h-[18px]"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        >
                            <path d="M12 2L2 7l10 5 10-5-10-5z" />
                            <path d="M2 17l10 5 10-5" />
                            <path d="M2 12l10 5 10-5" />
                        </svg>
                        <span className="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-[#5B8A72] border-2 border-[#F0EFEA]" />
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-[11px] font-semibold rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50">
                            TOKOPON CRM Hub
                        </div>
                    </Link>

                    <div className="w-8 h-px bg-[#DFDCD2] my-0.5" />

                    {/* Beranda Hub */}
                    <div className="relative group">
                        <Link
                            href="/"
                            className={`w-10 h-10 rounded-xl flex items-center justify-center transition-all ${
                                isHubPage
                                    ? 'bg-white text-[#1F242D] border border-[#DCD9CE] shadow-xs'
                                    : 'text-[#686E78] hover:text-[#1F242D] hover:bg-[#E6E3DA]/80'
                            }`}
                        >
                            <HomeIconSvg className="w-[18px] h-[18px]" />
                        </Link>
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-xs font-medium rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50">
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
                                            ? 'bg-white text-[#1F242D] border border-[#DCD9CE] shadow-xs'
                                            : 'text-[#686E78] hover:text-[#1F242D] hover:bg-[#E6E3DA]/80'
                                    }`}
                                >
                                    <Icon className="w-[18px] h-[18px]" />
                                    {isChatItem && unreadAlertCount > 0 && (
                                        <span className="absolute -top-1 -right-1 min-w-[17px] h-[17px] px-1 rounded-full bg-[#C86D5B] text-white text-[9px] font-extrabold flex items-center justify-center border-2 border-[#F0EFEA]">
                                            {unreadAlertCount > 9 ? '9+' : unreadAlertCount}
                                        </span>
                                    )}
                                </Link>
                                <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-xs font-medium rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50 flex items-center gap-2">
                                    <span>{item.label}</span>
                                    {item.badge && (
                                        <span className="text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#3B6A53]/40 text-[#B8DFC9]">
                                            {item.badge}
                                        </span>
                                    )}
                                </div>
                            </div>
                        );
                    })}

                    {/* Contextual Active Module Icon */}
                    {showContextModuleIcon && (
                        <>
                            <div className="w-7 h-px bg-[#DFDCD2] my-0.5" />
                            <div className="relative group">
                                {(() => {
                                    const CtxIcon = activeModule.icon;
                                    return (
                                        <Link
                                            href={activeModule.href}
                                            className="w-10 h-10 rounded-xl flex items-center justify-center bg-white/95 text-[#455A7C] border border-[#D4DCE8] shadow-2xs"
                                        >
                                            <CtxIcon className="w-[18px] h-[18px]" />
                                        </Link>
                                    );
                                })()}
                                <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-xs font-medium rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50">
                                    {activeModule.label}
                                </div>
                            </div>
                        </>
                    )}

                    <div className="w-8 h-px bg-[#DFDCD2] my-0.5" />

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
                                    ? 'bg-white text-[#1F242D] border border-[#DCD9CE] shadow-xs'
                                    : 'text-[#686E78] hover:text-[#1F242D] hover:bg-[#E6E3DA]/80'
                            }`}
                        >
                            <GridLauncherSvg className="w-[17px] h-[17px]" />
                        </button>
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-xs font-medium rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50 flex items-center gap-2">
                            <span>Semua Modul</span>
                            <kbd className="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-white/15 text-[#EAE8E1]">
                                Ctrl+K
                            </kbd>
                        </div>
                    </div>
                </div>

                {/* Bottom: Store Badge + Account Popover */}
                <div className="flex flex-col items-center gap-2.5 w-full px-2">
                    <div className="relative group">
                        <div className="w-9 h-9 rounded-xl bg-white border border-[#DFDCD2] flex items-center justify-center text-[#455A7C] shadow-2xs">
                            <Store className="w-4 h-4" />
                        </div>
                        <span className="absolute -bottom-0.5 -right-0.5 w-2 h-2 rounded-full bg-[#5B8A72] border border-[#F0EFEA]" />
                        <div className="absolute left-full ml-3 top-1/2 -translate-y-1/2 px-2.5 py-1.5 bg-[#2C333F] text-[#FAF9F6] text-[11px] font-medium rounded-lg opacity-0 pointer-events-none group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-md z-50">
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
                            className={`w-9 h-9 rounded-xl bg-[#2C333F] text-[#FAF9F6] font-bold text-xs flex items-center justify-center shadow-xs transition-all cursor-pointer ${
                                isAccountOpen
                                    ? 'ring-2 ring-[#8D95A5]'
                                    : 'hover:bg-[#1F242D] border border-[#23272F]/15'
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
                                <div className="absolute left-full bottom-0 ml-3 w-64 bg-white rounded-2xl shadow-xl border border-[#E4E1D8] p-3 text-[#23272F] z-50 animate-in fade-in duration-150">
                                    <div className="flex items-center gap-2.5 pb-2.5 border-b border-[#EFECE4]">
                                        <div className="w-9 h-9 rounded-xl bg-[#ECEFF5] text-[#455A7C] font-bold text-sm flex items-center justify-center shrink-0">
                                            {user?.name ? user.name.charAt(0).toUpperCase() : <User className="w-4 h-4" />}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="text-xs font-bold text-[#1F242D] truncate">
                                                {user?.name || 'Staf Online CRM'}
                                            </div>
                                            <div className="text-[11px] text-[#7A7E87] capitalize truncate">
                                                {primaryRole}
                                            </div>
                                        </div>
                                    </div>

                                    <div className="py-2 space-y-1">
                                        <div className="px-2.5 py-1.5 rounded-lg bg-[#F7F6F2] text-[11px] text-[#5E646F] flex items-center justify-between">
                                            <span>Unit Bisnis:</span>
                                            <span className="font-semibold text-[#1F242D] truncate max-w-[130px]">
                                                {activeBU?.name || 'Semua Toko'}
                                            </span>
                                        </div>
                                        <Link
                                            href="/"
                                            onClick={() => setIsAccountOpen(false)}
                                            className="flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-semibold text-[#3C424D] hover:bg-[#F3F1EB] hover:text-[#1F242D] transition-colors"
                                        >
                                            <HomeIconSvg className="w-3.5 h-3.5" />
                                            <span>Beranda Command Center</span>
                                        </Link>
                                    </div>

                                    <div className="pt-2 border-t border-[#EFECE4]">
                                        <button
                                            type="button"
                                            onClick={handleLogout}
                                            className="w-full flex items-center gap-2 px-2.5 py-2 rounded-lg text-xs font-bold text-[#A84D3D] hover:bg-[#FBF0ED] transition-colors cursor-pointer"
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
                2. MAIN CONTENT AREA (Warm Ivory Header + Sub-Tabs + Workspace)
               ═══════════════════════════════════════════════════════════════ */}
            <div className="flex-1 flex flex-col min-w-0 overflow-hidden bg-[#F7F6F2]">
                {/* Header Toolbar */}
                <header
                    className={`${
                        isChatPage ? 'h-12 px-3 md:px-4' : 'h-14 px-4 md:px-6'
                    } bg-[#FBFBF9]/95 backdrop-blur-xs border-b border-[#E6E3DA] flex items-center justify-between gap-3 shrink-0 z-20`}
                >
                    {/* Left: Mobile Drawer Trigger, Breadcrumb / Back */}
                    <div className="flex items-center gap-2.5 min-w-0">
                        <button
                            type="button"
                            onClick={() => setMobileOpen(true)}
                            className="md:hidden p-1.5 rounded-lg bg-[#F0EFEA] hover:bg-[#E6E3DA] text-[#3C424D] transition-colors shrink-0"
                            title="Buka Menu"
                        >
                            <Menu className="w-4 h-4" />
                        </button>

                        {!isHubPage && (
                            <Link
                                href="/"
                                className={`hidden sm:inline-flex items-center gap-1.5 rounded-lg border border-[#E2DFD5] bg-white hover:bg-[#F3F1EB] text-[#4F5560] hover:text-[#1F242D] font-semibold transition-colors shrink-0 ${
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
                                <h1 className="text-sm font-bold text-[#1F242D] tracking-tight truncate">
                                    Live Chat CS
                                </h1>
                                <span className="hidden sm:inline-block text-[11px] text-[#858890] font-medium truncate">
                                    Inbox Omnichannel
                                </span>
                            </div>
                        ) : isHubPage ? (
                            <div className="flex items-center gap-2.5 min-w-0">
                                <span className="font-editorial text-base sm:text-lg font-medium text-[#1F242D] tracking-tight truncate">
                                    Tokopon CRM &amp; Online Store
                                </span>
                                <span className="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-[#F0EFEA] text-[#555B66] border border-[#E2DFD5]">
                                    Command Center
                                </span>
                            </div>
                        ) : (
                            <div className="min-w-0">
                                <div className="flex items-center gap-1.5 text-[11px] font-medium text-[#858890] truncate">
                                    <Link href="/" className="hover:text-[#1F242D] transition-colors">
                                        CRM Hub
                                    </Link>
                                    {activeCategory && (
                                        <>
                                            <span>/</span>
                                            <span className="text-[#5E646F] font-semibold truncate">
                                                {activeCategory.title}
                                            </span>
                                        </>
                                    )}
                                </div>
                                <h1 className="text-sm md:text-[15px] font-bold text-[#1F242D] tracking-tight leading-tight truncate">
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
                                className="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-[#E2DFD5] bg-[#F5F4F0] hover:bg-[#ECEAE3] text-[#4E545F] text-xs font-semibold transition-colors cursor-pointer"
                                title="Buka semua modul (Ctrl+K)"
                            >
                                <Search className="w-3.5 h-3.5 text-[#7A7E87]" />
                                <span className="hidden lg:inline">Cari Modul</span>
                                <kbd className="text-[10px] font-mono px-1.5 py-0.2 rounded bg-white text-[#686E78] border border-[#E2DFD5]">
                                    Ctrl+K
                                </kbd>
                            </button>
                        )}

                        {canChat && (
                            <>
                                <div
                                    className={`hidden sm:flex items-center gap-1.5 rounded-lg border text-[#3B6A53] font-semibold ${
                                        isChatPage
                                            ? 'px-2 py-1 bg-[#EEF4F0] border-[#D3E3D8] text-[11px]'
                                            : 'px-2.5 py-1.5 bg-[#EEF4F0] border-[#D3E3D8] text-xs'
                                    }`}
                                    title="Reverb WebSocket terhubung secara real-time"
                                >
                                    <span className="relative flex h-2 w-2">
                                        <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#6FA186] opacity-75" />
                                        <span className="relative inline-flex rounded-full h-2 w-2 bg-[#4C8266]" />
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
                                                ? 'p-1.5 bg-white border-[#E2DFD5] text-[#555B66] hover:bg-[#F3F1EB]'
                                                : desktopNotifStatus === 'denied'
                                                ? 'p-1.5 bg-[#FBF0ED] border-[#EED3CC] text-[#A84D3D]'
                                                : 'px-2 py-1 bg-[#FBF5E8] border-[#E7D8B7] text-[#8A6525] hover:bg-[#F6ECDA]'
                                            : desktopNotifStatus === 'granted'
                                            ? 'px-2.5 py-1.5 bg-white border-[#E2DFD5] text-[#4E545F] hover:bg-[#F3F1EB]'
                                            : desktopNotifStatus === 'denied'
                                            ? 'px-2.5 py-1.5 bg-[#FBF0ED] border-[#EED3CC] text-[#A84D3D]'
                                            : 'px-2.5 py-1.5 bg-[#FBF5E8] border-[#E7D8B7] text-[#8A6525] hover:bg-[#F6ECDA]'
                                    }`}
                                    title={
                                        desktopNotifStatus === 'granted'
                                            ? 'Notifikasi Desktop aktif! Klik untuk tes notifikasi.'
                                            : desktopNotifStatus === 'denied'
                                            ? 'Notifikasi diblokir browser.'
                                            : 'Aktifkan notifikasi desktop agar pesan masuk muncul di Windows.'
                                    }
                                >
                                    <Bell className={`w-3.5 h-3.5 ${desktopNotifStatus === 'granted' ? 'text-[#4C8266]' : ''}`} />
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
                                            ? 'bg-white border-[#E2DFD5] text-[#4E545F] hover:bg-[#F3F1EB]'
                                            : 'bg-[#FBF0ED] border-[#EED3CC] text-[#A84D3D]'
                                    }`}
                                    title={soundEnabled ? 'Suara notifikasi aktif' : 'Suara notifikasi bisu'}
                                >
                                    {soundEnabled ? (
                                        <>
                                            <Volume2 className="w-3.5 h-3.5 text-[#455A7C]" />
                                            {!isChatPage && (
                                                <span className="text-[11.5px] hidden md:inline">Suara: On</span>
                                            )}
                                        </>
                                    ) : (
                                        <>
                                            <VolumeX className="w-3.5 h-3.5 text-[#A84D3D]" />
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
                    <div className="bg-[#FAF9F6] border-b border-[#E6E3DA] px-4 md:px-6 py-1.5 flex items-center gap-1.5 overflow-x-auto shrink-0">
                        <span className="text-[10.5px] font-bold uppercase tracking-wider text-[#858890] mr-1.5 shrink-0">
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
                                        ? 'bg-[#2C333F] text-[#FAF9F6] shadow-2xs'
                                        : 'text-[#5C626D] hover:bg-[#ECE9E0] hover:text-[#1F242D]'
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
                                className={`p-3.5 rounded-xl shadow-lg border flex items-start gap-3 bg-white ${
                                    toast.type === 'success'
                                        ? 'border-[#C5DEC9]'
                                        : toast.type === 'error'
                                        ? 'border-[#EED3CC]'
                                        : 'border-[#DCE2EC]'
                                }`}
                            >
                                <div className="mt-0.5">
                                    {toast.type === 'success' ? (
                                        <CheckCircle2 className="w-5 h-5 text-[#3F6B56]" />
                                    ) : toast.type === 'error' ? (
                                        <AlertCircle className="w-5 h-5 text-[#A84D3D]" />
                                    ) : (
                                        <Info className="w-5 h-5 text-[#455A7C]" />
                                    )}
                                </div>
                                <div className="flex-1 min-w-0">
                                    <h4 className="text-xs font-bold text-[#1F242D]">{toast.title}</h4>
                                    <p className="text-xs text-[#5E646F] mt-0.5 leading-relaxed truncate">{toast.message}</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setToast(null)}
                                    className="text-[#858890] hover:text-[#1F242D] text-xs font-bold ml-1 cursor-pointer"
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
                        className="fixed inset-0 bg-[#1F242D]/30 backdrop-blur-[2px]"
                        onClick={() => setIsLauncherOpen(false)}
                    />
                    <div className="relative w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-[#E4E1D8] overflow-hidden z-10 flex flex-col max-h-[80vh]">
                        {/* Search Bar */}
                        <div className="px-4 py-3 border-b border-[#E7E4DA] flex items-center gap-3 bg-[#F7F6F2] shrink-0">
                            <Search className="w-4 h-4 text-[#858890] shrink-0" />
                            <input
                                id="crm-launcher-search"
                                type="text"
                                value={launcherSearch}
                                onChange={(e) => setLauncherSearch(e.target.value)}
                                placeholder="Cari modul CRM, pesanan online, kupon, harga IMEI, atau pengaturan..."
                                className="flex-1 bg-transparent text-sm text-[#1F242D] placeholder-[#8C9099] focus:outline-none"
                            />
                            <button
                                type="button"
                                onClick={() => setIsLauncherOpen(false)}
                                className="p-1.5 rounded-lg text-[#7A7E87] hover:text-[#1F242D] hover:bg-[#E7E4DA]/70 cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {/* Categorized Modules Grid */}
                        <div className="overflow-y-auto p-4 md:p-5 space-y-5 bg-white">
                            {launcherFilteredCategories.map((cat) => (
                                <div key={cat.id} className="space-y-2.5">
                                    <div className="flex items-center justify-between px-1">
                                        <h3 className="text-[11px] font-bold uppercase tracking-wider text-[#7A7E87]">
                                            {cat.title}
                                        </h3>
                                        <span className="text-[10.5px] font-semibold text-[#969AA2]">
                                            {cat.items.length} menu
                                        </span>
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                                        {cat.items.map((item) => {
                                            const Icon = item.icon;
                                            const cardCls =
                                                'flex items-center gap-3 p-2.5 rounded-xl border border-[#E7E4DA] hover:border-[#CBC6B8] hover:bg-[#FAF9F5] transition-all group';
                                            const inner = (
                                                <>
                                                    <div className={`w-9 h-9 rounded-lg flex items-center justify-center shrink-0 ${cat.iconBg}`}>
                                                        <Icon className="w-4 h-4" />
                                                    </div>
                                                    <div className="min-w-0 flex-1">
                                                        <div className="text-xs font-bold text-[#23272F] group-hover:text-[#1F242D] truncate flex items-center gap-1.5">
                                                            <span className="truncate">{item.label}</span>
                                                            {!item.isInertia && (
                                                                <ExternalLink className="w-3 h-3 text-[#969AA2] shrink-0" />
                                                            )}
                                                        </div>
                                                        <p className="text-[10.5px] text-[#6E747F] truncate mt-0.5">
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
                                <div className="text-center py-10 text-sm text-[#7A7E87]">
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
