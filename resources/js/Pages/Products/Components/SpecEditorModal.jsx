import React, { useState, useEffect } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    X,
    Plus,
    Trash2,
    Copy,
    Sparkles,
    Search,
    CheckSquare,
    Square,
    Loader2,
    SlidersHorizontal,
    AlertCircle,
} from 'lucide-react';

const PRESET_LABELS = {
    smartphone: 'Smartphone',
    smartwatch: 'Smartwatch',
    tablet: 'Tablet',
    aksesoris: 'Aksesoris',
};

/**
 * Modal editor deskripsi & spesifikasi teknis produk, termasuk preset kategori,
 * salin dari SKU lain, dan penyalinan massal ke SKU varian sejenis.
 */
export default function SpecEditorModal({ isOpen, product, specPresets = {}, onClose }) {
    const [description, setDescription] = useState('');
    const [rows, setRows] = useState([{ key: '', value: '' }]);
    const [rowError, setRowError] = useState('');
    const [isSaving, setIsSaving] = useState(false);

    // Salin dari SKU sumber
    const [showSourcePicker, setShowSourcePicker] = useState(false);
    const [sourceSearch, setSourceSearch] = useState('');
    const [sourceOptions, setSourceOptions] = useState([]);
    const [loadingSources, setLoadingSources] = useState(false);

    // Salin ke SKU varian target
    const [targetSearch, setTargetSearch] = useState('');
    const [targetOptions, setTargetOptions] = useState([]);
    const [loadingTargets, setLoadingTargets] = useState(false);
    const [selectedTargetIds, setSelectedTargetIds] = useState([]);
    const [alsoCopyDescription, setAlsoCopyDescription] = useState(true);
    const [feedbackToast, setFeedbackToast] = useState('');

    useEffect(() => {
        if (!isOpen || !product) return;

        setDescription(product.description || '');
        const specEntries = Object.entries(product.specifications || {});
        setRows(
            specEntries.length > 0
                ? specEntries.map(([key, value]) => ({ key, value: String(value ?? '') }))
                : [{ key: '', value: '' }]
        );
        setRowError('');
        setFeedbackToast('');
        setSelectedTargetIds([]);
        setAlsoCopyDescription(true);
        setShowSourcePicker(false);
        setSourceSearch('');

        const initialTargetQuery = product.default_variant_search || '';
        setTargetSearch(initialTargetQuery);
    }, [isOpen, product]);

    // Muat kandidat SKU sumber saat picker dibuka atau query berubah
    useEffect(() => {
        if (!isOpen || !product || !showSourcePicker) return;

        let cancelled = false;
        const timer = setTimeout(async () => {
            setLoadingSources(true);
            try {
                const { data } = await axios.get('/crm/products/spec-sources', {
                    params: {
                        exclude_id: product.id,
                        search: sourceSearch,
                        brand: product.brand || '',
                    },
                });
                if (!cancelled) {
                    setSourceOptions(data.sources || []);
                }
            } catch {
                if (!cancelled) setSourceOptions([]);
            } finally {
                if (!cancelled) setLoadingSources(false);
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [isOpen, product, showSourcePicker, sourceSearch]);

    // Muat SKU varian target sesuai kata kunci pencarian
    useEffect(() => {
        if (!isOpen || !product) return;

        const trimmed = targetSearch.trim();
        if (!trimmed) {
            setTargetOptions([]);
            return;
        }

        let cancelled = false;
        const timer = setTimeout(async () => {
            setLoadingTargets(true);
            try {
                const { data } = await axios.get(`/crm/products/${product.id}/spec-targets`, {
                    params: { search: trimmed },
                });
                if (!cancelled) {
                    setTargetOptions(data.targets || []);
                }
            } catch {
                if (!cancelled) setTargetOptions([]);
            } finally {
                if (!cancelled) setLoadingTargets(false);
            }
        }, 250);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [isOpen, product, targetSearch]);

    if (!isOpen || !product) return null;

    const handleApplyPreset = (presetKey) => {
        const presetKeys = specPresets?.[presetKey] || [];
        if (presetKeys.length === 0) return;

        const nonEmptyRows = rows.filter(
            (r) => r.key.trim() !== '' || String(r.value).trim() !== ''
        );
        const existingLower = new Set(nonEmptyRows.map((r) => r.key.trim().toLowerCase()));

        presetKeys.forEach((label) => {
            if (!existingLower.has(label.toLowerCase())) {
                nonEmptyRows.push({ key: label, value: '' });
                existingLower.add(label.toLowerCase());
            }
        });

        setRows(nonEmptyRows.length > 0 ? nonEmptyRows : [{ key: '', value: '' }]);
        setRowError('');
    };

    const handleCopyFromSource = (source) => {
        const entries = Object.entries(source.specifications || {});
        if (entries.length === 0) return;

        setRows(entries.map(([key, value]) => ({ key, value: String(value ?? '') })));
        if (!description.trim() && source.description) {
            setDescription(source.description);
        }
        setRowError('');
        setFeedbackToast(`Spesifikasi dari "${source.name}" dimuat ke form.`);
        setShowSourcePicker(false);
    };

    const handleRowChange = (index, field, val) => {
        setRows((prev) => prev.map((r, i) => (i === index ? { ...r, [field]: val } : r)));
        setRowError('');
    };

    const handleAddRow = () => {
        setRows((prev) => [...prev, { key: '', value: '' }]);
    };

    const handleRemoveRow = (index) => {
        setRows((prev) => {
            const next = prev.filter((_, i) => i !== index);
            return next.length > 0 ? next : [{ key: '', value: '' }];
        });
        setRowError('');
    };

    const toggleTarget = (id) => {
        setSelectedTargetIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    const selectTargets = (onlyWithoutSpecs) => {
        const ids = targetOptions
            .filter((opt) => (onlyWithoutSpecs ? !opt.has_specs : true))
            .map((opt) => opt.id);
        setSelectedTargetIds(ids);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setRowError('');

        for (let i = 0; i < rows.length; i++) {
            const k = rows[i].key.trim();
            const v = String(rows[i].value ?? '').trim();
            if ((k !== '' && v === '') || (k === '' && v !== '')) {
                setRowError(`Baris #${i + 1}: Nama spesifikasi dan nilainya sama-sama harus diisi.`);
                return;
            }
        }

        setIsSaving(true);
        router.post(
            `/crm/products/${product.id}/specifications`,
            {
                description,
                rows,
                target_ids: selectedTargetIds,
                also_copy_description: alsoCopyDescription,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsSaving(false);
                    onClose();
                },
                onError: (errors) => {
                    setIsSaving(false);
                    const firstErr = Object.values(errors || {})[0];
                    if (firstErr) setRowError(String(firstErr));
                },
            }
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
            <div className="bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
                {/* Modal Header */}
                <div className="flex items-start justify-between gap-3 p-5 border-b border-slate-100">
                    <div className="flex items-start gap-2.5">
                        <span className="p-2 rounded-xl bg-indigo-50 text-indigo-600 mt-0.5">
                            <SlidersHorizontal className="w-5 h-5" />
                        </span>
                        <div>
                            <h3 className="font-black text-base text-slate-900 leading-snug">
                                Spesifikasi & Deskripsi Produk
                            </h3>
                            <p className="text-xs text-slate-500 mt-0.5">
                                <span className="font-bold text-slate-700">{product.name}</span>
                                {product.item_no && (
                                    <span className="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                        {product.item_no}
                                    </span>
                                )}
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-xl hover:bg-slate-100 text-slate-400 hover:text-slate-600 transition-colors"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Form Scrollable Body */}
                <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-5 space-y-5">
                    {feedbackToast && (
                        <div className="px-3.5 py-2 rounded-xl bg-indigo-50 border border-indigo-100 text-xs font-semibold text-indigo-700">
                            {feedbackToast}
                        </div>
                    )}

                    {/* Preset & Copy from Source Toolbar */}
                    <div className="bg-slate-50 border border-slate-200/80 rounded-2xl p-3.5 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-[11px] font-bold text-slate-500 flex items-center gap-1 mr-1">
                                    <Sparkles className="w-3.5 h-3.5 text-amber-500" />
                                    Preset Template:
                                </span>
                                {Object.keys(specPresets).map((key) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => handleApplyPreset(key)}
                                        className="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-indigo-400 hover:text-indigo-700 text-[11px] font-bold text-slate-700 transition-colors"
                                    >
                                        + {PRESET_LABELS[key] || key}
                                    </button>
                                ))}
                            </div>

                            <button
                                type="button"
                                onClick={() => setShowSourcePicker((v) => !v)}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold transition-colors"
                            >
                                <Copy className="w-3.5 h-3.5" />
                                {showSourcePicker ? 'Tutup Pilihan SKU' : 'Salin dari SKU Lain'}
                            </button>
                        </div>

                        {showSourcePicker && (
                            <div className="pt-2 border-t border-slate-200/80 space-y-2">
                                <div className="relative">
                                    <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={sourceSearch}
                                        onChange={(e) => setSourceSearch(e.target.value)}
                                        placeholder="Cari produk yang sudah terisi spesifikasinya (cth: iPhone 15, Samsung S24)..."
                                        className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                                    />
                                </div>
                                <div className="max-h-36 overflow-y-auto space-y-1">
                                    {loadingSources ? (
                                        <div className="py-3 text-center text-xs text-slate-400">
                                            Mencari SKU sumber...
                                        </div>
                                    ) : sourceOptions.length === 0 ? (
                                        <div className="py-3 text-center text-xs text-slate-400">
                                            Belum ada SKU lain yang memiliki spesifikasi cocok.
                                        </div>
                                    ) : (
                                        sourceOptions.map((src) => (
                                            <button
                                                key={src.id}
                                                type="button"
                                                onClick={() => handleCopyFromSource(src)}
                                                className="w-full text-left px-3 py-2 rounded-xl bg-white border border-slate-200 hover:border-indigo-400 hover:bg-indigo-50/40 flex items-center justify-between gap-2 transition-colors"
                                            >
                                                <div className="min-w-0">
                                                    <div className="text-xs font-bold text-slate-800 truncate">{src.name}</div>
                                                    <div className="text-[10px] text-slate-400 font-mono">
                                                        {src.item_no} {src.bu_code ? `• ${src.bu_code.toUpperCase()}` : ''}
                                                    </div>
                                                </div>
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                                                    Salin ({src.spec_count} item)
                                                </span>
                                            </button>
                                        ))
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Deskripsi Produk */}
                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1.5">
                            Deskripsi Singkat Produk <span className="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <textarea
                            rows={2}
                            value={description}
                            onChange={(e) => setDescription(e.target.value)}
                            placeholder="Ringkasan produk, garansi, kelengkapan unit, atau highlight utama..."
                            className="w-full rounded-xl border-slate-200 text-xs text-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                        />
                    </div>

                    {/* Baris Spesifikasi Key-Value */}
                    <div>
                        <div className="flex items-center justify-between mb-2">
                            <label className="text-xs font-bold text-slate-700">
                                Spesifikasi Teknis (Key &bull; Value)
                            </label>
                            <button
                                type="button"
                                onClick={handleAddRow}
                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors"
                            >
                                <Plus className="w-3.5 h-3.5" />
                                Tambah Baris
                            </button>
                        </div>

                        {rowError && (
                            <div className="mb-2.5 px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 flex items-center gap-2">
                                <AlertCircle className="w-4 h-4 shrink-0" />
                                <span>{rowError}</span>
                            </div>
                        )}

                        <div className="space-y-2">
                            {rows.map((row, idx) => (
                                <div key={idx} className="grid grid-cols-12 gap-2 items-center">
                                    <input
                                        type="text"
                                        value={row.key}
                                        onChange={(e) => handleRowChange(idx, 'key', e.target.value)}
                                        placeholder="Atribut (cth: Layar)"
                                        className="col-span-5 rounded-xl border-slate-200 text-xs text-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                                    />
                                    <input
                                        type="text"
                                        value={row.value}
                                        onChange={(e) => handleRowChange(idx, 'value', e.target.value)}
                                        placeholder="Nilai (cth: 6.1&quot; Super Retina XDR OLED)"
                                        className="col-span-6 rounded-xl border-slate-200 text-xs text-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => handleRemoveRow(idx)}
                                        title="Hapus baris"
                                        className="col-span-1 p-2 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors"
                                    >
                                        <Trash2 className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            ))}
                        </div>
                    </div>

                    {/* Salin Massal ke SKU Varian Sejenis */}
                    <div className="border-t border-slate-200 pt-4 space-y-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 className="text-xs font-black text-slate-800">
                                    Salin Sekaligus ke SKU Varian Sejenis
                                </h4>
                                <p className="text-[11px] text-slate-500">
                                    Centang varian warna atau kapasitas memori lain dari produk ini agar tidak perlu input ulang.
                                </p>
                            </div>
                            <span className="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 text-[11px] font-bold">
                                {selectedTargetIds.length} SKU dipilih
                            </span>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative flex-1 min-w-[200px]">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={targetSearch}
                                    onChange={(e) => setTargetSearch(e.target.value)}
                                    placeholder="Kata kunci model (cth: IPHONE 15)"
                                    className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-800 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                            </div>
                            <button
                                type="button"
                                onClick={() => selectTargets(true)}
                                className="px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors"
                            >
                                Pilih yg Belum Ada Spec
                            </button>
                            <button
                                type="button"
                                onClick={() => selectTargets(false)}
                                className="px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition-colors"
                            >
                                Pilih Semua
                            </button>
                            {selectedTargetIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedTargetIds([])}
                                    className="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition-colors"
                                >
                                    Kosongkan
                                </button>
                            )}
                        </div>

                        <label className="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                checked={alsoCopyDescription}
                                onChange={(e) => setAlsoCopyDescription(e.target.checked)}
                                className="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300"
                            />
                            <span>Ikut salin deskripsi produk ke SKU varian terpilih</span>
                        </label>

                        <div className="max-h-44 overflow-y-auto border border-slate-200 rounded-2xl divide-y divide-slate-100">
                            {loadingTargets ? (
                                <div className="py-4 text-center text-xs text-slate-400">
                                    Memuat daftar SKU varian...
                                </div>
                            ) : targetOptions.length === 0 ? (
                                <div className="py-4 text-center text-xs text-slate-400">
                                    Ketik kata kunci model di atas untuk mencari SKU varian lain.
                                </div>
                            ) : (
                                targetOptions.map((opt) => {
                                    const checked = selectedTargetIds.includes(opt.id);
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() => toggleTarget(opt.id)}
                                            className={`px-3 py-2 flex items-center justify-between gap-2 cursor-pointer transition-colors ${
                                                checked ? 'bg-indigo-50/70' : 'hover:bg-slate-50'
                                            }`}
                                        >
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                {checked ? (
                                                    <CheckSquare className="w-4 h-4 text-indigo-600 shrink-0" />
                                                ) : (
                                                    <Square className="w-4 h-4 text-slate-300 shrink-0" />
                                                )}
                                                <div className="min-w-0">
                                                    <div className="text-xs font-bold text-slate-800 truncate">{opt.name}</div>
                                                    <div className="text-[10px] text-slate-400 font-mono">
                                                        {opt.item_no} {opt.bu_code ? `• ${opt.bu_code.toUpperCase()}` : ''}
                                                    </div>
                                                </div>
                                            </div>
                                            {opt.has_specs ? (
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-bold">
                                                    Sudah ada ({opt.spec_count})
                                                </span>
                                            ) : (
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[10px] font-semibold">
                                                    Kosong
                                                </span>
                                            )}
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {/* Footer Buttons */}
                    <div className="flex items-center justify-between gap-3 pt-4 border-t border-slate-100">
                        <span className="text-[11px] text-slate-500">
                            {selectedTargetIds.length > 0
                                ? `Akan menyimpan ke 1 SKU utama + ${selectedTargetIds.length} SKU varian.`
                                : 'Menyimpan ke SKU produk ini saja.'}
                        </span>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 text-xs font-bold transition-colors"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isSaving}
                                className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-700 hover:to-purple-700 text-white text-xs font-bold shadow-md shadow-indigo-500/20 disabled:opacity-50 transition-all"
                            >
                                {isSaving && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                Simpan Spesifikasi
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
}
