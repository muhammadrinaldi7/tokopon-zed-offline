import React, { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import axios from 'axios';
import {
    X,
    Phone,
    Mail,
    MapPin,
    Crown,
    ShoppingBag,
    FileText,
    Copy,
    Check,
    Calendar,
    ExternalLink,
    Save,
    Loader2,
    UserCheck,
    UserMinus,
    CheckCircle2,
    Plus,
    Tag,
    Store,
    Radio,
    Smartphone,
    Globe,
    UserPlus,
    Repeat,
    Clock,
} from 'lucide-react';
import { copyTextToClipboard, getWaFollowUpHint, getWaFollowUpLabel } from '../utils/waFollowUp';

export default function Customer360Drawer({
    mode = 'drawer', // 'panel' (docked 3rd column on desktop) | 'drawer' (slide-over on < xl)
    isOpen,
    onClose,
    customerCrm,
    activeConv,
    onClaimToggle,
    onOpenHandoverModal,
    onOpenClosingModal,
    onCreateNewDeal,
    onNotesSaved,
    onSendContactRequest,
    onFollowUpWa,
    onLinkMekariRoom,
    onToast,
    isSendingContactRequest = false,
}) {
    const { businessUnits = [] } = usePage().props || {};
    const [copiedPhone, setCopiedPhone] = useState(false);
    const [copiedImei, setCopiedImei] = useState(false);
    const [isEditingMekariRoom, setIsEditingMekariRoom] = useState(false);
    const [mekariRoomInput, setMekariRoomInput] = useState('');
    const [isSavingMekariRoom, setIsSavingMekariRoom] = useState(false);
    const [internalNotes, setInternalNotes] = useState(activeConv?.closingNotes || '');
    const [selectedBuId, setSelectedBuId] = useState(
        activeConv?.businessUnitId ? String(activeConv.businessUnitId) : ''
    );
    const [isSavingNotes, setIsSavingNotes] = useState(false);
    const [noteSaved, setNoteSaved] = useState(false);
    const [noteError, setNoteError] = useState('');

    useEffect(() => {
        setInternalNotes(activeConv?.closingNotes || '');
        setSelectedBuId(activeConv?.businessUnitId ? String(activeConv.businessUnitId) : '');
        setNoteSaved(false);
        setNoteError('');
    }, [activeConv?.id, activeConv?.closingNotes, activeConv?.businessUnitId, isOpen]);

    if (!isOpen || !activeConv) return null;

    const handleSaveNotes = async () => {
        if (!activeConv?.id || isSavingNotes) return;
        setIsSavingNotes(true);
        setNoteError('');
        setNoteSaved(false);
        try {
            const res = await axios.post(`/crm/chat/${activeConv.id}/notes`, {
                notes: internalNotes,
                business_unit_id: selectedBuId ? Number(selectedBuId) : null,
            });
            if (res.data?.success) {
                setNoteSaved(true);
                if (onNotesSaved) {
                    onNotesSaved(
                        res.data.notes ?? internalNotes,
                        res.data.businessUnitId ?? (selectedBuId ? Number(selectedBuId) : null),
                        res.data.businessUnitName ?? 'Umum'
                    );
                }
                setTimeout(() => setNoteSaved(false), 3000);
            }
        } catch (err) {
            console.error('Gagal menyimpan catatan CRM internal:', err);
            setNoteError(err.response?.data?.message || 'Gagal menyimpan catatan. Coba lagi.');
        } finally {
            setIsSavingNotes(false);
        }
    };

    const phoneToShow = customerCrm?.phone || activeConv?.userPhone || '';

    const handleCopyPhone = () => {
        if (phoneToShow) {
            navigator.clipboard.writeText(phoneToShow);
            setCopiedPhone(true);
            setTimeout(() => setCopiedPhone(false), 2000);
        }
    };

    const handleCopyImei = (imeiText) => {
        if (!imeiText) return;
        navigator.clipboard.writeText(imeiText);
        setCopiedImei(true);
        setTimeout(() => setCopiedImei(false), 2000);
    };

    const isWonOrLost = activeConv.stageType === 'won' || activeConv.stageType === 'lost';

    const panelContent = (
        <div className="h-full flex flex-col bg-white overflow-hidden">
            {/* Header Panel */}
            <div className="h-14 px-4 border-b border-slate-200/80 flex items-center justify-between bg-white shrink-0">
                <div className="min-w-0">
                    <h3 className="text-xs font-bold uppercase tracking-wider text-slate-800">
                        Info Pelanggan & CRM
                    </h3>
                    <p className="text-[10.5px] text-slate-400 truncate">
                        Kontak, penanganan, catatan & riwayat
                    </p>
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                    title="Tutup panel"
                >
                    <X className="w-4 h-4" />
                </button>
            </div>

            {/* Scrollable Body */}
            <div className="flex-1 overflow-y-auto p-3.5 space-y-3.5">
                {/* 1. Kontak & Aksi Cepat WhatsApp */}
                <section className="p-3 rounded-xl bg-slate-50/70 border border-slate-200/80 space-y-2.5">
                    <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                            <h4 className="text-sm font-bold text-slate-900 truncate">
                                {customerCrm?.fullName || activeConv.userName || 'Pelanggan'}
                            </h4>
                            {customerCrm?.email && (
                                <div className="flex items-center gap-1 text-[11px] text-slate-500 mt-0.5 truncate">
                                    <Mail className="w-3 h-3 text-slate-400 shrink-0" />
                                    <span className="truncate">{customerCrm.email}</span>
                                </div>
                            )}
                        </div>
                        <span
                            className={`text-[10px] font-semibold px-2 py-0.5 rounded-full border shrink-0 ${
                                customerCrm?.hasAccount
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : 'bg-amber-50 text-amber-700 border-amber-200'
                            }`}
                        >
                            {customerCrm?.hasAccount ? 'Member' : 'Guest'}
                        </span>
                    </div>

                    {phoneToShow ? (
                        <div className="space-y-2">
                            <div className="flex items-center justify-between px-2.5 py-1.5 rounded-lg bg-white border border-slate-200">
                                <div className="flex items-center gap-1.5 min-w-0">
                                    <Phone className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                    <span className="text-xs font-mono font-semibold text-slate-800 truncate">
                                        {phoneToShow}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={handleCopyPhone}
                                    className="text-[11px] font-semibold text-slate-500 hover:text-indigo-600 inline-flex items-center gap-1 shrink-0 cursor-pointer"
                                    title="Salin nomor HP"
                                >
                                    {copiedPhone ? (
                                        <>
                                            <Check className="w-3 h-3 text-emerald-600" />
                                            <span className="text-emerald-700">Tersalin</span>
                                        </>
                                    ) : (
                                        <>
                                            <Copy className="w-3 h-3" />
                                            <span>Salin</span>
                                        </>
                                    )}
                                </button>
                            </div>

                            {(activeConv?.waFollowUp || activeConv?.waUrl) && (
                                <div className="space-y-1.5">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            if (onFollowUpWa && activeConv.waFollowUp) {
                                                onFollowUpWa(activeConv.waFollowUp);
                                            } else if (activeConv.waUrl) {
                                                window.open(activeConv.waUrl, '_blank', 'noopener,noreferrer');
                                            }
                                        }}
                                        title={getWaFollowUpHint(activeConv.waFollowUp)}
                                        className="w-full py-2 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
                                    >
                                        <ExternalLink className="w-3.5 h-3.5 shrink-0" />
                                        <span>{getWaFollowUpLabel(activeConv.waFollowUp?.mode, { long: true })}</span>
                                    </button>
                                    {activeConv.waFollowUp && activeConv.waFollowUp.mode !== 'wa_web' && (
                                        <button
                                            type="button"
                                            onClick={async () => {
                                                const ok = await copyTextToClipboard(activeConv.waFollowUp.draftText);
                                                onToast?.(
                                                    ok
                                                        ? 'Draft sapaan disalin! Siap ditempel di Mekari Qontak.'
                                                        : 'Gagal menyalin draft pesan.',
                                                    ok ? 'success' : 'error'
                                                );
                                            }}
                                            className="w-full py-1.5 px-3 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 text-emerald-800 text-[11px] font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                        >
                                            <Copy className="w-3 h-3 shrink-0" />
                                            <span>Salin Draft Sapaan (untuk Mekari)</span>
                                        </button>
                                    )}
                                    {activeConv.waFollowUp && activeConv.waFollowUp.mode !== 'wa_web' && onLinkMekariRoom && (
                                        <div className="pt-0.5 space-y-1.5">
                                            <div className="flex items-center justify-between gap-2 text-[10.5px]">
                                                {activeConv.waFollowUp.qontakRoomId ? (
                                                    <span className="text-emerald-700 font-semibold truncate">
                                                        ✓ Room Mekari terhubung
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-400">
                                                        Room Mekari belum ditautkan
                                                    </span>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setMekariRoomInput(activeConv.waFollowUp.qontakRoomId || '');
                                                        setIsEditingMekariRoom((prev) => !prev);
                                                    }}
                                                    className="text-indigo-600 hover:underline font-bold shrink-0 cursor-pointer"
                                                >
                                                    {isEditingMekariRoom
                                                        ? 'Batal'
                                                        : activeConv.waFollowUp.qontakRoomId
                                                          ? 'Ubah Room'
                                                          : 'Tautkan Room'}
                                                </button>
                                            </div>
                                            {isEditingMekariRoom && (
                                                <form
                                                    onSubmit={async (e) => {
                                                        e.preventDefault();
                                                        if (!mekariRoomInput.trim() || isSavingMekariRoom) return;
                                                        setIsSavingMekariRoom(true);
                                                        try {
                                                            const ok = await onLinkMekariRoom(mekariRoomInput.trim());
                                                            if (ok) {
                                                                setIsEditingMekariRoom(false);
                                                            }
                                                        } finally {
                                                            setIsSavingMekariRoom(false);
                                                        }
                                                    }}
                                                    className="flex items-center gap-1.5"
                                                >
                                                    <input
                                                        type="text"
                                                        value={mekariRoomInput}
                                                        onChange={(e) => setMekariRoomInput(e.target.value)}
                                                        placeholder="Tempel URL inbox-v2?room=... atau UUID"
                                                        className="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-[11px] font-mono text-slate-700 focus:outline-none focus:border-emerald-500"
                                                    />
                                                    <button
                                                        type="submit"
                                                        disabled={isSavingMekariRoom || !mekariRoomInput.trim()}
                                                        className="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-[10.5px] font-bold shrink-0 cursor-pointer"
                                                    >
                                                        {isSavingMekariRoom ? '...' : 'Simpan'}
                                                    </button>
                                                </form>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="space-y-2">
                            <p className="text-[11px] text-slate-400 italic">
                                Nomor HP belum ditautkan pada pelanggan ini.
                            </p>
                            {onSendContactRequest && (
                                <button
                                    type="button"
                                    disabled={isSendingContactRequest}
                                    onClick={onSendContactRequest}
                                    className="w-full py-2 px-3 rounded-lg bg-sky-50 hover:bg-sky-100 border border-sky-200 text-sky-800 text-xs font-bold flex items-center justify-center gap-1.5 transition-colors disabled:opacity-50 cursor-pointer"
                                >
                                    {isSendingContactRequest ? (
                                        <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                    ) : (
                                        <UserPlus className="w-3.5 h-3.5" />
                                    )}
                                    <span>Minta No. WA di Chat</span>
                                </button>
                            )}
                        </div>
                    )}

                    {customerCrm?.address && (
                        <div className="pt-2 border-t border-slate-200/70 flex items-start gap-1.5 text-[11px] text-slate-600">
                            <MapPin className="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" />
                            <span className="leading-relaxed">{customerCrm.address}</span>
                        </div>
                    )}
                </section>

                {/* 1.2 Produk / Unit Second yang Sedang Ditanyakan */}
                {activeConv?.product && (
                    <section className="p-3 rounded-xl bg-amber-50/40 border border-amber-200/80 space-y-2">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-amber-900 inline-flex items-center gap-1">
                                <ShoppingBag className="w-3 h-3 text-amber-700" />
                                <span>Unit / Produk Ditanyakan</span>
                            </span>
                            {activeConv.product.unit_code && (
                                <span className="px-1.5 py-0.2 rounded bg-white border border-indigo-200 font-mono text-[10px] font-bold text-indigo-700">
                                    {activeConv.product.unit_code}
                                </span>
                            )}
                        </div>
                        <div className="flex items-start gap-2.5">
                            <img
                                src={activeConv.product.thumbnail || '/images/placeholder-product.png'}
                                alt={activeConv.product.name}
                                className="w-11 h-11 rounded-lg object-cover border border-amber-100 bg-white shrink-0"
                            />
                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-bold text-slate-900 leading-snug">
                                    {activeConv.product.name}
                                </p>
                                <p className="text-xs font-extrabold text-emerald-700 mt-0.5">
                                    {activeConv.product.price}
                                </p>
                            </div>
                        </div>
                        {(activeConv.product.imei || activeConv.product.masked_imei) ? (
                            <div className="flex items-center justify-between px-2.5 py-1.5 rounded-lg bg-white border border-amber-200">
                                <div className="min-w-0">
                                    <span className="text-[9.5px] text-slate-400 block">IMEI Unit</span>
                                    <span className="text-xs font-mono font-bold text-slate-900 truncate block">
                                        {activeConv.product.imei || activeConv.product.masked_imei}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => handleCopyImei(activeConv.product.imei || activeConv.product.masked_imei)}
                                    className="text-[11px] font-semibold text-amber-700 hover:text-indigo-600 inline-flex items-center gap-1 shrink-0 cursor-pointer"
                                    title="Salin IMEI"
                                >
                                    {copiedImei ? (
                                        <>
                                            <Check className="w-3 h-3 text-emerald-600" />
                                            <span className="text-emerald-700">Tersalin</span>
                                        </>
                                    ) : (
                                        <>
                                            <Copy className="w-3 h-3" />
                                            <span>Salin</span>
                                        </>
                                    )}
                                </button>
                            </div>
                        ) : activeConv.product.isSecond ? (
                            <p className="text-[10.5px] text-amber-800 bg-white/80 px-2 py-1 rounded border border-amber-200/70">
                                Pelanggan membuka halaman SKU umum (belum memilih IMEI spesifik).
                            </p>
                        ) : null}
                        {(activeConv.product.warehouseName || activeConv.product.batteryHealth) && (
                            <div className="flex items-center gap-2 flex-wrap text-[10.5px] text-slate-600">
                                {activeConv.product.warehouseName && (
                                    <span className="px-1.5 py-0.5 rounded bg-white border border-slate-200 font-medium">
                                        Gudang: <strong>{activeConv.product.warehouseName}</strong>
                                    </span>
                                )}
                                {activeConv.product.batteryHealth && (
                                    <span className="px-1.5 py-0.5 rounded bg-sky-50 border border-sky-200 text-sky-700 font-semibold">
                                        BH {activeConv.product.batteryHealth}
                                    </span>
                                )}
                            </div>
                        )}
                    </section>
                )}

                {/* 1.5 Sumber & Jangkauan Pengunjung (UTM Iklan / Channel / Perangkat) */}
                {activeConv?.attribution &&
                    (activeConv.attribution.source ||
                        activeConv.attribution.utmSource ||
                        activeConv.attribution.utmCampaign ||
                        activeConv.attribution.deviceType ||
                        activeConv.attribution.landingPage) && (
                        <section className="p-3 rounded-xl bg-indigo-50/45 border border-indigo-200/70 space-y-2">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-[10.5px] font-bold uppercase tracking-wider text-indigo-800 inline-flex items-center gap-1">
                                    <Radio className="w-3 h-3 text-indigo-600" />
                                    <span>Sumber & Jangkauan</span>
                                </span>
                                {activeConv.attribution.deviceType && (
                                    <span className="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-white text-slate-600 border border-indigo-100">
                                        <Smartphone className="w-2.5 h-2.5 text-indigo-500" />
                                        {activeConv.attribution.deviceType.replace('_', ' ')}
                                    </span>
                                )}
                            </div>

                            <div className="flex flex-wrap gap-1.5 text-[10.5px]">
                                {activeConv.attribution.source && (
                                    <span className="px-2 py-0.5 rounded-md bg-white border border-indigo-200/80 text-indigo-700 font-semibold">
                                        Channel: {activeConv.attribution.source}
                                    </span>
                                )}
                                {activeConv.attribution.utmSource && (
                                    <span className="px-2 py-0.5 rounded-md bg-indigo-600 text-white font-semibold">
                                        UTM: {activeConv.attribution.utmSource}
                                        {activeConv.attribution.utmMedium
                                            ? ` / ${activeConv.attribution.utmMedium}`
                                            : ''}
                                    </span>
                                )}
                                {activeConv.attribution.utmCampaign && (
                                    <span className="px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-amber-800 font-semibold">
                                        Campaign: {activeConv.attribution.utmCampaign}
                                    </span>
                                )}
                                {activeConv.attribution.utmContent && (
                                    <span className="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-slate-600 font-medium">
                                        Konten: {activeConv.attribution.utmContent}
                                    </span>
                                )}
                            </div>

                            {activeConv.attribution.landingPage && (
                                <a
                                    href={activeConv.attribution.landingPage}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="flex items-center gap-1 text-[10.5px] text-indigo-700 hover:underline truncate"
                                    title={activeConv.attribution.landingPage}
                                >
                                    <Globe className="w-3 h-3 shrink-0" />
                                    <span className="truncate">
                                        {activeConv.attribution.landingPage}
                                    </span>
                                </a>
                            )}
                        </section>
                    )}

                {/* 2. Penanganan CS & Pipeline CRM */}
                <section className="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2.5">
                    <div className="flex items-center justify-between">
                        <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-500">
                            Penanganan & Pipeline
                        </span>
                        {activeConv?.stageName && (
                            <a
                                href="/crm/pipeline"
                                className={`inline-flex items-center gap-1 text-[10px] font-semibold px-2 py-0.5 rounded-full border ${
                                    activeConv.stageType === 'won'
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : activeConv.stageType === 'lost'
                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                        : 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                }`}
                                title="Buka papan CRM Sales Pipeline"
                            >
                                <Tag className="w-2.5 h-2.5" />
                                <span>{activeConv.stageName}</span>
                            </a>
                        )}
                    </div>

                    {/* Status Handle CS */}
                    <div className="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg bg-slate-50 border border-slate-200/70 text-xs">
                        <div className="min-w-0">
                            <span className="text-[10px] text-slate-400 block">Ditangani oleh</span>
                            <span
                                className={`font-semibold truncate block ${
                                    activeConv.assignedToName ? 'text-slate-800' : 'text-amber-700'
                                }`}
                            >
                                {activeConv.assignedToName
                                    ? activeConv.isAssignedToMe
                                        ? `${activeConv.assignedToName} (Saya)`
                                        : activeConv.assignedToName
                                    : 'Belum Diambil CS'}
                            </span>
                        </div>

                        {activeConv.isAssignedToMe ? (
                            <button
                                type="button"
                                onClick={() => onClaimToggle?.('release')}
                                className="px-2 py-1 rounded-md border border-slate-200 bg-white hover:bg-amber-50 hover:border-amber-200 hover:text-amber-700 text-slate-600 text-[11px] font-semibold inline-flex items-center gap-1 shrink-0 cursor-pointer"
                            >
                                <UserMinus className="w-3 h-3" />
                                <span>Lepas</span>
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={() => onClaimToggle?.('claim')}
                                className="px-2.5 py-1 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-semibold inline-flex items-center gap-1 shrink-0 cursor-pointer"
                            >
                                <UserCheck className="w-3 h-3" />
                                <span>{activeConv.assignedToName ? 'Ambil Alih' : 'Ambil'}</span>
                            </button>
                        )}
                    </div>

                    {activeConv?.nextFollowUpLabel && (
                        <div className="flex items-center gap-1.5 text-[11px] font-medium text-amber-700 bg-amber-50 px-2.5 py-1.5 rounded-lg border border-amber-200/70">
                            <Calendar className="w-3.5 h-3.5 shrink-0" />
                            <span>Follow-Up: {activeConv.nextFollowUpLabel}</span>
                        </div>
                    )}

                    {/* Quick Closing / New Deal CTA */}
                    <div className="flex items-center gap-1.5">
                        {!isWonOrLost ? (
                            <button
                                type="button"
                                onClick={onOpenClosingModal}
                                className="flex-1 py-1.5 px-2.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-700 text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                            >
                                <CheckCircle2 className="w-3.5 h-3.5" />
                                <span>Catat Closing / Status</span>
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={onCreateNewDeal}
                                className="flex-1 py-1.5 px-2.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-indigo-700 text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                            >
                                <Plus className="w-3.5 h-3.5" />
                                <span>Buka Transaksi Baru</span>
                            </button>
                        )}
                    </div>
                </section>

                {/* 3. Label Unit Usaha & Catatan Internal CS */}
                <section className="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2.5">
                    <div className="flex items-center gap-1.5">
                        <FileText className="w-3.5 h-3.5 text-slate-500" />
                        <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-700">
                            Label Toko & Catatan Internal
                        </span>
                    </div>

                    <div>
                        <label className="flex items-center gap-1 text-[10px] font-semibold uppercase text-slate-500 mb-1">
                            <Store className="w-3 h-3" />
                            <span>Unit Usaha (Toko)</span>
                        </label>
                        <select
                            value={selectedBuId}
                            onChange={(e) => {
                                setSelectedBuId(e.target.value);
                                if (noteSaved) setNoteSaved(false);
                            }}
                            className="w-full px-2.5 py-1.5 text-xs font-medium bg-slate-50 border border-slate-200 rounded-lg text-slate-800 outline-none focus:bg-white focus:border-indigo-500"
                        >
                            <option value="">Umum / Belum Ditandai</option>
                            {businessUnits.map((bu) => (
                                <option key={bu.id} value={bu.id}>
                                    {bu.name} {bu.is_second ? '(Second)' : '(Retail)'}
                                </option>
                            ))}
                        </select>
                    </div>

                    <textarea
                        rows={3}
                        value={internalNotes}
                        onChange={(e) => {
                            setInternalNotes(e.target.value);
                            if (noteSaved) setNoteSaved(false);
                        }}
                        placeholder="Catatan khusus staf CS & Admin (tidak terlihat pelanggan)..."
                        className="w-full p-2.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500/30 outline-none transition-all"
                    />

                    {noteError && (
                        <p className="text-[11px] font-medium text-rose-600">{noteError}</p>
                    )}

                    <div className="flex items-center justify-between gap-2">
                        <span className="text-[11px] font-medium text-emerald-600 truncate">
                            {noteSaved ? 'Tersimpan & sinkron' : ''}
                        </span>
                        <button
                            type="button"
                            onClick={handleSaveNotes}
                            disabled={isSavingNotes || !activeConv?.id}
                            className="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shrink-0"
                        >
                            {isSavingNotes ? (
                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                            ) : (
                                <Save className="w-3.5 h-3.5" />
                            )}
                            <span>{isSavingNotes ? 'Menyimpan...' : 'Simpan'}</span>
                        </button>
                    </div>
                </section>

                {/* 3.5 Riwayat Handle & Shift CS */}
                <section className="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-1.5 min-w-0">
                            <Clock className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-700 truncate">
                                Riwayat Handle &amp; Shift
                            </span>
                        </div>
                        <button
                            type="button"
                            onClick={() => onOpenHandoverModal?.()}
                            className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200/70 text-[10px] font-bold transition-colors cursor-pointer shrink-0"
                        >
                            <Repeat className="w-3 h-3" />
                            <span>Oper Shift</span>
                        </button>
                    </div>

                    <div className="p-2 rounded-lg bg-slate-50 border border-slate-200/70 text-[11px] flex items-center justify-between gap-2">
                        <span className="text-slate-500">Handle aktif:</span>
                        <span className="font-bold text-slate-900 truncate">
                            {activeConv?.assignedToName || 'Belum ditangani'}
                        </span>
                    </div>

                    {Array.isArray(activeConv?.assignmentHistory) && activeConv.assignmentHistory.length > 0 ? (
                        <div className="space-y-1.5 max-h-44 overflow-y-auto pr-0.5">
                            {[...activeConv.assignmentHistory].reverse().map((log) => {
                                const badgeClass =
                                    log.action === 'released'
                                        ? 'bg-amber-100 text-amber-800'
                                        : log.action === 'transferred'
                                        ? 'bg-indigo-100 text-indigo-700'
                                        : log.action === 'taken_over'
                                        ? 'bg-violet-100 text-violet-700'
                                        : 'bg-emerald-100 text-emerald-800';
                                const label =
                                    log.action === 'released'
                                        ? 'Lepas'
                                        : log.action === 'transferred'
                                        ? 'Oper Shift'
                                        : log.action === 'taken_over'
                                        ? 'Ambil Alih'
                                        : 'Ambil';

                                return (
                                    <div
                                        key={log.id}
                                        className="p-2 rounded-lg bg-slate-50/80 border border-slate-200/60 text-[11px] space-y-0.5"
                                    >
                                        <div className="flex items-center justify-between gap-1.5">
                                            <span className={`px-1.5 py-0.2 rounded text-[9.5px] font-bold ${badgeClass}`}>
                                                {label}
                                            </span>
                                            <span className="text-[10px] text-slate-400 shrink-0">
                                                {log.dateLabel || log.time}
                                            </span>
                                        </div>
                                        <p className="text-[11px] font-medium text-slate-700 leading-snug">
                                            {log.summary}
                                        </p>
                                        {log.note && (
                                            <p className="text-[10px] text-slate-500 italic">
                                                &ldquo;{log.note}&rdquo;
                                            </p>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <p className="text-[11px] text-slate-400 italic">
                            Belum ada riwayat ambil atau oper handle pada percakapan ini.
                        </p>
                    )}
                </section>

                {/* 4. Riwayat Multi-Closing CRM */}
                {Array.isArray(activeConv?.dealHistory) && activeConv.dealHistory.length > 0 && (
                    <section className="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-600">
                                Riwayat Closing CRM
                            </span>
                            {activeConv.wonCount > 0 && (
                                <span className="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded-md border border-emerald-200">
                                    {activeConv.wonCount}x WON • {activeConv.formattedTotalWonAmount}
                                </span>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            {activeConv.dealHistory.map((d) => (
                                <div
                                    key={d.id}
                                    className="p-2 rounded-lg bg-slate-50 border border-slate-200/70 text-[11px] flex items-start justify-between gap-2"
                                >
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-1.5 flex-wrap">
                                            <span
                                                className={`px-1.5 py-0.2 rounded text-[10px] font-bold ${
                                                    d.stageType === 'won'
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : d.stageType === 'lost'
                                                        ? 'bg-rose-100 text-rose-700'
                                                        : 'bg-indigo-100 text-indigo-700'
                                                }`}
                                            >
                                                {d.stageName}
                                            </span>
                                            <span className="text-[10px] text-slate-500">
                                                {d.wonByName}
                                            </span>
                                            {d.orderNumber && (
                                                <span className="px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200/80 font-mono text-[9.5px] font-bold">
                                                    #{d.orderNumber}
                                                </span>
                                            )}
                                        </div>
                                        {d.stageType === 'lost' && d.lostReason && (
                                            <p className="text-[10px] font-semibold text-rose-700 mt-0.5">
                                                Alasan: {d.lostReason}
                                            </p>
                                        )}
                                        {d.productName && (
                                            <p className="text-[10px] font-medium text-indigo-700 mt-0.5 truncate">
                                                {d.productName}
                                            </p>
                                        )}
                                        {d.notes && (
                                            <p className="text-[10.5px] text-slate-600 mt-1 line-clamp-2">
                                                {d.notes}
                                            </p>
                                        )}
                                        <div className="text-[10px] text-slate-400 mt-0.5">
                                            {d.closedAt}
                                        </div>
                                    </div>
                                    <span className="font-mono font-bold text-slate-900 shrink-0">
                                        {d.formattedAmount}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {/* 5. Ringkasan Loyalitas & Poin */}
                <section className="p-3 rounded-xl bg-amber-50/50 border border-amber-200/80 space-y-2">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-1.5">
                            <Crown className="w-3.5 h-3.5 text-amber-600" />
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-amber-900">
                                Loyalitas Member
                            </span>
                        </div>
                        <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white">
                            {customerCrm?.loyalty?.tier || 'BRONZE'}
                        </span>
                    </div>

                    <div className="grid grid-cols-2 gap-2">
                        <div className="p-2 rounded-lg bg-white border border-amber-200/70">
                            <span className="text-[10px] text-slate-500 block">Saldo Poin</span>
                            <span className="text-xs font-extrabold text-amber-700 block mt-0.5">
                                {(customerCrm?.loyalty?.pointsBalance || 0).toLocaleString('id-ID')} pt
                            </span>
                        </div>
                        <div className="p-2 rounded-lg bg-white border border-amber-200/70">
                            <span className="text-[10px] text-slate-500 block">Total Belanja</span>
                            <span className="text-xs font-extrabold text-slate-900 block mt-0.5 truncate">
                                {customerCrm?.loyalty?.formattedTotalSpend || 'Rp 0'}
                            </span>
                        </div>
                    </div>
                </section>

                {/* 6. Pesanan Terakhir */}
                <section className="p-3 rounded-xl bg-white border border-slate-200/80 space-y-2">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-1.5">
                            <ShoppingBag className="w-3.5 h-3.5 text-indigo-600" />
                            <span className="text-[10.5px] font-bold uppercase tracking-wider text-slate-700">
                                Pesanan Terakhir
                            </span>
                        </div>
                        <span className="text-[10px] text-slate-400 font-semibold">
                            {customerCrm?.totalOrdersCount || 0} Order
                        </span>
                    </div>

                    {customerCrm?.recentOrders && customerCrm.recentOrders.length > 0 ? (
                        <div className="space-y-1.5">
                            {customerCrm.recentOrders.map((order) => (
                                <div
                                    key={order.id}
                                    className="p-2 rounded-lg bg-slate-50 border border-slate-200/70"
                                >
                                    <div className="flex items-center justify-between text-[11px]">
                                        <span className="font-mono font-bold text-slate-800">
                                            {order.orderNumber}
                                        </span>
                                        <span className="text-[10px] text-slate-400">
                                            {order.date}
                                        </span>
                                    </div>
                                    <p className="text-[11px] text-slate-600 truncate mt-0.5">
                                        {order.firstItemName}
                                        {order.itemCount > 1
                                            ? ` (+${order.itemCount - 1} item)`
                                            : ''}
                                    </p>
                                    <div className="flex items-center justify-between mt-1 pt-1 border-t border-slate-200/60">
                                        <span className="text-[11px] font-bold text-indigo-600">
                                            {order.grandTotal}
                                        </span>
                                        <span className="text-[9.5px] font-bold uppercase px-1.5 py-0.2 rounded bg-indigo-50 text-indigo-700">
                                            {order.status}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="text-[11px] text-slate-400 italic">
                            Belum ada riwayat pesanan.
                        </p>
                    )}
                </section>
            </div>
        </div>
    );

    if (mode === 'panel') {
        return panelContent;
    }

    return (
        <div className="fixed inset-0 z-50 overflow-hidden flex justify-end xl:hidden">
            <div
                className="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px]"
                onClick={onClose}
            />
            <div className="relative w-full max-w-sm bg-white shadow-2xl h-full z-10">
                {panelContent}
            </div>
        </div>
    );
}
