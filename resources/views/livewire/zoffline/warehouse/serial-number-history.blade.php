<div class="space-y-6">
    {{-- ═══ HEADER ═══ --}}
    <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
        <div>
            <a href="{{ route($inAdminWorkspace ? 'admin.inventory.check-serial-number' : 'zoffline.check-serial-number') }}" wire:navigate
                class="text-sm font-semibold text-gray-500 hover:text-blue-600 inline-flex items-center gap-1.5 mb-2 transition-colors">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali ke Pencarian SN
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-black text-gray-900 tracking-tight">Riwayat Serial Number</h1>
                <span class="px-3 py-1 bg-slate-900 text-white font-mono text-sm font-bold rounded-lg shadow-xs">
                    {{ $sn ?: '-' }}
                </span>
            </div>

            @if ($productSn)
                <div class="flex flex-wrap items-center gap-2 mt-2">
                    <span class="font-bold text-gray-800 text-base">
                        {{ $productSn->product_name ?: ($productSn->productAccurate?->name ?? 'Produk Tidak Diketahui') }}
                    </span>
                    @if ($productSn->item_no)
                        <span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 border border-gray-200 font-mono text-xs font-bold">
                            SKU: {{ $productSn->item_no }}
                        </span>
                    @endif
                    @if (!empty($productSn->proyek))
                        @php
                            $upperHistProyek = strtoupper($productSn->proyek);
                            $isHistResmi = str_contains($upperHistProyek, 'RESMI') || str_contains($upperHistProyek, 'IBOX') || str_contains($upperHistProyek, 'TAM');
                            $isHistInter = str_contains($upperHistProyek, 'INTER') || str_contains($upperHistProyek, 'GLOBAL');
                        @endphp
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-extrabold uppercase tracking-wider border {{ $isHistResmi ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($isHistInter ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-blue-50 text-blue-700 border-blue-200') }}">
                            Proyek: {{ $productSn->proyek }}
                        </span>
                    @endif
                    @if ($allProductSns && count($allProductSns) > 1)
                        <span class="px-2.5 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-extrabold">
                            Lintas {{ count($allProductSns) }} Unit Bisnis
                        </span>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mt-1">
                    Unit Bisnis: <strong class="text-gray-700">{{ $productSn->businessUnit?->name ?? '-' }}</strong>
                    &bull; Gudang: <strong class="text-gray-700">{{ $productSn->warehouse?->name ?? '-' }}</strong>
                    &bull; HPP Master: <strong class="text-gray-800">Rp {{ number_format((float) ($productSn->hpp ?? 0), 0, ',', '.') }}</strong>
                </p>
            @endif
        </div>

        @if ($productSn)
            @php
                $statusColors = [
                    'Available'   => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                    'Sold'        => 'bg-blue-100 text-blue-800 border-blue-300',
                    'Reserved'    => 'bg-amber-100 text-amber-800 border-amber-300',
                    'Unavailable' => 'bg-rose-100 text-rose-800 border-rose-300',
                ];
                $colorClass = $statusColors[$productSn->status] ?? 'bg-gray-100 text-gray-800 border-gray-300';
            @endphp
            <div class="flex flex-row md:flex-col items-center md:items-end gap-2 shrink-0">
                <span class="text-[11px] text-gray-500 font-bold uppercase tracking-wider">Status Master Stok</span>
                <span class="px-4 py-1.5 text-sm font-black rounded-full border {{ $colorClass }}">
                    {{ strtoupper($productSn->status) }}
                </span>
            </div>
        @endif
    </div>

    {{-- ═══ DETEKTOR ANOMALI STATUS OTOMATIS ═══ --}}
    @if (!empty($anomalies))
        <div class="space-y-3">
            @foreach ($anomalies as $anom)
                @php $isDanger = ($anom['severity'] ?? '') === 'danger'; @endphp
                <div class="p-4 rounded-2xl border-2 flex items-start gap-3 shadow-xs {{ $isDanger ? 'bg-rose-50 border-rose-300 text-rose-900' : 'bg-amber-50 border-amber-300 text-amber-900' }}">
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $isDanger ? 'bg-rose-600 text-white' : 'bg-amber-500 text-white' }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div>
                        <p class="font-black text-sm">{{ $anom['title'] }}</p>
                        <p class="text-xs mt-0.5 leading-relaxed opacity-90">{{ $anom['message'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ═══ SUMMARY KPI STRIP ═══ --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Card 1: Aktivitas Stok Sah Terakhir --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
            <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Posisi Transaksi Sah Terakhir</p>
            @if ($latestStockEvent)
                <p class="text-sm font-black text-gray-900 mt-1 line-clamp-1">{{ $latestStockEvent['title'] }}</p>
                <p class="text-xs text-gray-600 mt-0.5 line-clamp-1">
                    {{ $latestStockEvent['actor'] }}
                    @if (!empty($latestStockEvent['doc_number']))
                        &bull; <span class="font-mono font-bold">{{ $latestStockEvent['doc_number'] }}</span>
                    @endif
                </p>
                <p class="text-[11px] text-gray-400 mt-1">
                    {{ \Carbon\Carbon::parse($latestStockEvent['date'])->format('d M Y, H:i') }}
                </p>
            @else
                <p class="text-sm font-bold text-gray-400 mt-1 italic">Belum ada transaksi valid</p>
            @endif
        </div>

        {{-- Card 2: Ringkasan Siklus Valid --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
            <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Siklus Transaksi Valid</p>
            <div class="mt-2 flex items-center gap-3 flex-wrap">
                <div>
                    <span class="text-xl font-black text-emerald-600">{{ $summary['valid_sales_count'] ?? 0 }}</span>
                    <span class="text-[11px] font-bold text-gray-500 block">Terjual</span>
                </div>
                <div class="h-7 w-px bg-gray-200"></div>
                <div>
                    <span class="text-xl font-black text-orange-600">{{ $summary['returns_count'] ?? 0 }}</span>
                    <span class="text-[11px] font-bold text-gray-500 block">Retur</span>
                </div>
                <div class="h-7 w-px bg-gray-200"></div>
                <div>
                    <span class="text-xl font-black text-indigo-600">{{ $summary['buyback_count'] ?? 0 }}</span>
                    <span class="text-[11px] font-bold text-gray-500 block">Buyback</span>
                </div>
            </div>
        </div>

        {{-- Card 3: Status Garansi --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs">
            <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Kartu Garansi Terakhir</p>
            @if ($latestWarranty)
                @php
                    $wStatus = strtolower((string) $latestWarranty->status);
                    $wExpired = $latestWarranty->expires_at && $latestWarranty->expires_at->isPast();
                @endphp
                <div class="flex items-center gap-2 mt-1.5">
                    <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase {{ $wStatus === 'active' && !$wExpired ? 'bg-emerald-100 text-emerald-700' : ($wStatus === 'voided' ? 'bg-rose-100 text-rose-700' : 'bg-gray-100 text-gray-600') }}">
                        {{ $wStatus === 'active' && $wExpired ? 'EXPIRED' : strtoupper($wStatus) }}
                    </span>
                    <span class="text-xs font-bold text-gray-700 truncate">{{ $latestWarranty->policy?->name ?? 'Garansi Toko' }}</span>
                </div>
                <p class="text-[11px] text-gray-500 mt-1">
                    s/d <strong class="text-gray-700">{{ $latestWarranty->expires_at ? $latestWarranty->expires_at->format('d M Y') : '-' }}</strong>
                    &bull; Klaim: {{ $latestWarranty->claims_used ?? 0 }}/{{ $latestWarranty->max_claims ?? 1 }}
                </p>
            @else
                <p class="text-sm font-bold text-gray-400 mt-1 italic">Belum ada garansi terdaftar</p>
            @endif
        </div>

        {{-- Card 4: Batal & Draft (Klik untuk Audit) --}}
        <button type="button" wire:click="setFilterMode('all')"
            class="text-left bg-white hover:bg-rose-50/40 rounded-2xl border {{ (($summary['cancelled_count'] ?? 0) + ($summary['draft_count'] ?? 0)) > 0 ? 'border-rose-200' : 'border-gray-200' }} p-4 shadow-xs transition">
            <p class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Transaksi Batal & Draft</p>
            <div class="mt-1.5 flex items-baseline gap-3">
                <span class="text-xl font-black {{ ($summary['cancelled_count'] ?? 0) > 0 ? 'text-rose-600' : 'text-gray-400' }}">
                    {{ $summary['cancelled_count'] ?? 0 }} <span class="text-xs font-bold">Batal</span>
                </span>
                <span class="text-sm font-bold text-gray-400">&bull;</span>
                <span class="text-base font-black text-slate-500">
                    {{ $summary['draft_count'] ?? 0 }} <span class="text-xs font-bold">Draft</span>
                </span>
            </div>
            <p class="text-[11px] text-gray-500 mt-1">
                {{ $filterMode === 'valid' ? 'Disembunyikan di tab Aktif • Klik untuk audit' : 'Ditampilkan di mode Semua' }}
            </p>
        </button>
    </div>

    {{-- ═══ FILTER BAR & SORT TOGGLE ═══ --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="setFilterMode('valid')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 {{ $filterMode === 'valid' ? 'bg-slate-900 text-white shadow-xs' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                <span>Aktif / Valid</span>
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $filterMode === 'valid' ? 'bg-white/20 text-white' : 'bg-white text-gray-700' }}">
                    {{ $summary['valid_events'] ?? 0 }}
                </span>
            </button>

            <button type="button" wire:click="setFilterMode('all')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 {{ $filterMode === 'all' ? 'bg-slate-900 text-white shadow-xs' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                <span>Semua (+ Batal & Draft)</span>
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $filterMode === 'all' ? 'bg-white/20 text-white' : (($summary['cancelled_count'] ?? 0) > 0 ? 'bg-rose-100 text-rose-700' : 'bg-white text-gray-700') }}">
                    {{ $summary['total_events'] ?? 0 }}
                </span>
            </button>

            <button type="button" wire:click="setFilterMode('qc_warranty')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 {{ $filterMode === 'qc_warranty' ? 'bg-purple-600 text-white shadow-xs' : 'bg-purple-50 text-purple-700 hover:bg-purple-100' }}">
                <span>Garansi & QC</span>
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $filterMode === 'qc_warranty' ? 'bg-white/20 text-white' : 'bg-white text-purple-700' }}">
                    {{ $summary['qc_warranty_count'] ?? 0 }}
                </span>
            </button>

            <button type="button" wire:click="setFilterMode('warehouse')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5 {{ $filterMode === 'warehouse' ? 'bg-slate-700 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                <span>Gudang (Opname / Adj)</span>
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $filterMode === 'warehouse' ? 'bg-white/20 text-white' : 'bg-white text-slate-700' }}">
                    {{ $summary['warehouse_count'] ?? 0 }}
                </span>
            </button>
        </div>

        <button type="button" wire:click="toggleSortOrder"
            class="self-start lg:self-auto px-3.5 py-2 bg-white hover:bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-700 inline-flex items-center gap-1.5 transition shrink-0">
            <svg class="w-4 h-4 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                @if ($sortOrder === 'desc')
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12" />
                @else
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h13M3 8h9m-9 4h9m5-4v12m0 0l-4-4m4 4l4-4" />
                @endif
            </svg>
            <span>Urutan: {{ $sortOrder === 'desc' ? 'Terbaru di Atas' : 'Terlama di Atas' }}</span>
        </button>
    </div>

    {{-- ═══ TIMELINE LIST ═══ --}}
    @php $items = $this->filteredHistory; @endphp

    @if (empty($items))
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200 p-12 text-center flex flex-col items-center justify-center">
            <div class="w-16 h-16 bg-gray-50 rounded-full flex items-center justify-center text-gray-300 mb-3">
                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-800 mb-1">Tidak Ada Catatan pada Filter Ini</h3>
            <p class="text-sm text-gray-500">
                @if ($filterMode === 'valid' && (($summary['cancelled_count'] ?? 0) + ($summary['draft_count'] ?? 0)) > 0)
                    Terdapat {{ $summary['cancelled_count'] ?? 0 }} transaksi dibatalkan dan {{ $summary['draft_count'] ?? 0 }} draft yang disembunyikan. Klik tab <strong>Semua (+ Batal & Draft)</strong> untuk melihatnya.
                @else
                    Belum ada catatan aktivitas untuk Serial Number ini pada kategori yang dipilih.
                @endif
            </p>
        </div>
    @else
        <div class="bg-white rounded-2xl shadow-xs border border-gray-200 p-5 sm:p-8">
            @if ($filterMode === 'valid' && (($summary['cancelled_count'] ?? 0) + ($summary['draft_count'] ?? 0)) > 0)
                <div class="mb-6 px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                    <span>
                        Menampilkan hanya riwayat <strong>aktif & valid</strong>.
                        <strong>{{ $summary['cancelled_count'] ?? 0 }} transaksi dibatalkan</strong> dan <strong>{{ $summary['draft_count'] ?? 0 }} draft</strong> disembunyikan agar tidak rancu.
                    </span>
                    <button type="button" wire:click="setFilterMode('all')" class="font-bold text-blue-600 hover:underline">
                        Tampilkan Semua &rarr;
                    </button>
                </div>
            @endif

            <div class="relative space-y-6 before:absolute before:left-5 before:top-3 before:bottom-3 before:w-0.5 before:bg-gray-200">
                @foreach ($items as $item)
                    @php
                        $theme = $item['theme'] ?? 'slate';
                        $isCancelled = !empty($item['is_cancelled']);
                        $isDraft = !empty($item['is_draft']);
                        $isStrike = !empty($item['is_strikethrough']);

                        $nodeBg = match ($theme) {
                            'blue'    => 'bg-blue-600 text-white',
                            'indigo'  => 'bg-indigo-600 text-white',
                            'emerald' => 'bg-emerald-600 text-white',
                            'amber'   => 'bg-amber-500 text-white',
                            'teal'    => 'bg-teal-600 text-white',
                            'orange'  => 'bg-orange-500 text-white',
                            'rose'    => 'bg-rose-500 text-white',
                            'purple'  => 'bg-purple-600 text-white',
                            default   => 'bg-slate-500 text-white',
                        };

                        $badgeClass = match ($theme) {
                            'blue'    => 'bg-blue-50 text-blue-700 border-blue-200',
                            'indigo'  => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                            'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'amber'   => 'bg-amber-50 text-amber-800 border-amber-200',
                            'teal'    => 'bg-teal-50 text-teal-700 border-teal-200',
                            'orange'  => 'bg-orange-50 text-orange-800 border-orange-200',
                            'rose'    => 'bg-rose-100 text-rose-800 border-rose-300',
                            'purple'  => 'bg-purple-50 text-purple-700 border-purple-200',
                            default   => 'bg-slate-100 text-slate-700 border-slate-200',
                        };

                        $cardClass = $isCancelled
                            ? 'bg-rose-50/40 border-2 border-dashed border-rose-200 opacity-85'
                            : ($isDraft
                                ? 'bg-slate-50/70 border-2 border-dashed border-slate-300 opacity-80'
                                : 'bg-white border border-gray-200 hover:border-gray-300 shadow-xs');
                    @endphp

                    <div class="relative pl-14">
                        {{-- Timeline Node --}}
                        <div class="absolute left-0 top-1 w-10 h-10 rounded-full border-4 border-white shadow-sm flex items-center justify-center {{ $nodeBg }}">
                            @if ($item['icon'] === 'inbound' || $item['icon'] === 'buyback')
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 14l-7 7m0 0l-7-7m7 7V3" />
                                </svg>
                            @elseif ($item['icon'] === 'sale' || $item['icon'] === 'pending')
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                                </svg>
                            @elseif ($item['icon'] === 'return_in' || $item['icon'] === 'swap')
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                            @elseif ($item['icon'] === 'cancelled')
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            @elseif ($item['icon'] === 'qc' || $item['icon'] === 'warranty')
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            @else
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
                                </svg>
                            @endif
                        </div>

                        {{-- Event Card --}}
                        <div class="rounded-2xl p-4 sm:p-5 transition {{ $cardClass }}">
                            <div class="flex flex-col md:flex-row md:items-start justify-between gap-3">
                                <div class="space-y-1.5 flex-1 min-w-0">
                                    {{-- Top Badges & Date --}}
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2.5 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider border {{ $badgeClass }}">
                                            {{ $item['badge_label'] }}
                                        </span>
                                        @if (!empty($item['business_unit']))
                                            <span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 text-[10px] font-bold">
                                                {{ $item['business_unit'] }}
                                            </span>
                                        @endif
                                        @foreach ($item['payment_badges'] ?? [] as $pb)
                                            @php $isFinBadge = str_contains(strtoupper($pb), 'FINANCE'); @endphp
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase {{ $isFinBadge ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-blue-50 text-blue-700 border border-blue-100' }}">
                                                {{ $pb }}
                                            </span>
                                        @endforeach
                                        <span class="text-xs font-bold text-gray-400 font-mono">
                                            {{ \Carbon\Carbon::parse($item['date'])->format('d M Y • H:i') }}
                                        </span>
                                    </div>

                                    {{-- Title --}}
                                    <h3 class="text-base font-black {{ $isStrike ? 'line-through text-gray-500' : 'text-gray-900' }}">
                                        {{ $item['title'] }}
                                    </h3>

                                    {{-- Actor & Sub Actor --}}
                                    <div class="text-xs text-gray-700 font-semibold flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                        <span>{{ $item['actor'] }}</span>
                                        @if (!empty($item['sub_actor']))
                                            <span class="text-gray-300">&bull;</span>
                                            <span class="text-gray-500 font-medium">{{ $item['sub_actor'] }}</span>
                                        @endif
                                    </div>

                                    {{-- Document Numbers --}}
                                    @if (!empty($item['doc_number']) || !empty($item['accurate_no']))
                                        <div class="flex flex-wrap items-center gap-2 pt-0.5 text-[11px] font-mono">
                                            @if (!empty($item['doc_number']))
                                                <span class="px-2 py-0.5 bg-gray-100 text-gray-700 rounded font-bold">
                                                    Doc: {{ $item['doc_number'] }}
                                                </span>
                                            @endif
                                            @if (!empty($item['accurate_no']) && $item['accurate_no'] !== $item['doc_number'])
                                                <span class="px-2 py-0.5 bg-emerald-50 text-emerald-800 border border-emerald-200 rounded font-bold">
                                                    Accurate: {{ $item['accurate_no'] }}
                                                </span>
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Alasan Pembatalan (Khusus CANCELLED) --}}
                                    @if ($isCancelled && !empty($item['cancel_reason']))
                                        <div class="mt-2 p-2.5 bg-rose-100/70 border border-rose-200 rounded-xl text-xs text-rose-900">
                                            <span class="font-black uppercase text-[10px] block text-rose-700">Alasan Pembatalan / Rollback:</span>
                                            <span class="font-medium">{{ $item['cancel_reason'] }}</span>
                                        </div>
                                    @elseif (!empty($item['notes']))
                                        <p class="text-xs text-gray-500 leading-relaxed pt-0.5">{{ $item['notes'] }}</p>
                                    @endif
                                </div>

                                {{-- Right Side: Pricing & Document Link --}}
                                @if ($item['price'] !== null || !empty($item['doc_link']))
                                    <div class="md:w-64 shrink-0 bg-gray-50/90 border border-gray-200/80 rounded-xl p-3.5 space-y-2">
                                        @if ($item['price'] !== null)
                                            <div class="flex justify-between items-baseline gap-2">
                                                <span class="text-[10px] font-bold text-gray-500 uppercase">{{ $item['price_label'] ?: 'Nominal' }}</span>
                                                <span class="text-base font-black {{ $isStrike ? 'line-through text-gray-400' : 'text-gray-900' }}">
                                                    Rp {{ number_format((float) $item['price'], 0, ',', '.') }}
                                                </span>
                                            </div>
                                            @if (($item['discount'] ?? 0) > 0 && !$isStrike)
                                                <div class="flex justify-between items-center text-[11px] text-rose-600">
                                                    <span>Diskon/Promo</span>
                                                    <span class="font-bold">-Rp {{ number_format((float) $item['discount'], 0, ',', '.') }}</span>
                                                </div>
                                            @endif
                                            @if ($item['profit'] !== null && !$isCancelled && !$isDraft)
                                                <div class="pt-2 border-t border-gray-200 flex justify-between items-center text-xs">
                                                    <span class="text-[10px] font-bold text-gray-500 uppercase">Margin (HPP {{ number_format((float) ($item['hpp'] ?? 0), 0, ',', '.') }})</span>
                                                    <span class="font-black {{ $item['profit'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                                        {{ $item['profit'] >= 0 ? '+' : '' }}Rp {{ number_format((float) $item['profit'], 0, ',', '.') }}
                                                    </span>
                                                </div>
                                            @endif
                                        @endif

                                        @if (!empty($item['doc_link']))
                                            <div class="pt-1 text-right">
                                                <a href="{{ $item['doc_link'] }}" wire:navigate
                                                    class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 hover:text-blue-800 hover:underline">
                                                    Lihat Dokumen
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                                    </svg>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
