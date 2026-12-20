import React, { useEffect, useMemo, useState } from 'react';
import axios from 'axios';
import {
    AlertCircle,
    Loader2,
    Repeat,
    Send,
    Users,
    X,
} from 'lucide-react';

const QUICK_HANDOVER_NOTES = [
    'Ganti shift — lanjut follow-up',
    'Menunggu bukti transfer pelanggan',
    'Butuh bantu cek stok cabang',
];

export default function HandoverShiftModal({
    isOpen,
    onClose,
    activeConv,
    csAgents = [],
    onTransferSuccess,
}) {
    const [targetUserId, setTargetUserId] = useState('');
    const [note, setNote] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    const selectableAgents = useMemo(() => {
        const list = Array.isArray(csAgents) ? csAgents : [];
        const currentAssigneeId = activeConv?.assignedToId ? Number(activeConv.assignedToId) : null;
        return list.filter((agent) => Number(agent.id) !== currentAssigneeId);
    }, [csAgents, activeConv?.assignedToId]);

    useEffect(() => {
        if (isOpen) {
            setTargetUserId(selectableAgents[0]?.id ? String(selectableAgents[0].id) : '');
            setNote('');
            setErrorMsg('');
        }
    }, [isOpen, activeConv?.id, selectableAgents]);

    if (!isOpen || !activeConv) return null;

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSubmitting) return;

        if (!targetUserId) {
            setErrorMsg('Pilih CS tujuan oper shift terlebih dahulu.');
            return;
        }

        setIsSubmitting(true);
        setErrorMsg('');

        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/transfer`, {
                to_user_id: Number(targetUserId),
                note: note.trim() || null,
            });

            if (res.data?.success) {
                onTransferSuccess?.(res.data);
                onClose?.();
            } else {
                setErrorMsg(res.data?.message || 'Gagal mengoper percakapan.');
            }
        } catch (err) {
            setErrorMsg(
                err.response?.data?.message || 'Gagal mengoper percakapan ke CS tujuan.'
            );
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[2px]">
            <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
                <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/70">
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-100 flex items-center justify-center shrink-0">
                            <Repeat className="w-4 h-4" />
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-sm font-extrabold text-slate-900 truncate">
                                Oper Handle / Handover Shift
                            </h3>
                            <p className="text-[11px] text-slate-500 truncate">
                                {activeConv.userName} · Tidak terlihat oleh pelanggan
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/60"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="p-5 space-y-4">
                    <div className="rounded-xl bg-slate-50 border border-slate-200/80 px-3 py-2 text-xs text-slate-600 flex items-center justify-between gap-2">
                        <span>Handle saat ini:</span>
                        <span className="font-bold text-slate-900">
                            {activeConv.assignedToName || 'Belum ditangani (Antrean Bebas)'}
                        </span>
                    </div>

                    <div className="space-y-1.5">
                        <label className="block text-xs font-bold text-slate-700">
                            Oper ke CS Tujuan <span className="text-rose-600">*</span>
                        </label>
                        {selectableAgents.length === 0 ? (
                            <div className="rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 text-xs text-amber-800 flex items-start gap-2">
                                <Users className="w-4 h-4 shrink-0 mt-0.5" />
                                <span>Tidak ada akun CS lain yang tersedia untuk menerima oper shift.</span>
                            </div>
                        ) : (
                            <select
                                value={targetUserId}
                                onChange={(e) => setTargetUserId(e.target.value)}
                                className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            >
                                <option value="">-- Pilih CS penerima --</option>
                                {selectableAgents.map((agent) => (
                                    <option key={agent.id} value={agent.id}>
                                        {agent.name}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>

                    <div className="space-y-1.5">
                        <label className="block text-xs font-bold text-slate-700">
                            Catatan Handover Internal (Opsional)
                        </label>
                        <div className="flex flex-wrap gap-1.5">
                            {QUICK_HANDOVER_NOTES.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => setNote(preset)}
                                    className="px-2 py-1 rounded-lg bg-slate-100 hover:bg-indigo-50 hover:text-indigo-700 text-[10.5px] font-semibold text-slate-600 transition-colors"
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>
                        <textarea
                            rows={3}
                            maxLength={500}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            placeholder="cth: Sudah sepakat harga iPhone 15, tinggal tunggu bukti transfer..."
                            className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                        />
                    </div>

                    {errorMsg && (
                        <div className="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 flex items-center gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0" />
                            <span>{errorMsg}</span>
                        </div>
                    )}

                    <div className="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            onClick={onClose}
                            className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={isSubmitting || selectableAgents.length === 0 || !targetUserId}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold disabled:opacity-50"
                        >
                            {isSubmitting ? (
                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                            ) : (
                                <Send className="w-3.5 h-3.5" />
                            )}
                            <span>Oper Handle Chat</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
