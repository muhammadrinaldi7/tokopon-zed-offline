<div>
    {{-- ═══ HEADER ═══ --}}
    <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-gray-900">Kelola Transaksi</h1>
            <p class="text-gray-500 text-sm mt-1">Pusat kendali transaksi penjualan, pembelian HP / Trade-In, dan PO Supplier beserta pembaruan status.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.orders.issues') }}" wire:navigate
                class="relative px-3.5 py-2 bg-amber-50 text-amber-800 border border-amber-200 rounded-xl hover:bg-amber-100 transition-colors text-xs font-bold flex items-center gap-1.5">
                <svg class="w-4 h-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
                </svg>
                <span>Kendala Order</span>
                @if (($openIssuesTotal ?? 0) > 0)
                    <span class="flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white">
                        {{ $openIssuesTotal }}
                    </span>
                @endif
            </a>

            <a href="{{ route('admin.sell-phones.issues') }}" wire:navigate
                class="relative px-3.5 py-2 bg-indigo-50 text-indigo-800 border border-indigo-200 rounded-xl hover:bg-indigo-100 transition-colors text-xs font-bold flex items-center gap-1.5">
                <span>Kendala Pembelian HP</span>
                @if (($openSpIssuesTotal ?? 0) > 0)
                    <span class="flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white">
                        {{ $openSpIssuesTotal }}
                    </span>
                @endif
            </a>

            <a href="{{ route('admin.orders.reset-to-draft') }}" wire:navigate
                class="px-3.5 py-2 bg-rose-50 text-rose-700 border border-rose-200 rounded-xl hover:bg-rose-100 transition-colors text-xs font-bold">
                Reset ke Draft (Accurate)
            </a>

            <a href="{{ route('admin.orders.import-draft') }}" wire:navigate
                class="px-3.5 py-2 bg-[#1c69d4] text-white rounded-xl hover:bg-blue-700 transition-colors text-xs font-bold flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import via Draft
            </a>
        </div>
    </div>

    {{-- ═══ TAB PENJUALAN vs PEMBELIAN ═══ --}}
    <div class="mb-5 flex flex-wrap items-center gap-2 bg-white p-2 rounded-2xl border border-gray-200 shadow-xs">
        <button type="button" wire:click="setTransactionType('sales')"
            class="px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center gap-2 {{ $transactionType === 'sales' ? 'bg-slate-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100' }}">
            <span>Transaksi Penjualan (Order)</span>
            @if (($tabBadges['sales_pending'] ?? 0) > 0)
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $transactionType === 'sales' ? 'bg-amber-400 text-slate-900' : 'bg-amber-100 text-amber-800' }}">
                    {{ $tabBadges['sales_pending'] }} Verifikasi
                </span>
            @endif
        </button>

        <button type="button" wire:click="setTransactionType('buyback')"
            class="px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center gap-2 {{ $transactionType === 'buyback' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700' }}">
            <span>Transaksi Pembelian HP & Trade-In (SellPhone)</span>
            @if (($tabBadges['buyback_paying'] ?? 0) > 0)
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $transactionType === 'buyback' ? 'bg-white text-indigo-700' : 'bg-rose-100 text-rose-700' }}">
                    {{ $tabBadges['buyback_paying'] }} Transfer
                </span>
            @endif
        </button>

        <button type="button" wire:click="setTransactionType('purchase_orders')"
            class="px-4 py-2.5 rounded-xl text-xs font-extrabold transition flex items-center gap-2 {{ $transactionType === 'purchase_orders' ? 'bg-teal-600 text-white shadow-sm' : 'text-gray-600 hover:bg-teal-50 hover:text-teal-700' }}">
            <span>PO Supplier (Purchase Order)</span>
            @if (($tabBadges['po_pending'] ?? 0) > 0)
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $transactionType === 'purchase_orders' ? 'bg-white text-teal-700' : 'bg-teal-100 text-teal-800' }}">
                    {{ $tabBadges['po_pending'] }} Terbuka
                </span>
            @endif
        </button>
    </div>

    {{-- ═══ KPI RINGKASAN PER TAB ═══ --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        @if ($transactionType === 'sales')
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Total Order (Filter Aktif)</p>
                <p class="text-2xl font-black text-gray-900 mt-1">{{ number_format($kpi['total_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Omzet Selesai (Completed)</p>
                <p class="text-xl font-black text-emerald-700 mt-1">Rp {{ number_format($kpi['completed_total'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-amber-600 uppercase tracking-widest">Verifikasi Pembayaran Mobile</p>
                <p class="text-2xl font-black text-amber-600 mt-1">{{ number_format($kpi['waiting_verify'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-blue-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-blue-600 uppercase tracking-widest">Piutang / Sales Order Aktif</p>
                <p class="text-2xl font-black text-blue-700 mt-1">{{ number_format($kpi['piutang_so_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
        @elseif ($transactionType === 'buyback')
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Total Pengajuan Beli HP</p>
                <p class="text-2xl font-black text-gray-900 mt-1">{{ number_format($kpi['total_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Pembelian Selesai</p>
                <p class="text-xl font-black text-emerald-700 mt-1">Rp {{ number_format($kpi['completed_total'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-rose-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-rose-600 uppercase tracking-widest">Menunggu Transfer Finance</p>
                <p class="text-2xl font-black text-rose-600 mt-1">{{ number_format($kpi['paying_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-indigo-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-indigo-600 uppercase tracking-widest">Siap Trade-In di POS</p>
                <p class="text-2xl font-black text-indigo-700 mt-1">{{ number_format($kpi['trade_in_ready'] ?? 0, 0, ',', '.') }}</p>
            </div>
        @else
            <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Total PO Supplier</p>
                <p class="text-2xl font-black text-gray-900 mt-1">{{ number_format($kpi['total_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-amber-600 uppercase tracking-widest">PO Pending</p>
                <p class="text-2xl font-black text-amber-600 mt-1">{{ number_format($kpi['pending_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-blue-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-blue-600 uppercase tracking-widest">PO Partial</p>
                <p class="text-2xl font-black text-blue-700 mt-1">{{ number_format($kpi['partial_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-xs">
                <p class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">PO Completed</p>
                <p class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($kpi['completed_count'] ?? 0, 0, ',', '.') }}</p>
            </div>
        @endif
    </div>

    {{-- ═══ FILTERS ═══ --}}
    <div class="bg-white p-4 rounded-2xl shadow-xs border border-gray-200 space-y-3 mb-6">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
            <div class="md:col-span-4 relative">
                <svg class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="{{ $transactionType === 'sales' ? 'Cari No. Order, Invoice, Pelanggan, atau IMEI/SN...' : ($transactionType === 'buyback' ? 'Cari #SPL, Invoice PI, Model, IMEI, atau Pelanggan...' : 'Cari No. PO atau Nama Vendor...') }}"
                    class="w-full pl-10 pr-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium focus:bg-white focus:ring-[#1c69d4]/20 focus:border-[#1c69d4]">
            </div>

            <div class="md:col-span-2">
                <select wire:model.live="businessUnitFilter"
                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                    <option value="">Semua Unit Bisnis</option>
                    @foreach ($businessUnits as $bu)
                        <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <select wire:model.live="statusFilter"
                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                    <option value="">Semua Status</option>
                    @if ($transactionType === 'sales')
                        @foreach ($orderStatusesMap as $stKey => $stLabel)
                            <option value="{{ $stKey }}">{{ $stLabel }}</option>
                        @endforeach
                    @elseif ($transactionType === 'buyback')
                        @foreach ($sellPhoneStatusesMap as $stKey => $stLabel)
                            <option value="{{ $stKey }}">{{ $stLabel }}</option>
                        @endforeach
                    @else
                        @foreach ($poStatusesMap as $stKey => $stLabel)
                            <option value="{{ $stKey }}">{{ $stLabel }}</option>
                        @endforeach
                    @endif
                </select>
            </div>

            @if ($transactionType === 'sales')
                <div class="md:col-span-2">
                    <select wire:model.live="channelFilter"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                        <option value="">Semua Saluran</option>
                        <option value="POS">Kasir POS</option>
                        <option value="MOBILE_APP">Mobile App</option>
                        <option value="SO">Sales Order (SO)</option>
                        <option value="ACCURATE_SYNC">Sync Accurate</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <select wire:model.live="warehouseFilter"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                        <option value="">Semua Warehouse</option>
                        @foreach ($allWarehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif ($transactionType === 'buyback')
                <div class="md:col-span-2">
                    <select wire:model.live="buybackTypeFilter"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                        <option value="all">Semua Tipe Beli</option>
                        <option value="jual_putus">Jual Putus</option>
                        <option value="trade_in">Trade-In (Tukar Tambah)</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <select wire:model.live="warehouseFilter"
                        class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700">
                        <option value="">Semua Warehouse</option>
                        @foreach ($allWarehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <div class="md:col-span-4 flex items-center justify-end">
                    <button type="button" wire:click="resetFilters"
                        class="px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold">
                        Reset Filter
                    </button>
                </div>
            @endif
        </div>

        {{-- Date Preset & Custom Range --}}
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach (['all' => 'Semua Waktu', 'today' => 'Hari Ini', 'yesterday' => 'Kemarin', 'this_week' => 'Minggu Ini', 'this_month' => 'Bulan Ini', 'last_month' => 'Bulan Lalu'] as $pKey => $pLbl)
                    <button type="button" wire:click="setDatePreset('{{ $pKey }}')"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition {{ $datePreset === $pKey ? 'bg-slate-900 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                        {{ $pLbl }}
                    </button>
                @endforeach
            </div>
            <div class="flex items-center gap-2 text-xs">
                <input type="date" wire:model.live="startDate" class="px-2.5 py-1 bg-gray-50 border border-gray-200 rounded-lg text-xs font-medium">
                <span class="text-gray-400">s/d</span>
                <input type="date" wire:model.live="endDate" class="px-2.5 py-1 bg-gray-50 border border-gray-200 rounded-lg text-xs font-medium">
                @if ($transactionType !== 'purchase_orders')
                    <button type="button" wire:click="resetFilters"
                        class="px-3 py-1 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold">
                        Reset
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- ═══ TABEL DATA SESUAI TAB ═══ --}}
    <div class="bg-white rounded-2xl shadow-xs border border-gray-200 overflow-hidden">
        @if ($transactionType === 'sales')
            {{-- TAB 1: PENJUALAN (ORDER) --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-[11px] text-gray-500 uppercase tracking-wider font-black">
                            <th class="px-5 py-3.5">No. Transaksi & BU</th>
                            <th class="px-5 py-3.5">Pembeli & Waktu</th>
                            <th class="px-5 py-3.5">Items & Total</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 align-top">
                        @forelse ($orders as $order)
                            @php
                                $statusColors = [
                                    'DRAFT'                => 'bg-slate-100 text-slate-600 border-slate-300',
                                    'DRAFT_LOADED'         => 'bg-slate-100 text-slate-600 border-slate-300',
                                    'WAITING_PAYMENT'      => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'WAITING_VERIFICATION' => 'bg-orange-50 text-orange-700 border-orange-300 font-black',
                                    'PENDING'              => 'bg-amber-50 text-amber-600 border-amber-200',
                                    'PROCESSING'           => 'bg-blue-50 text-blue-600 border-blue-200',
                                    'SHIPPED'              => 'bg-purple-50 text-purple-600 border-purple-200',
                                    'PIUTANG'              => 'bg-violet-50 text-violet-700 border-violet-200',
                                    'SALES_ORDER'          => 'bg-sky-50 text-sky-700 border-sky-200',
                                    'SO_PENDING'           => 'bg-sky-50 text-sky-700 border-sky-200',
                                    'PAID'                 => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'COMPLETED'            => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'RETURNED'             => 'bg-orange-50 text-orange-700 border-orange-200',
                                    'CANCELLED'            => 'bg-rose-50 text-rose-700 border-rose-200',
                                ];
                            @endphp
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-bold text-gray-900 text-sm font-mono">{{ $order->order_number }}</span>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                            {{ $order->order_channel ?: 'POS' }}
                                        </span>
                                        @if ($order->businessUnit)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                                {{ $order->businessUnit->name }}
                                            </span>
                                        @endif
                                        @if ($order->linked_sell_phone_id)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                TRADE-IN
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-gray-400 font-mono mt-1 flex flex-wrap gap-2">
                                        <span>ID: {{ $order->id }}</span>
                                        @if ($order->accurate_invoice_no)
                                            <span class="text-emerald-700 font-bold">SI: {{ $order->accurate_invoice_no }}</span>
                                        @elseif ($order->accurate_so_number)
                                            <span class="text-sky-700 font-bold">SO: {{ $order->accurate_so_number }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-gray-800 text-sm">{{ $order->user->name ?? 'Pelanggan Umum' }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $order->created_at->format('d M Y, H:i') }}</p>
                                    @if ($order->handledBy)
                                        <p class="text-[11px] text-gray-400 mt-0.5">Kasir: {{ $order->handledBy->name }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <p class="text-xs font-semibold text-gray-700">{{ $order->items->count() }} Item</p>
                                    <p class="text-sm font-black {{ (float) $order->grand_total < 0 ? 'text-rose-600' : 'text-[#1c69d4]' }} mt-0.5">
                                        Rp {{ number_format((float) $order->grand_total, 0, ',', '.') }}
                                    </p>
                                </td>
                                <td class="px-5 py-4">
                                    <span class="inline-block text-[11px] font-bold px-2.5 py-1 rounded-lg border {{ $statusColors[$order->order_status] ?? 'bg-gray-100 text-gray-700 border-gray-200' }}">
                                        {{ $orderStatusesMap[$order->order_status] ?? $order->order_status }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    <div class="flex items-center justify-center flex-wrap gap-1.5">
                                        @if ($order->order_status === 'WAITING_VERIFICATION')
                                            <button wire:click="openVerification({{ $order->id }})"
                                                class="text-xs font-bold bg-amber-500 hover:bg-amber-600 text-white px-2.5 py-1.5 rounded-lg transition shadow-xs">
                                                Verifikasi
                                            </button>
                                        @elseif ($order->order_status === 'PENDING')
                                            <button wire:click="updateOrderStatus({{ $order->id }}, 'PROCESSING')"
                                                wire:confirm="Proses pesanan ini?"
                                                class="text-xs font-bold bg-blue-50 text-blue-600 hover:bg-blue-100 px-2.5 py-1.5 rounded-lg transition">
                                                Proses
                                            </button>
                                        @elseif ($order->order_status === 'PROCESSING')
                                            <button wire:click="updateOrderStatus({{ $order->id }}, 'SHIPPED')"
                                                wire:confirm="Tandai pesanan telah dikirim?"
                                                class="text-xs font-bold bg-purple-50 text-purple-600 hover:bg-purple-100 px-2.5 py-1.5 rounded-lg transition">
                                                Kirim
                                            </button>
                                        @endif

                                        @if ($canEditStatus)
                                            <button type="button" wire:click="openEditStatusModal('order', {{ $order->id }})"
                                                class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200 rounded-lg text-xs font-bold transition">
                                                Edit Status
                                            </button>
                                        @endif

                                        @if ($canReorderPayments && $order->payments->count() > 1)
                                            <button type="button" wire:click="openPaymentOrderModal({{ $order->id }})"
                                                class="px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg text-xs font-bold transition"
                                                title="Atur urutan Metode 1..N untuk laporan & export Excel">
                                                Urutan Bayar
                                            </button>
                                        @endif

                                        @if (Auth::user()->hasRole('admin'))
                                            <button wire:click="resendEmail({{ $order->id }})"
                                                class="p-1.5 text-blue-500 hover:bg-blue-50 rounded-lg transition" title="Kirim Ulang Email">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                                </svg>
                                            </button>
                                            @if (\App\Services\CrmWhatsAppService::isWhatsAppEnabled())
                                                @if (\App\Services\CrmWhatsAppService::isCrmActive())
                                                    <button wire:click="resendCrmWhatsApp({{ $order->id }})"
                                                        class="p-1.5 text-teal-600 hover:bg-teal-50 rounded-lg transition" title="Kirim Ulang CRM WA">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                                        </svg>
                                                    </button>
                                                @else
                                                    <button wire:click="resendWhatsApp({{ $order->id }})"
                                                        class="p-1.5 text-emerald-500 hover:bg-emerald-50 rounded-lg transition" title="Kirim Ulang WA Qontak">
                                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                                        </svg>
                                                    </button>
                                                @endif
                                            @endif
                                        @endif

                                        <button wire:click="viewReceipt({{ $order->id }})"
                                            class="p-1.5 text-gray-400 hover:text-[#1c69d4] hover:bg-blue-50 rounded-lg transition" title="Lihat Struk">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>

                                        <button wire:click="openIssues({{ $order->id }})"
                                            class="relative p-1.5 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition" title="Kendala Order">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
                                            </svg>
                                            @if (($order->open_issues_count ?? 0) > 0)
                                                <span class="absolute -top-1 -right-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-extrabold text-white">
                                                    {{ $order->open_issues_count }}
                                                </span>
                                            @endif
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500 font-medium">Belum ada transaksi penjualan pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($orders && $orders->hasPages())
                <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">{{ $orders->links() }}</div>
            @endif

        @elseif ($transactionType === 'buyback')
            {{-- TAB 2: PEMBELIAN HP / TRADE-IN (SELLPHONE) --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-[11px] text-gray-500 uppercase tracking-wider font-black">
                            <th class="px-5 py-3.5">ID & Tipe Beli</th>
                            <th class="px-5 py-3.5">Penjual & Waktu</th>
                            <th class="px-5 py-3.5">Unit & IMEI</th>
                            <th class="px-5 py-3.5 text-right">Nilai & Faktur PI</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 align-top">
                        @forelse ($sellPhones as $sp)
                            @php
                                $spColors = [
                                    'PENDING'            => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'OFFERED'            => 'bg-sky-50 text-sky-700 border-sky-200',
                                    'REVISED_OFFER'      => 'bg-amber-50 text-amber-800 border-amber-300',
                                    'WAITING_FOR_DEVICE' => 'bg-purple-50 text-purple-700 border-purple-200',
                                    'PENDING_APPROVAL'   => 'bg-yellow-50 text-yellow-800 border-yellow-200',
                                    'INSPECTING'         => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                    'TRADE_IN_READY'     => 'bg-indigo-600 text-white border-indigo-700',
                                    'PAYING'             => 'bg-rose-50 text-rose-700 border-rose-300',
                                    'COMPLETED'          => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'CANCELLED'          => 'bg-slate-100 text-slate-600 border-slate-300',
                                    'REJECTED'           => 'bg-rose-100 text-rose-800 border-rose-300',
                                ];
                            @endphp
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-black text-gray-900 text-sm font-mono">#SPL-{{ $sp->id }}</span>
                                        @if ($sp->is_trade_in)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200 uppercase">
                                                TRADE-IN{{ $sp->trade_in_type ? ' • ' . strtoupper($sp->trade_in_type) : '' }}
                                            </span>
                                        @else
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                                JUAL PUTUS
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-gray-500 mt-1">
                                        {{ $sp->businessUnit?->name ?? '-' }} &bull; {{ $sp->branch?->name ?? '-' }}
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-gray-800 text-sm">{{ $sp->user?->name ?? '-' }}</p>
                                    <p class="text-xs text-gray-500 mt-0.5">{{ $sp->created_at->format('d M Y, H:i') }}</p>
                                    <p class="text-[11px] text-gray-400 mt-0.5">FL: {{ $sp->handledBy?->name ?? '-' }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-gray-800 text-xs">{{ $sp->phone_brand }} {{ $sp->phone_model }}</p>
                                    <p class="text-[11px] font-mono text-gray-500 mt-0.5">IMEI: {{ $sp->imei ?? '-' }}</p>
                                    @if ($sp->linkedOrder)
                                        <p class="text-[10px] font-mono font-bold text-indigo-600 mt-0.5">POS: {{ $sp->linkedOrder->order_number }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <p class="text-sm font-black text-indigo-700">Rp {{ number_format((float) ($sp->appraised_value ?? 0), 0, ',', '.') }}</p>
                                    @if ($sp->is_trade_in && $sp->trade_in_type === 'downgrade' && (float) $sp->trade_in_refund_amount > 0)
                                        <p class="text-[10px] font-bold text-rose-600">Selisih Finance: Rp {{ number_format((float) $sp->trade_in_refund_amount, 0, ',', '.') }}</p>
                                    @endif
                                    @if ($sp->invoice_number)
                                        <p class="text-[10px] font-mono text-emerald-700 font-bold mt-0.5">PI: {{ $sp->invoice_number }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <span class="inline-block text-[11px] font-bold px-2.5 py-1 rounded-lg border {{ $spColors[$sp->status] ?? 'bg-gray-100 text-gray-700 border-gray-200' }}">
                                        {{ $sellPhoneStatusesMap[$sp->status] ?? $sp->status }}
                                    </span>
                                    @if (($sp->open_issues_count ?? 0) > 0)
                                        <span class="block mt-1 text-[10px] font-bold text-rose-600">{{ $sp->open_issues_count }} Kendala Open</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if ($canEditStatus)
                                            <button type="button" wire:click="openEditStatusModal('sell_phone', {{ $sp->id }})"
                                                class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200 rounded-lg text-xs font-bold transition">
                                                Edit Status
                                            </button>
                                        @endif
                                        <button type="button" wire:click="openSellPhoneDetail({{ $sp->id }})"
                                            class="px-2.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg text-xs font-bold transition">
                                            Ringkas
                                        </button>
                                        <a href="{{ route('admin.sell-phones.show', $sp->id) }}" wire:navigate
                                            class="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-xs font-bold transition">
                                            Full
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-gray-500 font-medium">Belum ada transaksi pembelian HP pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($sellPhones && $sellPhones->hasPages())
                <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">{{ $sellPhones->links() }}</div>
            @endif

        @else
            {{-- TAB 3: PO SUPPLIER (PURCHASE ORDER) --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-[11px] text-gray-500 uppercase tracking-wider font-black">
                            <th class="px-5 py-3.5">No. PO & Database</th>
                            <th class="px-5 py-3.5">Vendor / Supplier</th>
                            <th class="px-5 py-3.5">Tanggal PO</th>
                            <th class="px-5 py-3.5 text-center">Jumlah Baris Item</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 align-top">
                        @forelse ($purchaseOrders as $po)
                            @php
                                $poColor = match ($po->status) {
                                    'COMPLETED' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'PARTIAL'   => 'bg-blue-50 text-blue-700 border-blue-200',
                                    default     => 'bg-amber-50 text-amber-700 border-amber-200',
                                };
                            @endphp
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-5 py-4">
                                    <span class="font-bold text-gray-900 text-sm font-mono">{{ $po->po_number }}</span>
                                    <div class="text-[11px] text-gray-400 font-mono mt-0.5">
                                        BU: <strong class="uppercase text-indigo-700">{{ $po->database_source ?: '-' }}</strong>
                                        @if ($po->accurate_po_id)
                                            &bull; Acc ID: {{ $po->accurate_po_id }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-bold text-gray-800 text-sm">{{ $po->vendor?->vendor_name ?? 'Vendor Tidak Diketahui' }}</p>
                                    @if ($po->description)
                                        <p class="text-xs text-gray-500 mt-0.5 line-clamp-1">{{ $po->description }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-xs font-medium text-gray-700">
                                    {{ $po->po_date ? \Carbon\Carbon::parse($po->po_date)->format('d M Y') : '-' }}
                                </td>
                                <td class="px-5 py-4 text-center font-bold text-gray-800 text-sm">
                                    {{ $po->items_count }}
                                </td>
                                <td class="px-5 py-4">
                                    <span class="inline-block text-[11px] font-bold px-2.5 py-1 rounded-lg border {{ $poColor }}">
                                        {{ $poStatusesMap[$po->status] ?? $po->status }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if ($canEditStatus)
                                            <button type="button" wire:click="openEditStatusModal('purchase_order', {{ $po->id }})"
                                                class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200 rounded-lg text-xs font-bold transition">
                                                Edit Status
                                            </button>
                                        @endif
                                        <button type="button" wire:click="openPoDetail({{ $po->id }})"
                                            class="px-2.5 py-1.5 bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 rounded-lg text-xs font-bold transition">
                                            Detail Item
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-gray-500 font-medium">Belum ada Purchase Order Supplier pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($purchaseOrders && $purchaseOrders->hasPages())
                <div class="px-6 py-4 border-t border-gray-100 bg-gray-50/50">{{ $purchaseOrders->links() }}</div>
            @endif
        @endif
    </div>

    {{-- MODAL: Receipt (Struk) Khusus View Admin --}}
    @include('livewire.zoffline.pos.modal.riwayat-receipt')

    {{-- MODAL: Catatan & Kesalahan Order (Issues) --}}
    @include('livewire.admin.orders.modal.order-issues-modal')

    {{-- MODAL: Edit Status Aman (Order / SellPhone / PurchaseOrder) --}}
    @include('livewire.admin.orders.modal.edit-status-modal')

    {{-- MODAL: Quick Detail PO Supplier & SellPhone --}}
    @include('livewire.admin.orders.modal.sell-phone-detail-modal')

    {{-- MODAL: Verifikasi Bukti Pembayaran Mobile App --}}
    @if ($showVerificationModal && $selectedMobileOrder)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl border border-gray-100 max-w-3xl w-full overflow-hidden flex flex-col max-h-[92vh]">
                <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/70">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="font-extrabold text-gray-900 text-base">Verifikasi Pembayaran & Pemenuhan Pesanan</h3>
                            <p class="text-xs text-gray-500 font-mono">Pesanan #{{ $selectedMobileOrder->order_number }}</p>
                        </div>
                    </div>
                    <button wire:click="closeVerification" class="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg transition">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-6 overflow-y-auto space-y-6">
                    @php
                        $payment = $selectedMobileOrder->payments->last();
                        $proofUrl = $payment && $payment->hasMedia('payment_proof') ? $payment->getFirstMediaUrl('payment_proof') : null;
                    @endphp
                    <div>
                        <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Foto Bukti Transfer</h4>
                        @if ($proofUrl)
                            <div class="relative bg-gray-100 rounded-xl p-2 border border-gray-200 flex justify-center max-h-80 overflow-hidden group">
                                <img src="{{ $proofUrl }}" alt="Bukti Transfer" class="max-h-76 object-contain rounded-lg">
                                <a href="{{ $proofUrl }}" target="_blank" class="absolute bottom-4 right-4 bg-black/70 hover:bg-black text-white text-xs px-3 py-1.5 rounded-lg shadow transition flex items-center gap-1.5">
                                    Buka Ukuran Penuh
                                </a>
                            </div>
                        @else
                            <div class="bg-gray-50 border border-dashed border-gray-300 rounded-xl p-6 text-center text-gray-400 text-sm">
                                Tidak ada file bukti transfer yang terlampir.
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-gray-50 p-4 rounded-xl border border-gray-100 text-sm">
                        <div>
                            <span class="text-xs text-gray-400 block">Total Tagihan</span>
                            <span class="text-lg font-black text-[#1c69d4]">Rp {{ number_format($selectedMobileOrder->grand_total, 0, ',', '.') }}</span>
                        </div>
                        <div>
                            <span class="text-xs text-gray-400 block">Metode Pembayaran</span>
                            <span class="font-bold text-gray-800">{{ $payment?->paymentMethod?->name ?? 'Transfer Bank' }}</span>
                            @if ($payment?->paymentMethod?->account_number)
                                <span class="block text-xs text-gray-500 font-mono">{{ $payment->paymentMethod->account_number }} (a.n. {{ $payment->paymentMethod->account_owner }})</span>
                            @endif
                        </div>
                        <div>
                            <span class="text-xs text-gray-400 block">Pembeli / Kontak</span>
                            <span class="font-bold text-gray-800">{{ $selectedMobileOrder->user?->name ?? '-' }}</span>
                            <span class="block text-xs text-gray-500 font-mono">{{ $selectedMobileOrder->user?->profile?->phone_number ?? '-' }}</span>
                        </div>
                    </div>

                    <div class="bg-gradient-to-br from-indigo-50/60 to-blue-50/40 border border-indigo-100 rounded-xl p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="text-xs font-bold text-indigo-900 uppercase tracking-wider">Pengaturan Pemenuhan & Accurate Online</h4>
                            <span class="text-[10px] font-semibold text-indigo-600 bg-white border border-indigo-200 px-2 py-0.5 rounded-full">
                                Fleksibel Sebelum Sinkronisasi
                            </span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Gudang Pengeluaran</label>
                                <select wire:model.live="verificationWarehouseId"
                                    class="w-full text-xs font-medium rounded-lg border-gray-300 shadow-sm bg-white">
                                    @foreach ($warehouses as $wh)
                                        <option value="{{ $wh->id }}">{{ $wh->name }} {{ $wh->is_online_store ? '(Online)' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Cabang Accurate</label>
                                <select wire:model="verificationBranchName"
                                    class="w-full text-xs font-medium rounded-lg border-gray-300 shadow-sm bg-white">
                                    <option value="Banjarbaru">Banjarbaru</option>
                                    @foreach ($branches as $br)
                                        @if ($br->name !== 'Banjarbaru')
                                            <option value="{{ $br->name }}">{{ $br->name }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Sales Person (Accurate)</label>
                                <select wire:model="verificationSalesId"
                                    class="w-full text-xs font-medium rounded-lg border-gray-300 shadow-sm bg-white">
                                    <option value="">-- Tanpa Sales / Default Online --</option>
                                    @foreach ($salesEmployees as $emp)
                                        <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->employee_no ?? 'No: -' }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Item Produk & Alokasi Nomor Seri / IMEI</h4>
                        <div class="divide-y divide-gray-100 border border-gray-100 rounded-xl overflow-hidden bg-white shadow-sm">
                            @foreach ($selectedMobileOrder->items as $item)
                                <div class="p-3.5 space-y-2">
                                    <div class="flex items-start justify-between text-sm">
                                        <div>
                                            <p class="font-bold text-gray-800">{{ $item->product_name }}</p>
                                            <p class="text-xs text-gray-500">{{ $item->qty }}x Rp {{ number_format($item->price_at_checkout, 0, ',', '.') }}</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="font-bold text-gray-900">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</p>
                                        </div>
                                    </div>
                                    <div class="bg-gray-50/80 p-2.5 rounded-lg border border-gray-200 space-y-1.5">
                                        <div class="flex items-center justify-between">
                                            <label class="text-xs font-bold text-gray-700">Nomor Seri / IMEI yang Dikirim:</label>
                                            @if ($item->serial_number)
                                                <span class="text-[10px] font-medium text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                                    Status: Ter-reservasi
                                                </span>
                                            @endif
                                        </div>
                                        <input type="text" wire:model="verificationItemSns.{{ $item->id }}"
                                            placeholder="Ketik atau pilih IMEI / SN..."
                                            class="w-full text-xs font-mono font-semibold rounded-lg border-gray-300 shadow-sm bg-white">
                                        @if (!empty($availableSns[$item->id]))
                                            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                                <span class="text-[10px] font-semibold text-gray-500">Unit Tersedia di Gudang ini:</span>
                                                @foreach ($availableSns[$item->id] as $snOpt)
                                                    <button type="button" wire:click="setItemSn({{ $item->id }}, '{{ $snOpt }}')"
                                                        class="px-2 py-0.5 text-[11px] font-mono bg-white border border-indigo-200 text-indigo-700 rounded hover:bg-indigo-50">
                                                        {{ $snOpt }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-wrap items-center justify-between gap-3">
                    <button wire:click="rejectMobilePayment({{ $selectedMobileOrder->id }})"
                        wire:confirm="Yakin ingin MENOLAK bukti transfer dan membatalkan pesanan ini? Stok dan nomor seri akan dikembalikan ke status Available."
                        class="px-4 py-2.5 bg-rose-50 text-rose-600 hover:bg-rose-100 font-bold text-sm rounded-xl transition">
                        Tolak & Batalkan Pesanan
                    </button>
                    <div class="flex items-center gap-2">
                        <button wire:click="closeVerification"
                            class="px-4 py-2.5 bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-sm rounded-xl transition">
                            Tutup
                        </button>
                        <button wire:click="approveMobilePayment({{ $selectedMobileOrder->id }})"
                            wire:confirm="Setujui pembayaran pesanan ini? Pesanan akan diubah menjadi COMPLETED, status nomor seri menjadi Sold, dan transaksi otomatis disinkronkan ke Accurate Online."
                            class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm rounded-xl shadow-md transition flex items-center gap-2">
                            Setujui & Terbitkan ke Accurate
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL ATUR URUTAN METODE PEMBAYARAN --}}
    @if ($showPaymentOrderModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs" wire:click="closePaymentOrderModal"></div>

            <div class="relative w-full max-w-xl bg-white rounded-3xl shadow-2xl border border-gray-100 z-10 overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-black text-gray-900">Atur Urutan Metode Pembayaran</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Order: <span class="font-mono font-bold text-indigo-700">{{ $paymentOrderNumber }}</span></p>
                    </div>
                    <button type="button" wire:click="closePaymentOrderModal"
                        class="p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-6 space-y-3 max-h-[65vh] overflow-y-auto">
                    <div class="p-3 rounded-2xl bg-indigo-50/70 border border-indigo-100 text-xs text-indigo-800 leading-relaxed">
                        Urutan di bawah menentukan kolom <strong>METODE 1, METODE 2, dst.</strong> di seluruh tampilan &amp; export Excel tanpa mengubah ID pembayaran ataupun bukti transfer.
                    </div>

                    @foreach ($editablePayments as $index => $payRow)
                        <div class="p-3.5 rounded-2xl border {{ $index === 0 ? 'border-indigo-300 bg-indigo-50/30' : 'border-gray-200 bg-white' }} flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase {{ $index === 0 ? 'bg-indigo-600 text-white' : 'bg-gray-200 text-gray-700' }}">
                                        METODE {{ $index + 1 }}
                                    </span>
                                    <span class="text-sm font-bold text-gray-900 truncate">{{ $payRow['method_name'] }}</span>
                                    @if (!empty($payRow['is_finance']))
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-700">FINANCE</span>
                                    @endif
                                    @if (!empty($payRow['is_trade_in']))
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">TRADE-IN</span>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-600">
                                    <span class="font-bold text-gray-900">Rp {{ number_format($payRow['amount'], 0, ',', '.') }}</span>
                                    @if (!empty($payRow['no_kontrak']))
                                        <span class="font-mono text-[11px] text-gray-500">Ref: {{ $payRow['no_kontrak'] }}</span>
                                    @endif
                                    <span class="text-[10px] font-bold uppercase {{ $payRow['status'] === 'PAID' ? 'text-emerald-600' : 'text-amber-600' }}">
                                        {{ $payRow['status'] }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 shrink-0">
                                @if ($index > 0)
                                    <button type="button" wire:click="makePaymentFirst({{ $index }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-indigo-100 hover:bg-indigo-200 text-indigo-700 transition">
                                        Jadikan Metode 1
                                    </button>
                                @endif
                                <button type="button" wire:click="movePaymentUp({{ $index }})"
                                    @disabled($index === 0)
                                    class="p-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                    title="Geser Naik">
                                    ▲
                                </button>
                                <button type="button" wire:click="movePaymentDown({{ $index }})"
                                    @disabled($index === count($editablePayments) - 1)
                                    class="p-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 disabled:cursor-not-allowed transition"
                                    title="Geser Turun">
                                    ▼
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-2">
                    <button type="button" wire:click="closePaymentOrderModal"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-gray-600 bg-white border border-gray-200 hover:bg-gray-100 transition">
                        Batal
                    </button>
                    <button type="button" wire:click="savePaymentOrder"
                        class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition">
                        Simpan Urutan
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
