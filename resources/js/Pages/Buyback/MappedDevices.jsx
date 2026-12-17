import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import axios from 'axios';
import {
    Layers,
    Search,
    Download,
    Upload,
    Plus,
    Trash2,
    X,
    Store,
    Check,
    AlertCircle,
    CheckCircle2,
    Loader2,
    Sliders,
    FileText,
    Package,
} from 'lucide-react';

function formatRp(val) {
    const n = Number(val || 0);
    if (!Number.isFinite(n) || n <= 0) return 'Rp 0';
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

export default function BuybackMappedDevicesIndex({
    tiers = [],
    filters = {},
    activeBusinessUnitId = null,
    canSwitchBu = false,
}) {
    const { businessUnits } = usePage().props;

    const [tierSearch, setTierSearch] = useState(filters.search || '');
    const [selectedTierId, setSelectedTierId] = useState(tiers[0]?.id ?? null);
    const [toast, setToast] = useState(null);

    // Inline Assign SKU Picker
    const [skuSearch, setSkuSearch] = useState('');
    const [skuResults, setSkuResults] = useState([]);
    const [isSearchingSku, setIsSearchingSku] = useState(false);
    const [stagedProducts, setStagedProducts] = useState([]); // [{ id, item_no, name }]
    const [isAssigning, setIsAssigning] = useState(false);

    // Import Modal
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [importFile, setImportFile] = useState(null);
    const [isImporting, setIsImporting] = useState(false);
    const [importError, setImportError] = useState('');

    const searchTimerRef = useRef(null);

    const showToast = (message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4000);
    };

    const currentBu = useMemo(
        () => businessUnits?.find((b) => Number(b.id) === Number(activeBusinessUnitId)),
        [businessUnits, activeBusinessUnitId]
    );

    const filteredTiers = useMemo(() => {
        const q = tierSearch.trim().toLowerCase();
        if (!q) return tiers;
        return tiers.filter(
            (t) =>
                t.name.toLowerCase().includes(q) ||
                t.specific_devices?.some(
                    (d) =>
                        d.name.toLowerCase().includes(q) ||
                        (d.item_no && d.item_no.toLowerCase().includes(q))
                )
        );
    }, [tiers, tierSearch]);

    const activeTier = useMemo(
        () => filteredTiers.find((t) => Number(t.id) === Number(selectedTierId)) || filteredTiers[0] || null,
        [filteredTiers, selectedTierId]
    );

    useEffect(() => {
        if (tiers.length > 0 && !tiers.some((t) => Number(t.id) === Number(selectedTierId))) {
            setSelectedTierId(tiers[0].id);
        }
    }, [tiers, selectedTierId]);

    const handleSwitchBu = (newBuId) => {
        setStagedProducts([]);
        setSkuSearch('');
        setSkuResults([]);
        router.get('/crm/buyback/mapped-devices', { bu: newBuId, search: tierSearch || undefined }, { preserveState: false });
    };

    const handleSkuSearch = (q) => {
        setSkuSearch(q);
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        if (q.trim().length < 2) {
            setSkuResults([]);
            return;
        }
        searchTimerRef.current = setTimeout(async () => {
            setIsSearchingSku(true);
            try {
                const res = await axios.get('/crm/buyback/search-products', {
                    params: {
                        bu: activeBusinessUnitId,
                        q: q.trim(),
                        tier_id: activeTier?.id || undefined,
                        exclude_ids: [
                            ...(activeTier?.specific_devices?.map((d) => d.product_accurate_id) || []),
                            ...stagedProducts.map((p) => p.id),
                        ].join(','),
                    },
                });
                setSkuResults(res.data?.data || []);
            } catch {
                setSkuResults([]);
            } finally {
                setIsSearchingSku(false);
            }
        }, 300);
    };

    const stageProduct = (p) => {
        if (!stagedProducts.some((item) => item.id === p.id)) {
            setStagedProducts((prev) => [...prev, p]);
        }
        setSkuSearch('');
        setSkuResults([]);
    };

    const unstageProduct = (productId) => {
        setStagedProducts((prev) => prev.filter((p) => p.id !== productId));
    };

    const handleAssignStaged = async () => {
        if (!activeTier || stagedProducts.length === 0 || isAssigning) return;

        setIsAssigning(true);
        try {
            const res = await axios.post('/crm/buyback/mapped-devices/assign', {
                buyback_tier_id: activeTier.id,
                product_accurate_ids: stagedProducts.map((p) => p.id),
            });
            if (res.data?.success) {
                showToast(res.data.message || 'Perangkat berhasil dipetakan ke tier.', 'success');
                setStagedProducts([]);
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal memetakan SKU perangkat.', 'error');
        } finally {
            setIsAssigning(false);
        }
    };

    const handleRemoveMapping = async (mappingId, label) => {
        if (!window.confirm(`Hapus mapping perangkat "${label}" dari tier "${activeTier?.name}"?`)) {
            return;
        }
        try {
            const res = await axios.delete(`/crm/buyback/mapped-devices/${mappingId}`);
            if (res.data?.success) {
                showToast(res.data.message || 'Mapping berhasil dihapus.', 'success');
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal menghapus mapping perangkat.', 'error');
        }
    };

    const handleImportExcel = async (e) => {
        e.preventDefault();
        if (!importFile || isImporting) {
            setImportError('Pilih file Excel (.xlsx/.xls) terlebih dahulu.');
            return;
        }

        setIsImporting(true);
        setImportError('');

        const formData = new FormData();
        formData.append('file', importFile);

        try {
            const res = await axios.post('/crm/buyback/mapped-devices/import', formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            if (res.data?.success) {
                showToast(res.data.message || 'Data mapping perangkat berhasil diimport.', 'success');
                setImportFile(null);
                setIsImportOpen(false);
                router.reload({ preserveScroll: true });
            } else {
                setImportError(res.data?.message || 'Gagal memproses file Excel.');
            }
        } catch (err) {
            setImportError(err.response?.data?.message || err.response?.data?.errors?.file?.[0] || 'Gagal mengimport file Excel.');
        } finally {
            setIsImporting(false);
        }
    };

    return (
        <EcommerceLayout title="Mapping Perangkat ke Tier">
            <Head title="Mapping Perangkat ke Tier" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">
                {toast && (
                    <div
                        className={`p-3.5 rounded-xl border flex items-center gap-2.5 text-xs font-semibold ${
                            toast.type === 'success'
                                ? 'bg-[#EEF4F0] border-[#D3E3D8] text-[#3B6A53]'
                                : 'bg-[#FBF0ED] border-[#EED3CC] text-[#A84D3D]'
                        }`}
                    >
                        {toast.type === 'success' ? (
                            <CheckCircle2 className="w-4 h-4 shrink-0" />
                        ) : (
                            <AlertCircle className="w-4 h-4 shrink-0" />
                        )}
                        <span className="flex-1">{toast.message}</span>
                        <button type="button" onClick={() => setToast(null)} className="opacity-70 hover:opacity-100 cursor-pointer">
                            <X className="w-4 h-4" />
                        </button>
                    </div>
                )}

                {/* ─── Header ─── */}
                <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#FAF1EE] text-[#8F5343] border border-[#EBD6CE]">
                                <Layers className="w-3 h-3" />
                                Pemetaan Perangkat ↔ Buyback Tier
                            </span>
                            {currentBu && (
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]">
                                    <Store className="w-3 h-3" />
                                    SKU Search: {currentBu.name}
                                </span>
                            )}
                        </div>
                        <h1 className="font-editorial text-2xl font-medium text-[#1F242D] tracking-tight">
                            Mapping Perangkat Buyback
                        </h1>
                        <p className="text-xs sm:text-sm text-[#6E747F]">
                            Kelola daftar SKU atau kategori yang terhubung ke masing-masing Buyback Tier serta import/export Excel.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {canSwitchBu && businessUnits?.length > 1 && (
                            <select
                                value={activeBusinessUnitId || ''}
                                onChange={(e) => handleSwitchBu(e.target.value)}
                                className="px-3 py-2 rounded-xl border border-[#DBD7CC] bg-[#FAF9F5] text-xs font-semibold text-[#1F242D] focus:outline-none"
                            >
                                {businessUnits.map((bu) => (
                                    <option key={bu.id} value={bu.id}>
                                        BU: {bu.name}
                                    </option>
                                ))}
                            </select>
                        )}

                        <a
                            href="/crm/buyback/mapped-devices/export?template=1"
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white hover:bg-[#F5F3EC] text-[#4E545F] border border-[#DBD7CC] text-xs font-semibold"
                        >
                            <FileText className="w-3.5 h-3.5" />
                            <span>Template Excel</span>
                        </a>

                        <a
                            href="/crm/buyback/mapped-devices/export"
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#EEF4F0] hover:bg-[#E1EDE5] text-[#3B6A53] border border-[#D3E3D8] text-xs font-semibold"
                        >
                            <Download className="w-3.5 h-3.5" />
                            <span>Export Excel</span>
                        </a>

                        <button
                            type="button"
                            onClick={() => {
                                setImportError('');
                                setIsImportOpen(true);
                            }}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold shadow-xs cursor-pointer"
                        >
                            <Upload className="w-3.5 h-3.5" />
                            <span>Import Excel</span>
                        </button>
                    </div>
                </div>

                {/* ─── Master-Detail Grid ─── */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start pb-6">
                    {/* Left Column: Tiers List */}
                    <div className="lg:col-span-4 bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 space-y-3 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)]">
                        <div className="relative">
                            <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                value={tierSearch}
                                onChange={(e) => setTierSearch(e.target.value)}
                                placeholder="Cari tier atau nama SKU..."
                                className="w-full pl-9 pr-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs text-[#1F242D] focus:outline-none focus:bg-white"
                            />
                        </div>

                        <div className="space-y-1.5 max-h-[60vh] overflow-y-auto pr-0.5">
                            {filteredTiers.map((tier) => {
                                const isSelected = Number(tier.id) === Number(activeTier?.id);
                                return (
                                    <button
                                        key={tier.id}
                                        type="button"
                                        onClick={() => {
                                            setSelectedTierId(tier.id);
                                            setStagedProducts([]);
                                            setSkuResults([]);
                                        }}
                                        className={`w-full text-left p-3 rounded-xl border transition-all flex items-center justify-between gap-2 cursor-pointer ${
                                            isSelected
                                                ? 'bg-[#2C333F] text-[#FAF9F6] border-[#2C333F] shadow-xs'
                                                : 'bg-[#FAF9F5] hover:bg-white text-[#23272F] border-[#E6E3DA]'
                                        }`}
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="text-xs font-bold truncate">{tier.name}</div>
                                            <div className={`text-[10.5px] mt-0.5 ${isSelected ? 'text-[#DCD9CE]' : 'text-[#7A7E87]'}`}>
                                                {tier.specific_devices?.length || 0} SKU spesifik · {tier.generic_mappings?.length || 0} aturan generik
                                            </div>
                                        </div>
                                        <span
                                            className={`px-2 py-0.5 rounded-full text-[10.5px] font-bold shrink-0 ${
                                                isSelected
                                                    ? 'bg-white/15 text-white'
                                                    : 'bg-[#FAF1EE] text-[#8F5343] border border-[#EBD6CE]'
                                            }`}
                                        >
                                            {tier.devices_count}
                                        </span>
                                    </button>
                                );
                            })}

                            {filteredTiers.length === 0 && (
                                <div className="py-8 text-center text-xs text-[#7A7E87]">
                                    Tidak ada Buyback Tier ditemukan.
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Right Column: Active Tier Details & Add SKU */}
                    <div className="lg:col-span-8 bg-white/95 rounded-2xl border border-[#E6E3DA] p-5 space-y-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)]">
                        {activeTier ? (
                            <>
                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[#EFECE4]">
                                    <div>
                                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#8F5343]">
                                            Detail Mapping Tier Terpilih
                                        </span>
                                        <h2 className="font-editorial text-xl font-medium text-[#1F242D]">
                                            {activeTier.name}
                                        </h2>
                                    </div>
                                    <div className="flex items-center gap-2 text-xs text-[#5E646F]">
                                        <Sliders className="w-4 h-4 text-[#8F5343]" />
                                        <span>Total <strong>{activeTier.devices_count}</strong> aturan/SKU terhubung</span>
                                    </div>
                                </div>

                                {/* Generic Rules */}
                                {activeTier.generic_mappings?.length > 0 && (
                                    <div className="space-y-2">
                                        <div className="text-[11px] font-bold uppercase tracking-wider text-[#7A7E87]">
                                            Aturan Generik (OS / Kategori / Brand)
                                        </div>
                                        <div className="space-y-2">
                                            {activeTier.generic_mappings.map((gm) => (
                                                <div
                                                    key={gm.id}
                                                    className="p-3 rounded-xl bg-[#FAF9F5] border border-[#E6E3DA] flex items-center justify-between gap-3"
                                                >
                                                    <div className="flex flex-wrap gap-1.5 text-xs">
                                                        {gm.os_name && (
                                                            <span className="px-2 py-0.5 rounded-md bg-white border border-[#E2DFD5] text-[#55534B] font-medium">
                                                                OS: {gm.os_name}
                                                            </span>
                                                        )}
                                                        {gm.category_name && (
                                                            <span className="px-2 py-0.5 rounded-md bg-[#ECEFF5] border border-[#DCE2EC] text-[#455A7C] font-medium">
                                                                Kat: {gm.category_name}
                                                            </span>
                                                        )}
                                                        {gm.brand_name && (
                                                            <span className="px-2 py-0.5 rounded-md bg-[#FAF5EB] border border-[#EADBC0] text-[#8E6930] font-medium">
                                                                Brand: {gm.brand_name}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleRemoveMapping(gm.id, 'Aturan Generik Tier')}
                                                        className="p-1.5 rounded-lg text-[#A84D3D] hover:bg-[#FBF0ED] cursor-pointer"
                                                        title="Hapus aturan generik"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {/* Inline Add SKU Box */}
                                <div className="p-4 rounded-2xl bg-[#FAF9F5] border border-[#E6E3DA] space-y-3">
                                    <div className="text-xs font-bold text-[#1F242D]">
                                        + Tambahkan SKU Perangkat ke "{activeTier.name}"
                                    </div>
                                    <div className="relative">
                                        <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                                        <input
                                            type="text"
                                            value={skuSearch}
                                            onChange={(e) => handleSkuSearch(e.target.value)}
                                            placeholder="Ketik minimal 2 huruf nama HP atau SKU untuk ditambahkan..."
                                            className="w-full pl-9 pr-8 py-2 rounded-xl border border-[#E4E1D8] bg-white text-xs text-[#1F242D] focus:outline-none"
                                        />
                                        {isSearchingSku && (
                                            <Loader2 className="w-4 h-4 animate-spin text-[#455A7C] absolute right-3 top-1/2 -translate-y-1/2" />
                                        )}
                                    </div>

                                    {skuResults.length > 0 && (
                                        <div className="bg-white rounded-xl border border-[#E4E1D8] max-h-44 overflow-y-auto divide-y divide-[#EFECE4]">
                                            {skuResults.map((p) => (
                                                <button
                                                    key={p.id}
                                                    type="button"
                                                    onClick={() => stageProduct(p)}
                                                    className="w-full text-left px-3 py-2 hover:bg-[#FAF9F5] flex items-center justify-between gap-2 text-xs cursor-pointer"
                                                >
                                                    <span className="font-semibold text-[#1F242D] truncate">{p.name}</span>
                                                    <span className="text-[11px] font-mono text-[#7A7E87] shrink-0">{p.item_no}</span>
                                                </button>
                                            ))}
                                        </div>
                                    )}

                                    {stagedProducts.length > 0 && (
                                        <div className="space-y-2 pt-1">
                                            <div className="flex flex-wrap gap-1.5">
                                                {stagedProducts.map((p) => (
                                                    <span
                                                        key={p.id}
                                                        className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-[#DCE2EC] text-[11px] font-medium text-[#23272F]"
                                                    >
                                                        <span>{p.name} ({p.item_no})</span>
                                                        <button
                                                            type="button"
                                                            onClick={() => unstageProduct(p.id)}
                                                            className="text-[#A84D3D] cursor-pointer"
                                                        >
                                                            <X className="w-3 h-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                            <button
                                                type="button"
                                                disabled={isAssigning}
                                                onClick={handleAssignStaged}
                                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold cursor-pointer disabled:opacity-60"
                                            >
                                                {isAssigning ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Plus className="w-3.5 h-3.5" />}
                                                <span>Simpan Mapping ({stagedProducts.length} SKU)</span>
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {/* Mapped Specific SKUs Table */}
                                <div className="space-y-2">
                                    <div className="text-[11px] font-bold uppercase tracking-wider text-[#7A7E87]">
                                        Daftar SKU Spesifik Ter-mapping ({activeTier.specific_devices?.length || 0})
                                    </div>
                                    <div className="overflow-x-auto border border-[#E6E3DA] rounded-xl">
                                        <table className="w-full text-left border-collapse">
                                            <thead>
                                                <tr className="bg-[#FAF9F5] border-b border-[#E6E3DA] text-[10.5px] font-bold uppercase tracking-wider text-[#7A7E87]">
                                                    <th className="py-2.5 px-3.5">Perangkat &amp; SKU</th>
                                                    <th className="py-2.5 px-3.5 text-right">Harga Accurate</th>
                                                    <th className="py-2.5 px-3.5 text-right">Buy Price</th>
                                                    <th className="py-2.5 px-3.5 text-center">Hapus</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-[#EFECE4] text-xs">
                                                {(activeTier.specific_devices || []).map((dev) => (
                                                    <tr key={dev.id} className="hover:bg-[#FAF9F5]/80">
                                                        <td className="py-2.5 px-3.5">
                                                            <div className="font-semibold text-[#1F242D]">{dev.name}</div>
                                                            <div className="text-[11px] font-mono text-[#858890]">{dev.item_no}</div>
                                                        </td>
                                                        <td className="py-2.5 px-3.5 text-right text-[#5E646F] tabular-nums">
                                                            {formatRp(dev.base_price)}
                                                        </td>
                                                        <td className="py-2.5 px-3.5 text-right font-semibold text-[#3F6B56] tabular-nums">
                                                            {formatRp(dev.buy_price)}
                                                        </td>
                                                        <td className="py-2.5 px-3.5 text-center">
                                                            <button
                                                                type="button"
                                                                onClick={() => handleRemoveMapping(dev.id, dev.name)}
                                                                className="p-1.5 rounded-lg text-[#A84D3D] hover:bg-[#FBF0ED] cursor-pointer"
                                                                title="Hapus mapping SKU ini"
                                                            >
                                                                <Trash2 className="w-3.5 h-3.5" />
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))}

                                                {(!activeTier.specific_devices || activeTier.specific_devices.length === 0) && (
                                                    <tr>
                                                        <td colSpan={4} className="py-8 text-center text-xs text-[#858890]">
                                                            <div className="flex flex-col items-center gap-1.5">
                                                                <Package className="w-5 h-5 text-[#B6B9C0]" />
                                                                <span>Belum ada SKU spesifik yang dipetakan ke tier ini.</span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </>
                        ) : (
                            <div className="py-12 text-center text-sm text-[#7A7E87]">
                                Pilih atau buat Buyback Tier terlebih dahulu untuk mengelola pemetaan perangkat.
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* ─── Import Excel Mapping Modal ─── */}
            {isImportOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-[#1F242D]/35 backdrop-blur-[2px]" onClick={() => setIsImportOpen(false)} />
                    <form
                        onSubmit={handleImportExcel}
                        className="relative z-10 w-full max-w-md bg-white rounded-2xl border border-[#E4E1D8] shadow-2xl overflow-hidden"
                    >
                        <div className="px-5 py-4 border-b border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-between">
                            <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                Import Mapping Perangkat Excel
                            </h3>
                            <button
                                type="button"
                                onClick={() => setIsImportOpen(false)}
                                className="p-1.5 rounded-lg text-[#7A7E87] hover:text-[#1F242D] cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            {importError && (
                                <div className="p-3 rounded-xl bg-[#FBF0ED] border border-[#EED3CC] text-xs text-[#A84D3D] font-semibold">
                                    {importError}
                                </div>
                            )}

                            <div>
                                <label className="block text-xs font-bold text-[#23272F] mb-1.5">
                                    Pilih File Excel (.xlsx / .xls)
                                </label>
                                <input
                                    type="file"
                                    accept=".xlsx,.xls"
                                    onChange={(e) => setImportFile(e.target.files?.[0] || null)}
                                    className="block w-full text-xs text-[#4E545F] file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border file:border-[#DBD7CC] file:text-xs file:font-semibold file:bg-[#FAF9F5] file:text-[#1F242D] hover:file:bg-[#F0EFEA] cursor-pointer"
                                />
                            </div>
                        </div>

                        <div className="px-5 py-3.5 border-t border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setIsImportOpen(false)}
                                className="px-4 py-2 rounded-xl border border-[#DBD7CC] bg-white hover:bg-[#F0EFEA] text-xs font-semibold text-[#4E545F] cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isImporting || !importFile}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold disabled:opacity-60 cursor-pointer"
                            >
                                {isImporting ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Check className="w-3.5 h-3.5" />}
                                <span>Import Sekarang</span>
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </EcommerceLayout>
    );
}
