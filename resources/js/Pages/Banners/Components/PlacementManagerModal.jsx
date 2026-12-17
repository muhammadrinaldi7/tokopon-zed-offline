import React, { useState } from 'react';
import { createPortal } from 'react-dom';
import { router } from '@inertiajs/react';
import {
    X,
    Plus,
    Trash2,
    Edit2,
    Check,
    Copy,
    MapPin,
    Lock,
    Loader2,
    AlertCircle,
} from 'lucide-react';

function slugifyPlacementKey(text) {
    return String(text || '')
        .toLowerCase()
        .trim()
        .replace(/[\s\-]+/g, '_')
        .replace(/[^a-z0-9_]/g, '')
        .replace(/_+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 40);
}

/**
 * Modal Kelola Lokasi Penempatan (Section) Banner Dinamis di CRM.
 * Memungkinkan admin menambah section baru saat frontend memiliki area banner baru tanpa ubah kode backend.
 */
export default function PlacementManagerModal({ isOpen, placementOptions = [], onClose }) {
    const [label, setLabel] = useState('');
    const [keyInput, setKeyInput] = useState('');
    const [keyTouched, setKeyTouched] = useState(false);
    const [sizeHint, setSizeHint] = useState('');
    const [isAdding, setIsAdding] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    // Edit inline state
    const [editingKey, setEditingKey] = useState(null);
    const [editLabel, setEditLabel] = useState('');
    const [editSizeHint, setEditSizeHint] = useState('');
    const [isUpdating, setIsUpdating] = useState(false);

    // Copy feedback
    const [copiedKey, setCopiedKey] = useState('');

    if (!isOpen || typeof document === 'undefined') return null;

    const handleLabelChange = (val) => {
        setLabel(val);
        if (!keyTouched) {
            setKeyInput(slugifyPlacementKey(val));
        }
        setErrorMsg('');
    };

    const handleKeyChange = (val) => {
        setKeyTouched(true);
        setKeyInput(slugifyPlacementKey(val));
        setErrorMsg('');
    };

    const handleCreate = (e) => {
        e.preventDefault();
        const finalKey = slugifyPlacementKey(keyInput);
        if (!finalKey || finalKey.length < 2) {
            setErrorMsg('Kode section minimal 2 karakter (huruf/angka/underscore).');
            return;
        }
        if (!label.trim()) {
            setErrorMsg('Nama lokasi penempatan wajib diisi.');
            return;
        }

        setIsAdding(true);
        setErrorMsg('');
        router.post(
            '/crm/banners/placements',
            {
                key: finalKey,
                label: label.trim(),
                size_hint: sizeHint.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsAdding(false);
                    setLabel('');
                    setKeyInput('');
                    setKeyTouched(false);
                    setSizeHint('');
                },
                onError: (errs) => {
                    setIsAdding(false);
                    setErrorMsg(String(Object.values(errs || {})[0] || 'Gagal menambah lokasi section.'));
                },
            }
        );
    };

    const startEdit = (item) => {
        setEditingKey(item.value);
        setEditLabel(item.label || '');
        setEditSizeHint(item.size_hint || '');
        setErrorMsg('');
    };

    const handleSaveEdit = (itemKey) => {
        if (!editLabel.trim()) {
            setErrorMsg('Nama lokasi penempatan wajib diisi.');
            return;
        }

        setIsUpdating(true);
        setErrorMsg('');
        router.put(
            `/crm/banners/placements/${itemKey}`,
            {
                label: editLabel.trim(),
                size_hint: editSizeHint.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsUpdating(false);
                    setEditingKey(null);
                },
                onError: (errs) => {
                    setIsUpdating(false);
                    setErrorMsg(String(Object.values(errs || {})[0] || 'Gagal memperbarui lokasi.'));
                },
            }
        );
    };

    const handleDelete = (item) => {
        if (item.is_system) return;
        if ((item.banners_count || 0) > 0) {
            setErrorMsg(`Lokasi '${item.value}' masih dipakai oleh ${item.banners_count} banner.`);
            return;
        }
        if (!confirm(`Hapus lokasi section '${item.label}' (${item.value})?`)) return;

        setErrorMsg('');
        router.delete(`/crm/banners/placements/${item.value}`, {
            preserveScroll: true,
            onError: (errs) => {
                setErrorMsg(String(Object.values(errs || {})[0] || 'Gagal menghapus lokasi.'));
            },
        });
    };

    const handleCopyEndpoint = async (key) => {
        const text = `/api/v1/catalog/banners?placement=${key}&strict=1`;
        try {
            await navigator.clipboard.writeText(text);
            setCopiedKey(key);
            setTimeout(() => setCopiedKey(''), 1800);
        } catch {
            // Abaikan bila clipboard tidak diizinkan browser
        }
    };

    return createPortal(
        <div className="fixed inset-0 z-[80] flex items-center justify-center p-3 sm:p-4 bg-slate-900/50 backdrop-blur-xs">
            <div className="relative bg-white rounded-2xl sm:rounded-3xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[90dvh] flex flex-col overflow-hidden">
                {/* Header */}
                <div className="flex items-start justify-between gap-3 p-5 border-b border-slate-100">
                    <div className="flex items-start gap-2.5">
                        <span className="p-2 rounded-xl bg-blue-50 text-blue-600 mt-0.5">
                            <MapPin className="w-5 h-5" />
                        </span>
                        <div>
                            <h3 className="text-base font-black text-slate-900 tracking-tight">
                                Kelola Lokasi Penempatan (Section Banner)
                            </h3>
                            <p className="text-xs text-slate-500 mt-0.5">
                                Tambah kode section baru secara dinamis setiap kali ada posisi banner baru di web atau aplikasi mobile.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors shrink-0"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Body */}
                <div className="flex-1 overflow-y-auto p-5 space-y-5">
                    {errorMsg && (
                        <div className="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 flex items-center gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0" />
                            <span>{errorMsg}</span>
                        </div>
                    )}

                    {/* Form Tambah Lokasi Baru */}
                    <form onSubmit={handleCreate} className="bg-slate-50 border border-slate-200/80 rounded-2xl p-4 space-y-3">
                        <div className="text-xs font-black text-slate-800 flex items-center gap-1.5">
                            <Plus className="w-4 h-4 text-blue-600" />
                            Tambah Lokasi / Section Baru
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                    Nama Lokasi / Section *
                                </label>
                                <input
                                    type="text"
                                    value={label}
                                    onChange={(e) => handleLabelChange(e.target.value)}
                                    placeholder="cth: Banner Promo Tengah Beranda"
                                    className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:ring-blue-500 focus:border-blue-500"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                    Kode Key (untuk query API) *
                                </label>
                                <input
                                    type="text"
                                    value={keyInput}
                                    onChange={(e) => handleKeyChange(e.target.value)}
                                    placeholder="cth: home_promo_tengah"
                                    className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-mono text-xs text-slate-800 focus:ring-blue-500 focus:border-blue-500"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                            <div className="sm:col-span-2">
                                <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                    Catatan Ukuran / Rasio Ideal (Opsional)
                                </label>
                                <input
                                    type="text"
                                    value={sizeHint}
                                    onChange={(e) => setSizeHint(e.target.value)}
                                    placeholder="cth: 1200 x 400 px (Rasio 3:1 • Di bawah Flash Sale)"
                                    className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:ring-blue-500 focus:border-blue-500"
                                />
                            </div>
                            <button
                                type="submit"
                                disabled={isAdding}
                                className="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs disabled:opacity-50 transition-colors"
                            >
                                {isAdding ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Plus className="w-3.5 h-3.5" />}
                                Simpan Lokasi
                            </button>
                        </div>

                        {keyInput && (
                            <div className="text-[11px] text-slate-500">
                                Endpoint Frontend:{' '}
                                <code className="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-blue-700 font-mono">
                                    /api/v1/catalog/banners?placement={keyInput}&amp;strict=1
                                </code>
                            </div>
                        )}
                    </form>

                    {/* Daftar Lokasi Aktif */}
                    <div className="space-y-2">
                        <div className="text-xs font-black text-slate-700">
                            Daftar Lokasi Terdaftar ({placementOptions.length})
                        </div>

                        <div className="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                            {placementOptions.map((item) => {
                                const isEditing = editingKey === item.value;
                                return (
                                    <div key={item.value} className="p-3.5 bg-white hover:bg-slate-50/60 transition-colors">
                                        {isEditing ? (
                                            <div className="space-y-2.5">
                                                <div className="flex items-center gap-2">
                                                    <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] font-bold">
                                                        {item.value}
                                                    </span>
                                                    <span className="text-[11px] text-slate-400">Edit keterangan lokasi</span>
                                                </div>
                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <input
                                                        type="text"
                                                        value={editLabel}
                                                        onChange={(e) => setEditLabel(e.target.value)}
                                                        placeholder="Nama lokasi"
                                                        className="px-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                                                    />
                                                    <input
                                                        type="text"
                                                        value={editSizeHint}
                                                        onChange={(e) => setEditSizeHint(e.target.value)}
                                                        placeholder="Catatan ukuran (opsional)"
                                                        className="px-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-800"
                                                    />
                                                </div>
                                                <div className="flex items-center justify-end gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => setEditingKey(null)}
                                                        className="px-3 py-1 rounded-lg text-xs font-bold text-slate-600 hover:bg-slate-100"
                                                    >
                                                        Batal
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={isUpdating}
                                                        onClick={() => handleSaveEdit(item.value)}
                                                        className="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold disabled:opacity-50"
                                                    >
                                                        <Check className="w-3.5 h-3.5" />
                                                        Simpan
                                                    </button>
                                                </div>
                                            </div>
                                        ) : (
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-xs font-extrabold text-slate-900">
                                                            {item.label}
                                                        </span>
                                                        {item.is_system ? (
                                                            <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">
                                                                <Lock className="w-2.5 h-2.5" />
                                                                Bawaan
                                                            </span>
                                                        ) : (
                                                            <span className="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                                                Custom Section
                                                            </span>
                                                        )}
                                                        <span className="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                                                            {item.banners_count || 0} banner
                                                        </span>
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                                        <code className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px]">
                                                            placement={item.value}
                                                        </code>
                                                        {item.size_hint && (
                                                            <span>• {item.size_hint}</span>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="flex items-center gap-1 shrink-0">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleCopyEndpoint(item.value)}
                                                        title="Salin endpoint API untuk frontend"
                                                        className="px-2 py-1 rounded-lg bg-slate-100 hover:bg-blue-50 text-slate-600 hover:text-blue-700 text-[10px] font-bold inline-flex items-center gap-1 transition-colors"
                                                    >
                                                        {copiedKey === item.value ? (
                                                            <>
                                                                <Check className="w-3 h-3 text-emerald-600" />
                                                                <span className="text-emerald-700">Disalin</span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Copy className="w-3 h-3" />
                                                                <span>API</span>
                                                            </>
                                                        )}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => startEdit(item)}
                                                        title="Edit label / catatan ukuran"
                                                        className="p-1.5 rounded-lg text-slate-400 hover:text-blue-600 hover:bg-blue-50 transition-colors"
                                                    >
                                                        <Edit2 className="w-3.5 h-3.5" />
                                                    </button>
                                                    {!item.is_system && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDelete(item)}
                                                            disabled={(item.banners_count || 0) > 0}
                                                            title={
                                                                (item.banners_count || 0) > 0
                                                                    ? 'Pindahkan/hapus banner yang memakai lokasi ini dulu'
                                                                    : 'Hapus lokasi section'
                                                            }
                                                            className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 disabled:opacity-30 disabled:cursor-not-allowed transition-colors"
                                                        >
                                                            <Trash2 className="w-3.5 h-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>

                {/* Footer */}
                <div className="p-4 border-t border-slate-100 flex justify-end">
                    <button
                        type="button"
                        onClick={onClose}
                        className="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors"
                    >
                        Selesai
                    </button>
                </div>
            </div>
        </div>,
        document.body
    );
}
