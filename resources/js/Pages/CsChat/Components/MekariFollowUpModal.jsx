import React, { useState, useEffect } from 'react';
import { X, Send, ExternalLink, Copy, Check, Loader2, MessageSquare } from 'lucide-react';
import axios from 'axios';
import { copyTextToClipboard } from '../utils/waFollowUp';

export default function MekariFollowUpModal({
    isOpen,
    onClose,
    waFollowUp = null,
    endpointUrl = null,
    onSent,
    onToast,
}) {
    const [topic, setTopic] = useState('');
    const [isSending, setIsSending] = useState(false);
    const [copiedPhone, setCopiedPhone] = useState(false);
    const [copiedDraft, setCopiedDraft] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    useEffect(() => {
        if (isOpen && waFollowUp) {
            setTopic(waFollowUp.topic || 'Konsultasi produk Syihab Store');
            setErrorMsg('');
            setCopiedPhone(false);
            setCopiedDraft(false);
        }
    }, [isOpen, waFollowUp]);

    if (!isOpen || !waFollowUp) return null;

    const handleSendTemplate = async (e) => {
        e.preventDefault();
        if (!endpointUrl || isSending) return;

        setIsSending(true);
        setErrorMsg('');
        try {
            const res = await axios.post(endpointUrl, {
                action: 'send_template',
                topic: topic.trim() || 'Konsultasi produk Syihab Store',
            });

            if (res.data?.success) {
                const openUrl = res.data.open_url || waFollowUp.mekariInboxUrl || 'https://chat.qontak.com/inbox-v2';
                if (!res.data.room_id && waFollowUp.phone) {
                    await copyTextToClipboard(waFollowUp.phone);
                }
                window.open(openUrl, '_blank', 'noopener,noreferrer');
                onToast?.(res.data.message || 'Template follow-up berhasil dikirim via Mekari Qontak!');
                onSent?.(res.data);
                onClose?.();
            } else {
                setErrorMsg(res.data?.message || 'Gagal mengirim template follow-up.');
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Gagal menghubungi API Mekari Qontak.');
        } finally {
            setIsSending(false);
        }
    };

    const handleOpenInboxOnly = async () => {
        const copied = await copyTextToClipboard(waFollowUp.phone);
        window.open(waFollowUp.mekariInboxUrl || 'https://chat.qontak.com/inbox-v2', '_blank', 'noopener,noreferrer');

        if (endpointUrl) {
            axios
                .post(endpointUrl, {
                    action: 'log_open',
                    topic: topic.trim() || 'Konsultasi produk Syihab Store',
                })
                .catch(() => {});
        }

        onToast?.(
            waFollowUp.qontakRoomId
                ? `Membuka room Mekari Qontak untuk ${waFollowUp.customerName}...`
                : copied
                ? `Nomor ${waFollowUp.phone} disalin! Tempel (Ctrl+V) di Inbox Mekari Qontak.`
                : `Membuka Inbox Mekari Qontak. Cari nomor: ${waFollowUp.phone}`
        );
        onClose?.();
    };

    const handleCopyPhone = async () => {
        if (await copyTextToClipboard(waFollowUp.phone)) {
            setCopiedPhone(true);
            setTimeout(() => setCopiedPhone(false), 2000);
        }
    };

    const handleCopyDraft = async () => {
        const preview = `Halo ${waFollowUp.customerName}, saya ${waFollowUp.csName || 'Admin CS'} dari Syihab Store. Terkait: ${topic.trim() || 'konsultasi produk'}.`;
        if (await copyTextToClipboard(preview)) {
            setCopiedDraft(true);
            setTimeout(() => setCopiedDraft(false), 2000);
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-2xs">
            <div className="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-md w-full overflow-hidden">
                <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-emerald-50/60">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0">
                            <MessageSquare className="w-4 h-4" />
                        </div>
                        <div>
                            <h3 className="text-sm font-bold text-slate-900">Follow-Up via Mekari Qontak</h3>
                            <p className="text-[11px] text-emerald-800/80">
                                Kirim template resmi dari nomor WA bersama tim CC
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white/80 cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <form onSubmit={handleSendTemplate} className="p-5 space-y-4">
                    <div className="rounded-xl bg-slate-50 border border-slate-200/80 p-3 flex items-center justify-between gap-2">
                        <div className="min-w-0">
                            <div className="text-xs font-bold text-slate-900 truncate">{waFollowUp.customerName}</div>
                            <div className="text-[11px] font-mono text-slate-600">{waFollowUp.phone}</div>
                        </div>
                        <button
                            type="button"
                            onClick={handleCopyPhone}
                            className="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 inline-flex items-center gap-1 cursor-pointer shrink-0"
                        >
                            {copiedPhone ? <Check className="w-3 h-3 text-emerald-600" /> : <Copy className="w-3 h-3" />}
                            <span>{copiedPhone ? 'Disalin' : 'Salin No.'}</span>
                        </button>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            Topik / Catatan Follow-Up <span className="font-normal text-slate-400">(parameter {'{{3}}'})</span>
                        </label>
                        <input
                            type="text"
                            value={topic}
                            onChange={(e) => setTopic(e.target.value)}
                            placeholder="Contoh: iPhone 15 128GB Black / konfirmasi DP"
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/15"
                        />
                    </div>

                    <div className="rounded-xl border border-slate-200/80 bg-white p-3 space-y-1.5">
                        <div className="flex items-center justify-between">
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-400">
                                Preview Parameter Template
                            </span>
                            <button
                                type="button"
                                onClick={handleCopyDraft}
                                className="text-[10.5px] font-semibold text-emerald-700 hover:underline inline-flex items-center gap-1 cursor-pointer"
                            >
                                {copiedDraft ? <Check className="w-3 h-3" /> : <Copy className="w-3 h-3" />}
                                <span>{copiedDraft ? 'Draft Disalin' : 'Salin Draft'}</span>
                            </button>
                        </div>
                        <div className="text-[11px] text-slate-600 space-y-0.5 leading-relaxed">
                            <div><strong className="text-slate-700">{'{{1}}'} Nama:</strong> {waFollowUp.customerName}</div>
                            <div><strong className="text-slate-700">{'{{2}}'} CS:</strong> {waFollowUp.csName || 'Admin CS'}</div>
                            <div><strong className="text-slate-700">{'{{3}}'} Topik:</strong> {topic.trim() || 'Konsultasi produk Syihab Store'}</div>
                        </div>
                    </div>

                    {errorMsg && (
                        <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-700 font-medium">
                            {errorMsg}
                        </div>
                    )}

                    <div className="space-y-2 pt-1">
                        <button
                            type="submit"
                            disabled={isSending}
                            className="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-bold inline-flex items-center justify-center gap-2 transition-colors cursor-pointer"
                        >
                            {isSending ? <Loader2 className="w-4 h-4 animate-spin" /> : <Send className="w-3.5 h-3.5" />}
                            <span>Kirim Template via Mekari &amp; Buka Inbox</span>
                        </button>

                        <button
                            type="button"
                            onClick={handleOpenInboxOnly}
                            className="w-full py-2 px-4 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                        >
                            <ExternalLink className="w-3.5 h-3.5" />
                            <span>
                                {waFollowUp.qontakRoomId
                                    ? 'Langsung Buka Room Mekari (Tanpa Kirim Template)'
                                    : 'Buka Inbox Mekari Saja (Copy Nomor)'}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
