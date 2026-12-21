import React, { useState, useEffect, useMemo } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import PhotoEditorModal from './Components/PhotoEditorModal';
import SpecEditorModal from './Components/SpecEditorModal';
import CatalogExclusionModal from './Components/CatalogExclusionModal';
import MultiSelectDropdown from './Components/MultiSelectDropdown';
import {
    PackageCheck,
    Search,
    Filter,
    Upload,
    Trash2,
    Image as ImageIcon,
    CheckCircle2,
    AlertCircle,
    X,
    XCircle,
    Loader2,
    Store,
    Layers,
    Tag,
    Eye,
    Shield,
    SlidersHorizontal,
    Download,
    Star
} from 'lucide-react';

export default function ProductCurationIndex({
    products = { data: [] },
    categories = [],
    brands = [],
    filters = {},
    onlineWarehouseCount = 0,
    specPresets = {},
    exclusions = [],
    exclusionStats = {}
}) {
    const { businessUnits } = usePage().props;

    const parseInitialArray = (arrVal, strVal) => {
        if (Array.isArray(arrVal)) {
            return arrVal.map(String).filter(Boolean);
        }
        if (typeof strVal === 'string' && strVal.trim() !== '') {
            return strVal.split(',').map((s) => s.trim()).filter(Boolean);
        }
        return [];
    };

    const [search, setSearch] = useState(filters?.search || '');
    const [selectedBu, setSelectedBu] = useState(filters?.bu || '');
    const [selectedCategories, setSelectedCategories] = useState(() =>
        parseInitialArray(filters?.categories, filters?.category)
    );
    const [selectedBrands, setSelectedBrands] = useState(() =>
        parseInitialArray(filters?.brands, filters?.brand)
    );
    const [onlyInStock, setOnlyInStock] = useState(filters?.in_stock ?? true);
    const [mediaFilter, setMediaFilter] = useState(filters?.media || 'all');
    const [specFilter, setSpecFilter] = useState(filters?.spec || 'all');
    const [visibilityFilter, setVisibilityFilter] = useState(filters?.visibility || 'all');
    const [featuredFilter, setFeaturedFilter] = useState(filters?.featured || 'all');

    // Modal Upload Foto State
    const [isUploadModalOpen, setIsUploadModalOpen] = useState(false);
    const [selectedProduct, setSelectedProduct] = useState(null);

    // Modal Spesifikasi Produk State
    const [isSpecModalOpen, setIsSpecModalOpen] = useState(false);
    const [specProduct, setSpecProduct] = useState(null);

    // Modal Pengecualian Katalog State
    const [isExclusionModalOpen, setIsExclusionModalOpen] = useState(false);
    const [exclusionModalTab, setExclusionModalTab] = useState('keyword');
    const [togglingExclusionId, setTogglingExclusionId] = useState(null);
    const [togglingFeaturedId, setTogglingFeaturedId] = useState(null);

    // Debounced search
    useEffect(() => {
        const timer = setTimeout(() => {
            if (search !== (filters?.search || '')) {
                applyFilters({ search });
            }
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    const applyFilters = (newFilters = {}) => {
        router.get(
            '/crm/products',
            {
                search,
                bu: selectedBu,
                categories: selectedCategories,
                brands: selectedBrands,
                in_stock: onlyInStock,
                media: mediaFilter,
                spec: specFilter,
                visibility: visibilityFilter,
                featured: featuredFilter,
                ...newFilters,
            },
            {
                preserveState: true,
                preserveScroll: true,
            }
        );
    };

    const handleOpenUpload = (prod) => {
        setSelectedProduct(prod);
        setIsUploadModalOpen(true);
    };

    const handleOpenSpecModal = (prod) => {
        setSpecProduct(prod);
        setIsSpecModalOpen(true);
    };

    const handleOpenExclusionModal = (tab = 'keyword') => {
        setExclusionModalTab(tab);
        setIsExclusionModalOpen(true);
    };

    const handleToggleProductExclusion = (prod) => {
        if (togglingExclusionId) return;
        setTogglingExclusionId(prod.id);
        router.post(
            `/crm/products/${prod.id}/toggle-exclusion`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setTogglingExclusionId(null),
            }
        );
    };

    const handleToggleFeatured = (prod) => {
        if (togglingFeaturedId) return;
        setTogglingFeaturedId(prod.id);
        router.post(
            `/crm/products/${prod.id}/toggle-featured`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setTogglingFeaturedId(null),
            }
        );
    };

    const exportMissingPhotosUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (search) params.set('search', search);
        if (selectedBu) params.set('bu', selectedBu);
        if (selectedCategories.length > 0) params.set('categories', selectedCategories.join(','));
        if (selectedBrands.length > 0) params.set('brands', selectedBrands.join(','));
        if (specFilter && specFilter !== 'all') params.set('spec', specFilter);
        const query = params.toString();
        return query ? `/crm/products/export-missing-photos?${query}` : '/crm/products/export-missing-photos';
    }, [search, selectedBu, selectedCategories, selectedBrands, specFilter]);

    return (
        <EcommerceLayout title="Katalog Produk Mobile">
            <Head title="Katalog Produk & Foto Mobile" />

            <div className="p-5 md:p-6 max-w-7xl mx-auto space-y-6">
                {/* 1. Header Toolbar */}
                <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                            <span className="p-2 rounded-xl bg-purple-500/10 text-purple-600">
                                <PackageCheck className="w-6 h-6" />
                            </span>
                            Katalog Produk Mobile
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Atur foto sampul, galeri Cloudflare R2, dan ketersediaan stok online untuk aplikasi mobile.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportMissingPhotosUrl}
                            className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-700 text-xs font-bold shadow-2xs transition-colors"
                            title="Export Excel produk aktif tampil (stok ready, tidak dikecualikan) yang belum memiliki gambar"
                        >
                            <Download className="w-3.5 h-3.5" />
                            <span>Export Tanpa Gambar</span>
                        </a>

                        <button
                            type="button"
                            onClick={() => handleOpenExclusionModal('keyword')}
                            className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-xs font-bold shadow-2xs transition-colors"
                        >
                            <Shield className="w-3.5 h-3.5" />
                            <span>Pengecualian Katalog</span>
                            {(exclusionStats?.active_total ?? 0) > 0 && (
                                <span className="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-extrabold">
                                    {exclusionStats.active_total}
                                </span>
                            )}
                        </button>

                        <span className="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-600 shadow-2xs">
                            Gudang Online Terhubung: <strong>{onlineWarehouseCount}</strong>
                        </span>
                    </div>
                </div>

                {/* 2. Filter & Search Toolbar */}
                <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                    <div className="flex flex-wrap items-center gap-3">
                        {/* Search Input */}
                        <div className="relative flex-1 min-w-[240px]">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari nama produk, SKU item no..."
                                className="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500/20 focus:border-purple-500 transition-all"
                            />
                        </div>

                        {/* Store / BU Filter */}
                        <select
                            value={selectedBu}
                            onChange={(e) => {
                                setSelectedBu(e.target.value);
                                applyFilters({ bu: e.target.value });
                            }}
                            className="bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold rounded-xl px-3 py-2"
                        >
                            <option value="">Semua Store (Syihab & GSK)</option>
                            {businessUnits?.map((bu) => (
                                <option key={bu.id} value={bu.id}>
                                    {bu.name}
                                </option>
                            ))}
                        </select>

                        {/* Category Multi-Select Filter */}
                        <MultiSelectDropdown
                            label="Semua Kategori"
                            placeholder="Cari kategori..."
                            options={categories}
                            selected={selectedCategories}
                            icon={Layers}
                            onChange={(nextCategories) => {
                                setSelectedCategories(nextCategories);
                                applyFilters({ categories: nextCategories });
                            }}
                        />

                        {/* Brand Multi-Select Filter */}
                        <MultiSelectDropdown
                            label="Semua Brand"
                            placeholder="Cari brand..."
                            options={brands}
                            selected={selectedBrands}
                            icon={Tag}
                            onChange={(nextBrands) => {
                                setSelectedBrands(nextBrands);
                                applyFilters({ brands: nextBrands });
                            }}
                        />
                    </div>

                    {/* Active Multi-Select Chips */}
                    {(selectedCategories.length > 0 || selectedBrands.length > 0) && (
                        <div className="flex flex-wrap items-center gap-1.5 pt-1">
                            {selectedCategories.map((cat) => (
                                <button
                                    key={`cat-${cat}`}
                                    type="button"
                                    onClick={() => {
                                        const next = selectedCategories.filter((item) => item !== cat);
                                        setSelectedCategories(next);
                                        applyFilters({ categories: next });
                                    }}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-purple-50 border border-purple-200 text-purple-700 text-[11px] font-bold hover:bg-purple-100 cursor-pointer"
                                >
                                    <Layers className="w-3 h-3" />
                                    <span>{cat}</span>
                                    <X className="w-3 h-3" />
                                </button>
                            ))}
                            {selectedBrands.map((brand) => (
                                <button
                                    key={`brand-${brand}`}
                                    type="button"
                                    onClick={() => {
                                        const next = selectedBrands.filter((item) => item !== brand);
                                        setSelectedBrands(next);
                                        applyFilters({ brands: next });
                                    }}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-sky-50 border border-sky-200 text-sky-700 text-[11px] font-bold hover:bg-sky-100 cursor-pointer"
                                >
                                    <Tag className="w-3 h-3" />
                                    <span>{brand}</span>
                                    <X className="w-3 h-3" />
                                </button>
                            ))}
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedCategories([]);
                                    setSelectedBrands([]);
                                    applyFilters({ categories: [], brands: [] });
                                }}
                                className="px-2 py-1 text-[11px] font-bold text-slate-500 hover:text-rose-600 cursor-pointer"
                            >
                                Hapus Filter
                            </button>
                        </div>
                    )}

                    {/* Secondary Filters (Stock & Media) */}
                    <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 text-xs">
                        <div className="flex items-center gap-4">
                            <label className="inline-flex items-center gap-2 cursor-pointer font-semibold text-slate-700">
                                <input
                                    type="checkbox"
                                    checked={onlyInStock}
                                    onChange={(e) => {
                                        setOnlyInStock(e.target.checked);
                                        applyFilters({ in_stock: e.target.checked });
                                    }}
                                    className="w-4 h-4 rounded text-purple-600 focus:ring-purple-500 border-slate-300"
                                />
                                <span>Hanya Tampilkan Stok Ready (Online &gt; 0)</span>
                            </label>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {/* Media Filter Tabs */}
                            <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl font-bold text-slate-600">
                                {[
                                    { key: 'all', label: 'Semua Foto' },
                                    { key: 'has_media', label: 'Sudah Ada Foto' },
                                    { key: 'no_media', label: 'Belum Ada Foto' },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        onClick={() => {
                                            setMediaFilter(tab.key);
                                            applyFilters({ media: tab.key });
                                        }}
                                        className={`px-3 py-1 rounded-lg transition-all ${
                                            mediaFilter === tab.key
                                                ? 'bg-white text-purple-600 shadow-2xs'
                                                : 'hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>

                            {/* Spec Filter Tabs */}
                            <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl font-bold text-slate-600">
                                {[
                                    { key: 'all', label: 'Semua Spec' },
                                    { key: 'has_specs', label: 'Ada Spec' },
                                    { key: 'no_specs', label: 'Belum Spec' },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        onClick={() => {
                                            setSpecFilter(tab.key);
                                            applyFilters({ spec: tab.key });
                                        }}
                                        className={`px-3 py-1 rounded-lg transition-all ${
                                            specFilter === tab.key
                                                ? 'bg-white text-indigo-600 shadow-2xs'
                                                : 'hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>

                            {/* Visibility Filter Tabs */}
                            <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl font-bold text-slate-600">
                                {[
                                    { key: 'all', label: 'Semua' },
                                    { key: 'visible', label: 'Tayang' },
                                    { key: 'excluded', label: 'Dikecualikan' },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        onClick={() => {
                                            setVisibilityFilter(tab.key);
                                            applyFilters({ visibility: tab.key });
                                        }}
                                        className={`px-3 py-1 rounded-lg transition-all ${
                                            visibilityFilter === tab.key
                                                ? tab.key === 'excluded'
                                                    ? 'bg-white text-rose-600 shadow-2xs'
                                                    : 'bg-white text-emerald-700 shadow-2xs'
                                                : 'hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>

                            {/* Featured Pin Filter Tabs */}
                            <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl font-bold text-slate-600">
                                {[
                                    { key: 'all', label: 'Semua' },
                                    { key: 'featured', label: 'Unggulan', icon: true },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => {
                                            setFeaturedFilter(tab.key);
                                            applyFilters({ featured: tab.key });
                                        }}
                                        className={`px-3 py-1 rounded-lg transition-all inline-flex items-center gap-1 ${
                                            featuredFilter === tab.key
                                                ? tab.key === 'featured'
                                                    ? 'bg-white text-amber-600 shadow-2xs'
                                                    : 'bg-white text-slate-800 shadow-2xs'
                                                : 'hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.icon && <Star className={`w-3 h-3 ${featuredFilter === 'featured' ? 'fill-amber-400 text-amber-500' : ''}`} />}
                                        <span>{tab.label}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>

                {/* 3. Products Grid */}
                {products?.data?.length === 0 ? (
                    <div className="bg-white rounded-3xl border border-slate-200/80 p-12 text-center">
                        <PackageCheck className="w-12 h-12 text-slate-300 mx-auto mb-2" />
                        <h3 className="text-base font-bold text-slate-800">Tidak ada produk ditemukan</h3>
                        <p className="text-xs text-slate-500 mt-1">
                            Coba ubah filter kategori, brand, atau matikan filter stok ready.
                        </p>
                    </div>
                ) : (
                    <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3.5">
                        {products.data.map((prod) => (
                            <div
                                key={prod.id}
                                className={`bg-white rounded-2xl border overflow-hidden shadow-2xs hover:shadow-md transition-all duration-200 flex flex-col justify-between group ${
                                    prod.is_excluded
                                        ? 'border-rose-300 ring-1 ring-rose-100'
                                        : prod.is_featured
                                        ? 'border-amber-300 ring-1 ring-amber-100'
                                        : 'border-slate-200/80'
                                }`}
                            >
                                <div>
                                    {/* Thumbnail */}
                                    <div className="relative aspect-square w-full bg-slate-100 overflow-hidden">
                                        <img
                                            src={prod.thumbnail}
                                            alt={prod.name}
                                            className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200"
                                        />
                                        {/* Status Tag */}
                                        <div className="absolute top-2 left-2 right-10 flex flex-wrap gap-1">
                                            {prod.is_borrowed_media ? (
                                                <span className="px-1.5 py-0.5 rounded-md bg-sky-600 text-white font-extrabold text-[9px] shadow-2xs" title={prod.media_source_name || ''}>
                                                    Tautan HD
                                                </span>
                                            ) : prod.has_custom_cover ? (
                                                <span className="px-1.5 py-0.5 rounded-md bg-emerald-600 text-white font-extrabold text-[9px] shadow-2xs">
                                                    Foto HD
                                                </span>
                                            ) : (
                                                <span className="px-1.5 py-0.5 rounded-md bg-slate-700/80 text-white font-medium text-[9px]">
                                                    Default
                                                </span>
                                            )}
                                            {prod.media_borrowers_count > 0 && (
                                                <span className="px-1.5 py-0.5 rounded-md bg-amber-500 text-white font-extrabold text-[9px] shadow-2xs">
                                                    Induk ({prod.media_borrowers_count})
                                                </span>
                                            )}
                                            {prod.spec_count > 0 && (
                                                <span className="px-1.5 py-0.5 rounded-md bg-indigo-600 text-white font-extrabold text-[9px] shadow-2xs">
                                                    {prod.spec_count} Spec
                                                </span>
                                            )}
                                            {prod.is_excluded && (
                                                <span
                                                    className="px-1.5 py-0.5 rounded-md bg-rose-600 text-white font-extrabold text-[9px] shadow-2xs"
                                                    title={(prod.exclusion_reasons || []).join(' • ') || 'Dikecualikan dari katalog Web/App'}
                                                >
                                                    Dikecualikan
                                                </span>
                                            )}
                                        </div>

                                        {/* Floating Pin Unggulan Button */}
                                        <button
                                            type="button"
                                            disabled={togglingFeaturedId === prod.id}
                                            onClick={() => handleToggleFeatured(prod)}
                                            title={prod.is_featured ? 'Lepas Pin Unggulan' : 'Pin sebagai Produk Unggulan (Tampil Paling Atas)'}
                                            aria-label={prod.is_featured ? 'Lepas Pin Unggulan' : 'Pin Unggulan'}
                                            className={`absolute top-2 right-2 w-7 h-7 rounded-full flex items-center justify-center shadow-sm border transition-all disabled:opacity-60 ${
                                                prod.is_featured
                                                    ? 'bg-amber-400 border-amber-500 text-white hover:bg-amber-500'
                                                    : 'bg-white/85 border-slate-200/80 text-slate-400 hover:text-amber-500 hover:bg-white'
                                            }`}
                                        >
                                            {togglingFeaturedId === prod.id ? (
                                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                            ) : (
                                                <Star className={`w-3.5 h-3.5 ${prod.is_featured ? 'fill-white text-white' : ''}`} />
                                            )}
                                        </button>
                                    </div>

                                    <div className="p-3">
                                        <span className="text-[10px] text-purple-600 font-bold block uppercase tracking-wider truncate">
                                            {prod.brand || prod.category || 'Gadget'}
                                        </span>
                                        <h4 className="font-extrabold text-xs text-slate-900 line-clamp-2 mt-0.5 leading-snug" title={prod.name}>
                                            {prod.name}
                                        </h4>
                                        <div className="text-xs font-black text-slate-900 mt-1">
                                            {prod.formatted_price}
                                        </div>
                                        <div className="flex items-center justify-between text-[10.5px] text-slate-400 mt-1">
                                            <span>Stok Online: <strong className="text-slate-700">{prod.stock}</strong></span>
                                            {prod.gallery?.length > 0 && (
                                                <span className="text-purple-600 font-bold">+{prod.gallery.length} foto</span>
                                            )}
                                        </div>
                                    </div>
                                </div>

                                <div className="p-2.5 pt-0 space-y-1.5">
                                    <div className="grid grid-cols-2 gap-1.5">
                                        <button
                                            onClick={() => handleOpenUpload(prod)}
                                            className="py-1.5 px-2 bg-purple-50 hover:bg-purple-100 text-purple-700 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 transition-colors"
                                        >
                                            <Upload className="w-3 h-3" />
                                            <span>Foto</span>
                                        </button>
                                        <button
                                            onClick={() => handleOpenSpecModal(prod)}
                                            className="py-1.5 px-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-xl text-[11px] font-bold flex items-center justify-center gap-1 transition-colors"
                                        >
                                            <SlidersHorizontal className="w-3 h-3" />
                                            <span>Spec</span>
                                        </button>
                                    </div>

                                    {prod.direct_exclusion_id ? (
                                        <button
                                            type="button"
                                            disabled={togglingExclusionId === prod.id}
                                            onClick={() => handleToggleProductExclusion(prod)}
                                            className="w-full py-1.5 px-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200/70 rounded-xl text-[10.5px] font-bold flex items-center justify-center gap-1 transition-colors disabled:opacity-60"
                                        >
                                            {togglingExclusionId === prod.id ? (
                                                <Loader2 className="w-3 h-3 animate-spin" />
                                            ) : (
                                                <Eye className="w-3 h-3" />
                                            )}
                                            <span>Tampilkan Kembali</span>
                                        </button>
                                    ) : prod.is_excluded && (prod.matched_keywords || []).length > 0 ? (
                                        <button
                                            type="button"
                                            onClick={() => handleOpenExclusionModal('rules')}
                                            className="w-full py-1.5 px-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200/70 rounded-xl text-[10px] font-bold flex items-center justify-center gap-1 transition-colors truncate"
                                            title={(prod.exclusion_reasons || []).join(' • ')}
                                        >
                                            <Shield className="w-3 h-3 shrink-0" />
                                            <span className="truncate">Keyword: {prod.matched_keywords[0]}</span>
                                        </button>
                                    ) : (
                                        <button
                                            type="button"
                                            disabled={togglingExclusionId === prod.id}
                                            onClick={() => handleToggleProductExclusion(prod)}
                                            className="w-full py-1.5 px-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/70 rounded-xl text-[10.5px] font-bold flex items-center justify-center gap-1 transition-colors disabled:opacity-60"
                                        >
                                            {togglingExclusionId === prod.id ? (
                                                <Loader2 className="w-3 h-3 animate-spin" />
                                            ) : (
                                                <XCircle className="w-3 h-3" />
                                            )}
                                            <span>Sembunyikan</span>
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {/* 4. Pagination */}
                {products?.links && products.links.length > 3 && (
                    <div className="flex items-center justify-center gap-1 mt-6">
                        {products.links.map((link, idx) => (
                            <button
                                key={idx}
                                disabled={!link.url}
                                onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true })}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                                className={`px-3 py-1.5 rounded-xl text-xs font-bold transition-all ${
                                    link.active
                                        ? 'bg-purple-600 text-white shadow-2xs'
                                        : link.url
                                        ? 'bg-white text-slate-700 hover:bg-slate-100 border border-slate-200'
                                        : 'text-slate-300 cursor-not-allowed'
                                }`}
                            />
                        ))}
                    </div>
                )}
            </div>

            <PhotoEditorModal
                isOpen={isUploadModalOpen}
                product={selectedProduct}
                onClose={() => {
                    setIsUploadModalOpen(false);
                    setSelectedProduct(null);
                }}
            />

            <SpecEditorModal
                isOpen={isSpecModalOpen}
                product={specProduct}
                specPresets={specPresets}
                onClose={() => {
                    setIsSpecModalOpen(false);
                    setSpecProduct(null);
                }}
            />

            <CatalogExclusionModal
                isOpen={isExclusionModalOpen}
                exclusions={exclusions}
                initialTab={exclusionModalTab}
                onClose={() => setIsExclusionModalOpen(false)}
            />
        </EcommerceLayout>
    );
}
