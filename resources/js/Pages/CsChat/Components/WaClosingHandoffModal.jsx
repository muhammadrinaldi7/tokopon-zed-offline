import React, { useEffect, useState } from 'react';
import {
    X,
    PhoneForwarded,
    Send,
    Loader2,
    AlertCircle,
    Ticket,
    Phone,
} from 'lucide-react';
import axios from 'axios';

const PAYMENT_OPTIONS = ['Cash / Transfer', 'Cicilan Kredivo', 'Tukar Tambah', 'COD / Kurir'];
const FULFILLMENT_OPTIONS = ['Ambil di Toko', 'Antar Kurir', 'Kirim Ekspedisi'];

export default function WaClosingHandoffModal({
    isOpen,
    onClose,
    activeConv,
    selectedProduct,
    activeCoupons = [],
    onHandoffSent,
}) {
    const [productName, setProductName] = useState('');
    const [dealPrice, setDealPrice] = useState('');
    const [paymentMethod, setPaymentMethod] = useState(PAYMENT_OPTIONS[0]);
    const [fulfillment, setFulfillment] = useState(FULFILLMENT_OPTIONS[0]);
    const [voucherCode, setVoucherCode] = useState('');
    const [notes, setNotes] = useState('');
    const [waPhone, setWaPhone] = useState(() => {
        try {
            return localStorage.getItem('crm_wa_closing_phone') || '6281156006464';
        } catch {
            return '6281156006464';
        }
    });
    const [waLabel, setWaLabel] = useState(() => {
        try {
            return localStorage.getItem('crm_wa_closing_label') || 'CS Closing Syihab Store';
        } catch {
            return 'CS Closing Syihab Store';
        }
    });
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    useEffect(() => {
        if (!isOpen) return;
        const sourceProduct = selectedProduct || activeConv?.product || null;
        setProductName(sourceProduct?.name || '');

        let initialDigits = '';
        if (selectedProduct?.price !== undefined && selectedProduct?.price !== null) {
            initialDigits = String(Math.round(Number(selectedProduct.price) || 0) || '');
        } else if (activeConv?.product?.numericPrice !== undefined && activeConv?.product?.numericPrice !== null) {
            initialDigits = String(Math.round(Number(activeConv.product.numericPrice) || 0) || '');
        } else if (activeConv?.product?.price) {
            initialDigits = String(activeConv.product.price).replace(/[^0-9]/g, '');
        }
        setDealPrice(initialDigits);
        setPaymentMethod(PAYMENT_OPTIONS[0]);
        setFulfillment(FULFILLMENT_OPTIONS[0]);
        setVoucherCode('');
        const imeiText = sourceProduct?.imei ? `IMEI: ${sourceProduct.imei}` : (sourceProduct?.unit_code ? `Unit: ${sourceProduct.unit_code}` : '');
        const whName = sourceProduct?.warehouse_name || sourceProduct?.warehouseName || '';
        const prefillNote = [imeiText, whName ? `Lokasi: ${whName}` : ''].filter(Boolean).join(' • ');
        setNotes(prefillNote);
        setErrorMsg('');
    }, [isOpen, activeConv?.id, selectedProduct?.id, selectedProduct?.unit_id]);

    if (!isOpen || !activeConv) return null;

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!productName.trim() || !waPhone.trim() || isSubmitting) return;

        setIsSubmitting(true);
        setErrorMsg('');

        try {
            const payload = {
                product_name: productName.trim(),
                product_accurate_id: selectedProduct?.id || activeConv?.product?.id || null,
                deal_price: dealPrice ? Number(String(dealPrice).replace(/[^0-9]/g, '')) : null,
                payment_method: paymentMethod,
                fulfillment,
                voucher_code: voucherCode.trim() || null,
                notes: notes.trim() || null,
                wa_phone: waPhone.trim(),
                wa_label: waLabel.trim() || 'CS Closing Syihab Store',
            };

            const res = await axios.post(`/crm/chat/${activeConv.id}/send-wa-handoff`, payload);
            if (res.data?.success && res.data.message) {
                try {
                    localStorage.setItem('crm_wa_closing_phone', waPhone.trim());
                    localStorage.setItem('crm_wa_closing_label', waLabel.trim() || 'CS Closing Syihab Store');
                } catch {
                    // ignore storage restriction
                }
                onHandoffSent?.(res.data.message);
                onClose();
            }
        } catch (err) {
            setErrorMsg(err.response?.data?.message || 'Gagal mengirim kartu closing WhatsApp.');
        } finally {
            setIsSubmitting(false);
        }
    };

    const numericPreview = Number(String(dealPrice || '').replace(/[^0-9]/g, '')) || 0;

    return (
        <div className="fixed inset-0 z-50 overflow-hidden flex items-center justify-center p-4 animate-in fade-in duration-200">
            <div
                className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs transition-opacity"
                onClick={onClose}
            />

            <div className="relative w-full max-w-lg bg-white rounded-3xl shadow-2xl p-6 z-10 space-y-4 max-h-[92vh] overflow-y-auto animate-in zoom-in-95 duration-200">
                {/* Header */}
                <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div className="flex items-center gap-2.5">
                        <div className="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shadow-2xs shrink-0">
                            <PhoneForwarded className="w-4 h-4" />
                        </div>
                        <div>
                            <h3 className="text-base font-extrabold text-slate-900">
                                Kirim Kartu Closing ke WhatsApp
                            </h3>
                            <p className="text-xs text-slate-500">
                                Pembeli klik 1 tombol di Live Chat → lanjut WhatsApp dengan ringkasan deal lengkap
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {errorMsg && (
                    <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700 flex items-center gap-2">
                        <AlertCircle className="w-4 h-4 shrink-0" />
                        <span>{errorMsg}</span>
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-3.5">
                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            Produk / Unit Deal <span className="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            required
                            value={productName}
                            onChange={(e) => setProductName(e.target.value)}
                            placeholder="Contoh: iPhone 15 Pro 256GB Natural Titanium"
                            className="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:border-emerald-600 outline-none"
                        />
                    </div>

                    <div>
                        <div className="flex items-center justify-between mb-1">
                            <label className="text-xs font-bold text-slate-700">
                                Harga Deal (Rp) <span className="text-slate-400 font-normal">(Opsional)</span>
                            </label>
                            {numericPreview > 0 && (
                                <span className="text-[11px] font-extrabold text-emerald-700">
                                    Rp {numericPreview.toLocaleString('id-ID')}
                                </span>
                            )}
                        </div>
                        <input
                            type="number"
                            min="0"
                            step="1000"
                            value={dealPrice}
                            onChange={(e) => setDealPrice(e.target.value)}
                            placeholder="Contoh: 14999000"
                            className="w-full px-3.5 py-2 text-xs font-mono bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:border-emerald-600 outline-none"
                        />
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-bold text-slate-700 mb-1.5">
                                Metode Pembayaran
                            </label>
                            <div className="flex flex-wrap gap-1.5">
                                {PAYMENT_OPTIONS.map((opt) => (
                                    <button
                                        key={opt}
                                        type="button"
                                        onClick={() => setPaymentMethod(opt)}
                                        className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${
                                            paymentMethod === opt
                                                ? 'bg-emerald-600 border-emerald-600 text-white'
                                                : 'bg-white border-slate-200 text-slate-600 hover:border-emerald-400'
                                        }`}
                                    >
                                        {opt}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-slate-700 mb-1.5">
                                Metode Pengambilan
                            </label>
                            <div className="flex flex-wrap gap-1.5">
                                {FULFILLMENT_OPTIONS.map((opt) => (
                                    <button
                                        key={opt}
                                        type="button"
                                        onClick={() => setFulfillment(opt)}
                                        className={`px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${
                                            fulfillment === opt
                                                ? 'bg-indigo-600 border-indigo-600 text-white'
                                                : 'bg-white border-slate-200 text-slate-600 hover:border-indigo-400'
                                        }`}
                                    >
                                        {opt}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            Kode Voucher <span className="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <input
                            type="text"
                            value={voucherCode}
                            onChange={(e) => setVoucherCode(e.target.value.toUpperCase())}
                            placeholder="Contoh: CSDEAL-XXXX"
                            className="w-full px-3.5 py-2 text-xs font-mono uppercase bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:border-emerald-600 outline-none"
                        />
                        {activeCoupons.length > 0 && (
                            <div className="flex flex-wrap gap-1.5 mt-1.5">
                                {activeCoupons.slice(0, 4).map((c) => (
                                    <button
                                        key={c.id || c.code}
                                        type="button"
                                        onClick={() => setVoucherCode(c.code)}
                                        className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 hover:bg-amber-100 border border-amber-200 text-[10px] font-mono font-bold text-amber-800 cursor-pointer"
                                    >
                                        <Ticket className="w-3 h-3" />
                                        <span>{c.code}</span>
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            Catatan Tambahan <span className="text-slate-400 font-normal">(Opsional: bonus, IMEI, lokasi ambil)</span>
                        </label>
                        <textarea
                            rows={2}
                            value={notes}
                            onChange={(e) => setNotes(e.target.value)}
                            placeholder="Contoh: Bonus tempered glass, ambil di cabang Banjarmasin hari ini"
                            className="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:border-emerald-600 outline-none resize-none"
                        />
                    </div>

                    <div className="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-[11px] font-extrabold text-slate-700 flex items-center gap-1.5">
                                <Phone className="w-3.5 h-3.5 text-emerald-600" />
                                Nomor WhatsApp Tujuan Closing
                            </span>
                            <button
                                type="button"
                                onClick={() => {
                                    setWaPhone('6281156006464');
                                    setWaLabel('CS Closing Syihab Store');
                                }}
                                className="px-2 py-0.5 rounded-md bg-emerald-100 hover:bg-emerald-200 text-emerald-800 text-[10px] font-bold cursor-pointer"
                            >
                                Pusat (0811-5600-6464)
                            </button>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input
                                type="text"
                                required
                                value={waPhone}
                                onChange={(e) => setWaPhone(e.target.value)}
                                placeholder="6281156006464"
                                className="px-3 py-1.5 text-xs font-mono bg-white border border-slate-200 rounded-xl focus:border-emerald-600 outline-none"
                            />
                            <input
                                type="text"
                                value={waLabel}
                                onChange={(e) => setWaLabel(e.target.value)}
                                placeholder="Label tujuan (mis. CS Closing Pusat)"
                                className="px-3 py-1.5 text-xs bg-white border border-slate-200 rounded-xl focus:border-emerald-600 outline-none"
                            />
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            onClick={onClose}
                            className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={isSubmitting || !productName.trim() || !waPhone.trim()}
                            className="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-extrabold inline-flex items-center gap-1.5 shadow-sm transition-colors cursor-pointer"
                        >
                            {isSubmitting ? (
                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                            ) : (
                                <Send className="w-3.5 h-3.5" />
                            )}
                            <span>Kirim Kartu Closing</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
