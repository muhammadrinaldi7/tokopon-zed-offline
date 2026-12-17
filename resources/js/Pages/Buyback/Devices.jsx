import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import axios from 'axios';
import {
    Search,
    Download,
    Upload,
    Edit2,
    Check,
    X,
    Store,
    Repeat,
    Tag,
    Package,
    AlertCircle,
    CheckCircle2,
    FileText,
    Loader2,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
} from 'lucide-react';

function formatRp(val) {
    const n = Number(val || 0);
    if (!Number.isFinite(n) || n <= 0) return 'Rp 0';
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

function parseDigits(raw) {
    const digits = String(raw ?? '').replace(/[^0-9]/g, '');
    return digits === '' ? 0 : parseInt(digits, 10);
}

export default function BuybackDevicesIndex({
    devices = { data: [] },
    stats = {},
    filterOptions = {},
    filters = {},
    activeBusinessUnitId = null,
    canSwitchBu = false,
}) {
    const { businessUnits } = usePage().props;

    const [localSearch, setLocalSearch] = useState(filters.search || '');
    const [brand, setBrand] = useState(filters.brand || '');
    const [category, setCategory] = useState(filters.category || '');
    const [proyek, setProyek] = useState(filters.proyek || '');
    const [os, setOs] = useState(filters.os || '');
    const [priceStatus, setPriceStatus] = useState(filters.price_status || 'all');

    const [toast, setToast] = useState(null);

    // Edit Price Modal State
    const [editingDevice, setEditingDevice] = useState(null);
    const [editBuyPrice, setEditBuyPrice] = useState('0');
    const [editCustomSellPrice, setEditCustomSellPrice] = useState('0');
    const [applyToColorGroup, setApplyToColorGroup] = useState(false);
    const [isSavingEdit, setIsSavingEdit] = useState(false);
    const [editError, setEditError] = useState('');

    // Import Modal State
    const [isImportOpen, setIsImportOpen] = useState(false);
    const [importFile, setImportFile] = useState(null);
    const [syncColorGroupOnImport, setSyncColorGroupOnImport] = useState(false);
    const [isImporting, setIsImporting] = useState(false);
    const [importError, setImportError] = useState('');
    const [importSummary, setImportSummary] = useState(null);

    const searchTimerRef = useRef(null);

    const showToast = (message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4500);
    };

    const currentBu = useMemo(
        () => businessUnits?.find((b) => Number(b.id) === Number(activeBusinessUnitId)),
        [businessUnits, activeBusinessUnitId]
    );

    const applyFilters = (overrides = {}) => {
        const next = {
            bu: activeBusinessUnitId,
            search: localSearch,
            brand,
            category,
            proyek,
            os,
            price_status: priceStatus,
            ...overrides,
        };

        const cleaned = {};
        Object.entries(next).forEach(([k, v]) => {
            if (v !== null && v !== undefined && String(v).trim() !== '' && !(k === 'price_status' && v === 'all')) {
                cleaned[k] = v;
            }
        });

        router.get('/crm/buyback/devices', cleaned, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    useEffect(() => {
        return () => {
            if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        };
    }, []);

    const handleSearchChange = (val) => {
        setLocalSearch(val);
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        searchTimerRef.current = setTimeout(() => {
            applyFilters({ search: val });
        }, 350);
    };

    const handleSwitchBu = (newBuId) => {
        setLocalSearch('');
        setBrand('');
        setCategory('');
        setProyek('');
        setOs('');
        setPriceStatus('all');
        router.get('/crm/buyback/devices', { bu: newBuId }, { preserveState: false });
    };

    const handleResetFilters = () => {
        setLocalSearch('');
        setBrand('');
        setCategory('');
        setProyek('');
        setOs('');
        setPriceStatus('all');
        router.get('/crm/buyback/devices', activeBusinessUnitId ? { bu: activeBusinessUnitId } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const buildExportUrl = (format) => {
        const params = new URLSearchParams();
        params.set('format', format);
        if (activeBusinessUnitId) params.set('bu', String(activeBusinessUnitId));
        if (localSearch.trim()) params.set('search', localSearch.trim());
        if (brand) params.set('brand', brand);
        if (category) params.set('category', category);
        if (proyek) params.set('proyek', proyek);
        if (os) params.set('os', os);
        if (priceStatus && priceStatus !== 'all') params.set('price_status', priceStatus);
        return `/crm/buyback/devices/export?${params.toString()}`;
    };

    const openEditModal = (device) => {
        setEditingDevice(device);
        setEditBuyPrice(String(Math.round(Number(device.buy_price || 0))));
        setEditCustomSellPrice(String(Math.round(Number(device.custom_sell_price || 0))));
        setApplyToColorGroup(false);
        setEditError('');
    };

    const handleSaveEdit = async (e) => {
        e.preventDefault();
        if (!editingDevice || isSavingEdit) return;

        setIsSavingEdit(true);
        setEditError('');

        try {
            const res = await axios.put(`/crm/buyback/devices/${editingDevice.id}`, {
                bu: activeBusinessUnitId,
                buy_price: parseDigits(editBuyPrice),
                custom_sell_price: parseDigits(editCustomSellPrice),
                apply_to_color_group: applyToColorGroup,
            });

            if (res.data?.success) {
                showToast(res.data.message || 'Harga perangkat berhasil diperbarui.', 'success');
                setEditingDevice(null);
                router.reload({ preserveScroll: true });
            } else {
                setEditError(res.data?.message || 'Gagal menyimpan perubahan harga.');
            }
        } catch (err) {
            setEditError(err.response?.data?.message || 'Terjadi kesalahan saat menyimpan harga.');
        } finally {
            setIsSavingEdit(false);
        }
    };

    const handleSubmitImport = async (e) => {
        e.preventDefault();
        if (!importFile || isImporting) {
            setImportError('Pilih file Excel (.xlsx/.xls) atau CSV terlebih dahulu.');
            return;
        }

        setIsImporting(true);
        setImportError('');
        setImportSummary(null);

        const formData = new FormData();
        formData.append('file', importFile);
        if (activeBusinessUnitId) formData.append('bu', String(activeBusinessUnitId));
        formData.append('sync_color_group', syncColorGroupOnImport ? '1' : '0');

        try {
            const res = await axios.post('/crm/buyback/devices/import', formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });

            if (res.data?.success) {
                setImportSummary(res.data.summary || null);
                setImportFile(null);
                showToast(res.data.message || 'Import harga selesai.', 'success');
                router.reload({ preserveScroll: true });
            } else {
                setImportError(res.data?.message || 'Gagal memproses file import.');
            }
        } catch (err) {
            setImportError(err.response?.data?.message || err.response?.data?.errors?.file?.[0] || 'Gagal memproses file Excel/CSV.');
        } finally {
            setIsImporting(false);
        }
    };

    const rows = devices?.data || [];

    return (
        <EcommerceLayout title="Harga Buyback & Trade-In">
            <Head title="Harga Buyback & Trade-In" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">
                {/* Inline Feedback Toast */}
                {toast && (
                    <div
                        className={`p-3.5 rounded-xl border flex items-center gap-2.5 text-xs font-semibold shadow-xs ${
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

                {/* ─── Header & Action Bar ─── */}
                <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)] flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#FAF1EE] text-[#8F5343] border border-[#EBD6CE]">
                                <Repeat className="w-3 h-3" />
                                Master Harga Trade-In &amp; Buyback
                            </span>
                            {currentBu && (
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]">
                                    <Store className="w-3 h-3" />
                                    {currentBu.name}
                                </span>
                            )}
                        </div>
                        <h1 className="font-editorial text-2xl font-medium text-[#1F242D] tracking-tight">
                            Daftar Perangkat Buyback &amp; Harga Trade-In
                        </h1>
                        <p className="text-xs sm:text-sm text-[#6E747F]">
                            Kelola <strong>Buy Price (Harga Beli)</strong> &amp; <strong>Custom Sell Price</strong> per SKU secara aman tanpa tertimpa sinkronisasi Accurate.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {canSwitchBu && businessUnits?.length > 1 && (
                            <select
                                value={activeBusinessUnitId || ''}
                                onChange={(e) => handleSwitchBu(e.target.value)}
                                className="px-3 py-2 rounded-xl border border-[#DBD7CC] bg-[#FAF9F5] text-xs font-semibold text-[#1F242D] focus:outline-none focus:border-[#8D95A5]"
                                title="Pilih Unit Bisnis"
                            >
                                {businessUnits.map((bu) => (
                                    <option key={bu.id} value={bu.id}>
                                        BU: {bu.name}
                                    </option>
                                ))}
                            </select>
                        )}

                        <a
                            href={buildExportUrl('xlsx')}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#EEF4F0] hover:bg-[#E1EDE5] text-[#3B6A53] border border-[#D3E3D8] text-xs font-semibold transition-colors"
                            title="Export Excel (.xlsx) semua SKU sesuai filter"
                        >
                            <Download className="w-3.5 h-3.5" />
                            <span>Export Excel</span>
                        </a>

                        <a
                            href={buildExportUrl('xlsx_grouped')}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#ECEFF5] hover:bg-[#E0E6F0] text-[#455A7C] border border-[#DCE2EC] text-xs font-semibold transition-colors"
                            title="Export Excel ringkas 1 baris per Model + Storage + Proyek"
                        >
                            <FileText className="w-3.5 h-3.5" />
                            <span>Ringkas (Tanpa Warna)</span>
                        </a>

                        <a
                            href={buildExportUrl('csv')}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white hover:bg-[#F5F3EC] text-[#4E545F] border border-[#DBD7CC] text-xs font-semibold transition-colors"
                        >
                            <Download className="w-3.5 h-3.5" />
                            <span>CSV</span>
                        </a>

                        <button
                            type="button"
                            onClick={() => {
                                setImportError('');
                                setImportSummary(null);
                                setIsImportOpen(true);
                            }}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold shadow-xs transition-all cursor-pointer"
                        >
                            <Upload className="w-3.5 h-3.5" />
                            <span>Import Excel / CSV</span>
                        </button>
                    </div>
                </div>

                {/* ─── 3 KPI Cards ─── */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 flex items-center justify-between">
                        <div>
                            <div className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">Total SKU Unit Bisnis</div>
                            <div className="text-2xl font-bold text-[#1F242D] mt-1 tabular-nums">{stats.total_skus ?? 0}</div>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#ECEFF5] text-[#455A7C] flex items-center justify-center">
                            <Package className="w-5 h-5" />
                        </div>
                    </div>

                    <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 flex items-center justify-between">
                        <div>
                            <div className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">Buy Price Terisi</div>
                            <div className="text-2xl font-bold text-[#3F6B56] mt-1 tabular-nums">{stats.with_buy_price ?? 0}</div>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#EEF4F0] text-[#3F6B56] flex items-center justify-center">
                            <Repeat className="w-5 h-5" />
                        </div>
                    </div>

                    <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 flex items-center justify-between">
                        <div>
                            <div className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">Custom Sell Price Aktif</div>
                            <div className="text-2xl font-bold text-[#8E6930] mt-1 tabular-nums">{stats.with_custom_sell_price ?? 0}</div>
                        </div>
                        <div className="w-10 h-10 rounded-xl bg-[#F8F1E3] text-[#8E6930] flex items-center justify-center">
                            <Tag className="w-5 h-5" />
                        </div>
                    </div>
                </div>

                {/* ─── Filter Bar ─── */}
                <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-4 space-y-3">
                    <div className="flex flex-col lg:flex-row items-stretch lg:items-center gap-2.5">
                        <div className="relative flex-1 min-w-[220px]">
                            <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                value={localSearch}
                                onChange={(e) => handleSearchChange(e.target.value)}
                                placeholder="Cari nama perangkat atau kode SKU..."
                                className="w-full pl-9 pr-8 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs sm:text-sm text-[#1F242D] placeholder-[#8C9099] focus:outline-none focus:border-[#8D95A5] focus:bg-white"
                            />
                            {localSearch && (
                                <button
                                    type="button"
                                    onClick={() => handleSearchChange('')}
                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#8C9099] hover:text-[#1F242D] cursor-pointer"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            )}
                        </div>

                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-2">
                            <select
                                value={brand}
                                onChange={(e) => {
                                    setBrand(e.target.value);
                                    applyFilters({ brand: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs font-medium text-[#23272F] focus:outline-none focus:border-[#8D95A5]"
                            >
                                <option value="">Semua Merek</option>
                                {(filterOptions.brands || []).map((b) => (
                                    <option key={b} value={b}>{b}</option>
                                ))}
                            </select>

                            <select
                                value={os}
                                onChange={(e) => {
                                    setOs(e.target.value);
                                    applyFilters({ os: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs font-medium text-[#23272F] focus:outline-none focus:border-[#8D95A5]"
                            >
                                <option value="">Semua OS</option>
                                {(filterOptions.osList || []).map((o) => (
                                    <option key={o} value={o}>{o}</option>
                                ))}
                            </select>

                            <select
                                value={category}
                                onChange={(e) => {
                                    setCategory(e.target.value);
                                    applyFilters({ category: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs font-medium text-[#23272F] focus:outline-none focus:border-[#8D95A5]"
                            >
                                <option value="">Semua Kategori</option>
                                {(filterOptions.categories || []).map((c) => (
                                    <option key={c} value={c}>{c}</option>
                                ))}
                            </select>

                            <select
                                value={proyek}
                                onChange={(e) => {
                                    setProyek(e.target.value);
                                    applyFilters({ proyek: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs font-medium text-[#23272F] focus:outline-none focus:border-[#8D95A5]"
                            >
                                <option value="">Semua Proyek</option>
                                {(filterOptions.proyeks || []).map((p) => (
                                    <option key={p} value={p}>{p}</option>
                                ))}
                            </select>

                            <select
                                value={priceStatus}
                                onChange={(e) => {
                                    setPriceStatus(e.target.value);
                                    applyFilters({ price_status: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs font-medium text-[#23272F] focus:outline-none focus:border-[#8D95A5]"
                            >
                                <option value="all">Semua Status Harga</option>
                                <option value="has_buy">Buy Price Terisi</option>
                                <option value="no_buy">Belum Ada Buy Price</option>
                                <option value="has_custom_sell">Custom Sell Price Aktif</option>
                            </select>
                        </div>

                        <button
                            type="button"
                            onClick={handleResetFilters}
                            className="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl border border-[#E4E1D8] bg-[#FAF9F5] hover:bg-[#F0EFEA] text-xs font-semibold text-[#5E646F] transition-colors shrink-0 cursor-pointer"
                        >
                            <RefreshCw className="w-3.5 h-3.5" />
                            <span>Reset</span>
                        </button>
                    </div>
                </div>

                {/* ─── Data Table ─── */}
                <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] overflow-hidden shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)]">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="bg-[#FAF9F5] border-b border-[#E6E3DA] text-[11px] font-bold uppercase tracking-wider text-[#7A7E87]">
                                    <th className="py-3.5 px-4">SKU / Perangkat</th>
                                    <th className="py-3.5 px-4">Merek &amp; Atribut</th>
                                    <th className="py-3.5 px-4 text-right">Harga Accurate</th>
                                    <th className="py-3.5 px-4 text-right">Buy Price (Beli)</th>
                                    <th className="py-3.5 px-4 text-right">Custom Sell Price</th>
                                    <th className="py-3.5 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[#EFECE4] text-xs">
                                {rows.map((item) => (
                                    <tr key={item.id} className="hover:bg-[#FAF9F5]/80 transition-colors">
                                        <td className="py-3.5 px-4">
                                            <div className="font-bold text-[#1F242D] text-[13px] leading-snug">{item.name}</div>
                                            <div className="text-[11px] text-[#858890] font-mono mt-0.5">
                                                ID #{item.id} · SKU: {item.item_no || '-'}
                                            </div>
                                        </td>
                                        <td className="py-3.5 px-4">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {item.brandName && (
                                                    <span className="px-2 py-0.5 rounded-md bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC] text-[10.5px] font-semibold">
                                                        {item.brandName}
                                                    </span>
                                                )}
                                                {item.os && (
                                                    <span className="px-2 py-0.5 rounded-md bg-[#F0EFEA] text-[#55534B] border border-[#E2DFD5] text-[10.5px] font-medium">
                                                        {item.os}
                                                    </span>
                                                )}
                                                {item.proyek && (
                                                    <span className="px-2 py-0.5 rounded-md bg-[#FAF5EB] text-[#8E6930] border border-[#EADBC0] text-[10.5px] font-semibold">
                                                        {item.proyek}
                                                    </span>
                                                )}
                                                {item.categoryName && (
                                                    <span className="text-[11px] text-[#7A7E87] block w-full mt-0.5">
                                                        {item.categoryName}
                                                    </span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="py-3.5 px-4 text-right font-medium text-[#5E646F] tabular-nums">
                                            {formatRp(item.base_price)}
                                        </td>
                                        <td className="py-3.5 px-4 text-right tabular-nums">
                                            {item.buy_price > 0 ? (
                                                <span className="font-bold text-[#3F6B56] bg-[#EEF4F0] px-2.5 py-1 rounded-lg border border-[#D3E3D8]">
                                                    {formatRp(item.buy_price)}
                                                </span>
                                            ) : (
                                                <span className="text-[#A84D3D] text-[11px] font-medium bg-[#FBF0ED] px-2 py-0.5 rounded-md border border-[#EED3CC]">
                                                    Belum diset
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-3.5 px-4 text-right tabular-nums">
                                            {item.custom_sell_price && item.custom_sell_price > 0 ? (
                                                <span className="font-bold text-[#8E6930] bg-[#FAF5EB] px-2.5 py-1 rounded-lg border border-[#EADBC0]">
                                                    {formatRp(item.custom_sell_price)}
                                                </span>
                                            ) : (
                                                <span className="text-[#969AA2] text-[11px]">Ikut Accurate</span>
                                            )}
                                        </td>
                                        <td className="py-3.5 px-4 text-center">
                                            <button
                                                type="button"
                                                onClick={() => openEditModal(item)}
                                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#FAF9F5] hover:bg-[#2C333F] text-[#2C333F] hover:text-[#FAF9F6] border border-[#DBD7CC] font-semibold text-xs transition-colors cursor-pointer"
                                            >
                                                <Edit2 className="w-3.5 h-3.5" />
                                                <span>Edit Harga</span>
                                            </button>
                                        </td>
                                    </tr>
                                ))}

                                {rows.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="py-12 text-center text-sm text-[#7A7E87]">
                                            Tidak ada perangkat yang cocok dengan filter aktif.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    {devices?.last_page > 1 && (
                        <div className="px-4 py-3 border-t border-[#EFECE4] bg-[#FAF9F5] flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-[#5E646F]">
                            <div>
                                Menampilkan <strong>{devices.from || 0}</strong>–<strong>{devices.to || 0}</strong> dari{' '}
                                <strong>{devices.total || 0}</strong> perangkat
                            </div>
                            <div className="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    disabled={!devices.prev_page_url}
                                    onClick={() => devices.prev_page_url && router.get(devices.prev_page_url, {}, { preserveState: true, preserveScroll: true })}
                                    className="p-1.5 rounded-lg border border-[#E4E1D8] bg-white hover:bg-[#F0EFEA] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                                >
                                    <ChevronLeft className="w-4 h-4" />
                                </button>
                                <span className="px-2.5 font-semibold text-[#1F242D]">
                                    Hal {devices.current_page} / {devices.last_page}
                                </span>
                                <button
                                    type="button"
                                    disabled={!devices.next_page_url}
                                    onClick={() => devices.next_page_url && router.get(devices.next_page_url, {}, { preserveState: true, preserveScroll: true })}
                                    className="p-1.5 rounded-lg border border-[#E4E1D8] bg-white hover:bg-[#F0EFEA] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                                >
                                    <ChevronRight className="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* ─── Edit Price Modal ─── */}
            {editingDevice && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-[#1F242D]/35 backdrop-blur-[2px]" onClick={() => setEditingDevice(null)} />
                    <form
                        onSubmit={handleSaveEdit}
                        className="relative z-10 w-full max-w-lg bg-white rounded-2xl border border-[#E4E1D8] shadow-2xl overflow-hidden"
                    >
                        <div className="px-5 py-4 border-b border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-between">
                            <div>
                                <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                    Atur Harga Buyback &amp; Trade-In
                                </h3>
                                <p className="text-xs text-[#6E747F] mt-0.5 truncate max-w-sm">
                                    {editingDevice.name} ({editingDevice.item_no})
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditingDevice(null)}
                                className="p-1.5 rounded-lg text-[#7A7E87] hover:text-[#1F242D] hover:bg-[#EAE8E1] cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <div className="p-3 rounded-xl bg-[#F7F6F2] border border-[#E6E3DA] flex items-center justify-between text-xs">
                                <span className="text-[#5E646F]">Harga Acuan Accurate:</span>
                                <span className="font-bold text-[#1F242D] tabular-nums">{formatRp(editingDevice.base_price)}</span>
                            </div>

                            {editError && (
                                <div className="p-3 rounded-xl bg-[#FBF0ED] border border-[#EED3CC] text-xs text-[#A84D3D] font-semibold">
                                    {editError}
                                </div>
                            )}

                            <div>
                                <label className="block text-xs font-bold text-[#23272F] mb-1.5">
                                    Buy Price — Harga Terima Beli Dasar (Rp)
                                </label>
                                <input
                                    type="text"
                                    inputMode="numeric"
                                    value={editBuyPrice}
                                    onChange={(e) => setEditBuyPrice(e.target.value)}
                                    className="w-full px-3.5 py-2.5 rounded-xl border border-[#DBD7CC] bg-white text-sm font-bold text-[#1F242D] focus:outline-none focus:border-[#455A7C]"
                                    placeholder="Contoh: 5800000"
                                />
                                <p className="text-[11px] text-[#3F6B56] font-medium mt-1">
                                    Preview: {formatRp(parseDigits(editBuyPrice))}
                                </p>
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-[#23272F] mb-1.5">
                                    Custom Sell Price — Harga Jual Trade-In (Opsional, 0 = ikut Accurate)
                                </label>
                                <input
                                    type="text"
                                    inputMode="numeric"
                                    value={editCustomSellPrice}
                                    onChange={(e) => setEditCustomSellPrice(e.target.value)}
                                    className="w-full px-3.5 py-2.5 rounded-xl border border-[#DBD7CC] bg-white text-sm font-bold text-[#1F242D] focus:outline-none focus:border-[#455A7C]"
                                    placeholder="Contoh: 7250000"
                                />
                                <p className="text-[11px] text-[#8E6930] font-medium mt-1">
                                    Preview: {parseDigits(editCustomSellPrice) > 0 ? formatRp(parseDigits(editCustomSellPrice)) : 'Mengikuti harga Accurate'}
                                </p>
                            </div>

                            <label className="flex items-start gap-2.5 p-3 rounded-xl bg-[#FAF9F5] border border-[#E6E3DA] cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={applyToColorGroup}
                                    onChange={(e) => setApplyToColorGroup(e.target.checked)}
                                    className="mt-0.5 rounded border-[#DBD7CC] text-[#2C333F] focus:ring-0"
                                />
                                <span className="text-xs text-[#3C424D] leading-snug">
                                    <strong className="block text-[#1F242D]">Samakan ke semua varian warna (Sync Color Group)</strong>
                                    Otomatis terapkan harga ini ke SKU warna lain dalam grup Model + Storage + Proyek yang sama di BU ini.
                                </span>
                            </label>
                        </div>

                        <div className="px-5 py-3.5 border-t border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setEditingDevice(null)}
                                className="px-4 py-2 rounded-xl border border-[#DBD7CC] bg-white hover:bg-[#F0EFEA] text-xs font-semibold text-[#4E545F] cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isSavingEdit}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold disabled:opacity-60 cursor-pointer"
                            >
                                {isSavingEdit ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Check className="w-3.5 h-3.5" />}
                                <span>Simpan Harga</span>
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* ─── Import Excel / CSV Modal ─── */}
            {isImportOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-[#1F242D]/35 backdrop-blur-[2px]" onClick={() => setIsImportOpen(false)} />
                    <form
                        onSubmit={handleSubmitImport}
                        className="relative z-10 w-full max-w-lg bg-white rounded-2xl border border-[#E4E1D8] shadow-2xl overflow-hidden"
                    >
                        <div className="px-5 py-4 border-b border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-between">
                            <div>
                                <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                    Import Massal Harga Trade-In
                                </h3>
                                <p className="text-xs text-[#6E747F] mt-0.5">
                                    Unggah file Excel (.xlsx/.xls) atau CSV untuk update Buy Price &amp; Custom Sell Price.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsImportOpen(false)}
                                className="p-1.5 rounded-lg text-[#7A7E87] hover:text-[#1F242D] hover:bg-[#EAE8E1] cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <div className="flex flex-wrap items-center gap-2 p-3 rounded-xl bg-[#F7F6F2] border border-[#E6E3DA]">
                                <span className="text-xs font-semibold text-[#4E545F] mr-auto">Unduh Template Contoh:</span>
                                <a
                                    href={buildExportUrl('template_xlsx')}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-[#F0EFEA] border border-[#DBD7CC] text-xs font-semibold text-[#3F6B56]"
                                >
                                    <Download className="w-3 h-3" />
                                    Template .XLSX
                                </a>
                                <a
                                    href={buildExportUrl('template_csv')}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-[#F0EFEA] border border-[#DBD7CC] text-xs font-semibold text-[#455A7C]"
                                >
                                    <Download className="w-3 h-3" />
                                    Template .CSV
                                </a>
                            </div>

                            {importError && (
                                <div className="p-3 rounded-xl bg-[#FBF0ED] border border-[#EED3CC] text-xs text-[#A84D3D] font-semibold">
                                    {importError}
                                </div>
                            )}

                            {importSummary && (
                                <div className="p-3.5 rounded-xl bg-[#EEF4F0] border border-[#D3E3D8] text-xs text-[#3B6A53] space-y-1">
                                    <div className="font-bold">Ringkasan Import Selesai:</div>
                                    <div>
                                        Total Diproses: <strong>{importSummary.total}</strong> · Diperbarui:{' '}
                                        <strong>{importSummary.updated}</strong> · Sync Warna:{' '}
                                        <strong>{importSummary.group_synced}</strong> · Tetap:{' '}
                                        <strong>{importSummary.unchanged}</strong> · Dilewati:{' '}
                                        <strong>{importSummary.skipped}</strong>
                                    </div>
                                </div>
                            )}

                            <div>
                                <label className="block text-xs font-bold text-[#23272F] mb-1.5">
                                    Pilih File (.xlsx, .xls, .csv)
                                </label>
                                <input
                                    type="file"
                                    accept=".xlsx,.xls,.csv,.txt"
                                    onChange={(e) => setImportFile(e.target.files?.[0] || null)}
                                    className="block w-full text-xs text-[#4E545F] file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border file:border-[#DBD7CC] file:text-xs file:font-semibold file:bg-[#FAF9F5] file:text-[#1F242D] hover:file:bg-[#F0EFEA] cursor-pointer"
                                />
                            </div>

                            <label className="flex items-start gap-2.5 p-3 rounded-xl bg-[#FAF9F5] border border-[#E6E3DA] cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={syncColorGroupOnImport}
                                    onChange={(e) => setSyncColorGroupOnImport(e.target.checked)}
                                    className="mt-0.5 rounded border-[#DBD7CC] text-[#2C333F] focus:ring-0"
                                />
                                <span className="text-xs text-[#3C424D] leading-snug">
                                    <strong className="block text-[#1F242D]">Propagasi otomatis ke semua varian warna</strong>
                                    Ideal bila mengunggah file hasil Export Ringkas (Tanpa Warna).
                                </span>
                            </label>
                        </div>

                        <div className="px-5 py-3.5 border-t border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setIsImportOpen(false)}
                                className="px-4 py-2 rounded-xl border border-[#DBD7CC] bg-white hover:bg-[#F0EFEA] text-xs font-semibold text-[#4E545F] cursor-pointer"
                            >
                                Tutup
                            </button>
                            <button
                                type="submit"
                                disabled={isImporting || !importFile}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold disabled:opacity-60 cursor-pointer"
                            >
                                {isImporting ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Upload className="w-3.5 h-3.5" />}
                                <span>Mulai Import</span>
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </EcommerceLayout>
    );
}
