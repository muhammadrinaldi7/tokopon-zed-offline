import React, { useState, useEffect, useRef, useMemo } from 'react';
import {
    Send,
    ShoppingBag,
    Ticket,
    Paperclip,
    ExternalLink,
    Copy,
    Check,
    UserCheck,
    UserMinus,
    CheckCircle2,
    Store,
    Image as ImageIcon,
    FileText,
    MessageCircle,
    X,
    Loader2,
    Calculator,
    Zap,
    MoreVertical,
    PanelRight,
    PanelRightClose,
    Plus,
    Settings2,
    Search,
    PhoneForwarded,
    UserPlus,
    Eraser,
    Trash2,
    Repeat,
    Clock,
    Sparkles,
    ArrowLeft,
    Film,
    Download,
} from 'lucide-react';
import axios from 'axios';
import { resolveTemplateVariables as applyTemplateVariables } from '../utils/templateVariables';
import { getWaFollowUpLabel } from '../utils/waFollowUp';

export default function ChatStream({
    activeConv,
    customerCrm = null,
    messages = [],
    onMobileBack,
    quickReplies = [],
    canManageQuickReplies = false,
    canClearChat = false,
    canUseAi = false,
    onOpenQuickReplyManager,
    onOpenClearMessages,
    onOpenDeleteConversation,
    isCrmPanelOpen = true,
    onToggleCrmPanel,
    currentUserName = 'CS',
    onOpenClosingModal,
    onOpenVoucherModal,
    onOpenProductPicker,
    onOpenBuybackModal,
    onOpenWaHandoffModal,
    onFollowUpWa,
    onSendContactRequest,
    isSendingContactRequest = false,
    onClaimToggle,
    onOpenHandoverModal,
    aiCsConfig = {},
    chatMediaConfig = null,
    onToggleAiPause,
    pipelineStages = [],
    onQuickStageChange,
    onCreateNewDeal,
    isUpdatingStage = false,
    selectedProduct,
    onRemoveProduct,
    onNewMessageSent,
}) {
    const [inputText, setInputText] = useState('');
    const [attachment, setAttachment] = useState(null);
    const [attachmentPreviewUrl, setAttachmentPreviewUrl] = useState(null);
    const [isSending, setIsSending] = useState(false);
    const [uploadProgress, setUploadProgress] = useState(null);
    const [uploadError, setUploadError] = useState('');
    const [copiedPhone, setCopiedPhone] = useState(false);

    const videoEnabled = chatMediaConfig?.video_enabled ?? true;
    const videoMaxMb = Number(chatMediaConfig?.video_max_mb ?? 20);
    const imageMaxMb = Number(chatMediaConfig?.image_max_mb ?? 5);

    const isVideoFile = (file) => {
        if (!file) return false;
        return Boolean(
            file.type?.startsWith('video/') ||
            /\.(mp4|mov|webm|m4v)$/i.test(file.name || '')
        );
    };

    const formatFileSize = (bytes) => {
        const size = Number(bytes || 0);
        if (!size) return '';
        if (size >= 1024 * 1024) return `${(size / (1024 * 1024)).toFixed(1)} MB`;
        return `${Math.max(1, Math.round(size / 1024))} KB`;
    };
    const [copiedContextImei, setCopiedContextImei] = useState(false);
    const [isMenuOpen, setIsMenuOpen] = useState(false);
    const [isQuickReplyOpen, setIsQuickReplyOpen] = useState(false);
    const [isActionMenuOpen, setIsActionMenuOpen] = useState(false);

    const canToggleAi = Boolean(canUseAi && aiCsConfig?.enabled);
    const canUseAiDraft = Boolean(canUseAi && aiCsConfig?.enabled && aiCsConfig?.has_api_key);
    const [quickReplySearch, setQuickReplySearch] = useState('');
    const [highlightedQrIdx, setHighlightedQrIdx] = useState(0);
    const [isGeneratingDraft, setIsGeneratingDraft] = useState(false);
    const [aiDraftHint, setAiDraftHint] = useState('');

    const messagesEndRef = useRef(null);
    const inputRef = useRef(null);
    const fileInputRef = useRef(null);
    const menuRef = useRef(null);
    const qrPopoverRef = useRef(null);
    const actionMenuRef = useRef(null);

    const clearFileInput = () => {
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    // Auto scroll ke pesan atau riwayat handle terbawah
    const assignmentHistoryCount = Array.isArray(activeConv?.assignmentHistory)
        ? activeConv.assignmentHistory.length
        : 0;
    useEffect(() => {
        messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages, assignmentHistoryCount]);

    const timelineItems = useMemo(() => {
        const msgEntries = (Array.isArray(messages) ? messages : []).map((msg, idx) => {
            const rawTs = Number(msg.timestampMs || 0);
            const fallbackTs = rawTs > 0 ? rawTs : (msg.createdAtIso ? Date.parse(msg.createdAtIso) : 0);
            return {
                kind: 'message',
                key: `msg-${msg.id || idx}`,
                sortTs: Number.isFinite(fallbackTs) && fallbackTs > 0 ? fallbackTs : Date.now() + idx,
                sortOrder: 0,
                sortId: Number(msg.id || idx),
                data: msg,
            };
        });

        const logEntries = (Array.isArray(activeConv?.assignmentHistory) ? activeConv.assignmentHistory : []).map((log, idx) => {
            const rawTs = Number(log.timestampMs || 0);
            const fallbackTs = rawTs > 0 ? rawTs : (log.createdAtIso ? Date.parse(log.createdAtIso) : 0);
            return {
                kind: 'assignment',
                key: `assign-${log.id || idx}`,
                sortTs: Number.isFinite(fallbackTs) && fallbackTs > 0 ? fallbackTs : 0,
                sortOrder: 1,
                sortId: Number(log.id || idx),
                data: log,
            };
        });

        return [...msgEntries, ...logEntries].sort((a, b) => {
            if (a.sortTs !== b.sortTs) return a.sortTs - b.sortTs;
            if (a.sortOrder !== b.sortOrder) return a.sortOrder - b.sortOrder;
            return a.sortId - b.sortId;
        });
    }, [messages, activeConv?.assignmentHistory]);

    // Tutup popover dan bersihkan draf input/lampiran saat berpindah percakapan agar tidak nyasar ke room lain
    useEffect(() => {
        setIsMenuOpen(false);
        setIsQuickReplyOpen(false);
        setIsActionMenuOpen(false);
        setQuickReplySearch('');
        setInputText('');
        setAttachment(null);
        setCopiedContextImei(false);
        setAiDraftHint('');
        clearFileInput();
    }, [activeConv?.id]);

    // Auto-expand textarea pesan (min 40px sejajar tombol Kirim, maks 120px; jangan set 0px saat hidden di mobile)
    useEffect(() => {
        const el = inputRef.current;
        if (!el) return;
        if (!inputText) {
            el.style.height = '';
            return;
        }
        el.style.height = 'auto';
        const scrollH = el.scrollHeight;
        if (scrollH > 0) {
            el.style.height = `${Math.max(40, Math.min(scrollH, 120))}px`;
        }
    }, [inputText]);

    const handleGenerateAiDraft = async () => {
        if (!canUseAiDraft || !activeConv?.id || isGeneratingDraft) return;
        setIsGeneratingDraft(true);
        setAiDraftHint('');
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/ai-draft`);
            if (res.data?.success && res.data?.draft) {
                setInputText(res.data.draft);
                setAiDraftHint('Draft AI siap — cek kembali lalu klik Kirim.');
                inputRef.current?.focus();
            } else {
                setAiDraftHint(res.data?.message || 'AI tidak menghasilkan draf.');
            }
        } catch (err) {
            setAiDraftHint(err.response?.data?.message || 'Gagal mengambil draf AI.');
        } finally {
            setIsGeneratingDraft(false);
        }
    };

    // Click outside & Escape handler untuk Overflow Menu, Quick Reply Popover, dan Action Menu (+)
    useEffect(() => {
        const handleClickOutside = (e) => {
            if (menuRef.current && !menuRef.current.contains(e.target)) {
                setIsMenuOpen(false);
            }
            if (qrPopoverRef.current && !qrPopoverRef.current.contains(e.target)) {
                setIsQuickReplyOpen(false);
            }
            if (actionMenuRef.current && !actionMenuRef.current.contains(e.target)) {
                setIsActionMenuOpen(false);
            }
        };
        const handleEscape = (e) => {
            if (e.key === 'Escape') {
                setIsActionMenuOpen(false);
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleEscape);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleEscape);
        };
    }, []);

    // Deteksi slash command di awal input (contoh: "/", "/rek", "/stok")
    const slashMatch = useMemo(() => {
        const match = inputText.match(/^\/([a-zA-Z0-9_-]*)$/);
        return match ? match[1].toLowerCase() : null;
    }, [inputText]);

    const isSlashActive = slashMatch !== null;
    const showQrPopover = isQuickReplyOpen || isSlashActive;

    // Filter & urutkan quick replies sesuai Unit Bisnis room aktif + pencarian / slash command
    const filteredQuickReplies = useMemo(() => {
        const convBuId = activeConv?.businessUnitId ? Number(activeConv.businessUnitId) : null;

        // 1. Filter toko: jika room punya BU, tampilkan template khusus BU tersebut + global (null)
        let pool = (quickReplies || []).filter((qr) => {
            if (qr.isActive === false) return false;
            if (!convBuId) return true;
            return !qr.businessUnitId || Number(qr.businessUnitId) === convBuId;
        });

        // 2. Prioritaskan template khusus toko aktif di atas template global
        pool = [...pool].sort((a, b) => {
            const aMatch = convBuId && Number(a.businessUnitId) === convBuId ? 0 : 1;
            const bMatch = convBuId && Number(b.businessUnitId) === convBuId ? 0 : 1;
            if (aMatch !== bMatch) return aMatch - bMatch;
            return (a.sortOrder ?? 0) - (b.sortOrder ?? 0);
        });

        // 3. Filter pencarian teks atau slash command
        const query = (isSlashActive ? slashMatch : quickReplySearch).trim().toLowerCase();
        if (!query) return pool;

        return pool.filter(
            (qr) =>
                (qr.shortcut || '').toLowerCase().includes(query) ||
                (qr.title || qr.label || '').toLowerCase().includes(query) ||
                (qr.category || '').toLowerCase().includes(query) ||
                (qr.message || qr.text || '').toLowerCase().includes(query)
        );
    }, [quickReplies, activeConv?.businessUnitId, isSlashActive, slashMatch, quickReplySearch]);

    useEffect(() => {
        setHighlightedQrIdx(0);
    }, [slashMatch, quickReplySearch, isQuickReplyOpen]);

    // Substitusi seluruh variabel pintar template ({nama}, {salam}, {toko}, {cs}, {produk}, {harga}, dll.)
    const resolveTemplateVariables = (rawText) =>
        applyTemplateVariables(rawText, {
            activeConv,
            selectedProduct,
            customerCrm,
            currentUserName,
        });

    const handleSelectQuickReply = (qr) => {
        const rendered = resolveTemplateVariables(qr.message || qr.text || '');
        setInputText((prev) => {
            if (isSlashActive || !prev.trim()) {
                return rendered;
            }
            return `${prev} ${rendered}`;
        });
        setIsQuickReplyOpen(false);
        setQuickReplySearch('');
        setTimeout(() => inputRef.current?.focus(), 0);
    };

    const handleInputKeyDown = (e) => {
        if (showQrPopover && filteredQuickReplies.length > 0) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                setHighlightedQrIdx((prev) => (prev + 1) % filteredQuickReplies.length);
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                setHighlightedQrIdx((prev) =>
                    prev === 0 ? filteredQuickReplies.length - 1 : prev - 1
                );
                return;
            }
            if (e.key === 'Enter' && isSlashActive && !e.shiftKey) {
                e.preventDefault();
                const picked = filteredQuickReplies[highlightedQrIdx];
                if (picked) handleSelectQuickReply(picked);
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                setIsQuickReplyOpen(false);
                if (isSlashActive) setInputText('');
                return;
            }
        }

        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent?.isComposing) {
            e.preventDefault();
            handleSend(e);
        }
    };

    // Kelola object URL thumbnail untuk lampiran gambar (upload & Ctrl+V paste)
    useEffect(() => {
        if (!attachment || !attachment.type?.startsWith('image/')) {
            setAttachmentPreviewUrl(null);
            return;
        }
        const url = URL.createObjectURL(attachment);
        setAttachmentPreviewUrl(url);
        return () => URL.revokeObjectURL(url);
    }, [attachment]);

    // Paste gambar langsung dari clipboard (Ctrl+V screenshot) ke kolom chat.
    // Abaikan bundle image/png jika clipboard membawa text/plain (misal copy sel Excel/Word/tabel web).
    const handlePaste = (e) => {
        const plainText = e.clipboardData?.getData('text/plain') || '';
        if (plainText.trim() !== '') {
            return;
        }

        const items = e.clipboardData?.items;
        if (!items) return;
        for (let i = 0; i < items.length; i++) {
            const item = items[i];
            if (item.type && item.type.startsWith('image/')) {
                const file = item.getAsFile();
                if (!file) continue;
                if (file.size > imageMaxMb * 1024 * 1024) {
                    setUploadError(`Ukuran gambar tempel maksimal ${imageMaxMb} MB.`);
                    e.preventDefault();
                    return;
                }
                setUploadError('');
                const ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                const namedFile =
                    file.name && file.name !== 'image.png'
                        ? file
                        : new File([file], `screenshot-${Date.now()}.${ext}`, { type: file.type });
                setAttachment(namedFile);
                e.preventDefault();
                return;
            }
        }
    };

    const handleCopyPhone = () => {
        if (activeConv?.userPhone) {
            navigator.clipboard.writeText(activeConv.userPhone);
            setCopiedPhone(true);
            setTimeout(() => setCopiedPhone(false), 2000);
        }
    };

    const handleCopyContextImei = (imei) => {
        if (!imei) return;
        navigator.clipboard.writeText(imei);
        setCopiedContextImei(true);
        setTimeout(() => setCopiedContextImei(false), 2000);
    };

    const handleSend = async (e) => {
        e.preventDefault();
        const hasText = inputText.trim() !== '';
        const hasProduct = !!selectedProduct;
        const hasAttachment = !!attachment;

        if ((!hasText && !hasProduct && !hasAttachment) || isSending || !activeConv) {
            return;
        }

        const currentText = inputText.trim();
        const currentProd = selectedProduct;
        const currentAtt = attachment;

        setInputText('');
        setAttachment(null);
        setUploadError('');
        setUploadProgress(currentAtt ? 0 : null);
        clearFileInput();
        setIsQuickReplyOpen(false);
        if (onRemoveProduct) onRemoveProduct();
        setIsSending(true);

        const formData = new FormData();
        formData.append('message', currentText);
        if (currentProd) {
            formData.append('product_accurate_id', currentProd.id);
            if (currentProd.unit_id) {
                formData.append('unit_id', currentProd.unit_id);
            }
        }
        if (currentAtt) {
            formData.append('attachment', currentAtt);
        }

        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/send`, formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
                onUploadProgress: currentAtt
                    ? (evt) => {
                          if (evt.total) {
                              setUploadProgress(Math.min(99, Math.round((evt.loaded * 100) / evt.total)));
                          }
                      }
                    : undefined,
            });

            if (res.data?.success && onNewMessageSent) {
                onNewMessageSent(res.data.message);
            }
        } catch (err) {
            console.error('Gagal mengirim pesan:', err);
            const serverMsg =
                err.response?.data?.errors?.attachment?.[0] ||
                err.response?.data?.message ||
                err.response?.data?.error ||
                (err.response?.status === 413
                    ? 'Ukuran file melebihi batas upload server (Nginx/PHP).'
                    : 'Gagal mengirim pesan. Silakan coba lagi.');
            setUploadError(serverMsg);
            if (currentText) setInputText(currentText);
            if (currentAtt) setAttachment(currentAtt);
        } finally {
            setIsSending(false);
            setUploadProgress(null);
        }
    };

    if (!activeConv) {
        return (
            <div className="flex-1 flex flex-col items-center justify-center text-slate-400 p-8 text-center bg-slate-50/60 h-full">
                <div className="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-500 flex items-center justify-center mb-3">
                    <MessageCircle className="w-7 h-7" />
                </div>
                <h4 className="text-sm font-bold text-slate-700">
                    Pilih Percakapan di Sidebar
                </h4>
                <p className="text-xs max-w-xs mt-1 text-slate-500 leading-relaxed">
                    Klik salah satu pelanggan di daftar antrean untuk mulai membalas pesan,
                    mengirim katalog produk, atau mencatat closing.
                </p>
                {onMobileBack && (
                    <button
                        type="button"
                        onClick={onMobileBack}
                        className="md:hidden mt-4 inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold cursor-pointer"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" />
                        <span>Buka Daftar Chat</span>
                    </button>
                )}
            </div>
        );
    }

    const isWonOrLost = activeConv.stageType === 'won' || activeConv.stageType === 'lost';

    return (
        <div className="flex-1 flex flex-col bg-white h-full overflow-hidden">
            {/* 1. Slim 1-Row Chat Header (56px, Responsive Mobile + Desktop) */}
            <div className="h-14 px-2.5 sm:px-4 border-b border-slate-200/80 bg-white flex items-center justify-between gap-2 sm:gap-3 shrink-0 z-20">
                {/* Left: Mobile Back + Avatar + Name + Compact Single-Line Meta */}
                <div className="flex items-center gap-2 sm:gap-2.5 min-w-0 flex-1">
                    {onMobileBack && (
                        <button
                            type="button"
                            onClick={onMobileBack}
                            className="md:hidden p-1.5 -ml-1 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors shrink-0 cursor-pointer"
                            title="Kembali ke daftar antrean chat"
                            aria-label="Kembali ke daftar chat"
                        >
                            <ArrowLeft className="w-4 h-4" />
                        </button>
                    )}

                    <div
                        className={`w-8 h-8 sm:w-9 sm:h-9 rounded-full flex items-center justify-center font-bold text-xs shrink-0 ${
                            activeConv.isGuest
                                ? 'bg-amber-100 text-amber-800'
                                : 'bg-indigo-100 text-indigo-700'
                        }`}
                    >
                        {activeConv.userInitial || 'P'}
                    </div>

                    <div className="min-w-0 flex-1">
                        <div className="flex items-center gap-1.5 sm:gap-2 min-w-0">
                            <h3 className="text-[13px] sm:text-[13.5px] font-bold text-slate-900 truncate leading-tight">
                                {activeConv.userName}
                            </h3>
                            {!activeConv.assignedToName ? (
                                <span className="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200/80 text-[10px] font-semibold shrink-0">
                                    <span className="w-1.5 h-1.5 rounded-full bg-amber-500" />
                                    Bebas
                                </span>
                            ) : !activeConv.isAssignedToMe ? (
                                <span className="hidden sm:inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-semibold shrink-0 truncate max-w-[110px]">
                                    CS: {activeConv.assignedToName}
                                </span>
                            ) : null}
                            {canToggleAi && (
                                <button
                                    type="button"
                                    onClick={() => onToggleAiPause?.()}
                                    title={
                                        activeConv.aiPaused
                                            ? `AI dijeda (${activeConv.aiPausedReason || 'manual'}). Klik untuk aktifkan kembali.`
                                            : 'AI aktif pada percakapan ini. Klik untuk jeda.'
                                    }
                                    className={`hidden md:inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold border transition-colors cursor-pointer shrink-0 ${
                                        activeConv.aiPaused
                                            ? 'bg-slate-100 text-slate-500 border-slate-200 hover:bg-slate-200'
                                            : 'bg-violet-50 text-violet-700 border-violet-200 hover:bg-violet-100'
                                    }`}
                                >
                                    <Sparkles className="w-2.5 h-2.5" />
                                    <span>{activeConv.aiPaused ? 'AI Dijeda' : 'AI Aktif'}</span>
                                </button>
                            )}
                        </div>

                        <div className="flex items-center gap-1.5 text-[10.5px] sm:text-[11px] text-slate-500 mt-0.5 min-w-0">
                            {activeConv.userPhone && (
                                <>
                                    <button
                                        type="button"
                                        onClick={handleCopyPhone}
                                        className="inline-flex items-center gap-1 font-mono text-slate-600 hover:text-indigo-600 transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                                        title="Klik untuk menyalin nomor HP"
                                    >
                                        <span>{activeConv.userPhone}</span>
                                        {copiedPhone ? (
                                            <Check className="w-3 h-3 text-emerald-600" />
                                        ) : (
                                            <Copy className="w-3 h-3 text-slate-400" />
                                        )}
                                    </button>
                                    <span className="text-slate-300 shrink-0 hidden sm:inline">•</span>
                                </>
                            )}
                            <span className={`${activeConv.userPhone ? 'hidden sm:inline-flex' : 'inline-flex'} items-center gap-1 truncate`}>
                                <Store className="w-3 h-3 text-slate-400 shrink-0" />
                                <span className="truncate font-medium text-slate-600">
                                    {activeConv.businessUnitName || 'Umum'}
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                {/* Right: Stage Dropdown (Desktop) + 1 Smart Primary CTA + Overflow Menu + Panel Toggle */}
                <div className="flex items-center gap-1 sm:gap-1.5 shrink-0">
                    {/* 1. Compact Stage Selector (tampil di header pada >= md, pindah ke sub-bar pada mobile) */}
                    {pipelineStages.length > 0 && (
                        <select
                            value={activeConv.stageId || ''}
                            disabled={isUpdatingStage}
                            onChange={(e) => onQuickStageChange?.(Number(e.target.value))}
                            title="Ubah tahap kualifikasi CRM Pipeline"
                            className={`hidden md:block max-w-[155px] px-2.5 py-1.5 rounded-lg text-xs font-semibold border outline-none cursor-pointer transition-colors disabled:opacity-60 truncate ${
                                activeConv.stageType === 'won'
                                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                    : activeConv.stageType === 'lost'
                                    ? 'bg-rose-50 border-rose-200 text-rose-700'
                                    : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100'
                            }`}
                        >
                            {!activeConv.stageId && <option value="">Tahap CRM...</option>}
                            {pipelineStages.map((st) => (
                                <option key={st.id} value={st.id}>
                                    {st.name}
                                </option>
                            ))}
                        </select>
                    )}

                    {/* 2. Smart Single Primary CTA */}
                    {!activeConv.assignedToName ? (
                        <button
                            type="button"
                            onClick={() => onClaimToggle?.('claim')}
                            className="px-2 sm:px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] sm:text-xs font-semibold flex items-center gap-1 sm:gap-1.5 transition-colors whitespace-nowrap cursor-pointer shadow-2xs"
                        >
                            <UserCheck className="w-3.5 h-3.5" />
                            <span className="sm:hidden">Ambil</span>
                            <span className="hidden sm:inline">Ambil Chat</span>
                        </button>
                    ) : isWonOrLost ? (
                        <button
                            type="button"
                            onClick={() => onCreateNewDeal?.()}
                            disabled={isUpdatingStage}
                            className="px-2 sm:px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] sm:text-xs font-semibold flex items-center gap-1 transition-colors whitespace-nowrap disabled:opacity-50 cursor-pointer shadow-2xs"
                            title="Buka peluang transaksi baru untuk pelanggan ini"
                        >
                            <Plus className="w-3.5 h-3.5" />
                            <span className="sm:hidden">Baru</span>
                            <span className="hidden sm:inline">Transaksi Baru</span>
                        </button>
                    ) : activeConv.isAssignedToMe ? (
                        <button
                            type="button"
                            onClick={onOpenClosingModal}
                            className="px-2 sm:px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] sm:text-xs font-semibold flex items-center gap-1 sm:gap-1.5 transition-colors whitespace-nowrap cursor-pointer shadow-2xs"
                        >
                            <CheckCircle2 className="w-3.5 h-3.5" />
                            <span className="sm:hidden">Closing</span>
                            <span className="hidden sm:inline">Closing Deal</span>
                        </button>
                    ) : (
                        <button
                            type="button"
                            onClick={onOpenClosingModal}
                            className="px-2 sm:px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors whitespace-nowrap cursor-pointer"
                            title="Catat Closing"
                        >
                            <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                            <span className="hidden sm:inline">Closing</span>
                        </button>
                    )}

                    {/* 3. Overflow Menu (WhatsApp, Release/Takeover, Closing) */}
                    <div className="relative" ref={menuRef}>
                        <button
                            type="button"
                            onClick={() => setIsMenuOpen((prev) => !prev)}
                            className={`p-1.5 rounded-lg border transition-colors cursor-pointer ${
                                isMenuOpen
                                    ? 'bg-slate-100 border-slate-300 text-slate-900'
                                    : 'bg-white border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50'
                            }`}
                            title="Aksi lainnya"
                        >
                            <MoreVertical className="w-4 h-4" />
                        </button>

                        {isMenuOpen && (
                            <div className="absolute right-0 mt-1.5 w-52 bg-white rounded-xl shadow-xl border border-slate-200/90 py-1 z-30">
                                {(activeConv.waFollowUp || activeConv.waUrl) && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsMenuOpen(false);
                                            if (onFollowUpWa && activeConv.waFollowUp) {
                                                onFollowUpWa(activeConv.waFollowUp);
                                            } else if (activeConv.waUrl) {
                                                window.open(activeConv.waUrl, '_blank', 'noopener,noreferrer');
                                            }
                                        }}
                                        className="w-full px-3 py-2 text-xs font-medium text-emerald-700 hover:bg-emerald-50 flex items-center gap-2 transition-colors text-left cursor-pointer"
                                    >
                                        <ExternalLink className="w-3.5 h-3.5 shrink-0" />
                                        <span>{getWaFollowUpLabel(activeConv.waFollowUp?.mode)}</span>
                                    </button>
                                )}

                                {!isWonOrLost && !activeConv.isAssignedToMe && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsMenuOpen(false);
                                            onOpenClosingModal?.();
                                        }}
                                        className="w-full px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                    >
                                        <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />
                                        <span>Catat Closing / Status</span>
                                    </button>
                                )}

                                {activeConv.isAssignedToMe ? (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsMenuOpen(false);
                                            onClaimToggle?.('release');
                                        }}
                                        className="w-full px-3 py-2 text-xs font-medium text-amber-700 hover:bg-amber-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                    >
                                        <UserMinus className="w-3.5 h-3.5" />
                                        <span>Lepas Handle Chat</span>
                                    </button>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsMenuOpen(false);
                                            onClaimToggle?.('claim');
                                        }}
                                        className="w-full px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                    >
                                        <UserCheck className="w-3.5 h-3.5" />
                                        <span>
                                            {activeConv.assignedToName
                                                ? 'Ambil Alih Handle'
                                                : 'Ambil Handle Chat'}
                                        </span>
                                    </button>
                                )}

                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsMenuOpen(false);
                                        onOpenHandoverModal?.();
                                    }}
                                    className="w-full px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                >
                                    <Repeat className="w-3.5 h-3.5" />
                                    <span>Oper ke CS Lain (Handover)</span>
                                </button>

                                {isWonOrLost && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsMenuOpen(false);
                                            onCreateNewDeal?.();
                                        }}
                                        className="w-full px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                    >
                                        <Plus className="w-3.5 h-3.5" />
                                        <span>Buka Transaksi Baru</span>
                                    </button>
                                )}

                                {canClearChat && (
                                    <>
                                        <div className="my-1 border-t border-slate-100" />
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsMenuOpen(false);
                                                onOpenClearMessages?.();
                                            }}
                                            className="w-full px-3 py-2 text-xs font-medium text-amber-700 hover:bg-amber-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                        >
                                            <Eraser className="w-3.5 h-3.5" />
                                            <span>Bersihkan Isi Pesan</span>
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsMenuOpen(false);
                                                onOpenDeleteConversation?.();
                                            }}
                                            className="w-full px-3 py-2 text-xs font-medium text-rose-700 hover:bg-rose-50 flex items-center gap-2 text-left transition-colors cursor-pointer"
                                        >
                                            <Trash2 className="w-3.5 h-3.5" />
                                            <span>Hapus Percakapan Ini</span>
                                        </button>
                                    </>
                                )}
                            </div>
                        )}
                    </div>

                    {/* 4. Toggle Right CRM Context Panel */}
                    <button
                        type="button"
                        onClick={onToggleCrmPanel}
                        className={`p-1.5 rounded-lg border transition-colors cursor-pointer ${
                            isCrmPanelOpen
                                ? 'bg-indigo-50 border-indigo-200 text-indigo-600'
                                : 'bg-white border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50'
                        }`}
                        title={
                            isCrmPanelOpen
                                ? 'Sembunyikan Panel Info CRM'
                                : 'Tampilkan Panel Info CRM'
                        }
                    >
                        {isCrmPanelOpen ? (
                            <PanelRightClose className="w-4 h-4" />
                        ) : (
                            <PanelRight className="w-4 h-4" />
                        )}
                    </button>
                </div>
            </div>

            {/* 1.2 Mobile Compact CRM Sub-Bar (< md): Stage Pipeline + Status CS + Toggle AI */}
            {(pipelineStages.length > 0 || canToggleAi || !activeConv.isAssignedToMe) && (
                <div className="md:hidden px-2.5 py-1.5 bg-slate-50/90 border-b border-slate-200/80 flex items-center justify-between gap-2 shrink-0">
                    <div className="flex items-center gap-1.5 min-w-0 flex-1">
                        {pipelineStages.length > 0 && (
                            <select
                                value={activeConv.stageId || ''}
                                disabled={isUpdatingStage}
                                onChange={(e) => onQuickStageChange?.(Number(e.target.value))}
                                title="Ubah tahap kualifikasi CRM Pipeline"
                                className={`min-w-0 max-w-[165px] px-2 py-1 rounded-lg text-[11px] font-semibold border outline-none cursor-pointer transition-colors disabled:opacity-60 truncate ${
                                    activeConv.stageType === 'won'
                                        ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                        : activeConv.stageType === 'lost'
                                        ? 'bg-rose-50 border-rose-200 text-rose-700'
                                        : 'bg-white border-slate-200 text-slate-700'
                                }`}
                            >
                                {!activeConv.stageId && <option value="">Tahap CRM...</option>}
                                {pipelineStages.map((st) => (
                                    <option key={st.id} value={st.id}>
                                        {st.name}
                                    </option>
                                ))}
                            </select>
                        )}
                        {!activeConv.assignedToName ? (
                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200/80 text-[10px] font-semibold shrink-0">
                                <span className="w-1.5 h-1.5 rounded-full bg-amber-500" />
                                Bebas
                            </span>
                        ) : !activeConv.isAssignedToMe ? (
                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-white border border-slate-200 text-slate-600 text-[10px] font-semibold truncate">
                                CS: {activeConv.assignedToName}
                            </span>
                        ) : null}
                    </div>
                    {canToggleAi && (
                        <button
                            type="button"
                            onClick={() => onToggleAiPause?.()}
                            className={`inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold border transition-colors cursor-pointer shrink-0 ${
                                activeConv.aiPaused
                                    ? 'bg-white text-slate-500 border-slate-200'
                                    : 'bg-violet-50 text-violet-700 border-violet-200'
                            }`}
                        >
                            <Sparkles className="w-2.5 h-2.5" />
                            <span>{activeConv.aiPaused ? 'AI Dijeda' : 'AI Aktif'}</span>
                        </button>
                    )}
                </div>
            )}

            {/* 1.5 Banner Konteks Produk / Unit Second yang Sedang Ditanyakan Pelanggan */}
            {activeConv?.product && (
                <div className="px-3 sm:px-4 py-2 bg-indigo-50/60 border-b border-indigo-100 flex items-center justify-between gap-2.5 sm:gap-3 shrink-0">
                    <div className="flex items-center gap-2.5 min-w-0 flex-1">
                        <img
                            src={activeConv.product.thumbnail || '/images/placeholder-product.png'}
                            alt={activeConv.product.name}
                            className="w-9 h-9 rounded-lg object-cover border border-indigo-100 bg-white shrink-0"
                        />
                        <div className="min-w-0 flex-1">
                            <div className="flex items-center gap-1.5 flex-wrap">
                                <span className="text-[11.5px] font-bold text-slate-900 truncate">
                                    {activeConv.product.name}
                                </span>
                                {activeConv.product.unit_code && (
                                    <span className="px-1.5 py-0.2 rounded bg-white border border-indigo-200 font-mono text-[9.5px] font-bold text-indigo-700 shrink-0">
                                        {activeConv.product.unit_code}
                                    </span>
                                )}
                                <span className="text-[11.5px] font-extrabold text-emerald-700 shrink-0">
                                    {activeConv.product.price}
                                </span>
                            </div>
                            <div className="flex items-center gap-1.5 mt-0.5 flex-wrap text-[10.5px]">
                                {(activeConv.product.imei || activeConv.product.masked_imei) ? (
                                    <button
                                        type="button"
                                        onClick={() => handleCopyContextImei(activeConv.product.imei || activeConv.product.masked_imei)}
                                        className="inline-flex items-center gap-1 px-1.5 py-0.2 rounded bg-amber-100/90 border border-amber-300/80 font-mono font-bold text-amber-900 hover:bg-amber-200/80 transition-colors cursor-pointer"
                                        title="Klik untuk menyalin IMEI"
                                    >
                                        <span>IMEI: {activeConv.product.imei || activeConv.product.masked_imei}</span>
                                        {copiedContextImei ? (
                                            <Check className="w-2.5 h-2.5 text-emerald-700" />
                                        ) : (
                                            <Copy className="w-2.5 h-2.5 text-amber-700" />
                                        )}
                                    </button>
                                ) : activeConv.product.isSecond ? (
                                    <span className="text-[10px] font-medium text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.2 rounded">
                                        SKU Second (tanpa unit_id spesifik)
                                    </span>
                                ) : null}
                                {activeConv.product.warehouseName && (
                                    <span className="text-slate-600 font-medium">
                                        • {activeConv.product.warehouseName}
                                    </span>
                                )}
                                {activeConv.product.batteryHealth && (
                                    <span className="text-sky-700 font-semibold">
                                        • BH {activeConv.product.batteryHealth}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {/* 2. Messages Stream Body */}
            <div className="flex-1 overflow-y-auto px-3 sm:px-5 py-3 sm:py-4 space-y-3.5 bg-slate-50/70">
                {timelineItems.length === 0 ? (
                    <div className="h-full flex flex-col items-center justify-center text-slate-400 text-xs">
                        <p>Belum ada riwayat pesan di ruang obrolan ini.</p>
                    </div>
                ) : (
                    timelineItems.map((entry) => {
                        if (entry.kind === 'assignment') {
                            const log = entry.data;
                            const badgeStyle =
                                log.action === 'released'
                                    ? 'bg-amber-50/90 border-amber-200/80 text-amber-800'
                                    : log.action === 'transferred'
                                    ? 'bg-indigo-50/90 border-indigo-200/80 text-indigo-800'
                                    : log.action === 'taken_over'
                                    ? 'bg-violet-50/90 border-violet-200/80 text-violet-800'
                                    : 'bg-slate-100/90 border-slate-200/90 text-slate-700';

                            return (
                                <div key={entry.key} className="flex justify-center my-1.5">
                                    <div
                                        className={`max-w-md px-3 py-1.5 rounded-xl border text-[11px] flex flex-col items-center gap-0.5 text-center shadow-2xs ${badgeStyle}`}
                                    >
                                        <div className="flex items-center justify-center gap-1.5 flex-wrap font-semibold">
                                            {log.action === 'released' ? (
                                                <UserMinus className="w-3 h-3 shrink-0" />
                                            ) : log.action === 'transferred' ? (
                                                <Repeat className="w-3 h-3 shrink-0" />
                                            ) : (
                                                <UserCheck className="w-3 h-3 shrink-0" />
                                            )}
                                            <span>{log.summary}</span>
                                            <span className="inline-flex items-center gap-0.5 opacity-70 font-normal">
                                                • <Clock className="w-2.5 h-2.5" /> {log.time || log.dateLabel}
                                            </span>
                                            <span className="px-1.5 py-0.2 rounded bg-white/70 border border-current/15 text-[9px] font-bold uppercase tracking-wider">
                                                Internal CS
                                            </span>
                                        </div>
                                        {log.note && (
                                            <p className="text-[10.5px] opacity-85 italic leading-snug">
                                                Catatan: {log.note}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            );
                        }

                        const msg = entry.data;
                        return (
                        <div
                            key={entry.key}
                            className={`flex flex-col ${
                                msg.isCs ? 'items-end' : 'items-start'
                            }`}
                        >
                            {/* Sender & Timestamp */}
                            <div className="flex items-center gap-1.5 mb-1 px-1">
                                <span
                                    className={`text-[10.5px] font-semibold ${
                                        msg.isCs ? 'text-indigo-600' : 'text-slate-600'
                                    }`}
                                >
                                    {msg.user}
                                </span>
                                {(msg.isAi || msg.metadata?.is_ai) && (
                                    <span className="px-1.5 py-0.2 rounded bg-violet-100 text-violet-700 border border-violet-200 text-[9px] font-extrabold uppercase tracking-wider">
                                        AI
                                    </span>
                                )}
                                <span className="text-[10px] text-slate-400">
                                    • {msg.time || msg.created_at}
                                </span>
                                {msg.isCs && msg.read_at && (
                                    <span
                                        className="text-[10px] text-emerald-500 font-bold"
                                        title="Dibaca pelanggan"
                                    >
                                        ✓✓
                                    </span>
                                )}
                            </div>

                            {/* Product Attachment Card */}
                            {msg.product && (
                                <div className="mb-1.5 p-2.5 bg-white border border-slate-200 rounded-xl shadow-2xs flex items-start gap-2.5 sm:gap-3 max-w-[88%] sm:max-w-sm">
                                    <img
                                        src={
                                            msg.product.thumbnail ||
                                            msg.product.image ||
                                            '/images/placeholder-product.png'
                                        }
                                        alt={msg.product.name}
                                        className="w-12 h-12 rounded-lg object-cover shrink-0 bg-slate-100 border border-slate-100"
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-1.5 flex-wrap">
                                            {msg.product.brand && (
                                                <span className="text-[10px] font-bold uppercase text-indigo-600">
                                                    {msg.product.brand}
                                                </span>
                                            )}
                                            {msg.product.unit_code && (
                                                <span className="px-1.5 py-0.2 rounded bg-indigo-50 border border-indigo-200 font-mono text-[9.5px] font-bold text-indigo-700">
                                                    {msg.product.unit_code}
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs font-bold text-slate-900 truncate">
                                            {msg.product.name}
                                        </p>
                                        <div className="flex items-center gap-1.5 mt-0.5 flex-wrap">
                                            <p className="text-xs font-extrabold text-emerald-600">
                                                {msg.product.formatted_price ||
                                                    (typeof msg.product.price === 'string' &&
                                                    msg.product.price.trim().toLowerCase().startsWith('rp')
                                                        ? msg.product.price
                                                        : `Rp ${Number(
                                                              msg.product.price || 0
                                                          ).toLocaleString('id-ID')}`)}
                                            </p>
                                            {msg.product.is_flash_sale && msg.product.formatted_original_price && (
                                                <span className="text-[10px] text-slate-400 line-through">
                                                    {msg.product.formatted_original_price}
                                                </span>
                                            )}
                                        </div>
                                        {(msg.product.imei || msg.product.masked_imei || msg.product.warehouse_name || msg.product.battery_health) && (
                                            <div className="flex items-center gap-1.5 mt-1 flex-wrap text-[10px]">
                                                {(msg.product.imei || msg.product.masked_imei) && (
                                                    <span className="px-1.5 py-0.2 rounded bg-amber-50 border border-amber-200/80 font-mono font-bold text-amber-800">
                                                        IMEI: {msg.product.imei || msg.product.masked_imei}
                                                    </span>
                                                )}
                                                {msg.product.warehouse_name && (
                                                    <span className="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-medium">
                                                        {msg.product.warehouse_name}
                                                    </span>
                                                )}
                                                {msg.product.battery_health && (
                                                    <span className="px-1.5 py-0.2 rounded bg-sky-50 border border-sky-200 text-sky-700 font-semibold">
                                                        BH {msg.product.battery_health}
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            )}

                            {/* File / Image Attachments */}
                            {msg.attachments && msg.attachments.length > 0 && (
                                <div className="mb-1.5 flex flex-wrap gap-2">
                                    {msg.attachments.map((att, aIdx) => {
                                        const attMime = att.mime || att.mime_type || att.mimeType || '';
                                        const attName = att.name || att.fileName || att.file_name || 'Dokumen';
                                        const isImg =
                                            att.isImage ||
                                            attMime.startsWith('image') ||
                                            /\.(jpg|jpeg|png|gif|webp)(\?|$)/i.test(att.url || '');
                                        const isVid =
                                            att.isVideo ||
                                            att.is_video ||
                                            attMime.startsWith('video/') ||
                                            /\.(mp4|mov|webm|m4v)(\?|$)/i.test(att.url || '');
                                        if (isVid) {
                                            return (
                                                <div
                                                    key={aIdx}
                                                    className="rounded-xl overflow-hidden border border-slate-200 bg-slate-950 max-w-[300px] w-full shadow-2xs"
                                                >
                                                    <video
                                                        src={att.url}
                                                        controls
                                                        playsInline
                                                        preload="metadata"
                                                        className="w-full max-h-64 bg-black block"
                                                    />
                                                    <div className="px-2.5 py-1.5 bg-white border-t border-slate-200 flex items-center justify-between gap-2 text-[11px]">
                                                        <span className="truncate text-slate-700 font-medium max-w-[180px]" title={attName}>
                                                            {attName}
                                                        </span>
                                                        <a
                                                            href={att.url}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="inline-flex items-center gap-1 text-indigo-600 hover:underline font-semibold shrink-0"
                                                            title="Buka atau unduh video"
                                                        >
                                                            <Download className="w-3 h-3" />
                                                            <span>Unduh</span>
                                                        </a>
                                                    </div>
                                                </div>
                                            );
                                        }
                                        return isImg ? (
                                            <a
                                                key={aIdx}
                                                href={att.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="block rounded-xl overflow-hidden border border-slate-200 max-w-xs shadow-2xs"
                                            >
                                                <img
                                                    src={att.url}
                                                    alt={attName}
                                                    className="max-h-52 object-cover hover:opacity-95 transition-opacity"
                                                />
                                            </a>
                                        ) : (
                                            <a
                                                key={aIdx}
                                                href={att.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="flex items-center gap-2 px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium text-indigo-600 hover:bg-indigo-50 transition-colors"
                                            >
                                                <FileText className="w-4 h-4 shrink-0" />
                                                <span className="truncate max-w-[180px]">
                                                    {attName}
                                                </span>
                                            </a>
                                        );
                                    })}
                                </div>
                            )}

                            {/* Message Bubble or Structured CRM Cards */}
                            {msg.metadata?.card_type === 'wa_closing_handoff' ? (
                                <div className="space-y-1.5 max-w-md">
                                    {msg.metadata?.handoff_source === 'ai' && (msg.text || msg.message) && (
                                        <div className="px-3.5 py-2.5 rounded-2xl bg-indigo-600 text-white rounded-tr-sm text-[12.5px] leading-relaxed whitespace-pre-line shadow-2xs">
                                            {msg.text || msg.message}
                                        </div>
                                    )}
                                    <div className="max-w-sm rounded-2xl border border-emerald-200 bg-white p-3.5 shadow-2xs space-y-2">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="inline-flex items-center gap-1 text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">
                                                <PhoneForwarded className="w-3.5 h-3.5" />
                                                {msg.metadata?.handoff_source === 'customer'
                                                    ? 'Pelanggan Lanjut ke WhatsApp'
                                                    : msg.metadata?.handoff_source === 'ai'
                                                        ? 'Handoff WhatsApp (AI CS)'
                                                        : 'Kartu Closing WhatsApp'}
                                            </span>
                                            <span className="px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 font-mono text-[10px] font-bold text-emerald-800">
                                                #{msg.metadata.ref_code}
                                            </span>
                                        </div>
                                        {msg.metadata.product_name && (
                                            <div className="text-xs font-extrabold text-slate-900 leading-snug">
                                                {msg.metadata.product_name}
                                            </div>
                                        )}
                                        {msg.metadata.formatted_price && (
                                            <div className="text-sm font-black text-emerald-700">
                                                {msg.metadata.formatted_price}
                                            </div>
                                        )}
                                        <div className="text-[11px] text-slate-600 space-y-0.5">
                                            {msg.metadata.branch_name && (
                                                <div>Cabang: <strong>{msg.metadata.branch_name}</strong></div>
                                            )}
                                            {msg.metadata.payment_method && (
                                                <div>Pembayaran: <strong>{msg.metadata.payment_method}</strong></div>
                                            )}
                                            {msg.metadata.fulfillment && (
                                                <div>Pengambilan: <strong>{msg.metadata.fulfillment}</strong></div>
                                            )}
                                            {msg.metadata.voucher_code && (
                                                <div>Voucher: <strong className="font-mono">{msg.metadata.voucher_code}</strong></div>
                                            )}
                                            {msg.metadata.notes && (
                                                <div>Catatan: {msg.metadata.notes}</div>
                                            )}
                                        </div>
                                        {Array.isArray(msg.metadata?.summary_preview) && msg.metadata.summary_preview.length > 0 && (
                                            <details className="rounded-xl bg-slate-50 border border-slate-200/80 px-2.5 py-1.5 text-[10.5px] text-slate-600">
                                                <summary className="font-bold text-slate-700 cursor-pointer select-none">
                                                    Ringkasan chat dikirim ({msg.metadata.summary_preview.length} pesan)
                                                </summary>
                                                <div className="mt-1.5 space-y-1">
                                                    {msg.metadata.summary_preview.map((turn, idx) => (
                                                        <div key={idx} className="leading-snug">
                                                            <strong className="text-slate-800">{turn.speaker}:</strong>{' '}
                                                            <span>{turn.text}</span>
                                                        </div>
                                                    ))}
                                                </div>
                                            </details>
                                        )}
                                        <div className="pt-1.5 border-t border-slate-100 text-[10px] text-slate-400 flex items-center justify-between gap-2 flex-wrap">
                                            <span>Tujuan: {msg.metadata.wa_label} ({msg.metadata.wa_phone})</span>
                                            {msg.metadata.target_type && (
                                                <span className={`px-1.5 py-0.5 rounded font-bold ${
                                                    msg.metadata.target_type === 'branch'
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-amber-50 text-amber-700'
                                                }`}>
                                                    {msg.metadata.target_type === 'branch' ? 'Cabang' : 'Fallback CS Pusat'}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                (msg.text || msg.message) && (
                                    <div
                                        className={`px-3 sm:px-3.5 py-2 sm:py-2.5 rounded-2xl max-w-[88%] sm:max-w-md text-[12.5px] leading-relaxed whitespace-pre-line break-words shadow-2xs ${
                                            msg.isCs
                                                ? 'bg-indigo-600 text-white rounded-tr-sm'
                                                : 'bg-white text-slate-800 border border-slate-200/80 rounded-tl-sm'
                                        }`}
                                    >
                                        {msg.text || msg.message}
                                    </div>
                                )
                            )}
                            {msg.metadata?.card_type === 'contact_request' && (
                                <div className="mt-1 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-50 border border-sky-200 text-[10px] font-bold text-sky-700">
                                    <UserPlus className="w-3 h-3" />
                                    <span>Form Permintaan No. WA &amp; Data Order terkirim ke pelanggan</span>
                                </div>
                            )}
                        </div>
                        );
                    })
                )}
                <div ref={messagesEndRef} />
            </div>

            {/* 3. Pre-send Attached Product / File Preview */}
            {(selectedProduct || attachment) && (
                <div className="px-4 py-2 bg-indigo-50/60 border-t border-indigo-100 flex items-center gap-2.5 shrink-0 flex-wrap">
                    {selectedProduct && (
                        <div className="flex items-center gap-2 bg-white px-2.5 py-1.5 rounded-xl border border-indigo-200 shadow-2xs">
                            <img
                                src={selectedProduct.thumbnail}
                                alt={selectedProduct.name}
                                className="w-7 h-7 rounded-lg object-cover"
                            />
                            <div className="text-[11px] min-w-0">
                                <span className="font-bold text-slate-800 truncate block max-w-[240px]">
                                    {selectedProduct.name}
                                </span>
                                <div className="flex items-center gap-1.5 flex-wrap">
                                    <span className="font-extrabold text-indigo-600">
                                        {selectedProduct.formatted_price}
                                    </span>
                                    {(selectedProduct.imei || selectedProduct.unit_code) && (
                                        <span className="font-mono text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1 rounded">
                                            {selectedProduct.imei || selectedProduct.unit_code}
                                        </span>
                                    )}
                                    {selectedProduct.warehouse_name && (
                                        <span className="text-[10px] text-slate-500">
                                            • {selectedProduct.warehouse_name}
                                        </span>
                                    )}
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={onRemoveProduct}
                                className="text-slate-400 hover:text-rose-500 ml-1 cursor-pointer"
                            >
                                <X className="w-3.5 h-3.5" />
                            </button>
                        </div>
                    )}

                    {attachment && (
                        <div className="flex items-center gap-2 bg-white px-2.5 py-1.5 rounded-xl border border-indigo-200 shadow-2xs">
                            {attachmentPreviewUrl ? (
                                <img
                                    src={attachmentPreviewUrl}
                                    alt={attachment.name}
                                    className="w-7 h-7 rounded-lg object-cover border border-slate-100"
                                />
                            ) : isVideoFile(attachment) ? (
                                <span className="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                    <Film className="w-4 h-4" />
                                </span>
                            ) : (
                                <ImageIcon className="w-4 h-4 text-indigo-600" />
                            )}
                            <div className="min-w-0">
                                <div className="text-[11px] font-medium text-slate-700 max-w-[200px] truncate">
                                    {attachment.name}
                                </div>
                                {attachment.size > 0 && (
                                    <div className="text-[9.5px] text-slate-400 font-semibold">
                                        {isVideoFile(attachment) ? 'Video • ' : ''}{formatFileSize(attachment.size)}
                                    </div>
                                )}
                            </div>
                            <button
                                type="button"
                                onClick={() => {
                                    setAttachment(null);
                                    setUploadError('');
                                    clearFileInput();
                                }}
                                className="text-slate-400 hover:text-rose-500 ml-1 cursor-pointer"
                            >
                                <X className="w-3.5 h-3.5" />
                            </button>
                        </div>
                    )}
                </div>
            )}

            {uploadProgress !== null && (
                <div className="px-3.5 py-1.5 bg-indigo-50/80 border-t border-indigo-100 flex items-center gap-2.5 shrink-0">
                    <Loader2 className="w-3.5 h-3.5 text-indigo-600 animate-spin shrink-0" />
                    <div className="flex-1 h-1.5 rounded-full bg-indigo-100 overflow-hidden">
                        <div
                            className="h-full bg-indigo-600 transition-all duration-150"
                            style={{ width: `${uploadProgress}%` }}
                        />
                    </div>
                    <span className="text-[10.5px] font-bold text-indigo-700 tabular-nums shrink-0">
                        Mengunggah {uploadProgress}%
                    </span>
                </div>
            )}

            {uploadError && (
                <div className="px-3.5 py-1.5 bg-rose-50 border-t border-rose-200 flex items-center justify-between gap-2 shrink-0">
                    <span className="text-[11px] font-semibold text-rose-700">{uploadError}</span>
                    <button
                        type="button"
                        onClick={() => setUploadError('')}
                        className="text-rose-400 hover:text-rose-700 p-0.5 cursor-pointer shrink-0"
                        title="Tutup pesan error"
                    >
                        <X className="w-3.5 h-3.5" />
                    </button>
                </div>
            )}

            {/* 4. 1-Row Modern Composer + Popover & Slash Command (/) Quick Replies */}
            <div className="px-2.5 sm:px-3.5 py-2 sm:py-2.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] bg-white border-t border-slate-200/80 shrink-0 relative" ref={qrPopoverRef}>
                {/* Popover Balas Cepat (dipicu tombol ⚡ atau ketik "/" di kotak pesan) */}
                {showQrPopover && (
                    <div className="absolute bottom-full left-2.5 right-2.5 sm:left-3.5 sm:right-3.5 mb-2 max-w-lg bg-white rounded-xl shadow-2xl border border-slate-200 overflow-hidden z-30">
                        <div className="px-3 py-2 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
                                <Zap className="w-3.5 h-3.5 text-amber-500" />
                                <span>
                                    {isSlashActive
                                        ? `Balas Cepat: /${slashMatch}`
                                        : 'Template Balas Cepat'}
                                </span>
                            </div>
                            <div className="flex items-center gap-2">
                                {canManageQuickReplies && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsQuickReplyOpen(false);
                                            onOpenQuickReplyManager?.();
                                        }}
                                        className="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 inline-flex items-center gap-1 cursor-pointer"
                                    >
                                        <Settings2 className="w-3 h-3" />
                                        <span>Kelola Template</span>
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsQuickReplyOpen(false);
                                        if (isSlashActive) setInputText('');
                                    }}
                                    className="text-slate-400 hover:text-slate-700 p-0.5 cursor-pointer"
                                >
                                    <X className="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        {!isSlashActive && (
                            <div className="p-2 border-b border-slate-100">
                                <div className="relative">
                                    <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        autoFocus
                                        value={quickReplySearch}
                                        onChange={(e) => setQuickReplySearch(e.target.value)}
                                        placeholder="Cari judul, /shortcut, atau isi balasan..."
                                        className="w-full pl-8 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>
                            </div>
                        )}

                        <div className="max-h-60 overflow-y-auto divide-y divide-slate-100">
                            {filteredQuickReplies.length === 0 ? (
                                <div className="p-4 text-center text-xs text-slate-400">
                                    Tidak ada template yang cocok.
                                </div>
                            ) : (
                                filteredQuickReplies.map((qr, idx) => {
                                    const isHighlighted = idx === highlightedQrIdx;
                                    const preview = resolveTemplateVariables(
                                        qr.message || qr.text || ''
                                    );
                                    return (
                                        <button
                                            key={qr.id || idx}
                                            type="button"
                                            onMouseEnter={() => setHighlightedQrIdx(idx)}
                                            onClick={() => handleSelectQuickReply(qr)}
                                            className={`w-full px-3 py-2 text-left transition-colors cursor-pointer ${
                                                isHighlighted ? 'bg-indigo-50/70' : 'hover:bg-slate-50'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-1.5 min-w-0">
                                                    <span className="text-xs font-semibold text-slate-900 truncate">
                                                        {qr.title || qr.label}
                                                    </span>
                                                    {qr.shortcut && (
                                                        <span className="px-1.5 py-0.2 rounded bg-indigo-100/80 text-indigo-700 font-mono text-[10px] font-bold shrink-0">
                                                            /{qr.shortcut}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="flex items-center gap-1.5 shrink-0">
                                                    {qr.businessUnitName && (
                                                        <span className="text-[10px] text-indigo-600 bg-indigo-50 px-1.5 py-0.2 rounded font-medium">
                                                            {qr.businessUnitName}
                                                        </span>
                                                    )}
                                                    {qr.category && (
                                                        <span className="text-[10px] text-slate-400">
                                                            {qr.category}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <p className="text-[11px] text-slate-500 truncate mt-0.5">
                                                {preview}
                                            </p>
                                        </button>
                                    );
                                })
                            )}
                        </div>

                        <div className="px-3 py-1.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400">
                            <span>Tips: Ketik "/" di kotak pesan untuk cari cepat</span>
                            <span>↑↓ pilih • Enter sisipkan</span>
                        </div>
                    </div>
                )}

                {aiDraftHint && (
                    <div className="mb-2 px-3 py-1.5 rounded-lg bg-violet-50 border border-violet-200/80 text-[11px] font-medium text-violet-800 flex items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1.5">
                            <Sparkles className="w-3.5 h-3.5 text-violet-600 shrink-0" />
                            <span>{aiDraftHint}</span>
                        </span>
                        <button
                            type="button"
                            onClick={() => setAiDraftHint('')}
                            className="text-violet-500 hover:text-violet-800 cursor-pointer"
                        >
                            <X className="w-3 h-3" />
                        </button>
                    </div>
                )}

                <form onSubmit={handleSend} className="flex items-end gap-1.5">
                    {/* Input file tetap ter-mount di luar popover agar onChange tidak hilang saat menu ditutup */}
                    <input
                        ref={fileInputRef}
                        type="file"
                        id="chat-file-input"
                        className="hidden"
                        accept={
                            videoEnabled
                                ? 'image/*,video/mp4,video/quicktime,video/webm,.mp4,.mov,.webm,.m4v,application/pdf'
                                : 'image/*,application/pdf'
                        }
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            if (file) {
                                const isVid = isVideoFile(file);
                                if (isVid && !videoEnabled) {
                                    setUploadError('Upload video sedang dinonaktifkan di Pengaturan CRM.');
                                    e.target.value = '';
                                    return;
                                }
                                const maxMb = isVid ? videoMaxMb : imageMaxMb;
                                if (file.size > maxMb * 1024 * 1024) {
                                    setUploadError(
                                        `Ukuran ${isVid ? 'video' : 'foto/PDF'} terlalu besar (${formatFileSize(file.size)}). Maksimal ${maxMb} MB.`
                                    );
                                    e.target.value = '';
                                    return;
                                }
                                setUploadError('');
                                setAttachment(file);
                            }
                            e.target.value = '';
                        }}
                    />

                    {/* Toolbar Ringkas (Opsi A): + Menu Aksi, AI Draft, Balas Cepat */}
                    <div className="flex items-center gap-1 shrink-0">
                        <div className="relative" ref={actionMenuRef}>
                            <button
                                type="button"
                                onClick={() => {
                                    setIsQuickReplyOpen(false);
                                    setIsActionMenuOpen((prev) => !prev);
                                }}
                                className={`h-10 w-10 flex items-center justify-center rounded-xl border transition-colors cursor-pointer ${
                                    isActionMenuOpen
                                        ? 'bg-indigo-600 border-indigo-600 text-white shadow-xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:text-indigo-600 hover:bg-slate-50'
                                }`}
                                title="Menu Aksi & Lampiran CS"
                                aria-expanded={isActionMenuOpen}
                            >
                                <Plus
                                    className={`w-4 h-4 transition-transform duration-150 ${
                                        isActionMenuOpen ? 'rotate-45' : ''
                                    }`}
                                />
                            </button>

                            {isActionMenuOpen && (
                                <div className="absolute bottom-full left-0 mb-2.5 w-[min(20rem,calc(100vw-1.25rem))] bg-white rounded-2xl shadow-2xl border border-slate-200 p-2.5 z-30">
                                    <div className="px-1.5 pb-2 mb-1.5 border-b border-slate-100 flex items-center justify-between">
                                        <span className="text-[11px] font-bold text-slate-700">
                                            Aksi &amp; Lampiran CS
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => setIsActionMenuOpen(false)}
                                            className="text-slate-400 hover:text-slate-700 p-0.5 cursor-pointer"
                                            title="Tutup menu"
                                        >
                                            <X className="w-3.5 h-3.5" />
                                        </button>
                                    </div>

                                    <div className="grid grid-cols-2 gap-1.5">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                fileInputRef.current?.click();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-slate-50 border border-transparent hover:border-slate-200 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                                                <Paperclip className="w-4 h-4" />
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                {videoEnabled ? 'Foto / Video / PDF' : 'Foto / PDF'}
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                onOpenProductPicker?.();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-indigo-50/70 border border-transparent hover:border-indigo-200/70 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                                <ShoppingBag className="w-4 h-4" />
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                Produk Katalog
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                onOpenVoucherModal?.();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-amber-50/70 border border-transparent hover:border-amber-200/70 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                                <Ticket className="w-4 h-4" />
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                Voucher Diskon
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                onOpenBuybackModal?.();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-emerald-50/70 border border-transparent hover:border-emerald-200/70 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                                <Calculator className="w-4 h-4" />
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                Simulasi Trade-In
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                onOpenWaHandoffModal?.();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-emerald-50/70 border border-transparent hover:border-emerald-200/70 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                                <PhoneForwarded className="w-4 h-4" />
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                Closing WhatsApp
                                            </span>
                                        </button>

                                        <button
                                            type="button"
                                            disabled={isSendingContactRequest}
                                            onClick={() => {
                                                setIsActionMenuOpen(false);
                                                onSendContactRequest?.();
                                            }}
                                            className="flex items-center gap-2.5 p-2 rounded-xl text-left hover:bg-sky-50/70 border border-transparent hover:border-sky-200/70 disabled:opacity-50 transition-colors cursor-pointer"
                                        >
                                            <span className="w-8 h-8 rounded-lg bg-sky-50 text-sky-700 flex items-center justify-center shrink-0">
                                                {isSendingContactRequest ? (
                                                    <Loader2 className="w-4 h-4 animate-spin" />
                                                ) : (
                                                    <UserPlus className="w-4 h-4" />
                                                )}
                                            </span>
                                            <span className="text-[11px] font-semibold text-slate-800 leading-tight">
                                                Minta Data &amp; WA
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>

                        {canUseAiDraft && (
                            <button
                                type="button"
                                disabled={isGeneratingDraft}
                                onClick={() => {
                                    setIsActionMenuOpen(false);
                                    handleGenerateAiDraft();
                                }}
                                className="h-10 w-10 flex items-center justify-center rounded-xl bg-violet-50 border border-violet-200 text-violet-700 hover:bg-violet-600 hover:text-white disabled:opacity-50 transition-colors cursor-pointer"
                                title="Buat Draft Balasan AI (berbasis database)"
                            >
                                {isGeneratingDraft ? (
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                ) : (
                                    <Sparkles className="w-4 h-4" />
                                )}
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={() => {
                                setIsActionMenuOpen(false);
                                setIsQuickReplyOpen((prev) => !prev);
                            }}
                            className={`h-10 w-10 flex items-center justify-center rounded-xl border transition-colors cursor-pointer ${
                                showQrPopover
                                    ? 'bg-indigo-50 border-indigo-200 text-indigo-600'
                                    : 'bg-white border-slate-200 text-slate-500 hover:text-indigo-600 hover:bg-slate-50'
                            }`}
                            title="Balas Cepat (atau ketik / di kolom pesan)"
                        >
                            <Zap className="w-4 h-4" />
                        </button>
                    </div>

                    {/* Textarea Auto-Expand (Mendukung "/", Shift+Enter Baris Baru & Ctrl+V Paste Screenshot) */}
                    <textarea
                        ref={inputRef}
                        rows={1}
                        value={inputText}
                        onChange={(e) => setInputText(e.target.value)}
                        onKeyDown={handleInputKeyDown}
                        onPaste={handlePaste}
                        placeholder='Ketik pesan atau "/" balas cepat...'
                        className="flex-1 min-w-0 min-h-[40px] px-3.5 py-2.5 bg-slate-100/90 border border-slate-200/80 rounded-xl text-sm sm:text-[13px] text-slate-800 placeholder-slate-400 focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500/30 transition-all outline-none resize-none max-h-32 overflow-y-auto leading-snug"
                    />

                    {/* Send Button */}
                    <button
                        type="submit"
                        disabled={isSending}
                        aria-label="Kirim pesan"
                        className="h-10 px-3 sm:px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl transition-colors flex items-center justify-center gap-1.5 disabled:opacity-50 cursor-pointer shrink-0"
                    >
                        {isSending ? (
                            <Loader2 className="w-4 h-4 animate-spin" />
                        ) : (
                            <>
                                <span className="hidden sm:inline">Kirim</span>
                                <Send className="w-4 h-4" />
                            </>
                        )}
                    </button>
                </form>
            </div>
        </div>
    );
}
