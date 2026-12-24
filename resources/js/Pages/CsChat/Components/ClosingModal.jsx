import React, { useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
    X,
    CheckCircle2,
    Clock,
    XCircle,
    Loader2,
    AlertTriangle,
    Store,
    Receipt,
    Search,
    Package,
    Calendar,
    Flame,
    Tag,
    Check,
    Sparkles,
} from 'lucide-react';
import axios from 'axios';

const DEFAULT_LOST_REASONS = [
    'Harga terlalu tinggi',
    'Stok / varian kosong',
    'Estimasi Trade-In tidak cocok',
    'Beli di toko lain',
    'Belum ada budget / tunda dulu',
    'Tidak ada respon (Ghosting)',
    'Lainnya',
];

const INTEREST_OPTIONS = [
    { value: 'new', label: 'Unit Baru' },
    { value: 'second', label: 'Unit Second' },
    { value: 'trade_in', label: 'Tukar Tambah' },
    { value: 'other', label: 'Lainnya' },
];

const TEMPERATURE_OPTIONS = [
    { value: 'cold', label: 'Cold', activeClass: 'bg-sky-50 border-sky-400 text-sky-800' },
    { value: 'warm', label: 'Warm', activeClass: 'bg-amber-50 border-amber-400 text-amber-800' },
    { value: 'hot', label: 'Hot', activeClass: 'bg-rose-50 border-rose-400 text-rose-800' },
];

function formatDigitsToIdr(digits) {
    if (!digits) return '';
    const num = Number(digits);
    if (!Number.isFinite(num) || num <= 0) return '';
    return num.toLocaleString('id-ID');
}

function toDatetimeLocalValue(date) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function normalizeProductContext(prod) {
    if (!prod || !prod.id) return null;
    const rawNum = prod.numericPrice ?? (typeof prod.price === 'number' ? prod.price : null);
    const parsedFromString =
        rawNum === null && typeof prod.price === 'string'
            ? Number(prod.price.replace(/[^0-9]/g, ''))
            : Number(rawNum || 0);
    const numericPrice = Number.isFinite(parsedFromString) && parsedFromString > 0 ? parsedFromString : 0;
    return {
        id: Number(prod.id),
        name: prod.name || 'Produk',
        formattedPrice:
            prod.formatted_price ||
            (numericPrice > 0 ? `Rp ${numericPrice.toLocaleString('id-ID')}` : ''),
        numericPrice,
        isSecond: Boolean(prod.is_second ?? prod.isSecond),
    };
}

