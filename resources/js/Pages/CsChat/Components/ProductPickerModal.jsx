import React, { useState, useEffect } from 'react';
import {
    Search,
    ShoppingBag,
    Loader2,
    Package,
    Smartphone,
    BatteryCharging,
    Store,
    MessageSquare,
    ChevronDown,
    ChevronUp,
} from 'lucide-react';
import axios from 'axios';
import DraggableModalShell from './DraggableModalShell';

export default function ProductPickerModal({
    isOpen,
    onClose,
    onSelectProduct,
    activeBusinessUnitId = null,
    activeBusinessUnitName = null,
    recentCustomerMessages = [],
    activeCustomerName = null,
}) {
    const [searchQuery, setSearchQuery] = useState('');
    const [pickerMode, setPickerMode] = useState('sku'); // 'sku' | 'unit'
    const [onlyActiveBu, setOnlyActiveBu] = useState(false);
    const [products, setProducts] = useState([]);
    const [isLoading, setIsLoading] = useState(false);
    const [showChatRef, setShowChatRef] = useState(true);

    useEffect(() => {
        if (!isOpen) return;
        const timer = setTimeout(() => {
            fetchProducts(searchQuery, pickerMode, onlyActiveBu);
        }, 220);

        return () => clearTimeout(timer);
    }, [searchQuery, pickerMode, onlyActiveBu, isOpen, activeBusinessUnitId]);

    const fetchProducts = async (q, mode, filterByActiveBu) => {
        setIsLoading(true);
        try {
            const params = { q, mode };
            if (filterByActiveBu && activeBusinessUnitId) {
                params.business_unit_id = activeBusinessUnitId;
            }
            const res = await axios.get('/crm/chat/search-products', { params });
            setProducts(res.data || []);
        } catch (e) {
            console.error('Gagal mengambil daftar produk:', e);
        } finally {
            setIsLoading(false);
        }
    };

    return (
        <DraggableModalShell
            isOpen={isOpen}
            onClose={onClose}
            title="Rekomendasikan Produk & Unit Second (IMEI)"
            subtitle="Harga otomatis mengikuti harga tayang web; IMEI penuh tampil khusus untuk CS"
            icon={
                <div className="w-8 h-8 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-2xs">
                    <ShoppingBag className="w-4 h-4" />
                </div>
            }
            maxWidthClass="max-w-2xl"
            dockWidthClass="w-[480px] max-w-[92vw]"
            defaultMode="floating"
            bodyClassName="p-4 sm:p-5 flex-1 min-h-0 flex flex-col gap-3"
        >
            {/* Referensi Chat Terakhir Pelanggan */}
            {Array.isArray(recentCustomerMessages) && recentCustomerMessages.length > 0 && (
                <div className="rounded-xl border border-amber-200/80 bg-amber-50/70 overflow-hidden shrink-0">
                    <button
                        type="button"
                        onClick={() => setShowChatRef((prev) => !prev)}
                        className="w-full px-3 py-2 flex items-center justify-between gap-2 text-left hover:bg-amber-100/50 transition-colors cursor-pointer"
                    >
                        <span className="inline-flex items-center gap-1.5 text-[11px] font-bold text-amber-900 min-w-0">
                            <MessageSquare className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                            <span className="truncate">
                                Chat Terakhir {activeCustomerName || 'Pelanggan'}
                            </span>
                        </span>
                        {showChatRef ? (
                            <ChevronUp className="w-3.5 h-3.5 text-amber-700 shrink-0" />
                        ) : (
                            <ChevronDown className="w-3.5 h-3.5 text-amber-700 shrink-0" />
                        )}
                    </button>
                    {showChatRef && (
                        <div className="px-3 pb-2.5 space-y-1.5 border-t border-amber-200/60 pt-2">
                            {recentCustomerMessages.slice(-2).map((msg, idx) => {
                                const msgText = String(msg?.text || '').trim();
                                const snippet = msgText.length > 60 ? msgText.slice(0, 60).trim() : msgText;
                                return (
                                    <div
                                        key={msg?.id ?? idx}
                                        className="flex items-start justify-between gap-2 bg-white/80 border border-amber-200/50 rounded-lg px-2.5 py-1.5"
                                    >
                                        <p className="text-[11px] text-slate-700 leading-snug line-clamp-2 flex-1 min-w-0">
                                            “{msgText}”
                                            {msg?.time && (
                                                <span className="ml-1.5 text-[10px] text-slate-400">
                                                    {msg.time}
                                                </span>
                                            )}
                                        </p>
                                        {snippet && (
                                            <button
                                                type="button"
                                                onClick={() => setSearchQuery(snippet)}
                                                className="px-2 py-1 rounded-md bg-amber-100 hover:bg-amber-200 text-amber-900 text-[10px] font-bold shrink-0 cursor-pointer transition-colors"
                                                title="Salin teks ini ke kolom pencarian produk"
                                            >
                                                Cari teks ini
                                            </button>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {/* Mode Tabs & Filter BU */}
            <div className="flex items-center justify-between gap-2 flex-wrap shrink-0">
                    <div className="inline-flex p-1 rounded-xl bg-slate-100 border border-slate-200/80">
                        <button
                            type="button"
                            onClick={() => setPickerMode('sku')}
                            className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer ${
                                pickerMode === 'sku'
                                    ? 'bg-white text-indigo-700 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            }`}
                        >
                            <Package className="w-3.5 h-3.5" />
                            <span>Katalog Produk (SKU)</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => setPickerMode('unit')}
                            className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer ${
                                pickerMode === 'unit'
                                    ? 'bg-white text-indigo-700 shadow-2xs'
                                    : 'text-slate-600 hover:text-slate-900'
                            }`}
                        >
                            <Smartphone className="w-3.5 h-3.5" />
                            <span>Unit Second (Per IMEI)</span>
                        </button>
                    </div>

                    {activeBusinessUnitId && (
                        <button
                            type="button"
                            onClick={() => setOnlyActiveBu((prev) => !prev)}
                            className={`px-2.5 py-1.5 rounded-lg text-[11px] font-semibold border inline-flex items-center gap-1.5 transition-colors cursor-pointer ${
                                onlyActiveBu
                                    ? 'bg-indigo-50 border-indigo-200 text-indigo-700'
                                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                            }`}
                            title="Filter produk berdasarkan Unit Usaha percakapan ini"
                        >
                            <Store className="w-3 h-3" />
                            <span>
                                {onlyActiveBu
                                    ? `Khusus: ${activeBusinessUnitName || 'Toko Ini'}`
                                    : 'Semua Toko Online'}
                            </span>
                        </button>
                    )}
                </div>

                {/* Search Bar */}
                <div className="relative shrink-0">
                    <input
                        type="text"
                        autoFocus
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        placeholder={
                            pickerMode === 'unit'
                                ? 'Cari nomor IMEI, kode UNIT-xxx, atau nama HP Second...'
                                : 'Cari nama produk, kode SKU / Item No, atau merek...'
                        }
                        className="w-full pl-9 pr-8 py-2 bg-slate-100 border border-slate-200 rounded-xl text-xs font-medium focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all outline-none"
                    />
                    <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                    {isLoading && (
                        <Loader2 className="w-4 h-4 text-indigo-500 animate-spin absolute right-3 top-2.5" />
                    )}
                </div>

                {/* Results List */}
                <div className="flex-1 min-h-[200px] overflow-y-auto space-y-1.5 pr-1">
                    {products.length === 0 && !isLoading ? (
                        <p className="text-xs text-slate-400 italic text-center py-6">
                            {pickerMode === 'unit'
                                ? 'Tidak ada unit Second (IMEI) yang cocok.'
                                : 'Tidak ada produk katalog yang ditemukan.'}
                        </p>
                    ) : (
                        products.map((prod) => {
                            const totalStock = Number(prod.total_stock ?? 0);
                            const warehouses = Array.isArray(prod.warehouse_stocks)
                                ? prod.warehouse_stocks
                                : [];

                            return (
                                <div
                                    key={prod.unit_id ? `unit-${prod.unit_id}` : `sku-${prod.id}`}
                                    onClick={() => {
                                        onSelectProduct(prod);
                                        onClose();
                                    }}
                                    className="flex items-start justify-between gap-3 p-2.5 rounded-xl hover:bg-indigo-50/70 cursor-pointer transition-all border border-slate-100 hover:border-indigo-200 group"
                                >
                                    <div className="flex items-start gap-3 min-w-0 flex-1">
                                        <img
                                            src={prod.thumbnail}
                                            alt={prod.name}
                                            className="w-12 h-12 rounded-xl object-cover border border-slate-100 shrink-0"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                <h4 className="text-xs font-bold text-slate-900 truncate">
                                                    {prod.name}
                                                </h4>
                                                {prod.unit_code && (
                                                    <span className="px-1.5 py-0.2 rounded bg-indigo-50 border border-indigo-200 text-indigo-700 font-mono text-[9.5px] font-bold shrink-0">
                                                        {prod.unit_code}
                                                    </span>
                                                )}
                                                {prod.is_flash_sale && (
                                                    <span className="px-1.5 py-0.2 rounded bg-rose-50 border border-rose-200 text-rose-700 text-[9.5px] font-bold shrink-0">
                                                        Flash Sale
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-1.5 text-[10.5px] text-slate-400 mt-0.5 flex-wrap">
                                                <span className="font-mono">{prod.item_no}</span>
                                                {prod.business_unit_name && (
                                                    <>
                                                        <span>•</span>
                                                        <span className="font-semibold text-slate-500">
                                                            {prod.business_unit_name}
                                                        </span>
                                                    </>
                                                )}
                                                {prod.imei && (
                                                    <>
                                                        <span>•</span>
                                                        <span className="font-mono font-bold text-slate-700 bg-amber-50 border border-amber-200/80 px-1.5 py-0.2 rounded">
                                                            IMEI: {prod.imei}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2 mt-1 flex-wrap">
                                                <span className="text-xs font-black text-indigo-600">
                                                    {prod.formatted_price}
                                                </span>
                                                {prod.is_flash_sale && prod.formatted_original_price && (
                                                    <span className="text-[10.5px] text-slate-400 line-through">
                                                        {prod.formatted_original_price}
                                                    </span>
                                                )}
                                                <span
                                                    className={`inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold border ${
                                                        totalStock > 0
                                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                            : 'bg-rose-50 text-rose-700 border-rose-200'
                                                    }`}
                                                >
                                                    <Package className="w-2.5 h-2.5" />
                                                    {totalStock > 0
                                                        ? `Ready (${totalStock})`
                                                        : 'Stok Habis'}
                                                </span>
                                                {prod.battery_health && (
                                                    <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-semibold bg-sky-50 text-sky-700 border border-sky-200">
                                                        <BatteryCharging className="w-2.5 h-2.5" />
                                                        BH {prod.battery_health}
                                                    </span>
                                                )}
                                            </div>

                                            {/* Breakdown stok per cabang/gudang atau catatan unit */}
                                            {(warehouses.length > 0 || prod.price_notes) && (
                                                <div className="flex items-center gap-1 flex-wrap mt-1">
                                                    {warehouses.map((w, idx) => (
                                                        <span
                                                            key={idx}
                                                            className="text-[9.5px] px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-medium"
                                                        >
                                                            {w.warehouse_name}: <strong>{w.stock}</strong>
                                                        </span>
                                                    ))}
                                                    {prod.price_notes && (
                                                        <span className="text-[9.5px] px-1.5 py-0.2 rounded bg-amber-50 text-amber-700 font-medium truncate max-w-[260px]">
                                                            {prod.price_notes}
                                                        </span>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        className="px-3 py-1.5 bg-indigo-600 group-hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold shrink-0 self-center cursor-pointer"
                                    >
                                        Pilih
                                    </button>
                                </div>
                            );
                        })
                    )}
                </div>
        </DraggableModalShell>
    );
}
