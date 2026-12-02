import React, { useState, useEffect } from 'react';
import {
    X,
    Search,
    ShoppingBag,
    Loader2,
    Package,
} from 'lucide-react';
import axios from 'axios';

export default function ProductPickerModal({
    isOpen,
    onClose,
    onSelectProduct,
}) {
    const [searchQuery, setSearchQuery] = useState('');
    const [products, setProducts] = useState([]);
    const [isLoading, setIsLoading] = useState(false);

    useEffect(() => {
        if (!isOpen) return;
        const timer = setTimeout(() => {
            fetchProducts(searchQuery);
        }, 250);

        return () => clearTimeout(timer);
    }, [searchQuery, isOpen]);

    const fetchProducts = async (q) => {
        setIsLoading(true);
        try {
            const res = await axios.get('/crm/chat/search-products', {
                params: { q },
            });
            setProducts(res.data || []);
        } catch (e) {
            console.error('Gagal mengambil daftar produk:', e);
        } finally {
            setIsLoading(false);
        }
    };

    if (!isOpen) return null;

    return (
        <div className="fixed inset-0 z-50 overflow-hidden flex items-center justify-center p-4 animate-in fade-in duration-200">
            {/* Backdrop */}
            <div
                className="fixed inset-0 bg-slate-900/50 backdrop-blur-2xs transition-opacity"
                onClick={onClose}
            />

            {/* Modal Dialog */}
            <div className="relative w-full max-w-xl bg-white rounded-2xl shadow-2xl p-5 z-10 space-y-4 animate-in zoom-in-95 duration-200 border border-slate-200">
                {/* Header */}
                <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div className="flex items-center gap-2.5">
                        <div className="w-8 h-8 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-2xs">
                            <ShoppingBag className="w-4 h-4" />
                        </div>
                        <div>
                            <h3 className="text-sm font-extrabold text-slate-900">
                                Rekomendasikan Produk & Cek Stok Cabang
                            </h3>
                            <p className="text-[11px] text-slate-400">
                                Pilih produk untuk dikirim sebagai kartu rekomendasi lengkap dengan info stok live
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors cursor-pointer"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                {/* Search Bar */}
                <div className="relative">
                    <input
                        type="text"
                        autoFocus
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        placeholder="Cari nama produk atau kode SKU / Item No..."
                        className="w-full pl-9 pr-8 py-2 bg-slate-100 border border-slate-200 rounded-xl text-xs font-medium focus:bg-white focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-all outline-none"
                    />
                    <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                    {isLoading && (
                        <Loader2 className="w-4 h-4 text-indigo-500 animate-spin absolute right-3 top-2.5" />
                    )}
                </div>

                {/* Results List */}
                <div className="max-h-80 overflow-y-auto space-y-1.5 pr-1">
                    {products.length === 0 && !isLoading ? (
                        <p className="text-xs text-slate-400 italic text-center py-6">
                            Tidak ada produk ditemukan.
                        </p>
                    ) : (
                        products.map((prod) => {
                            const totalStock = Number(prod.total_stock ?? 0);
                            const warehouses = Array.isArray(prod.warehouse_stocks)
                                ? prod.warehouse_stocks
                                : [];

                            return (
                                <div
                                    key={prod.id}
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
                                            </div>
                                            <div className="flex items-center gap-1.5 text-[10.5px] text-slate-400 mt-0.5">
                                                <span className="font-mono">{prod.item_no}</span>
                                                {prod.business_unit_name && (
                                                    <>
                                                        <span>•</span>
                                                        <span className="font-semibold text-slate-500">
                                                            {prod.business_unit_name}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2 mt-1 flex-wrap">
                                                <span className="text-xs font-black text-indigo-600">
                                                    {prod.formatted_price}
                                                </span>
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
                                            </div>

                                            {/* Breakdown stok per cabang/gudang */}
                                            {warehouses.length > 0 && (
                                                <div className="flex items-center gap-1 flex-wrap mt-1">
                                                    {warehouses.map((w, idx) => (
                                                        <span
                                                            key={idx}
                                                            className="text-[9.5px] px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-medium"
                                                        >
                                                            {w.warehouse_name}: <strong>{w.stock}</strong>
                                                        </span>
                                                    ))}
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
            </div>
        </div>
    );
}
