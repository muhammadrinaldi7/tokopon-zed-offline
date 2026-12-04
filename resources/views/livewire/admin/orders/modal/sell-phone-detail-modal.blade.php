{{-- ═══════════════════════════════════════════════════════════
      MODAL: Quick Detail PO Supplier & Pembelian HP (SellPhone)
 ═══════════════════════════════════════════════════════════ --}}
@if ($showPoDetailModal && $selectedPurchaseOrder)
    <div wire:key="modal-po-detail" class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 max-w-3xl w-full overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-slate-50 shrink-0">
                <div>
                    <h3 class="font-extrabold text-gray-900 text-base">Detail Purchase Order Supplier</h3>
                    <p class="text-xs text-gray-500 font-mono">
                        {{ $selectedPurchaseOrder->po_number }} &bull; {{ $selectedPurchaseOrder->vendor?->vendor_name ?? 'Vendor -' }}
                    </p>
                </div>
                <button type="button" wire:click="closePoDetail" class="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-200 rounded-lg">
                    &times;
                </button>
            </div>
            <div class="p-6 overflow-y-auto space-y-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-gray-50 p-3.5 rounded-xl border border-gray-200 text-xs">
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Tanggal PO</span>
                        <span class="font-bold text-gray-800">{{ $selectedPurchaseOrder->po_date ? \Carbon\Carbon::parse($selectedPurchaseOrder->po_date)->format('d M Y') : '-' }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Database BU</span>
                        <span class="font-bold text-indigo-700 uppercase">{{ $selectedPurchaseOrder->database_source ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Status PO</span>
                        <span class="font-black text-gray-900">{{ $selectedPurchaseOrder->status }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">ID Accurate</span>
                        <span class="font-mono font-bold text-gray-700">{{ $selectedPurchaseOrder->accurate_po_id ?? '-' }}</span>
                    </div>
                </div>

                @if ($selectedPurchaseOrder->description)
                    <div class="p-3 bg-amber-50 border border-amber-100 rounded-xl text-xs text-amber-900 whitespace-pre-line">
                        {{ $selectedPurchaseOrder->description }}
                    </div>
                @endif

                <div class="border border-gray-200 rounded-xl overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-gray-50 border-b border-gray-200 text-gray-500 uppercase font-bold">
                            <tr>
                                <th class="px-4 py-2.5">SKU / Item</th>
                                <th class="px-4 py-2.5 text-right">Harga Beli</th>
                                <th class="px-4 py-2.5 text-center">Order</th>
                                <th class="px-4 py-2.5 text-center">Diterima</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($selectedPurchaseOrder->items as $poItem)
                                <tr>
                                    <td class="px-4 py-2.5">
                                        <p class="font-bold text-gray-800">{{ $poItem->item_name }}</p>
                                        <p class="text-[11px] font-mono text-gray-400">{{ $poItem->item_no }}</p>
                                    </td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold">
                                        Rp {{ number_format((float) ($poItem->unit_price ?? 0), 0, ',', '.') }}
                                    </td>
                                    <td class="px-4 py-2.5 text-center font-bold">{{ $poItem->quantity_ordered }}</td>
                                    <td class="px-4 py-2.5 text-center font-bold text-emerald-700">{{ $poItem->quantity_received }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-6 text-center text-gray-400">Tidak ada item pada PO ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-end gap-2">
                @if ($canEditStatus)
                    <button type="button" wire:click="closePoDetail(); openEditStatusModal('purchase_order', {{ $selectedPurchaseOrder->id }})"
                        class="px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-xs rounded-xl">
                        Edit Status PO
                    </button>
                @endif
                <button type="button" wire:click="closePoDetail"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-xl">
                    Tutup
                </button>
            </div>
        </div>
    </div>
@endif

@if ($showSellPhoneDetailModal && $selectedSellPhone)
    <div wire:key="modal-sellphone-quick-detail" class="fixed inset-0 z-[105] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 max-w-2xl w-full overflow-hidden flex flex-col max-h-[90vh]">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-indigo-50/70 shrink-0">
                <div>
                    <h3 class="font-extrabold text-gray-900 text-base">Ringkasan Pembelian HP #SPL-{{ $selectedSellPhone->id }}</h3>
                    <p class="text-xs text-gray-500">
                        {{ $selectedSellPhone->phone_brand }} {{ $selectedSellPhone->phone_model }} &bull; IMEI: <span class="font-mono font-bold">{{ $selectedSellPhone->imei ?? '-' }}</span>
                    </p>
                </div>
                <button type="button" wire:click="closeSellPhoneDetail" class="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-white rounded-lg">
                    &times;
                </button>
            </div>
            <div class="p-6 overflow-y-auto space-y-4 text-xs">
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-gray-50 p-4 rounded-xl border border-gray-200">
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Pelanggan (Penjual)</span>
                        <span class="font-bold text-gray-900">{{ $selectedSellPhone->user?->name ?? '-' }}</span>
                        <span class="block text-gray-500 font-mono">{{ $selectedSellPhone->user?->profile?->phone_number ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Nilai Disepakati</span>
                        <span class="text-base font-black text-indigo-700">Rp {{ number_format((float) ($selectedSellPhone->appraised_value ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Status</span>
                        <span class="inline-block mt-0.5 px-2.5 py-0.5 rounded bg-white border border-gray-300 font-black">{{ $selectedSellPhone->status }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Mode Transaksi</span>
                        <span class="font-bold text-gray-800">{{ $selectedSellPhone->is_trade_in ? 'Trade-In (' . strtoupper($selectedSellPhone->trade_in_type ?? 'READY') . ')' : 'Jual Putus' }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Faktur Accurate (PI)</span>
                        <span class="font-mono font-bold text-emerald-700">{{ $selectedSellPhone->invoice_number ?: '-' }}</span>
                    </div>
                    <div>
                        <span class="text-gray-400 block text-[10px] uppercase font-bold">Unit Bisnis / FL</span>
                        <span class="font-bold text-gray-800">{{ $selectedSellPhone->businessUnit?->name ?? '-' }} &bull; {{ $selectedSellPhone->handledBy?->name ?? '-' }}</span>
                    </div>
                </div>

                @if ($selectedSellPhone->is_trade_in && $selectedSellPhone->linkedOrder)
                    <div class="p-3 bg-indigo-50 border border-indigo-200 rounded-xl flex justify-between items-center">
                        <div>
                            <p class="font-bold text-indigo-900">Terhubung ke Order POS: {{ $selectedSellPhone->linkedOrder->order_number }}</p>
                            <p class="text-indigo-700">Offset POS: Rp {{ number_format((float) $selectedSellPhone->trade_in_applied_amount, 0, ',', '.') }} | Refund Finance: Rp {{ number_format((float) $selectedSellPhone->trade_in_refund_amount, 0, ',', '.') }}</p>
                        </div>
                    </div>
                @endif

                @if ($selectedSellPhone->resetLogs && $selectedSellPhone->resetLogs->isNotEmpty())
                    <div>
                        <p class="text-[10px] font-black text-gray-400 uppercase tracking-wider mb-2">Audit Log Status & Koreksi</p>
                        <div class="space-y-1.5">
                            @foreach ($selectedSellPhone->resetLogs->take(4) as $rLog)
                                <div class="p-2.5 bg-slate-50 border border-slate-200 rounded-lg">
                                    <div class="flex justify-between font-bold text-slate-800">
                                        <span>{{ $rLog->action_type }}: {{ $rLog->previous_status }} &rarr; {{ $rLog->new_status }}</span>
                                        <span class="text-[10px] text-slate-400 font-mono">{{ $rLog->created_at?->format('d M Y H:i') }}</span>
                                    </div>
                                    <p class="text-slate-600 mt-0.5">{{ $rLog->reason }} ({{ $rLog->resetBy?->name ?? 'Sistem' }})</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
            <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-wrap justify-between gap-2">
                <a href="{{ route('admin.sell-phones.show', $selectedSellPhone->id) }}" wire:navigate
                    class="px-4 py-2 bg-[#1c69d4] hover:bg-blue-700 text-white font-bold text-xs rounded-xl">
                    Buka Halaman Penuh SellPhone &rarr;
                </a>
                <div class="flex gap-2">
                    @if ($canEditStatus)
                        <button type="button" wire:click="closeSellPhoneDetail(); openEditStatusModal('sell_phone', {{ $selectedSellPhone->id }})"
                            class="px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-bold text-xs rounded-xl">
                            Edit Status
                        </button>
                    @endif
                    <button type="button" wire:click="closeSellPhoneDetail"
                        class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs rounded-xl">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif
