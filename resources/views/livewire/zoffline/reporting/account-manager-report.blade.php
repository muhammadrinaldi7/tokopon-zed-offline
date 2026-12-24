<div class="p-6 bg-[#f7f7f7] min-h-screen">
    @php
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
        $statusBadgeClass = function (string $status): string {
            return match ($status) {
                'PROMO SELESAI' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                'PROMO BERJALAN' => 'bg-amber-100 text-amber-800 border-amber-200',
                'CUSTOM RANGE' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                'CUSTOM_INVALID' => 'bg-red-100 text-red-700 border-red-200',
                default => 'bg-gray-100 text-gray-600 border-gray-200',
            };
        };
        $activeItem = $activeTab === 'ig' ? $selectedPromo : $selectedRealPromo;
        $activePromoId = $activeItem?->id ?? 0;
    @endphp

    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-5 gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1.5">
                <a href="{{ route($inAdminWorkspace ? 'admin.reporting.index' : 'zoffline.reporting') }}" wire:navigate class="hover:text-[#1c69d4] transition-colors inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Pusat Laporan
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-700 font-bold">Account Marketing</span>
            </div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-bold text-gray-800 tracking-tight">Laporan Account Marketing</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200">
                    {{ $activeTab === 'ig' ? 'Analisis Promo IG' : 'Analisis Promo Riil (POS)' }}
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">
                Perbandingan QTY dan AMOUNT sebelum vs selama periode promo — mendukung Promo IG &amp; Promo Riil POS dengan rentang pembanding custom
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route($inAdminWorkspace ? 'admin.reporting.sales' : 'reporting.sales') }}" wire:navigate
                class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Laporan Penjualan</span>
            </a>
            @if ($activeTab === 'real')
                @can('manage-promos')
                    <a href="{{ route('admin.promos.index') }}" wire:navigate
                        class="inline-flex items-center gap-1.5 bg-white hover:bg-gray-50 text-[#1e3a5f] border border-blue-200 text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Kelola Promo</span>
                    </a>
                @endcan
            @endif
            <button wire:click="openCreateForm"
                class="inline-flex items-center gap-1.5 bg-[#1e3a5f] hover:bg-[#162d4a] active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Tambah Promo IG</span>
            </button>
        </div>
    </div>

    {{-- Tab Switcher --}}
    <div class="mb-4 inline-flex p-1 bg-white rounded-xl border border-gray-200 shadow-sm gap-1">
        <button type="button" wire:click="switchTab('ig')"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer {{ $activeTab === 'ig' ? 'bg-[#1e3a5f] text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100' }}">
            <span>Promo IG</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] {{ $activeTab === 'ig' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600' }}">
                {{ $igPromoCount }}
            </span>
        </button>
        <button type="button" wire:click="switchTab('real')"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition cursor-pointer {{ $activeTab === 'real' ? 'bg-[#1e3a5f] text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100' }}">
            <span>Promo Riil (POS)</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] {{ $activeTab === 'real' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600' }}">
                {{ $realPromoCount }}
            </span>
        </button>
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

        @if ($activeTab === 'real')
            <div class="bg-white px-3 py-2.5 rounded-xl border border-gray-200 shadow-sm flex items-center">
                <span class="text-xs text-gray-500 mr-2 font-medium shrink-0">Status Promo:</span>
                <select wire:model.live="realPromoStatusFilter"
                    class="border-none text-sm font-medium text-gray-700 focus:ring-0 bg-transparent p-0 cursor-pointer w-full truncate">
                    <option value="all">Semua Status</option>
                    <option value="running">Sedang Berjalan</option>
                    <option value="finished">Selesai</option>
                    <option value="other">Lainnya / Non-Aktif</option>
                </select>
            </div>
        @else
            <div class="bg-white px-4 py-2.5 rounded-xl border border-gray-200 shadow-sm flex items-center justify-between text-xs text-gray-500">
                <span>Total Promo IG Ditampilkan</span>
                <span class="text-sm font-bold text-gray-800">{{ $promos->count() }}</span>
            </div>
        @endif
    </div>

    @if (session()->has('am_success'))
        <div class="mb-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
            {{ session('am_success') }}
        </div>
    @endif

    {{-- Stacked Top-Down Layout --}}
    <div class="space-y-6">
        {{-- Top Card: Daftar Promo (Collapsible 3-4 Kolom Card Grid) --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <h2 class="text-sm font-bold text-gray-800 uppercase tracking-wider">
                        {{ $activeTab === 'ig' ? 'Daftar Promo IG' : 'Daftar Promo Riil (POS)' }}
                    </h2>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                        {{ $activeTab === 'ig' ? $promos->count() : $realPromos->count() }}
                    </span>
                </div>

                <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
                    <div class="relative w-full sm:w-64">
                        <input type="text" wire:model.live.debounce.300ms="promoSearch"
                            placeholder="{{ $activeTab === 'ig' ? 'Cari nama atau brand promo...' : 'Cari nama atau kode promo...' }}"
                            class="w-full rounded-xl border-gray-200 bg-slate-50 text-xs py-2 pl-8 pr-3 focus:bg-white focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                        <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <button type="button" wire:click="togglePromoList"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 cursor-pointer transition">
                        <svg class="w-3.5 h-3.5 transition-transform {{ $showPromoList ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                        <span>{{ $showPromoList ? 'Sembunyikan' : 'Tampilkan Daftar' }}</span>
                    </button>
                </div>
            </div>

            @if (! $showPromoList)
                <div class="px-5 py-3 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                    @if ($activeItem)
                        @php
                            $collapsedStatus = $activeItem->computed_periods['status'] ?? ($analysis['periods']['status'] ?? '-');
                        @endphp
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-gray-500">Promo Terpilih:</span>
                            <span class="font-bold text-gray-800">{{ $activeItem->name }}</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadgeClass($collapsedStatus) }}">
                                {{ $collapsedStatus }}
                            </span>
                        </div>
                    @else
                        <span class="text-gray-500">Belum ada promo terpilih.</span>
                    @endif
                    <button type="button" wire:click="togglePromoList" class="text-[#1e3a5f] font-bold hover:underline cursor-pointer">
                        Ganti Promo
                    </button>
                </div>
            @else
                @if ($activeTab === 'ig')
                    @if ($promos->isEmpty())
                        <div class="p-8 text-center">
                            <p class="text-sm text-gray-500 mb-3">Belum ada promo IG untuk filter ini.</p>
                            <button wire:click="openCreateForm"
                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-xs font-bold transition cursor-pointer">
                                + Buat Promo Pertama
                            </button>
                        </div>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 p-4 max-h-[340px] overflow-y-auto bg-slate-50/40">
                            @foreach ($promos as $promo)
                                @php
                                    $pStatus = $promo->computed_periods['status'] ?? 'PROMO SELESAI';
                                    $isSelected = $selectedPromo && $selectedPromo->id === $promo->id;
                                @endphp
                                <div wire:key="ig-promo-card-{{ $promo->id }}"
                                    wire:click="selectPromo({{ $promo->id }})"
                                    class="rounded-xl p-3.5 border transition cursor-pointer flex flex-col justify-between {{ $isSelected ? 'bg-blue-50/80 border-[#1e3a5f] ring-1 ring-[#1e3a5f] shadow-sm' : 'bg-white border-gray-200 hover:border-blue-300 hover:shadow-sm' }}">
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <h3 class="text-xs font-bold text-gray-800 leading-snug line-clamp-2">{{ $promo->name }}</h3>
                                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadgeClass($pStatus) }}">
                                                {{ $pStatus }}
                                            </span>
                                        </div>
                                        <div class="mt-2 text-[11px] text-gray-500 space-y-0.5">
                                            <div>
                                                Periode: <span class="font-semibold text-gray-700">{{ $this->formatRange($promo->start_date ?? $promo->posted_at, $promo->end_date) }}</span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-gray-400">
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
                                    </div>
                                    <div class="mt-2.5 pt-2 border-t border-gray-100 flex items-center justify-between" @click.stop>
                                        <div class="flex items-center gap-2">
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
                                        @if ($isSelected)
                                            <span class="text-[10px] font-bold text-[#1e3a5f]">Aktif</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @else
                    @if ($realPromos->isEmpty())
                        <div class="p-8 text-center">
                            <p class="text-sm text-gray-500">Belum ada promo riil POS yang sesuai dengan filter ini.</p>
                        </div>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 p-4 max-h-[340px] overflow-y-auto bg-slate-50/40">
                            @foreach ($realPromos as $rPromo)
                                @php
                                    $rStatus = $rPromo->computed_periods['status'] ?? 'TANPA JADWAL';
                                    $isSelected = $selectedRealPromo && $selectedRealPromo->id === $rPromo->id;
                                    $discountLabel = $rPromo->discount_type === 'percentage'
                                        ? rtrim(rtrim(number_format((float) $rPromo->discount_value, 2, ',', '.'), '0'), ',') . '%'
                                        : $formatRp((float) $rPromo->discount_value);
                                @endphp
                                <div wire:key="real-promo-card-{{ $rPromo->id }}"
                                    wire:click="selectRealPromo({{ $rPromo->id }})"
                                    class="rounded-xl p-3.5 border transition cursor-pointer flex flex-col justify-between {{ $isSelected ? 'bg-blue-50/80 border-[#1e3a5f] ring-1 ring-[#1e3a5f] shadow-sm' : 'bg-white border-gray-200 hover:border-blue-300 hover:shadow-sm' }}">
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <h3 class="text-xs font-bold text-gray-800 leading-snug line-clamp-2">{{ $rPromo->name }}</h3>
                                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusBadgeClass($rStatus) }}">
                                                {{ $rStatus }}
                                            </span>
                                        </div>
                                        <div class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                                            @if ($rPromo->code)
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold">{{ $rPromo->code }}</span>
                                            @endif
                                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">Diskon {{ $discountLabel }}</span>
                                            @if ($rPromo->is_bundle)
                                                <span class="px-1.5 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px] font-bold">Bundle</span>
                                            @endif
                                        </div>
                                        <div class="mt-2 text-[11px] text-gray-500 space-y-0.5">
                                            <div>
                                                Periode:
                                                <span class="font-semibold text-gray-700">
                                                    @if ($rPromo->start_date && $rPromo->end_date)
                                                        {{ $this->formatRange($rPromo->start_date, $rPromo->end_date) }}
                                                    @elseif ($rPromo->start_date)
                                                        Mulai {{ $this->formatDate($rPromo->start_date) }}
                                                    @else
                                                        Tanpa Batas Tanggal
                                                    @endif
                                                </span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-gray-400">
                                                @if ($rPromo->apply_to_all_items)
                                                    <span>Semua Produk</span>
                                                @else
                                                    <span>{{ $rPromo->skus_count }} SKU{{ $rPromo->is_bundle ? ' + ' . $rPromo->bundle_skus_count . ' Bundle' : '' }}</span>
                                                @endif
                                                @if ($rPromo->businessUnit)
                                                    <span>•</span>
                                                    <span>{{ $rPromo->businessUnit->name }}</span>
                                                @endif
                                                @if ($rPromo->branches->isNotEmpty())
                                                    <span>•</span>
                                                    <span>{{ $rPromo->branches->count() }} Cabang</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-2.5 pt-2 border-t border-gray-100 flex items-center justify-between text-[10px]">
                                        <span class="text-gray-400 uppercase">{{ $rPromo->category === 'brand' ? 'Sponsor Brand' : 'Internal' }}</span>
                                        @if ($isSelected)
                                            <span class="font-bold text-[#1e3a5f]">Aktif</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endif
            @endif
        </div>

        {{-- Bottom Card: Detail Analisis Promo (Full Width) --}}
        <div>
            @if (! $activeItem || ! $analysis)
                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-12 text-center">
                    <p class="text-sm text-gray-500">Pilih promo dari daftar di atas untuk melihat hasil analisis perbandingan.</p>
                </div>
            @else
                @php
                    $periods = $analysis['periods'];
                    $status = $periods['status'];
                    $totals = $analysis['totals'];
                    $rows = $analysis['rows'];
                    $isCustom = ! empty($periods['is_custom']);
                    $beforeDays = (int) ($periods['before_days'] ?? $periods['days'] ?? 0);
                    $promoDays = (int) ($periods['promo_days'] ?? $periods['days'] ?? 0);
                @endphp

                <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                    {{-- Header Navy --}}
                    <div class="bg-[#1e3a5f] text-white px-6 py-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-white/15 text-blue-100">
                                    {{ $activeTab === 'ig' ? 'Promo IG' : 'Promo Riil POS' }}
                                </span>
                                @if ($activeTab === 'real' && $selectedRealPromo?->code)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-indigo-500/40 text-white">
                                        {{ $selectedRealPromo->code }}
                                    </span>
                                @endif
                            </div>
                            <h2 class="text-xl font-bold tracking-tight uppercase mt-1">{{ $activeItem->name }}</h2>
                            <p class="text-xs text-blue-200 mt-0.5">
                                {{ $activeItem->businessUnit?->name ?? 'Semua Bisnis Unit' }}
                                @if ($branchFilter)
                                    • Cabang {{ $branchFilter }}
                                @elseif ($activeTab === 'real' && ! empty($analysis['promo_branches']))
                                    • Cabang Promo: {{ implode(', ', $analysis['promo_branches']) }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border {{ $statusBadgeClass($status) }}">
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
                        @if ($activeTab === 'ig')
                            <div>
                                <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Posting</div>
                                <div class="text-sm font-semibold text-gray-800 mt-0.5">{{ $this->formatDate($periods['posted_at']) }}</div>
                            </div>
                            <div>
                                <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Periode Resmi Promo</div>
                                <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                    @if ($periods['official'])
                                        {{ $this->formatRange($periods['official']['start'], $periods['official']['end']) }}
                                    @else
                                        -
                                    @endif
                                </div>
                            </div>
                        @else
                            @php
                                $rpDiscountLabel = $selectedRealPromo->discount_type === 'percentage'
                                    ? rtrim(rtrim(number_format((float) $selectedRealPromo->discount_value, 2, ',', '.'), '0'), ',') . '%'
                                    : $formatRp((float) $selectedRealPromo->discount_value);
                            @endphp
                            <div>
                                <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Diskon &amp; Cakupan</div>
                                <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                    {{ $rpDiscountLabel }}
                                    •
                                    {{ $selectedRealPromo->apply_to_all_items ? 'Semua Produk' : $selectedRealPromo->skus_count . ' SKU Target' }}
                                    {{ $selectedRealPromo->is_bundle ? ' + Bundle' : '' }}
                                </div>
                            </div>
                            <div>
                                <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Periode Resmi Promo</div>
                                <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                    @if ($periods['official'] && $periods['official']['start'] && $periods['official']['end'])
                                        {{ $this->formatRange($periods['official']['start'], $periods['official']['end']) }}
                                    @elseif ($periods['official'] && $periods['official']['start'])
                                        Mulai {{ $this->formatDate($periods['official']['start']) }}
                                    @else
                                        Tanpa Jadwal Tetap
                                    @endif
                                </div>
                            </div>
                        @endif
                        <div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Perbandingan Aktif</span>
                                @if ($isCustom)
                                    <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[9px] font-bold uppercase">Custom</span>
                                @endif
                            </div>
                            <div class="text-sm font-semibold text-gray-800 mt-0.5">
                                @if ($periods['before'] && $periods['promo'])
                                    {{ $this->formatRange($periods['before']['start'], $periods['before']['end']) }}
                                    vs
                                    {{ $this->formatRange($periods['promo']['start'], $periods['promo']['end']) }}
                                    <span class="text-gray-500 font-normal">
                                        @if ($beforeDays === $promoDays)
                                            (masing-masing {{ $promoDays }} hari)
                                        @else
                                            (Pembanding {{ $beforeDays }} hari vs Promo {{ $promoDays }} hari)
                                        @endif
                                    </span>
                                @else
                                    -
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Custom Range Control Bar --}}
                    <div class="px-6 py-3.5 bg-white border-b border-gray-200">
                        @if (! $useCustomRange)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="text-xs text-gray-500">
                                    Perbandingan saat ini menggunakan <span class="font-semibold text-gray-700">periode default promo</span>. Account Marketing dapat memilih range tanggal pembanding dan promo secara bebas.
                                </div>
                                <button type="button" wire:click="enableCustomRange"
                                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <span>Pilih Range Custom</span>
                                </button>
                            </div>
                        @else
                            <div class="space-y-3">
                                <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-3">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 flex-1">
                                        <div class="p-2.5 rounded-xl bg-slate-50 border border-gray-200">
                                            <div class="text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-1.5">Periode Pembanding (Sebelum)</div>
                                            <div class="flex items-center gap-2">
                                                <input type="date" wire:model="customBeforeStart"
                                                    class="w-full rounded-lg border-gray-300 text-xs focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                                <span class="text-xs text-gray-400 shrink-0">s/d</span>
                                                <input type="date" wire:model="customBeforeEnd"
                                                    class="w-full rounded-lg border-gray-300 text-xs focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                            </div>
                                        </div>

                                        <div class="p-2.5 rounded-xl bg-blue-50/50 border border-blue-200">
                                            <div class="text-[11px] font-bold text-[#1e3a5f] uppercase tracking-wider mb-1.5">Periode Promo (Target)</div>
                                            <div class="flex items-center gap-2">
                                                <input type="date" wire:model="customPromoStart"
                                                    class="w-full rounded-lg border-gray-300 text-xs focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                                <span class="text-xs text-gray-400 shrink-0">s/d</span>
                                                <input type="date" wire:model="customPromoEnd"
                                                    class="w-full rounded-lg border-gray-300 text-xs focus:border-[#1e3a5f] focus:ring-[#1e3a5f]">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2 shrink-0">
                                        <button type="button" wire:click="applyCustomRange"
                                            class="px-4 py-2 rounded-xl bg-[#1e3a5f] hover:bg-[#162d4a] text-white text-xs font-bold shadow-sm transition cursor-pointer">
                                            Terapkan Range
                                        </button>
                                        <button type="button" wire:click="resetCustomRange"
                                            class="px-3.5 py-2 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-gray-700 text-xs font-bold transition cursor-pointer">
                                            Reset ke Default
                                        </button>
                                    </div>
                                </div>

                                @if ($customRangeError || ($status === 'CUSTOM_INVALID' && ! empty($periods['error'])))
                                    <div class="px-3 py-2 rounded-lg bg-red-50 border border-red-200 text-xs text-red-700 font-medium">
                                        {{ $customRangeError ?? $periods['error'] }}
                                    </div>
                                @elseif ($isCustom && $beforeDays > 0 && $promoDays > 0 && $beforeDays !== $promoDays)
                                    <div class="px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
                                        Catatan: Jumlah hari periode pembanding ({{ $beforeDays }} hari) berbeda dengan periode promo ({{ $promoDays }} hari).
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    @if ($status === 'PROMO BERJALAN' && ! $isCustom)
                        <div class="px-6 py-2.5 bg-amber-50 border-b border-amber-200 text-xs text-amber-800 font-medium">
                            Perhitungan default bersifat sementara sampai data transaksi kemarin ({{ $this->formatDate($periods['promo']['end']) }}) karena periode promo masih berlangsung.
                        </div>
                    @elseif (in_array($status, ['BELUM MULAI', 'BELUM ADA DATA', 'TANPA JADWAL', 'NON-AKTIF'], true) && $periods['days'] <= 0)
                        <div class="p-8 text-center text-sm text-gray-500">
                            @if ($status === 'BELUM MULAI')
                                Periode default promo belum dimulai. Anda tetap dapat memilih range custom di atas untuk simulasi perbandingan.
                            @elseif ($status === 'BELUM ADA DATA')
                                Promo dimulai hari ini, data harian lengkap belum tersedia (hitungan default baru dimulai besok) atau pilih range custom di atas.
                            @elseif ($status === 'TANPA JADWAL')
                                Promo ini tidak memiliki tanggal mulai/berakhir tetap. Klik <strong>Pilih Range Custom</strong> di atas untuk menentukan rentang tanggal perbandingan.
                            @else
                                Promo berstatus non-aktif dan belum memiliki rentang perbandingan default. Gunakan <strong>Pilih Range Custom</strong> untuk melihat analisis historis.
                            @endif
                        </div>
                    @elseif ($status === 'INVALID' || $status === 'CUSTOM_INVALID')
                        <div class="p-8 text-center text-sm text-red-600">
                            {{ $periods['error'] ?? 'Periode promo tidak valid.' }}
                        </div>
                    @endif

                    @if ($periods['days'] > 0 && ! $customRangeError)
                        {{-- Ringkasan Perubahan --}}
                        <div class="p-6 border-b border-gray-200 space-y-5">
                            <div>
                                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">
                                    {{ $activeTab === 'real' ? 'Ringkasan Perubahan Penjualan SKU Target (Semua Transaksi)' : 'Ringkasan Perubahan' }}
                                </h3>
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
                                            <span class="text-xs font-bold text-[#1e3a5f] uppercase tracking-wider">AMOUNT (Penjualan Bersih)</span>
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

                            @if ($activeTab === 'real' && isset($analysis['promo_usage']))
                                @php $usage = $analysis['promo_usage']; @endphp
                                <div>
                                    <h3 class="text-xs font-bold text-emerald-700 uppercase tracking-wider mb-3">
                                        Realisasi Pemakaian Promo di Kasir (POS) — Periode Promo
                                    </h3>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3.5">
                                            <div class="text-[11px] font-semibold text-emerald-700">Transaksi Memakai Promo</div>
                                            <div class="text-xl font-bold text-emerald-900 mt-1">{{ number_format((int) $usage['orders_count'], 0, ',', '.') }}</div>
                                        </div>
                                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3.5">
                                            <div class="text-[11px] font-semibold text-emerald-700">Unit Memakai Promo</div>
                                            <div class="text-xl font-bold text-emerald-900 mt-1">{{ number_format((int) $usage['claimed_qty'], 0, ',', '.') }}</div>
                                        </div>
                                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3.5">
                                            <div class="text-[11px] font-semibold text-emerald-700">Total Diskon Promo Riil</div>
                                            <div class="text-xl font-bold text-emerald-900 mt-1">{{ $formatRp((float) $usage['total_discount']) }}</div>
                                        </div>
                                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3.5">
                                            <div class="text-[11px] font-semibold text-emerald-700">Penjualan Bersih Berpromo</div>
                                            <div class="text-xl font-bold text-emerald-900 mt-1">{{ $formatRp((float) $usage['claimed_amount']) }}</div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        {{-- Tabel Rincian Varian --}}
                        <div class="p-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">
                                    Daftar Produk / Varian ({{ count($rows) }})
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
                                        <tbody wire:key="variant-{{ $activeTab }}-{{ $activePromoId }}-{{ $idx }}" x-data="{ open: false }" class="divide-y divide-gray-100">
                                            <tr @click="open = !open"
                                                class="cursor-pointer transition {{ $idx % 2 === 0 ? 'bg-white hover:bg-blue-50/40' : 'bg-slate-50/80 hover:bg-blue-50/40' }}">
                                                <td class="px-3 py-2.5 text-center text-gray-500 font-medium">{{ $idx + 1 }}</td>
                                                <td class="px-3 py-2.5 font-semibold text-gray-800">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <svg class="w-3.5 h-3.5 text-gray-400 transition-transform shrink-0"
                                                            :class="{ 'rotate-90 text-[#1e3a5f]': open }"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                                        </svg>
                                                        <span>{{ $row['name'] }}</span>
                                                        <span class="text-[10px] font-normal text-gray-400">({{ count($row['colors']) }} SKU)</span>
                                                        @if ($activeTab === 'real' && ! empty($row['category']) && $row['category'] !== '-')
                                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-medium">{{ $row['category'] }}</span>
                                                        @endif
                                                        @if ($activeTab === 'real' && ($row['promo_used_qty'] ?? 0) > 0)
                                                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                                                Klaim POS: {{ $row['promo_used_qty'] }} unit ({{ $formatRp((float) ($row['promo_discount'] ?? 0)) }})
                                                            </span>
                                                        @endif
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
                                                        @if ($activeTab === 'real' && ($c['promo_used_qty'] ?? 0) > 0)
                                                            <span class="ml-1.5 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold">
                                                                Klaim POS: {{ $c['promo_used_qty'] }} ({{ $formatRp((float) ($c['promo_discount'] ?? 0)) }})
                                                            </span>
                                                        @endif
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
