import React, { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    AlertCircle,
    AlertTriangle,
    Award,
    Building2,
    Check,
    CheckCircle2,
    Clock,
    Copy,
    Edit3,
    ExternalLink,
    Eye,
    Filter,
    Globe,
    Info,
    Loader2,
    MapPin,
    Plus,
    Power,
    RefreshCw,
    Save,
    Search,
    Settings,
    ShieldCheck,
    Sparkles,
    Store,
    Trash2,
    X,
} from 'lucide-react';

function StarSvg({ filled = true, half = false, className = 'w-4 h-4' }) {
    if (half) {
        return (
            <svg viewBox="0 0 24 24" className={className} fill="none" aria-hidden="true">
                <path
                    d="M12 2.75l2.85 5.77 6.37.93-4.61 4.49 1.09 6.35L12 17.29V2.75z"
                    fill="#D49B38"
                />
                <path
                    d="M12 2.75L9.15 8.52l-6.37.93 4.61 4.49-1.09 6.35L12 17.29V2.75z"
                    fill="#D49B38"
                />
                <path
                    d="M12 2.75l2.85 5.77 6.37.93-4.61 4.49 1.09 6.35L12 17.29l-5.7 3 1.09-6.35-4.61-4.49 6.37-.93L12 2.75z"
                    stroke="#D49B38"
                    strokeWidth="1.5"
                    strokeLinejoin="round"
                />
            </svg>
        );
    }

    return (
        <svg viewBox="0 0 24 24" className={className} fill="none" aria-hidden="true">
            <path
                d="M12 2.75l2.85 5.77 6.37.93-4.61 4.49 1.09 6.35L12 17.29l-5.7 3 1.09-6.35-4.61-4.49 6.37-.93L12 2.75z"
                fill={filled ? '#D49B38' : '#E7E2D8'}
                stroke={filled ? '#C58B28' : '#D5CFC3'}
                strokeWidth="1.2"
                strokeLinejoin="round"
            />
        </svg>
    );
}

function RatingStars({ rating = 0, size = 'w-4 h-4' }) {
    const rounded = Math.round(Number(rating || 0));
    return (
        <span className="inline-flex items-center gap-0.5" aria-label={`Rating ${rating} dari 5`}>
            {[1, 2, 3, 4, 5].map((star) => (
                <StarSvg key={star} filled={star <= rounded} className={size} />
            ))}
        </span>
    );
}

function createEmptyLocationForm(hasApiKey = false) {
    return {
        id: null,
        business_unit_id: '',
        warehouse_id: '',
        name: '',
        city: '',
        place_id: '',
        google_maps_uri: '',
        write_review_uri: '',
        sort_order: 0,
        is_active: true,
        sync_now: Boolean(hasApiKey),
    };
}

