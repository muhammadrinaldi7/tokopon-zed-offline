import React, { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertCircle,
    Check,
    CheckCircle2,
    Info,
    Layers,
    Loader2,
    Plus,
    Power,
    Search,
    Shield,
    Store,
    Tag,
    Trash2,
    X,
    XCircle,
} from 'lucide-react';

const QUICK_KEYWORDS = ['BUNDLING', 'BUNDLE', 'DEMO', 'LDU', 'TEST'];

export default function CatalogExclusionModal({
    isOpen,
    onClose,
    exclusions = [],
    initialTab = 'keyword',
}) {
    const { businessUnits } = usePage().props || {};
    const buList = Array.isArray(businessUnits) ? businessUnits : [];
    const ruleList = Array.isArray(exclusions) ? exclusions : [];

    const [activeTab, setActiveTab] = useState(initialTab);
    const [keyword, setKeyword] = useState('');
    const [matchField, setMatchField] = useState('name');
    const [businessUnitId, setBusinessUnitId] = useState('');
    const [reason, setReason] = useState('');
    const [formError, setFormError] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);

    const [preview, setPreview] = useState({ total_matched: 0, samples: [] });
    const [isLoadingPreview, setIsLoadingPreview] = useState(false);
    const [busyRuleId, setBusyRuleId] = useState(null);
    const [filterType, setFilterType] = useState('all');

    useEffect(() => {
        if (isOpen) {
            setActiveTab(initialTab || 'keyword');
            setFormError('');
        }
    }, [isOpen, initialTab]);

    // Debounced preview of keyword matches
    useEffect(() => {
        if (!isOpen || activeTab !== 'keyword') return undefined;

        const clean = keyword.trim();
        if (!clean) {
            setPreview({ total_matched: 0, samples: [] });
            return undefined;
        }

        const timer = setTimeout(async () => {
            setIsLoadingPreview(true);
            try {
                const res = await axios.get('/crm/products/exclusions/preview', {
                    params: {
                        keyword: clean,
                        match_field: matchField,
                        business_unit_id: businessUnitId || undefined,
                    },
                });
                setPreview({
                    total_matched: Number(res.data?.total_matched || 0),
                    samples: Array.isArray(res.data?.samples) ? res.data.samples : [],
                });
            } catch {
                setPreview({ total_matched: 0, samples: [] });
            } finally {
                setIsLoadingPreview(false);
            }
        }, 300);

        return () => clearTimeout(timer);
    }, [isOpen, activeTab, keyword, matchField, businessUnitId]);

    if (!isOpen) return null;

    const handleAddKeywordRule = (e) => {
        e.preventDefault();
        if (isSubmitting) return;

        const clean = keyword.trim();
        if (!clean) {
            setFormError('Kata kunci pengecualian wajib diisi.');
            return;
        }

        setIsSubmitting(true);
        setFormError('');

        router.post(
            '/crm/products/exclusions',
            {
                rule_type: 'keyword',
                keyword: clean,
                match_field: matchField,
                business_unit_id: businessUnitId ? Number(businessUnitId) : null,
                reason: reason.trim() || `Kecualikan otomatis keyword '${clean}'`,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setKeyword('');
                    setReason('');
                    setPreview({ total_matched: 0, samples: [] });
                    setIsSubmitting(false);
                    setActiveTab('rules');
                },
                onError: (errors) => {
                    setFormError(
                        errors?.keyword ||
                            errors?.business_unit_id ||
                            'Gagal menyimpan aturan pengecualian.'
                    );
                    setIsSubmitting(false);
                },
            }
        );
    };

    const handleToggleRule = (rule) => {
        if (busyRuleId) return;
        setBusyRuleId(`toggle-${rule.id}`);
        router.post(
            `/crm/products/exclusions/${rule.id}/toggle`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyRuleId(null),
            }
        );
    };

    const handleDeleteRule = (rule) => {
        if (busyRuleId) return;
        setBusyRuleId(`delete-${rule.id}`);
        router.delete(`/crm/products/exclusions/${rule.id}`, {
            preserveScroll: true,
            onFinish: () => setBusyRuleId(null),
        });
    };

    const filteredRules = ruleList.filter((r) => {
        if (filterType === 'keyword') return r.rule_type === 'keyword';
        if (filterType === 'product') return r.rule_type === 'product';
        return true;
    });

    const activeCount = ruleList.filter((r) => r.is_active).length;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[2px]">
            <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                {/* Header */}
                <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/70">
                    <div className="flex items-center gap-3 min-w-0">
                        <div className="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center shrink-0">
                            <Shield className="w-4.5 h-4.5" />
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-sm sm:text-base font-extrabold text-slate-900 truncate">
                                Pengecualian Katalog Mobile &amp; Web
                            </h3>
                            <p className="text-[11px] text-slate-500 truncate">
                                Sembunyikan SKU duplikat/bundling dari API katalog tanpa mengubah data POS Accurate.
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

                {/* Tabs */}
                <div className="px-5 pt-3 flex items-center gap-2 border-b border-slate-100 text-xs font-bold">
                    <button
                        type="button"
                        onClick={() => setActiveTab('keyword')}
                        className={`px-3.5 py-2 rounded-t-xl border-b-2 transition-all flex items-center gap-1.5 ${
                            activeTab === 'keyword'
                                ? 'border-rose-600 text-rose-700 bg-rose-50/40'
                                : 'border-transparent text-slate-500 hover:text-slate-800'
                        }`}
                    >
                        <Plus className="w-3.5 h-3.5" />
                        <span>Tambah Aturan Keyword</span>
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('rules')}
                        className={`px-3.5 py-2 rounded-t-xl border-b-2 transition-all flex items-center gap-1.5 ${
                            activeTab === 'rules'
                                ? 'border-slate-900 text-slate-900 bg-slate-50'
                                : 'border-transparent text-slate-500 hover:text-slate-800'
                        }`}
                    >
                        <Layers className="w-3.5 h-3.5" />
                        <span>Daftar Aturan ({ruleList.length})</span>
                        {activeCount > 0 && (
                            <span className="px-1.5 py-0.5 rounded-full text-[10px] bg-rose-100 text-rose-700">
                                {activeCount} aktif
                            </span>
                        )}
                    </button>
                </div>

                {/* Body */}
                <div className="p-5 overflow-y-auto flex-1 space-y-4">
                    {activeTab === 'keyword' && (
                        <form onSubmit={handleAddKeywordRule} className="space-y-4">
                            <div className="rounded-xl bg-amber-50/80 border border-amber-200/70 p-3 flex items-start gap-2.5 text-[11px] text-amber-900">
                                <Info className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <p className="leading-relaxed">
                                    Aturan keyword otomatis menyembunyikan seluruh SKU yang mengandung kata tersebut (tidak membedakan huruf besar/kecil) — cocok untuk SKU seperti <strong>BUNDLING</strong> dari Accurate agar tidak perlu disembunyikan satu per satu.
                                </p>
                            </div>

                            <div className="space-y-2">
                                <label className="block text-xs font-bold text-slate-700">
                                    Pilih cepat keyword umum:
                                </label>
                                <div className="flex flex-wrap gap-1.5">
                                    {QUICK_KEYWORDS.map((kw) => (
                                        <button
                                            key={kw}
                                            type="button"
                                            onClick={() => setKeyword(kw)}
                                            className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all ${
                                                keyword.toUpperCase() === kw
                                                    ? 'bg-rose-600 text-white border-rose-600'
                                                    : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                                            }`}
                                        >
                                            {kw}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-slate-700">
                                        Kata Kunci <span className="text-rose-600">*</span>
                                    </label>
                                    <div className="relative">
                                        <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                        <input
                                            type="text"
                                            value={keyword}
                                            onChange={(e) => setKeyword(e.target.value)}
                                            placeholder="cth: BUNDLING"
                                            className="w-full pl-8 pr-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-400"
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-slate-700">
                                        Cocokkan Pada Kolom
                                    </label>
                                    <select
                                        value={matchField}
                                        onChange={(e) => setMatchField(e.target.value)}
                                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800"
                                    >
                                        <option value="name">Nama Produk (name)</option>
                                        <option value="item_no">Kode SKU (item_no)</option>
                                        <option value="category">Kategori (categoryName)</option>
                                    </select>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-slate-700">
                                        Cakupan Unit Bisnis
                                    </label>
                                    <select
                                        value={businessUnitId}
                                        onChange={(e) => setBusinessUnitId(e.target.value)}
                                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800"
                                    >
                                        <option value="">Semua Store (Syihab &amp; GSK)</option>
                                        {buList.map((bu) => (
                                            <option key={bu.id} value={bu.id}>
                                                Khusus {bu.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-slate-700">
                                        Catatan / Alasan (Opsional)
                                    </label>
                                    <input
                                        type="text"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                        placeholder="cth: SKU bundling POS duplikat unit reguler"
                                        className="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-800"
                                    />
                                </div>
                            </div>

                            {formError && (
                                <div className="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700 flex items-center gap-2">
                                    <AlertCircle className="w-4 h-4 shrink-0" />
                                    <span>{formError}</span>
                                </div>
                            )}

                            {/* Live Preview */}
                            <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                                <div className="flex items-center justify-between text-xs">
                                    <span className="font-bold text-slate-700">
                                        Preview SKU Terdampak
                                    </span>
                                    {isLoadingPreview ? (
                                        <span className="inline-flex items-center gap-1 text-[11px] text-slate-500">
                                            <Loader2 className="w-3 h-3 animate-spin" />
                                            Mencari...
                                        </span>
                                    ) : (
                                        <span className={`text-[11px] font-bold ${preview.total_matched > 0 ? 'text-rose-600' : 'text-slate-400'}`}>
                                            {preview.total_matched} produk cocok
                                        </span>
                                    )}
                                </div>

                                {keyword.trim() === '' ? (
                                    <p className="text-[11px] text-slate-400">
                                        Ketik kata kunci (mis. BUNDLING) untuk melihat daftar produk yang akan disembunyikan.
                                    </p>
                                ) : preview.samples.length === 0 && !isLoadingPreview ? (
                                    <p className="text-[11px] text-slate-500">
                                        Belum ada produk di DB lokal yang cocok dengan &quot;{keyword.trim()}&quot;. Aturan tetap dapat disimpan untuk menahan SKU baru dari Accurate nantinya.
                                    </p>
                                ) : (
                                    <div className="divide-y divide-slate-200/70 max-h-40 overflow-y-auto">
                                        {preview.samples.map((p) => (
                                            <div key={p.id} className="py-1.5 flex items-center justify-between gap-2 text-[11px]">
                                                <div className="min-w-0">
                                                    <div className="font-semibold text-slate-800 truncate">{p.name}</div>
                                                    <div className="text-slate-400 font-mono text-[10px]">
                                                        {p.item_no} · {p.business_unit_name || 'Umum'}
                                                    </div>
                                                </div>
                                                <span className="px-2 py-0.5 rounded bg-rose-50 text-rose-600 border border-rose-100 text-[10px] font-bold shrink-0">
                                                    Akan disembunyikan
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="flex justify-end gap-2 pt-1">
                                <button
                                    type="button"
                                    onClick={onClose}
                                    className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50"
                                >
                                    Tutup
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSubmitting || !keyword.trim()}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold disabled:opacity-50"
                                >
                                    {isSubmitting ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Check className="w-3.5 h-3.5" />}
                                    <span>Simpan Aturan Keyword</span>
                                </button>
                            </div>
                        </form>
                    )}

                    {activeTab === 'rules' && (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl text-[11px] font-bold text-slate-600">
                                    {[
                                        { key: 'all', label: `Semua (${ruleList.length})` },
                                        { key: 'keyword', label: 'Keyword' },
                                        { key: 'product', label: 'Per SKU' },
                                    ].map((tab) => (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => setFilterType(tab.key)}
                                            className={`px-2.5 py-1 rounded-lg transition-all ${
                                                filterType === tab.key
                                                    ? 'bg-white text-slate-900 shadow-2xs'
                                                    : 'hover:text-slate-900'
                                            }`}
                                        >
                                            {tab.label}
                                        </button>
                                    ))}
                                </div>

                                <button
                                    type="button"
                                    onClick={() => setActiveTab('keyword')}
                                    className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200/70"
                                >
                                    <Plus className="w-3.5 h-3.5" />
                                    <span>Tambah Keyword</span>
                                </button>
                            </div>

                            {filteredRules.length === 0 ? (
                                <div className="rounded-2xl border border-dashed border-slate-200 p-8 text-center space-y-1">
                                    <CheckCircle2 className="w-8 h-8 text-emerald-500 mx-auto" />
                                    <p className="text-xs font-bold text-slate-700">
                                        Belum ada aturan pengecualian pada kategori ini
                                    </p>
                                    <p className="text-[11px] text-slate-500">
                                        Semua produk yang lolos kurasi kategori &amp; brand akan tampil di API Mobile/Web.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {filteredRules.map((rule) => (
                                        <div
                                            key={rule.id}
                                            className={`rounded-xl border p-3 flex items-start justify-between gap-3 transition-all ${
                                                rule.is_active
                                                    ? 'bg-white border-slate-200'
                                                    : 'bg-slate-50 border-slate-200/70 opacity-65'
                                            }`}
                                        >
                                            <div className="space-y-1 min-w-0">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span
                                                        className={`px-1.5 py-0.5 rounded text-[10px] font-extrabold uppercase ${
                                                            rule.rule_type === 'keyword'
                                                                ? 'bg-amber-100 text-amber-800'
                                                                : 'bg-rose-100 text-rose-700'
                                                        }`}
                                                    >
                                                        {rule.rule_type === 'keyword' ? `KEYWORD · ${rule.match_field}` : 'SKU'}
                                                    </span>
                                                    <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600">
                                                        <Store className="w-3 h-3" />
                                                        {rule.business_unit_name || 'Semua Store'}
                                                    </span>
                                                    <span
                                                        className={`px-1.5 py-0.5 rounded text-[10px] font-bold ${
                                                            rule.is_active
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : 'bg-slate-200 text-slate-600'
                                                        }`}
                                                    >
                                                        {rule.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </span>
                                                </div>

                                                <div className="text-xs font-extrabold text-slate-900 truncate">
                                                    {rule.rule_type === 'keyword'
                                                        ? `Mengandung "${rule.keyword}"`
                                                        : rule.product_name || `Product #${rule.product_accurate_id}`}
                                                </div>

                                                <div className="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                                    {rule.rule_type === 'keyword' ? (
                                                        <span>
                                                            <Tag className="w-3 h-3 inline mr-1" />
                                                            {rule.matched_count} SKU terdampak
                                                        </span>
                                                    ) : (
                                                        rule.product_item_no && (
                                                            <span className="font-mono text-[10px]">{rule.product_item_no}</span>
                                                        )
                                                    )}
                                                    {rule.reason && <span>· {rule.reason}</span>}
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-1 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleRule(rule)}
                                                    disabled={busyRuleId === `toggle-${rule.id}`}
                                                    title={rule.is_active ? 'Nonaktifkan sementara' : 'Aktifkan kembali'}
                                                    className={`p-1.5 rounded-lg border transition-colors ${
                                                        rule.is_active
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                                                            : 'bg-white text-slate-500 border-slate-200 hover:bg-slate-100'
                                                    }`}
                                                >
                                                    <Power className="w-3.5 h-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteRule(rule)}
                                                    disabled={busyRuleId === `delete-${rule.id}`}
                                                    title="Hapus aturan"
                                                    className="p-1.5 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 transition-colors"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