export default function ClosingModal({
    isOpen,
    onClose,
    activeConv,
    customerCrm = null,
    selectedProduct = null,
    lostReasons = [],
    onClosingSuccess,
}) {
    const { businessUnits = [] } = usePage().props || {};
    const availableLostReasons = lostReasons.length > 0 ? lostReasons : DEFAULT_LOST_REASONS;

    const [status, setStatus] = useState('deal');
    const [amountDigits, setAmountDigits] = useState('');
    const [notes, setNotes] = useState('');
    const [businessUnitId, setBusinessUnitId] = useState('');
    const [interestType, setInterestType] = useState('new');
    const [lostReason, setLostReason] = useState('');
    const [temperature, setTemperature] = useState('warm');
    const [nextFollowUpAt, setNextFollowUpAt] = useState('');

    // Produk yang Deal
    const [dealProduct, setDealProduct] = useState(null);
    const [showProductSearch, setShowProductSearch] = useState(false);
    const [productQuery, setProductQuery] = useState('');
    const [productResults, setProductResults] = useState([]);
    const [isSearchingProducts, setIsSearchingProducts] = useState(false);

    // Penghubung Nota / Order
    const [linkedOrder, setLinkedOrder] = useState(null);
    const [showOrderSearch, setShowOrderSearch] = useState(false);
    const [orderQuery, setOrderQuery] = useState('');
    const [orderResults, setOrderResults] = useState([]);
    const [isSearchingOrders, setIsSearchingOrders] = useState(false);

    const [isSaving, setIsSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');
    const [duplicateWarning, setDuplicateWarning] = useState('');

    const recentOrders = useMemo(
        () => (Array.isArray(customerCrm?.recentOrders) ? customerCrm.recentOrders : []),
        [customerCrm?.recentOrders]
    );

    // Selalu reset form ke kondisi bersih setiap kali modal dibuka untuk transaksi baru
    useEffect(() => {
        if (!isOpen) return;

        const initialProduct = normalizeProductContext(selectedProduct || activeConv?.product);
        const initialBuId = activeConv?.businessUnitId ? String(activeConv.businessUnitId) : '';
        const matchedBu = businessUnits.find((bu) => String(bu.id) === initialBuId);
        const detectedInterest =
            activeConv?.leadInterestType ||
            (initialProduct?.isSecond || matchedBu?.is_second ? 'second' : 'new');

        setStatus('deal');
        setAmountDigits('');
        setNotes('');
        setBusinessUnitId(initialBuId);
        setInterestType(detectedInterest);
        setLostReason('');
        setTemperature(activeConv?.leadTemperature || 'warm');
        setNextFollowUpAt(activeConv?.nextFollowUpAt || '');
        setDealProduct(initialProduct);
        setShowProductSearch(false);
        setProductQuery('');
        setProductResults([]);
        setLinkedOrder(null);
        setShowOrderSearch(false);
        setOrderQuery('');
        setOrderResults([]);
        setErrorMsg('');
        setDuplicateWarning('');
    }, [isOpen, activeConv?.id, activeConv?.leadId, activeConv?.businessUnitId]);

    // Debounced search produk untuk mengganti produk yang deal
    useEffect(() => {
        if (!isOpen || !showProductSearch) return;
        const timer = setTimeout(async () => {
            setIsSearchingProducts(true);
            try {
                const res = await axios.get('/crm/chat/search-products', {
                    params: {
                        q: productQuery,
                        mode: 'sku',
                        business_unit_id: businessUnitId || undefined,
                    },
                });
                setProductResults(Array.isArray(res.data) ? res.data.slice(0, 6) : []);
            } catch {
                setProductResults([]);
            } finally {
                setIsSearchingProducts(false);
            }
        }, 280);
        return () => clearTimeout(timer);
    }, [isOpen, showProductSearch, productQuery, businessUnitId]);

    // Debounced search nota / order sistem (POS & Online)
    useEffect(() => {
        if (!isOpen || !showOrderSearch) return;
        const timer = setTimeout(async () => {
            setIsSearchingOrders(true);
            try {
                const res = await axios.get('/crm/chat/search-orders', {
                    params: {
                        q: orderQuery,
                        business_unit_id: businessUnitId || undefined,
                        user_id: activeConv?.userId || undefined,
                    },
                });
                setOrderResults(Array.isArray(res.data?.orders) ? res.data.orders : []);
            } catch {
                setOrderResults([]);
            } finally {
                setIsSearchingOrders(false);
            }
        }, 280);
        return () => clearTimeout(timer);
    }, [isOpen, showOrderSearch, orderQuery, businessUnitId, activeConv?.userId]);

    if (!isOpen || !activeConv) return null;

    const numericAmount = amountDigits ? Number(amountDigits) : 0;

    const handleSelectOrder = (order) => {
        setLinkedOrder(order);
        setShowOrderSearch(false);
        setOrderQuery('');
        setErrorMsg('');

        const orderTotal = Number(order.numericGrandTotal || 0);
        if (!amountDigits && orderTotal > 0) {
            setAmountDigits(String(Math.round(orderTotal)));
        }
        if (!businessUnitId && order.businessUnitId) {
            setBusinessUnitId(String(order.businessUnitId));
        }
    };

    const setQuickFollowUp = (daysAhead, hour = 10) => {
        const d = new Date();
        d.setDate(d.getDate() + daysAhead);
        d.setHours(hour, 0, 0, 0);
        setNextFollowUpAt(toDatetimeLocalValue(d));
    };

    const submitClosing = async (forceDuplicate = false) => {
        setErrorMsg('');

        if (status === 'deal') {
            if (!businessUnitId) {
                setErrorMsg('Pilih Unit Usaha / Toko terlebih dahulu untuk transaksi Deal.');
                return;
            }
            if (!numericAmount || numericAmount <= 0) {
                setErrorMsg('Nominal omset closing wajib diisi lebih dari Rp 0 untuk status Deal.');
                return;
            }
        }

        if (status === 'lost' && !lostReason) {
            setErrorMsg('Pilih alasan batal (Lost) terlebih dahulu.');
            return;
        }

        setIsSaving(true);
        if (!forceDuplicate) {
            setDuplicateWarning('');
        }

        try {
            const payload = {
                status,
                amount: status === 'deal' ? numericAmount : 0,
                notes,
                business_unit_id: businessUnitId ? Number(businessUnitId) : null,
                interest_type: interestType || null,
                product_accurate_id: dealProduct?.id || null,
                order_id: status === 'deal' && linkedOrder?.id ? Number(linkedOrder.id) : null,
                lost_reason: status === 'lost' ? lostReason : null,
                next_follow_up_at: status === 'follow_up' ? (nextFollowUpAt || null) : null,
                temperature: status === 'follow_up' ? temperature : null,
                force_duplicate: forceDuplicate,
            };

            const res = await axios.post(`/crm/chat/${activeConv.id}/closing`, payload);

            if (res.data?.success) {
                onClosingSuccess(status, status === 'deal' ? numericAmount : 0, res.data);
                onClose();
            }
        } catch (err) {
            const code = err.response?.data?.code;
            const valErrors = err.response?.data?.errors;
            const firstValErr = valErrors ? valErrors[Object.keys(valErrors)[0]]?.[0] : null;
            const msg = firstValErr || err.response?.data?.message || 'Gagal menyimpan status closing.';
            if (code === 'DUPLICATE_CLOSING') {
                setDuplicateWarning(msg);
            } else {
                setErrorMsg(msg);
            }
        } finally {
            setIsSaving(false);
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        await submitClosing(false);
    };

    const notesPlaceholder =
        status === 'deal'
            ? 'Detail unit terjual, warna, bonus, atau metode pembayaran...'
            : status === 'follow_up'
            ? 'Poin penting yang perlu di-follow up nanti...'
            : 'Keterangan tambahan mengenai alasan batal...';

    return (
        <div className="fixed inset-0 z-50 overflow-hidden flex items-center justify-center p-4 animate-in fade-in duration-200">
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs transition-opacity"
                onClick={onClose}
            />

            {/* Modal Dialog */}
            <div className="relative w-full max-w-lg bg-white rounded-3xl shadow-2xl z-10 flex flex-col max-h-[90vh] overflow-hidden animate-in zoom-in-95 duration-200">
                {/* Header */}
                <div className="px-6 py-4 flex items-center justify-between border-b border-slate-100 shrink-0">
                    <div>
                        <h3 className="text-base font-extrabold text-slate-900">
                            Tag Status Closing Chat
                        </h3>
                        <p className="text-xs text-slate-400">
                            Pencatatan konversi penjualan, follow-up, &amp; rekonsiliasi nota
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Scrollable Body */}
                <form id="closing-form" onSubmit={handleSubmit} className="flex-1 overflow-y-auto px-6 py-4 space-y-4">
                    {activeConv.wonCount > 0 && (
                        <div className="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-900 leading-relaxed">
                            <strong>Multi-Closing Aktif:</strong> Customer ini sudah memiliki{' '}
                            <strong>{activeConv.wonCount} transaksi WON</strong> ({activeConv.formattedTotalWonAmount || ''}).
                            Menyimpan Deal baru akan tercatat sebagai <strong>transaksi terpisah</strong> atas nama Anda tanpa menimpa closing sebelumnya.
                        </div>
                    )}

                    {errorMsg && (
                        <div className="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-800 flex items-start gap-2">
                            <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
                            <span>{errorMsg}</span>
                        </div>
                    )}

                    {duplicateWarning && (
                        <div className="p-3 rounded-2xl bg-amber-50 border border-amber-300 text-xs text-amber-900 space-y-2.5">
                            <div className="flex items-start gap-2 font-semibold">
                                <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <span>{duplicateWarning}</span>
                            </div>
                            <div className="flex justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={() => setDuplicateWarning('')}
                                    className="px-3 py-1.5 rounded-xl bg-white border border-amber-300 text-amber-900 text-[11px] font-bold cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    disabled={isSaving}
                                    onClick={() => submitClosing(true)}
                                    className="px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold cursor-pointer"
                                >
                                    Ya, Tetap Simpan
                                </button>
                            </div>
                        </div>
                    )}

                    {/* Status Radio Chips */}
                    <div className="grid grid-cols-3 gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                setStatus('deal');
                                setErrorMsg('');
                            }}
                            className={`p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition-all cursor-pointer ${
                                status === 'deal'
                                    ? 'bg-emerald-50 border-emerald-400 text-emerald-800 shadow-2xs'
                                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            <CheckCircle2 className="w-5 h-5 text-emerald-600" />
                            <span>Deal 🎉</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => {
                                setStatus('follow_up');
                                setErrorMsg('');
                            }}
                            className={`p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition-all cursor-pointer ${
                                status === 'follow_up'
                                    ? 'bg-blue-50 border-blue-400 text-blue-800 shadow-2xs'
                                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            <Clock className="w-5 h-5 text-blue-600" />
                            <span>Follow Up</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => {
                                setStatus('lost');
                                setErrorMsg('');
                            }}
                            className={`p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition-all cursor-pointer ${
                                status === 'lost'
                                    ? 'bg-rose-50 border-rose-400 text-rose-800 shadow-2xs'
                                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            <XCircle className="w-5 h-5 text-rose-600" />
                            <span>Batal (Lost)</span>
                        </button>
                    </div>

                    {/* Unit Usaha + Jenis Transaksi */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="text-[11px] font-bold text-slate-700 uppercase mb-1 flex items-center gap-1">
                                <Store className="w-3.5 h-3.5 text-indigo-600" />
                                <span>
                                    Unit Usaha / Toko{' '}
                                    {status === 'deal' && <span className="text-rose-500">*</span>}
                                </span>
                            </label>
                            <select
                                value={businessUnitId}
                                onChange={(e) => setBusinessUnitId(e.target.value)}
                                className="w-full p-2.5 text-xs font-bold bg-slate-100 border border-slate-200 rounded-xl text-slate-800 outline-none focus:bg-white focus:border-indigo-500"
                            >
                                <option value="">
                                    {status === 'deal' ? '-- Wajib Pilih Toko --' : 'Umum / Belum Ditentukan'}
                                </option>
                                {businessUnits.map((bu) => (
                                    <option key={bu.id} value={bu.id}>
                                        {bu.name} {bu.is_second ? '(Second)' : '(Baru / Retail)'}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="text-[11px] font-bold text-slate-700 uppercase mb-1 flex items-center gap-1">
                                <Tag className="w-3.5 h-3.5 text-indigo-600" />
                                <span>Jenis Transaksi</span>
                            </label>
                            <select
                                value={interestType}
                                onChange={(e) => setInterestType(e.target.value)}
                                className="w-full p-2.5 text-xs font-bold bg-slate-100 border border-slate-200 rounded-xl text-slate-800 outline-none focus:bg-white focus:border-indigo-500"
                            >
                                {INTEREST_OPTIONS.map((opt) => (
                                    <option key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {/* === KHUSUS STATUS DEAL === */}
                    {status === 'deal' && (
                        <div className="space-y-3.5 pt-1">
                            {/* Nominal Omset Closing */}
                            <div>
                                <div className="flex items-center justify-between gap-2 mb-1">
                                    <label className="text-[11px] font-bold text-slate-700 uppercase">
                                        Nominal Omset Closing (Rp) <span className="text-rose-500">*</span>
                                    </label>
                                    {dealProduct?.numericPrice > 0 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setAmountDigits(String(Math.round(dealProduct.numericPrice)))
                                            }
                                            className="inline-flex items-center gap-1 text-[10.5px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer"
                                        >
                                            <Sparkles className="w-3 h-3" />
                                            <span>Pakai harga produk ({dealProduct.formattedPrice})</span>
                                        </button>
                                    )}
                                </div>
                                <div className="relative">
                                    <span className="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
                                        Rp
                                    </span>
                                    <input
                                        type="text"
                                        inputMode="numeric"
                                        value={formatDigitsToIdr(amountDigits)}
                                        onChange={(e) => {
                                            const onlyDigits = e.target.value.replace(/[^0-9]/g, '');
                                            setAmountDigits(onlyDigits);
                                        }}
                                        placeholder="14.500.000"
                                        className="w-full pl-9 pr-3 py-2.5 text-sm bg-slate-100 border border-slate-200 rounded-xl font-bold font-mono text-slate-900 focus:bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>
                            </div>

                            {/* Produk yang Deal */}
                            <div className="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-[11px] font-bold text-slate-700 uppercase flex items-center gap-1.5">
                                        <Package className="w-3.5 h-3.5 text-indigo-600" />
                                        <span>Produk Deal (Opsional)</span>
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setShowProductSearch((v) => !v)}
                                        className="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer"
                                    >
                                        {showProductSearch ? 'Tutup Cari' : dealProduct ? 'Ganti Produk' : '+ Pilih Produk'}
                                    </button>
                                </div>

                                {dealProduct ? (
                                    <div className="flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl bg-white border border-slate-200">
                                        <div className="min-w-0">
                                            <div className="text-xs font-bold text-slate-900 truncate">
                                                {dealProduct.name}
                                            </div>
                                            {dealProduct.formattedPrice && (
                                                <div className="text-[10.5px] font-mono font-semibold text-indigo-600">
                                                    {dealProduct.formattedPrice}
                                                </div>
                                            )}
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => setDealProduct(null)}
                                            className="text-slate-400 hover:text-rose-600 p-1 cursor-pointer shrink-0"
                                            title="Lepas produk"
                                        >
                                            <X className="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                ) : (
                                    !showProductSearch && (
                                        <p className="text-[11px] text-slate-400">
                                            Belum ada produk dipilih. Klik &ldquo;+ Pilih Produk&rdquo; agar tercatat di laporan omset per produk.
                                        </p>
                                    )
                                )}

                                {showProductSearch && (
                                    <div className="space-y-1.5">
                                        <div className="relative">
                                            <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
                                            <input
                                                type="text"
                                                value={productQuery}
                                                onChange={(e) => setProductQuery(e.target.value)}
                                                placeholder="Ketik nama produk atau SKU..."
                                                className="w-full pl-8 pr-7 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:border-indigo-500 outline-none"
                                            />
                                            {isSearchingProducts && (
                                                <Loader2 className="w-3.5 h-3.5 animate-spin text-indigo-500 absolute right-2.5 top-1/2 -translate-y-1/2" />
                                            )}
                                        </div>
                                        {productResults.length > 0 && (
                                            <div className="max-h-36 overflow-y-auto divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                                                {productResults.map((p) => (
                                                    <button
                                                        key={p.id}
                                                        type="button"
                                                        onClick={() => {
                                                            const normalized = normalizeProductContext(p);
                                                            setDealProduct(normalized);
                                                            setShowProductSearch(false);
                                                            setProductQuery('');
                                                            if (!amountDigits && normalized?.numericPrice > 0) {
                                                                setAmountDigits(String(Math.round(normalized.numericPrice)));
                                                            }
                                                        }}
                                                        className="w-full px-2.5 py-1.5 text-left hover:bg-indigo-50 flex items-center justify-between gap-2 cursor-pointer"
                                                    >
                                                        <span className="text-[11px] font-semibold text-slate-800 truncate">
                                                            {p.name}
                                                        </span>
                                                        <span className="text-[10.5px] font-mono font-bold text-indigo-600 shrink-0">
                                                            {p.formatted_price}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            {/* Penghubung Nota / Order Sistem */}
                            <div className="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-[11px] font-bold text-slate-700 uppercase flex items-center gap-1.5">
                                        <Receipt className="w-3.5 h-3.5 text-emerald-600" />
                                        <span>Hubungkan Nota / Order (Opsional)</span>
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => setShowOrderSearch((v) => !v)}
                                        className="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer"
                                    >
                                        {showOrderSearch ? 'Tutup Cari' : 'Cari No. Nota'}
                                    </button>
                                </div>

                                {linkedOrder ? (
                                    <div className="p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-1.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                    <span className="text-xs font-mono font-extrabold text-emerald-900">
                                                        #{linkedOrder.orderNumber}
                                                    </span>
                                                    {linkedOrder.orderChannel && (
                                                        <span className="px-1.5 py-0.2 rounded bg-white border border-emerald-200 text-[9.5px] font-bold text-emerald-700">
                                                            {linkedOrder.orderChannel}
                                                        </span>
                                                    )}
                                                    {linkedOrder.accurateInvoiceNo && (
                                                        <span className="text-[10px] font-mono text-slate-500">
                                                            Inv: {linkedOrder.accurateInvoiceNo}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="text-[11px] text-slate-600 mt-0.5">
                                                    {linkedOrder.grandTotal} • {linkedOrder.date}
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setLinkedOrder(null)}
                                                className="text-slate-400 hover:text-rose-600 p-1 cursor-pointer shrink-0"
                                                title="Lepas tautan nota"
                                            >
                                                <X className="w-3.5 h-3.5" />
                                            </button>
                                        </div>

                                        {linkedOrder.alreadyLinked && (
                                            <div className="text-[10.5px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2 py-1 flex items-center gap-1">
                                                <AlertTriangle className="w-3 h-3 text-amber-600 shrink-0" />
                                                <span>
                                                    Perhatian: Nota ini sudah tertaut ke closing {linkedOrder.linkedCloserName}.
                                                </span>
                                            </div>
                                        )}

                                        {Number(linkedOrder.numericGrandTotal || 0) > 0 &&
                                            Math.round(Number(linkedOrder.numericGrandTotal)) !== numericAmount && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setAmountDigits(
                                                            String(Math.round(Number(linkedOrder.numericGrandTotal)))
                                                        )
                                                    }
                                                    className="text-[10.5px] font-bold text-emerald-700 hover:text-emerald-900 inline-flex items-center gap-1 cursor-pointer"
                                                >
                                                    <Check className="w-3 h-3" />
                                                    <span>Samakan nominal dengan nota ({linkedOrder.grandTotal})</span>
                                                </button>
                                            )}
                                    </div>
                                ) : (
                                    <>
                                        {/* Pilihan cepat dari riwayat order customer */}
                                        {recentOrders.length > 0 && !showOrderSearch && (
                                            <div className="space-y-1">
                                                <span className="text-[10px] font-semibold text-slate-500">
                                                    Order terakhir pelanggan ini:
                                                </span>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {recentOrders.slice(0, 3).map((ord) => (
                                                        <button
                                                            key={ord.id}
                                                            type="button"
                                                            onClick={() => handleSelectOrder(ord)}
                                                            className="px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 text-left transition-colors cursor-pointer"
                                                        >
                                                            <div className="text-[10.5px] font-mono font-bold text-slate-800">
                                                                #{ord.orderNumber}
                                                            </div>
                                                            <div className="text-[9.5px] text-slate-500">
                                                                {ord.grandTotal} • {ord.date}
                                                            </div>
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                        {recentOrders.length === 0 && !showOrderSearch && (
                                            <p className="text-[11px] text-slate-400">
                                                Tautkan ke nomor Order Online / Nota POS untuk rekonsiliasi omset otomatis.
                                            </p>
                                        )}
                                    </>
                                )}

                                {showOrderSearch && (
                                    <div className="space-y-1.5">
                                        <div className="relative">
                                            <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
                                            <input
                                                type="text"
                                                value={orderQuery}
                                                onChange={(e) => setOrderQuery(e.target.value)}
                                                placeholder="Ketik No. Order, No. Invoice Accurate, atau nama..."
                                                className="w-full pl-8 pr-7 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:border-emerald-500 outline-none"
                                            />
                                            {isSearchingOrders && (
                                                <Loader2 className="w-3.5 h-3.5 animate-spin text-emerald-600 absolute right-2.5 top-1/2 -translate-y-1/2" />
                                            )}
                                        </div>
                                        <div className="max-h-40 overflow-y-auto divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
                                            {orderResults.length === 0 && !isSearchingOrders ? (
                                                <div className="px-3 py-2.5 text-[11px] text-slate-400 text-center">
                                                    Tidak ada nota / order yang cocok.
                                                </div>
                                            ) : (
                                                orderResults.map((ord) => (
                                                    <button
                                                        key={ord.id}
                                                        type="button"
                                                        onClick={() => handleSelectOrder(ord)}
                                                        className="w-full px-2.5 py-2 text-left hover:bg-emerald-50/70 flex items-center justify-between gap-2 cursor-pointer"
                                                    >
                                                        <div className="min-w-0">
                                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                                <span className="text-[11px] font-mono font-bold text-slate-900">
                                                                    #{ord.orderNumber}
                                                                </span>
                                                                <span className="px-1 py-0.2 rounded bg-slate-100 text-[9px] font-bold text-slate-600">
                                                                    {ord.orderChannel}
                                                                </span>
                                                                {ord.alreadyLinked && (
                                                                    <span className="px-1 py-0.2 rounded bg-amber-100 text-[9px] font-bold text-amber-800">
                                                                        Sudah tertaut
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <div className="text-[10px] text-slate-500 truncate">
                                                                {ord.customerName} • {ord.date}
                                                            </div>
                                                        </div>
                                                        <span className="text-[11px] font-mono font-bold text-emerald-700 shrink-0">
                                                            {ord.grandTotal}
                                                        </span>
                                                    </button>
                                                ))
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* === KHUSUS STATUS FOLLOW UP === */}
                    {status === 'follow_up' && (
                        <div className="space-y-3 pt-1">
                            {/* Suhu Prospek */}
                            <div>
                                <label className="text-[11px] font-bold text-slate-700 uppercase mb-1.5 flex items-center gap-1">
                                    <Flame className="w-3.5 h-3.5 text-amber-500" />
                                    <span>Suhu Prospek (Lead Temperature)</span>
                                </label>
                                <div className="grid grid-cols-3 gap-2">
                                    {TEMPERATURE_OPTIONS.map((opt) => {
                                        const active = temperature === opt.value;
                                        return (
                                            <button
                                                key={opt.value}
                                                type="button"
                                                onClick={() => setTemperature(opt.value)}
                                                className={`py-2 px-3 rounded-xl border text-xs font-bold transition-all cursor-pointer ${
                                                    active
                                                        ? opt.activeClass
                                                        : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Jadwal Follow Up Berikutnya */}
                            <div>
                                <div className="flex items-center justify-between gap-2 mb-1">
                                    <label className="text-[11px] font-bold text-slate-700 uppercase flex items-center gap-1">
                                        <Calendar className="w-3.5 h-3.5 text-blue-600" />
                                        <span>Jadwal Follow Up Berikutnya</span>
                                    </label>
                                    {nextFollowUpAt && (
                                        <button
                                            type="button"
                                            onClick={() => setNextFollowUpAt('')}
                                            className="text-[10.5px] font-semibold text-slate-400 hover:text-rose-600 cursor-pointer"
                                        >
                                            Kosongkan
                                        </button>
                                    )}
                                </div>
                                <input
                                    type="datetime-local"
                                    value={nextFollowUpAt}
                                    onChange={(e) => setNextFollowUpAt(e.target.value)}
                                    className="w-full p-2.5 text-xs font-semibold bg-slate-100 border border-slate-200 rounded-xl text-slate-800 focus:bg-white focus:border-blue-500 outline-none"
                                />
                                <div className="flex items-center gap-1.5 flex-wrap mt-1.5">
                                    <button
                                        type="button"
                                        onClick={() => setQuickFollowUp(1, 10)}
                                        className="px-2 py-0.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/70 text-[10.5px] font-semibold cursor-pointer"
                                    >
                                        Besok 10:00
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setQuickFollowUp(3, 10)}
                                        className="px-2 py-0.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/70 text-[10.5px] font-semibold cursor-pointer"
                                    >
                                        +3 Hari
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setQuickFollowUp(7, 10)}
                                        className="px-2 py-0.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200/70 text-[10.5px] font-semibold cursor-pointer"
                                    >
                                        +1 Minggu
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* === KHUSUS STATUS LOST === */}
                    {status === 'lost' && (
                        <div className="pt-1">
                            <label className="block text-[11px] font-bold text-slate-700 uppercase mb-1.5">
                                Alasan Batal (Lost Reason) <span className="text-rose-500">*</span>
                            </label>
                            <select
                                value={lostReason}
                                onChange={(e) => {
                                    setLostReason(e.target.value);
                                    setErrorMsg('');
                                }}
                                className="w-full p-2.5 text-xs font-bold bg-slate-100 border border-slate-200 rounded-xl text-slate-800 focus:bg-white focus:border-rose-500 outline-none"
                            >
                                <option value="">-- Pilih Alasan Batal --</option>
                                {availableLostReasons.map((reason) => (
                                    <option key={reason} value={reason}>
                                        {reason}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    {/* Catatan Closing */}
                    <div>
                        <label className="block text-[11px] font-bold text-slate-700 uppercase mb-1">
                            Catatan Closing
                        </label>
                        <textarea
                            rows={2}
                            value={notes}
                            onChange={(e) => setNotes(e.target.value)}
                            placeholder={notesPlaceholder}
                            className="w-full p-2.5 text-xs bg-slate-100 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 outline-none"
                        />
                    </div>
                </form>

                {/* Fixed Footer */}
                <div className="px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 shrink-0">
                    <button
                        type="submit"
                        form="closing-form"
                        disabled={isSaving}
                        className={`w-full py-2.5 rounded-xl text-white font-extrabold text-xs shadow-xs flex items-center justify-center gap-1.5 transition-all disabled:opacity-50 cursor-pointer ${
                            status === 'deal'
                                ? 'bg-emerald-600 hover:bg-emerald-700'
                                : status === 'lost'
                                ? 'bg-rose-600 hover:bg-rose-700'
                                : 'bg-indigo-600 hover:bg-indigo-700'
                        }`}
                    >
                        {isSaving ? (
                            <>
                                <Loader2 className="w-4 h-4 animate-spin" />
                                <span>Menyimpan...</span>
                            </>
                        ) : (
                            <span>
                                {status === 'deal'
                                    ? 'Simpan Closing Deal'
                                    : status === 'follow_up'
                                    ? 'Simpan Jadwal Follow Up'
                                    : 'Simpan Status Batal (Lost)'}
                            </span>
                        )}
                    </button>
                </div>
            </div>
        </div>
    );
}
