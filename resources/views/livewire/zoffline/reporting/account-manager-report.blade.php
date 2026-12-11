<div class="p-6 bg-[#f7f7f7] min-h-screen">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl font-bold text-gray-800 tracking-tight">Laporan Account Marketing</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200">
                    Analisis Promo IG
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">Perbandingan QTY dan AMOUNT sebelum vs selama periode promo (khusus HP, Tablet, Laptop)</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('reporting.sales') }}" wire:navigate
                class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Laporan Penjualan</span>
            </a>
            <button wire:click="openCreateForm"
                class="inline-flex items-center gap-1.5 bg-[#1e3a5f] hover:bg-[#162d4a] active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Tambah Promo IG</span>
            </button>
        </div>
    </div>

    {{-- Filter Bar --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6">
        <div class="bg-white px-3 py-2.5 rounded-xl border border-gray-200 shadow-sm flex items-center">
            <span class="text-xs text-gray-500 mr-2 font-medium shrink-0">Unit Bisnis:</span>
            <select wire:model.live="businessUnitFilter"
                class="border-none text-sm font-bold text-gray-800 focus:ring-0 bg-transparent p-0 cursor-pointer w-full truncate">
                <option value="all">Semua Bisnis Unit</option>
                @foreach ($businessUnits as $bu)
                    <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="bg-white px-3 py-2.5 rounded-xl border border-gray-200 shadow-sm flex items-center">
            <span class="text-xs text-gray-500 mr-2 font-medium shrink-0">Cabang:</span>
            <select wire:model.live="branchFilter"
                class="border-none text-sm font-medium text-gray-700 focus:ring-0 bg-transparent p-0 cursor-pointer w-full truncate">
                <option value="">Semua Cabang</option>
                @foreach ($availableBranches as $branch)
                    <option value="{{ $branch }}">{{ $branch }}</option>
                @endforeach
            </select>
        </div>

        <div class="bg-white px-4 py-2.5 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between text-xs text-gray-500">
            <span>Total Promo Tersimpan</span>
            <span class="text-sm font-bold text-gray-800">{{ $promos->count() }}</span>
        </div>
    </div>

    @if (session()->has('am_success'))
        <div class="mb-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
            {{ session('am_success') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- Daftar Promo --}}
        <div class="lg:col-span-4 bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">Daftar Promo IG</h2>
                <span class="text-xs text-gray-400">Terbaru</span>
            </div>

            @if ($promos->isEmpty())
                <div class="p-8 text-center">
                    <p class="text-sm text-gray-500 mb-3">Belum ada promo IG untuk filter ini.</p>
                    <button wire:click="openCreateForm"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-bold transition cursor-pointer">
                        + Buat Promo Pertama
                    </button>
                </div>
            @else
                <div class="divide-y divide-gray-100 max-h-[70vh] overflow-y-auto">
                    @foreach ($promos as $promo)
                        @php
                            $pStatus = $promo->computed_periods['status'] ?? 'PROMO SELESAI';
                            $badgeClass = match ($pStatus) {
                                'PROMO SELESAI' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                'PROMO BERJALAN' => 'bg-amber-100 text-amber-800 border-amber-200',
                                default => 'bg-gray-100 text-gray-600 border-gray-200',
                            };
                            $isSelected = $selectedPromo && $selectedPromo->id === $promo->id;
                        @endphp
                        <div wire:key="promo-item-{{ $promo->id }}"
                            class="p-4 transition cursor-pointer {{ $isSelected ? 'bg-blue-50/70 border-l-4 border-l-[#1e3a5f]' : 'hover:bg-gray-50' }}"
                            wire:click="selectPromo({{ $promo->id }})">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-sm font-bold text-gray-800 leading-snug">{{ $promo->name }}</h3>
                                <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeClass }}">
                                    {{ $pStatus }}
                                </span>
                            </div>
                            <div class="mt-1.5 text-xs text-gray-500 space-y-0.5">
                                <div>
                                    Periode: <span class="font-medium text-gray-700">{{ $this->formatRange($promo->start_date ?? $promo->posted_at, $promo->end_date) }}</span>
                                </div>
                                <div class="flex items-center gap-2 text-[11px] text-gray-400">
                                    <span>Posting: {{ $this->formatDate($promo->posted_at) }}</span>
                                    <span>•</span>
                                    @if ($promo->scope === 'brand')
                                        <span>Brand {{ $promo->brand_name }}</span>
                                    @else
                                        <span>{{ $promo->skus_count }} SKU</span>
                                    @endif
                                    @if ($promo->businessUnit)
                                        <span>•</span>
                                        <span>{{ $promo->businessUnit->name }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="mt-2.5 flex items-center gap-2" @click.stop>
                                <button wire:click="openEditForm({{ $promo->id }})"
                                    class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                                    Edit
                                </button>
                                <span class="text-gray-300">|</span>
                                <button wire:click="deletePromo({{ $promo->id }})"
                                    wire:confirm="Hapus promo '{{ $promo->name }}'?"
                                    class="text-[11px] font-semibold text-red-600 hover:text-red-800 cursor-pointer">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Detail Analisis Promo --}}
        <div class="lg:col-span-8">
            @if (! $selectedPromo || ! $analysis)
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-12 text-center">
                    <p class="text-sm text-gray-500">Pilih promo dari daftar di sebelah kiri untuk melihat hasil analisis.</p>
                </div>
            @else
                @php
                    $periods = $analysis['periods'];
                    $status = $periods['status'];
                    $totals = $analysis['totals'];
                    $rows = $analysis['rows'];
                    $badgeClass = match ($status) {
                        'PROMO SELESAI' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        'PROMO BERJALAN' => 'bg-amber-100 text-amber-800 border-amber-200',
                        default => 'bg-gray-100 text-gray-600 border-gray-200',
                    };
                    $formatRp = function (float $val, bool $withPlus = false): string {
                        $abs = number_format(abs($val), 0, ',', '.');
                        if ($val < 0) {
                            return '-Rp ' . $abs;
                        }
                        if ($withPlus && $val > 0) {
                            return '+Rp ' . $abs;
                        }
                        return 'Rp ' . $abs;
                    };
                    $formatPct = function (?float $pct): string {
                        if ($pct === null) {
                            return '—';
                        }
                        $sign = $pct > 0 ? '+' : '';
                        return $sign . number_format($pct, 2, ',', '.') . '%';
                    };
                    $diffTone = function (float|int $diff): string {
                        if ($diff > 0) {
                            return 'text-emerald-600';
                        }
                        if ($diff < 0) {
                            return 'text-red-600';
                        }
                        return 'text-gray-500';
                    };
                @endphp

                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    {{-- Header Navy --}}
                    <div class="bg-[#1e3a5f] text-white px-6 py-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-bold tracking-tight uppercase">{{ $selectedPromo->name }}</h2>
                            @if ($selectedPromo->businessUnit)
                                <p class="text-xs text-blue-200 mt-0.5">{{ $selectedPromo->businessUnit->name }}{{ $branchFilter ? ' • Cabang ' . $branchFilter : '' }}</p>
                            @elseif ($branchFilter)
                                <p class="text-xs text-blue-200 mt-0.5">Cabang {{ $branchFilter }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
                                {{ $status }}
                            </span>
                            @if ($periods['days'] > 0)
                                <button wire:click="exportExcel"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <span>Export Excel</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Metadata --}}
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 px-6 py-4 bg-slate-50 border-b border-gray-200 text-xs">
                        <div>
                            <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Posting</div>
                            <div class="text-sm font-semibold text-gray-800 mt-0.5">{{ $this->formatDate($periods['posted_at']) }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Periode Promo</div>
                            <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                @if ($periods['official'])
                                    {{ $this->formatRange($periods['official']['start'], $periods['official']['end']) }}
                                @else
                                    -
                                @endif
                            </div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Perbandingan</div>
                            <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                @if ($periods['before'] && $periods['promo'])
                                    {{ $this->formatRange($periods['before']['start'], $periods['before']['end']) }}
                                    vs
                                    {{ $this->formatRange($periods['promo']['start'], $periods['promo']['end']) }}
                                    <span class="text-gray-500 font-normal">(masing-masing {{ $periods['days'] }} hari)</span>
                                @else
                                    -
                                @endif
                            </div>
                        </div>
                    </div>

                    @if ($status === 'PROMO BERJALAN')
                        <div class="px-6 py-2.5 bg-amber-50 border-b border-amber-200 text-xs text-amber-800 font-medium">
                            Perhitungan bersifat sementara sampai data transaksi kemarin ({{ $this->formatDate($periods['promo']['end']) }}) karena periode promo masih berlangsung.
                        </div>
                    @elseif ($status === 'BELUM MULAI' || $status === 'BELUM ADA DATA')
                        <div class="p-8 text-center text-sm text-gray-500">
                            {{ $status === 'BELUM MULAI' ? 'Periode promo belum dimulai.' : 'Promo dimulai hari ini, data harian lengkap belum tersedia (hitungan baru dimulai besok).' }}
                        </div>
                    @elseif ($status === 'INVALID')
                        <div class="p-8 text-center text-sm text-red-600">
                            {{ $periods['error'] ?? 'Periode promo tidak valid.' }}
                        </div>
                    @endif

                    @if ($periods['days'] > 0)
                        {{-- Ringkasan Perubahan --}}
                        <div class="p-6 border-b border-gray-200">
                            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Ringkasan Perubahan</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {{-- Kartu QTY --}}
                                <div class="rounded-xl border border-blue-100 bg-blue-50/40 p-4">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-[#1e3a5f] uppercase tracking-wider">QTY Terjual</span>
                                        <span class="text-xs font-bold {{ $diffTone($totals['qty_diff']) }}">
                                            {{ $totals['qty_diff'] > 0 ? '+' : '' }}{{ number_format($totals['qty_diff'], 0, ',', '.') }}
                                            ({{ $formatPct($totals['qty_pct']) }})
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4 mt-3">
                                        <div>
                                            <div class="text-[11px] text-gray-500">Sebelum</div>
                                            <div class="text-2xl font-bold text-gray-700">{{ number_format($totals['qty_before'], 0, ',', '.') }}</div>
                                        </div>
                                        <div>
                                            <div class="text-[11px] text-gray-500">Selama Promo</div>
                                            <div class="text-2xl font-bold text-[#1e3a5f]">{{ number_format($totals['qty_promo'], 0, ',', '.') }}</div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Kartu AMOUNT --}}
                                <div class="rounded-xl border border-blue-100 bg-blue-50/40 p-4">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-[#1e3a5f] uppercase tracking-wider">AMOUNT</span>
                                        <span class="text-xs font-bold {{ $diffTone($totals['amount_diff']) }}">
                                            {{ $formatRp($totals['amount_diff'], true) }}
                                            ({{ $formatPct($totals['amount_pct']) }})
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-4 mt-3">
                                        <div>
                                            <div class="text-[11px] text-gray-500">Sebelum</div>
                                            <div class="text-xl font-bold text-gray-700">{{ $formatRp($totals['amount_before']) }}</div>
                                        </div>
                                        <div>
                                            <div class="text-[11px] text-gray-500">Selama Promo</div>
                                            <div class="text-xl font-bold text-[#1e3a5f]">{{ $formatRp($totals['amount_promo']) }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Tabel Rincian Varian --}}
                        <div class="p-6">
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">
                                    Daftar Produk / Varian yang Dipromosikan ({{ count($rows) }})
                                </h3>
                                <span class="text-[11px] text-gray-400">Klik baris varian untuk melihat rincian warna / SKU</span>
                            </div>

                            <div class="overflow-x-auto border border-gray-200 rounded-xl">
                                <table class="min-w-full text-xs">
                                    <thead class="bg-[#1e3a5f] text-white">
                                        <tr>
                                            <th class="px-3 py-3 text-center font-bold w-10">NO</th>
                                            <th class="px-3 py-3 text-left font-bold">NAMA PRODUK / VARIAN</th>
                                            <th class="px-3 py-3 text-right font-bold">QTY SEBELUM</th>
                                            <th class="px-3 py-3 text-right font-bold">QTY PROMO</th>
                                            <th class="px-3 py-3 text-right font-bold">SELISIH</th>
                                            <th class="px-3 py-3 text-right font-bold">% PERUBAHAN</th>
                                            <th class="px-3 py-3 text-right font-bold">AMOUNT SEBELUM</th>
                                            <th class="px-3 py-3 text-right font-bold">AMOUNT PROMO</th>
                                            <th class="px-3 py-3 text-right font-bold">SELISIH AMOUNT</th>
                                            <th class="px-3 py-3 text-right font-bold">%</th>
                                        </tr>
                                    </thead>
                                    @forelse ($rows as $idx => $row)
                                        <tbody x-data="{ open: false }" class="divide-y divide-gray-100">
                                            <tr @click="open = !open"
                                                class="cursor-pointer transition {{ $idx % 2 === 0 ? 'bg-white hover:bg-blue-50/40' : 'bg-slate-50/80 hover:bg-blue-50/40' }}">
                                                <td class="px-3 py-2.5 text-center text-gray-500 font-medium">{{ $idx + 1 }}</td>
                                                <td class="px-3 py-2.5 font-semibold text-gray-800">
                                                    <div class="flex items-center gap-1.5">
                                                        <svg class="w-3.5 h-3.5 text-gray-400 transition-transform shrink-0"
                                                            :class="{ 'rotate-90 text-[#1e3a5f]': open }"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                                        </svg>
                                                        <span>{{ $row['name'] }}</span>
                                                        <span class="text-[10px] font-normal text-gray-400">({{ count($row['colors']) }} SKU)</span>
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2.5 text-right tabular-nums text-gray-700">{{ number_format($row['qty_before'], 0, ',', '.') }}</td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-bold text-gray-900">{{ number_format($row['qty_promo'], 0, ',', '.') }}</td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-semibold {{ $diffTone($row['qty_diff']) }}">
                                                    {{ $row['qty_diff'] > 0 ? '+' : '' }}{{ number_format($row['qty_diff'], 0, ',', '.') }}
                                                </td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-semibold {{ $diffTone($row['qty_diff']) }}">
                                                    {{ $formatPct($row['qty_pct']) }}
                                                </td>
                                                <td class="px-3 py-2.5 text-right tabular-nums text-gray-700 whitespace-nowrap">{{ $formatRp($row['amount_before']) }}</td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-bold text-gray-900 whitespace-nowrap">{{ $formatRp($row['amount_promo']) }}</td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-semibold whitespace-nowrap {{ $diffTone($row['amount_diff']) }}">
                                                    {{ $formatRp($row['amount_diff'], true) }}
                                                </td>
                                                <td class="px-3 py-2.5 text-right tabular-nums font-semibold {{ $diffTone($row['amount_diff']) }}">
                                                    {{ $formatPct($row['amount_pct']) }}
                                                </td>
                                            </tr>
                                            @foreach ($row['colors'] as $c)
                                                <tr x-show="open" x-cloak class="bg-blue-50/30 text-[11px] text-gray-600">
                                                    <td class="px-3 py-2"></td>
                                                    <td class="px-3 py-2 pl-8">
                                                        <span class="font-medium text-gray-700">{{ $c['color'] !== '-' ? $c['color'] : $c['name'] }}</span>
                                                        <span class="text-gray-400 ml-1">({{ $c['item_no'] }})</span>
                                                    </td>
                                                    <td class="px-3 py-2 text-right tabular-nums">{{ number_format($c['qty_before'], 0, ',', '.') }}</td>
                                                    <td class="px-3 py-2 text-right tabular-nums font-semibold">{{ number_format($c['qty_promo'], 0, ',', '.') }}</td>
                                                    <td class="px-3 py-2 text-right tabular-nums {{ $diffTone($c['qty_diff']) }}">
                                                        {{ $c['qty_diff'] > 0 ? '+' : '' }}{{ number_format($c['qty_diff'], 0, ',', '.') }}
                                                    </td>
                                                    <td class="px-3 py-2 text-right tabular-nums {{ $diffTone($c['qty_diff']) }}">
                                                        {{ $formatPct($c['qty_pct']) }}
                                                    </td>
                                                    <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap">{{ $formatRp($c['amount_before']) }}</td>
                                                    <td class="px-3 py-2 text-right tabular-nums font-semibold whitespace-nowrap">{{ $formatRp($c['amount_promo']) }}</td>
                                                    <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap {{ $diffTone($c['amount_diff']) }}">
                                                        {{ $formatRp($c['amount_diff'], true) }}
                                                    </td>
                                                    <td class="px-3 py-2 text-right tabular-nums {{ $diffTone($c['amount_diff']) }}">
                                                        {{ $formatPct($c['amount_pct']) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    @empty
                                        <tbody>
                                            <tr>
                                                <td colspan="10" class="px-4 py-8 text-center text-gray-500">
                                                    Tidak ada transaksi untuk produk pada periode ini.
                                                </td>
                                            </tr>
                                        </tbody>
                                    @endforelse
                                    <tfoot class="bg-slate-100 border-t-2 border-[#1e3a5f] font-bold text-gray-900">
                                        <tr>
                                            <td class="px-3 py-3"></td>
                                            <td class="px-3 py-3 uppercase">TOTAL</td>
                                            <td class="px-3 py-3 text-right tabular-nums">{{ number_format($totals['qty_before'], 0, ',', '.') }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums">{{ number_format($totals['qty_promo'], 0, ',', '.') }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums {{ $diffTone($totals['qty_diff']) }}">
                                                {{ $totals['qty_diff'] > 0 ? '+' : '' }}{{ number_format($totals['qty_diff'], 0, ',', '.') }}
                                            </td>
                                            <td class="px-3 py-3 text-right tabular-nums {{ $diffTone($totals['qty_diff']) }}">
                                                {{ $formatPct($totals['qty_pct']) }}
                                            </td>
                                            <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap">{{ $formatRp($totals['amount_before']) }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap">{{ $formatRp($totals['amount_promo']) }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap {{ $diffTone($totals['amount_diff']) }}">
                                                {{ $formatRp($totals['amount_diff'], true) }}
                                            </td>
                                            <td class="px-3 py-3 text-right tabular-nums {{ $diffTone($totals['amount_diff']) }}">
                                                {{ $formatPct($totals['amount_pct']) }}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Modal Form Promo IG --}}
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 overflow-y-auto">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-6 py-4 bg-[#1e3a5f] text-white flex items-center justify-between">
                    <h3 class="text-base font-bold">{{ $promoId ? 'Edit Promo IG' : 'Tambah Promo IG Baru' }}</h3>
                    <button wire:click="closeForm" class="text-blue-200 hover:text-white cursor-pointer">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-6 overflow-y-auto space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Nama Promo <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="name" placeholder="Contoh: GEBYAR DISKON iPHONE"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                            @error('name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Unit Bisnis</label>
                            <select wire:model.live="formBusinessUnitId"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                <option value="">Semua Bisnis Unit</option>
                                @foreach ($businessUnits as $bu)
                                    <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Posting IG</label>
                            <input type="date" wire:model="posted_at"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                            @error('posted_at') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Mulai Promo</label>
                            <input type="date" wire:model="start_date"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                            <p class="text-[11px] text-gray-400 mt-0.5">Kosongkan jika pakai tanggal posting</p>
                            @error('start_date') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Berakhir <span class="text-red-500">*</span></label>
                            <input type="date" wire:model="end_date"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                            @error('end_date') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- Cakupan Produk --}}
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-2">Cakupan Produk</label>
                        <div class="flex gap-4">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-sm">
                                <input type="radio" wire:model.live="scope" value="sku" class="text-[#1e3a5f] focus:ring-[#1e3a5f]">
                                <span>Pilih SKU Satu per Satu</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer text-sm">
                                <input type="radio" wire:model.live="scope" value="brand" class="text-[#1e3a5f] focus:ring-[#1e3a5f]">
                                <span>Semua HP/Tablet/Laptop Brand</span>
                            </label>
                        </div>
                    </div>

                    @if ($scope === 'brand')
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Pilih Brand <span class="text-red-500">*</span></label>
                            <select wire:model="brand_name"
                                class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                <option value="">-- Pilih Brand --</option>
                                @foreach ($availableBrands as $brand)
                                    <option value="{{ $brand }}">{{ $brand }}</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-gray-400 mt-1">Hanya varian HP/Tablet/Laptop yang punya transaksi di salah satu periode yang ditampilkan.</p>
                            @error('brand_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Cari &amp; Tambah SKU (HP / Tablet / Laptop)</label>
                                <input type="text" wire:model.live.debounce.300ms="skuSearch"
                                    placeholder="Ketik minimal 2 karakter nama produk atau kode SKU..."
                                    class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                            </div>

                            @if ($skuResults->isNotEmpty())
                                <div class="border border-gray-200 rounded-xl max-h-44 overflow-y-auto divide-y divide-gray-100">
                                    @foreach ($skuResults as $sku)
                                        @php $already = in_array((int) $sku->id, $selectedSkuIds, true); @endphp
                                        <div class="px-3 py-2 flex items-center justify-between text-xs hover:bg-gray-50">
                                            <div>
                                                <div class="font-semibold text-gray-800">{{ $sku->name }}</div>
                                                <div class="text-[11px] text-gray-400">{{ $sku->item_no }} • {{ $sku->categoryName }} • {{ $sku->brandName }}</div>
                                            </div>
                                            @if ($already)
                                                <span class="text-[11px] font-bold text-emerald-600">Dipilih</span>
                                            @else
                                                <button type="button" wire:click="addSku({{ $sku->id }})"
                                                    class="px-2.5 py-1 rounded-lg bg-[#1e3a5f] hover:bg-[#162d4a] text-white text-[11px] font-bold cursor-pointer">
                                                    + Pilih
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @elseif (mb_strlen(trim($skuSearch)) >= 2)
                                <p class="text-xs text-gray-400">Tidak ditemukan SKU HP/Tablet/Laptop untuk kata kunci tersebut.</p>
                            @endif

                            <div>
                                <div class="text-xs font-bold text-gray-700 mb-1.5">SKU Terpilih ({{ $selectedSkus->count() }})</div>
                                @if ($selectedSkus->isEmpty())
                                    <div class="p-3 rounded-xl border border-dashed border-gray-300 text-xs text-gray-400 text-center">
                                        Belum ada SKU dipilih.
                                    </div>
                                @else
                                    <div class="border border-gray-200 rounded-xl max-h-48 overflow-y-auto divide-y divide-gray-100">
                                        @foreach ($selectedSkus as $sel)
                                            <div class="px-3 py-2 flex items-center justify-between text-xs bg-slate-50">
                                                <div>
                                                    <span class="font-semibold text-gray-800">{{ $sel->name }}</span>
                                                    <span class="text-[11px] text-gray-400 ml-1">({{ $sel->item_no }})</span>
                                                </div>
                                                <button type="button" wire:click="removeSku({{ $sel->id }})"
                                                    class="text-red-600 hover:text-red-800 font-bold text-[11px] cursor-pointer">
                                                    Hapus
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                @error('selectedSkuIds') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Catatan (Opsional)</label>
                        <textarea wire:model="notes" rows="2" placeholder="Catatan tambahan promo..."
                            class="w-full rounded-xl border-gray-300 text-sm focus:border-[#1e3a5f] focus:ring-[#1e3a5f]"></textarea>
                    </div>
                </div>

                <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex items-center justify-end gap-2">
                    <button type="button" wire:click="closeForm"
                        class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-gray-700 text-xs font-bold hover:bg-gray-50 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" wire:click="savePromo"
                        class="px-4 py-2 rounded-xl bg-[#1e3a5f] hover:bg-[#162d4a] text-white text-xs font-bold shadow-sm cursor-pointer">
                        Simpan Promo
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