export default function GoogleReviewsIndex({
    locations = [],
    reviews = { data: [] },
    summary = {},
    settings = {},
    warehouses = [],
    businessUnitsList = [],
    filters = {},
    endpoints = {},
}) {
    const pageProps = usePage().props || {};
    const buOptions = Array.isArray(businessUnitsList) && businessUnitsList.length > 0
        ? businessUnitsList
        : (pageProps.businessUnits || []);
    const locationList = Array.isArray(locations) ? locations : [];
    const warehouseList = Array.isArray(warehouses) ? warehouses : [];
    const reviewItems = Array.isArray(reviews?.data) ? reviews.data : [];

    const [activeTab, setActiveTab] = useState(filters?.tab || 'locations');
    const [toast, setToast] = useState(null);
    const [copiedKey, setCopiedKey] = useState('');

    // Sync states
    const [isSyncingAll, setIsSyncingAll] = useState(false);
    const [syncingLocationId, setSyncingLocationId] = useState(null);
    const [togglingReviewId, setTogglingReviewId] = useState(null);

    // Location Modal
    const [isLocationModalOpen, setIsLocationModalOpen] = useState(false);
    const [locationForm, setLocationForm] = useState(() => createEmptyLocationForm(settings?.has_api_key));
    const [locationErrors, setLocationErrors] = useState({});
    const [isSavingLocation, setIsSavingLocation] = useState(false);
    const [deletingLocationId, setDeletingLocationId] = useState(null);

    // Review Filters
    const [reviewLocationId, setReviewLocationId] = useState(filters?.location_id || '');
    const [reviewRating, setReviewRating] = useState(filters?.rating || '');
    const [reviewVisibility, setReviewVisibility] = useState(filters?.visibility || 'all');
    const [reviewSearch, setReviewSearch] = useState(filters?.search || '');

    // Settings Form
    const [settingsForm, setSettingsForm] = useState({
        cache_ttl_hours: Number(settings?.cache_ttl_hours ?? 12),
        language: settings?.language || 'id',
        min_rating: Number(settings?.min_rating ?? 1),
        auto_sync_enabled: settings?.auto_sync_enabled ?? true,
        api_key: '',
        clear_api_key: false,
    });
    const [isSavingSettings, setIsSavingSettings] = useState(false);

    const showToast = (message, type = 'success') => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4800);
    };

    const handleCopy = async (text, key) => {
        if (!text) return;
        try {
            await navigator.clipboard.writeText(text);
            setCopiedKey(key);
            setTimeout(() => setCopiedKey(''), 2000);
        } catch {
            showToast('Gagal menyalin URL ke clipboard.', 'error');
        }
    };

    const switchTab = (nextTab) => {
        setActiveTab(nextTab);
    };

    // ─── Sync Handlers ───
    const handleSyncAll = async () => {
        if (isSyncingAll) return;
        setIsSyncingAll(true);
        try {
            const res = await axios.post('/crm/google-reviews/sync-all', { force: true });
            showToast(res.data?.message || 'Sinkronisasi semua cabang selesai.', 'success');
            router.reload({ preserveScroll: true });
        } catch (err) {
            showToast(
                err.response?.data?.message || 'Gagal melakukan sinkronisasi Google Places API.',
                'error'
            );
            router.reload({ preserveScroll: true });
        } finally {
            setIsSyncingAll(false);
        }
    };

    const handleSyncLocation = async (loc) => {
        if (syncingLocationId) return;
        setSyncingLocationId(loc.id);
        try {
            const res = await axios.post(`/crm/google-reviews/locations/${loc.id}/sync`);
            showToast(res.data?.message || `Cabang ${loc.name} berhasil disinkronkan.`, 'success');
            router.reload({ preserveScroll: true });
        } catch (err) {
            showToast(
                err.response?.data?.message || `Gagal sinkron cabang ${loc.name}.`,
                'error'
            );
            router.reload({ preserveScroll: true });
        } finally {
            setSyncingLocationId(null);
        }
    };

    // ─── Location CRUD Modal Handlers ───
    const openCreateLocationModal = () => {
        setLocationErrors({});
        setLocationForm(createEmptyLocationForm(settings?.has_api_key));
        setIsLocationModalOpen(true);
    };

    const openEditLocationModal = (loc) => {
        setLocationErrors({});
        setLocationForm({
            id: loc.id,
            business_unit_id: loc.business_unit_id ? String(loc.business_unit_id) : '',
            warehouse_id: loc.warehouse_id ? String(loc.warehouse_id) : '',
            name: loc.name || '',
            city: loc.city || '',
            place_id: loc.place_id || '',
            google_maps_uri: loc.google_maps_uri || '',
            write_review_uri: loc.write_review_uri || '',
            sort_order: Number(loc.sort_order ?? 0),
            is_active: Boolean(loc.is_active),
            sync_now: false,
        });
        setIsLocationModalOpen(true);
    };

    const handleSelectWarehousePreset = (whId) => {
        const wh = warehouseList.find((w) => String(w.id) === String(whId));
        if (!wh) {
            setLocationForm((prev) => ({ ...prev, warehouse_id: '' }));
            return;
        }
        setLocationForm((prev) => ({
            ...prev,
            warehouse_id: String(wh.id),
            business_unit_id: wh.business_unit_id ? String(wh.business_unit_id) : prev.business_unit_id,
            name: prev.name.trim() === '' ? wh.name : prev.name,
            city: prev.city.trim() === '' && wh.city ? wh.city : prev.city,
        }));
    };

    const handleSubmitLocation = (e) => {
        e.preventDefault();
        if (isSavingLocation) return;

        setIsSavingLocation(true);
        setLocationErrors({});

        const payload = {
            ...locationForm,
            business_unit_id: locationForm.business_unit_id ? Number(locationForm.business_unit_id) : null,
            warehouse_id: locationForm.warehouse_id ? Number(locationForm.warehouse_id) : null,
            sort_order: Number(locationForm.sort_order || 0),
        };

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setIsSavingLocation(false);
                setIsLocationModalOpen(false);
            },
            onError: (errors) => {
                setLocationErrors(errors || {});
                setIsSavingLocation(false);
            },
        };

        if (locationForm.id) {
            router.put(`/crm/google-reviews/locations/${locationForm.id}`, payload, options);
        } else {
            router.post('/crm/google-reviews/locations', payload, options);
        }
    };

    const handleDeleteLocation = (loc) => {
        if (deletingLocationId) return;
        if (
            typeof window !== 'undefined' &&
            !window.confirm(`Hapus cabang "${loc.name}" beserta seluruh ulasan tersimpannya?`)
        ) {
            return;
        }
        setDeletingLocationId(loc.id);
        router.delete(`/crm/google-reviews/locations/${loc.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingLocationId(null),
        });
    };

    // ─── Review Curation Handlers ───
    const applyReviewFilters = (overrides = {}) => {
        const next = {
            tab: 'reviews',
            location_id: reviewLocationId,
            rating: reviewRating,
            visibility: reviewVisibility,
            search: reviewSearch,
            ...overrides,
        };

        const query = {};
        Object.entries(next).forEach(([k, v]) => {
            if (v !== '' && v !== null && v !== undefined && !(k === 'visibility' && v === 'all')) {
                query[k] = v;
            }
        });
        query.tab = 'reviews';

        router.get('/crm/google-reviews', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleToggleVisibility = async (rev) => {
        if (togglingReviewId) return;
        setTogglingReviewId(`vis-${rev.id}`);
        try {
            const res = await axios.post(`/crm/google-reviews/reviews/${rev.id}/toggle-visibility`);
            showToast(res.data?.message || 'Status visibilitas ulasan diperbarui.', 'success');
            router.reload({ preserveScroll: true });
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal memperbarui visibilitas ulasan.', 'error');
        } finally {
            setTogglingReviewId(null);
        }
    };

    const handleToggleFeatured = async (rev) => {
        if (togglingReviewId) return;
        setTogglingReviewId(`feat-${rev.id}`);
        try {
            const res = await axios.post(`/crm/google-reviews/reviews/${rev.id}/toggle-featured`);
            showToast(res.data?.message || 'Status sorotan ulasan diperbarui.', 'success');
            router.reload({ preserveScroll: true });
        } catch (err) {
            showToast(err.response?.data?.message || 'Gagal memperbarui sorotan ulasan.', 'error');
        } finally {
            setTogglingReviewId(null);
        }
    };

    // ─── Settings Form Submit ───
    const handleSaveSettings = (e) => {
        e.preventDefault();
        if (isSavingSettings) return;
        setIsSavingSettings(true);

        router.post('/crm/google-reviews/settings', settingsForm, {
            preserveScroll: true,
            onSuccess: () => {
                setIsSavingSettings(false);
                setSettingsForm((prev) => ({
                    ...prev,
                    api_key: '',
                    clear_api_key: false,
                }));
            },
            onError: () => setIsSavingSettings(false),
        });
    };

    const publicUrl = endpoints?.public_url || '/api/v1/public/google-reviews';

    const quickEndpointExamples = useMemo(
        () => [
            { label: 'Semua Cabang', key: 'all', url: publicUrl },
            {
                label: 'Syihab Store',
                key: 'syihab',
                url: `${publicUrl}?business_unit=syihab&with_text_only=1&limit=10`,
            },
            {
                label: 'GSK Second',
                key: 'second',
                url: `${publicUrl}?business_unit=second&with_text_only=1&limit=10`,
            },
        ],
        [publicUrl]
    );

    return (
        <EcommerceLayout title="Google Reviews Cabang">
            <Head title="Google Reviews Cabang" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Local Axios Toast */}
                {toast && (
                    <div
                        className={`fixed top-5 right-5 z-50 max-w-md px-4 py-3 rounded-xl border shadow-lg flex items-start gap-2.5 text-xs font-semibold transition-all ${
                            toast.type === 'error'
                                ? 'bg-[#FDF4F2] border-[#E8C5BD] text-[#9A3F30]'
                                : 'bg-[#F1F6F3] border-[#CBE0D2] text-[#2F5B45]'
                        }`}
                    >
                        {toast.type === 'error' ? (
                            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
                        ) : (
                            <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5" />
                        )}
                        <span className="flex-1 leading-relaxed">{toast.message}</span>
                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            className="opacity-60 hover:opacity-100"
                        >
                            <X className="w-3.5 h-3.5" />
                        </button>
                    </div>
                )}

                {/* ─── 1. Hero Header Card ─── */}
                <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#FFFFFF] via-[#FCFBF8] to-[#F3EFE6] text-[#1F242D] p-5 sm:p-6 border border-[#E5E1D6] shadow-[0_6px_24px_-16px_rgba(31,36,45,0.12)]">
                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="space-y-2 max-w-2xl">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#FAF5EB] text-[#8E6930] border border-[#EADBC0]">
                                    <Award className="w-3.5 h-3.5" />
                                    Google Places API (New) · Cached Backend Proxy
                                </span>
                                {settings?.has_api_key ? (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]">
                                        <ShieldCheck className="w-3.5 h-3.5" />
                                        API Key Aktif ({settings.api_key_source === 'env' ? '.env Server' : 'CRM Terenkripsi'})
                                    </span>
                                ) : (
                                    <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-[#FAF1EE] text-[#8F5343] border border-[#EBD6CE]">
                                        <AlertTriangle className="w-3.5 h-3.5" />
                                        API Key Belum Terpasang
                                    </span>
                                )}
                            </div>

                            <h1 className="font-editorial text-2xl sm:text-3xl font-medium tracking-tight text-[#1F242D]">
                                Google Reviews Multi-Cabang
                            </h1>
                            <p className="text-xs sm:text-sm text-[#5E646F] leading-relaxed">
                                Hubungkan Place ID cabang Syihab Store &amp; GSK secara aman dari backend, simpan riwayat ulasan ke database, dan suguhkan endpoint JSON ter-cache ke <strong className="text-[#2C333F]">syihabstore-web</strong> &amp; Mobile App.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                onClick={handleSyncAll}
                                disabled={isSyncingAll}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white hover:bg-[#F5F3EC] text-[#2C333F] font-semibold text-xs sm:text-sm border border-[#DBD7CC] shadow-2xs transition-all disabled:opacity-60"
                            >
                                {isSyncingAll ? (
                                    <Loader2 className="w-4 h-4 animate-spin text-[#455A7C]" />
                                ) : (
                                    <RefreshCw className="w-4 h-4 text-[#455A7C]" />
                                )}
                                <span>{isSyncingAll ? 'Menyinkronkan...' : 'Sinkron Semua Cabang'}</span>
                            </button>

                            <button
                                type="button"
                                onClick={openCreateLocationModal}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-[#FAF9F6] font-semibold text-xs sm:text-sm shadow-xs transition-all"
                            >
                                <Plus className="w-4 h-4" />
                                <span>Tambah Cabang</span>
                            </button>
                        </div>
                    </div>

                    {/* Endpoint Info Bar */}
                    <div className="mt-5 pt-4 border-t border-[#EAE6DF] flex flex-col md:flex-row md:items-center justify-between gap-3">
                        <div className="flex items-center gap-2 text-xs text-[#5E646F]">
                            <Globe className="w-4 h-4 text-[#455A7C] shrink-0" />
                            <span>Endpoint Publik FE:</span>
                            <code className="px-2 py-0.5 rounded-lg bg-[#F4F1EA] text-[#2B2A26] border border-[#E5E0D5] font-mono text-[11px] break-all">
                                GET {publicUrl}
                            </code>
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            {quickEndpointExamples.map((ep) => (
                                <button
                                    key={ep.key}
                                    type="button"
                                    onClick={() => handleCopy(ep.url, ep.key)}
                                    className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white hover:bg-[#F7F6F2] text-[#4B515C] border border-[#E2DFD5] text-[11px] font-semibold transition-all"
                                >
                                    {copiedKey === ep.key ? (
                                        <Check className="w-3 h-3 text-[#3F6B56]" />
                                    ) : (
                                        <Copy className="w-3 h-3 text-[#8B867A]" />
                                    )}
                                    <span>{copiedKey === ep.key ? 'Disalin' : `Salin ${ep.label}`}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* API Key Setup Notice */}
                {!settings?.has_api_key && (
                    <div className="rounded-2xl bg-[#FAF5EB] border border-[#EADBC0] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <AlertTriangle className="w-5 h-5 text-[#8E6930] shrink-0 mt-0.5" />
                            <div className="text-xs text-[#5E4A25] space-y-1">
                                <p className="font-bold text-sm text-[#4A3818]">
                                    Google Places API Key belum dikonfigurasi
                                </p>
                                <p className="leading-relaxed">
                                    Tambahkan <code className="px-1.5 py-0.5 rounded bg-white/80 font-mono">GOOGLE_PLACES_API_KEY=...</code> di file <code className="px-1.5 py-0.5 rounded bg-white/80 font-mono">.env</code> server (direkomendasikan), atau masukkan melalui tab{' '}
                                    <button
                                        type="button"
                                        onClick={() => switchTab('settings')}
                                        className="underline font-bold hover:text-[#2B2A26]"
                                    >
                                        Konfigurasi Sinkronisasi
                                    </button>
                                    . Anda tetap bisa mendaftarkan Place ID cabang terlebih dahulu.
                                </p>
                            </div>
                        </div>
                    </div>
                )}

                {/* ─── 2. 4 KPI Summary Cards ─── */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                    <div className="bg-white rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)]">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                            Rating Gabungan
                        </span>
                        <div className="mt-2 flex items-center gap-2.5">
                            <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                {Number(summary?.average_rating || 0).toFixed(2)}
                            </span>
                            <RatingStars rating={summary?.average_rating || 0} size="w-4 h-4" />
                        </div>
                        <p className="mt-1.5 text-xs text-[#6E747F]">
                            Rata-rata tertimbang seluruh cabang aktif
                        </p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)]">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                            Total Ulasan Google
                        </span>
                        <div className="mt-2 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                {Number(summary?.total_google_reviews || 0).toLocaleString('id-ID')}
                            </span>
                            <span className="text-xs font-semibold text-[#3F6B56]">di Google Maps</span>
                        </div>
                        <p className="mt-1.5 text-xs text-[#6E747F]">
                            Akumulasi userRatingCount semua lokasi
                        </p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)]">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                            Cabang Terdaftar
                        </span>
                        <div className="mt-2 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                {summary?.active_branches_count ?? 0}
                            </span>
                            <span className="text-xs font-semibold text-[#455A7C]">
                                dari {summary?.total_branches_count ?? 0} lokasi
                            </span>
                        </div>
                        <p className="mt-1.5 text-xs text-[#6E747F]">
                            Cache sync setiap {settings?.cache_ttl_hours ?? 12} jam
                        </p>
                    </div>

                    <div className="bg-white rounded-2xl p-4 sm:p-5 border border-[#E6E3DA] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)]">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-[#7C818B]">
                            Ulasan Tersimpan (DB)
                        </span>
                        <div className="mt-2 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-[#1F242D] tabular-nums">
                                {summary?.stored_reviews_count ?? 0}
                            </span>
                            <span className="text-xs font-semibold text-[#8E6930]">
                                {summary?.hidden_reviews_count ?? 0} disembunyikan
                            </span>
                        </div>
                        <p className="mt-1.5 text-xs text-[#6E747F]">
                            Maks. 5 ulasan terbaru per tarikan/cabang
                        </p>
                    </div>
                </div>

                {/* ─── 3. Navigation Tabs ─── */}
                <div className="flex items-center gap-2 overflow-x-auto pb-1 border-b border-[#EAE6DF]">
                    <button
                        type="button"
                        onClick={() => switchTab('locations')}
                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-t-xl text-xs font-bold border-b-2 transition-all shrink-0 ${
                            activeTab === 'locations'
                                ? 'border-[#2C333F] text-[#1F242D] bg-white'
                                : 'border-transparent text-[#6B685E] hover:text-[#1F242D] hover:bg-[#F5F3EC]'
                        }`}
                    >
                        <MapPin className="w-3.5 h-3.5 text-[#8F5343]" />
                        <span>Cabang &amp; Place ID ({locationList.length})</span>
                    </button>

                    <button
                        type="button"
                        onClick={() => switchTab('reviews')}
                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-t-xl text-xs font-bold border-b-2 transition-all shrink-0 ${
                            activeTab === 'reviews'
                                ? 'border-[#2C333F] text-[#1F242D] bg-white'
                                : 'border-transparent text-[#6B685E] hover:text-[#1F242D] hover:bg-[#F5F3EC]'
                        }`}
                    >
                        <Sparkles className="w-3.5 h-3.5 text-[#8E6930]" />
                        <span>Kurasi Ulasan ({summary?.stored_reviews_count ?? 0})</span>
                    </button>

                    <button
                        type="button"
                        onClick={() => switchTab('settings')}
                        className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-t-xl text-xs font-bold border-b-2 transition-all shrink-0 ${
                            activeTab === 'settings'
                                ? 'border-[#2C333F] text-[#1F242D] bg-white'
                                : 'border-transparent text-[#6B685E] hover:text-[#1F242D] hover:bg-[#F5F3EC]'
                        }`}
                    >
                        <Settings className="w-3.5 h-3.5 text-[#455A7C]" />
                        <span>Konfigurasi Sinkronisasi</span>
                    </button>
                </div>

                {/* ─── TAB 1: BRANCHES & PLACE IDS ─── */}
                {activeTab === 'locations' && (
                    <div className="space-y-4">
                        {locationList.length === 0 ? (
                            <div className="bg-white rounded-2xl border border-[#EAE6DF] p-10 text-center space-y-3">
                                <div className="w-12 h-12 rounded-2xl bg-[#F5F4F0] text-[#6B685E] flex items-center justify-center mx-auto">
                                    <MapPin className="w-6 h-6" />
                                </div>
                                <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                    Belum ada Place ID cabang terdaftar
                                </h3>
                                <p className="text-xs text-[#6B685E] max-w-md mx-auto leading-relaxed">
                                    Daftarkan minimal 1 lokasi cabang Syihab Store atau GSK menggunakan Google Place ID agar sistem dapat menarik rating dan ulasan asli pelanggan.
                                </p>
                                <div className="pt-2">
                                    <button
                                        type="button"
                                        onClick={openCreateLocationModal}
                                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-white text-xs font-semibold"
                                    >
                                        <Plus className="w-4 h-4" />
                                        <span>Tambah Cabang Pertama</span>
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {locationList.map((loc) => (
                                    <div
                                        key={loc.id}
                                        className={`bg-white rounded-2xl border p-5 flex flex-col justify-between gap-4 transition-all ${
                                            loc.is_active
                                                ? 'border-[#E6E3DA] shadow-[0_2px_10px_-6px_rgba(31,36,45,0.06)]'
                                                : 'border-[#EAE6DF] opacity-75 bg-[#FAF9F6]'
                                        }`}
                                    >
                                        <div className="space-y-3">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="space-y-1 min-w-0">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span
                                                            className={`px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${
                                                                loc.is_active
                                                                    ? 'bg-[#EEF4F0] text-[#3B6A53] border border-[#D3E3D8]'
                                                                    : 'bg-[#F0EFEA] text-[#6B685E] border border-[#E2DFD5]'
                                                            }`}
                                                        >
                                                            {loc.is_active ? 'Aktif' : 'Nonaktif'}
                                                        </span>
                                                        {loc.business_unit_name && (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#F2F4F8] text-[#455A7C] border border-[#DCE2EC]">
                                                                <Store className="w-3 h-3" />
                                                                {loc.business_unit_name}
                                                            </span>
                                                        )}
                                                        {loc.city && (
                                                            <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#FAF5EB] text-[#8E6930] border border-[#EADBC0]">
                                                                {loc.city}
                                                            </span>
                                                        )}
                                                    </div>

                                                    <h3 className="text-base font-bold text-[#1F242D] truncate">
                                                        {loc.name}
                                                    </h3>
                                                </div>

                                                <div className="text-right shrink-0">
                                                    <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-[#FAF5EB] border border-[#EADBC0]">
                                                        <StarSvg filled className="w-3.5 h-3.5" />
                                                        <span className="text-xs font-bold text-[#4A3818] tabular-nums">
                                                            {loc.rating !== null ? Number(loc.rating).toFixed(1) : '-'}
                                                        </span>
                                                    </div>
                                                    <p className="text-[11px] text-[#7C818B] mt-1 tabular-nums">
                                                        {Number(loc.user_rating_count || 0).toLocaleString('id-ID')} ulasan
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="rounded-xl bg-[#F7F6F2] border border-[#EAE6DF] px-3 py-2 text-[11px] space-y-1">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-[#7C818B] font-semibold">Place ID:</span>
                                                    <code className="font-mono text-[#2B2A26] truncate max-w-[260px]">
                                                        {loc.place_id}
                                                    </code>
                                                </div>
                                                {loc.formatted_address && (
                                                    <p className="text-[#5E646F] leading-snug line-clamp-2">
                                                        {loc.formatted_address}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center justify-between gap-2 text-[11px] text-[#6B685E]">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Clock className="w-3.5 h-3.5 text-[#8B867A]" />
                                                    {loc.last_synced_human
                                                        ? `Sync ${loc.last_synced_human}`
                                                        : 'Belum pernah disinkronkan'}
                                                </span>
                                                <span>
                                                    <strong className="text-[#2B2A26]">{loc.visible_reviews_count}</strong>/{loc.reviews_count} ulasan tampil
                                                </span>
                                            </div>

                                            {loc.last_sync_status === 'error' && loc.last_sync_error && (
                                                <div className="rounded-xl bg-[#FDF4F2] border border-[#E8C5BD] px-3 py-2 text-[11px] text-[#9A3F30] flex items-start gap-2">
                                                    <AlertCircle className="w-3.5 h-3.5 shrink-0 mt-0.5" />
                                                    <span className="line-clamp-2">{loc.last_sync_error}</span>
                                                </div>
                                            )}
                                        </div>

                                        <div className="pt-3 border-t border-[#EAE6DF] flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    onClick={() => handleSyncLocation(loc)}
                                                    disabled={syncingLocationId === loc.id}
                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#EEF4F0] hover:bg-[#E1EDE5] text-[#3B6A53] border border-[#D3E3D8] text-xs font-semibold transition-all disabled:opacity-60"
                                                >
                                                    {syncingLocationId === loc.id ? (
                                                        <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                                    ) : (
                                                        <RefreshCw className="w-3.5 h-3.5" />
                                                    )}
                                                    <span>Sync</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    onClick={() => openEditLocationModal(loc)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#F5F4F0] hover:bg-[#ECEAE3] text-[#2C333F] border border-[#E2DFD5] text-xs font-semibold transition-all"
                                                >
                                                    <Edit3 className="w-3.5 h-3.5" />
                                                    <span>Edit</span>
                                                </button>
                                            </div>

                                            <div className="flex items-center gap-1.5">
                                                {loc.google_maps_uri && (
                                                    <a
                                                        href={loc.google_maps_uri}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-[#455A7C] hover:bg-[#F2F4F8] transition-all"
                                                        title="Buka di Google Maps"
                                                    >
                                                        <span>Maps</span>
                                                        <ExternalLink className="w-3 h-3" />
                                                    </a>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteLocation(loc)}
                                                    disabled={deletingLocationId === loc.id}
                                                    className="inline-flex items-center justify-center p-1.5 rounded-lg text-[#9A3F30] hover:bg-[#FDF4F2] transition-all disabled:opacity-50"
                                                    title="Hapus Cabang"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* ─── TAB 2: REVIEW CURATION ─── */}
                {activeTab === 'reviews' && (
                    <div className="space-y-4">
                        {/* Filter Bar */}
                        <div className="bg-white rounded-2xl border border-[#EAE6DF] p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div className="relative lg:col-span-2">
                                <Search className="w-4 h-4 text-[#8B867A] absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={reviewSearch}
                                    onChange={(e) => setReviewSearch(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') applyReviewFilters();
                                    }}
                                    placeholder="Cari nama reviewer atau isi ulasan..."
                                    className="w-full pl-9 pr-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                                />
                            </div>

                            <select
                                value={reviewLocationId}
                                onChange={(e) => {
                                    setReviewLocationId(e.target.value);
                                    applyReviewFilters({ location_id: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                            >
                                <option value="">Semua Cabang</option>
                                {locationList.map((loc) => (
                                    <option key={loc.id} value={loc.id}>
                                        {loc.name}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={reviewRating}
                                onChange={(e) => {
                                    setReviewRating(e.target.value);
                                    applyReviewFilters({ rating: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                            >
                                <option value="">Semua Bintang</option>
                                {[5, 4, 3, 2, 1].map((r) => (
                                    <option key={r} value={r}>
                                        {r} Bintang
                                    </option>
                                ))}
                            </select>

                            <div className="flex items-center gap-2">
                                <select
                                    value={reviewVisibility}
                                    onChange={(e) => {
                                        setReviewVisibility(e.target.value);
                                        applyReviewFilters({ visibility: e.target.value });
                                    }}
                                    className="flex-1 px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                                >
                                    <option value="all">Semua Status</option>
                                    <option value="visible">Ditampilkan</option>
                                    <option value="hidden">Disembunyikan</option>
                                    <option value="featured">Sorotan (Featured)</option>
                                </select>

                                <button
                                    type="button"
                                    onClick={() => applyReviewFilters()}
                                    className="p-2 rounded-xl bg-[#2C333F] text-white hover:bg-[#1F242D]"
                                    title="Terapkan Filter"
                                >
                                    <Filter className="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        {/* Review List */}
                        {reviewItems.length === 0 ? (
                            <div className="bg-white rounded-2xl border border-[#EAE6DF] p-10 text-center space-y-2">
                                <p className="text-sm font-semibold text-[#1F242D]">
                                    Belum ada ulasan yang cocok dengan filter
                                </p>
                                <p className="text-xs text-[#6B685E]">
                                    Klik &quot;Sinkron Semua Cabang&quot; setelah API Key dan Place ID terpasang untuk menarik ulasan dari Google Maps.
                                </p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {reviewItems.map((rev) => (
                                    <div
                                        key={rev.id}
                                        className={`bg-white rounded-2xl border p-4 sm:p-5 flex flex-col justify-between gap-4 transition-all ${
                                            rev.is_visible
                                                ? 'border-[#E6E3DA]'
                                                : 'border-[#E8C5BD] bg-[#FDF9F8] opacity-80'
                                        }`}
                                    >
                                        <div className="space-y-3">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex items-center gap-3 min-w-0">
                                                    {rev.author_photo_uri ? (
                                                        <img
                                                            src={rev.author_photo_uri}
                                                            alt={rev.author_name}
                                                            className="w-10 h-10 rounded-full object-cover border border-[#EAE6DF] shrink-0"
                                                            referrerPolicy="no-referrer"
                                                        />
                                                    ) : (
                                                        <div className="w-10 h-10 rounded-full bg-[#ECEFF5] text-[#455A7C] flex items-center justify-center font-bold text-sm shrink-0">
                                                            {(rev.author_name || 'P').slice(0, 1).toUpperCase()}
                                                        </div>
                                                    )}

                                                    <div className="min-w-0">
                                                        <h4 className="text-sm font-bold text-[#1F242D] truncate">
                                                            {rev.author_name}
                                                        </h4>
                                                        <div className="flex flex-wrap items-center gap-1.5 mt-0.5">
                                                            <RatingStars rating={rev.rating} size="w-3.5 h-3.5" />
                                                            <span className="text-[11px] text-[#7C818B]">
                                                                · {rev.relative_publish_time_description || rev.published_human || 'Google Maps'}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div className="flex flex-col items-end gap-1 shrink-0">
                                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#F5F4F0] text-[#55534B] border border-[#E2DFD5]">
                                                        {rev.location_name}
                                                    </span>
                                                    {rev.is_featured && (
                                                        <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#FAF5EB] text-[#8E6930] border border-[#EADBC0]">
                                                            Sorotan Utama
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <p className="text-xs sm:text-sm text-[#35373C] leading-relaxed whitespace-pre-line">
                                                {rev.text ? rev.text : (
                                                    <span className="italic text-[#8B867A]">
                                                        (Pelanggan memberikan rating bintang tanpa komentar teks)
                                                    </span>
                                                )}
                                            </p>
                                        </div>

                                        <div className="pt-3 border-t border-[#EAE6DF] flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleVisibility(rev)}
                                                    disabled={togglingReviewId === `vis-${rev.id}`}
                                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all ${
                                                        rev.is_visible
                                                            ? 'bg-[#EEF4F0] text-[#3B6A53] border-[#D3E3D8] hover:bg-[#E1EDE5]'
                                                            : 'bg-[#FAF1EE] text-[#8F5343] border-[#EBD6CE] hover:bg-[#F5E4DE]'
                                                    }`}
                                                >
                                                    <Eye className="w-3.5 h-3.5" />
                                                    <span>{rev.is_visible ? 'Tampil di Web' : 'Disembunyikan'}</span>
                                                </button>

                                                <button
                                                    type="button"
                                                    onClick={() => handleToggleFeatured(rev)}
                                                    disabled={togglingReviewId === `feat-${rev.id}`}
                                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all ${
                                                        rev.is_featured
                                                            ? 'bg-[#FAF5EB] text-[#8E6930] border-[#EADBC0]'
                                                            : 'bg-[#F5F4F0] text-[#55534B] border-[#E2DFD5] hover:bg-[#ECEAE3]'
                                                    }`}
                                                >
                                                    <Sparkles className="w-3.5 h-3.5" />
                                                    <span>{rev.is_featured ? 'Sorotan Aktif' : 'Jadikan Sorotan'}</span>
                                                </button>
                                            </div>

                                            {rev.google_maps_uri && (
                                                <a
                                                    href={rev.google_maps_uri}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#455A7C] hover:underline"
                                                >
                                                    <span>Sumber Google</span>
                                                    <ExternalLink className="w-3 h-3" />
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* Pagination */}
                        {Array.isArray(reviews?.links) && reviews.last_page > 1 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                                <span className="text-xs text-[#6B685E]">
                                    Menampilkan {reviews.from ?? 0}–{reviews.to ?? 0} dari {reviews.total ?? 0} ulasan
                                </span>
                                <div className="flex flex-wrap items-center gap-1">
                                    {reviews.links.map((link, idx) => {
                                        const cleanLabel = String(link.label || '')
                                            .replace(/&laquo;|&raquo;/g, '')
                                            .replace('Previous', 'Sebelumnya')
                                            .replace('Next', 'Berikutnya')
                                            .trim();
                                        return (
                                            <button
                                                key={idx}
                                                type="button"
                                                disabled={!link.url}
                                                onClick={() =>
                                                    link.url &&
                                                    router.get(link.url, {}, { preserveScroll: true, preserveState: true })
                                                }
                                                className={`px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all ${
                                                    link.active
                                                        ? 'bg-[#2C333F] text-white border-[#2C333F]'
                                                        : 'bg-white text-[#2B2A26] border-[#E2DFD5] hover:bg-[#F5F4F0] disabled:opacity-40'
                                                }`}
                                            >
                                                {cleanLabel}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* ─── TAB 3: SYNC SETTINGS ─── */}
                {activeTab === 'settings' && (
                    <form
                        onSubmit={handleSaveSettings}
                        className="bg-white rounded-2xl border border-[#EAE6DF] p-5 sm:p-6 space-y-6 max-w-3xl"
                    >
                        <div className="space-y-1">
                            <h2 className="font-editorial text-xl font-medium text-[#1F242D]">
                                Konfigurasi Sinkronisasi &amp; Cache Google Places
                            </h2>
                            <p className="text-xs text-[#6B685E]">
                                Atur durasi cache harian agar pemanggilan API Google tetap hemat (100% dalam kuota gratis untuk penggunaan wajar multi-cabang).
                            </p>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div className="space-y-1.5">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Durasi Cache (Jam)
                                </label>
                                <input
                                    type="number"
                                    min={1}
                                    max={168}
                                    value={settingsForm.cache_ttl_hours}
                                    onChange={(e) =>
                                        setSettingsForm((prev) => ({
                                            ...prev,
                                            cache_ttl_hours: Number(e.target.value || 12),
                                        }))
                                    }
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-sm text-[#1F242D]"
                                />
                                <p className="text-[11px] text-[#7C818B]">Rekomendasi: 12–24 jam</p>
                            </div>

                            <div className="space-y-1.5">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Bahasa Ulasan
                                </label>
                                <select
                                    value={settingsForm.language}
                                    onChange={(e) =>
                                        setSettingsForm((prev) => ({ ...prev, language: e.target.value }))
                                    }
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-sm text-[#1F242D]"
                                >
                                    <option value="id">Indonesia (id)</option>
                                    <option value="en">English (en)</option>
                                </select>
                            </div>

                            <div className="space-y-1.5">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Minimum Bintang Default API
                                </label>
                                <select
                                    value={settingsForm.min_rating}
                                    onChange={(e) =>
                                        setSettingsForm((prev) => ({
                                            ...prev,
                                            min_rating: Number(e.target.value || 1),
                                        }))
                                    }
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-sm text-[#1F242D]"
                                >
                                    {[1, 2, 3, 4, 5].map((r) => (
                                        <option key={r} value={r}>
                                            Minimal {r} Bintang
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="rounded-xl bg-[#F7F6F2] border border-[#EAE6DF] p-4 flex items-center justify-between gap-4">
                            <div>
                                <p className="text-xs font-bold text-[#1F242D]">
                                    Aktifkan Sinkronisasi Otomatis Scheduler (Setiap Cache Kedaluwarsa)
                                </p>
                                <p className="text-[11px] text-[#6B685E] mt-0.5">
                                    Scheduler Laravel menjalankan <code className="font-mono">google-reviews:sync</code> secara berkala dan hanya menarik cabang yang melebihi batas TTL cache.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() =>
                                    setSettingsForm((prev) => ({
                                        ...prev,
                                        auto_sync_enabled: !prev.auto_sync_enabled,
                                    }))
                                }
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-all shrink-0 ${
                                    settingsForm.auto_sync_enabled
                                        ? 'bg-[#EEF4F0] text-[#3B6A53] border-[#D3E3D8]'
                                        : 'bg-white text-[#6B685E] border-[#E2DFD5]'
                                }`}
                            >
                                <Power className="w-3.5 h-3.5" />
                                <span>{settingsForm.auto_sync_enabled ? 'Aktif' : 'Nonaktif'}</span>
                            </button>
                        </div>

                        <div className="rounded-xl border border-[#EAE6DF] p-4 space-y-3 bg-[#FCFBF8]">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="text-xs font-bold text-[#1F242D]">
                                    Google Places API Key
                                </div>
                                {settings?.has_api_key && (
                                    <span className="text-[11px] font-mono px-2 py-0.5 rounded bg-[#EEF4F0] text-[#3B6A53]">
                                        {settings.api_key_masked} ({settings.api_key_source})
                                    </span>
                                )}
                            </div>

                            {settings?.api_key_source === 'env' ? (
                                <div className="flex items-start gap-2 text-xs text-[#5E646F]">
                                    <Info className="w-4 h-4 text-[#455A7C] shrink-0 mt-0.5" />
                                    <span>
                                        API Key saat ini dimuat aman dari variabel <code className="font-mono">.env</code> server (<code className="font-mono">GOOGLE_PLACES_API_KEY</code>). Nilai <code className="font-mono">.env</code> selalu diprioritaskan di atas pengaturan database.
                                    </span>
                                </div>
                            ) : (
                                <div className="space-y-2.5">
                                    <input
                                        type="password"
                                        value={settingsForm.api_key}
                                        onChange={(e) =>
                                            setSettingsForm((prev) => ({
                                                ...prev,
                                                api_key: e.target.value,
                                                clear_api_key: false,
                                            }))
                                        }
                                        placeholder="Tempel Google Places API Key baru (disimpan terenkripsi di DB)..."
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-white text-xs text-[#1F242D]"
                                    />
                                    {settings?.api_key_source === 'setting' && (
                                        <label className="inline-flex items-center gap-2 text-xs text-[#8F5343] cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={settingsForm.clear_api_key}
                                                onChange={(e) =>
                                                    setSettingsForm((prev) => ({
                                                        ...prev,
                                                        clear_api_key: e.target.checked,
                                                        api_key: e.target.checked ? '' : prev.api_key,
                                                    }))
                                                }
                                                className="rounded border-[#DBD7CC]"
                                            />
                                            <span>Hapus API Key tersimpan dari database</span>
                                        </label>
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={isSavingSettings}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-white text-xs sm:text-sm font-semibold disabled:opacity-60"
                            >
                                {isSavingSettings ? (
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                ) : (
                                    <Save className="w-4 h-4" />
                                )}
                                <span>Simpan Konfigurasi</span>
                            </button>
                        </div>
                    </form>
                )}
            </div>

            {/* ─── MODAL TAMBAH / EDIT CABANG ─── */}
            {isLocationModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#1F242D]/40 backdrop-blur-[2px]">
                    <div className="bg-white rounded-2xl border border-[#E5E1D6] shadow-xl w-full max-w-xl max-h-[90vh] overflow-y-auto">
                        <div className="px-5 py-4 border-b border-[#EAE6DF] flex items-center justify-between">
                            <div>
                                <h3 className="font-editorial text-lg font-medium text-[#1F242D]">
                                    {locationForm.id ? 'Edit Cabang Google Reviews' : 'Tambah Cabang Google Reviews'}
                                </h3>
                                <p className="text-[11px] text-[#6B685E]">
                                    Gunakan Google Place ID resmi tiap toko agar ulasan &amp; rating dapat ditarik otomatis.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsLocationModalOpen(false)}
                                className="p-1.5 rounded-lg text-[#6B685E] hover:bg-[#F5F4F0]"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <form onSubmit={handleSubmitLocation} className="p-5 space-y-4">
                            {!locationForm.id && warehouseList.length > 0 && (
                                <div className="rounded-xl bg-[#F7F6F2] border border-[#EAE6DF] p-3 space-y-1.5">
                                    <label className="block text-[11px] font-bold text-[#455A7C]">
                                        Isi cepat dari Cabang / Gudang Online (Opsional)
                                    </label>
                                    <select
                                        value={locationForm.warehouse_id}
                                        onChange={(e) => handleSelectWarehousePreset(e.target.value)}
                                        className="w-full px-3 py-2 rounded-lg border border-[#E2DFD5] bg-white text-xs text-[#2B2A26]"
                                    >
                                        <option value="">-- Pilih gudang/cabang untuk auto-isi nama &amp; kota --</option>
                                        {warehouseList.map((wh) => (
                                            <option key={wh.id} value={wh.id}>
                                                {wh.name} {wh.city ? `(${wh.city})` : ''}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Nama Cabang <span className="text-[#9A3F30]">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        value={locationForm.name}
                                        onChange={(e) =>
                                            setLocationForm((prev) => ({ ...prev, name: e.target.value }))
                                        }
                                        placeholder="cth: Syihab Store Banjarmasin"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                    {locationErrors.name && (
                                        <p className="text-[11px] text-[#9A3F30]">{locationErrors.name}</p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Kota
                                    </label>
                                    <input
                                        type="text"
                                        value={locationForm.city}
                                        onChange={(e) =>
                                            setLocationForm((prev) => ({ ...prev, city: e.target.value }))
                                        }
                                        placeholder="cth: Banjarmasin"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1">
                                <div className="flex items-center justify-between">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Google Place ID <span className="text-[#9A3F30]">*</span>
                                    </label>
                                    <a
                                        href="https://developers.google.com/maps/documentation/places/web-service/place-id"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#455A7C] hover:underline"
                                    >
                                        <span>Cari Place ID Google</span>
                                        <ExternalLink className="w-3 h-3" />
                                    </a>
                                </div>
                                <input
                                    type="text"
                                    required
                                    value={locationForm.place_id}
                                    onChange={(e) =>
                                        setLocationForm((prev) => ({ ...prev, place_id: e.target.value }))
                                    }
                                    placeholder="cth: ChIJN1t_tDeuEmsRUsoyG83frY4"
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] font-mono text-xs text-[#1F242D]"
                                />
                                {locationErrors.place_id && (
                                    <p className="text-[11px] text-[#9A3F30]">{locationErrors.place_id}</p>
                                )}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Unit Bisnis (Toko)
                                    </label>
                                    <select
                                        value={locationForm.business_unit_id}
                                        onChange={(e) =>
                                            setLocationForm((prev) => ({
                                                ...prev,
                                                business_unit_id: e.target.value,
                                            }))
                                        }
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        <option value="">Umum / Semua Unit Bisnis</option>
                                        {buOptions.map((bu) => (
                                            <option key={bu.id} value={bu.id}>
                                                {bu.mobile_display_name || bu.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Urutan Tampil
                                    </label>
                                    <input
                                        type="number"
                                        min={0}
                                        max={9999}
                                        value={locationForm.sort_order}
                                        onChange={(e) =>
                                            setLocationForm((prev) => ({
                                                ...prev,
                                                sort_order: Number(e.target.value || 0),
                                            }))
                                        }
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    URL Tulis Ulasan Google (Opsional — terisi otomatis dari Place ID bila kosong)
                                </label>
                                <input
                                    type="url"
                                    value={locationForm.write_review_uri}
                                    onChange={(e) =>
                                        setLocationForm((prev) => ({ ...prev, write_review_uri: e.target.value }))
                                    }
                                    placeholder="https://search.google.com/local/writereview?placeid=..."
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                />
                            </div>

                            <div className="flex flex-wrap items-center gap-5 pt-1">
                                <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#2B2A26] cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={locationForm.is_active}
                                        onChange={(e) =>
                                            setLocationForm((prev) => ({ ...prev, is_active: e.target.checked }))
                                        }
                                        className="rounded border-[#DBD7CC]"
                                    />
                                    <span>Aktif tampilkan di API publik</span>
                                </label>

                                {!locationForm.id && settings?.has_api_key && (
                                    <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#3B6A53] cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={locationForm.sync_now}
                                            onChange={(e) =>
                                                setLocationForm((prev) => ({ ...prev, sync_now: e.target.checked }))
                                            }
                                            className="rounded border-[#D3E3D8]"
                                        />
                                        <span>Langsung tarik ulasan setelah disimpan</span>
                                    </label>
                                )}
                            </div>

                            <div className="pt-3 border-t border-[#EAE6DF] flex items-center justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsLocationModalOpen(false)}
                                    className="px-4 py-2 rounded-xl border border-[#E2DFD5] text-xs font-semibold text-[#5E646F] hover:bg-[#F5F4F0]"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSavingLocation}
                                    className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-white text-xs font-semibold disabled:opacity-60"
                                >
                                    {isSavingLocation && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    <span>{locationForm.id ? 'Simpan Perubahan' : 'Tambahkan Cabang'}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </EcommerceLayout>
    );
}
