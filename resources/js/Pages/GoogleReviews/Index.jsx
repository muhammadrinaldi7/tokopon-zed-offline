import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import { compressImageFile, formatFileSize } from '@/Utils/compressImageFile';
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
    Image as ImageIcon,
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
    Tag,
    Trash2,
    Upload,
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

function createEmptyManualReviewForm() {
    return {
        id: null,
        author_name: '',
        rating: 5,
        source: 'whatsapp',
        product_name: '',
        business_unit_id: '',
        google_review_location_id: '',
        published_at: new Date().toISOString().slice(0, 10),
        text: '',
        is_visible: true,
        is_featured: false,
        existing_avatar: null,
        remove_avatar: false,
        avatar_file: null,
        existing_photos: [],
        photo_files: [],
    };
}

export default function GoogleReviewsIndex({
    locations = [],
    reviews = { data: [] },
    summary = {},
    settings = {},
    warehouses = [],
    businessUnitsList = [],
    sourceOptions = {},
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
    const [reviewSource, setReviewSource] = useState(filters?.source || 'all');
    const [reviewSearch, setReviewSearch] = useState(filters?.search || '');

    // Manual Review Modal
    const [isManualModalOpen, setIsManualModalOpen] = useState(false);
    const [manualForm, setManualForm] = useState(() => createEmptyManualReviewForm());
    const [manualErrors, setManualErrors] = useState({});
    const [isSavingManual, setIsSavingManual] = useState(false);
    const [deletingReviewId, setDeletingReviewId] = useState(null);
    const [lightboxUrl, setLightboxUrl] = useState(null);

    // Bulk Screenshot Upload Modal
    const [isBulkSsModalOpen, setIsBulkSsModalOpen] = useState(false);
    const [bulkSsFiles, setBulkSsFiles] = useState([]); // Array<{ id, file, previewUrl, originalSize }>
    const bulkSsFilesRef = useRef([]);
    const [bulkSsForm, setBulkSsForm] = useState({
        source: 'google_screenshot',
        google_review_location_id: '',
        business_unit_id: '',
        rating: 5,
        author_label: '',
        caption: '',
        is_visible: true,
        is_featured: false,
    });
    const [bulkSsErrors, setBulkSsErrors] = useState({});
    const [bulkSsErrorList, setBulkSsErrorList] = useState([]);
    const [bulkSsProgress, setBulkSsProgress] = useState({
        phase: 'idle',
        current: 0,
        total: 0,
        label: '',
    });
    const [isUploadingBulkSs, setIsUploadingBulkSs] = useState(false);
    const [isDraggingBulkSs, setIsDraggingBulkSs] = useState(false);

    useEffect(() => {
        bulkSsFilesRef.current = bulkSsFiles;
    }, [bulkSsFiles]);

    useEffect(() => {
        return () => {
            bulkSsFilesRef.current.forEach((item) => {
                if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
            });
        };
    }, []);

    const clearBulkSsFiles = () => {
        bulkSsFilesRef.current.forEach((item) => {
            if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
        });
        setBulkSsFiles([]);
    };

    const closeBulkScreenshotModal = () => {
        if (isUploadingBulkSs) return;
        clearBulkSsFiles();
        setBulkSsErrors({});
        setBulkSsErrorList([]);
        setBulkSsProgress({ phase: 'idle', current: 0, total: 0, label: '' });
        setIsBulkSsModalOpen(false);
    };

    const openBulkScreenshotModal = () => {
        clearBulkSsFiles();
        setBulkSsErrors({});
        setBulkSsErrorList([]);
        setBulkSsProgress({ phase: 'idle', current: 0, total: 0, label: '' });
        setBulkSsForm({
            source: 'google_screenshot',
            google_review_location_id: '',
            business_unit_id: '',
            rating: 5,
            author_label: '',
            caption: '',
            is_visible: true,
            is_featured: false,
        });
        setIsBulkSsModalOpen(true);
    };

    const handleAddBulkScreenshots = (fileList) => {
        const incoming = Array.from(fileList || []).filter((f) => {
            if (!f) return false;
            if (f.type?.startsWith('image/')) return true;
            return /\.(jpe?g|png|webp|heic|heif)$/i.test(f.name || '');
        });
        if (incoming.length === 0) return;

        setBulkSsErrors({});
        setBulkSsErrorList([]);
        setBulkSsFiles((prev) => {
            const remainingSlots = Math.max(0, 20 - prev.length);
            const accepted = incoming.slice(0, remainingSlots).map((file, idx) => ({
                id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}-${idx}`,
                file,
                previewUrl: URL.createObjectURL(file),
                originalSize: file.size || 0,
            }));
            return [...prev, ...accepted];
        });
    };

    const removeBulkScreenshot = (itemId) => {
        if (isUploadingBulkSs) return;
        setBulkSsFiles((prev) => {
            const target = prev.find((it) => it.id === itemId);
            if (target?.previewUrl) URL.revokeObjectURL(target.previewUrl);
            return prev.filter((it) => it.id !== itemId);
        });
    };

    const extractUploadErrorMessages = (err) => {
        const status = err?.response?.status;
        if (status === 413) {
            return ['Ukuran file melebihi batas upload server (HTTP 413).'];
        }
        const valErrors = err?.response?.data?.errors;
        if (valErrors && typeof valErrors === 'object') {
            const msgs = Object.values(valErrors)
                .flat()
                .filter(Boolean);
            if (msgs.length > 0) return [...new Set(msgs)];
        }
        const fallback = err?.response?.data?.message || err?.message || 'Gagal mengunggah batch screenshot.';
        return [fallback];
    };

    const handleSubmitBulkScreenshots = async (e) => {
        e.preventDefault();
        if (isUploadingBulkSs) return;
        if (bulkSsFiles.length === 0) {
            setBulkSsErrors({ screenshots: 'Pilih minimal 1 gambar screenshot terlebih dahulu.' });
            return;
        }

        setIsUploadingBulkSs(true);
        setBulkSsErrors({});
        setBulkSsErrorList([]);

        const totalCount = bulkSsFiles.length;
        const compressedQueue = [];
        const failedErrors = [];
        let totalOriginalBytes = 0;
        let totalCompressedBytes = 0;

        // Tahap 1: Kompres semua gambar di sisi browser (Windows, macOS, Android, iOS)
        for (let i = 0; i < bulkSsFiles.length; i++) {
            const item = bulkSsFiles[i];
            setBulkSsProgress({
                phase: 'compressing',
                current: i + 1,
                total: totalCount,
                label: `Mengompres gambar ${i + 1} / ${totalCount}...`,
            });

            try {
                const res = await compressImageFile(item.file, {
                    maxWidth: 1600,
                    maxHeight: 1600,
                    quality: 0.82,
                    jpegQuality: 0.84,
                    preserveTransparency: false,
                });
                totalOriginalBytes += res.originalBytes;
                totalCompressedBytes += res.compressedBytes;
                compressedQueue.push({ item, file: res.file });
            } catch (err) {
                failedErrors.push(err?.message || `Gagal memproses ${item.file?.name || 'gambar'}.`);
            }
        }

        // Tahap 2: Upload bertahap (3 gambar per batch) agar ringan & bebas HTTP 413 / timeout
        const BATCH_SIZE = 3;
        const succeededIds = new Set();
        let totalUploaded = 0;
        const totalBatches = Math.max(1, Math.ceil(compressedQueue.length / BATCH_SIZE));

        for (let b = 0; b < compressedQueue.length; b += BATCH_SIZE) {
            const batch = compressedQueue.slice(b, b + BATCH_SIZE);
            const batchIndex = Math.floor(b / BATCH_SIZE) + 1;

            setBulkSsProgress({
                phase: 'uploading',
                current: Math.min(compressedQueue.length, b + batch.length),
                total: compressedQueue.length,
                label: `Mengunggah batch ${batchIndex} / ${totalBatches} (${Math.min(compressedQueue.length, b + batch.length)} / ${compressedQueue.length} gambar)...`,
            });

            const formData = new FormData();
            batch.forEach((entry) => {
                formData.append('screenshots[]', entry.file, entry.file.name);
            });
            formData.append('source', bulkSsForm.source || 'google_screenshot');
            if (bulkSsForm.google_review_location_id) {
                formData.append('google_review_location_id', bulkSsForm.google_review_location_id);
            }
            if (bulkSsForm.business_unit_id) {
                formData.append('business_unit_id', bulkSsForm.business_unit_id);
            }
            formData.append('rating', String(bulkSsForm.rating || 5));
            if (bulkSsForm.author_label) {
                formData.append('author_label', bulkSsForm.author_label);
            }
            if (bulkSsForm.caption) {
                formData.append('caption', bulkSsForm.caption);
            }
            formData.append('is_visible', bulkSsForm.is_visible ? '1' : '0');
            formData.append('is_featured', bulkSsForm.is_featured ? '1' : '0');

            try {
                const res = await axios.post(
                    '/crm/google-reviews/reviews/bulk-screenshots',
                    formData,
                    {
                        headers: {
                            Accept: 'application/json',
                        },
                    }
                );
                if (res.data?.success) {
                    totalUploaded += Number(res.data?.created_count || batch.length);
                    batch.forEach((entry) => succeededIds.add(entry.item.id));
                } else {
                    failedErrors.push(res.data?.message || `Batch ${batchIndex} gagal disimpan.`);
                }
            } catch (err) {
                const errs = extractUploadErrorMessages(err);
                errs.forEach((m) => failedErrors.push(`Batch ${batchIndex}: ${m}`));
            }
        }

        setIsUploadingBulkSs(false);
        setBulkSsProgress({ phase: 'idle', current: 0, total: 0, label: '' });

        // Hapus file yang sudah berhasil diunggah dari daftar
        if (succeededIds.size > 0) {
            setBulkSsFiles((prev) => {
                prev.forEach((it) => {
                    if (succeededIds.has(it.id) && it.previewUrl) {
                        URL.revokeObjectURL(it.previewUrl);
                    }
                });
                return prev.filter((it) => !succeededIds.has(it.id));
            });
        }

        const compressionNote =
            totalOriginalBytes > 0 && totalCompressedBytes > 0 && totalCompressedBytes < totalOriginalBytes
                ? ` (${formatFileSize(totalOriginalBytes)} → ${formatFileSize(totalCompressedBytes)})`
                : '';

        if (failedErrors.length === 0 && totalUploaded > 0) {
            setIsBulkSsModalOpen(false);
            setActiveTab('reviews');
            showToast(`${totalUploaded} screenshot ulasan berhasil diunggah${compressionNote}.`, 'success');
            router.reload({ preserveScroll: true });
        } else {
            setBulkSsErrorList(failedErrors);
            if (totalUploaded > 0) {
                showToast(
                    `${totalUploaded} gambar berhasil diunggah${compressionNote}, namun ${failedErrors.length} kendala ditemukan.`,
                    'error'
                );
                router.reload({ preserveScroll: true });
            }
        }
    };

    const manualSourceEntries = useMemo(() => {
        const defaults = {
            google_screenshot: 'Screenshot Google Review',
            manual: 'Testimoni Pelanggan',
            whatsapp: 'Testimoni WhatsApp',
            instagram: 'Testimoni Instagram',
            tiktok: 'Testimoni TikTok',
            tokopedia: 'Ulasan Tokopedia',
            shopee: 'Ulasan Shopee',
            store_visit: 'Foto Serah Terima Toko',
        };
        const merged = Object.keys(sourceOptions || {}).length > 0 ? sourceOptions : defaults;
        return Object.entries(merged).filter(([k]) => k !== 'google');
    }, [sourceOptions]);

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
            source: reviewSource,
            search: reviewSearch,
            ...overrides,
        };

        const query = {};
        Object.entries(next).forEach(([k, v]) => {
            if (
                v !== '' &&
                v !== null &&
                v !== undefined &&
                !(k === 'visibility' && v === 'all') &&
                !(k === 'source' && v === 'all')
            ) {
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

    const openCreateManualReviewModal = () => {
        setManualErrors({});
        setManualForm(createEmptyManualReviewForm());
        setIsManualModalOpen(true);
    };

    const openEditManualReviewModal = (rev) => {
        setManualErrors({});
        setManualForm({
            id: rev.id,
            author_name: rev.author_name || '',
            rating: Number(rev.rating || 5),
            source: rev.source && rev.source !== 'google' ? rev.source : 'manual',
            product_name: rev.product_name || '',
            business_unit_id: rev.business_unit_id ? String(rev.business_unit_id) : '',
            google_review_location_id: rev.google_review_location_id ? String(rev.google_review_location_id) : '',
            published_at: rev.published_date || new Date().toISOString().slice(0, 10),
            text: rev.text || '',
            is_visible: Boolean(rev.is_visible),
            is_featured: Boolean(rev.is_featured),
            existing_avatar: rev.author_photo_uri || null,
            remove_avatar: false,
            avatar_file: null,
            existing_photos: Array.isArray(rev.photos) ? [...rev.photos] : [],
            photo_files: [],
        });
        setIsManualModalOpen(true);
    };

    const handleAddManualPhotos = (fileList) => {
        const incoming = Array.from(fileList || []).filter((f) => f && f.type?.startsWith('image/'));
        if (incoming.length === 0) return;

        setManualForm((prev) => {
            const remaining = Math.max(0, 4 - prev.existing_photos.length - prev.photo_files.length);
            if (remaining === 0) {
                showToast('Maksimal 4 foto testimoni per review.', 'error');
                return prev;
            }
            return {
                ...prev,
                photo_files: [...prev.photo_files, ...incoming.slice(0, remaining)],
            };
        });
    };

    const handleSubmitManualReview = (e) => {
        e.preventDefault();
        if (isSavingManual) return;

        setIsSavingManual(true);
        setManualErrors({});

        const formData = new FormData();
        formData.append('author_name', manualForm.author_name || '');
        formData.append('rating', String(manualForm.rating || 5));
        formData.append('source', manualForm.source || 'whatsapp');
        formData.append('product_name', manualForm.product_name || '');
        if (manualForm.business_unit_id) {
            formData.append('business_unit_id', manualForm.business_unit_id);
        }
        if (manualForm.google_review_location_id) {
            formData.append('google_review_location_id', manualForm.google_review_location_id);
        }
        if (manualForm.published_at) {
            formData.append('published_at', manualForm.published_at);
        }
        formData.append('text', manualForm.text || '');
        formData.append('is_visible', manualForm.is_visible ? '1' : '0');
        formData.append('is_featured', manualForm.is_featured ? '1' : '0');

        if (manualForm.avatar_file) {
            formData.append('avatar_file', manualForm.avatar_file);
        }
        if (manualForm.id && manualForm.remove_avatar) {
            formData.append('remove_avatar', '1');
        }
        if (manualForm.id) {
            manualForm.existing_photos.forEach((url, idx) => {
                formData.append(`existing_photos[${idx}]`, url);
            });
        }
        manualForm.photo_files.forEach((file, idx) => {
            formData.append(`photo_files[${idx}]`, file);
        });

        const url = manualForm.id
            ? `/crm/google-reviews/reviews/${manualForm.id}`
            : '/crm/google-reviews/reviews';

        router.post(url, formData, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setIsSavingManual(false);
                setIsManualModalOpen(false);
                setActiveTab('reviews');
            },
            onError: (errors) => {
                setManualErrors(errors || {});
                setIsSavingManual(false);
            },
        });
    };

    const handleDeleteManualReview = (rev) => {
        if (deletingReviewId) return;
        if (
            typeof window !== 'undefined' &&
            !window.confirm(`Hapus testimoni manual dari "${rev.author_name}"?`)
        ) {
            return;
        }
        setDeletingReviewId(rev.id);
        router.delete(`/crm/google-reviews/reviews/${rev.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingReviewId(null),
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
                                onClick={openBulkScreenshotModal}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#455A7C] hover:bg-[#374864] text-white font-semibold text-xs sm:text-sm shadow-xs transition-all"
                            >
                                <Upload className="w-4 h-4" />
                                <span>Upload Screenshot Massal</span>
                            </button>

                            <button
                                type="button"
                                onClick={openCreateManualReviewModal}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#8E6930] hover:bg-[#775726] text-white font-semibold text-xs sm:text-sm shadow-xs transition-all"
                            >
                                <Plus className="w-4 h-4" />
                                <span>Tambah Review Manual</span>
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
                            {summary?.manual_reviews_count ?? 0} testimoni manual · sisanya sync Google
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
                        {/* Filter Bar + Add Manual Button */}
                        <div className="bg-white rounded-2xl border border-[#EAE6DF] p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <div className="relative lg:col-span-2">
                                <Search className="w-4 h-4 text-[#8B867A] absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={reviewSearch}
                                    onChange={(e) => setReviewSearch(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') applyReviewFilters();
                                    }}
                                    placeholder="Cari nama reviewer, produk, atau isi ulasan..."
                                    className="w-full pl-9 pr-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                                />
                            </div>

                            <select
                                value={reviewSource}
                                onChange={(e) => {
                                    setReviewSource(e.target.value);
                                    applyReviewFilters({ source: e.target.value });
                                }}
                                className="px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                            >
                                <option value="all">Semua Sumber</option>
                                <option value="google">Google Maps (Sync)</option>
                                <option value="manual">Manual Marketing</option>
                                {manualSourceEntries.map(([val, label]) => (
                                    <option key={val} value={val}>
                                        {label}
                                    </option>
                                ))}
                            </select>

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
                                    className="flex-1 min-w-0 px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#2B2A26] focus:outline-none focus:border-[#455A7C]"
                                >
                                    <option value="all">Semua Status</option>
                                    <option value="visible">Ditampilkan</option>
                                    <option value="hidden">Disembunyikan</option>
                                    <option value="featured">Sorotan (Featured)</option>
                                </select>

                                <button
                                    type="button"
                                    onClick={() => applyReviewFilters()}
                                    className="p-2 rounded-xl bg-[#2C333F] text-white hover:bg-[#1F242D] shrink-0"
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
                                                    <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                                        rev.is_manual
                                                            ? 'bg-[#EEF2FA] text-[#354E78] border-[#CFD9EE]'
                                                            : 'bg-[#F5F4F0] text-[#55534B] border-[#E2DFD5]'
                                                    }`}>
                                                        {rev.source_label || 'Google Maps'}
                                                    </span>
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

                                            {rev.product_name && (
                                                <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#F7F6F2] border border-[#E5E0D5] text-[11px] font-semibold text-[#35373C]">
                                                    <Tag className="w-3 h-3 text-[#8E6930]" />
                                                    <span>{rev.product_name}</span>
                                                </div>
                                            )}

                                            <p className="text-xs sm:text-sm text-[#35373C] leading-relaxed whitespace-pre-line">
                                                {rev.text ? rev.text : (
                                                    <span className="italic text-[#8B867A]">
                                                        (Pelanggan memberikan rating bintang tanpa komentar teks)
                                                    </span>
                                                )}
                                            </p>

                                            {Array.isArray(rev.photos) && rev.photos.length > 0 && (
                                                <div className="flex flex-wrap gap-2 pt-1">
                                                    {rev.photos.map((photoUrl, pIdx) => (
                                                        <button
                                                            key={`${rev.id}-photo-${pIdx}`}
                                                            type="button"
                                                            onClick={() => setLightboxUrl(photoUrl)}
                                                            className="w-16 h-16 sm:w-20 sm:h-20 rounded-xl overflow-hidden border border-[#E6E3DA] hover:border-[#455A7C] transition-all shrink-0"
                                                        >
                                                            <img
                                                                src={photoUrl}
                                                                alt={`Foto testimoni ${rev.author_name} ${pIdx + 1}`}
                                                                className="w-full h-full object-cover"
                                                            />
                                                        </button>
                                                    ))}
                                                </div>
                                            )}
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

                                            <div className="flex items-center gap-1.5">
                                                {rev.is_manual ? (
                                                    <>
                                                        <button
                                                            type="button"
                                                            onClick={() => openEditManualReviewModal(rev)}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#E2DFD5] text-xs font-semibold text-[#35373C] hover:bg-[#F5F4F0]"
                                                        >
                                                            <Edit3 className="w-3.5 h-3.5" />
                                                            <span>Edit</span>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteManualReview(rev)}
                                                            disabled={deletingReviewId === rev.id}
                                                            className="inline-flex items-center justify-center p-1.5 rounded-lg text-[#9A3F30] hover:bg-[#FDF4F2] border border-transparent hover:border-[#E8C5BD] disabled:opacity-50"
                                                            title="Hapus Testimoni Manual"
                                                        >
                                                            <Trash2 className="w-3.5 h-3.5" />
                                                        </button>
                                                    </>
                                                ) : (
                                                    rev.google_maps_uri && (
                                                        <a
                                                            href={rev.google_maps_uri}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="inline-flex items-center gap-1 text-[11px] font-semibold text-[#455A7C] hover:underline"
                                                        >
                                                            <span>Sumber Google</span>
                                                            <ExternalLink className="w-3 h-3" />
                                                        </a>
                                                    )
                                                )}
                                            </div>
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

            {/* ─── MODAL: TAMBAH / EDIT REVIEW TESTIMONI MANUAL ─── */}
            {isManualModalOpen && (
                <div className="fixed inset-0 z-50 bg-[#1F242D]/50 backdrop-blur-[2px] overflow-y-auto p-4 flex items-start sm:items-center justify-center">
                    <div className="bg-white w-full max-w-xl my-auto max-h-[90vh] flex flex-col rounded-2xl border border-[#E6E3DA] shadow-2xl overflow-hidden">
                        <div className="px-5 py-4 border-b border-[#EAE6DF] bg-[#FCFBF8] flex items-center justify-between gap-3 shrink-0">
                            <div>
                                <h3 className="text-sm font-bold text-[#1F242D]">
                                    {manualForm.id ? 'Edit Review Testimoni Manual' : 'Tambah Review Testimoni Manual'}
                                </h3>
                                <p className="text-[11px] text-[#6B685E] mt-0.5">
                                    Foto otomatis dikompres WebP &amp; langsung tampil di API publik.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsManualModalOpen(false)}
                                className="p-1.5 rounded-lg text-[#6B685E] hover:bg-[#F0EFEA]"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <form onSubmit={handleSubmitManualReview} className="overflow-y-auto p-5 space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Nama Pelanggan <span className="text-[#9A3F30]">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        maxLength={150}
                                        value={manualForm.author_name}
                                        onChange={(e) => setManualForm((prev) => ({ ...prev, author_name: e.target.value }))}
                                        placeholder="cth: Rizky Pratama"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                    {manualErrors.author_name && (
                                        <p className="text-[11px] text-[#9A3F30]">{manualErrors.author_name}</p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Sumber Testimoni <span className="text-[#9A3F30]">*</span>
                                    </label>
                                    <select
                                        value={manualForm.source}
                                        onChange={(e) => setManualForm((prev) => ({ ...prev, source: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        {manualSourceEntries.map(([val, label]) => (
                                            <option key={val} value={val}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    {manualErrors.source && (
                                        <p className="text-[11px] text-[#9A3F30]">{manualErrors.source}</p>
                                    )}
                                </div>
                            </div>

                            {/* Rating Bintang */}
                            <div className="space-y-1">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Rating Bintang <span className="text-[#9A3F30]">*</span>
                                </label>
                                <div className="flex items-center gap-1.5">
                                    {[1, 2, 3, 4, 5].map((star) => (
                                        <button
                                            key={star}
                                            type="button"
                                            onClick={() => setManualForm((prev) => ({ ...prev, rating: star }))}
                                            className="p-1 rounded-lg hover:bg-[#FAF5EB] transition-colors"
                                            aria-label={`${star} Bintang`}
                                        >
                                            <StarSvg filled={star <= manualForm.rating} className="w-6 h-6" />
                                        </button>
                                    ))}
                                    <span className="ml-2 text-xs font-bold text-[#8E6930]">
                                        {manualForm.rating} / 5
                                    </span>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Produk Dibeli (Opsional)
                                    </label>
                                    <input
                                        type="text"
                                        maxLength={180}
                                        value={manualForm.product_name}
                                        onChange={(e) => setManualForm((prev) => ({ ...prev, product_name: e.target.value }))}
                                        placeholder="cth: iPhone 15 Pro Max 256GB"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Tanggal Ulasan
                                    </label>
                                    <input
                                        type="date"
                                        value={manualForm.published_at}
                                        onChange={(e) => setManualForm((prev) => ({ ...prev, published_at: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Unit Bisnis (Opsional)
                                    </label>
                                    <select
                                        value={manualForm.business_unit_id}
                                        onChange={(e) => setManualForm((prev) => ({ ...prev, business_unit_id: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        <option value="">Umum / Semua Toko</option>
                                        {buOptions.map((bu) => (
                                            <option key={bu.id} value={bu.id}>
                                                {bu.mobile_display_name || bu.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="space-y-1">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Cabang (Opsional)
                                    </label>
                                    <select
                                        value={manualForm.google_review_location_id}
                                        onChange={(e) =>
                                            setManualForm((prev) => ({ ...prev, google_review_location_id: e.target.value }))
                                        }
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        <option value="">Tidak spesifik / Online</option>
                                        {locationList.map((loc) => (
                                            <option key={loc.id} value={loc.id}>
                                                {loc.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="space-y-1">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Isi Testimoni{' '}
                                    {manualForm.existing_photos.length + manualForm.photo_files.length === 0 ? (
                                        <span className="text-[#9A3F30]">*</span>
                                    ) : (
                                        <span className="text-[11px] font-normal text-[#7C818B]">(Opsional jika ada foto/screenshot)</span>
                                    )}
                                </label>
                                <textarea
                                    required={manualForm.existing_photos.length + manualForm.photo_files.length === 0}
                                    rows={4}
                                    maxLength={2000}
                                    value={manualForm.text}
                                    onChange={(e) => setManualForm((prev) => ({ ...prev, text: e.target.value }))}
                                    placeholder="Tulis kutipan testimoni pelanggan..."
                                    className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D] leading-relaxed"
                                />
                                {manualErrors.text && (
                                    <p className="text-[11px] text-[#9A3F30]">{manualErrors.text}</p>
                                )}
                            </div>

                            {/* Upload Foto Testimoni (Maks 4) */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <label className="block text-xs font-bold text-[#2B2A26]">
                                        Foto Testimoni (Maks. 4 gambar)
                                    </label>
                                    <span className="text-[11px] text-[#7C818B]">
                                        {manualForm.existing_photos.length + manualForm.photo_files.length} / 4 foto
                                    </span>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    {manualForm.existing_photos.map((url, idx) => (
                                        <div key={`ex-${idx}`} className="relative w-20 h-20 rounded-xl overflow-hidden border border-[#E2DFD5]">
                                            <img src={url} alt="" className="w-full h-full object-cover" />
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setManualForm((prev) => ({
                                                        ...prev,
                                                        existing_photos: prev.existing_photos.filter((_, i) => i !== idx),
                                                    }))
                                                }
                                                className="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-sm"
                                            >
                                                <X className="w-3 h-3" />
                                            </button>
                                        </div>
                                    ))}

                                    {manualForm.photo_files.map((file, idx) => (
                                        <div key={`new-${idx}`} className="relative w-20 h-20 rounded-xl overflow-hidden border border-indigo-300">
                                            <img
                                                src={URL.createObjectURL(file)}
                                                alt=""
                                                className="w-full h-full object-cover"
                                            />
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setManualForm((prev) => ({
                                                        ...prev,
                                                        photo_files: prev.photo_files.filter((_, i) => i !== idx),
                                                    }))
                                                }
                                                className="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-sm"
                                            >
                                                <X className="w-3 h-3" />
                                            </button>
                                        </div>
                                    ))}

                                    {manualForm.existing_photos.length + manualForm.photo_files.length < 4 && (
                                        <label className="w-20 h-20 rounded-xl border-2 border-dashed border-[#D5CFC3] hover:border-[#455A7C] bg-[#FCFBF8] flex flex-col items-center justify-center gap-1 cursor-pointer text-[#6B685E] hover:text-[#2C333F] transition-colors">
                                            <Upload className="w-4 h-4" />
                                            <span className="text-[10px] font-semibold">Upload</span>
                                            <input
                                                type="file"
                                                multiple
                                                accept="image/jpeg,image/png,image/webp"
                                                className="hidden"
                                                onChange={(e) => {
                                                    handleAddManualPhotos(e.target.files);
                                                    e.target.value = '';
                                                }}
                                            />
                                        </label>
                                    )}
                                </div>
                                {manualErrors.photo_files && (
                                    <p className="text-[11px] text-[#9A3F30]">{manualErrors.photo_files}</p>
                                )}
                            </div>

                            {/* Avatar Opsional */}
                            <div className="space-y-1.5">
                                <label className="block text-xs font-bold text-[#2B2A26]">
                                    Foto Profil / Avatar Pelanggan (Opsional)
                                </label>
                                <div className="flex items-center gap-3">
                                    {(manualForm.avatar_file || (manualForm.existing_avatar && !manualForm.remove_avatar)) ? (
                                        <img
                                            src={
                                                manualForm.avatar_file
                                                    ? URL.createObjectURL(manualForm.avatar_file)
                                                    : manualForm.existing_avatar
                                            }
                                            alt=""
                                            className="w-10 h-10 rounded-full object-cover border border-[#E2DFD5]"
                                        />
                                    ) : (
                                        <div className="w-10 h-10 rounded-full bg-[#ECEFF5] text-[#455A7C] flex items-center justify-center font-bold text-sm">
                                            {(manualForm.author_name || 'P').slice(0, 1).toUpperCase()}
                                        </div>
                                    )}

                                    <label className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#E2DFD5] bg-[#FCFBF8] hover:bg-[#F5F4F0] text-xs font-semibold text-[#35373C] cursor-pointer">
                                        <ImageIcon className="w-3.5 h-3.5" />
                                        <span>Pilih Avatar</span>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="hidden"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];
                                                if (f) {
                                                    setManualForm((prev) => ({
                                                        ...prev,
                                                        avatar_file: f,
                                                        remove_avatar: false,
                                                    }));
                                                }
                                                e.target.value = '';
                                            }}
                                        />
                                    </label>

                                    {(manualForm.avatar_file || (manualForm.existing_avatar && !manualForm.remove_avatar)) && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setManualForm((prev) => ({
                                                    ...prev,
                                                    avatar_file: null,
                                                    remove_avatar: true,
                                                }))
                                            }
                                            className="text-xs font-semibold text-[#9A3F30] hover:underline"
                                        >
                                            Hapus
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-5 pt-1">
                                <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#2B2A26] cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={manualForm.is_visible}
                                        onChange={(e) =>
                                            setManualForm((prev) => ({ ...prev, is_visible: e.target.checked }))
                                        }
                                        className="rounded border-[#DBD7CC]"
                                    />
                                    <span>Tampilkan di Web / API Publik</span>
                                </label>

                                <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#8E6930] cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={manualForm.is_featured}
                                        onChange={(e) =>
                                            setManualForm((prev) => ({ ...prev, is_featured: e.target.checked }))
                                        }
                                        className="rounded border-[#EADBC0]"
                                    />
                                    <span>Jadikan Sorotan (Tampil Paling Atas)</span>
                                </label>
                            </div>

                            <div className="pt-3 border-t border-[#EAE6DF] flex items-center justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsManualModalOpen(false)}
                                    className="px-4 py-2 rounded-xl border border-[#E2DFD5] text-xs font-semibold text-[#5E646F] hover:bg-[#F5F4F0]"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={isSavingManual}
                                    className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#2C333F] hover:bg-[#1F242D] text-white text-xs font-semibold disabled:opacity-60"
                                >
                                    {isSavingManual && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    <span>{manualForm.id ? 'Simpan Perubahan' : 'Simpan Testimoni'}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* ─── MODAL: UPLOAD SCREENSHOT REVIEW MASSAL ─── */}
            {isBulkSsModalOpen && (
                <div className="fixed inset-0 z-50 bg-[#1F242D]/50 backdrop-blur-[2px] overflow-y-auto p-4 flex items-start sm:items-center justify-center">
                    <form
                        onSubmit={handleSubmitBulkScreenshots}
                        className="bg-white w-full max-w-2xl my-auto max-h-[90vh] flex flex-col rounded-2xl border border-[#E6E3DA] shadow-2xl overflow-hidden"
                    >
                        <div className="px-5 py-4 border-b border-[#EAE6DF] bg-[#FCFBF8] flex items-center justify-between gap-3 shrink-0">
                            <div>
                                <h3 className="text-sm font-bold text-[#1F242D]">
                                    Upload Screenshot Ulasan Massal
                                </h3>
                                <p className="text-[11px] text-[#6B685E]">
                                    Unggah hingga 20 screenshot sekaligus (1 gambar = 1 kartu testimoni). Tidak perlu isi nama/teks satu per satu.
                                </p>
                            </div>
                            <button
                                type="button"
                                disabled={isUploadingBulkSs}
                                onClick={closeBulkScreenshotModal}
                                className="p-1.5 rounded-lg text-[#6B685E] hover:bg-[#F0EFEA] disabled:opacity-40"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 overflow-y-auto flex-1 space-y-4">
                            {/* Multi-file Dropzone */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <label className="text-xs font-bold text-[#2B2A26]">
                                        Pilih Gambar Screenshot <span className="text-[#9A3F30]">*</span>
                                    </label>
                                    <span className="text-[11px] font-semibold text-[#5E646F]">
                                        {bulkSsFiles.length} / 20 gambar
                                        {bulkSsFiles.length > 0 && (
                                            <span className="text-[#7C818B] font-normal">
                                                {' '}
                                                (Total asli:{' '}
                                                {formatFileSize(
                                                    bulkSsFiles.reduce((sum, it) => sum + (it.originalSize || 0), 0)
                                                )}
                                                )
                                            </span>
                                        )}
                                    </span>
                                </div>

                                <label
                                    onDragOver={(e) => {
                                        e.preventDefault();
                                        setIsDraggingBulkSs(true);
                                    }}
                                    onDragLeave={() => setIsDraggingBulkSs(false)}
                                    onDrop={(e) => {
                                        e.preventDefault();
                                        setIsDraggingBulkSs(false);
                                        if (!isUploadingBulkSs) {
                                            handleAddBulkScreenshots(e.dataTransfer?.files);
                                        }
                                    }}
                                    className={`flex flex-col items-center justify-center gap-1.5 p-6 rounded-2xl border-2 border-dashed transition-all ${
                                        isUploadingBulkSs
                                            ? 'border-[#E2DFD5] bg-[#F5F4F0] opacity-60 cursor-not-allowed'
                                            : isDraggingBulkSs
                                            ? 'border-[#455A7C] bg-[#EEF2F7] cursor-pointer'
                                            : 'border-[#D8D4C9] bg-[#FCFBF8] hover:border-[#455A7C] hover:bg-[#F5F7FA] cursor-pointer'
                                    }`}
                                >
                                    <Upload className="w-7 h-7 text-[#455A7C]" />
                                    <div className="text-xs font-bold text-[#1F242D]">
                                        Klik untuk pilih banyak gambar sekaligus
                                    </div>
                                    <div className="text-[11px] text-[#7C818B] text-center">
                                        atau seret &amp; lepas ke sini (JPG, PNG, WebP · otomatis dikompres di browser untuk Windows, macOS, Android &amp; iOS lalu diunggah bertahap)
                                    </div>
                                    <input
                                        type="file"
                                        multiple
                                        disabled={isUploadingBulkSs}
                                        accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
                                        className="hidden"
                                        onChange={(e) => {
                                            handleAddBulkScreenshots(e.target.files);
                                            e.target.value = '';
                                        }}
                                    />
                                </label>

                                {(bulkSsErrors.screenshots || bulkSsErrorList.length > 0) && (
                                    <div className="p-3 rounded-xl bg-[#FDF2F0] border border-[#F0C8C0] text-[11px] text-[#9A3F30] space-y-1">
                                        <div className="font-bold flex items-center gap-1.5">
                                            <AlertTriangle className="w-3.5 h-3.5 shrink-0" />
                                            <span>Kendala Upload Screenshot</span>
                                        </div>
                                        {bulkSsErrors.screenshots && <p>{bulkSsErrors.screenshots}</p>}
                                        {bulkSsErrorList.map((msg, idx) => (
                                            <p key={idx}>• {msg}</p>
                                        ))}
                                    </div>
                                )}

                                {isUploadingBulkSs && bulkSsProgress.total > 0 && (
                                    <div className="p-3 rounded-xl bg-[#EEF2F7] border border-[#CFD8E6] space-y-1.5">
                                        <div className="flex items-center justify-between text-[11px] font-semibold text-[#2E3F5B]">
                                            <span className="inline-flex items-center gap-1.5">
                                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                                <span>{bulkSsProgress.label}</span>
                                            </span>
                                            <span>
                                                {Math.round((bulkSsProgress.current / Math.max(1, bulkSsProgress.total)) * 100)}%
                                            </span>
                                        </div>
                                        <div className="w-full h-1.5 rounded-full bg-white/80 overflow-hidden">
                                            <div
                                                className="h-full bg-[#455A7C] transition-all duration-300"
                                                style={{
                                                    width: `${Math.min(
                                                        100,
                                                        Math.round((bulkSsProgress.current / Math.max(1, bulkSsProgress.total)) * 100)
                                                    )}%`,
                                                }}
                                            />
                                        </div>
                                    </div>
                                )}

                                {bulkSsFiles.length > 0 && (
                                    <div className="grid grid-cols-3 sm:grid-cols-5 gap-2.5 pt-1">
                                        {bulkSsFiles.map((item) => (
                                            <div
                                                key={item.id}
                                                className="relative aspect-square rounded-xl overflow-hidden border border-[#E2DFD5] bg-[#F5F4F0] group"
                                            >
                                                <img
                                                    src={item.previewUrl}
                                                    alt={item.file?.name || 'screenshot'}
                                                    className="w-full h-full object-cover"
                                                />
                                                <span className="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-black/65 text-white text-[9px] font-mono">
                                                    {formatFileSize(item.originalSize)}
                                                </span>
                                                <button
                                                    type="button"
                                                    disabled={isUploadingBulkSs}
                                                    onClick={() => removeBulkScreenshot(item.id)}
                                                    className="absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 text-white flex items-center justify-center shadow-sm disabled:opacity-40"
                                                    title="Hapus gambar"
                                                >
                                                    <X className="w-3 h-3" />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Shared Optional Metadata */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-[#EAE6DF]">
                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Sumber</label>
                                    <select
                                        value={bulkSsForm.source}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, source: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs font-semibold text-[#1F242D]"
                                    >
                                        {manualSourceEntries.map(([val, label]) => (
                                            <option key={val} value={val}>{label}</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Rating Default</label>
                                    <select
                                        value={bulkSsForm.rating}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, rating: Number(e.target.value) }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs font-semibold text-[#1F242D]"
                                    >
                                        {[5, 4, 3, 2, 1].map((r) => (
                                            <option key={r} value={r}>★ {r} Bintang</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Cabang (Opsional)</label>
                                    <select
                                        value={bulkSsForm.google_review_location_id}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, google_review_location_id: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        <option value="">Tidak spesifik / Online</option>
                                        {locationList.map((loc) => (
                                            <option key={loc.id} value={loc.id}>{loc.name}</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Unit Bisnis (Opsional)</label>
                                    <select
                                        value={bulkSsForm.business_unit_id}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, business_unit_id: e.target.value }))}
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    >
                                        <option value="">Otomatis / Semua Store</option>
                                        {(businessUnitsList || []).map((bu) => (
                                            <option key={bu.id} value={bu.id}>{bu.mobile_display_name || bu.name}</option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Label Nama (Opsional)</label>
                                    <input
                                        type="text"
                                        maxLength={120}
                                        value={bulkSsForm.author_label}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, author_label: e.target.value }))}
                                        placeholder="Otomatis: Screenshot <Nama Cabang>"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>

                                <div>
                                    <label className="block text-xs font-bold text-[#2B2A26] mb-1">Keterangan Singkat (Opsional)</label>
                                    <input
                                        type="text"
                                        maxLength={500}
                                        value={bulkSsForm.caption}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, caption: e.target.value }))}
                                        placeholder="Boleh dikosongkan"
                                        className="w-full px-3 py-2 rounded-xl border border-[#E2DFD5] bg-[#FCFBF8] text-xs text-[#1F242D]"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-4 pt-1">
                                <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#2B2A26] cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={bulkSsForm.is_visible}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, is_visible: e.target.checked }))}
                                        className="rounded border-[#DBD7CC]"
                                    />
                                    <span>Langsung Tayang di Web / API</span>
                                </label>
                                <label className="inline-flex items-center gap-2 text-xs font-semibold text-[#2B2A26] cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={bulkSsForm.is_featured}
                                        onChange={(e) => setBulkSsForm((prev) => ({ ...prev, is_featured: e.target.checked }))}
                                        className="rounded border-[#EADBC0]"
                                    />
                                    <span>Tandai Sorotan (Featured)</span>
                                </label>
                            </div>
                        </div>

                        <div className="px-5 py-3.5 border-t border-[#EAE6DF] bg-[#FCFBF8] flex items-center justify-between gap-2 shrink-0">
                            <span className="text-[11px] font-semibold text-[#6B685E]">
                                {bulkSsFiles.length > 0 ? `${bulkSsFiles.length} ulasan screenshot akan dibuat` : 'Belum ada gambar dipilih'}
                            </span>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    disabled={isUploadingBulkSs}
                                    onClick={closeBulkScreenshotModal}
                                    className="px-4 py-2 rounded-xl border border-[#E2DFD5] text-xs font-semibold text-[#5E646F] hover:bg-[#F5F4F0] disabled:opacity-40"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={isUploadingBulkSs || bulkSsFiles.length === 0}
                                    className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#455A7C] hover:bg-[#374864] text-white text-xs font-semibold disabled:opacity-60"
                                >
                                    {isUploadingBulkSs && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                    <span>
                                        {isUploadingBulkSs
                                            ? bulkSsProgress.phase === 'compressing'
                                                ? 'Mengompres...'
                                                : 'Mengunggah...'
                                            : `Unggah (${bulkSsFiles.length})`}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            )}

            {/* Lightbox Preview Foto Testimoni */}
            {lightboxUrl && (
                <div
                    onClick={() => setLightboxUrl(null)}
                    className="fixed inset-0 z-[60] bg-black/80 p-4 flex items-center justify-center cursor-zoom-out"
                >
                    <img
                        src={lightboxUrl}
                        alt="Preview testimoni"
                        className="max-w-full max-h-[90vh] rounded-2xl shadow-2xl object-contain"
                    />
                </div>
            )}
        </EcommerceLayout>
    );
}
