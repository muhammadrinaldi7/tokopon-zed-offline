import React, { useState, useEffect, useMemo } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    Zap,
    Plus,
    Clock,
    ShoppingBag,
    Search,
    Trash2,
    ToggleLeft,
    ToggleRight,
    X,
    Loader2,
    Flame,
    AlertTriangle,
    Layers,
    Smartphone,
    CheckSquare,
    Square,
    Tag,
    Percent,
    DollarSign,
    Edit2,
} from 'lucide-react';
import axios from 'axios';
import { formatRupiahInput, parseRupiahDigits } from '@/Utils/formatCurrencyInput';

const formatRp = (val) => {
    const num = Number(val || 0);
    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
};

const toLocalDatetimeInput = (date) => {
    const d = date instanceof Date ? date : new Date(date);
    if (Number.isNaN(d.getTime())) return '';
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const formatRemainingShort = (seconds) => {
    const total = Math.max(0, Math.floor(Number(seconds || 0)));
    const days = Math.floor(total / 86400);
    const hours = Math.floor((total % 86400) / 3600);
    const mins = Math.floor((total % 3600) / 60);
    if (days > 0) return `${days}h ${hours}j ${mins}m`;
    if (hours > 0) return `${hours}j ${mins}m`;
    return `${mins}m`;
};

const DURATION_PRESETS = [
    { label: '⚡ 2 Jam', hours: 2 },
    { label: '🔥 3 Jam', hours: 3 },
    { label: '6 Jam', hours: 6 },
    { label: '12 Jam', hours: 12 },
    { label: '24 Jam', hours: 24 },
    { label: '3 Hari', hours: 72 },
    { label: '7 Hari', hours: 168 },
];

const computePromoPrice = (normalPrice, pricingType, pricingValue) => {
    const normal = Number(normalPrice || 0);
    const val = Number(pricingValue || 0);
    if (!val || val <= 0) return normal;
    if (pricingType === 'discount_amount') {
        return Math.max(0, Math.round(normal - val));
    }
    if (pricingType === 'discount_percent') {
        const pct = Math.min(99, Math.max(0, val));
        return Math.max(0, Math.round(normal * (1 - pct / 100)));
    }
    return Math.max(0, Math.round(val));
};

export default function FlashSaleIndex({
    flashSales = [],
    stats = {},
}) {
    const { businessUnits } = usePage().props;

    const [activeFilter, setActiveFilter] = useState('all'); // all, ongoing, upcoming, ended

    // Modal Event State
    const [isEventModalOpen, setIsEventModalOpen] = useState(false);
    const [eventFormData, setEventFormData] = useState({
        id: null,
        title: '',
        start_time: '',
        end_time: '',
        countdown_cycle_hours: '',
        business_unit_id: '',
        is_active: true,
    });
    const [isSubmittingEvent, setIsSubmittingEvent] = useState(false);

    // Modal Item (Batch Multi-Varian & Second Per-IMEI) State
    const [isItemModalOpen, setIsItemModalOpen] = useState(false);
    const [targetSession, setTargetSession] = useState(null);
    const [targetMode, setTargetMode] = useState('sku_batch'); // 'sku_batch' | 'second_units'

    // SKU Batch State
    const [productSearch, setProductSearch] = useState('');
    const [onlyInStock, setOnlyInStock] = useState(true);
    const [searchResults, setSearchResults] = useState([]);
    const [isSearchingProduct, setIsSearchingProduct] = useState(false);
    const [variantTargets, setVariantTargets] = useState([]); // daftar SKU kandidat (source + siblings)
    const [variantMeta, setVariantMeta] = useState({ suggestedQuery: '', storage: null });
    const [isLoadingVariants, setIsLoadingVariants] = useState(false);
    const [selectedProductIds, setSelectedProductIds] = useState([]);
    const [quotaStock, setQuotaStock] = useState(10);

    // Second Per-IMEI State
    const [unitSearch, setUnitSearch] = useState('');
    const [minAgingDays, setMinAgingDays] = useState('');
    const [unitResults, setUnitResults] = useState([]);
    const [isSearchingUnits, setIsSearchingUnits] = useState(false);
    const [selectedUnitsMap, setSelectedUnitsMap] = useState({}); // { [unit_id]: unitObj }

    // Pricing & Guardrail State
    const [pricingType, setPricingType] = useState('fixed_price'); // fixed_price | discount_amount | discount_percent
    const [pricingValue, setPricingValue] = useState('');
    const [allowBelowHpp, setAllowBelowHpp] = useState(false);
    const [submitError, setSubmitError] = useState(null);
    const [isSubmittingItem, setIsSubmittingItem] = useState(false);

    // Edit Item Modal State
    const [isEditItemModalOpen, setIsEditItemModalOpen] = useState(false);
    const [editingItem, setEditingItem] = useState(null);
    const [editPricingType, setEditPricingType] = useState('fixed_price');
    const [editPricingValue, setEditPricingValue] = useState('');
    const [editQuotaStock, setEditQuotaStock] = useState(1);
    const [editIsActive, setEditIsActive] = useState(true);
    const [editAllowBelowHpp, setEditAllowBelowHpp] = useState(false);
    const [editError, setEditError] = useState(null);
    const [isUpdatingItem, setIsUpdatingItem] = useState(false);

    // Open Event Create Modal (gunakan timezone lokal browser, default 3 jam agar urgensi tinggi)
    const handleOpenCreateEvent = () => {
        const now = new Date();
        const threeHoursLater = new Date(now.getTime() + 3 * 60 * 60 * 1000);

        setEventFormData({
            id: null,
            title: `Flash Sale Kilat ${now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}`,
            start_time: toLocalDatetimeInput(now),
            end_time: toLocalDatetimeInput(threeHoursLater),
            countdown_cycle_hours: '',
            business_unit_id: '',
            is_active: true,
        });
        setIsEventModalOpen(true);
    };

    const handleApplyDurationPreset = (hours) => {
        const base = eventFormData.start_time ? new Date(eventFormData.start_time) : new Date();
        const start = Number.isNaN(base.getTime()) ? new Date() : base;
        const end = new Date(start.getTime() + hours * 60 * 60 * 1000);
        setEventFormData((prev) => ({
            ...prev,
            start_time: toLocalDatetimeInput(start),
            end_time: toLocalDatetimeInput(end),
        }));
    };

    const handleOpenEditEvent = (fs) => {
        setEventFormData({
            id: fs.id,
            title: fs.title || '',
            start_time: fs.start_time_iso || '',
            end_time: fs.end_time_iso || '',
            countdown_cycle_hours: fs.countdown_cycle_hours ? String(fs.countdown_cycle_hours) : '',
            business_unit_id: fs.business_unit_id ? String(fs.business_unit_id) : '',
            is_active: Boolean(fs.is_active),
        });
        setIsEventModalOpen(true);
    };

    const handleOpenEditItem = (item) => {
        const mode = item.pricing_type || 'fixed_price';
        const initialVal = mode === 'fixed_price'
            ? String(Math.round(Number(item.flash_sale_price || 0)))
            : String(Math.round(Number(item.discount_value || 0)));

        setEditingItem(item);
        setEditPricingType(mode);
        setEditPricingValue(initialVal);
        setEditQuotaStock(item.is_unit_specific ? 1 : Number(item.quota_stock || 1));
        setEditIsActive(Boolean(item.is_active));
        setEditAllowBelowHpp(Boolean(item.is_below_hpp));
        setEditError(null);
        setIsEditItemModalOpen(true);
    };

    const editPreview = useMemo(() => {
        if (!editingItem) return null;
        const normal = Number(editingItem.original_price || 0);
        const hpp = editingItem.hpp !== null && editingItem.hpp !== undefined ? Number(editingItem.hpp) : null;
        const val = Number(editPricingValue || 0);
        const promo = val > 0 ? computePromoPrice(normal, editPricingType, val) : null;
        const margin = promo !== null && hpp !== null ? promo - hpp : null;
        const discountPercent = promo !== null && normal > 0 && promo < normal
            ? Math.round(((normal - promo) / normal) * 100)
            : 0;
        const isBelowHpp = promo !== null && hpp !== null && hpp > 0 && promo < hpp;
        const isInvalidPrice = promo !== null && (promo <= 0 || (normal > 0 && promo >= normal));

        return {
            normal,
            hpp,
            promo,
            margin,
            discountPercent,
            isBelowHpp,
            isInvalidPrice,
        };
    }, [editingItem, editPricingType, editPricingValue]);

    const handleSubmitEditItem = async (e) => {
        e.preventDefault();
        if (!editingItem) return;
        setEditError(null);

        const valNum = Number(editPricingValue || 0);
        if (!valNum || valNum <= 0) {
            setEditError({ message: 'Masukkan nominal harga atau diskon yang valid (> 0).' });
            return;
        }
        if (editPreview?.isInvalidPrice) {
            setEditError({ message: 'Harga promo harus lebih rendah dari harga normal dan > Rp 0.' });
            return;
        }
        if (editPreview?.isBelowHpp && !editAllowBelowHpp) {
            setEditError({
                code: 'hpp_warning',
                message: 'Harga promo berada di bawah HPP. Centang konfirmasi override untuk melanjutkan.',
            });
            return;
        }

        const minQuota = Math.max(1, Number(editingItem.sold_stock || 0));
        if (!editingItem.is_unit_specific && Number(editQuotaStock || 0) < minQuota) {
            setEditError({ message: `Kuota stok tidak boleh kurang dari jumlah terjual (${editingItem.sold_stock || 0}).` });
            return;
        }

        setIsUpdatingItem(true);
        try {
            const res = await axios.put(`/crm/flash-sale/item/${editingItem.id}`, {
                pricing_type: editPricingType,
                pricing_value: valNum,
                quota_stock: editingItem.is_unit_specific ? 1 : Number(editQuotaStock || 1),
                is_active: editIsActive,
                allow_below_hpp: editAllowBelowHpp,
            });
            if (res.data?.success) {
                setIsEditItemModalOpen(false);
                setEditingItem(null);
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            const data = err.response?.data;
            setEditError({
                code: data?.code || 'error',
                message: data?.message || 'Gagal memperbarui item promo Flash Sale.',
            });
        } finally {
            setIsUpdatingItem(false);
        }
    };

    const handleSubmitEvent = (e) => {
        e.preventDefault();
        setIsSubmittingEvent(true);

        const payload = {
            ...eventFormData,
            countdown_cycle_hours: eventFormData.countdown_cycle_hours
                ? Number(eventFormData.countdown_cycle_hours)
                : null,
        };

        router.post('/crm/flash-sale/event', payload, {
            onSuccess: () => {
                setIsEventModalOpen(false);
                setIsSubmittingEvent(false);
            },
            onError: () => setIsSubmittingEvent(false),
        });
    };

    const handleToggleEvent = async (fs) => {
        try {
            await axios.post(`/crm/flash-sale/event/${fs.id}/toggle`);
            router.reload({ preserveScroll: true });
        } catch (err) {
            alert('Gagal mengubah status sesi Flash Sale');
        }
    };

    const handleDeleteEvent = (fs) => {
        if (confirm(`Yakin ingin menghapus sesi Flash Sale '${fs.title}' dan semua produk di dalamnya?`)) {
            router.delete(`/crm/flash-sale/event/${fs.id}`, {
                preserveScroll: true,
            });
        }
    };

    // Open Batch Add Item Modal
    const handleOpenAddItem = (fs) => {
        const defaultMode = fs.is_second_session ? 'second_units' : 'sku_batch';
        setTargetSession(fs);
        setTargetMode(defaultMode);
        setPricingType(defaultMode === 'second_units' ? 'discount_amount' : 'fixed_price');
        setPricingValue('');
        setQuotaStock(10);
        setAllowBelowHpp(false);
        setSubmitError(null);

        // Reset SKU state
        setProductSearch('');
        setSearchResults([]);
        setVariantTargets([]);
        setVariantMeta({ suggestedQuery: '', storage: null });
        setSelectedProductIds([]);

        // Reset Second Units state
        setUnitSearch('');
        setMinAgingDays('');
        setUnitResults([]);
        setSelectedUnitsMap({});

        setIsItemModalOpen(true);
    };

    const handleSwitchMode = (mode) => {
        setTargetMode(mode);
        setSubmitError(null);
        setAllowBelowHpp(false);
        if (mode === 'second_units' && pricingType === 'fixed_price') {
            setPricingType('discount_amount');
            setPricingValue('');
        } else if (mode === 'sku_batch' && pricingType !== 'fixed_price' && !pricingValue) {
            setPricingType('fixed_price');
        }
    };

    // Search Products (SKU Batch tab) with debounce
    useEffect(() => {
        if (!isItemModalOpen || targetMode !== 'sku_batch') return;

        const timer = setTimeout(async () => {
            if (productSearch.trim().length >= 2) {
                setIsSearchingProduct(true);
                try {
                    const res = await axios.get('/crm/flash-sale/search-products', {
                        params: {
                            q: productSearch.trim(),
                            business_unit_id: targetSession?.business_unit_id || undefined,
                            only_in_stock: onlyInStock ? 1 : 0,
                        },
                    });
                    setSearchResults(res.data || []);
                } catch (e) {
                    console.error('Search product failed:', e);
                } finally {
                    setIsSearchingProduct(false);
                }
            } else {
                setSearchResults([]);
            }
        }, 250);

        return () => clearTimeout(timer);
    }, [productSearch, onlyInStock, isItemModalOpen, targetMode, targetSession?.business_unit_id]);

    // Search Second Units (Per-IMEI tab)
    useEffect(() => {
        if (!isItemModalOpen || targetMode !== 'second_units') return;

        const timer = setTimeout(async () => {
            setIsSearchingUnits(true);
            try {
                const res = await axios.get('/crm/flash-sale/search-second-units', {
                    params: {
                        q: unitSearch.trim() || undefined,
                        business_unit_id: targetSession?.is_second_session ? targetSession.business_unit_id : undefined,
                        min_aging_days: minAgingDays !== '' ? minAgingDays : undefined,
                        limit: 40,
                    },
                });
                setUnitResults(res.data || []);
            } catch (e) {
                console.error('Search second units failed:', e);
            } finally {
                setIsSearchingUnits(false);
            }
        }, 250);

        return () => clearTimeout(timer);
    }, [unitSearch, minAgingDays, isItemModalOpen, targetMode, targetSession?.business_unit_id, targetSession?.is_second_session]);

    // Select a SKU -> fetch sibling colors with same model & storage
    const handleSelectBaseProduct = async (product) => {
        setSearchResults([]);
        setProductSearch('');
        setIsLoadingVariants(true);
        setSubmitError(null);
        setAllowBelowHpp(false);

        try {
            const res = await axios.get('/crm/flash-sale/variant-targets', {
                params: { product_id: product.id },
            });
            const source = res.data?.source || product;
            const targets = res.data?.targets || [];
            const combined = [source, ...targets.filter((t) => t.id !== source.id)];

            setVariantTargets((prev) => {
                // Pertahankan yang sudah ada bila user memilih produk tambahan, atau replace? Replace lebih bersih utk alur 1 model multi-warna
                return combined;
            });
            setVariantMeta({
                suggestedQuery: res.data?.suggested_query || '',
                storage: res.data?.storage || null,
            });
            // Otomatis centang produk utama saja (user bisa klik "Pilih Semua Warna")
            setSelectedProductIds((prev) => (prev.includes(source.id) ? prev : [source.id]));

            if (pricingType === 'fixed_price' && !pricingValue && source.base_price > 0) {
                setPricingValue(String(Math.round(source.base_price * 0.95)));
            }
        } catch (err) {
            setVariantTargets([product]);
            setSelectedProductIds([product.id]);
            if (pricingType === 'fixed_price' && !pricingValue && product.base_price > 0) {
                setPricingValue(String(Math.round(product.base_price * 0.95)));
            }
        } finally {
            setIsLoadingVariants(false);
        }
    };

    const toggleProductSelection = (id) => {
        setAllowBelowHpp(false);
        setSubmitError(null);
        setSelectedProductIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    const selectAllVariantColors = () => {
        setAllowBelowHpp(false);
        setSubmitError(null);
        setSelectedProductIds(variantTargets.map((t) => t.id));
    };

    const clearSelectedProducts = () => {
        setSelectedProductIds([]);
        setAllowBelowHpp(false);
        setSubmitError(null);
    };

    const toggleUnitSelection = (unit) => {
        setAllowBelowHpp(false);
        setSubmitError(null);
        setSelectedUnitsMap((prev) => {
            const next = { ...prev };
            if (next[unit.unit_id]) {
                delete next[unit.unit_id];
            } else {
                next[unit.unit_id] = unit;
            }
            return next;
        });
    };

    const selectAllVisibleUnits = () => {
        setAllowBelowHpp(false);
        setSubmitError(null);
        setSelectedUnitsMap((prev) => {
            const next = { ...prev };
            unitResults.forEach((u) => {
                next[u.unit_id] = u;
            });
            return next;
        });
    };

    const clearSelectedUnits = () => {
        setSelectedUnitsMap({});
        setAllowBelowHpp(false);
        setSubmitError(null);
    };

    // Live Preview HPP & Margin
    const previewRows = useMemo(() => {
        const val = Number(pricingValue || 0);
        if (targetMode === 'sku_batch') {
            return variantTargets
                .filter((p) => selectedProductIds.includes(p.id))
                .map((p) => {
                    const normal = Number(p.base_price || 0);
                    const hpp = p.base_cost !== null && p.base_cost !== undefined ? Number(p.base_cost) : null;
                    const promo = val > 0 ? computePromoPrice(normal, pricingType, val) : null;
                    const margin = promo !== null && hpp !== null ? promo - hpp : null;
                    const isBelowHpp = promo !== null && hpp !== null && hpp > 0 && promo < hpp;
                    const isInvalidPrice = promo !== null && (promo <= 0 || (normal > 0 && promo >= normal));

                    return {
                        key: `sku-${p.id}`,
                        label: p.name,
                        sublabel: `${p.item_no || ''} · Stok: ${p.stock ?? 0}`,
                        normalPrice: normal,
                        hpp,
                        promoPrice: promo,
                        margin,
                        isBelowHpp,
                        isInvalidPrice,
                    };
                });
        }

        return Object.values(selectedUnitsMap).map((u) => {
            const normal = Number(u.sell_price || 0);
            const hpp = u.hpp !== null && u.hpp !== undefined ? Number(u.hpp) : null;
            const promo = val > 0 ? computePromoPrice(normal, pricingType, val) : null;
            const margin = promo !== null && hpp !== null ? promo - hpp : null;
            const isBelowHpp = promo !== null && hpp !== null && hpp > 0 && promo < hpp;
            const isInvalidPrice = promo !== null && (promo <= 0 || (normal > 0 && promo >= normal));

            return {
                key: `unit-${u.unit_id}`,
                label: u.name,
                sublabel: `${u.unit_code} · ${u.masked_imei} · ${u.warehouse_name}`,
                normalPrice: normal,
                hpp,
                promoPrice: promo,
                margin,
                isBelowHpp,
                isInvalidPrice,
            };
        });
    }, [targetMode, variantTargets, selectedProductIds, selectedUnitsMap, pricingType, pricingValue]);

    const belowHppCount = previewRows.filter((r) => r.isBelowHpp).length;
    const invalidPriceCount = previewRows.filter((r) => r.isInvalidPrice).length;
    const selectedCount = previewRows.length;

    const handleSubmitItemBatch = async (e) => {
        e.preventDefault();
        setSubmitError(null);

        if (selectedCount === 0) {
            setSubmitError({ message: 'Pilih minimal 1 target terlebih dahulu.' });
            return;
        }
        const valNum = Number(pricingValue || 0);
        if (!valNum || valNum <= 0) {
            setSubmitError({ message: 'Masukkan nominal harga atau diskon yang valid (> 0).' });
            return;
        }
        if (invalidPriceCount > 0) {
            setSubmitError({ message: 'Ada item yang harga promonya >= harga normal atau Rp 0. Periksa kembali nilainya.' });
            return;
        }
        if (belowHppCount > 0 && !allowBelowHpp) {
            setSubmitError({
                code: 'hpp_warning',
                message: `Terdapat ${belowHppCount} item dengan harga promo di bawah HPP. Centang konfirmasi override untuk melanjutkan.`,
            });
            return;
        }

        setIsSubmittingItem(true);
        try {
            const payload = {
                flash_sale_id: targetSession.id,
                target_mode: targetMode,
                pricing_type: pricingType,
                pricing_value: valNum,
                quota_stock: targetMode === 'second_units' ? 1 : Number(quotaStock || 1),
                allow_below_hpp: allowBelowHpp,
                ...(targetMode === 'sku_batch'
                    ? { product_ids: selectedProductIds }
                    : { unit_ids: Object.keys(selectedUnitsMap).map(Number) }),
            };

            const res = await axios.post('/crm/flash-sale/items/batch', payload);
            if (res.data?.success) {
                setIsItemModalOpen(false);
                router.reload({ preserveScroll: true });
            }
        } catch (err) {
            const data = err.response?.data;
            setSubmitError({
                code: data?.code || 'error',
                message: data?.message || 'Gagal menyimpan produk promo Flash Sale.',
                below_hpp_items: data?.below_hpp_items || [],
            });
        } finally {
            setIsSubmittingItem(false);
        }
    };

    const handleDeleteItem = (itemId) => {
        if (confirm('Hapus produk ini dari sesi Flash Sale?')) {
            router.delete(`/crm/flash-sale/item/${itemId}`, {
                preserveScroll: true,
            });
        }
    };

    const filteredSales = flashSales.filter((fs) => {
        if (activeFilter === 'all') return true;
        return fs.status === activeFilter;
    });

    const renderPricingBadge = (item) => {
        if (item.pricing_type === 'discount_percent' && item.discount_value) {
            return `Pot. ${item.discount_value}%`;
        }
        if (item.pricing_type === 'discount_amount' && item.discount_value) {
            return `Pot. ${formatRp(item.discount_value)}`;
        }
        return null;
    };

    return (
        <EcommerceLayout title="Flash Sale Kilat">
            <Head title="Manajemen Flash Sale Kilat" />

            <div className="p-5 md:p-6 max-w-7xl mx-auto space-y-6">
                {/* 1. Header & Actions Bar */}
                <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                            <span className="p-2 rounded-xl bg-rose-500/10 text-rose-600">
                                <Zap className="w-6 h-6" />
                            </span>
                            Flash Sale Kilat
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Atur promo kilat multi-varian warna (HP Baru) maupun per-IMEI (HP Second) lengkap dengan guardrail HPP.
                        </p>
                    </div>

                    <button
                        onClick={handleOpenCreateEvent}
                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-rose-500 to-rose-600 hover:from-rose-600 hover:to-rose-700 text-white font-bold text-sm shadow-md shadow-rose-500/20 hover:shadow-lg transition-all active:scale-95"
                    >
                        <Plus className="w-4 h-4" />
                        Buat Sesi Flash Sale
                    </button>
                </div>

                {/* 2. KPI Summary Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center font-bold">
                            <Flame className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Sedang Live</div>
                            <div className="text-2xl font-black text-slate-900 mt-0.5">
                                {stats?.ongoing_count ?? 0}
                                <span className="text-xs font-medium text-slate-400 ml-1.5">sesi aktif</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                            <Clock className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Akan Datang</div>
                            <div className="text-2xl font-black text-slate-900 mt-0.5">
                                {stats?.upcoming_count ?? 0}
                                <span className="text-xs font-medium text-slate-400 ml-1.5">sesi</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs flex items-center gap-4">
                        <div className="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold">
                            <ShoppingBag className="w-6 h-6" />
                        </div>
                        <div>
                            <div className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Produk Promo</div>
                            <div className="text-2xl font-black text-slate-900 mt-0.5">
                                {stats?.total_products ?? 0}
                                <span className="text-xs font-medium text-slate-400 ml-1.5">item</span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-gradient-to-br from-rose-950 to-slate-900 text-white p-4 rounded-2xl shadow-sm flex items-center justify-between">
                        <div>
                            <div className="text-xs font-semibold text-rose-200 uppercase tracking-wider flex items-center gap-1.5">
                                <span>⚡ Multi-Varian & HPP</span>
                            </div>
                            <p className="text-xs text-slate-300 mt-1 leading-relaxed">
                                Pilih banyak warna sekaligus atau tentukan promo unik untuk IMEI aging tertentu.
                            </p>
                        </div>
                    </div>
                </div>

                {/* 3. Filter Status Tabs */}
                <div className="flex flex-wrap items-center gap-1 bg-white p-1.5 rounded-2xl border border-slate-200/80 shadow-2xs text-xs font-bold text-slate-600 w-fit">
                    {[
                        { key: 'all', label: `Semua Sesi (${flashSales.length})` },
                        { key: 'ongoing', label: `Sedang Berlangsung (${stats?.ongoing_count ?? 0})` },
                        { key: 'upcoming', label: `Akan Datang (${stats?.upcoming_count ?? 0})` },
                        { key: 'ended', label: 'Telah Berakhir' },
                    ].map((tab) => (
                        <button
                            key={tab.key}
                            onClick={() => setActiveFilter(tab.key)}
                            className={`px-3.5 py-2 rounded-xl transition-all ${
                                activeFilter === tab.key
                                    ? 'bg-rose-500 text-white shadow-2xs'
                                    : 'hover:text-slate-900 hover:bg-slate-50'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {/* 4. Flash Sale Sessions List */}
                {filteredSales.length === 0 ? (
                    <div className="bg-white rounded-3xl border border-slate-200/80 p-12 text-center">
                        <div className="w-16 h-16 rounded-2xl bg-rose-50 text-rose-500 mx-auto flex items-center justify-center mb-3">
                            <Zap className="w-8 h-8" />
                        </div>
                        <h3 className="text-base font-bold text-slate-800">Tidak ada sesi Flash Sale</h3>
                        <p className="text-sm text-slate-500 mt-1 max-w-md mx-auto">
                            Buat sesi Flash Sale promo kilat baru untuk meningkatkan konversi belanja pembeli.
                        </p>
                        <button
                            onClick={handleOpenCreateEvent}
                            className="mt-4 px-4 py-2 bg-rose-500 hover:bg-rose-600 text-white text-xs font-bold rounded-xl transition-all shadow-2xs"
                        >
                            Buat Sesi Sekarang
                        </button>
                    </div>
                ) : (
                    <div className="space-y-6">
                        {filteredSales.map((fs) => (
                            <div
                                key={fs.id}
                                className="bg-white rounded-3xl border border-slate-200/80 shadow-2xs overflow-hidden"
                            >
                                {/* Session Header Bar */}
                                <div className="p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/50">
                                    <div className="flex items-center gap-3">
                                        <div
                                            className={`w-3 h-3 rounded-full shrink-0 ${
                                                fs.status === 'ongoing'
                                                    ? 'bg-emerald-500 animate-pulse'
                                                    : fs.status === 'upcoming'
                                                    ? 'bg-blue-500'
                                                    : 'bg-slate-400'
                                            }`}
                                        />
                                        <div>
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <h3 className="text-base font-black text-slate-900 tracking-tight">
                                                    {fs.title}
                                                </h3>
                                                <span
                                                    className={`px-2.5 py-0.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider ${
                                                        fs.status === 'ongoing'
                                                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                                            : fs.status === 'upcoming'
                                                            ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                                            : 'bg-slate-100 text-slate-600'
                                                    }`}
                                                >
                                                    {fs.status_label}
                                                </span>
                                                <span className={`px-2 py-0.5 rounded-full text-[10.5px] font-semibold ${fs.is_second_session ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-slate-100 text-slate-600'}`}>
                                                    {fs.business_unit_name}
                                                </span>
                                                {fs.is_primary_live && (
                                                    <span className="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                        🔥 Prioritas Utama Storefront
                                                    </span>
                                                )}
                                                {fs.countdown_cycle_hours && (
                                                    <span className="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        ⚡ Rolling Tiap {fs.countdown_cycle_hours} Jam
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400 mt-1">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Clock className="w-3.5 h-3.5" />
                                                    <span>{fs.start_time} — {fs.end_time}</span>
                                                </span>
                                                {fs.status === 'ongoing' && fs.seconds_remaining > 0 && (
                                                    <span className={`inline-flex items-center gap-1 font-bold ${fs.seconds_remaining <= 10800 ? 'text-rose-600' : 'text-amber-600'}`}>
                                                        <span>
                                                            ⏱ Tampil di Web/App: sisa {formatRemainingShort(fs.seconds_remaining)}
                                                            {fs.is_rolling_countdown ? ` (siklus hingga ${fs.effective_end_time})` : ''}
                                                        </span>
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Action Buttons */}
                                    <div className="flex items-center gap-2">
                                        <button
                                            onClick={() => handleToggleEvent(fs)}
                                            className="text-slate-400 hover:text-slate-600 transition-colors"
                                            title={fs.is_active ? 'Klik untuk nonaktifkan' : 'Klik untuk aktifkan'}
                                        >
                                            {fs.is_active ? (
                                                <ToggleRight className="w-7 h-7 text-emerald-500" />
                                            ) : (
                                                <ToggleLeft className="w-7 h-7 text-slate-300" />
                                            )}
                                        </button>

                                        <button
                                            onClick={() => handleOpenAddItem(fs)}
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition-colors"
                                        >
                                            <Plus className="w-3.5 h-3.5 text-rose-600" />
                                            Tambah Produk / Unit
                                        </button>

                                        <button
                                            onClick={() => handleOpenEditEvent(fs)}
                                            className="p-1.5 rounded-xl text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 transition-colors"
                                            title="Edit sesi"
                                        >
                                            <Edit2 className="w-4 h-4" />
                                        </button>

                                        <button
                                            onClick={() => handleDeleteEvent(fs)}
                                            className="p-1.5 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors"
                                            title="Hapus sesi"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>

                                {/* Session Items Grid */}
                                <div className="p-5">
                                    {fs.items.length === 0 ? (
                                        <div className="py-8 text-center text-slate-400">
                                            <ShoppingBag className="w-8 h-8 mx-auto text-slate-300 mb-2" />
                                            <p className="text-xs font-medium">Belum ada produk promo di sesi ini.</p>
                                            <button
                                                onClick={() => handleOpenAddItem(fs)}
                                                className="mt-2 text-xs font-bold text-rose-600 hover:underline"
                                            >
                                                + Tambah Produk / Unit Pertama
                                            </button>
                                        </div>
                                    ) : (
                                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                            {fs.items.map((item) => {
                                                const pricingBadge = renderPricingBadge(item);
                                                return (
                                                    <div
                                                        key={item.id}
                                                        className={`relative rounded-2xl border p-3 flex flex-col justify-between transition-all hover:shadow-xs group ${
                                                            item.is_below_hpp
                                                                ? 'bg-rose-50/40 border-rose-300'
                                                                : 'bg-slate-50/70 hover:bg-white border-slate-200/80'
                                                        }`}
                                                    >
                                                        <div>
                                                            <div className="relative aspect-square w-full rounded-xl overflow-hidden bg-white mb-2.5 border border-slate-100">
                                                                <img
                                                                    src={item.thumbnail}
                                                                    alt={item.name}
                                                                    className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200"
                                                                />
                                                                {item.discount_percent > 0 && (
                                                                    <span className="absolute top-2 left-2 px-2 py-0.5 rounded-lg bg-rose-600 text-white font-black text-[10.5px] shadow-2xs">
                                                                        -{item.discount_percent}%
                                                                    </span>
                                                                )}
                                                                {item.is_unit_specific && (
                                                                    <span className="absolute bottom-2 left-2 px-2 py-0.5 rounded-lg bg-amber-500/95 text-white font-bold text-[10px] shadow-2xs">
                                                                        Per-IMEI
                                                                    </span>
                                                                )}
                                                                <div className="absolute top-2 right-2 flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-all">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleOpenEditItem(item)}
                                                                        className="w-7 h-7 rounded-lg bg-white/95 text-indigo-600 hover:bg-indigo-600 hover:text-white flex items-center justify-center transition-all shadow-2xs"
                                                                        title="Edit harga / kuota promo"
                                                                    >
                                                                        <Edit2 className="w-3.5 h-3.5" />
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleDeleteItem(item.id)}
                                                                        className="w-7 h-7 rounded-lg bg-white/95 text-rose-600 hover:bg-rose-600 hover:text-white flex items-center justify-center transition-all shadow-2xs"
                                                                        title="Hapus produk dari promo"
                                                                    >
                                                                        <Trash2 className="w-3.5 h-3.5" />
                                                                    </button>
                                                                </div>
                                                            </div>

                                                            <div className="flex flex-wrap gap-1 mb-1">
                                                                {item.is_below_hpp && (
                                                                    <span
                                                                        title={item.formatted_hpp ? `HPP: ${item.formatted_hpp}` : 'Di bawah HPP'}
                                                                        className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold"
                                                                    >
                                                                        <AlertTriangle className="w-3 h-3" />
                                                                        Di Bawah HPP
                                                                    </span>
                                                                )}
                                                                {pricingBadge && (
                                                                    <span className="inline-flex items-center px-1.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                                                        {pricingBadge}
                                                                    </span>
                                                                )}
                                                            </div>

                                                            <h4 className="font-extrabold text-xs text-slate-900 line-clamp-2 leading-snug">
                                                                {item.name}
                                                            </h4>
                                                            {item.is_unit_specific ? (
                                                                <div className="text-[10px] text-amber-800 font-semibold mt-0.5 space-y-0.5">
                                                                    <div className="font-mono">{item.unit_code} · {item.masked_imei}</div>
                                                                    {item.warehouse_name && (
                                                                        <div className="text-slate-500 font-normal truncate">{item.warehouse_name}</div>
                                                                    )}
                                                                </div>
                                                            ) : item.item_no && (
                                                                <span className="text-[10px] text-slate-400 font-mono block mt-0.5">
                                                                    {item.item_no}
                                                                </span>
                                                            )}
                                                        </div>

                                                        <div className="mt-3 pt-2.5 border-t border-slate-200/60 space-y-2">
                                                            <div>
                                                                <div className="text-sm font-black text-rose-600 tracking-tight">
                                                                    {item.formatted_flash_sale_price}
                                                                </div>
                                                                {item.formatted_original_price && (
                                                                    <div className="text-[11px] text-slate-400 line-through">
                                                                        {item.formatted_original_price}
                                                                    </div>
                                                                )}
                                                                {item.formatted_hpp && (
                                                                    <div className="text-[10px] text-slate-500 mt-0.5">
                                                                        HPP: <span className="font-semibold">{item.formatted_hpp}</span>
                                                                    </div>
                                                                )}
                                                            </div>

                                                            <div>
                                                                <div className="flex items-center justify-between text-[10.5px] text-slate-500 mb-1">
                                                                    <span>Terjual: <strong>{item.sold_stock}</strong></span>
                                                                    <span>Kuota: {item.quota_stock}</span>
                                                                </div>
                                                                <div className="w-full bg-slate-200 rounded-full h-1.5 overflow-hidden">
                                                                    <div
                                                                        className="bg-rose-500 h-full rounded-full transition-all"
                                                                        style={{
                                                                            width: `${Math.min(
                                                                                100,
                                                                                item.quota_stock > 0 ? (item.sold_stock / item.quota_stock) * 100 : 0
                                                                            )}%`,
                                                                        }}
                                                                    />
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Modal Form: Sesi Flash Sale */}
            {isEventModalOpen && (
                <div className="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
                    <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs" onClick={() => setIsEventModalOpen(false)} />

                    <div className="relative bg-white rounded-3xl shadow-2xl border border-slate-100 max-w-md w-full p-6 z-10 animate-in fade-in zoom-in-95 duration-150">
                        <div className="flex items-center justify-between pb-4 border-b border-slate-100">
                            <div>
                                <h3 className="text-lg font-black text-slate-900 tracking-tight">
                                    {eventFormData.id ? 'Edit Sesi Flash Sale' : 'Buat Sesi Flash Sale Baru'}
                                </h3>
                                <p className="text-xs text-slate-500">
                                    Tentukan jadwal mulai dan selesai promo kilat.
                                </p>
                            </div>
                            <button
                                onClick={() => setIsEventModalOpen(false)}
                                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <form onSubmit={handleSubmitEvent} className="space-y-4 mt-4">
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Judul Sesi *</label>
                                <input
                                    type="text"
                                    value={eventFormData.title}
                                    onChange={(e) => setEventFormData({ ...eventFormData, title: e.target.value })}
                                    required
                                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1.5">Preset Durasi Cepat</label>
                                <div className="flex flex-wrap gap-1.5">
                                    {DURATION_PRESETS.map((preset) => (
                                        <button
                                            key={preset.hours}
                                            type="button"
                                            onClick={() => handleApplyDurationPreset(preset.hours)}
                                            className="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-rose-50 hover:text-rose-700 border border-slate-200 hover:border-rose-200 text-[11px] font-bold text-slate-600 transition-colors cursor-pointer"
                                        >
                                            {preset.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Waktu Mulai *</label>
                                    <input
                                        type="datetime-local"
                                        value={eventFormData.start_time}
                                        onChange={(e) => setEventFormData({ ...eventFormData, start_time: e.target.value })}
                                        required
                                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-bold text-slate-700 mb-1">Waktu Berakhir *</label>
                                    <input
                                        type="datetime-local"
                                        value={eventFormData.end_time}
                                        onChange={(e) => setEventFormData({ ...eventFormData, end_time: e.target.value })}
                                        required
                                        className="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                    />
                                </div>
                            </div>

                            <div className="p-3 rounded-2xl bg-rose-50/70 border border-rose-200/80 space-y-1.5">
                                <label className="block text-xs font-bold text-rose-900">
                                    Mode Timer Psikologis (Rolling Countdown)
                                </label>
                                <select
                                    value={eventFormData.countdown_cycle_hours}
                                    onChange={(e) => setEventFormData({ ...eventFormData, countdown_cycle_hours: e.target.value })}
                                    className="w-full px-3 py-2 bg-white border border-rose-200 rounded-xl text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                >
                                    <option value="">Waktu Asli Sesi (Tanpa Rolling)</option>
                                    <option value="2">⚡ Reset tiap 2 Jam (Sangat Mendesak)</option>
                                    <option value="3">🔥 Reset tiap 3 Jam (Rekomendasi)</option>
                                    <option value="4">Reset tiap 4 Jam</option>
                                    <option value="6">Reset tiap 6 Jam</option>
                                    <option value="12">Reset tiap 12 Jam</option>
                                    <option value="24">Reset tiap 24 Jam (Harian)</option>
                                </select>
                                <p className="text-[11px] text-rose-700/90 leading-snug">
                                    Untuk promo beberapa hari, customer tetap melihat hitungan mundur pendek &amp; sinkron antar perangkat (tidak reset saat F5). Promo tetap otomatis berhenti pada Waktu Berakhir asli.
                                </p>
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Store / Unit Bisnis</label>
                                <select
                                    value={eventFormData.business_unit_id}
                                    onChange={(e) => setEventFormData({ ...eventFormData, business_unit_id: e.target.value })}
                                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                >
                                    <option value="">Semua Store (Syihab & GSK)</option>
                                    {businessUnits?.map((bu) => (
                                        <option key={bu.id} value={bu.id}>
                                            {bu.name}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="flex items-center gap-2 pt-1">
                                <input
                                    type="checkbox"
                                    id="event-active-check"
                                    checked={eventFormData.is_active}
                                    onChange={(e) => setEventFormData({ ...eventFormData, is_active: e.target.checked })}
                                    className="w-4 h-4 rounded text-rose-600 focus:ring-rose-500 border-slate-300"
                                />
                                <label htmlFor="event-active-check" className="text-xs font-bold text-slate-700">
                                    Aktifkan Sesi Ini Sekarang
                                </label>
                            </div>

                            <div className="flex items-center justify-end gap-2.5 pt-4 border-t border-slate-100">
                                <button
                                    type="button"
                                    onClick={() => setIsEventModalOpen(false)}
                                    className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 text-xs font-bold transition-colors"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSubmittingEvent}
                                    className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-rose-500 to-rose-600 hover:from-rose-600 hover:to-rose-700 text-white text-xs font-bold shadow-md shadow-rose-500/20 disabled:opacity-50 transition-all"
                                >
                                    {isSubmittingEvent && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    Simpan Sesi
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Modal Form: Tambah Produk / Unit Batch Promo */}
            {isItemModalOpen && targetSession && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4">
                    <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs" onClick={() => setIsItemModalOpen(false)} />

                    <form
                        onSubmit={handleSubmitItemBatch}
                        className="relative bg-white rounded-3xl shadow-2xl border border-slate-100 max-w-2xl w-full max-h-[90vh] flex flex-col overflow-hidden z-10 animate-in fade-in zoom-in-95 duration-150"
                    >
                        {/* Sticky Modal Header */}
                        <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
                            <div>
                                <h3 className="text-base sm:text-lg font-black text-slate-900 tracking-tight">
                                    Tambah Promo — {targetSession.title}
                                </h3>
                                <p className="text-xs text-slate-500">
                                    Store: <strong className="text-slate-700">{targetSession.business_unit_name}</strong> · Pilih multi-varian warna atau unit IMEI spesifik.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsItemModalOpen(false)}
                                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors shrink-0"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {/* Scrollable Body */}
                        <div className="p-5 overflow-y-auto flex-1 space-y-5">
                            {/* Mode Tabs */}
                            <div className="grid grid-cols-2 gap-2 bg-slate-100 p-1 rounded-2xl">
                                <button
                                    type="button"
                                    onClick={() => handleSwitchMode('sku_batch')}
                                    className={`flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl text-xs font-extrabold transition-all ${
                                        targetMode === 'sku_batch'
                                            ? 'bg-white text-slate-900 shadow-2xs'
                                            : 'text-slate-500 hover:text-slate-800'
                                    }`}
                                >
                                    <Layers className="w-4 h-4 text-rose-500" />
                                    Multi-Varian / SKU (HP Baru)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleSwitchMode('second_units')}
                                    className={`flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl text-xs font-extrabold transition-all ${
                                        targetMode === 'second_units'
                                            ? 'bg-white text-slate-900 shadow-2xs'
                                            : 'text-slate-500 hover:text-slate-800'
                                    }`}
                                >
                                    <Smartphone className="w-4 h-4 text-amber-500" />
                                    Unit Second Per-IMEI
                                </button>
                            </div>

                            {/* TAB 1: SKU BATCH (MULTI-WARNA) */}
                            {targetMode === 'sku_batch' && (
                                <div className="space-y-3">
                                    <div className="relative">
                                        <div className="flex items-center justify-between mb-1">
                                            <label className="text-xs font-bold text-slate-700">
                                                Cari SKU Acuan
                                            </label>
                                            <label className="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={onlyInStock}
                                                    onChange={(e) => setOnlyInStock(e.target.checked)}
                                                    className="w-3.5 h-3.5 rounded text-rose-600 focus:ring-rose-500 border-slate-300"
                                                />
                                                Hanya yg ada stok online
                                            </label>
                                        </div>
                                        <div className="relative">
                                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                                            <input
                                                type="text"
                                                value={productSearch}
                                                onChange={(e) => setProductSearch(e.target.value)}
                                                placeholder="Ketik model produk (mis. iPhone 17 Pro 256GB) atau item no..."
                                                className="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                            />
                                            {isSearchingProduct && (
                                                <Loader2 className="w-4 h-4 text-rose-500 animate-spin absolute right-3.5 top-1/2 -translate-y-1/2" />
                                            )}
                                        </div>

                                        {searchResults.length > 0 && (
                                            <div className="absolute top-full left-0 right-0 mt-1 bg-white border border-slate-200 rounded-2xl shadow-xl z-20 max-h-60 overflow-y-auto divide-y divide-slate-100">
                                                {searchResults.map((prod) => (
                                                    <button
                                                        key={prod.id}
                                                        type="button"
                                                        onClick={() => handleSelectBaseProduct(prod)}
                                                        className="w-full p-2.5 flex items-center gap-3 text-left hover:bg-rose-50/60 transition-colors"
                                                    >
                                                        <img
                                                            src={prod.thumbnail}
                                                            alt={prod.name}
                                                            className="w-10 h-10 rounded-lg object-cover bg-slate-100 shrink-0"
                                                        />
                                                        <div className="min-w-0 flex-1">
                                                            <div className="font-bold text-xs text-slate-900 truncate">{prod.name}</div>
                                                            <div className="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap">
                                                                <span className="font-semibold text-slate-700">{prod.formatted_price}</span>
                                                                <span>· Stok: <strong>{prod.stock}</strong></span>
                                                                {prod.formatted_cost && (
                                                                    <span className="text-slate-400">· HPP: {prod.formatted_cost}</span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    {isLoadingVariants && (
                                        <div className="py-4 flex items-center justify-center gap-2 text-xs text-slate-500">
                                            <Loader2 className="w-4 h-4 animate-spin text-rose-500" />
                                            Mencari varian warna dengan model & memori yang sama...
                                        </div>
                                    )}

                                    {!isLoadingVariants && variantTargets.length > 0 && (
                                        <div className="border border-slate-200 rounded-2xl overflow-hidden">
                                            <div className="px-3.5 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                                                <div className="text-xs font-bold text-slate-700">
                                                    Varian Warna ({selectedProductIds.length}/{variantTargets.length} dipilih)
                                                    {variantMeta.storage && (
                                                        <span className="ml-1.5 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 text-[10px]">
                                                            {variantMeta.storage}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={selectAllVariantColors}
                                                        className="text-[11px] font-bold text-rose-600 hover:underline"
                                                    >
                                                        Pilih Semua Warna
                                                    </button>
                                                    <span className="text-slate-300">|</span>
                                                    <button
                                                        type="button"
                                                        onClick={clearSelectedProducts}
                                                        className="text-[11px] font-semibold text-slate-500 hover:text-slate-700"
                                                    >
                                                        Reset
                                                    </button>
                                                </div>
                                            </div>
                                            <div className="max-h-48 overflow-y-auto divide-y divide-slate-100">
                                                {variantTargets.map((t) => {
                                                    const checked = selectedProductIds.includes(t.id);
                                                    return (
                                                        <button
                                                            key={t.id}
                                                            type="button"
                                                            onClick={() => toggleProductSelection(t.id)}
                                                            className={`w-full px-3.5 py-2.5 flex items-center gap-3 text-left transition-colors ${
                                                                checked ? 'bg-rose-50/50' : 'hover:bg-slate-50'
                                                            }`}
                                                        >
                                                            {checked ? (
                                                                <CheckSquare className="w-4 h-4 text-rose-600 shrink-0" />
                                                            ) : (
                                                                <Square className="w-4 h-4 text-slate-300 shrink-0" />
                                                            )}
                                                            <img
                                                                src={t.thumbnail}
                                                                alt={t.name}
                                                                className="w-9 h-9 rounded-lg object-cover bg-slate-100 shrink-0"
                                                            />
                                                            <div className="min-w-0 flex-1">
                                                                <div className="text-xs font-bold text-slate-900 truncate">{t.name}</div>
                                                                <div className="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap">
                                                                    <span>{t.formatted_price}</span>
                                                                    {t.formatted_cost && <span>· HPP: {t.formatted_cost}</span>}
                                                                    <span className={t.stock > 0 ? 'text-emerald-600 font-semibold' : 'text-rose-500 font-semibold'}>
                                                                        · Stok: {t.stock}
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* TAB 2: SECOND UNITS PER-IMEI */}
                            {targetMode === 'second_units' && (
                                <div className="space-y-3">
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <div className="sm:col-span-2 relative">
                                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                                            <input
                                                type="text"
                                                value={unitSearch}
                                                onChange={(e) => setUnitSearch(e.target.value)}
                                                placeholder="Cari model HP Second, IMEI, atau catatan..."
                                                className="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                            />
                                        </div>
                                        <select
                                            value={minAgingDays}
                                            onChange={(e) => setMinAgingDays(e.target.value)}
                                            className="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500/20"
                                        >
                                            <option value="">Semua Aging</option>
                                            <option value="14">Aging ≥ 14 hari</option>
                                            <option value="30">Aging ≥ 30 hari</option>
                                            <option value="60">Aging ≥ 60 hari</option>
                                        </select>
                                    </div>

                                    <div className="border border-slate-200 rounded-2xl overflow-hidden">
                                        <div className="px-3.5 py-2.5 bg-amber-50/70 border-b border-amber-200/70 flex flex-wrap items-center justify-between gap-2">
                                            <div className="text-xs font-bold text-amber-900">
                                                Unit IMEI Tersedia ({Object.keys(selectedUnitsMap).length} dipilih)
                                                <span className="ml-2 px-1.5 py-0.5 rounded bg-amber-200/70 text-amber-900 text-[10px]">
                                                    Kuota = 1 / unit
                                                </span>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={selectAllVisibleUnits}
                                                    className="text-[11px] font-bold text-amber-800 hover:underline"
                                                >
                                                    Pilih Semua Tampil
                                                </button>
                                                <span className="text-amber-300">|</span>
                                                <button
                                                    type="button"
                                                    onClick={clearSelectedUnits}
                                                    className="text-[11px] font-semibold text-slate-500 hover:text-slate-700"
                                                >
                                                    Reset
                                                </button>
                                            </div>
                                        </div>

                                        <div className="max-h-52 overflow-y-auto divide-y divide-slate-100">
                                            {isSearchingUnits ? (
                                                <div className="py-6 flex items-center justify-center gap-2 text-xs text-slate-500">
                                                    <Loader2 className="w-4 h-4 animate-spin text-amber-500" />
                                                    Memuat unit Second...
                                                </div>
                                            ) : unitResults.length === 0 ? (
                                                <div className="py-6 text-center text-xs text-slate-400">
                                                    Tidak ada unit Second Available dengan harga jual online yang cocok.
                                                </div>
                                            ) : (
                                                unitResults.map((u) => {
                                                    const checked = Boolean(selectedUnitsMap[u.unit_id]);
                                                    return (
                                                        <button
                                                            key={u.unit_id}
                                                            type="button"
                                                            onClick={() => toggleUnitSelection(u)}
                                                            className={`w-full px-3.5 py-2.5 flex items-center gap-3 text-left transition-colors ${
                                                                checked ? 'bg-amber-50/60' : 'hover:bg-slate-50'
                                                            }`}
                                                        >
                                                            {checked ? (
                                                                <CheckSquare className="w-4 h-4 text-amber-600 shrink-0" />
                                                            ) : (
                                                                <Square className="w-4 h-4 text-slate-300 shrink-0" />
                                                            )}
                                                            <img
                                                                src={u.thumbnail}
                                                                alt={u.name}
                                                                className="w-9 h-9 rounded-lg object-cover bg-slate-100 shrink-0"
                                                            />
                                                            <div className="min-w-0 flex-1">
                                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                                    <span className="text-xs font-bold text-slate-900 truncate">{u.name}</span>
                                                                    <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-mono">
                                                                        {u.unit_code}
                                                                    </span>
                                                                    {u.aging_days !== null && (
                                                                        <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold ${u.aging_days >= 30 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500'}`}>
                                                                            {u.aging_days} hr
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <div className="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap mt-0.5">
                                                                    <span className="font-mono">{u.masked_imei}</span>
                                                                    <span>· {u.warehouse_name}</span>
                                                                    <span className="font-bold text-slate-800">· {u.formatted_price}</span>
                                                                    {u.formatted_hpp && (
                                                                        <span className="text-slate-400">· HPP: {u.formatted_hpp}</span>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </button>
                                                    );
                                                })
                                            )}
                                        </div>
                                    </div>
                                </div>
                            )}

                            {/* PRICING MODE SWITCHER */}
                            <div className="p-4 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-3">
                                <label className="block text-xs font-extrabold text-slate-800">
                                    Skema Harga Promo
                                </label>
                                <div className="grid grid-cols-3 gap-2">
                                    {[
                                        { key: 'fixed_price', label: 'Harga Tetap', icon: Tag },
                                        { key: 'discount_amount', label: 'Pot. Nominal', icon: DollarSign },
                                        { key: 'discount_percent', label: 'Diskon %', icon: Percent },
                                    ].map((opt) => {
                                        const Icon = opt.icon;
                                        const active = pricingType === opt.key;
                                        return (
                                            <button
                                                key={opt.key}
                                                type="button"
                                                onClick={() => {
                                                    setPricingType(opt.key);
                                                    if (opt.key === 'discount_percent' && Number(pricingValue) > 99) {
                                                        setPricingValue('');
                                                    }
                                                    setAllowBelowHpp(false);
                                                    setSubmitError(null);
                                                }}
                                                className={`flex items-center justify-center gap-1.5 py-2 px-2 rounded-xl text-[11px] font-bold border transition-all ${
                                                    active
                                                        ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                                        : 'bg-white text-slate-600 border-slate-200 hover:border-rose-300'
                                                }`}
                                            >
                                                <Icon className="w-3.5 h-3.5" />
                                                {opt.label}
                                            </button>
                                        );
                                    })}
                                </div>

                                <div className={`grid gap-3 ${targetMode === 'sku_batch' ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1'}`}>
                                    <div>
                                        <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                            {pricingType === 'fixed_price'
                                                ? 'Harga Promo Final (Rp) *'
                                                : pricingType === 'discount_amount'
                                                ? 'Potongan Nominal (Rp) *'
                                                : 'Persentase Diskon (%) *'}
                                        </label>
                                        {pricingType === 'discount_percent' ? (
                                            <input
                                                type="number"
                                                value={pricingValue}
                                                onChange={(e) => {
                                                    setPricingValue(e.target.value);
                                                    setAllowBelowHpp(false);
                                                    setSubmitError(null);
                                                }}
                                                required
                                                min={1}
                                                max={99}
                                                placeholder="Contoh: 10"
                                                className="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-sm font-black text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                            />
                                        ) : (
                                            <div className="relative">
                                                <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                                <input
                                                    type="text"
                                                    inputMode="numeric"
                                                    value={formatRupiahInput(pricingValue)}
                                                    onChange={(e) => {
                                                        setPricingValue(parseRupiahDigits(e.target.value));
                                                        setAllowBelowHpp(false);
                                                        setSubmitError(null);
                                                    }}
                                                    required
                                                    placeholder={
                                                        pricingType === 'fixed_price'
                                                            ? 'Contoh: 18.999.000'
                                                            : 'Contoh: 300.000'
                                                    }
                                                    className="w-full pl-9 pr-3.5 py-2 bg-white border border-slate-200 rounded-xl text-sm font-black text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                                />
                                            </div>
                                        )}
                                    </div>

                                    {targetMode === 'sku_batch' && (
                                        <div>
                                            <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                                Kuota Stok Promo per SKU *
                                            </label>
                                            <input
                                                type="number"
                                                value={quotaStock}
                                                onChange={(e) => setQuotaStock(e.target.value)}
                                                required
                                                min={1}
                                                className="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                            />
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* LIVE HPP & MARGIN PREVIEW TABLE */}
                            {previewRows.length > 0 && (
                                <div className="border border-slate-200 rounded-2xl overflow-hidden">
                                    <div className="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                        <span className="text-xs font-bold text-slate-700">
                                            Preview Harga & Guardrail HPP ({previewRows.length} item)
                                        </span>
                                        {belowHppCount > 0 && (
                                            <span className="inline-flex items-center gap-1 text-[11px] font-extrabold text-rose-600">
                                                <AlertTriangle className="w-3.5 h-3.5" />
                                                {belowHppCount} di bawah HPP
                                            </span>
                                        )}
                                    </div>
                                    <div className="overflow-x-auto max-h-48 overflow-y-auto">
                                        <table className="w-full text-[11px]">
                                            <thead className="bg-slate-50/70 text-slate-500 uppercase tracking-wider text-[10px]">
                                                <tr>
                                                    <th className="px-3 py-1.5 text-left font-bold">Item</th>
                                                    <th className="px-2 py-1.5 text-right font-bold">Normal</th>
                                                    <th className="px-2 py-1.5 text-right font-bold">HPP</th>
                                                    <th className="px-2 py-1.5 text-right font-bold">Promo</th>
                                                    <th className="px-3 py-1.5 text-right font-bold">Margin</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {previewRows.map((row) => (
                                                    <tr
                                                        key={row.key}
                                                        className={
                                                            row.isBelowHpp || row.isInvalidPrice
                                                                ? 'bg-rose-50/80 text-rose-900'
                                                                : 'bg-white'
                                                        }
                                                    >
                                                        <td className="px-3 py-2">
                                                            <div className="font-bold line-clamp-1">{row.label}</div>
                                                            <div className="text-[10px] text-slate-500 font-mono truncate">{row.sublabel}</div>
                                                        </td>
                                                        <td className="px-2 py-2 text-right whitespace-nowrap text-slate-500">
                                                            {formatRp(row.normalPrice)}
                                                        </td>
                                                        <td className="px-2 py-2 text-right whitespace-nowrap text-slate-600">
                                                            {row.hpp !== null ? formatRp(row.hpp) : '—'}
                                                        </td>
                                                        <td className="px-2 py-2 text-right whitespace-nowrap font-black text-rose-600">
                                                            {row.promoPrice !== null ? formatRp(row.promoPrice) : '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-right whitespace-nowrap font-bold">
                                                            {row.isInvalidPrice ? (
                                                                <span className="text-rose-600">Tidak Valid</span>
                                                            ) : row.margin !== null ? (
                                                                <span className={row.margin < 0 ? 'text-rose-600' : 'text-emerald-600'}>
                                                                    {row.margin < 0 ? '-' : '+'}{formatRp(Math.abs(row.margin))}
                                                                </span>
                                                            ) : (
                                                                <span className="text-slate-400">—</span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            {/* BELOW HPP OVERRIDE CONFIRMATION */}
                            {(belowHppCount > 0 || submitError?.code === 'hpp_warning') && (
                                <div className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 space-y-2">
                                    <div className="flex items-start gap-2 text-rose-800">
                                        <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                                        <div className="text-xs leading-relaxed">
                                            <strong>Peringatan Margin di Bawah HPP:</strong>{' '}
                                            Promo ini menghasilkan harga jual di bawah modal (HPP) pada{' '}
                                            <strong>{belowHppCount || submitError?.below_hpp_items?.length || 0} item</strong>.
                                        </div>
                                    </div>
                                    <label className="flex items-center gap-2 text-xs font-bold text-rose-900 cursor-pointer pt-1">
                                        <input
                                            type="checkbox"
                                            checked={allowBelowHpp}
                                            onChange={(e) => {
                                                setAllowBelowHpp(e.target.checked);
                                                if (e.target.checked && submitError?.code === 'hpp_warning') {
                                                    setSubmitError(null);
                                                }
                                            }}
                                            className="w-4 h-4 rounded text-rose-600 focus:ring-rose-500 border-rose-300"
                                        />
                                        Saya mengonfirmasi tetap menjalankan promo di bawah HPP (override)
                                    </label>
                                </div>
                            )}

                            {submitError && submitError.code !== 'hpp_warning' && (
                                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                                    {submitError.message}
                                </div>
                            )}
                        </div>

                        {/* Sticky Modal Footer */}
                        <div className="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3 shrink-0">
                            <div className="text-xs text-slate-500 font-semibold">
                                {selectedCount > 0
                                    ? `${selectedCount} ${targetMode === 'second_units' ? 'unit IMEI' : 'SKU produk'} siap disimpan`
                                    : 'Belum ada item dipilih'}
                            </div>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsItemModalOpen(false)}
                                    className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200/70 text-xs font-bold transition-colors"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={
                                        isSubmittingItem ||
                                        selectedCount === 0 ||
                                        !pricingValue ||
                                        invalidPriceCount > 0 ||
                                        (belowHppCount > 0 && !allowBelowHpp)
                                    }
                                    className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-rose-500 to-rose-600 hover:from-rose-600 hover:to-rose-700 text-white text-xs font-bold shadow-md shadow-rose-500/20 disabled:opacity-50 transition-all"
                                >
                                    {isSubmittingItem && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    Simpan {selectedCount > 0 ? `(${selectedCount})` : ''}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            )}

            {/* Modal Form: Edit Item Promo Flash Sale */}
            {isEditItemModalOpen && editingItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4">
                    <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs" onClick={() => setIsEditItemModalOpen(false)} />

                    <form
                        onSubmit={handleSubmitEditItem}
                        className="relative bg-white rounded-3xl shadow-2xl border border-slate-100 max-w-md w-full max-h-[90vh] flex flex-col overflow-hidden z-10 animate-in fade-in zoom-in-95 duration-150"
                    >
                        {/* Sticky Header */}
                        <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
                            <div>
                                <h3 className="text-base font-black text-slate-900 tracking-tight">
                                    Edit Item Promo Flash Sale
                                </h3>
                                <p className="text-xs text-slate-500">
                                    Ubah skema diskon, harga promo, kuota, atau status aktif.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsEditItemModalOpen(false)}
                                className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors shrink-0"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        {/* Scrollable Body */}
                        <div className="p-5 overflow-y-auto flex-1 space-y-4">
                            {/* Product Summary */}
                            <div className="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center gap-3">
                                <img
                                    src={editingItem.thumbnail}
                                    alt={editingItem.name}
                                    className="w-12 h-12 rounded-xl object-cover bg-white border border-slate-100 shrink-0"
                                />
                                <div className="min-w-0 flex-1">
                                    <div className="text-xs font-black text-slate-900 line-clamp-2 leading-snug">
                                        {editingItem.name}
                                    </div>
                                    {editingItem.is_unit_specific ? (
                                        <div className="text-[10.5px] text-amber-800 font-semibold mt-0.5 font-mono truncate">
                                            {editingItem.unit_code} · {editingItem.masked_imei}
                                            {editingItem.warehouse_name ? ` · ${editingItem.warehouse_name}` : ''}
                                        </div>
                                    ) : editingItem.item_no && (
                                        <div className="text-[10.5px] text-slate-400 font-mono mt-0.5">
                                            {editingItem.item_no}
                                        </div>
                                    )}
                                    <div className="text-[11px] text-slate-600 mt-1 flex items-center gap-2 flex-wrap">
                                        <span>Normal: <strong>{editingItem.formatted_original_price || formatRp(editingItem.original_price)}</strong></span>
                                        {editingItem.formatted_hpp && (
                                            <span className="text-slate-400">· HPP: {editingItem.formatted_hpp}</span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Pricing Mode Switcher */}
                            <div className="space-y-3 p-4 bg-slate-50 rounded-2xl border border-slate-200/80">
                                <label className="block text-xs font-extrabold text-slate-800">
                                    Skema Harga Promo
                                </label>
                                <div className="grid grid-cols-3 gap-2">
                                    {[
                                        { key: 'fixed_price', label: 'Harga Tetap', icon: Tag },
                                        { key: 'discount_amount', label: 'Pot. Nominal', icon: DollarSign },
                                        { key: 'discount_percent', label: 'Diskon %', icon: Percent },
                                    ].map((opt) => {
                                        const Icon = opt.icon;
                                        const active = editPricingType === opt.key;
                                        return (
                                            <button
                                                key={opt.key}
                                                type="button"
                                                onClick={() => {
                                                    setEditPricingType(opt.key);
                                                    if (opt.key === 'discount_percent' && Number(editPricingValue) > 99) {
                                                        setEditPricingValue('');
                                                    } else if (opt.key !== 'discount_percent' && editPricingType === 'discount_percent') {
                                                        setEditPricingValue('');
                                                    }
                                                    setEditAllowBelowHpp(false);
                                                    setEditError(null);
                                                }}
                                                className={`flex items-center justify-center gap-1.5 py-2 px-2 rounded-xl text-[11px] font-bold border transition-all ${
                                                    active
                                                        ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                                        : 'bg-white text-slate-600 border-slate-200 hover:border-rose-300'
                                                }`}
                                            >
                                                <Icon className="w-3.5 h-3.5" />
                                                {opt.label}
                                            </button>
                                        );
                                    })}
                                </div>

                                <div>
                                    <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                        {editPricingType === 'fixed_price'
                                            ? 'Harga Promo Final (Rp) *'
                                            : editPricingType === 'discount_amount'
                                            ? 'Potongan Nominal (Rp) *'
                                            : 'Persentase Diskon (%) *'}
                                    </label>
                                    {editPricingType === 'discount_percent' ? (
                                        <input
                                            type="number"
                                            value={editPricingValue}
                                            onChange={(e) => {
                                                setEditPricingValue(e.target.value);
                                                setEditAllowBelowHpp(false);
                                                setEditError(null);
                                            }}
                                            required
                                            min={1}
                                            max={99}
                                            placeholder="Contoh: 10"
                                            className="w-full px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-sm font-black text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                        />
                                    ) : (
                                        <div className="relative">
                                            <span className="absolute left-3.5 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Rp</span>
                                            <input
                                                type="text"
                                                inputMode="numeric"
                                                value={formatRupiahInput(editPricingValue)}
                                                onChange={(e) => {
                                                    setEditPricingValue(parseRupiahDigits(e.target.value));
                                                    setEditAllowBelowHpp(false);
                                                    setEditError(null);
                                                }}
                                                required
                                                placeholder={editPricingType === 'fixed_price' ? 'Contoh: 18.999.000' : 'Contoh: 300.000'}
                                                className="w-full pl-9 pr-3.5 py-2 bg-white border border-slate-200 rounded-xl text-sm font-black text-rose-600 focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500"
                                            />
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* Live Preview */}
                            {editPreview && (
                                <div className={`p-3.5 rounded-2xl border grid grid-cols-2 gap-2.5 text-xs ${
                                    editPreview.isBelowHpp || editPreview.isInvalidPrice
                                        ? 'bg-rose-50/80 border-rose-200'
                                        : 'bg-emerald-50/50 border-emerald-200/70'
                                }`}>
                                    <div>
                                        <span className="text-[10.5px] text-slate-500 block">Harga Normal</span>
                                        <span className="font-bold text-slate-800">{formatRp(editPreview.normal)}</span>
                                    </div>
                                    <div>
                                        <span className="text-[10.5px] text-slate-500 block">Harga Promo Baru</span>
                                        <span className="font-black text-rose-600">
                                            {editPreview.promo !== null ? formatRp(editPreview.promo) : '—'}
                                            {editPreview.discountPercent > 0 && (
                                                <span className="ml-1 text-[10px] font-bold text-rose-500">(-{editPreview.discountPercent}%)</span>
                                            )}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="text-[10.5px] text-slate-500 block">HPP</span>
                                        <span className="font-semibold text-slate-700">
                                            {editPreview.hpp !== null ? formatRp(editPreview.hpp) : '—'}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="text-[10.5px] text-slate-500 block">Estimasi Margin</span>
                                        {editPreview.isInvalidPrice ? (
                                            <span className="font-bold text-rose-600">Tidak Valid</span>
                                        ) : editPreview.margin !== null ? (
                                            <span className={`font-extrabold ${editPreview.margin < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                                                {editPreview.margin < 0 ? '-' : '+'}{formatRp(Math.abs(editPreview.margin))}
                                            </span>
                                        ) : (
                                            <span className="text-slate-400">—</span>
                                        )}
                                    </div>
                                </div>
                            )}

                            {/* Quota & Active */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                                {editingItem.is_unit_specific ? (
                                    <div className="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 font-bold">
                                        Kuota Unit IMEI: <span className="font-black">1</span> (terkunci)
                                    </div>
                                ) : (
                                    <div>
                                        <label className="block text-[11px] font-bold text-slate-600 mb-1">
                                            Kuota Stok Promo * <span className="font-normal text-slate-400">(terjual: {editingItem.sold_stock || 0})</span>
                                        </label>
                                        <input
                                            type="number"
                                            value={editQuotaStock}
                                            onChange={(e) => setEditQuotaStock(e.target.value)}
                                            min={Math.max(1, Number(editingItem.sold_stock || 0))}
                                            required
                                            className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold focus:outline-none focus:ring-2 focus:ring-rose-500/20"
                                        />
                                    </div>
                                )}

                                <label className="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer pt-1">
                                    <input
                                        type="checkbox"
                                        checked={editIsActive}
                                        onChange={(e) => setEditIsActive(e.target.checked)}
                                        className="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300"
                                    />
                                    Tampilkan item di Flash Sale
                                </label>
                            </div>

                            {/* Below HPP Override */}
                            {(editPreview?.isBelowHpp || editError?.code === 'hpp_warning') && (
                                <div className="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 space-y-2">
                                    <div className="flex items-start gap-2 text-rose-800 text-xs">
                                        <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
                                        <span>
                                            <strong>Peringatan Margin:</strong> Harga promo di bawah HPP.
                                        </span>
                                    </div>
                                    <label className="flex items-center gap-2 text-xs font-bold text-rose-900 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={editAllowBelowHpp}
                                            onChange={(e) => {
                                                setEditAllowBelowHpp(e.target.checked);
                                                if (e.target.checked && editError?.code === 'hpp_warning') {
                                                    setEditError(null);
                                                }
                                            }}
                                            className="w-4 h-4 rounded text-rose-600 focus:ring-rose-500 border-rose-300"
                                        />
                                        Saya mengonfirmasi tetap simpan di bawah HPP (override)
                                    </label>
                                </div>
                            )}

                            {editError && editError.code !== 'hpp_warning' && (
                                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                                    {editError.message}
                                </div>
                            )}
                        </div>

                        {/* Sticky Footer */}
                        <div className="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2 shrink-0">
                            <button
                                type="button"
                                onClick={() => setIsEditItemModalOpen(false)}
                                className="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-200/70 text-xs font-bold transition-colors"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    isUpdatingItem ||
                                    !editPricingValue ||
                                    editPreview?.isInvalidPrice ||
                                    (editPreview?.isBelowHpp && !editAllowBelowHpp)
                                }
                                className="inline-flex items-center gap-2 px-5 py-2 rounded-xl bg-gradient-to-r from-rose-500 to-rose-600 hover:from-rose-600 hover:to-rose-700 text-white text-xs font-bold shadow-md shadow-rose-500/20 disabled:opacity-50 transition-all"
                            >
                                {isUpdatingItem && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </EcommerceLayout>
    );
}
