import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import EcommerceLayout from '@/Layouts/EcommerceLayout';
import {
    Building2,
    Share2,
    CreditCard,
    Sparkles,
    Plus,
    Trash2,
    ArrowUp,
    ArrowDown,
    Save,
    Loader2,
    Upload,
    Image as ImageIcon,
    ExternalLink,
    RotateCcw,
    Copy,
    Check,
    Shield,
    Award,
    Repeat,
    Store,
    Truck,
    CheckCircle2,
    Headphones,
    Phone,
    Mail,
    MapPin,
    Clock,
    Info,
    ToggleLeft,
    ToggleRight,
} from 'lucide-react';
import axios from 'axios';

const ICON_COMPONENTS = {
    shield: Shield,
    award: Award,
    repeat: Repeat,
    store: Store,
    truck: Truck,
    sparkles: Sparkles,
    'check-circle': CheckCircle2,
    headphones: Headphones,
};

export default function AboutProfileIndex({
    config = {},
    socialPlatforms = [],
    paymentCategories = [],
    highlightIcons = [],
    publicApiUrl = '/api/v1/public/about',
}) {
    const [activeTab, setActiveTab] = useState('profile'); // profile | socials | payments | highlights
    const [copiedApi, setCopiedApi] = useState(false);

    // Tab 1: Profile state
    const [profileForm, setProfileForm] = useState({
        brand_name: config?.profile?.brand_name || '',
        tagline: config?.profile?.tagline || '',
        headline: config?.profile?.headline || '',
        founded_year: config?.profile?.founded_year || '',
        story: config?.profile?.story || '',
        vision: config?.profile?.vision || '',
        mission: config?.profile?.mission || '',
        stats: Array.isArray(config?.profile?.stats) ? config.profile.stats : [],
    });
    const [heroPreview, setHeroPreview] = useState(config?.profile?.hero_image_url || null);
    const [heroFile, setHeroFile] = useState(null);
    const [removeHeroImage, setRemoveHeroImage] = useState(false);
    const [isSavingProfile, setIsSavingProfile] = useState(false);

    // Tab 2: Socials state
    const [socials, setSocials] = useState(Array.isArray(config?.socials) ? config.socials : []);
    const [isSavingSocials, setIsSavingSocials] = useState(false);

    // Tab 3: Payment showcase state
    const [payments, setPayments] = useState(Array.isArray(config?.payment_showcase) ? config.payment_showcase : []);
    const [uploadingLogoIdx, setUploadingLogoIdx] = useState(null);
    const [isSavingPayments, setIsSavingPayments] = useState(false);

    // Tab 4: Highlights & Contact state
    const [highlights, setHighlights] = useState(Array.isArray(config?.highlights) ? config.highlights : []);
    const [contact, setContact] = useState({
        whatsapp: config?.contact?.whatsapp || '',
        phone: config?.contact?.phone || '',
        email: config?.contact?.email || '',
        operating_hours: config?.contact?.operating_hours || '',
        head_office_address: config?.contact?.head_office_address || '',
        maps_url: config?.contact?.maps_url || '',
    });
    const [isSavingHlContact, setIsSavingHlContact] = useState(false);
    const [isSeeding, setIsSeeding] = useState(false);

    const handleCopyApi = () => {
        const fullUrl = typeof window !== 'undefined' ? window.location.origin + publicApiUrl : publicApiUrl;
        navigator.clipboard.writeText(fullUrl);
        setCopiedApi(true);
        setTimeout(() => setCopiedApi(false), 2000);
    };

    const handleSeedDefaults = () => {
        if (!confirm('Muat ulang seluruh tab dengan template default Syihab & GSK Store? Data yang ada akan ditimpa.')) {
            return;
        }
        setIsSeeding(true);
        router.post('/crm/about-profile/seed-defaults', {}, {
            onSuccess: (page) => {
                const nextCfg = page?.props?.config;
                if (nextCfg) {
                    setProfileForm({
                        brand_name: nextCfg.profile?.brand_name || '',
                        tagline: nextCfg.profile?.tagline || '',
                        headline: nextCfg.profile?.headline || '',
                        founded_year: nextCfg.profile?.founded_year || '',
                        story: nextCfg.profile?.story || '',
                        vision: nextCfg.profile?.vision || '',
                        mission: nextCfg.profile?.mission || '',
                        stats: nextCfg.profile?.stats || [],
                    });
                    setHeroPreview(nextCfg.profile?.hero_image_url || null);
                    setHeroFile(null);
                    setRemoveHeroImage(false);
                    setSocials(nextCfg.socials || []);
                    setPayments(nextCfg.payment_showcase || []);
                    setHighlights(nextCfg.highlights || []);
                    setContact(nextCfg.contact || {});
                }
                setIsSeeding(false);
            },
            onError: () => setIsSeeding(false),
        });
    };

    const moveItem = (list, setList, index, direction) => {
        const target = index + direction;
        if (target < 0 || target >= list.length) return;
        const copy = [...list];
        const temp = copy[index];
        copy[index] = copy[target];
        copy[target] = temp;
        setList(copy);
    };

    // ─── Tab 1 Handlers ───
    const handleHeroFileChange = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setHeroFile(file);
        setRemoveHeroImage(false);
        setHeroPreview(URL.createObjectURL(file));
    };

    const handleSubmitProfile = (e) => {
        e.preventDefault();
        setIsSavingProfile(true);
        router.post(
            '/crm/about-profile/profile',
            {
                ...profileForm,
                hero_image: heroFile,
                remove_hero_image: removeHeroImage,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onFinish: () => {
                    setIsSavingProfile(false);
                    setHeroFile(null);
                },
            }
        );
    };

    // ─── Tab 2 Handlers ───
    const handleAddSocial = () => {
        setSocials((prev) => [
            ...prev,
            {
                id: 'soc-' + Math.random().toString(36).slice(2, 9),
                platform: 'instagram',
                label: 'Instagram',
                handle: '',
                url: 'https://',
                description: '',
                is_active: true,
            },
        ]);
    };

    const updateSocial = (idx, field, value) => {
        setSocials((prev) => prev.map((item, i) => (i === idx ? { ...item, [field]: value } : item)));
    };

    const handleSubmitSocials = (e) => {
        e.preventDefault();
        setIsSavingSocials(true);
        router.post(
            '/crm/about-profile/socials',
            { socials },
            {
                preserveScroll: true,
                onFinish: () => setIsSavingSocials(false),
            }
        );
    };

    // ─── Tab 3 Handlers ───
    const handleAddPayment = () => {
        setPayments((prev) => [
            ...prev,
            {
                id: 'pay-' + Math.random().toString(36).slice(2, 9),
                category: 'bank_transfer',
                name: '',
                description: '',
                logo_url: '',
                is_active: true,
            },
        ]);
    };

    const updatePayment = (idx, field, value) => {
        setPayments((prev) => prev.map((item, i) => (i === idx ? { ...item, [field]: value } : item)));
    };

    const handleUploadPaymentLogo = async (idx, file) => {
        if (!file) return;
        setUploadingLogoIdx(idx);
        try {
            const fd = new FormData();
            fd.append('logo', file);
            const res = await axios.post('/crm/about-profile/payments/upload-logo', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            if (res.data?.url) {
                updatePayment(idx, 'logo_url', res.data.url);
            }
        } catch (err) {
            alert(err.response?.data?.message || 'Gagal mengunggah logo metode pembayaran.');
        } finally {
            setUploadingLogoIdx(null);
        }
    };

    const handleSubmitPayments = (e) => {
        e.preventDefault();
        setIsSavingPayments(true);
        router.post(
            '/crm/about-profile/payments',
            { payments },
            {
                preserveScroll: true,
                onFinish: () => setIsSavingPayments(false),
            }
        );
    };

    // ─── Tab 4 Handlers ───
    const handleAddHighlight = () => {
        setHighlights((prev) => [
            ...prev,
            {
                id: 'hl-' + Math.random().toString(36).slice(2, 9),
                icon: 'shield',
                title: '',
                description: '',
                is_active: true,
            },
        ]);
    };

    const updateHighlight = (idx, field, value) => {
        setHighlights((prev) => prev.map((item, i) => (i === idx ? { ...item, [field]: value } : item)));
    };

    const handleSubmitHighlightsContact = (e) => {
        e.preventDefault();
        setIsSavingHlContact(true);
        router.post(
            '/crm/about-profile/highlights-contact',
            { highlights, contact },
            {
                preserveScroll: true,
                onFinish: () => setIsSavingHlContact(false),
            }
        );
    };

    const tabs = [
        { key: 'profile', label: 'Profil & Cerita', icon: Building2 },
        { key: 'socials', label: `Sosmed (${socials.length})`, icon: Share2 },
        { key: 'payments', label: `Metode Pembayaran (${payments.length})`, icon: CreditCard },
        { key: 'highlights', label: 'Keunggulan & Kontak', icon: Sparkles },
    ];

    return (
        <EcommerceLayout title="Profil & Tentang Kami">
            <Head title="Profil & Tentang Kami" />

            <div className="p-5 md:p-6 max-w-6xl mx-auto space-y-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                            <span className="p-2 rounded-xl bg-slate-900 text-white">
                                <Building2 className="w-6 h-6" />
                            </span>
                            Profil & Tentang Kami
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Satu pusat pengaturan untuk halaman Tentang Kami, link SOSMED footer, showcase pembayaran/cicilan, dan kontak pusat.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={handleCopyApi}
                            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-200 hover:border-slate-300 text-xs font-mono font-bold text-slate-700 transition-colors"
                            title="Salin URL API publik"
                        >
                            <span>GET {publicApiUrl}</span>
                            {copiedApi ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5 text-slate-400" />}
                        </button>
                        <button
                            type="button"
                            onClick={handleSeedDefaults}
                            disabled={isSeeding}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition-colors disabled:opacity-50"
                        >
                            {isSeeding ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <RotateCcw className="w-3.5 h-3.5" />}
                            Muat Template Default
                        </button>
                    </div>
                </div>

                {/* Tabs Bar */}
                <div className="flex flex-wrap items-center gap-1.5 bg-white p-1.5 rounded-2xl border border-slate-200/80 shadow-2xs w-fit">
                    {tabs.map((tab) => {
                        const Icon = tab.icon;
                        const active = activeTab === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveTab(tab.key)}
                                className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold transition-all ${
                                    active
                                        ? 'bg-slate-900 text-white shadow-2xs'
                                        : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'
                                }`}
                            >
                                <Icon className="w-4 h-4" />
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                {/* TAB 1: PROFIL & CERITA */}
                {activeTab === 'profile' && (
                    <form onSubmit={handleSubmitProfile} className="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-2xs space-y-5">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div className="md:col-span-2">
                                <label className="block text-xs font-bold text-slate-700 mb-1">Nama Brand / Toko *</label>
                                <input
                                    type="text"
                                    required
                                    value={profileForm.brand_name}
                                    onChange={(e) => setProfileForm({ ...profileForm, brand_name: e.target.value })}
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Tahun Berdiri</label>
                                <input
                                    type="text"
                                    value={profileForm.founded_year}
                                    onChange={(e) => setProfileForm({ ...profileForm, founded_year: e.target.value })}
                                    placeholder="Contoh: 2018"
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Tagline Singkat</label>
                                <input
                                    type="text"
                                    value={profileForm.tagline}
                                    onChange={(e) => setProfileForm({ ...profileForm, tagline: e.target.value })}
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Headline Halaman Tentang Kami</label>
                                <input
                                    type="text"
                                    value={profileForm.headline}
                                    onChange={(e) => setProfileForm({ ...profileForm, headline: e.target.value })}
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-700 mb-1">Cerita / Deskripsi Perusahaan</label>
                            <textarea
                                rows={4}
                                value={profileForm.story}
                                onChange={(e) => setProfileForm({ ...profileForm, story: e.target.value })}
                                className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm leading-relaxed focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                            />
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Visi</label>
                                <textarea
                                    rows={3}
                                    value={profileForm.vision}
                                    onChange={(e) => setProfileForm({ ...profileForm, vision: e.target.value })}
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Misi</label>
                                <textarea
                                    rows={3}
                                    value={profileForm.mission}
                                    onChange={(e) => setProfileForm({ ...profileForm, mission: e.target.value })}
                                    className="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-slate-900/10"
                                />
                            </div>
                        </div>

                        {/* Hero Image Upload */}
                        <div className="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center gap-4">
                            <div className="w-full sm:w-48 h-28 rounded-xl overflow-hidden bg-white border border-slate-200 flex items-center justify-center shrink-0">
                                {heroPreview ? (
                                    <img src={heroPreview} alt="Hero Profil" className="w-full h-full object-cover" />
                                ) : (
                                    <div className="text-slate-300 flex flex-col items-center gap-1">
                                        <ImageIcon className="w-6 h-6" />
                                        <span className="text-[10px] font-semibold">Belum ada foto</span>
                                    </div>
                                )}
                            </div>
                            <div className="space-y-2 flex-1">
                                <div className="text-xs font-extrabold text-slate-800">Foto / Banner Profil Toko (Opsional)</div>
                                <p className="text-[11px] text-slate-500">
                                    Otomatis dikompres ke WebP agar cepat dimuat di halaman Tentang Kami. Maks. 5MB.
                                </p>
                                <div className="flex flex-wrap items-center gap-2">
                                    <label className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:border-slate-300 text-xs font-bold text-slate-700 cursor-pointer">
                                        <Upload className="w-3.5 h-3.5" />
                                        Pilih Foto
                                        <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={handleHeroFileChange} />
                                    </label>
                                    {heroPreview && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setHeroPreview(null);
                                                setHeroFile(null);
                                                setRemoveHeroImage(true);
                                            }}
                                            className="px-3 py-1.5 rounded-xl text-xs font-bold text-rose-600 hover:bg-rose-50"
                                        >
                                            Hapus Foto
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Statistik Kepercayaan */}
                        <div className="space-y-3 pt-2 border-t border-slate-100">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-sm font-black text-slate-900">Statistik Kepercayaan</h3>
                                    <p className="text-xs text-slate-500">Angka ringkas yang ditampilkan di halaman Tentang Kami (contoh: 10.000+ Unit Terjual).</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() =>
                                        setProfileForm((prev) => ({
                                            ...prev,
                                            stats: [...prev.stats, { label: '', value: '' }],
                                        }))
                                    }
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700"
                                >
                                    <Plus className="w-3.5 h-3.5" />
                                    Tambah Angka
                                </button>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                {profileForm.stats.map((stat, idx) => (
                                    <div key={idx} className="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200/80">
                                        <input
                                            type="text"
                                            placeholder="Angka (10.000+)"
                                            value={stat.value}
                                            onChange={(e) => {
                                                const copy = [...profileForm.stats];
                                                copy[idx] = { ...copy[idx], value: e.target.value };
                                                setProfileForm({ ...profileForm, stats: copy });
                                            }}
                                            className="w-28 px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-black text-slate-900"
                                        />
                                        <input
                                            type="text"
                                            placeholder="Label (Unit Terjual)"
                                            value={stat.label}
                                            onChange={(e) => {
                                                const copy = [...profileForm.stats];
                                                copy[idx] = { ...copy[idx], label: e.target.value };
                                                setProfileForm({ ...profileForm, stats: copy });
                                            }}
                                            className="flex-1 min-w-0 px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-semibold text-slate-700"
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setProfileForm((prev) => ({
                                                    ...prev,
                                                    stats: prev.stats.filter((_, i) => i !== idx),
                                                }))
                                            }
                                            className="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg hover:bg-rose-50"
                                        >
                                            <Trash2 className="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="pt-4 border-t border-slate-100 flex justify-end">
                            <button
                                type="submit"
                                disabled={isSavingProfile}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm disabled:opacity-50"
                            >
                                {isSavingProfile ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                Simpan Profil & Cerita
                            </button>
                        </div>
                    </form>
                )}

                {/* TAB 2: MEDIA SOSIAL (SOSMED) */}
                {activeTab === 'socials' && (
                    <form onSubmit={handleSubmitSocials} className="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-2xs space-y-5">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-black text-slate-900">Media Sosial & Marketplace</h2>
                                <p className="text-xs text-slate-500">Otomatis dipakai untuk halaman Tentang Kami sekaligus link SOSMED di footer web.</p>
                            </div>
                            <button
                                type="button"
                                onClick={handleAddSocial}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold"
                            >
                                <Plus className="w-4 h-4" />
                                Tambah Sosmed
                            </button>
                        </div>

                        {socials.length === 0 ? (
                            <div className="py-10 text-center text-xs text-slate-400 border border-dashed border-slate-200 rounded-2xl">
                                Belum ada link media sosial. Klik "Tambah Sosmed" untuk menambahkan.
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {socials.map((soc, idx) => (
                                    <div key={soc.id || idx} className={`p-4 rounded-2xl border space-y-3 ${soc.is_active ? 'bg-slate-50/70 border-slate-200' : 'bg-slate-50/40 border-slate-200/60 opacity-70'}`}>
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-[11px] font-black text-slate-400 uppercase">#{idx + 1} · {soc.label || 'Sosmed Baru'}</span>
                                            <div className="flex items-center gap-1">
                                                <button type="button" onClick={() => moveItem(socials, setSocials, idx, -1)} disabled={idx === 0} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                    <ArrowUp className="w-3.5 h-3.5" />
                                                </button>
                                                <button type="button" onClick={() => moveItem(socials, setSocials, idx, 1)} disabled={idx === socials.length - 1} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                    <ArrowDown className="w-3.5 h-3.5" />
                                                </button>
                                                <button type="button" onClick={() => updateSocial(idx, 'is_active', !soc.is_active)} className="px-1 text-slate-400 hover:text-slate-700" title="Aktif / Nonaktif">
                                                    {soc.is_active ? <ToggleRight className="w-6 h-6 text-emerald-500" /> : <ToggleLeft className="w-6 h-6 text-slate-300" />}
                                                </button>
                                                <button type="button" onClick={() => setSocials((prev) => prev.filter((_, i) => i !== idx))} className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                            <select
                                                value={soc.platform}
                                                onChange={(e) => {
                                                    const val = e.target.value;
                                                    const found = socialPlatforms.find((p) => p.key === val);
                                                    updateSocial(idx, 'platform', val);
                                                    if (found && !soc.label) updateSocial(idx, 'label', found.label);
                                                }}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold"
                                            >
                                                {socialPlatforms.map((p) => (
                                                    <option key={p.key} value={p.key}>{p.label}</option>
                                                ))}
                                            </select>
                                            <input
                                                type="text"
                                                required
                                                placeholder="Label (mis. Instagram)"
                                                value={soc.label}
                                                onChange={(e) => updateSocial(idx, 'label', e.target.value)}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold"
                                            />
                                            <input
                                                type="text"
                                                placeholder="Handle (@syihabstore.id)"
                                                value={soc.handle || ''}
                                                onChange={(e) => updateSocial(idx, 'handle', e.target.value)}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-medium"
                                            />
                                            <input
                                                type="url"
                                                required
                                                placeholder="https://..."
                                                value={soc.url}
                                                onChange={(e) => updateSocial(idx, 'url', e.target.value)}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-mono"
                                            />
                                        </div>
                                        <input
                                            type="text"
                                            placeholder="Deskripsi singkat (opsional)"
                                            value={soc.description || ''}
                                            onChange={(e) => updateSocial(idx, 'description', e.target.value)}
                                            className="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs"
                                        />
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="pt-4 border-t border-slate-100 flex justify-end">
                            <button
                                type="submit"
                                disabled={isSavingSocials}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm disabled:opacity-50"
                            >
                                {isSavingSocials ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                Simpan Daftar Sosmed
                            </button>
                        </div>
                    </form>
                )}

                {/* TAB 3: SHOWCASE METODE PEMBAYARAN & CICILAN */}
                {activeTab === 'payments' && (
                    <form onSubmit={handleSubmitPayments} className="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-2xs space-y-5">
                        <div className="p-3.5 rounded-2xl bg-blue-50/80 border border-blue-200/70 flex flex-wrap items-center justify-between gap-3 text-xs text-blue-900">
                            <div className="flex items-start gap-2">
                                <Info className="w-4 h-4 shrink-0 mt-0.5 text-blue-600" />
                                <span>
                                    Daftar di bawah ini khusus <strong>informasi publik / badge pembayaran & cicilan</strong> di halaman Tentang Kami & Footer.
                                    Untuk nomor rekening tujuan transfer checkout, kelola di menu Rekening Bank Online.
                                </span>
                            </div>
                            <Link href="/crm/payments" className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-white border border-blue-200 text-blue-700 font-bold hover:bg-blue-100/50 shrink-0">
                                Buka Rekening Checkout
                                <ExternalLink className="w-3 h-3" />
                            </Link>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-black text-slate-900">Showcase Metode Pembayaran & Cicilan</h2>
                                <p className="text-xs text-slate-500">Kelompokkan Transfer Bank, QRIS/E-Wallet, Cicilan/Paylater, dan Pembayaran di Toko.</p>
                            </div>
                            <button
                                type="button"
                                onClick={handleAddPayment}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold"
                            >
                                <Plus className="w-4 h-4" />
                                Tambah Metode
                            </button>
                        </div>

                        <div className="space-y-3">
                            {payments.map((pay, idx) => (
                                <div key={pay.id || idx} className={`p-4 rounded-2xl border flex flex-col sm:flex-row gap-4 ${pay.is_active ? 'bg-slate-50/70 border-slate-200' : 'bg-slate-50/40 border-slate-200/60 opacity-70'}`}>
                                    {/* Logo box */}
                                    <div className="flex sm:flex-col items-center gap-2 shrink-0">
                                        <div className="w-16 h-12 rounded-xl bg-white border border-slate-200 flex items-center justify-center overflow-hidden">
                                            {pay.logo_url ? (
                                                <img src={pay.logo_url} alt={pay.name} className="max-w-full max-h-full object-contain p-1" />
                                            ) : (
                                                <CreditCard className="w-5 h-5 text-slate-300" />
                                            )}
                                        </div>
                                        <label className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white border border-slate-200 text-[10.5px] font-bold text-slate-600 cursor-pointer hover:border-slate-300">
                                            {uploadingLogoIdx === idx ? <Loader2 className="w-3 h-3 animate-spin" /> : <Upload className="w-3 h-3" />}
                                            Logo
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp,image/svg+xml"
                                                className="hidden"
                                                onChange={(e) => handleUploadPaymentLogo(idx, e.target.files?.[0])}
                                            />
                                        </label>
                                    </div>

                                    <div className="flex-1 space-y-2.5 min-w-0">
                                        <div className="flex items-center justify-between gap-2">
                                            <select
                                                value={pay.category}
                                                onChange={(e) => updatePayment(idx, 'category', e.target.value)}
                                                className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700"
                                            >
                                                {paymentCategories.map((c) => (
                                                    <option key={c.key} value={c.key}>{c.label}</option>
                                                ))}
                                            </select>
                                            <div className="flex items-center gap-1">
                                                <button type="button" onClick={() => moveItem(payments, setPayments, idx, -1)} disabled={idx === 0} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                    <ArrowUp className="w-3.5 h-3.5" />
                                                </button>
                                                <button type="button" onClick={() => moveItem(payments, setPayments, idx, 1)} disabled={idx === payments.length - 1} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                    <ArrowDown className="w-3.5 h-3.5" />
                                                </button>
                                                <button type="button" onClick={() => updatePayment(idx, 'is_active', !pay.is_active)} className="px-1 text-slate-400 hover:text-slate-700">
                                                    {pay.is_active ? <ToggleRight className="w-6 h-6 text-emerald-500" /> : <ToggleLeft className="w-6 h-6 text-slate-300" />}
                                                </button>
                                                <button type="button" onClick={() => setPayments((prev) => prev.filter((_, i) => i !== idx))} className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <input
                                                type="text"
                                                required
                                                placeholder="Nama (mis. QRIS, Kredivo, Transfer BCA)"
                                                value={pay.name}
                                                onChange={(e) => updatePayment(idx, 'name', e.target.value)}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold"
                                            />
                                            <input
                                                type="text"
                                                placeholder="Keterangan (mis. Cicilan 0% hingga 12 bulan)"
                                                value={pay.description || ''}
                                                onChange={(e) => updatePayment(idx, 'description', e.target.value)}
                                                className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs"
                                            />
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="pt-4 border-t border-slate-100 flex justify-end">
                            <button
                                type="submit"
                                disabled={isSavingPayments}
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm disabled:opacity-50"
                            >
                                {isSavingPayments ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                Simpan Metode Pembayaran
                            </button>
                        </div>
                    </form>
                )}

                {/* TAB 4: KEUNGGULAN & KONTAK PUSAT */}
                {activeTab === 'highlights' && (
                    <form onSubmit={handleSubmitHighlightsContact} className="space-y-6">
                        <div className="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 className="text-base font-black text-slate-900">Keunggulan Toko</h2>
                                    <p className="text-xs text-slate-500">Kartu alasan kenapa belanja di Syihab & GSK Store.</p>
                                </div>
                                <button
                                    type="button"
                                    onClick={handleAddHighlight}
                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold"
                                >
                                    <Plus className="w-4 h-4" />
                                    Tambah Keunggulan
                                </button>
                            </div>

                            <div className="space-y-3">
                                {highlights.map((hl, idx) => {
                                    const IconPreview = ICON_COMPONENTS[hl.icon] || Shield;
                                    return (
                                        <div key={hl.id || idx} className={`p-4 rounded-2xl border space-y-2.5 ${hl.is_active ? 'bg-slate-50/70 border-slate-200' : 'bg-slate-50/40 border-slate-200/60 opacity-70'}`}>
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <span className="w-8 h-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center text-slate-700">
                                                        <IconPreview className="w-4 h-4" />
                                                    </span>
                                                    <select
                                                        value={hl.icon}
                                                        onChange={(e) => updateHighlight(idx, 'icon', e.target.value)}
                                                        className="px-2.5 py-1.5 bg-white border border-slate-200 rounded-xl text-xs font-bold"
                                                    >
                                                        {highlightIcons.map((ic) => (
                                                            <option key={ic.key} value={ic.key}>{ic.label}</option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <button type="button" onClick={() => moveItem(highlights, setHighlights, idx, -1)} disabled={idx === 0} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                        <ArrowUp className="w-3.5 h-3.5" />
                                                    </button>
                                                    <button type="button" onClick={() => moveItem(highlights, setHighlights, idx, 1)} disabled={idx === highlights.length - 1} className="p-1.5 rounded-lg text-slate-400 hover:bg-slate-200/70 disabled:opacity-30">
                                                        <ArrowDown className="w-3.5 h-3.5" />
                                                    </button>
                                                    <button type="button" onClick={() => updateHighlight(idx, 'is_active', !hl.is_active)} className="px-1 text-slate-400 hover:text-slate-700">
                                                        {hl.is_active ? <ToggleRight className="w-6 h-6 text-emerald-500" /> : <ToggleLeft className="w-6 h-6 text-slate-300" />}
                                                    </button>
                                                    <button type="button" onClick={() => setHighlights((prev) => prev.filter((_, i) => i !== idx))} className="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50">
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                                <input
                                                    type="text"
                                                    required
                                                    placeholder="Judul keunggulan"
                                                    value={hl.title}
                                                    onChange={(e) => updateHighlight(idx, 'title', e.target.value)}
                                                    className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold"
                                                />
                                                <input
                                                    type="text"
                                                    placeholder="Penjelasan singkat"
                                                    value={hl.description || ''}
                                                    onChange={(e) => updateHighlight(idx, 'description', e.target.value)}
                                                    className="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs"
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-2xs space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-black text-slate-900">Kontak Pusat & Jam Operasional</h2>
                                    <p className="text-xs text-slate-500">
                                        Untuk daftar cabang lengkap (Banjarmasin, Banjarbaru, dll.), tetap dikelola di{' '}
                                        <Link href="/crm/settings" className="text-indigo-600 font-bold hover:underline">Pengaturan CRM & App</Link>.
                                    </p>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                        <Phone className="w-3.5 h-3.5 text-emerald-600" />
                                        Nomor WhatsApp Pusat (format 628...)
                                    </label>
                                    <input
                                        type="text"
                                        value={contact.whatsapp}
                                        onChange={(e) => setContact({ ...contact, whatsapp: e.target.value })}
                                        placeholder="6281156006464"
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono font-bold"
                                    />
                                </div>
                                <div>
                                    <label className="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                        <Phone className="w-3.5 h-3.5 text-slate-400" />
                                        Nomor Telepon Tampilan
                                    </label>
                                    <input
                                        type="text"
                                        value={contact.phone}
                                        onChange={(e) => setContact({ ...contact, phone: e.target.value })}
                                        placeholder="0811-5600-6464"
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label className="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                        <Mail className="w-3.5 h-3.5 text-slate-400" />
                                        Email Resmi
                                    </label>
                                    <input
                                        type="email"
                                        value={contact.email}
                                        onChange={(e) => setContact({ ...contact, email: e.target.value })}
                                        placeholder="cs@syihabstore.id"
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium"
                                    />
                                </div>
                                <div>
                                    <label className="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                        <Clock className="w-3.5 h-3.5 text-slate-400" />
                                        Jam Operasional
                                    </label>
                                    <input
                                        type="text"
                                        value={contact.operating_hours}
                                        onChange={(e) => setContact({ ...contact, operating_hours: e.target.value })}
                                        placeholder="Setiap Hari: 09.00 - 22.00 WITA"
                                        className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-medium"
                                    />
                                </div>
                            </div>

                            <div>
                                <label className="flex items-center gap-1.5 text-xs font-bold text-slate-700 mb-1">
                                    <MapPin className="w-3.5 h-3.5 text-rose-500" />
                                    Alamat Kantor Pusat
                                </label>
                                <textarea
                                    rows={2}
                                    value={contact.head_office_address}
                                    onChange={(e) => setContact({ ...contact, head_office_address: e.target.value })}
                                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-1">Link Google Maps Kantor Pusat</label>
                                <input
                                    type="url"
                                    value={contact.maps_url}
                                    onChange={(e) => setContact({ ...contact, maps_url: e.target.value })}
                                    placeholder="https://maps.app.goo.gl/..."
                                    className="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-mono"
                                />
                            </div>

                            <div className="pt-4 border-t border-slate-100 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={isSavingHlContact}
                                    className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm disabled:opacity-50"
                                >
                                    {isSavingHlContact ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                    Simpan Keunggulan & Kontak
                                </button>
                            </div>
                        </div>
                    </form>
                )}
            </div>
        </EcommerceLayout>
    );
}
