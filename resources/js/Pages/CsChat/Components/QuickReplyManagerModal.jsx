import React, { useEffect, useMemo, useRef, useState } from 'react';
import axios from 'axios';
import {
    X,
    Plus,
    Pencil,
    Trash2,
    Zap,
    Search,
    Check,
    Loader2,
    Store,
    Power,
    Sparkles,
    Eye,
} from 'lucide-react';
import {
    SMART_VARIABLE_GROUPS,
    resolveTemplateVariables,
    buildSamplePreviewContext,
} from '../utils/templateVariables';

const EMPTY_FORM = {
    id: null,
    title: '',
    shortcut: '',
    category: 'Umum',
    business_unit_id: '',
    message: '',
    is_active: true,
};

export default function QuickReplyManagerModal({
    isOpen,
    onClose,
    businessUnits = [],
    categories = [],
    currentUserName = 'CS',
    onChanged,
}) {
    const [items, setItems] = useState([]);
    const [isLoading, setIsLoading] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [filterBu, setFilterBu] = useState('');
    const [form, setForm] = useState(EMPTY_FORM);
    const [isEditing, setIsEditing] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');
    const [successMsg, setSuccessMsg] = useState('');
    const [activeVarGroup, setActiveVarGroup] = useState('umum');
    const textareaRef = useRef(null);

    const availableCategories =
        categories.length > 0
            ? categories
            : ['Umum', 'Produk & Stok', 'Pembayaran', 'Garansi', 'Pengiriman', 'Promo'];

    const fetchTemplates = async () => {
        setIsLoading(true);
        setErrorMsg('');
        try {
            const res = await axios.get('/crm/chat/quick-replies', {
                params: { include_inactive: 1 },
            });
            if (res.data?.success) {
                const list = res.data.quickReplies || [];
                setItems(list);
                onChanged?.(list.filter((i) => i.isActive));
            }
        } catch (err) {
            setErrorMsg(
                err.response?.data?.message || 'Gagal memuat daftar template balas cepat.'
            );
        } finally {
            setIsLoading(false);
        }
    };

    useEffect(() => {
        if (isOpen) {
            fetchTemplates();
            setForm(EMPTY_FORM);
            setIsEditing(false);
            setErrorMsg('');
            setSuccessMsg('');
        }
    }, [isOpen]);

    const selectedBuName = useMemo(() => {
        if (!form.business_unit_id) return '';
        const found = businessUnits.find((bu) => String(bu.id) === String(form.business_unit_id));
        return found?.name || '';
    }, [form.business_unit_id, businessUnits]);

    const livePreviewText = useMemo(() => {
        if (!form.message || !form.message.trim()) return '';
        return resolveTemplateVariables(
            form.message,
            buildSamplePreviewContext({
                businessUnitName: selectedBuName,
                currentUserName,
            })
        );
    }, [form.message, selectedBuName, currentUserName]);

    const currentVarGroup =
        SMART_VARIABLE_GROUPS.find((g) => g.key === activeVarGroup) || SMART_VARIABLE_GROUPS[0];

    if (!isOpen) return null;

    const notifyActiveList = (updatedList) => {
        setItems(updatedList);
        onChanged?.(updatedList.filter((i) => i.isActive));
    };

    const startCreate = () => {
        setForm(EMPTY_FORM);
        setIsEditing(true);
        setErrorMsg('');
        setSuccessMsg('');
    };

    const startEdit = (item) => {
        setForm({
            id: item.id,
            title: item.title || '',
            shortcut: item.shortcut || '',
            category: item.category || 'Umum',
            business_unit_id: item.businessUnitId ? String(item.businessUnitId) : '',
            message: item.message || '',
            is_active: item.isActive !== false,
        });
        setIsEditing(true);
        setErrorMsg('');
        setSuccessMsg('');
    };

    const handleInsertVar = (token) => {
        const el = textareaRef.current;
        if (el && typeof el.selectionStart === 'number') {
            const start = el.selectionStart;
            const end = el.selectionEnd ?? start;
            const current = form.message || '';
            const before = current.slice(0, start);
            const after = current.slice(end);
            const needLeadingSpace = before.length > 0 && !/[\s([{/"']$/.test(before);
            const needTrailingSpace = after.length > 0 && !/^[\s.,!?;:)\]}"']/.test(after);
            const insertText = `${needLeadingSpace ? ' ' : ''}${token}${needTrailingSpace ? ' ' : ''}`;
            const nextMessage = `${before}${insertText}${after}`;
            const nextCursorPos = before.length + insertText.length;

            setForm((prev) => ({
                ...prev,
                message: nextMessage,
            }));

            requestAnimationFrame(() => {
                if (textareaRef.current) {
                    textareaRef.current.focus();
                    textareaRef.current.setSelectionRange(nextCursorPos, nextCursorPos);
                }
            });
            return;
        }

        setForm((prev) => ({
            ...prev,
            message: prev.message ? `${prev.message} ${token}` : token,
        }));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSaving) return;

        setIsSaving(true);
        setErrorMsg('');
        setSuccessMsg('');

        const payload = {
            title: form.title,
            shortcut: form.shortcut || null,
            category: form.category || 'Umum',
            business_unit_id: form.business_unit_id ? Number(form.business_unit_id) : null,
            message: form.message,
            is_active: Boolean(form.is_active),
        };

        try {
            if (form.id) {
                const res = await axios.put(`/crm/chat/quick-replies/${form.id}`, payload);
                if (res.data?.success && res.data.quickReply) {
                    const next = items.map((it) =>
                        it.id === form.id ? res.data.quickReply : it
                    );
                    notifyActiveList(next);
                    setSuccessMsg('Template berhasil diperbarui.');
                    setIsEditing(false);
                    setForm(EMPTY_FORM);
                }
            } else {
                const res = await axios.post('/crm/chat/quick-replies', payload);
                if (res.data?.success && res.data.quickReply) {
                    const next = [...items, res.data.quickReply];
                    notifyActiveList(next);
                    setSuccessMsg('Template baru berhasil ditambahkan.');
                    setIsEditing(false);
                    setForm(EMPTY_FORM);
                }
            }
        } catch (err) {
            const valErrors = err.response?.data?.errors;
            if (valErrors) {
                const firstKey = Object.keys(valErrors)[0];
                setErrorMsg(valErrors[firstKey]?.[0] || 'Data tidak valid.');
            } else {
                setErrorMsg(err.response?.data?.message || 'Gagal menyimpan template.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const handleToggle = async (item) => {
        try {
            const res = await axios.post(`/crm/chat/quick-replies/${item.id}/toggle`);
            if (res.data?.success && res.data.quickReply) {
                const next = items.map((it) =>
                    it.id === item.id ? res.data.quickReply : it
                );
                notifyActiveList(next);
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Gagal mengubah status template.');
        }
    };

    const handleDelete = async (item) => {
        if (!window.confirm(`Hapus template "${item.title}" secara permanen?`)) return;
        try {
            const res = await axios.delete(`/crm/chat/quick-replies/${item.id}`);
            if (res.data?.success) {
                const next = items.filter((it) => it.id !== item.id);
                notifyActiveList(next);
                setSuccessMsg(`Template "${item.title}" dihapus.`);
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Gagal menghapus template.');
        }
    };

    const filteredItems = items.filter((item) => {
        if (filterBu === 'global' && item.businessUnitId) return false;
        if (filterBu && filterBu !== 'global' && String(item.businessUnitId) !== filterBu) {
            return false;
        }
        if (searchQuery.trim()) {
            const q = searchQuery.toLowerCase();
            return (
                (item.title || '').toLowerCase().includes(q) ||
                (item.shortcut || '').toLowerCase().includes(q) ||
                (item.message || '').toLowerCase().includes(q) ||
                (item.category || '').toLowerCase().includes(q)
            );
        }
        return true;
    });

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-[2px]">
            <div className="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[88vh]">
                {/* Header */}
                <div className="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center">
                            <Zap className="w-4 h-4" />
                        </div>
                        <div>
                            <h3 className="text-sm font-bold text-slate-900">
                                Kelola Template Balas Cepat
                            </h3>
                            <p className="text-[11px] text-slate-500">
                                Khusus Admin / Supervisor • Mendukung slash command (/) & variabel otomatis
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Alerts */}
                {(errorMsg || successMsg) && (
                    <div className="px-5 pt-3">
                        {errorMsg && (
                            <div className="px-3 py-2 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
                                {errorMsg}
                            </div>
                        )}
                        {successMsg && (
                            <div className="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-medium flex items-center gap-1.5">
                                <Check className="w-3.5 h-3.5" />
                                <span>{successMsg}</span>
                            </div>
                        )}
                    </div>
                )}

                {/* Body */}
                <div className="flex-1 overflow-y-auto p-5 space-y-4">
                    {isEditing ? (
                        /* Form Tambah / Edit Template */
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div className="flex items-center justify-between pb-2 border-b border-slate-100">
                                <h4 className="text-xs font-bold uppercase tracking-wider text-indigo-700">
                                    {form.id ? 'Edit Template Balas Cepat' : 'Tambah Template Baru'}
                                </h4>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setIsEditing(false);
                                        setForm(EMPTY_FORM);
                                        setErrorMsg('');
                                    }}
                                    className="text-xs text-slate-500 hover:text-slate-800 font-medium cursor-pointer"
                                >
                                    Kembali ke Daftar
                                </button>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Judul Template <span className="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        required
                                        maxLength={100}
                                        value={form.title}
                                        onChange={(e) =>
                                            setForm((prev) => ({ ...prev, title: e.target.value }))
                                        }
                                        placeholder="Contoh: Info Rekening Syihab"
                                        className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Shortcut Slash Command (Opsional)
                                    </label>
                                    <div className="relative">
                                        <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-mono font-bold text-slate-400">
                                            /
                                        </span>
                                        <input
                                            type="text"
                                            maxLength={50}
                                            value={form.shortcut}
                                            onChange={(e) =>
                                                setForm((prev) => ({
                                                    ...prev,
                                                    shortcut: e.target.value
                                                        .toLowerCase()
                                                        .replace(/[^a-z0-9_-]/g, ''),
                                                }))
                                            }
                                            placeholder="rek, stok, garansi"
                                            className="w-full pl-6 pr-3 py-2 text-xs font-mono bg-white border border-slate-300 rounded-lg focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Kategori
                                    </label>
                                    <select
                                        value={form.category}
                                        onChange={(e) =>
                                            setForm((prev) => ({ ...prev, category: e.target.value }))
                                        }
                                        className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:border-indigo-500 outline-none"
                                    >
                                        {availableCategories.map((cat) => (
                                            <option key={cat} value={cat}>
                                                {cat}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Berlaku Untuk Toko (Unit Bisnis)
                                    </label>
                                    <select
                                        value={form.business_unit_id}
                                        onChange={(e) =>
                                            setForm((prev) => ({
                                                ...prev,
                                                business_unit_id: e.target.value,
                                            }))
                                        }
                                        className="w-full px-3 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:border-indigo-500 outline-none"
                                    >
                                        <option value="">Semua Toko (Global)</option>
                                        {businessUnits.map((bu) => (
                                            <option key={bu.id} value={bu.id}>
                                                Khusus {bu.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="space-y-2">
                                <div className="flex items-center justify-between gap-2 flex-wrap">
                                    <label className="text-[11px] font-semibold text-slate-700">
                                        Isi Pesan Balasan <span className="text-rose-500">*</span>
                                    </label>
                                    <span className="text-[10px] text-slate-400 flex items-center gap-1">
                                        <Sparkles className="w-3 h-3 text-indigo-500" />
                                        Klik variabel untuk menyisipkan di posisi kursor
                                    </span>
                                </div>

                                {/* Panel Pilihan Variabel Pintar Per Kategori */}
                                <div className="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2">
                                    <div className="flex items-center gap-1 flex-wrap">
                                        {SMART_VARIABLE_GROUPS.map((group) => {
                                            const active = group.key === currentVarGroup.key;
                                            return (
                                                <button
                                                    key={group.key}
                                                    type="button"
                                                    onClick={() => setActiveVarGroup(group.key)}
                                                    className={`px-2 py-0.5 rounded-md text-[10px] font-semibold transition-colors cursor-pointer ${
                                                        active
                                                            ? 'bg-indigo-600 text-white shadow-xs'
                                                            : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'
                                                    }`}
                                                >
                                                    {group.label}
                                                </button>
                                            );
                                        })}
                                    </div>
                                    <div className="flex items-center gap-1.5 flex-wrap">
                                        {currentVarGroup.items.map((v) => (
                                            <button
                                                key={v.token}
                                                type="button"
                                                onClick={() => handleInsertVar(v.token)}
                                                title={v.desc}
                                                className="group inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200/80 text-[10.5px] font-mono font-semibold transition-colors cursor-pointer"
                                            >
                                                <span>{v.token}</span>
                                                <span className="font-sans font-normal text-[9.5px] text-slate-400 group-hover:text-indigo-500 hidden sm:inline">
                                                    • {v.desc.split(' (')[0]}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <textarea
                                    ref={textareaRef}
                                    rows={4}
                                    required
                                    maxLength={3000}
                                    value={form.message}
                                    onChange={(e) =>
                                        setForm((prev) => ({ ...prev, message: e.target.value }))
                                    }
                                    placeholder="Selamat {salam} Kak {nama}! Unit {produk} ({harga}) saat ini ready di {lokasi}..."
                                    className="w-full p-3 text-xs bg-white border border-slate-300 rounded-lg focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none leading-relaxed"
                                />

                                {livePreviewText && (
                                    <div className="p-2.5 rounded-lg bg-indigo-50/60 border border-indigo-200/70 space-y-1">
                                        <div className="flex items-center gap-1 text-[10px] font-semibold text-indigo-700">
                                            <Eye className="w-3 h-3" />
                                            <span>Preview Contoh Hasil</span>
                                        </div>
                                        <p className="text-xs text-slate-700 whitespace-pre-line leading-relaxed">
                                            {livePreviewText}
                                        </p>
                                    </div>
                                )}
                            </div>

                            <div className="flex items-center justify-between pt-2">
                                <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={form.is_active}
                                        onChange={(e) =>
                                            setForm((prev) => ({
                                                ...prev,
                                                is_active: e.target.checked,
                                            }))
                                        }
                                        className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <span>Aktifkan template (tampil di daftar CS)</span>
                                </label>

                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setIsEditing(false);
                                            setForm(EMPTY_FORM);
                                        }}
                                        className="px-3.5 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={isSaving}
                                        className="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5 disabled:opacity-50 cursor-pointer"
                                    >
                                        {isSaving && <Loader2 className="w-3.5 h-3.5 animate-spin" />}
                                        <span>{form.id ? 'Simpan Perubahan' : 'Simpan Template'}</span>
                                    </button>
                                </div>
                            </div>
                        </form>
                    ) : (
                        /* Daftar Template */
                        <>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative flex-1 min-w-[200px]">
                                    <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="Cari judul, /shortcut, atau isi pesan..."
                                        className="w-full pl-8 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>

                                <select
                                    value={filterBu}
                                    onChange={(e) => setFilterBu(e.target.value)}
                                    className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-700 outline-none"
                                >
                                    <option value="">Semua Toko</option>
                                    <option value="global">Global (Semua Toko)</option>
                                    {businessUnits.map((bu) => (
                                        <option key={bu.id} value={bu.id}>
                                            {bu.name}
                                        </option>
                                    ))}
                                </select>

                                <button
                                    type="button"
                                    onClick={startCreate}
                                    className="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold flex items-center gap-1.5 cursor-pointer"
                                >
                                    <Plus className="w-3.5 h-3.5" />
                                    <span>Tambah Template</span>
                                </button>
                            </div>

                            {isLoading ? (
                                <div className="py-10 flex items-center justify-center text-slate-400 text-xs gap-2">
                                    <Loader2 className="w-4 h-4 animate-spin text-indigo-600" />
                                    <span>Memuat template...</span>
                                </div>
                            ) : filteredItems.length === 0 ? (
                                <div className="py-10 text-center text-slate-400 text-xs border border-dashed border-slate-200 rounded-xl">
                                    Belum ada template yang cocok.
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {filteredItems.map((item) => (
                                        <div
                                            key={item.id}
                                            className={`p-3 rounded-xl border transition-colors ${
                                                item.isActive
                                                    ? 'bg-white border-slate-200 hover:border-slate-300'
                                                    : 'bg-slate-50 border-slate-200/70 opacity-70'
                                            }`}
                                        >
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center gap-2 flex-wrap">
                                                        <span className="text-xs font-bold text-slate-900">
                                                            {item.title}
                                                        </span>
                                                        {item.shortcut && (
                                                            <span className="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono text-[10px] font-bold">
                                                                /{item.shortcut}
                                                            </span>
                                                        )}
                                                        <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-medium">
                                                            {item.category}
                                                        </span>
                                                        <span className="inline-flex items-center gap-1 text-[10px] text-slate-500">
                                                            <Store className="w-3 h-3 text-slate-400" />
                                                            {item.businessUnitName || 'Semua Toko'}
                                                        </span>
                                                        {!item.isActive && (
                                                            <span className="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-semibold">
                                                                Nonaktif
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="text-xs text-slate-600 mt-1.5 whitespace-pre-line line-clamp-2 leading-relaxed">
                                                        {item.message}
                                                    </p>
                                                </div>

                                                <div className="flex items-center gap-1 shrink-0">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleToggle(item)}
                                                        title={
                                                            item.isActive
                                                                ? 'Nonaktifkan template'
                                                                : 'Aktifkan template'
                                                        }
                                                        className={`p-1.5 rounded-lg border transition-colors cursor-pointer ${
                                                            item.isActive
                                                                ? 'border-slate-200 text-emerald-600 hover:bg-emerald-50'
                                                                : 'border-slate-200 text-slate-400 hover:bg-slate-100'
                                                        }`}
                                                    >
                                                        <Power className="w-3.5 h-3.5" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => startEdit(item)}
                                                        title="Edit template"
                                                        className="p-1.5 rounded-lg border border-slate-200 text-slate-600 hover:text-indigo-600 hover:bg-indigo-50 transition-colors cursor-pointer"
                                                    >
                                                        <Pencil className="w-3.5 h-3.5" />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDelete(item)}
                                                        title="Hapus template"
                                                        className="p-1.5 rounded-lg border border-slate-200 text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                    >
                                                        <Trash2 className="w-3.5 h-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}
