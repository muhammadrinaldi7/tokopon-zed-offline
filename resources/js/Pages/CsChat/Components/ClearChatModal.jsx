import React, { useState, useEffect } from 'react';
import { X, Trash2, Eraser, AlertTriangle, Loader2 } from 'lucide-react';
import axios from 'axios';

export default function ClearChatModal({
    mode = null, // 'clear_messages' | 'delete_conversation' | 'bulk_clear'
    activeConv = null,
    onClose,
    onSuccess,
}) {
    const [scope, setScope] = useState('closed_only');
    const [confirmText, setConfirmText] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    useEffect(() => {
        if (mode) {
            setScope('closed_only');
            setConfirmText('');
            setErrorMsg('');
            setIsSubmitting(false);
        }
    }, [mode, activeConv?.id]);

    if (!mode) return null;

    const isBulkAll = mode === 'bulk_clear' && scope === 'all';
    const isConfirmInvalid = isBulkAll && confirmText.trim().toUpperCase() !== 'HAPUS';

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSubmitting || isConfirmInvalid) return;

        setIsSubmitting(true);
        setErrorMsg('');

        try {
            let res;
            if (mode === 'clear_messages' && activeConv?.id) {
                res = await axios.post(`/crm/chat/${activeConv.id}/clear-messages`);
            } else if (mode === 'delete_conversation' && activeConv?.id) {
                res = await axios.delete(`/crm/chat/${activeConv.id}`);
            } else if (mode === 'bulk_clear') {
                res = await axios.post('/crm/chat/bulk-clear', {
                    scope,
                    ...(scope === 'all' ? { confirm_text: confirmText.trim() } : {}),
                });
            }

            if (res?.data?.success) {
                onSuccess?.(mode, res.data);
                onClose?.();
            } else {
                setErrorMsg(res?.data?.message || 'Gagal memproses permintaan.');
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Terjadi kesalahan saat membersihkan chat.');
        } finally {
            setIsSubmitting(false);
        }
    };

    const titles = {
        clear_messages: 'Bersihkan Isi Pesan',
        delete_conversation: 'Hapus Percakapan Ini',
        bulk_clear: 'Bersihkan Chat Massal',
    };

    const customerLabel = activeConv?.customerName || activeConv?.guestName || `#${activeConv?.id || ''}`;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
            <form
                onSubmit={handleSubmit}
                className="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-150"
            >
                <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                    <div className="flex items-center gap-2.5">
                        <span
                            className={`w-8 h-8 rounded-xl flex items-center justify-center ${
                                mode === 'clear_messages'
                                    ? 'bg-amber-100 text-amber-700'
                                    : 'bg-rose-100 text-rose-700'
                            }`}
                        >
                            {mode === 'clear_messages' ? (
                                <Eraser className="w-4 h-4" />
                            ) : (
                                <Trash2 className="w-4 h-4" />
                            )}
                        </span>
                        <h3 className="text-sm font-black text-slate-900">{titles[mode]}</h3>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={isSubmitting}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60 transition-colors cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <div className="p-5 space-y-4">
                    {mode === 'clear_messages' && (
                        <div className="text-xs text-slate-600 leading-relaxed space-y-2">
                            <p>
                                Seluruh isi pesan &amp; lampiran pada percakapan dengan{' '}
                                <strong className="text-slate-900">{customerLabel}</strong> akan dihapus permanen.
                            </p>
                            <p className="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-[11px]">
                                Data room percakapan, info kontak, dan histori Lead CRM tetap tersimpan.
                            </p>
                        </div>
                    )}

                    {mode === 'delete_conversation' && (
                        <div className="text-xs text-slate-600 leading-relaxed space-y-2">
                            <p>
                                Percakapan dengan <strong className="text-slate-900">{customerLabel}</strong> beserta
                                seluruh pesan &amp; lampirannya akan dihapus permanen.
                            </p>
                            <p className="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] flex items-start gap-2">
                                <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
                                <span>
                                    Tindakan ini tidak dapat dibatalkan. Data Lead CRM yang sudah terbentuk tetap aman
                                    (tautan percakapan dilepas).
                                </span>
                            </p>
                        </div>
                    )}

                    {mode === 'bulk_clear' && (
                        <div className="space-y-3">
                            <p className="text-xs text-slate-600">
                                Pilih cakupan percakapan yang ingin dibersihkan beserta seluruh pesan &amp; lampirannya:
                            </p>
                            <div className="space-y-2">
                                {[
                                    {
                                        key: 'closed_only',
                                        label: 'Hanya Chat Selesai / Closed',
                                        desc: 'Hapus chat berstatus Closed, Won, atau Lost saja.',
                                    },
                                    {
                                        key: 'guest_only',
                                        label: 'Hanya Chat Guest (Belum Login)',
                                        desc: 'Hapus percakapan dari pengunjung tamu tanpa akun.',
                                    },
                                    {
                                        key: 'all',
                                        label: 'Semua Percakapan',
                                        desc: 'Hapus seluruh riwayat chat CS (wajib konfirmasi HAPUS).',
                                    },
                                ].map((opt) => (
                                    <label
                                        key={opt.key}
                                        className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors ${
                                            scope === opt.key
                                                ? opt.key === 'all'
                                                    ? 'bg-rose-50 border-rose-300'
                                                    : 'bg-indigo-50/70 border-indigo-300'
                                                : 'bg-white border-slate-200 hover:bg-slate-50'
                                        }`}
                                    >
                                        <input
                                            type="radio"
                                            name="bulk_scope"
                                            value={opt.key}
                                            checked={scope === opt.key}
                                            onChange={() => {
                                                setScope(opt.key);
                                                setConfirmText('');
                                                setErrorMsg('');
                                            }}
                                            className="mt-0.5 text-rose-600 focus:ring-rose-500"
                                        />
                                        <div className="text-xs">
                                            <div className="font-bold text-slate-800">{opt.label}</div>
                                            <div className="text-[11px] text-slate-500 mt-0.5">{opt.desc}</div>
                                        </div>
                                    </label>
                                ))}
                            </div>

                            {isBulkAll && (
                                <div className="space-y-1.5 pt-1">
                                    <label className="block text-[11px] font-bold text-rose-700">
                                        Ketik <span className="font-mono bg-rose-100 px-1.5 py-0.5 rounded">HAPUS</span> untuk konfirmasi:
                                    </label>
                                    <input
                                        type="text"
                                        value={confirmText}
                                        onChange={(e) => setConfirmText(e.target.value)}
                                        placeholder="HAPUS"
                                        className="w-full px-3 py-2 text-xs font-mono uppercase rounded-xl border border-rose-300 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                        autoFocus
                                    />
                                </div>
                            )}
                        </div>
                    )}

                    {errorMsg && (
                        <div className="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                            {errorMsg}
                        </div>
                    )}
                </div>

                <div className="px-5 py-3.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={isSubmitting}
                        className="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-bold hover:bg-slate-100 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        disabled={isSubmitting || isConfirmInvalid}
                        className={`px-4 py-2 rounded-xl text-white text-xs font-bold inline-flex items-center gap-1.5 transition-colors disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer ${
                            mode === 'clear_messages'
                                ? 'bg-amber-600 hover:bg-amber-700'
                                : 'bg-rose-600 hover:bg-rose-700'
                        }`}
                    >
                        {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                        <span>
                            {mode === 'clear_messages'
                                ? 'Bersihkan Pesan'
                                : mode === 'delete_conversation'
                                    ? 'Hapus Percakapan'
                                    : 'Jalankan Pembersihan'}
                        </span>
                    </button>
                </div>
            </form>
        </div>
    );
}
