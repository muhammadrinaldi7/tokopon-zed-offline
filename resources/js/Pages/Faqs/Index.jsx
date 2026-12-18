import React, { useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import axios from 'axios';
import {
    HelpCircle,
    Plus,
    Search,
    Edit2,
    Trash2,
    ArrowUp,
    ArrowDown,
    Star,
    ToggleLeft,
    ToggleRight,
    Sparkles,
    CheckCircle2,
    Layers,
    Store,
    X,
    Loader2,
} from 'lucide-react';

const CATEGORY_BADGE_COLORS = {
    harga_promo: 'bg-amber-50 text-amber-800 border-amber-200',
    cicilan: 'bg-blue-50 text-blue-800 border-blue-200',
    tukar_tambah: 'bg-emerald-50 text-emerald-800 border-emerald-200',
    second_imei: 'bg-purple-50 text-purple-800 border-purple-200',
    garansi_kendala: 'bg-rose-50 text-rose-800 border-rose-200',
    umum: 'bg-slate-100 text-slate-700 border-slate-200',
};

export default function FaqsIndex({
    faqs = [],
    stats = {},
    categoryOptions = [],
    defaultSeedCount = 23,
}) {
    const { businessUnits = [] } = usePage().props || {};

    const [faqList, setFaqList] = useState(faqs);
    const [searchQuery, setSearchQuery] = useState('');
    const [categoryFilter, setCategoryFilter] = useState('all');
    const [buFilter, setBuFilter] = useState('all');
    const [statusFilter, setStatusFilter] = useState('all');

    const [isFormOpen, setIsFormOpen] = useState(false);
    const [editingFaq, setEditingFaq] = useState(null);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isSeeding, setIsSeeding] = useState(false);
    const [formErrors, setFormErrors] = useState({});
    const [formData, setFormData] = useState({
        business_unit_id: '',
        category: 'harga_promo',
        question: '',
        answer: '',
        sort_order: 0,
        is_featured: false,
        is_active: true,
    });

    useEffect(() => {
        setFaqList(faqs);
    }, [faqs]);

    const canReorder =
        searchQuery.trim() === '' &&
        categoryFilter === 'all' &&
        buFilter === 'all' &&
        statusFilter === 'all';

    const filteredFaqs = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return faqList.filter((item) => {
            if (categoryFilter !== 'all' && item.category !== categoryFilter) {
                return false;
            }
            if (buFilter !== 'all') {
                if (buFilter === 'global' && item.business_unit_id !== null) return false;
                if (buFilter !== 'global' && String(item.business_unit_id || '') !== buFilter) {
                    return false;
                }
            }
            if (statusFilter === 'active' && !item.is_active) return false;
            if (statusFilter === 'inactive' && item.is_active) return false;
            if (statusFilter === 'featured' && !item.is_featured) return false;

            if (q) {
                const hay = `${item.question} ${item.answer} ${item.category_label}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }

            return true;
        });
    }, [faqList, searchQuery, categoryFilter, buFilter, statusFilter]);

    const handleOpenCreate = () => {
        setEditingFaq(null);
        setFormData({
            business_unit_id: buFilter !== 'all' && buFilter !== 'global' ? buFilter : '',
            category:
                categoryFilter !== 'all'
                    ? categoryFilter
                    : categoryOptions[0]?.key || 'harga_promo',
            question: '',
            answer: '',
            sort_order: faqList.length + 1,
            is_featured: false,
            is_active: true,
        });
        setFormErrors({});
        setIsFormOpen(true);
    };

    const handleOpenEdit = (faq) => {
        setEditingFaq(faq);
        setFormData({
            business_unit_id: faq.business_unit_id ? String(faq.business_unit_id) : '',
            category: faq.category || 'umum',
            question: faq.question || '',
            answer: faq.answer || '',
            sort_order: faq.sort_order ?? 0,
            is_featured: Boolean(faq.is_featured),
            is_active: Boolean(faq.is_active),
        });
        setFormErrors({});
        setIsFormOpen(true);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});

        const payload = {
            business_unit_id: formData.business_unit_id ? Number(formData.business_unit_id) : null,
            category: formData.category,
            question: formData.question,
            answer: formData.answer,
            sort_order: Number(formData.sort_order) || 0,
            is_featured: Boolean(formData.is_featured),
            is_active: Boolean(formData.is_active),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setIsSubmitting(false);
                setIsFormOpen(false);
            },
            onError: (errors) => {
                setFormErrors(errors || {});
                setIsSubmitting(false);
            },
        };

        if (editingFaq) {
            router.put(`/crm/faqs/${editingFaq.id}`, payload, options);
        } else {
            router.post('/crm/faqs', payload, options);
        }
    };

    const handleToggleActive = async (faq) => {
        try {
            const res = await axios.post(`/crm/faqs/${faq.id}/toggle-active`);
            if (res.data?.success) {
                setFaqList((prev) =>
                    prev.map((item) =>
                        item.id === faq.id ? { ...item, is_active: res.data.is_active } : item
                    )
                );
            }
        } catch (err) {
            console.error(err);
        }
    };

    const handleToggleFeatured = async (faq) => {
        try {
            const res = await axios.post(`/crm/faqs/${faq.id}/toggle-featured`);
            if (res.data?.success) {
                setFaqList((prev) =>
                    prev.map((item) =>
                        item.id === faq.id ? { ...item, is_featured: res.data.is_featured } : item
                    )
                );
            }
        } catch (err) {
            console.error(err);
        }
    };

    const handleMoveOrder = async (index, direction) => {
        if (!canReorder) return;
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= faqList.length) return;

        const nextList = [...faqList];
        const [moved] = nextList.splice(index, 1);
        nextList.splice(targetIndex, 0, moved);

        const reindexed = nextList.map((item, idx) => ({
            ...item,
            sort_order: idx + 1,
        }));
        setFaqList(reindexed);

        try {
            await axios.post('/crm/faqs/reorder', {
                orders: reindexed.map((item) => ({
                    id: item.id,
                    sort_order: item.sort_order,
                })),
            });
        } catch (err) {
            console.error(err);
        }
    };

    const handleDelete = (faq) => {
        if (!window.confirm(`Hapus FAQ "${faq.question}"?`)) return;
        router.delete(`/crm/faqs/${faq.id}`, {
            preserveScroll: true,
        });
    };

    const handleSeedDefaults = () => {
        setIsSeeding(true);
        router.post(
            '/crm/faqs/seed-defaults',
            {},
            {
                preserveScroll: true,
                onFinish: () => setIsSeeding(false),
            }
        );
    };

    return (
        <EcommerceLayout title="FAQ & Pusat Bantuan">
            <Head title="Kelola FAQ Dinamis - CRM" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Header */}
                <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-teal-50 text-teal-800 border border-teal-200 text-xs font-semibold mb-2">
                            <HelpCircle className="w-3.5 h-3.5" />
                            <span>Konten Pusat Bantuan Web &amp; Mobile</span>
                        </div>
                        <h1 className="text-2xl font-extrabold text-[#1D232A] tracking-tight">
                            FAQ &amp; Pusat Bantuan
                        </h1>
                        <p className="text-sm text-[#5A6577] mt-1">
                            Kelola pertanyaan yang sering diajukan pelanggan agar otomatis tampil di halaman{' '}
                            <code className="px-1.5 py-0.5 rounded bg-slate-100 text-xs font-mono">
                                /faq
                            </code>{' '}
                            dan API{' '}
                            <code className="px-1.5 py-0.5 rounded bg-slate-100 text-xs font-mono">
                                /api/v1/catalog/faqs
                            </code>
                            .
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            onClick={handleSeedDefaults}
                            disabled={isSeeding}
                            className="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition-colors shadow-2xs cursor-pointer disabled:opacity-60"
                        >
                            {isSeeding ? (
                                <Loader2 className="w-4 h-4 animate-spin" />
                            ) : (
                                <Sparkles className="w-4 h-4 text-amber-600" />
                            )}
                            <span>Isi Template Awal ({defaultSeedCount} FAQ)</span>
                        </button>

                        <button
                            type="button"
                            onClick={handleOpenCreate}
                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#0d5c55] hover:bg-[#0a4b45] text-white text-xs sm:text-sm font-bold transition-colors shadow-xs cursor-pointer"
                        >
                            <Plus className="w-4 h-4" />
                            <span>Tambah FAQ</span>
                        </button>
                    </div>
                </div>

                {/* KPI Stats */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div className="bg-white rounded-2xl border border-[#EAE8E3] p-4 shadow-2xs">
                        <p className="text-xs font-semibold text-[#5A6577]">Total FAQ</p>
                        <p className="text-2xl font-extrabold text-[#1D232A] mt-1">
                            {stats?.total_faqs ?? faqList.length}
                        </p>
                    </div>
                    <div className="bg-white rounded-2xl border border-[#EAE8E3] p-4 shadow-2xs">
                        <p className="text-xs font-semibold text-[#5A6577]">FAQ Tayang (Aktif)</p>
                        <p className="text-2xl font-extrabold text-emerald-700 mt-1">
                            {stats?.active_faqs ?? faqList.filter((f) => f.is_active).length}
                        </p>
                    </div>
                    <div className="bg-white rounded-2xl border border-[#EAE8E3] p-4 shadow-2xs">
                        <p className="text-xs font-semibold text-[#5A6577]">Pertanyaan Unggulan</p>
                        <p className="text-2xl font-extrabold text-amber-700 mt-1">
                            {stats?.featured_faqs ?? faqList.filter((f) => f.is_featured).length}
                        </p>
                    </div>
                    <div className="bg-white rounded-2xl border border-[#EAE8E3] p-4 shadow-2xs">
                        <p className="text-xs font-semibold text-[#5A6577]">Kategori Terisi</p>
                        <p className="text-2xl font-extrabold text-[#0d5c55] mt-1">
                            {stats?.categories_used ?? 0}
                        </p>
                    </div>
                </div>

                {/* Filter Toolbar */}
                <div className="bg-white rounded-2xl border border-[#EAE8E3] p-4 space-y-3.5 shadow-2xs">
                    <div className="flex flex-col lg:flex-row gap-3">
                        <div className="flex-1 relative">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari pertanyaan atau jawaban FAQ..."
                                className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-[#0d5c55] focus:outline-hidden text-sm"
                            />
                        </div>

                        <div className="flex flex-wrap gap-2.5">
                            <select
                                value={buFilter}
                                onChange={(e) => setBuFilter(e.target.value)}
                                className="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm font-medium text-slate-700"
                            >
                                <option value="all">Semua Toko / Unit</option>
                                <option value="global">Global (Semua Store)</option>
                                {businessUnits.map((bu) => (
                                    <option key={bu.id} value={String(bu.id)}>
                                        {bu.name}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                                className="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs sm:text-sm font-medium text-slate-700"
                            >
                                <option value="all">Semua Status</option>
                                <option value="active">Aktif (Tayang)</option>
                                <option value="inactive">Nonaktif</option>
                                <option value="featured">Unggulan</option>
                            </select>
                        </div>
                    </div>

                    {/* Category Tabs */}
                    <div className="flex flex-wrap gap-1.5 pt-1">
                        <button
                            type="button"
                            onClick={() => setCategoryFilter('all')}
                            className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                categoryFilter === 'all'
                                    ? 'bg-[#0d5c55] border-[#0d5c55] text-white'
                                    : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                            }`}
                        >
                            Semua ({faqList.length})
                        </button>
                        {categoryOptions.map((cat) => (
                            <button
                                key={cat.key}
                                type="button"
                                onClick={() => setCategoryFilter(cat.key)}
                                className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                    categoryFilter === cat.key
                                        ? 'bg-[#0d5c55] border-[#0d5c55] text-white'
                                        : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                                }`}
                            >
                                {cat.label} ({cat.faqs_count})
                            </button>
                        ))}
                    </div>

                    {!canReorder && (
                        <p className="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5">
                            Reset filter/pencarian ke <strong>Semua</strong> jika ingin mengubah urutan tampil (naik/turun).
                        </p>
                    )}
                </div>

                {/* FAQ List */}
                {filteredFaqs.length === 0 ? (
                    <div className="bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center space-y-3">
                        <HelpCircle className="w-10 h-10 text-slate-300 mx-auto" />
                        <h3 className="text-base font-bold text-slate-800">
                            Belum ada FAQ yang cocok
                        </h3>
                        <p className="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
                            Tambahkan pertanyaan baru secara manual atau klik tombol{' '}
                            <strong>Isi Template Awal ({defaultSeedCount} FAQ)</strong> untuk memuat daftar pertanyaan standar Syihab Store.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-3">
                        {filteredFaqs.map((faq, idx) => {
                            const badgeCls =
                                CATEGORY_BADGE_COLORS[faq.category] || CATEGORY_BADGE_COLORS.umum;
                            return (
                                <div
                                    key={faq.id}
                                    className={`bg-white rounded-2xl border transition-all p-4 sm:p-5 shadow-2xs ${
                                        faq.is_active
                                            ? 'border-[#EAE8E3]'
                                            : 'border-slate-200 opacity-70 bg-slate-50/70'
                                    }`}
                                >
                                    <div className="flex flex-col md:flex-row md:items-start justify-between gap-4">
                                        <div className="space-y-2 flex-1 min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-[11px] font-bold text-slate-400">
                                                    #{faq.sort_order}
                                                </span>
                                                <span
                                                    className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${badgeCls}`}
                                                >
                                                    {faq.category_label}
                                                </span>
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">
                                                    <Store className="w-3 h-3" />
                                                    <span>{faq.business_unit_name}</span>
                                                </span>
                                                {faq.is_featured && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">
                                                        <Star className="w-3 h-3 fill-amber-500 text-amber-500" />
                                                        <span>Unggulan</span>
                                                    </span>
                                                )}
                                                {!faq.is_active && (
                                                    <span className="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[11px] font-bold">
                                                        Nonaktif
                                                    </span>
                                                )}
                                            </div>

                                            <h3 className="text-sm sm:text-base font-extrabold text-[#1D232A] leading-snug">
                                                {faq.question}
                                            </h3>
                                            <p className="text-xs sm:text-sm text-[#4A5568] leading-relaxed whitespace-pre-line">
                                                {faq.answer}
                                            </p>
                                        </div>

                                        {/* Row Actions */}
                                        <div className="flex flex-wrap items-center gap-1.5 shrink-0">
                                            {canReorder && (
                                                <>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleMoveOrder(idx, -1)}
                                                        disabled={idx === 0}
                                                        title="Geser ke atas"
                                                        className="p-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600 disabled:opacity-35 cursor-pointer"
                                                    >
                                                        <ArrowUp className="w-4 h-4" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleMoveOrder(idx, 1)}
                                                        disabled={idx === filteredFaqs.length - 1}
                                                        title="Geser ke bawah"
                                                        className="p-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600 disabled:opacity-35 cursor-pointer"
                                                    >
                                                        <ArrowDown className="w-4 h-4" />
                                                    </button>
                                                </>
                                            )}

                                            <button
                                                type="button"
                                                onClick={() => handleToggleFeatured(faq)}
                                                title={
                                                    faq.is_featured
                                                        ? 'Hapus dari unggulan'
                                                        : 'Tandai unggulan'
                                                }
                                                className={`p-2 rounded-lg border transition-colors cursor-pointer ${
                                                    faq.is_featured
                                                        ? 'bg-amber-50 border-amber-200 text-amber-600'
                                                        : 'border-slate-200 text-slate-400 hover:text-amber-600'
                                                }`}
                                            >
                                                <Star
                                                    className={`w-4 h-4 ${
                                                        faq.is_featured ? 'fill-amber-500' : ''
                                                    }`}
                                                />
                                            </button>

                                            <button
                                                type="button"
                                                onClick={() => handleToggleActive(faq)}
                                                title={faq.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                className={`inline-flex items-center gap-1 px-2.5 py-2 rounded-lg border text-xs font-bold cursor-pointer ${
                                                    faq.is_active
                                                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                                                        : 'bg-slate-100 border-slate-200 text-slate-500'
                                                }`}
                                            >
                                                {faq.is_active ? (
                                                    <ToggleRight className="w-4 h-4" />
                                                ) : (
                                                    <ToggleLeft className="w-4 h-4" />
                                                )}
                                                <span>{faq.is_active ? 'Aktif' : 'Mati'}</span>
                                            </button>

                                            <button
                                                type="button"
                                                onClick={() => handleOpenEdit(faq)}
                                                title="Edit FAQ"
                                                className="p-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 cursor-pointer"
                                            >
                                                <Edit2 className="w-4 h-4" />
                                            </button>

                                            <button
                                                type="button"
                                                onClick={() => handleDelete(faq)}
                                                title="Hapus FAQ"
                                                className="p-2 rounded-lg border border-rose-200 hover:bg-rose-50 text-rose-600 cursor-pointer"
                                            >
                                                <Trash2 className="w-4 h-4" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Modal Form Create/Edit */}
            {isFormOpen &&
                createPortal(
                    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
                        <div className="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
                            <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <Layers className="w-4 h-4 text-[#0d5c55]" />
                                    <h2 className="text-base font-extrabold text-slate-900">
                                        {editingFaq ? 'Edit FAQ' : 'Tambah FAQ Baru'}
                                    </h2>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setIsFormOpen(false)}
                                    className="p-1.5 rounded-lg hover:bg-slate-100 text-slate-500 cursor-pointer"
                                >
                                    <X className="w-4 h-4" />
                                </button>
                            </div>

                            <form onSubmit={handleSubmit} className="p-5 space-y-4">
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    <div>
                                        <label className="block text-xs font-bold text-slate-700 mb-1">
                                            Kategori
                                        </label>
                                        <select
                                            value={formData.category}
                                            onChange={(e) =>
                                                setFormData({ ...formData, category: e.target.value })
                                            }
                                            className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white"
                                        >
                                            {categoryOptions.map((cat) => (
                                                <option key={cat.key} value={cat.key}>
                                                    {cat.label}
                                                </option>
                                            ))}
                                        </select>
                                        {formErrors.category && (
                                            <p className="text-xs text-rose-600 mt-1">
                                                {formErrors.category}
                                            </p>
                                        )}
                                    </div>

                                    <div>
                                        <label className="block text-xs font-bold text-slate-700 mb-1">
                                            Target Store
                                        </label>
                                        <select
                                            value={formData.business_unit_id}
                                            onChange={(e) =>
                                                setFormData({
                                                    ...formData,
                                                    business_unit_id: e.target.value,
                                                })
                                            }
                                            className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white"
                                        >
                                            <option value="">Semua Store (Global)</option>
                                            {businessUnits.map((bu) => (
                                                <option key={bu.id} value={String(bu.id)}>
                                                    {bu.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">
                                        Pertanyaan (Question)
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        maxLength={500}
                                        value={formData.question}
                                        onChange={(e) =>
                                            setFormData({ ...formData, question: e.target.value })
                                        }
                                        placeholder="Contoh: Apakah IMEI sudah terdaftar?"
                                        className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:border-[#0d5c55] focus:outline-hidden"
                                    />
                                    {formErrors.question && (
                                        <p className="text-xs text-rose-600 mt-1">
                                            {formErrors.question}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">
                                        Jawaban (Answer)
                                    </label>
                                    <textarea
                                        required
                                        rows={4}
                                        maxLength={4000}
                                        value={formData.answer}
                                        onChange={(e) =>
                                            setFormData({ ...formData, answer: e.target.value })
                                        }
                                        placeholder="Tulis jawaban resmi untuk pelanggan..."
                                        className="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-sm focus:border-[#0d5c55] focus:outline-hidden"
                                    />
                                    {formErrors.answer && (
                                        <p className="text-xs text-rose-600 mt-1">
                                            {formErrors.answer}
                                        </p>
                                    )}
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center pt-1">
                                    <div>
                                        <label className="block text-xs font-bold text-slate-700 mb-1">
                                            Urutan Tampil
                                        </label>
                                        <input
                                            type="number"
                                            min={0}
                                            value={formData.sort_order}
                                            onChange={(e) =>
                                                setFormData({
                                                    ...formData,
                                                    sort_order: Number(e.target.value) || 0,
                                                })
                                            }
                                            className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm"
                                        />
                                    </div>

                                    <label className="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer pt-4">
                                        <input
                                            type="checkbox"
                                            checked={formData.is_featured}
                                            onChange={(e) =>
                                                setFormData({
                                                    ...formData,
                                                    is_featured: e.target.checked,
                                                })
                                            }
                                            className="rounded border-slate-300 text-[#0d5c55]"
                                        />
                                        <span>Tandai Unggulan</span>
                                    </label>

                                    <label className="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer pt-4">
                                        <input
                                            type="checkbox"
                                            checked={formData.is_active}
                                            onChange={(e) =>
                                                setFormData({
                                                    ...formData,
                                                    is_active: e.target.checked,
                                                })
                                            }
                                            className="rounded border-slate-300 text-[#0d5c55]"
                                        />
                                        <span>Aktif (Tayang)</span>
                                    </label>
                                </div>

                                <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setIsFormOpen(false)}
                                        className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={isSubmitting}
                                        className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0d5c55] hover:bg-[#0a4b45] text-white text-xs font-bold cursor-pointer disabled:opacity-60"
                                    >
                                        {isSubmitting ? (
                                            <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                        ) : (
                                            <CheckCircle2 className="w-3.5 h-3.5" />
                                        )}
                                        <span>{editingFaq ? 'Simpan Perubahan' : 'Simpan FAQ'}</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>,
                    document.body
                )}
        </EcommerceLayout>
    );
}
