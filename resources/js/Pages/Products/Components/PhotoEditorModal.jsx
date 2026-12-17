import React, { useState, useEffect } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import {
    X,
    Upload,
    Copy,
    Search,
    CheckSquare,
    Square,
    Loader2,
    Link2,
    Unlink,
    Trash2,
    Image as ImageIcon,
    AlertCircle,
} from 'lucide-react';

/**
 * Modal Kelola Foto Produk (Upload Cover & Galeri, Pinjam dari SKU Lain,
 * serta Tautkan Sekaligus ke SKU Memori Berbeda yang Model & Warnanya Sama tanpa duplikasi file R2).
 */
export default function PhotoEditorModal({ isOpen, product, onClose }) {
    const [coverFile, setCoverFile] = useState(null);
    const [coverPreview, setCoverPreview] = useState(null);
    const [galleryFiles, setGalleryFiles] = useState([]);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    // Pinjam dari SKU lain
    const [showSourcePicker, setShowSourcePicker] = useState(false);
    const [sourceSearch, setSourceSearch] = useState('');
    const [sourceOptions, setSourceOptions] = useState([]);
    const [loadingSources, setLoadingSources] = useState(false);
    const [isLinkingSource, setIsLinkingSource] = useState(false);

    // Terapkan ke SKU memori lain (warna & model sama)
    const [targetSearch, setTargetSearch] = useState('');
    const [targetOptions, setTargetOptions] = useState([]);
    const [loadingTargets, setLoadingTargets] = useState(false);
    const [selectedTargetIds, setSelectedTargetIds] = useState([]);

    useEffect(() => {
        if (!isOpen || !product) return;

        setCoverFile(null);
        setCoverPreview(product.has_custom_cover ? product.thumbnail : null);
        setGalleryFiles([]);
        setErrorMsg('');
        setSelectedTargetIds([]);
        setShowSourcePicker(false);
        setSourceSearch(product.default_photo_target_search || '');
        setTargetSearch(product.default_photo_target_search || '');
    }, [isOpen, product]);

    // Muat SKU sumber foto HD saat panel "Pakai Foto dari SKU Lain" dibuka
    useEffect(() => {
        if (!isOpen || !product || !showSourcePicker) return;

        let cancelled = false;
        const timer = setTimeout(async () => {
            setLoadingSources(true);
            try {
                const { data } = await axios.get('/crm/products/photo-sources', {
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

    // Muat kandidat SKU varian memori lain dengan model & warna yang sama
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
                const { data } = await axios.get(`/crm/products/${product.id}/photo-targets`, {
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

    const handleCoverChange = (e) => {
        const file = e.target.files?.[0];
        if (file) {
            setCoverFile(file);
            setCoverPreview(URL.createObjectURL(file));
        }
    };

    const handleRemoveCover = () => {
        if (confirm(`Hapus foto sampul milik '${product.name}'?`)) {
            router.delete(`/crm/products/${product.id}/cover`, {
                preserveScroll: true,
                onSuccess: () => {
                    setCoverPreview(null);
                    setCoverFile(null);
                    onClose();
                },
            });
        }
    };

    const handleRemoveGalleryItem = (mediaId) => {
        if (confirm('Hapus foto galeri ini?')) {
            router.delete(`/crm/products/${product.id}/gallery/${mediaId}`, {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        }
    };

    const handleLinkSource = (sourceId) => {
        setIsLinkingSource(true);
        setErrorMsg('');
        router.post(
            `/crm/products/${product.id}/link-photo-source`,
            { source_product_id: sourceId },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setIsLinkingSource(false);
                    onClose();
                },
                onError: (errs) => {
                    setIsLinkingSource(false);
                    setErrorMsg(String(Object.values(errs || {})[0] || 'Gagal menautkan foto SKU induk.'));
                },
            }
        );
    };

    const toggleTarget = (id) => {
        setSelectedTargetIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    const handleUnlinkTargetRow = async (e, targetId) => {
        e.stopPropagation();
        try {
            await axios.post(`/crm/products/${targetId}/link-photo-source`, {
                source_product_id: null,
            });
            setTargetOptions((prev) =>
                prev.map((opt) =>
                    opt.id === targetId
                        ? { ...opt, photo_status: 'empty', has_any_media: false, borrowed_from_name: null }
                        : opt
                )
            );
            router.reload({ only: ['products'], preserveScroll: true });
        } catch {
            setErrorMsg('Gagal melepas tautan foto pada SKU varian.');
        }
    };

    const selectTargets = (onlyWithoutAnyMedia) => {
        const ids = targetOptions
            .filter((opt) => (onlyWithoutAnyMedia ? !opt.has_any_media : true))
            .map((opt) => opt.id);
        setSelectedTargetIds(ids);
    };

    const canSubmit = Boolean(coverFile || galleryFiles.length > 0 || (selectedTargetIds.length > 0 && product.has_custom_cover));

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!canSubmit) return;

        setIsSubmitting(true);
        setErrorMsg('');

        const data = new FormData();
        if (coverFile) {
            data.append('coverPhoto', coverFile);
        }
        for (let i = 0; i < galleryFiles.length; i++) {
            data.append('galleryPhotos[]', galleryFiles[i]);
        }
        selectedTargetIds.forEach((id) => {
            data.append('target_ids[]', String(id));
        });

        router.post(`/crm/products/${product.id}/photos`, data, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSubmitting(false);
                onClose();
            },
            onError: (errs) => {
                setIsSubmitting(false);
                setErrorMsg(String(Object.values(errs || {})[0] || 'Gagal mengunggah foto.'));
            },
        });
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
            <div className="relative bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden">
                {/* Header */}
                <div className="flex items-start justify-between gap-3 p-5 border-b border-slate-100">
                    <div>
                        <h3 className="text-base font-black text-slate-900 tracking-tight flex items-center gap-2">
                            <ImageIcon className="w-5 h-5 text-purple-600" />
                            Kelola Foto Produk
                        </h3>
                        <p className="text-xs text-slate-500 mt-0.5 font-semibold">
                            {product.name}
                            {product.item_no && (
                                <span className="ml-1.5 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                    {product.item_no}
                                </span>
                            )}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Body */}
                <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-5 space-y-4">
                    {errorMsg && (
                        <div className="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 flex items-center gap-2">
                            <AlertCircle className="w-4 h-4 shrink-0" />
                            <span>{errorMsg}</span>
                        </div>
                    )}

                    {/* Status Pinjam / Peminjam */}
                    {product.is_borrowed_media && product.media_source_name && (
                        <div className="px-3.5 py-2.5 rounded-2xl bg-sky-50 border border-sky-200 flex flex-wrap items-center justify-between gap-2">
                            <div className="text-xs text-sky-900 flex items-center gap-2">
                                <Link2 className="w-4 h-4 text-sky-600 shrink-0" />
                                <span>
                                    Foto saat ini <strong>meminjam dari SKU</strong>:{' '}
                                    <span className="font-bold">{product.media_source_name}</span>
                                </span>
                            </div>
                            <button
                                type="button"
                                disabled={isLinkingSource}
                                onClick={() => handleLinkSource(null)}
                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-sky-300 hover:bg-sky-100 text-sky-800 text-[11px] font-bold transition-colors"
                            >
                                <Unlink className="w-3 h-3" />
                                Lepas Tautan
                            </button>
                        </div>
                    )}

                    {product.media_borrowers_count > 0 && (
                        <div className="px-3.5 py-2 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 font-semibold flex items-center gap-2">
                            <Link2 className="w-4 h-4 text-emerald-600 shrink-0" />
                            <span>
                                Foto SKU ini dipakai bersama oleh <strong>{product.media_borrowers_count} SKU varian memori lain</strong> (tanpa duplikasi storage).
                            </span>
                        </div>
                    )}

                    {/* Pinjam dari SKU Lain tanpa Upload Ulang */}
                    <div className="bg-slate-50 border border-slate-200/80 rounded-2xl p-3.5 space-y-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="text-xs text-slate-600">
                                <span className="font-bold text-slate-800">Sudah ada foto di memori lain?</span>{' '}
                                Pinjam langsung tanpa upload ulang ke R2.
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowSourcePicker((v) => !v)}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-[11px] font-bold transition-colors"
                            >
                                <Copy className="w-3.5 h-3.5" />
                                {showSourcePicker ? 'Tutup Pilihan SKU' : 'Pakai Foto dari SKU Lain'}
                            </button>
                        </div>

                        {showSourcePicker && (
                            <div className="pt-2 border-t border-slate-200 space-y-2">
                                <div className="relative">
                                    <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={sourceSearch}
                                        onChange={(e) => setSourceSearch(e.target.value)}
                                        placeholder="Cari SKU sumber berfoto HD (cth: IPHONE 17 PRO MAX ORANGE)..."
                                        className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 focus:ring-purple-500 focus:border-purple-500"
                                    />
                                </div>
                                <div className="max-h-44 overflow-y-auto space-y-1.5">
                                    {loadingSources ? (
                                        <div className="py-3 text-center text-xs text-slate-400">
                                            Mencari SKU berfoto HD...
                                        </div>
                                    ) : sourceOptions.length === 0 ? (
                                        <div className="py-3 text-center text-xs text-slate-400">
                                            Belum ada SKU lain yang memiliki foto terunggah cocok.
                                        </div>
                                    ) : (
                                        sourceOptions.map((src) => (
                                            <button
                                                key={src.id}
                                                type="button"
                                                disabled={isLinkingSource}
                                                onClick={() => handleLinkSource(src.id)}
                                                className="w-full text-left p-2 rounded-xl bg-white border border-slate-200 hover:border-purple-400 hover:bg-purple-50/40 flex items-center justify-between gap-2.5 transition-colors"
                                            >
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <img
                                                        src={src.thumbnail}
                                                        alt={src.name}
                                                        className="w-10 h-10 rounded-lg object-cover border border-slate-200 shrink-0"
                                                    />
                                                    <div className="min-w-0">
                                                        <div className="text-xs font-bold text-slate-800 truncate">{src.name}</div>
                                                        <div className="text-[10px] text-slate-400 font-mono">
                                                            {src.item_no} {src.gallery_count > 0 ? `• +${src.gallery_count} galeri` : ''}
                                                        </div>
                                                    </div>
                                                </div>
                                                <span className="shrink-0 px-2.5 py-1 rounded-lg bg-purple-100 text-purple-700 text-[10px] font-bold">
                                                    Gunakan Foto
                                                </span>
                                            </button>
                                        ))
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Sampul Utama */}
                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1.5">
                            Foto Sampul Utama (Cover)
                        </label>
                        <div className="flex items-center gap-3">
                            <div className="w-24 h-24 rounded-2xl bg-slate-100 overflow-hidden border border-slate-200 shrink-0 relative group">
                                <img
                                    src={coverPreview || product.thumbnail}
                                    alt="Cover"
                                    className="w-full h-full object-cover"
                                />
                                {product.has_own_media && (
                                    <button
                                        type="button"
                                        onClick={handleRemoveCover}
                                        className="absolute inset-0 bg-rose-600/80 text-white flex items-center justify-center text-xs font-bold opacity-0 group-hover:opacity-100 transition-opacity"
                                        title="Hapus sampul milik SKU ini"
                                    >
                                        Hapus
                                    </button>
                                )}
                            </div>
                            <div className="flex-1">
                                <input
                                    type="file"
                                    accept="image/*"
                                    onChange={handleCoverChange}
                                    className="text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100 cursor-pointer"
                                />
                                <p className="text-[10.5px] text-slate-400 mt-1">
                                    Upload file baru hanya dilakukan 1x. Format JPG/PNG/WebP maks. 10MB.
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Galeri Tambahan */}
                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1.5">
                            Foto Galeri Tambahan (Multiple)
                        </label>
                        {product.gallery?.length > 0 && (
                            <div className="grid grid-cols-5 gap-2 mb-2.5">
                                {product.gallery.map((g) => (
                                    <div key={g.id} className="relative aspect-square rounded-xl overflow-hidden border border-slate-200 group">
                                        <img src={g.url} alt="" className="w-full h-full object-cover" />
                                        {!g.is_borrowed && (
                                            <button
                                                type="button"
                                                onClick={() => handleRemoveGalleryItem(g.id)}
                                                className="absolute top-1 right-1 p-1 rounded-md bg-rose-600/90 text-white opacity-0 group-hover:opacity-100 transition-opacity"
                                                title="Hapus foto galeri"
                                            >
                                                <Trash2 className="w-3 h-3" />
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                        <input
                            type="file"
                            accept="image/*"
                            multiple
                            onChange={(e) => setGalleryFiles(Array.from(e.target.files || []))}
                            className="text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer"
                        />
                        {galleryFiles.length > 0 && (
                            <p className="text-[11px] text-purple-600 font-bold mt-1">
                                {galleryFiles.length} foto tambahan siap diunggah.
                            </p>
                        )}
                    </div>

                    {/* Terapkan ke SKU Memori Lain (Model & Warna Sama) */}
                    <div className="border-t border-slate-200 pt-4 space-y-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 className="text-xs font-black text-slate-800">
                                    Terapkan ke SKU Memori Lain (Model &amp; Warna Sama)
                                </h4>
                                <p className="text-[11px] text-slate-500">
                                    SKU yang dicentang otomatis memakai foto ini tanpa menggandakan file gambar di R2/server.
                                </p>
                            </div>
                            <span className="px-2 py-0.5 rounded-lg bg-purple-50 text-purple-700 text-[11px] font-bold">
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
                                    placeholder="Model + Warna (cth: IPHONE 17 PRO MAX ORANGE)"
                                    className="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 text-xs text-slate-800 focus:ring-purple-500 focus:border-purple-500"
                                />
                            </div>
                            <button
                                type="button"
                                onClick={() => selectTargets(true)}
                                className="px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition-colors"
                            >
                                Pilih yg Belum Ada Foto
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

                        <div className="max-h-44 overflow-y-auto border border-slate-200 rounded-2xl divide-y divide-slate-100">
                            {loadingTargets ? (
                                <div className="py-4 text-center text-xs text-slate-400">
                                    Mencari SKU varian warna yang sama...
                                </div>
                            ) : targetOptions.length === 0 ? (
                                <div className="py-4 text-center text-xs text-slate-400">
                                    Ketik model + warna di atas untuk mencari SKU memori lain.
                                </div>
                            ) : (
                                targetOptions.map((opt) => {
                                    const checked = selectedTargetIds.includes(opt.id);
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() => toggleTarget(opt.id)}
                                            className={`px-3 py-2 flex items-center justify-between gap-2 cursor-pointer transition-colors ${
                                                checked ? 'bg-purple-50/70' : 'hover:bg-slate-50'
                                            }`}
                                        >
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                {checked ? (
                                                    <CheckSquare className="w-4 h-4 text-purple-600 shrink-0" />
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
                                            {opt.photo_status === 'linked_here' ? (
                                                <div className="shrink-0 flex items-center gap-1.5">
                                                    <span className="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                                                        Sudah Tertaut
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={(e) => handleUnlinkTargetRow(e, opt.id)}
                                                        title="Lepas tautan foto dari SKU ini"
                                                        className="px-1.5 py-0.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10px] font-bold transition-colors"
                                                    >
                                                        Lepas
                                                    </button>
                                                </div>
                                            ) : opt.photo_status === 'own' ? (
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 text-[10px] font-bold">
                                                    Foto Sendiri
                                                </span>
                                            ) : opt.photo_status === 'borrowed' ? (
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 text-[10px] font-bold">
                                                    Pinjam Lain
                                                </span>
                                            ) : (
                                                <span className="shrink-0 px-2 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[10px] font-semibold">
                                                    Belum Ada
                                                </span>
                                            )}
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {/* Footer */}
                    <div className="flex items-center justify-between gap-2.5 pt-4 border-t border-slate-100">
                        <span className="text-[11px] text-slate-500">
                            {selectedTargetIds.length > 0
                                ? `Akan diterapkan ke SKU utama + ${selectedTargetIds.length} SKU memori lain.`
                                : 'Upload/kelola foto untuk SKU ini.'}
                        </span>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 text-xs font-bold transition-colors"
                            >
                                Tutup
                            </button>
                            <button
                                type="submit"
                                disabled={isSubmitting || !canSubmit}
                                className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 text-white text-xs font-bold shadow-md shadow-purple-500/20 disabled:opacity-50 transition-all"
                            >
                                {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                {!coverFile && galleryFiles.length === 0 && selectedTargetIds.length > 0
                                    ? 'Terapkan ke SKU Terpilih'
                                    : 'Simpan Foto'}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
}
