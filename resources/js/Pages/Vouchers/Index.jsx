import React, { useState, useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    Ticket,
    Plus,
    Search,
    Copy,
    Check,
    Sparkles,
    X,
    Loader2,
    Edit2,
    Trash2,
    ToggleLeft,
    ToggleRight,
    Percent,
    DollarSign,
    Clock,
    ShoppingBag,
    Lock,
    Globe,
    ShieldAlert,
    Truck,
    Store,
    UserCheck,
    Tag,
} from 'lucide-react';
import axios from 'axios';

const formatDots = (value) => {
    if (value === null || value === undefined || value === '') return '';
    const digits = String(value).replace(/\D/g, '');
    if (!digits) return '';
    return Number(digits).toLocaleString('id-ID');
};

const stripNonDigits = (value) => String(value ?? '').replace(/\D/g, '');

const SCOPE_LABELS = {
    all: 'Semua Produk',
    brands: 'Brand Tertentu',
    categories: 'Kategori Tertentu',
    products: 'SKU Pilihan',
};

const FULFILLMENT_LABELS = {
    all: 'Pickup & Delivery',
    delivery: 'Khusus Delivery',
    pickup: 'Khusus Pickup',
};

export default function VouchersIndex({
    coupons = { data: [] },
    stats = {},
    filters = {},
    couponTypes = [],
    availableBrands = [],
    availableCategories = [],
}) {
    const { businessUnits } = usePage().props;

    // Filter states
    const [search, setSearch] = useState(filters?.search || '');
    const [selectedType, setSelectedType] = useState(filters?.type || '');
    const [selectedStatus, setSelectedStatus] = useState(filters?.status || 'all');
    const [selectedBu, setSelectedBu] = useState(filters?.bu || '');
    const [selectedSource, setSelectedSource] = useState(filters?.source || 'all');
    const [selectedVisibility, setSelectedVisibility] = useState(filters?.visibility || 'all');
    const [copiedCode, setCopiedCode] = useState(null);

    // Modal Form State (Create / Edit)
    const [isFormOpen, setIsFormOpen] = useState(false);
    const [editingCoupon, setEditingCoupon] = useState(null);
    const [formData, setFormData] = useState({
        code: '',
        title: '',
        description: '',
        type: 'PRODUCT_DISCOUNT_FIXED',
        discount_value: '25000',
        max_discount_amount: '',
        min_purchase_amount: '250000',
        usage_limit_total: '',
        usage_limit_per_user: 1,
        start_date: '',
        end_date: '',
        business_unit_id: '',
        is_active: true,
        is_public: true,
        scope_type: 'all',
        scope_values: [],
        allow_stack_flash_sale: false,
        fulfillment_scope: 'all',
        first_order_only: false,
    });
    const [selectedScopeProducts, setSelectedScopeProducts] = useState([]);
    const [scopeProductQuery, setScopeProductQuery] = useState('');
    const [scopeProductResults, setScopeProductResults] = useState([]);
    const [isSearchingScopeProduct, setIsSearchingScopeProduct] = useState(false);
    const [formErrors, setFormErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Redemptions History Modal State
    const [isRedemptionsOpen, setIsRedemptionsOpen] = useState(false);
    const [selectedCouponRedemptions, setSelectedCouponRedemptions] = useState(null);
    const [redemptionsList, setRedemptionsList] = useState([]);
    const [isLoadingRedemptions, setIsLoadingRedemptions] = useState(false);

    // Debounced search
    useEffect(() => {
        const timer = setTimeout(() => {
            if (search !== (filters?.search || '')) {
                applyFilters({ search });
            }
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    // Debounced product autocomplete for scope_type = 'products'
    useEffect(() => {
        if (!isFormOpen || formData.scope_type !== 'products') return;
        const timer = setTimeout(async () => {
            if (scopeProductQuery.trim().length >= 2) {
                setIsSearchingScopeProduct(true);
                try {
                    const res = await axios.get('/crm/vouchers/search-products', {
                        params: { q: scopeProductQuery.trim() },
                    });
                    setScopeProductResults(res.data || []);
                } catch (err) {
                    console.error('Search scope product failed:', err);
                } finally {
                    setIsSearchingScopeProduct(false);
                }
            } else {
                setScopeProductResults([]);
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [scopeProductQuery, isFormOpen, formData.scope_type]);

    const applyFilters = (newFilters = {}) => {
        router.get(
            '/crm/vouchers',
            {
                search,
                type: selectedType,
                status: selectedStatus,
                bu: selectedBu,
                source: selectedSource,
                visibility: selectedVisibility,
                ...newFilters,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const handleCopy = (code) => {
        navigator.clipboard.writeText(code);
        setCopiedCode(code);
        setTimeout(() => setCopiedCode(null), 2000);
    };

    const handleOpenCreate = () => {
        const now = new Date();
        const thirtyDaysLater = new Date(now.getTime() + 30 * 24 * 60 * 60 * 1000);

        setEditingCoupon(null);
        setFormData({
            code: 'PROMO' + Math.floor(100 + Math.random() * 900),
            title: 'Kupon Promo Spesial Tokopon',
            description: 'Gunakan kupon ini saat checkout untuk potongan harga ekstra.',
            type: 'PRODUCT_DISCOUNT_FIXED',
            discount_value: '25000',
            max_discount_amount: '',
            min_purchase_amount: '250000',
            usage_limit_total: '100',
            usage_limit_per_user: 1,
            start_date: now.toISOString().slice(0, 16),
            end_date: thirtyDaysLater.toISOString().slice(0, 16),
            business_unit_id: '',
            is_active: true,
            is_public: true,
            scope_type: 'all',
            scope_values: [],
            allow_stack_flash_sale: false,
            fulfillment_scope: 'all',
            first_order_only: false,
        });
        setSelectedScopeProducts([]);
        setScopeProductQuery('');
        setScopeProductResults([]);
        setFormErrors({});
        setIsFormOpen(true);
    };

    const handleOpenEdit = (coupon) => {
        setEditingCoupon(coupon);
        setFormData({
            code: coupon.code,
            title: coupon.title,
            description: coupon.description || '',
            type: coupon.type,
            discount_value: String(Math.round(Number(coupon.discount_value || 0))),
            max_discount_amount: coupon.max_discount_amount ? String(Math.round(Number(coupon.max_discount_amount))) : '',
            min_purchase_amount: String(Math.round(Number(coupon.min_purchase_amount || 0))),
            usage_limit_total: coupon.usage_limit_total || '',
            usage_limit_per_user: coupon.usage_limit_per_user || 1,
            start_date: coupon.start_date_iso || '',
            end_date: coupon.end_date_iso || '',
            business_unit_id: coupon.business_unit_id || '',
            is_active: Boolean(coupon.is_active),
            is_public: coupon.is_public !== undefined ? Boolean(coupon.is_public) : true,
            scope_type: coupon.scope_type || 'all',
            scope_values: Array.isArray(coupon.scope_values) ? coupon.scope_values : [],
            allow_stack_flash_sale: Boolean(coupon.allow_stack_flash_sale),
            fulfillment_scope: coupon.fulfillment_scope || 'all',
            first_order_only: Boolean(coupon.first_order_only),
        });
        setSelectedScopeProducts(Array.isArray(coupon.scope_products) ? coupon.scope_products : []);
        setScopeProductQuery('');
        setScopeProductResults([]);
        setFormErrors({});
        setIsFormOpen(true);
    };

    const isFormPercent = formData.type.includes('PERCENT');

    const handleScopeTypeChange = (nextType) => {
        setFormData((prev) => ({
            ...prev,
            scope_type: nextType,
            scope_values: [],
        }));
        setSelectedScopeProducts([]);
        setScopeProductQuery('');
        setScopeProductResults([]);
    };

    const toggleScopeValue = (val) => {
        setFormData((prev) => {
            const current = Array.isArray(prev.scope_values) ? prev.scope_values : [];
            const exists = current.includes(val);
            return {
                ...prev,
                scope_values: exists ? current.filter((item) => item !== val) : [...current, val],
            };
        });
    };

    const addScopeProduct = (prod) => {
        setSelectedScopeProducts((prev) => (prev.some((p) => p.id === prod.id) ? prev : [...prev, prod]));
        setFormData((prev) => {
            const current = Array.isArray(prev.scope_values) ? prev.scope_values.map(Number) : [];
            return {
                ...prev,
                scope_values: current.includes(prod.id) ? current : [...current, prod.id],
            };
        });
        setScopeProductQuery('');
        setScopeProductResults([]);
    };

    const removeScopeProduct = (prodId) => {
        setSelectedScopeProducts((prev) => prev.filter((p) => p.id !== prodId));
        setFormData((prev) => ({
            ...prev,
            scope_values: (Array.isArray(prev.scope_values) ? prev.scope_values : []).filter((id) => Number(id) !== Number(prodId)),
        }));
    };

    const handleSubmitForm = (e) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});

        const payload = {
            ...formData,
            discount_value: isFormPercent ? Number(formData.discount_value || 0) : Number(stripNonDigits(formData.discount_value) || 0),
            min_purchase_amount: Number(stripNonDigits(formData.min_purchase_amount) || 0),
            max_discount_amount: formData.max_discount_amount ? Number(stripNonDigits(formData.max_discount_amount)) : null,
            usage_limit_total: formData.usage_limit_total ? Number(formData.usage_limit_total) : null,
        };

        if (editingCoupon) {
            router.put(`/crm/vouchers/${editingCoupon.id}`, payload, {
                onSuccess: () => {
                    setIsFormOpen(false);
                    setIsSubmitting(false);
                },
                onError: (errors) => {
                    setFormErrors(errors);
                    setIsSubmitting(false);
                },
            });
        } else {
            router.post('/crm/vouchers', payload, {
                onSuccess: () => {
                    setIsFormOpen(false);
                    setIsSubmitting(false);
                },
                onError: (errors) => {
                    setFormErrors(errors);
                    setIsSubmitting(false);
                },
            });
        }
    };

    const handleToggleActive = async (coupon) => {
        try {
            await axios.post(`/crm/vouchers/${coupon.id}/toggle-active`);
            applyFilters();
        } catch (err) {
            alert('Gagal mengubah status kupon');
        }
    };

    const handleDelete = (coupon) => {
        if (coupon.used_count > 0 || coupon.redemptions_count > 0) {
            alert('Voucher yang sudah pernah digunakan tidak dapat dihapus. Anda dapat menonaktifkannya.');
            return;
        }

        if (confirm(`Yakin ingin menghapus voucher #${coupon.code}?`)) {
            router.delete(`/crm/vouchers/${coupon.id}`, {
                preserveScroll: true,
            });
        }
    };

    const handleViewRedemptions = async (coupon) => {
        setSelectedCouponRedemptions(coupon);
        setIsRedemptionsOpen(true);
        setIsLoadingRedemptions(true);

        try {
            const res = await axios.get(`/crm/vouchers/${coupon.id}/redemptions`);
            setRedemptionsList(res.data?.redemptions || []);
        } catch (err) {
            console.error('Gagal mengambil riwayat redemption:', err);
        } finally {
            setIsLoadingRedemptions(false);
        }
    };

    const renderScopeSummary = (coupon) => {
        const type = coupon.scope_type || 'all';
        const vals = Array.isArray(coupon.scope_values) ? coupon.scope_values : [];
        if (type === 'all' || vals.length === 0) return null;
        if (type === 'brands') {
            return `Brand: ${vals.slice(0, 2).join(', ')}${vals.length > 2 ? ` +${vals.length - 2}` : ''}`;
        }
        if (type === 'categories') {
            return `Kategori: ${vals.slice(0, 2).join(', ')}${vals.length > 2 ? ` +${vals.length - 2}` : ''}`;
        }
        return `${vals.length} SKU Pilihan`;
    };

    return (
        <EcommerceLayout title="Voucher & Kupon Diskon">
            <Head title="Manajemen Kupon & Voucher Promo" />

            <div className="p-5 md:p-6 max-w-7xl mx-auto space-y-6">
                {/* 1. Header & Actions Bar */}
                <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                            <span className="p-2 rounded-xl bg-amber-500/10 text-amber-600">
                                <Ticket className="w-6 h-6" />
                            </span>
                            Voucher & Kupon Diskon
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Kelola voucher publik marketing, kupon privat CS, target brand/kategori, dan guardrail anti-stacking Flash Sale.
                        </p>
                    </div>

                    <button
                        onClick={handleOpenCreate}
                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-600 hover:to-amber-700 text-white font-bold text-sm shadow-md shadow-amber-500/20 hover:shadow-lg transition-all active:scale-95"
                    >
                        <Plus className="w-4 h-4" />
                        Buat Voucher Baru
                    </button>
                </div>

                {/* 2. KPI Summary Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center font-bold">
                            <Ticket className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Kupon Aktif</div>
                            <div className="text-2xl font-black text-slate-900 mt-0.5">
                                {stats?.total_active ?? 0}
                                <span className="text-xs font-medium text-slate-400 ml-1.5">/ {stats?.total_coupons ?? 0} total</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold">
                            <ShoppingBag className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Klaim / Pakai</div>
                            <div className="text-2xl font-black text-slate-900 mt-0.5">
                                {(stats?.total_redemptions ?? 0).toLocaleString('id-ID')}
                                <span className="text-xs font-medium text-slate-400 ml-1.5">kali</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center font-bold">
                            <DollarSign className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Subsidi Diskon</div>
                            <div className="text-xl font-black text-slate-900 mt-0.5">
                                Rp {Number(stats?.total_savings ?? 0).toLocaleString('id-ID')}
                            </div>
                        </div>
                    </div>

                    <div className="bg-gradient-to-br from-indigo-900 to-slate-900 text-white p-4 rounded-2xl shadow-sm flex items-center justify-between">
                        <div>
                            <div className="text-xs font-semibold text-indigo-200 uppercase tracking-wider flex items-center gap-1.5">
                                <Sparkles className="w-3.5 h-3.5 text-amber-300" />
                                Proteksi Kupon CS
                            </div>
                            <p className="text-xs text-slate-300 mt-1 leading-relaxed">
                                Kupon closing CS otomatis privat sehingga tidak bocor di daftar promo publik.
                            </p>
                        </div>
                    </div>
                </div>

                {/* 3. Source Tabs + Filter Toolbar */}
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center gap-1 bg-white p-1.5 rounded-2xl border border-slate-200/80 shadow-2xs text-xs font-bold text-slate-600 w-fit">
                        {[
                            { key: 'all', label: `Semua Sumber (${stats?.total_coupons ?? 0})` },
                            { key: 'marketing', label: `Marketing (${stats?.total_marketing ?? 0})` },
                            { key: 'cs_quick', label: `Quick Closing CS (${stats?.total_cs_quick ?? 0})` },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                onClick={() => {
                                    setSelectedSource(tab.key);
                                    applyFilters({ source: tab.key });
                                }}
                                className={`px-3.5 py-2 rounded-xl transition-all ${
                                    selectedSource === tab.key
                                        ? 'bg-amber-500 text-white shadow-2xs'
                                        : 'hover:text-slate-900 hover:bg-slate-50'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>

                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3 flex-1 min-w-[240px]">
                            <div className="relative flex-1 max-w-md">
                                <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari kode kupon, judul, deskripsi..."
                                    className="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500 transition-all"
                                />
                            </div>

                            <div className="hidden md:flex items-center gap-1 bg-slate-100 p-1 rounded-xl text-xs font-bold text-slate-600">
                                {[
                                    { key: 'all', label: 'Semua' },
                                    { key: 'active', label: 'Aktif' },
                                    { key: 'inactive', label: 'Nonaktif' },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        onClick={() => {
                                            setSelectedStatus(tab.key);
                                            applyFilters({ status: tab.key });
                                        }}
                                        className={`px-3 py-1.5 rounded-lg transition-all ${
                                            selectedStatus === tab.key
                                                ? 'bg-white text-slate-900 shadow-2xs'
                                                : 'hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="flex items-center gap-2 flex-wrap">
                            <select
                                value={selectedVisibility}
                                onChange={(e) => {
                                    setSelectedVisibility(e.target.value);
                                    applyFilters({ visibility: e.target.value });
                                }}
                                className="bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                            >
                                <option value="all">Semua Visibilitas</option>
                                <option value="public">Publik</option>
                                <option value="private">Privat (Kode Rahasia)</option>
                            </select>

                            <select
                                value={selectedType}
                                onChange={(e) => {
                                    setSelectedType(e.target.value);
                                    applyFilters({ type: e.target.value });
                                }}
                                className="bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                            >
                                <option value="">Semua Tipe Diskon</option>
                                {couponTypes?.map((t) => (
                                    <option key={t.value} value={t.value}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={selectedBu}
                                onChange={(e) => {
                                    setSelectedBu(e.target.value);
                                    applyFilters({ bu: e.target.value });
                                }}
                                className="bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                            >
                                <option value="">Semua Toko / BU</option>
                                {businessUnits?.map((bu) => (
                                    <option key={bu.id} value={bu.id}>
                                        {bu.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                </div>

                {/* 4. Voucher Grid Cards */}
                {coupons?.data?.length === 0 ? (
                    <div className="bg-white rounded-2xl border border-slate-200/80 p-12 text-center">
                        <div className="w-16 h-16 rounded-2xl bg-amber-50 text-amber-500 mx-auto flex items-center justify-center mb-3">
                            <Ticket className="w-8 h-8" />
                        </div>
                        <h3 className="text-base font-bold text-slate-800">Tidak ada voucher ditemukan</h3>
                        <p className="text-sm text-slate-500 mt-1 max-w-md mx-auto">
                            Coba ubah kata kunci pencarian atau buat kupon voucher diskon baru untuk pembeli.
                        </p>
                        <button
                            onClick={handleOpenCreate}
                            className="mt-4 px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-xl transition-all shadow-2xs"
                        >
                            Buat Kupon Sekarang
                        </button>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {coupons.data.map((coupon) => {
                            const isPercent = coupon.type.includes('PERCENT');
                            const isShipping = coupon.type.includes('SHIPPING');
                            const scopeSummary = renderScopeSummary(coupon);

                            return (
                                <div
                                    key={coupon.id}
                                    className={`relative bg-white rounded-2xl border transition-all duration-200 overflow-hidden shadow-2xs hover:shadow-md flex flex-col justify-between ${
                                        coupon.is_active
                                            ? 'border-slate-200/90 hover:border-amber-400'
                                            : 'border-slate-200 opacity-70 bg-slate-50/50'
                                    }`}
                                >
                                    <div>
                                        {/* Top Strip */}
                                        <div className="p-4 border-b border-dashed border-slate-200 flex items-start justify-between gap-3">
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                <div
                                                    className={`w-10 h-10 rounded-xl flex items-center justify-center font-black text-sm shrink-0 ${
                                                        isShipping
                                                            ? 'bg-blue-50 text-blue-600 border border-blue-200/60'
                                                            : 'bg-amber-50 text-amber-600 border border-amber-200/60'
                                                    }`}
                                                >
                                                    {isPercent ? <Percent className="w-5 h-5" /> : <DollarSign className="w-5 h-5" />}
                                                </div>

                                                <div className="min-w-0">
                                                    <div className="font-extrabold text-sm text-slate-900 tracking-tight truncate">
                                                        {coupon.title}
                                                    </div>
                                                    <span className="text-[11px] text-slate-400 font-medium block truncate">
                                                        {isShipping ? 'Potongan Ongkir' : 'Diskon Produk'} • {coupon.business_unit_name || 'Semua Store'}
                                                    </span>
                                                </div>
                                            </div>

                                            <button
                                                onClick={() => handleToggleActive(coupon)}
                                                title={coupon.is_active ? 'Klik untuk nonaktifkan' : 'Klik untuk aktifkan'}
                                                className="text-slate-400 hover:text-slate-600 transition-colors shrink-0"
                                            >
                                                {coupon.is_active ? (
                                                    <ToggleRight className="w-7 h-7 text-emerald-500" />
                                                ) : (
                                                    <ToggleLeft className="w-7 h-7 text-slate-300" />
                                                )}
                                            </button>
                                        </div>

                                        {/* Middle Voucher Value */}
                                        <div className="p-4 space-y-3">
                                            {/* Badges Visibility & Guardrails */}
                                            <div className="flex flex-wrap gap-1">
                                                {coupon.source === 'cs_quick' && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200 text-[10px] font-bold">
                                                        CS Closing
                                                    </span>
                                                )}
                                                {coupon.is_public ? (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                                        <Globe className="w-2.5 h-2.5" />
                                                        Publik
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-800 text-white text-[10px] font-bold">
                                                        <Lock className="w-2.5 h-2.5" />
                                                        Privat
                                                    </span>
                                                )}
                                                {!coupon.allow_stack_flash_sale && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">
                                                        <ShieldAlert className="w-2.5 h-2.5" />
                                                        No Stack FS
                                                    </span>
                                                )}
                                                {coupon.first_order_only && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                                        <UserCheck className="w-2.5 h-2.5" />
                                                        Order Pertama
                                                    </span>
                                                )}
                                                {coupon.fulfillment_scope === 'pickup' && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-teal-50 text-teal-700 border border-teal-200 text-[10px] font-bold">
                                                        <Store className="w-2.5 h-2.5" />
                                                        Khusus Pickup
                                                    </span>
                                                )}
                                                {coupon.fulfillment_scope === 'delivery' && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-bold">
                                                        <Truck className="w-2.5 h-2.5" />
                                                        Khusus Delivery
                                                    </span>
                                                )}
                                                {scopeSummary && (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                                        <Tag className="w-2.5 h-2.5" />
                                                        {scopeSummary}
                                                    </span>
                                                )}
                                            </div>

                                            <div className="flex items-baseline justify-between gap-2">
                                                <div className="text-xl font-black text-slate-900 tracking-tight">
                                                    {isPercent
                                                        ? `${coupon.discount_value}% OFF`
                                                        : `Rp ${Number(coupon.discount_value).toLocaleString('id-ID')}`}
                                                </div>

                                                <button
                                                    onClick={() => handleCopy(coupon.code)}
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 font-mono font-bold text-xs tracking-wider border border-amber-200/80 transition-colors group shrink-0"
                                                >
                                                    <span>{coupon.code}</span>
                                                    {copiedCode === coupon.code ? (
                                                        <Check className="w-3.5 h-3.5 text-emerald-600" />
                                                    ) : (
                                                        <Copy className="w-3.5 h-3.5 text-amber-600 opacity-60 group-hover:opacity-100" />
                                                    )}
                                                </button>
                                            </div>

                                            <p className="text-xs text-slate-500 line-clamp-2 leading-relaxed">
                                                {coupon.description || 'Tidak ada deskripsi tambahan.'}
                                            </p>

                                            <div className="grid grid-cols-2 gap-2 text-[11px] text-slate-500 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
                                                <div>
                                                    <span className="text-slate-400 block">Min. Belanja:</span>
                                                    <span className="font-bold text-slate-700">
                                                        Rp {Number(coupon.min_purchase_amount).toLocaleString('id-ID')}
                                                    </span>
                                                </div>
                                                <div>
                                                    <span className="text-slate-400 block">Maks. Diskon:</span>
                                                    <span className="font-bold text-slate-700">
                                                        {coupon.max_discount_amount
                                                            ? `Rp ${Number(coupon.max_discount_amount).toLocaleString('id-ID')}`
                                                            : 'Tanpa Batas'}
                                                    </span>
                                                </div>
                                            </div>

                                            <div className="space-y-1">
                                                <div className="flex items-center justify-between text-[11px]">
                                                    <span className="text-slate-400 font-medium">Terpakai:</span>
                                                    <span className="font-bold text-slate-700">
                                                        {coupon.used_count}{' '}
                                                        <span className="text-slate-400 font-normal">
                                                            / {coupon.usage_limit_total ? `${coupon.usage_limit_total} kuota` : 'Unlimited'}
                                                        </span>
                                                    </span>
                                                </div>
                                                {coupon.usage_limit_total && (
                                                    <div className="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                                        <div
                                                            className={`h-full rounded-full transition-all ${
                                                                coupon.used_count >= coupon.usage_limit_total
                                                                    ? 'bg-rose-500'
                                                                    : 'bg-amber-500'
                                                            }`}
                                                            style={{
                                                                width: `${Math.min(
                                                                    100,
                                                                    (coupon.used_count / coupon.usage_limit_total) * 100
                                                                )}%`,
                                                            }}
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Bottom Footer Actions */}
                                    <div className="px-4 py-2.5 bg-slate-50/80 border-t border-slate-100 flex items-center justify-between text-xs">
                                        <div className="flex items-center gap-1.5 text-slate-400 text-[11px]">
                                            <Clock className="w-3.5 h-3.5" />
                                            <span>
                                                {coupon.end_date
                                                    ? coupon.is_expired
                                                        ? 'Kedaluwarsa'
                                                        : `Berakhir ${coupon.end_date.slice(0, 10)}`
                                                    : 'Selamanya'}
                                            </span>
                                        </div>

                                        <div className="flex items-center gap-1">
                                            <button
                                                onClick={() => handleViewRedemptions(coupon)}
                                                className="px-2 py-1 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 font-semibold text-[11px] transition-colors"
                                                title="Lihat riwayat pemakaian"
                                            >
                                                Riwayat ({coupon.redemptions_count})
                                            </button>
                                            <button
                                                onClick={() => handleOpenEdit(coupon)}
                                                className="p-1.5 rounded-lg text-slate-500 hover:text-indigo-600 hover:bg-indigo-50 transition-colors"
                                                title="Edit voucher"
                                            >
                                                <Edit2 className="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                onClick={() => handleDelete(coupon)}
                                                className="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition-colors"
                                                title="Hapus voucher"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}

                {/* 5. Pagination */}
                {coupons?.links && coupons.links.length > 3 && (
                    <div className="flex items-center justify-center gap-1 mt-6">
                        {coupons.links.map((link, idx) => (
                            <button
                                key={idx}
                                disabled={!link.url}
                                onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true })}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                                className={`px-3 py-1.5 rounded-xl text-xs font-bold transition-all ${
                                    link.active
                                        ? 'bg-amber-500 text-white shadow-2xs'
                                        : link.url
                                        ? 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'
                                        : 'text-slate-300 cursor-not-allowed'
                                }`}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Modal Form (Create / Edit) — scrollable & responsive */}
            {isFormOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4">
                    <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs" onClick={() => setIsFormOpen(false)} />

                    <form
                        onSubmit={handleSubmitForm}
                        className="relative bg-white rounded-3xl shadow-2xl border border-slate-100 max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden z-10 animate-in fade-in zoom-in-95 duration-150"
                    >
                        {/* Sticky Header */}
                        <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
                            <div>
                                <h3 className="text-lg font-black text-slate-900 tracking-tight">
                                    {editingCoupon ? `Edit Voucher #${editingCoupon.code}` : 'Buat Kupon Promo Baru'}
                                </h3>
                                <p className="text-xs text-slate-500">
                                    Atur nominal, target brand/kategori/SKU, visibilitas, dan guardrail promo.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsFormOpen(false)}
                                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors shrink-0"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {/* Scrollable Body */}
                        <div className="p-6 overflow-y-auto flex-1 space-y-5">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Kode Voucher *</label>
                                    <input
                                        type="text"
                                        value={formData.code}
                                        onChange={(e) => setFormData({ ...formData, code: e.target.value.toUpperCase() })}
                                        placeholder="Contoh: HEMAT50"
                                        required
                                        className="w-full px-3.5 py-2 uppercase font-mono font-bold bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                    />
                                    {formErrors.code && <p className="text-rose-500 text-[11px] mt-1">{formErrors.code}</p>}
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Judul Promo *</label>
                                    <input
                                        type="text"
                                        value={formData.title}
                                        onChange={(e) => setFormData({ ...formData, title: e.target.value })}
                                        placeholder="Contoh: Diskon Gajian Seru"
                                        required
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                    />
                                    {formErrors.title && <p className="text-rose-500 text-[11px] mt-1">{formErrors.title}</p>}
                                </div>
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Deskripsi Singkat</label>
                                <textarea
                                    value={formData.description}
                                    onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                    rows={2}
                                    placeholder="Syarat dan penjelasan voucher untuk pembeli..."
                                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Tipe Diskon *</label>
                                    <select
                                        value={formData.type}
                                        onChange={(e) => {
                                            const nextType = e.target.value;
                                            const nextIsPercent = nextType.includes('PERCENT');
                                            setFormData((prev) => ({
                                                ...prev,
                                                type: nextType,
                                                discount_value: nextIsPercent && Number(stripNonDigits(prev.discount_value)) > 100 ? '10' : prev.discount_value,
                                            }));
                                        }}
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                    >
                                        {couponTypes?.map((t) => (
                                            <option key={t.value} value={t.value}>
                                                {t.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">
                                        Nilai Diskon ({isFormPercent ? '1–100%' : 'Rp'}) *
                                    </label>
                                    {isFormPercent ? (
                                        <input
                                            type="number"
                                            value={formData.discount_value}
                                            onChange={(e) => setFormData({ ...formData, discount_value: e.target.value })}
                                            required
                                            min={1}
                                            max={100}
                                            className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                        />
                                    ) : (
                                        <div className="relative">
                                            <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                value={formatDots(formData.discount_value)}
                                                onChange={(e) => setFormData({ ...formData, discount_value: stripNonDigits(e.target.value) })}
                                                required
                                                className="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                            />
                                        </div>
                                    )}
                                    {formErrors.discount_value && <p className="text-rose-500 text-[11px] mt-1">{formErrors.discount_value}</p>}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Min. Belanja (Rp)</label>
                                    <div className="relative">
                                        <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                        <input
                                            type="text"
                                            inputMode="numeric"
                                            value={formatDots(formData.min_purchase_amount)}
                                            onChange={(e) => setFormData({ ...formData, min_purchase_amount: stripNonDigits(e.target.value) })}
                                            placeholder="0"
                                            className="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Maks. Diskon (Rp, Opsional)</label>
                                    <div className="relative">
                                        <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                        <input
                                            type="text"
                                            inputMode="numeric"
                                            value={formatDots(formData.max_discount_amount)}
                                            onChange={(e) => setFormData({ ...formData, max_discount_amount: stripNonDigits(e.target.value) })}
                                            placeholder="Tanpa batas"
                                            className="w-full pl-9 pr-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Target Scope Section */}
                            <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                                <div className="flex items-center justify-between flex-wrap gap-2">
                                    <label className="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                        <Tag className="w-3.5 h-3.5 text-amber-600" />
                                        Target Produk Berlaku
                                    </label>
                                    <span className="text-[11px] text-slate-500 font-semibold">
                                        {SCOPE_LABELS[formData.scope_type] || 'Semua Produk'}
                                    </span>
                                </div>

                                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    {Object.entries(SCOPE_LABELS).map(([key, label]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() => handleScopeTypeChange(key)}
                                            className={`py-2 px-2 rounded-xl text-[11px] font-bold border transition-all ${
                                                formData.scope_type === key
                                                    ? 'bg-amber-500 text-white border-amber-500 shadow-2xs'
                                                    : 'bg-white text-slate-600 border-slate-200 hover:border-amber-300'
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>

                                {formData.scope_type === 'brands' && (
                                    <div className="space-y-2">
                                        <div className="text-[11px] text-slate-500">
                                            Pilih brand yang boleh memakai voucher ini ({formData.scope_values.length} dipilih):
                                        </div>
                                        <div className="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto p-2 bg-white rounded-xl border border-slate-200">
                                            {availableBrands.map((brand) => {
                                                const active = formData.scope_values.includes(brand);
                                                return (
                                                    <button
                                                        key={brand}
                                                        type="button"
                                                        onClick={() => toggleScopeValue(brand)}
                                                        className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all ${
                                                            active
                                                                ? 'bg-amber-500 text-white border-amber-500'
                                                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-amber-300'
                                                        }`}
                                                    >
                                                        {brand}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {formData.scope_type === 'categories' && (
                                    <div className="space-y-2">
                                        <div className="text-[11px] text-slate-500">
                                            Pilih kategori yang boleh memakai voucher ini ({formData.scope_values.length} dipilih):
                                        </div>
                                        <div className="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto p-2 bg-white rounded-xl border border-slate-200">
                                            {availableCategories.map((cat) => {
                                                const active = formData.scope_values.includes(cat);
                                                return (
                                                    <button
                                                        key={cat}
                                                        type="button"
                                                        onClick={() => toggleScopeValue(cat)}
                                                        className={`px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all ${
                                                            active
                                                                ? 'bg-amber-500 text-white border-amber-500'
                                                                : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-amber-300'
                                                        }`}
                                                    >
                                                        {cat}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {formData.scope_type === 'products' && (
                                    <div className="space-y-2">
                                        <div className="relative">
                                            <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                            <input
                                                type="text"
                                                value={scopeProductQuery}
                                                onChange={(e) => setScopeProductQuery(e.target.value)}
                                                placeholder="Cari nama produk atau SKU untuk ditambahkan..."
                                                className="w-full pl-9 pr-3 py-2 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                            />
                                            {isSearchingScopeProduct && (
                                                <Loader2 className="w-3.5 h-3.5 text-amber-500 animate-spin absolute right-3 top-1/2 -translate-y-1/2" />
                                            )}
                                            {scopeProductResults.length > 0 && (
                                                <div className="absolute top-full left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg z-20 max-h-44 overflow-y-auto divide-y divide-slate-100">
                                                    {scopeProductResults.map((p) => (
                                                        <button
                                                            key={p.id}
                                                            type="button"
                                                            onClick={() => addScopeProduct(p)}
                                                            className="w-full px-3 py-2 text-left hover:bg-amber-50/70 transition-colors flex items-center justify-between gap-2 text-xs"
                                                        >
                                                            <div className="min-w-0">
                                                                <div className="font-bold text-slate-900 truncate">{p.name}</div>
                                                                <div className="text-[10px] text-slate-400 font-mono">{p.item_no}</div>
                                                            </div>
                                                            <span className="text-[11px] font-semibold text-amber-700 shrink-0">+ Tambah</span>
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
                                        </div>

                                        {selectedScopeProducts.length > 0 && (
                                            <div className="flex flex-wrap gap-1.5">
                                                {selectedScopeProducts.map((p) => (
                                                    <span
                                                        key={p.id}
                                                        className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-100/80 text-amber-900 text-[11px] font-bold"
                                                    >
                                                        <span className="max-w-[180px] truncate">{p.name}</span>
                                                        <button
                                                            type="button"
                                                            onClick={() => removeScopeProduct(p.id)}
                                                            className="text-amber-700 hover:text-rose-600"
                                                        >
                                                            <X className="w-3 h-3" />
                                                        </button>
                                                    </span>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            {/* Kuota, Store, & Fulfillment Scope */}
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Kuota Total</label>
                                    <input
                                        type="number"
                                        value={formData.usage_limit_total}
                                        onChange={(e) => setFormData({ ...formData, usage_limit_total: e.target.value })}
                                        placeholder="Unlimited"
                                        min={1}
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    />
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Store / Unit Bisnis</label>
                                    <select
                                        value={formData.business_unit_id}
                                        onChange={(e) => setFormData({ ...formData, business_unit_id: e.target.value })}
                                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    >
                                        <option value="">Semua Store</option>
                                        {businessUnits?.map((bu) => (
                                            <option key={bu.id} value={bu.id}>
                                                {bu.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Metode Pengambilan</label>
                                    <select
                                        value={formData.fulfillment_scope}
                                        onChange={(e) => setFormData({ ...formData, fulfillment_scope: e.target.value })}
                                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    >
                                        {Object.entries(FULFILLMENT_LABELS).map(([key, label]) => (
                                            <option key={key} value={key}>{label}</option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Mulai Berlaku</label>
                                    <input
                                        type="datetime-local"
                                        value={formData.start_date}
                                        onChange={(e) => setFormData({ ...formData, start_date: e.target.value })}
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    />
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Berakhir Pada</label>
                                    <input
                                        type="datetime-local"
                                        value={formData.end_date}
                                        onChange={(e) => setFormData({ ...formData, end_date: e.target.value })}
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                    />
                                </div>
                            </div>

                            {/* Guardrails & Visibility Toggles */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                                <label className="flex items-start gap-2.5 text-xs cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={formData.is_active}
                                        onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                                        className="w-4 h-4 mt-0.5 rounded text-amber-600 focus:ring-amber-500 border-slate-300"
                                    />
                                    <div>
                                        <span className="font-bold text-slate-800 block">Aktifkan Voucher</span>
                                        <span className="text-[11px] text-slate-500">Bisa diklaim selama periode berlaku.</span>
                                    </div>
                                </label>

                                <label className="flex items-start gap-2.5 text-xs cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={formData.is_public}
                                        onChange={(e) => setFormData({ ...formData, is_public: e.target.checked })}
                                        className="w-4 h-4 mt-0.5 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300"
                                    />
                                    <div>
                                        <span className="font-bold text-slate-800 block">Tampilkan ke Publik</span>
                                        <span className="text-[11px] text-slate-500">Matikan jika khusus kode rahasia / VIP.</span>
                                    </div>
                                </label>

                                <label className="flex items-start gap-2.5 text-xs cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={formData.allow_stack_flash_sale}
                                        onChange={(e) => setFormData({ ...formData, allow_stack_flash_sale: e.target.checked })}
                                        className="w-4 h-4 mt-0.5 rounded text-rose-600 focus:ring-rose-500 border-slate-300"
                                    />
                                    <div>
                                        <span className="font-bold text-slate-800 block">Boleh Digabung Flash Sale</span>
                                        <span className="text-[11px] text-slate-500">Default mati agar tidak double discount.</span>
                                    </div>
                                </label>

                                <label className="flex items-start gap-2.5 text-xs cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={formData.first_order_only}
                                        onChange={(e) => setFormData({ ...formData, first_order_only: e.target.checked })}
                                        className="w-4 h-4 mt-0.5 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300"
                                    />
                                    <div>
                                        <span className="font-bold text-slate-800 block">Khusus Pembelian Pertama</span>
                                        <span className="text-[11px] text-slate-500">Hanya untuk akun belum pernah order.</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        {/* Sticky Footer */}
                        <div className="px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2.5 shrink-0">
                            <button
                                type="button"
                                onClick={() => setIsFormOpen(false)}
                                className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200/70 text-xs font-bold transition-colors"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={isSubmitting}
                                className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-600 hover:to-amber-700 text-white text-xs font-bold shadow-md shadow-amber-500/20 disabled:opacity-50 transition-all"
                            >
                                {isSubmitting && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                {editingCoupon ? 'Simpan Perubahan' : 'Terbitkan Voucher'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Modal Riwayat Klaim / Redemptions */}
            {isRedemptionsOpen && (
                <div className="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs" onClick={() => setIsRedemptionsOpen(false)} />

                    <div className="relative bg-white rounded-3xl shadow-2xl border border-slate-100 max-w-2xl w-full p-6 z-10 animate-in fade-in zoom-in-95 duration-150">
                        <div className="flex items-center justify-between pb-4 border-b border-slate-100">
                            <div>
                                <h3 className="text-lg font-black text-slate-900 tracking-tight flex items-center gap-2">
                                    <Ticket className="w-5 h-5 text-amber-500" />
                                    Riwayat Klaim #{selectedCouponRedemptions?.code}
                                </h3>
                                <p className="text-xs text-slate-500">
                                    Daftar transaksi dan pembeli yang menggunakan voucher ini.
                                </p>
                            </div>
                            <button
                                onClick={() => setIsRedemptionsOpen(false)}
                                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="mt-4 max-h-96 overflow-y-auto">
                            {isLoadingRedemptions ? (
                                <div className="p-8 text-center text-slate-400 flex flex-col items-center gap-2">
                                    <Loader2 className="w-6 h-6 animate-spin text-amber-500" />
                                    <span className="text-xs font-medium">Memuat riwayat pemakaian...</span>
                                </div>
                            ) : redemptionsList.length === 0 ? (
                                <div className="p-8 text-center text-slate-400">
                                    <Ticket className="w-8 h-8 mx-auto text-slate-300 mb-2" />
                                    <p className="text-xs font-medium">Belum ada pelanggan yang mengklaim voucher ini.</p>
                                </div>
                            ) : (
                                <div className="divide-y divide-slate-100">
                                    {redemptionsList.map((item) => (
                                        <div key={item.id} className="py-3 flex items-center justify-between gap-3 text-xs">
                                            <div>
                                                <div className="font-bold text-slate-900">{item.customer_name}</div>
                                                <div className="text-[11px] text-slate-400 font-mono mt-0.5">
                                                    {item.customer_phone} • Order {item.order_number}
                                                </div>
                                            </div>

                                            <div className="text-right">
                                                <div className="font-extrabold text-emerald-600">
                                                    - Rp {Number(item.discount_applied).toLocaleString('id-ID')}
                                                </div>
                                                <div className="text-[10.5px] text-slate-400 mt-0.5">{item.created_at}</div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="pt-4 border-t border-slate-100 flex justify-end">
                            <button
                                onClick={() => setIsRedemptionsOpen(false)}
                                className="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition-colors"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </EcommerceLayout>
    );
}
