import React, { useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import axios from 'axios';
import {
    Sliders,
    Plus,
    Search,
    Edit2,
    Copy,
    Trash2,
    X,
    Store,
    Check,
    AlertCircle,
    CheckCircle2,
    Loader2,
    Layers,
    Tag,
} from 'lucide-react';

function buildDefaultCategories() {
    return [
        { category: 'Layar', is_multiple: false, items: [{ name: '', type: 'fixed', value: 0, description: '' }] },
        { category: 'Fisik', is_multiple: false, items: [{ name: '', type: 'fixed', value: 0, description: '' }] },
        { category: 'Kelengkapan', is_multiple: true, items: [{ name: '', type: 'fixed', value: 0, description: '' }] },
        {
            category: 'Baterai Health',
            is_multiple: false,
            items: [
                { name: '95%+', type: 'fixed', value: 0, description: '' },
                { name: '85-94%', type: 'fixed', value: 0, description: '' },
                { name: '<85%', type: 'fixed', value: 0, description: '' },
            ],
        },
    ];
}

export default function BuybackTiersIndex({
    tiers = [],
    dropdownOptions = {},
    filters = {},
    activeBusinessUnitId = null,
    canSwitchBu = false,
}) {
    const { businessUnits } = usePage().props;

    const [searchQuery, setSearchQuery] = useState(filters.search || '');
    const [toast, setToast] = useState(null);

    // Modal state
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingTierId, setEditingTierId] = useState(null);
    const [tierName, setTierName] = useState('');
    const [ruleCategories, setRuleCategories] = useState([]);
    const [mappingOs, setMappingOs] = useState('');
    const [mappingCategory, setMappingCategory] = useState('');
    const [mappingBrand, setMappingBrand] = useState('');
    const [selectedDevices, setSelectedDevices] = useState([]); // [{ product_accurate_id, item_no, name }]
    const [productSearch, setProductSearch] = useState('');
    const [productResults, setProductResults] = useState([]);
    const [isSearchingProducts, setIsSearchingProducts] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [formError, setFormError] = useState('');

    const searchTimerRef = useRef(null);

    const currentBu = useMemo(
        () => businessUnits?.find((b) => Number(b.id) === Number(activeBusinessUnitId)),
        [businessUnits, activeBusinessUnitId]
    );

    const showToast = (message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4000);
    };

    const filteredTiers = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return tiers;
        return tiers.filter((t) => t.name.toLowerCase().includes(q));
    }, [tiers, searchQuery]);

    const handleSwitchBu = (newBuId) => {
        router.get('/crm/buyback/tiers', { bu: newBuId, search: searchQuery || undefined }, { preserveState: false });
    };

    const openCreateModal = () => {
        setEditingTierId(null);
        setTierName('');
        setRuleCategories(buildDefaultCategories());
        setMappingOs('');
        setMappingCategory('');
        setMappingBrand('');
        setSelectedDevices([]);
        setProductSearch('');
        setProductResults([]);
        setFormError('');
        setIsModalOpen(true);
    };

    const openEditModal = (tier) => {
        setEditingTierId(tier.id);
        setTierName(tier.name || '');
        setRuleCategories(
            tier.rule_categories && tier.rule_categories.length > 0
                ? JSON.parse(JSON.stringify(tier.rule_categories))
                : buildDefaultCategories()
        );
        setMappingOs(tier.generic_mapping?.os_name || '');
        setMappingCategory(tier.generic_mapping?.category_name || '');
        setMappingBrand(tier.generic_mapping?.brand_name || '');
        setSelectedDevices(tier.specific_devices || []);
        setProductSearch('');
        setProductResults([]);
        setFormError('');
        setIsModalOpen(true);
    };

    const handleProductSearch = (q) => {
        setProductSearch(q);
        if (searchTimerRef.current) clearTimeout(searchTimerRef.current);
        if (q.trim().length < 2) {
            setProductResults([]);
            return;
        }
        searchTimerRef.current = setTimeout(async () => {
            setIsSearchingProducts(true);
            try {
                const res = await axios.get('/crm/buyback/search-products', {
                    params: {
                        bu: activeBusinessUnitId,
                        q: q.trim(),
                        tier_id: editingTierId || undefined,
                        exclude_ids: selectedDevices.map((d) => d.product_accurate_id).join(','),
                    },
                });
                setProductResults(res.data?.data || []);
            } catch {
                setProductResults([]);
            } finally {
                setIsSearchingProducts(false);
            }
        }, 300);
    };

    const addSelectedDevice = (p) => {
        if (!selectedDevices.some((d) => d.product_accurate_id === p.id)) {
            setSelectedDevices((prev) => [
                ...prev,
                { product_accurate_id: p.id, item_no: p.item_no, name: p.name },
            ]);
        }
        setProductSearch('');
        setProductResults([]);
    };

    const removeSelectedDevice = (productId) => {
        setSelectedDevices((prev) => prev.filter((d) => d.product_accurate_id !== productId));
    };

    const addCategoryBlock = () => {
        setRuleCategories((prev) => [
            ...prev,
            { category: '', is_multiple: false, items: [{ name: '', type: 'fixed', value: 0, description: '' }] },
        ]);
    };

    const removeCategoryBlock = (catIdx) => {
        setRuleCategories((prev) => prev.filter((_, idx) => idx !== catIdx));
    };

    const updateCategoryField = (catIdx, field, val) => {
        setRuleCategories((prev) =>
            prev.map((c, idx) => (idx === catIdx ? { ...c, [field]: val } : c))
        );
    };

    const addRuleItem = (catIdx) => {
        setRuleCategories((prev) =>
            prev.map((c, idx) =>
                idx === catIdx
                    ? { ...c, items: [...c.items, { name: '', type: 'fixed', value: 0, description: '' }] }
                    : c
            )
        );
    };

    const removeRuleItem = (catIdx, itemIdx) => {
        setRuleCategories((prev) =>
            prev.map((c, idx) =>
                idx === catIdx ? { ...c, items: c.items.filter((_, i) => i !== itemIdx) } : c
            )
        );
    };

    const updateRuleItem = (catIdx, itemIdx, field, val) => {
        setRuleCategories((prev) =>
            prev.map((c, idx) =>
                idx === catIdx
                    ? {
                          ...c,
                          items: c.items.map((it, i) => (i === itemIdx ? { ...it, [field]: val } : it)),
                      }
                    : c
            )
        );
    };

    const handleSubmitTier = async (e) => {
        e.preventDefault();
        if (!tierName.trim()) {
            setFormError('Nama Tier wajib diisi.');
            return;
        }

        setIsSubmitting(true);
        setFormError('');

        const payload = {
            name: tierName.trim(),
            rule_categories: ruleCategories,
            selected_product_ids: selectedDevices.map((d) => d.product_accurate_id),
            mapping_os: mappingOs,
            mapping_category: mappingCategory,
            mapping_brand: mappingBrand,
        };

        try {
            const res = editingTierId
                ? await axios.put(`/crm/buyback/tiers/${editingTierId}`, payload)
                : await axios.post('/crm/buyback/tiers', payload);

            if (res.data?.success) {
                showToast(res.data.message || 'Tier berhasil disimpan.', 'success');
                setIsModalOpen(false);
                router.reload({ preserveScroll: true });
            } else {
                setFormError(res.data?.message || 'Gagal menyimpan tier.');
            }
        } catch (err) {
            setFormError(err.response?.data?.message || 'Terjadi kesalahan saat menyimpan tier.');
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleDuplicate = async (tier) => {
        try {
            const res = await axios.post(`/crm/buyback/tiers/${tier.id}/duplicate`);
            if (res.data?.success) {
                showToast(res.data.message || 'Tier berhasil diduplikasi.', 'success');
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal menduplikasi tier.', 'error');
        }
    };

    const handleDelete = async (tier) => {
        if (!window.confirm(`Hapus tier "${tier.name}" beserta seluruh mapping perangkatnya?`)) {
            return;
        }
        try {
            const res = await axios.delete(`/crm/buyback/tiers/${tier.id}`);
            if (res.data?.success) {
                showToast(res.data.message || 'Tier dihapus.', 'success');
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal menghapus tier.', 'error');
        }
    };

    return (
        <EcommerceLayout title="Buyback Tier & Aturan Potongan">
            <Head title="Buyback Tier & Aturan Potongan" />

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
                                <Sliders className="w-3 h-3" />
                                Klasifikasi Kondisi &amp; Potongan
                            </span>
                            {currentBu && (
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]">
                                    <Store className="w-3 h-3" />
                                    SKU Search: {currentBu.name}
                                </span>
                            )}
                        </div>
                        <h1 className="font-editorial text-2xl font-medium text-[#1F242D] tracking-tight">
                            Buyback Tier &amp; Aturan Potongan Kondisi
                        </h1>
                        <p className="text-xs sm:text-sm text-[#6E747F]">
                            Tentukan poin penilaian kondisi layar, bodi, baterai &amp; kelengkapan yang otomatis dipakai Simulator CS maupun Web Trade-In.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5 shrink-0">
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

                        <button
                            type="button"
                            onClick={openCreateModal}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold shadow-xs transition-all cursor-pointer"
                        >
                            <Plus className="w-4 h-4" />
                            <span>Buat Tier Baru</span>
                        </button>
                    </div>
                </div>

                {/* ─── Search Bar ─── */}
                <div className="bg-white/95 rounded-2xl border border-[#E6E3DA] p-3.5 flex items-center justify-between gap-3">
                    <div className="relative flex-1 max-w-md">
                        <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Cari nama buyback tier..."
                            className="w-full pl-9 pr-8 py-2 rounded-xl border border-[#E4E1D8] bg-[#F7F6F2] text-xs sm:text-sm text-[#1F242D] placeholder-[#8C9099] focus:outline-none focus:bg-white"
                        />
                    </div>
                    <span className="text-xs font-semibold text-[#6E747F]">
                        {filteredTiers.length} tier tersedia
                    </span>
                </div>

                {/* ─── Tier Cards Grid ─── */}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 pb-6">
                    {filteredTiers.map((tier) => (
                        <div
                            key={tier.id}
                            className="bg-white/95 rounded-2xl border border-[#E6E3DA] hover:border-[#CBC6B8] p-5 shadow-[0_2px_10px_-6px_rgba(31,36,45,0.05)] flex flex-col justify-between gap-4"
                        >
                            <div className="space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 className="font-editorial text-lg font-medium text-[#1F242D] leading-snug">
                                            {tier.name}
                                        </h3>
                                        <span className="text-[11px] text-[#858890]">
                                            Diperbarui {tier.updated_at_human}
                                        </span>
                                    </div>
                                    <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#FAF1EE] text-[#8F5343] border border-[#EBD6CE] shrink-0">
                                        <Layers className="w-3 h-3" />
                                        {tier.devices_count} mapping
                                    </span>
                                </div>

                                {(tier.generic_mapping?.os_name || tier.generic_mapping?.category_name || tier.generic_mapping?.brand_name) && (
                                    <div className="flex flex-wrap gap-1.5">
                                        {tier.generic_mapping.os_name && (
                                            <span className="text-[10.5px] px-2 py-0.5 rounded-md bg-[#F0EFEA] text-[#55534B] border border-[#E2DFD5] font-medium">
                                                OS: {tier.generic_mapping.os_name}
                                            </span>
                                        )}
                                        {tier.generic_mapping.category_name && (
                                            <span className="text-[10.5px] px-2 py-0.5 rounded-md bg-[#ECEFF5] text-[#455A7C] border border-[#DCE2EC] font-medium">
                                                Kat: {tier.generic_mapping.category_name}
                                            </span>
                                        )}
                                        {tier.generic_mapping.brand_name && (
                                            <span className="text-[10.5px] px-2 py-0.5 rounded-md bg-[#FAF5EB] text-[#8E6930] border border-[#EADBC0] font-medium">
                                                Brand: {tier.generic_mapping.brand_name}
                                            </span>
                                        )}
                                    </div>
                                )}

                                <div className="space-y-1.5 pt-1 border-t border-[#EFECE4]">
                                    <div className="text-[10.5px] font-bold uppercase tracking-wider text-[#858890]">
                                        Kategori Aturan Potongan ({tier.rule_categories?.length || 0})
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {(tier.rule_categories || []).map((cat, idx) => (
                                            <span
                                                key={idx}
                                                className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-medium bg-[#FAF9F5] text-[#3C424D] border border-[#E6E3DA]"
                                            >
                                                <span>{cat.category}</span>
                                                <span className="text-[10px] text-[#858890]">
                                                    ({cat.items?.length || 0})
                                                </span>
                                            </span>
                                        ))}
                                        {(!tier.rule_categories || tier.rule_categories.length === 0) && (
                                            <span className="text-xs text-[#969AA2]">Belum ada aturan potongan</span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="flex items-center gap-2 pt-3 border-t border-[#EFECE4]">
                                <button
                                    type="button"
                                    onClick={() => openEditModal(tier)}
                                    className="flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-[#FAF9F5] hover:bg-[#2C333F] text-[#2C333F] hover:text-[#FAF9F6] border border-[#DBD7CC] text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    <Edit2 className="w-3.5 h-3.5" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleDuplicate(tier)}
                                    className="p-2 rounded-xl bg-white hover:bg-[#F0EFEA] text-[#5E646F] border border-[#E4E1D8] transition-colors cursor-pointer"
                                    title="Duplikasi Tier"
                                >
                                    <Copy className="w-3.5 h-3.5" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleDelete(tier)}
                                    className="p-2 rounded-xl bg-white hover:bg-[#FBF0ED] text-[#A84D3D] border border-[#EED3CC] transition-colors cursor-pointer"
                                    title="Hapus Tier"
                                >
                                    <Trash2 className="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>
                    ))}

                    {filteredTiers.length === 0 && (
                        <div className="col-span-full bg-white rounded-2xl border border-[#E6E3DA] p-10 text-center text-sm text-[#7A7E87]">
                            Belum ada Buyback Tier yang cocok dengan pencarian Anda.
                        </div>
                    )}
                </div>
            </div>

            {/* ─── Create / Edit Tier Modal ─── */}
            {isModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-[#1F242D]/35 backdrop-blur-[2px]" onClick={() => setIsModalOpen(false)} />
                    <form
                        onSubmit={handleSubmitTier}
                        className="relative z-10 w-full max-w-4xl bg-white rounded-2xl border border-[#E4E1D8] shadow-2xl overflow-hidden flex flex-col max-h-[90vh]"
                    >
                        <div className="px-5 py-4 border-b border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-between shrink-0">
                            <div>
                                <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                    {editingTierId ? 'Edit Buyback Tier & Aturan' : 'Buat Buyback Tier Baru'}
                                </h3>
                                <p className="text-xs text-[#6E747F] mt-0.5">
                                    Atur nama tier, potongan kondisi, dan mapping perangkat spesifik atau generik.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsModalOpen(false)}
                                className="p-1.5 rounded-lg text-[#7A7E87] hover:text-[#1F242D] hover:bg-[#EAE8E1] cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 overflow-y-auto space-y-6">
                            {formError && (
                                <div className="p-3 rounded-xl bg-[#FBF0ED] border border-[#EED3CC] text-xs text-[#A84D3D] font-semibold">
                                    {formError}
                                </div>
                            )}

                            {/* 1. Nama Tier */}
                            <div>
                                <label className="block text-xs font-bold text-[#23272F] mb-1.5">
                                    Nama Buyback Tier <span className="text-[#A84D3D]">*</span>
                                </label>
                                <input
                                    type="text"
                                    value={tierName}
                                    onChange={(e) => setTierName(e.target.value)}
                                    placeholder="Contoh: Flagship iPhone Pro Series / Android Mid-Range"
                                    className="w-full px-3.5 py-2.5 rounded-xl border border-[#DBD7CC] bg-white text-sm font-semibold text-[#1F242D] focus:outline-none focus:border-[#455A7C]"
                                />
                            </div>

                            {/* 2. Mapping Generik (OS / Kategori / Brand) */}
                            <div className="p-4 rounded-2xl bg-[#FAF9F5] border border-[#E6E3DA] space-y-3">
                                <div className="text-xs font-bold text-[#1F242D]">
                                    Aturan Mapping Otomatis (Opsional — Generik berdasarkan OS / Kategori / Brand)
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <select
                                        value={mappingOs}
                                        onChange={(e) => setMappingOs(e.target.value)}
                                        className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-white text-xs font-medium text-[#23272F]"
                                    >
                                        <option value="">-- Semua OS --</option>
                                        {(dropdownOptions.osList || []).map((o) => (
                                            <option key={o} value={o}>{o}</option>
                                        ))}
                                    </select>
                                    <select
                                        value={mappingCategory}
                                        onChange={(e) => setMappingCategory(e.target.value)}
                                        className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-white text-xs font-medium text-[#23272F]"
                                    >
                                        <option value="">-- Semua Kategori --</option>
                                        {(dropdownOptions.categories || []).map((c) => (
                                            <option key={c} value={c}>{c}</option>
                                        ))}
                                    </select>
                                    <select
                                        value={mappingBrand}
                                        onChange={(e) => setMappingBrand(e.target.value)}
                                        className="px-3 py-2 rounded-xl border border-[#E4E1D8] bg-white text-xs font-medium text-[#23272F]"
                                    >
                                        <option value="">-- Semua Merek --</option>
                                        {(dropdownOptions.brands || []).map((b) => (
                                            <option key={b} value={b}>{b}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            {/* 3. Mapping SKU Spesifik */}
                            <div className="p-4 rounded-2xl bg-[#FAF9F5] border border-[#E6E3DA] space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs font-bold text-[#1F242D]">
                                        Pemetaan SKU Perangkat Spesifik ({selectedDevices.length} SKU terpilih)
                                    </span>
                                </div>
                                <div className="relative">
                                    <Search className="w-4 h-4 text-[#8C9099] absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={productSearch}
                                        onChange={(e) => handleProductSearch(e.target.value)}
                                        placeholder="Ketik minimal 2 huruf nama perangkat atau SKU untuk menambahkan..."
                                        className="w-full pl-9 pr-8 py-2 rounded-xl border border-[#E4E1D8] bg-white text-xs text-[#1F242D] focus:outline-none"
                                    />
                                    {isSearchingProducts && (
                                        <Loader2 className="w-4 h-4 animate-spin text-[#455A7C] absolute right-3 top-1/2 -translate-y-1/2" />
                                    )}
                                </div>

                                {productResults.length > 0 && (
                                    <div className="bg-white rounded-xl border border-[#E4E1D8] max-h-44 overflow-y-auto divide-y divide-[#EFECE4]">
                                        {productResults.map((p) => (
                                            <button
                                                key={p.id}
                                                type="button"
                                                onClick={() => addSelectedDevice(p)}
                                                className="w-full text-left px-3 py-2 hover:bg-[#FAF9F5] flex items-center justify-between gap-2 text-xs cursor-pointer"
                                            >
                                                <span className="font-semibold text-[#1F242D] truncate">{p.name}</span>
                                                <span className="text-[11px] font-mono text-[#7A7E87] shrink-0">{p.item_no}</span>
                                            </button>
                                        ))}
                                    </div>
                                )}

                                {selectedDevices.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5 max-h-32 overflow-y-auto pt-1">
                                        {selectedDevices.map((d) => (
                                            <span
                                                key={d.product_accurate_id}
                                                className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-[#DCE2EC] text-[11px] font-medium text-[#23272F]"
                                            >
                                                <Tag className="w-3 h-3 text-[#455A7C]" />
                                                <span>{d.name} ({d.item_no})</span>
                                                <button
                                                    type="button"
                                                    onClick={() => removeSelectedDevice(d.product_accurate_id)}
                                                    className="text-[#A84D3D] hover:opacity-80 cursor-pointer"
                                                >
                                                    <X className="w-3 h-3" />
                                                </button>
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* 4. Dynamic JSON Rules Editor */}
                            <div className="space-y-3">
                                <div className="flex items-center justify-between">
                                    <div>
                                        <h4 className="text-xs font-bold uppercase tracking-wider text-[#5E646F]">
                                            Aturan Potongan Kondisi (JSON Rules)
                                        </h4>
                                        <p className="text-[11px] text-[#858890]">
                                            Nilai positif atau minus dimasukkan sebagai potongan harga (Rp atau %).
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={addCategoryBlock}
                                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-[#ECEFF5] hover:bg-[#E0E6F0] text-[#455A7C] border border-[#DCE2EC] text-xs font-semibold cursor-pointer"
                                    >
                                        <Plus className="w-3.5 h-3.5" />
                                        <span>Tambah Kategori</span>
                                    </button>
                                </div>

                                <div className="space-y-3">
                                    {ruleCategories.map((cat, catIdx) => (
                                        <div key={catIdx} className="p-4 rounded-2xl border border-[#E4E1D8] bg-white space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <input
                                                    type="text"
                                                    value={cat.category}
                                                    onChange={(e) => updateCategoryField(catIdx, 'category', e.target.value)}
                                                    placeholder="Nama Kategori (misal: Layar / Fisik / Kelengkapan)"
                                                    className="flex-1 min-w-[200px] px-3 py-1.5 rounded-xl border border-[#DBD7CC] bg-[#FAF9F5] text-xs font-bold text-[#1F242D]"
                                                />
                                                <label className="inline-flex items-center gap-1.5 text-xs text-[#4E545F] cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        checked={Boolean(cat.is_multiple)}
                                                        onChange={(e) => updateCategoryField(catIdx, 'is_multiple', e.target.checked)}
                                                        className="rounded border-[#DBD7CC] text-[#2C333F]"
                                                    />
                                                    <span>Pilih Banyak (Checkbox)</span>
                                                </label>
                                                <button
                                                    type="button"
                                                    onClick={() => removeCategoryBlock(catIdx)}
                                                    className="p-1.5 rounded-lg text-[#A84D3D] hover:bg-[#FBF0ED] cursor-pointer"
                                                    title="Hapus kategori ini"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>

                                            <div className="space-y-2">
                                                {(cat.items || []).map((item, itemIdx) => (
                                                    <div key={itemIdx} className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                                        <input
                                                            type="text"
                                                            value={item.name}
                                                            onChange={(e) => updateRuleItem(catIdx, itemIdx, 'name', e.target.value)}
                                                            placeholder="Opsi kondisi (misal: Retak Halus)"
                                                            className="sm:col-span-4 px-2.5 py-1.5 rounded-lg border border-[#E4E1D8] text-xs text-[#1F242D]"
                                                        />
                                                        <select
                                                            value={item.type}
                                                            onChange={(e) => updateRuleItem(catIdx, itemIdx, 'type', e.target.value)}
                                                            className="sm:col-span-2 px-2 py-1.5 rounded-lg border border-[#E4E1D8] bg-[#FAF9F5] text-xs text-[#23272F]"
                                                        >
                                                            <option value="fixed">Nominal (Rp)</option>
                                                            <option value="percentage">Persen (%)</option>
                                                        </select>
                                                        <input
                                                            type="number"
                                                            value={item.value}
                                                            onChange={(e) => updateRuleItem(catIdx, itemIdx, 'value', e.target.value)}
                                                            placeholder="Nilai potongan"
                                                            className="sm:col-span-2 px-2.5 py-1.5 rounded-lg border border-[#E4E1D8] text-xs font-semibold text-[#1F242D]"
                                                        />
                                                        <input
                                                            type="text"
                                                            value={item.description || ''}
                                                            onChange={(e) => updateRuleItem(catIdx, itemIdx, 'description', e.target.value)}
                                                            placeholder="Catatan singkat (opsional)"
                                                            className="sm:col-span-3 px-2.5 py-1.5 rounded-lg border border-[#E4E1D8] text-xs text-[#5E646F]"
                                                        />
                                                        <div className="sm:col-span-1 flex justify-end">
                                                            <button
                                                                type="button"
                                                                onClick={() => removeRuleItem(catIdx, itemIdx)}
                                                                className="p-1 rounded-lg text-[#8C9099] hover:text-[#A84D3D] cursor-pointer"
                                                            >
                                                                <X className="w-3.5 h-3.5" />
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                                <button
                                                    type="button"
                                                    onClick={() => addRuleItem(catIdx)}
                                                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#455A7C] hover:text-[#1F242D] cursor-pointer"
                                                >
                                                    <Plus className="w-3 h-3" />
                                                    <span>Tambah Opsi Kondisi</span>
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>

                        <div className="px-5 py-3.5 border-t border-[#EFECE4] bg-[#FAF9F5] flex items-center justify-end gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={() => setIsModalOpen(false)}
                                className="px-4 py-2 rounded-xl border border-[#DBD7CC] bg-white hover:bg-[#F0EFEA] text-xs font-semibold text-[#4E545F] cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isSubmitting}
                                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] text-xs font-semibold disabled:opacity-60 cursor-pointer"
                            >
                                {isSubmitting ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Check className="w-3.5 h-3.5" />}
                                <span>{editingTierId ? 'Simpan Perubahan' : 'Simpan Tier'}</span>
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </EcommerceLayout>
    );
}
