<div x-data="window.createNiimbotPricingUI($wire)" class="max-w-7xl mx-auto p-3 md:p-6 min-h-screen space-y-6">
    {{-- Header --}}
    <div
        class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white rounded-3xl p-5 md:p-6 shadow-xs border border-gray-100">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-black text-gray-900 tracking-tight">Kontrol Harga Unit (IMEI)</h1>
                <span
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700">Per-IMEI</span>
                @if ($activeWarehouseName)
                    <span
                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        {{ $lockedWarehouseId ? 'Toko Login:' : 'Gudang:' }} {{ $activeWarehouseName }}
                    </span>
                @else
                    <span
                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-gray-100 text-gray-700 border border-gray-200">
                        Semua Gudang
                    </span>
                @endif
            </div>
            <p class="text-xs md:text-sm text-gray-500 mt-1">
                Atur harga jual tiap unit fisik IMEI. Unit yang belum diset harganya akan ditahan otomatis dari katalog
                Web &amp; Mobile App.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($isCrossWh && $userWarehouseId)
                @if ((string) $filterWarehouseId !== (string) $userWarehouseId)
                    <button type="button" wire:click="useMyWarehouse"
                        class="px-3.5 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-xl text-xs font-bold transition cursor-pointer">
                        Toko Saya ({{ $userWarehouseName }})
                    </button>
                @else
                    <button type="button" wire:click="showAllWarehouses"
                        class="px-3.5 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition cursor-pointer">
                        Lihat Semua Gudang
                    </button>
                @endif
            @endif
            @if ($isGlobal && $businessUnits->isNotEmpty())
                <select wire:model.live="selectedBuId"
                    class="px-3.5 py-2 bg-indigo-50 border border-indigo-200 rounded-xl text-xs font-bold text-indigo-900 focus:ring-2 focus:ring-indigo-500 outline-none">
                    @foreach ($businessUnits as $bu)
                        <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                    @endforeach
                </select>
            @endif
            <button type="button" wire:ignore @click="openSettingsModal(status.connected ? 'layout' : 'connect')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition shadow-2xs cursor-pointer inline-flex items-center gap-2 border"
                :class="status.connected
                    ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200'
                    : 'bg-white hover:bg-gray-50 text-gray-700 border-gray-200'">
                <span class="w-2 h-2 rounded-full shrink-0"
                    :class="status.connected ? 'bg-emerald-500 animate-pulse' : 'bg-gray-400'"></span>
                <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span x-show="!status.connected">Label B1</span>
                <span x-show="status.connected" x-cloak class="inline-flex items-center gap-1.5">
                    <span x-text="status.deviceName || 'Niimbot B1'"></span>
                    <span class="px-1.5 py-0.5 rounded bg-emerald-200/70 text-[10px] uppercase"
                        x-text="status.transport === 'serial' ? 'USB' : 'BT'"></span>
                    <template x-if="status.batteryPercent !== null">
                        <span class="text-[10px] font-semibold" x-text="status.batteryPercent + '%'"></span>
                    </template>
                </span>
            </button>
            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel"
                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-2xs cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span wire:loading.remove wire:target="exportExcel">Export Excel</span>
                <span wire:loading wire:target="exportExcel">Menyiapkan...</span>
            </button>
            @if (!$isFlApprovalActive)
                <button type="button" wire:click="openImportModal"
                    class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-2xs cursor-pointer inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    <span>Import Harga</span>
                </button>
            @else
                <button type="button" disabled
                    title="Import massal dikhususkan untuk BM / Manager / Admin saat aturan Approval Harga Jual aktif."
                    class="px-3.5 py-2 bg-gray-100 text-gray-400 border border-gray-200 rounded-xl text-xs font-bold cursor-not-allowed inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                    <span>Import Harga (Dikunci)</span>
                </button>
            @endif
            <a href="{{ route('zoffline') }}" wire:navigate
                class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition">
                &larr; Kembali ke Menu
            </a>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-4">
        <button type="button" wire:click="setTab('unpriced')"
            class="text-left p-4 rounded-2xl border transition cursor-pointer {{ $filterTab === 'unpriced' ? 'bg-rose-50 border-rose-300 ring-2 ring-rose-500/20' : 'bg-white border-gray-100 hover:border-rose-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-rose-600">Ditahan Online (Belum Set Harga)</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['unpriced']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Wajib diisi agar tayang online</p>
        </button>

        <button type="button" wire:click="setTab('priced')"
            class="text-left p-4 rounded-2xl border transition cursor-pointer {{ $filterTab === 'priced' ? 'bg-emerald-50 border-emerald-300 ring-2 ring-emerald-500/20' : 'bg-white border-gray-100 hover:border-emerald-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Siap Jual / Tayang Online</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['priced']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Sudah memiliki harga jual IMEI</p>
        </button>

        <button type="button" wire:click="setTab('aging')"
            class="text-left p-4 rounded-2xl border transition cursor-pointer {{ $filterTab === 'aging' ? 'bg-amber-50 border-amber-300 ring-2 ring-amber-500/20' : 'bg-white border-gray-100 hover:border-amber-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Aging Stock (&gt; 30 Hari)</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['aging']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Prioritas evaluasi re-pricing</p>
        </button>

        <button type="button" wire:click="setTab('all')"
            class="text-left p-4 rounded-2xl border transition cursor-pointer {{ $filterTab === 'all' ? 'bg-indigo-50 border-indigo-300 ring-2 ring-indigo-500/20' : 'bg-white border-gray-100 hover:border-indigo-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Total Unit Ready</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">
                {{ number_format($stats['total_available']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Stok status Available</p>
        </button>
    </div>

    {{-- Scan & Filters Bar --}}
    <div class="bg-white rounded-3xl p-4 md:p-5 shadow-xs border border-gray-100 space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
            {{-- Scan Barcode IMEI --}}
            <form wire:submit="scanImeiToEdit" class="sm:col-span-2 lg:col-span-3 flex gap-2">
                <input type="text" wire:model="scanImei" placeholder="Scan / ketik IMEI lalu Enter..."
                    class="w-full px-3.5 py-2.5 bg-indigo-50/50 border border-indigo-200 rounded-xl text-xs font-mono font-bold text-gray-900 focus:ring-2 focus:ring-indigo-500 outline-none">
                <button type="submit"
                    class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shrink-0 transition cursor-pointer">
                    Set Cepat
                </button>
            </form>

            {{-- Search --}}
            <div class="sm:col-span-2 lg:col-span-3">
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama HP, SKU, proyek, atau IMEI..."
                    class="w-full px-3.5 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-800 focus:ring-2 focus:ring-indigo-500 outline-none">
            </div>

            {{-- Filter Proyek --}}
            <div class="lg:col-span-2">
                <select wire:model.live="filterProyek"
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-semibold text-gray-700 outline-none">
                    <option value="">Semua Proyek</option>
                    @foreach ($proyeks as $p)
                        <option value="{{ $p }}">{{ $p }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Brand --}}
            <div class="lg:col-span-2">
                <select wire:model.live="filterBrand"
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-semibold text-gray-700 outline-none">
                    <option value="">Semua Merek</option>
                    @foreach ($brands as $b)
                        <option value="{{ $b }}">{{ $b }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Gudang --}}
            <div class="lg:col-span-2">
                <select wire:model.live="filterWarehouseId" {{ $lockedWarehouseId !== null ? 'disabled' : '' }}
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-semibold text-gray-700 outline-none disabled:opacity-70">
                    @if ($lockedWarehouseId === null)
                        <option value="">Semua Gudang</option>
                    @endif
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-bold text-gray-500">Status Label:</span>
                <select wire:model.live="filterPrintStatus"
                    class="px-3 py-1.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-semibold text-gray-700 outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Semua Status Label</option>
                    <option value="unprinted">Belum Print / Cetak Ulang ({{ number_format($stats['need_label_print'] ?? 0) }})</option>
                    <option value="printed">Sudah Print Label</option>
                </select>
            </div>
            <div wire:ignore class="flex items-center gap-2 text-[11px] text-gray-500">
                <span>Ukuran aktif: <strong class="text-gray-800" x-text="config.widthMm + '×' + config.heightMm + ' mm'"></strong></span>
                <button type="button" @click="openSettingsModal('layout')"
                    class="font-bold text-indigo-600 hover:underline cursor-pointer">
                    Atur Ukuran &amp; Layout
                </button>
            </div>
        </div>
    </div>

    {{-- Table List Unit IMEI --}}
    <div class="bg-white rounded-3xl shadow-xs border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr
                        class="bg-gray-50/90 border-b border-gray-200 text-[11px] font-black uppercase tracking-wider text-gray-500">
                        <th class="px-4 py-3.5">Unit &amp; IMEI</th>
                        <th class="px-4 py-3.5">Gudang &amp; Umur</th>
                        <th class="px-4 py-3.5">Kondisi QC</th>
                        {{-- [HPP VISIBILITY START] --}}
                        <th class="px-4 py-3.5 text-right">HPP (Modal)</th>
                        {{-- [HPP VISIBILITY END] --}}
                        <th class="px-4 py-3.5 text-right">Harga Accurate</th>
                        <th class="px-4 py-3.5 text-right">Harga Jual IMEI</th>
                        <th class="px-4 py-3.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-xs">
                    @forelse ($units as $sn)
                        @php
                            $qc = $qcMap[$sn->serial_number] ?? null;
                            $sell = $sellPhoneMap[$sn->serial_number] ?? null;
                            $pendingApproval = $pendingApprovalMap[$sn->id] ?? null;
                            $effectiveHpp =
                                (float) ($sn->hpp ?? 0) > 0 ? (float) $sn->hpp : (float) ($sell?->appraised_value ?? 0);
                            $skuBasePrice = (float) ($sn->productAccurate?->base_price ?? ($sn->base_price ?? 0));
                            $ageDays = $sn->receipt_date
                                ? (int) \Carbon\Carbon::parse($sn->receipt_date)
                                    ->startOfDay()
                                    ->diffInDays(now()->startOfDay())
                                : null;
                        @endphp
                        <tr class="hover:bg-indigo-50/30 transition-colors">
                            <td class="px-4 py-3.5 min-w-[220px]">
                                <p class="font-bold text-gray-900 text-sm leading-snug">
                                    {{ $sn->productAccurate?->name ?? ($sn->product_name ?? $sn->item_no) }}
                                </p>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span
                                        class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 font-mono font-bold text-[11px]">
                                        {{ $sn->serial_number }}
                                    </span>
                                    <span class="text-[11px] text-gray-400 font-mono">{{ $sn->item_no }}</span>
                                    @if (!empty($sn->productAccurate?->proyek))
                                        <span class="px-1.5 py-0.5 rounded bg-violet-50 text-violet-700 border border-violet-200 font-bold text-[10px]">
                                            {{ $sn->productAccurate->proyek }}
                                        </span>
                                    @endif
                                </div>
                                @if (!empty($sn->price_notes))
                                    <p class="text-[11px] text-indigo-700 mt-1 italic">{{ $sn->price_notes }}</p>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <p class="font-semibold text-gray-800">{{ $sn->warehouse?->name ?? 'Tanpa Gudang' }}
                                </p>
                                @if ($ageDays !== null)
                                    <span
                                        class="inline-flex mt-1 px-2 py-0.5 rounded-md text-[10px] font-bold {{ $ageDays > 30 ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600' }}">
                                        Umur {{ $ageDays }} hari
                                    </span>
                                @else
                                    <span class="text-[11px] text-gray-400">-</span>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 min-w-[180px]">
                                @if ($qc && $qc['has_qc_report'])
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase {{ ($qc['qc_verdict'] ?? '') === 'pass' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $qc['qc_verdict'] ?? 'QC' }} ({{ $qc['qc_summary'] }})
                                        </span>
                                        @if (!empty($qc['battery_health']))
                                            <span
                                                class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-100 text-sky-700">
                                                BH {{ $qc['battery_health'] }}
                                            </span>
                                        @endif
                                    </div>
                                    @if (!empty($qc['noted_issues']))
                                        <p class="text-[11px] text-rose-600 mt-1 line-clamp-2">
                                            Minus: {{ implode(', ', $qc['noted_issues']) }}
                                        </p>
                                    @endif
                                @elseif ($sell && !empty($sell->minus_desc))
                                    <p class="text-[11px] text-gray-600 line-clamp-2">{{ $sell->minus_desc }}</p>
                                @else
                                    <span class="text-[11px] text-gray-400 italic">Belum ada laporan QC</span>
                                @endif
                                <button type="button" wire:click="openQcDetail({{ $sn->id }})"
                                    class="mt-1 text-[11px] font-bold text-indigo-600 hover:underline cursor-pointer block">
                                    Lihat Detail QC &amp; Foto
                                </button>
                            </td>

                            {{-- [HPP VISIBILITY START] --}}
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                @if ($effectiveHpp > 0)
                                    <span class="font-bold text-gray-800 tabular-nums">
                                        Rp {{ number_format($effectiveHpp, 0, ',', '.') }}
                                    </span>
                                @else
                                    <span class="text-gray-400 italic">Belum ada HPP</span>
                                @endif
                            </td>
                            {{-- [HPP VISIBILITY END] --}}

                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <span class="font-semibold text-gray-500 tabular-nums">
                                    Rp {{ number_format($skuBasePrice, 0, ',', '.') }}
                                </span>
                            </td>

                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                @if ($sn->hasCustomSellPrice())
                                    <p class="text-sm font-black text-emerald-600 tabular-nums">
                                        Rp {{ number_format((float) $sn->sell_price, 0, ',', '.') }}
                                    </p>
                                    {{-- [HPP VISIBILITY START] --}}
                                    @if ($effectiveHpp > 0)
                                        @php $margin = (float) $sn->sell_price - $effectiveHpp; @endphp
                                        <span
                                            class="text-[10px] font-bold {{ $margin >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                                            Margin: {{ $margin >= 0 ? '+' : '' }}Rp
                                            {{ number_format($margin, 0, ',', '.') }}
                                        </span>
                                    @endif
                                    {{-- [HPP VISIBILITY END] --}}
                                    @if ($sn->sellPriceUpdatedBy)
                                        <p class="text-[10px] text-gray-400 mt-0.5">Oleh
                                            {{ $sn->sellPriceUpdatedBy->name }}</p>
                                    @endif
                                @else
                                    <span
                                        class="inline-flex px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold">
                                        Ditahan (Belum Diset)
                                    </span>
                                @endif

                                @if ($pendingApproval)
                                    <div
                                        class="mt-1 inline-flex px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[10px] font-bold">
                                        Pending ACC: Rp
                                        {{ number_format($pendingApproval->payload['proposed_sell_price'] ?? 0, 0, ',', '.') }}
                                    </div>
                                @endif

                                @if ($sn->hasCustomSellPrice() && !$pendingApproval)
                                    @php
                                        $printState = $sn->getLabelPrintState();
                                        $printTitle = $sn->label_printed_at
                                            ? 'Terakhir print: ' . $sn->label_printed_at->format('d/m/Y H:i') . ($sn->labelPrintedBy ? ' oleh ' . $sn->labelPrintedBy->name : '')
                                            : 'Label belum pernah dicetak';
                                    @endphp
                                    <div class="mt-1" title="{{ $printTitle }}">
                                        @if ($printState === 'printed')
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                                Printed &times;{{ max(1, (int) $sn->label_print_count) }}
                                            </span>
                                        @elseif ($printState === 'outdated')
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-300 text-[10px] font-bold">
                                                Harga Berubah &middot; Cetak Ulang
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-gray-100 text-gray-600 border border-gray-200 text-[10px] font-bold">
                                                Belum Print
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                @php
                                    $canPrintLabel = $sn->hasCustomSellPrice() && !$pendingApproval;
                                    $labelPayload = $labelPayloads[$sn->id] ?? [
                                        'sn_id' => (int) $sn->id,
                                        'product_name' => (string) ($sn->productAccurate?->name ?? ($sn->product_name ?? $sn->item_no)),
                                        'sell_price' => (int) round((float) $sn->sell_price),
                                        'imei' => (string) $sn->serial_number,
                                        'sku' => (string) ($sn->item_no ?? ''),
                                        'proyek' => (string) ($sn->productAccurate?->proyek ?? ''),
                                        'warehouse_name' => (string) ($sn->warehouse?->name ?? ''),
                                        'garansi' => '',
                                        'kondisi_fisik' => '',
                                        'bh' => '',
                                        'warranty_until' => '',
                                        'corner_tag' => '',
                                    ];
                                    $disabledPrintReason = $pendingApproval
                                        ? 'Harga masih menunggu persetujuan (Pending ACC)'
                                        : 'Set harga jual dulu sebelum cetak label';
                                @endphp
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" wire:click="openPriceModal({{ $sn->id }})"
                                        class="px-3.5 py-2 {{ $sn->hasCustomSellPrice() ? 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }} rounded-xl text-xs font-bold transition cursor-pointer">
                                        {{ $sn->hasCustomSellPrice() ? 'Ubah Harga' : 'Set Harga' }}
                                    </button>
                                    @if ($canPrintLabel)
                                        <button type="button"
                                            data-unit="{{ json_encode($labelPayload) }}"
                                            @click="openUnitPrintFromButton($el)"
                                            title="Cetak label Niimbot B1"
                                            class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition cursor-pointer inline-flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            <span>Print</span>
                                        </button>
                                    @else
                                        <button type="button" disabled
                                            title="{{ $disabledPrintReason }}"
                                            class="px-3 py-2 bg-gray-100 text-gray-400 border border-gray-200 rounded-xl text-xs font-bold cursor-not-allowed inline-flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                            </svg>
                                            <span>Print</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-gray-500">
                                Tidak ada unit IMEI yang cocok dengan filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($units->hasPages())
            <div class="p-4 border-t border-gray-100 bg-gray-50/60">
                {{ $units->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Set / Edit Harga Jual Per-IMEI --}}
    @if ($showPriceModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-100">
                <div class="p-5 bg-gray-50 border-b border-gray-100 flex justify-between items-center">
                    <div>
                        <h3 class="font-black text-gray-900 text-base">Atur Harga Jual Unit (IMEI)</h3>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $editingProductName }}</p>
                    </div>
                    <button type="button" wire:click="closePriceModal"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-5 space-y-4">
                    <div class="grid grid-cols-2 gap-3 text-xs bg-gray-50 p-3.5 rounded-2xl border border-gray-100">
                        <div>
                            <span class="text-gray-400 font-semibold block">IMEI / SN</span>
                            <span class="font-mono font-bold text-gray-900">{{ $editingSnNumber }}</span>
                        </div>
                        <div>
                            <span class="text-gray-400 font-semibold block">Lokasi Gudang</span>
                            <span class="font-bold text-gray-800">{{ $editingWarehouseName }}</span>
                        </div>
                        {{-- [HPP VISIBILITY START] --}}
                        <div>
                            <span class="text-gray-400 font-semibold block">HPP (Modal Unit)</span>
                            <span class="font-black text-gray-900 tabular-nums">
                                {{ $editingHpp > 0 ? 'Rp ' . number_format($editingHpp, 0, ',', '.') : 'Belum diset' }}
                            </span>
                        </div>
                        {{-- [HPP VISIBILITY END] --}}
                        <div>
                            <span class="text-gray-400 font-semibold block">Harga Accurate</span>
                            <span class="font-bold text-indigo-700 tabular-nums">Rp
                                {{ number_format($editingSkuBasePrice, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Harga Jual Unit (Rp)</label>
                        <x-rupiah-input model="editSellPrice" :wire-key="'su-price-' . ($editingSnId ?? 'new')" placeholder="Contoh: 11.500.000" />
                        @error('editSellPrice')
                            <p class="text-xs text-rose-600 font-semibold mt-1.5">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Catatan Kondisi / Alasan Penetapan Harga (Opsional)</label>
                        <input type="text" wire:model="editPriceNotes"
                            placeholder="Contoh: Mulus BH 94% Fullset"
                            class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-800 focus:ring-2 focus:ring-indigo-500 outline-none">
                    </div> --}}

                    @if ($isFlApprovalActive && !$showBelowHppApprovalBox)
                        <div class="p-3.5 rounded-2xl bg-indigo-50 border border-indigo-200 text-xs text-indigo-900">
                            <p class="font-black">Memerlukan Persetujuan Atasan</p>
                            <p class="text-[11px] text-indigo-700 mt-0.5 leading-relaxed">
                                Sesuai aturan approval aktif, harga jual yang Anda ajukan akan dikirim untuk persetujuan
                                sebelum tayang di POS maupun katalog online.
                            </p>
                        </div>
                    @endif

                    @if ($showBelowHppApprovalBox)
                        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 space-y-3">
                            <div>
                                <p class="text-xs font-black text-amber-900">Ajukan Approval Harga di Bawah HPP</p>
                                <p class="text-[11px] text-amber-800 mt-0.5">
                                    Harga baru baru akan berlaku dan tayang online setelah pengajuan disetujui oleh
                                    Approver terkait.
                                </p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-amber-900 mb-1">Alasan Jual di Bawah HPP
                                    (Wajib)</label>
                                <textarea wire:model="approvalReason" rows="2"
                                    placeholder="Contoh: Stok lama > 60 hari & pasar turun, perlu cuci gudang..."
                                    class="w-full px-3 py-2 bg-white border border-amber-300 rounded-xl text-xs text-gray-900 focus:ring-2 focus:ring-amber-500 outline-none"></textarea>
                                @error('approvalReason')
                                    <p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="button" wire:click="submitBelowHppApproval"
                                class="w-full py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                                Kirim Pengajuan Approval
                            </button>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
                        <div>
                            @if ($editingHasCustomPrice)
                                <button type="button" wire:click="clearUnitPrice"
                                    wire:confirm="Yakin ingin mengosongkan harga jual unit ini? Unit akan kembali ke status Belum Diset dan ditahan dari katalog online."
                                    class="px-3.5 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold transition cursor-pointer">
                                    Kosongkan Harga (Tahan)
                                </button>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="closePriceModal"
                                class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition cursor-pointer">
                                Batal
                            </button>
                            <button type="button" wire:click="saveUnitPrice"
                                class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                                {{ $isFlApprovalActive ? 'Simpan / Ajukan Harga' : 'Simpan Harga Jual' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal Detail QC & Foto Unit --}}
    @if ($showQcDetailModal && !empty($qcDetailPayload))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-100">
                <div class="p-5 bg-gray-50 border-b border-gray-100 flex justify-between items-center">
                    <div>
                        <h3 class="font-black text-gray-900 text-base">Kondisi QC &amp; Foto Unit</h3>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $qcDetailPayload['product_name'] }} &bull;
                            {{ $qcDetailPayload['imei'] }}</p>
                    </div>
                    <button type="button" wire:click="closeQcDetail"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-5 space-y-3 text-xs max-h-[75vh] overflow-y-auto">
                    @if (!empty($qcDetailPayload['has_qc_report']))
                        <div class="flex flex-wrap gap-2">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 font-bold">
                                Verdict: {{ strtoupper((string) ($qcDetailPayload['qc_verdict'] ?? '-')) }}
                                ({{ $qcDetailPayload['qc_summary'] }})
                            </span>
                            @if (!empty($qcDetailPayload['battery_health']))
                                <span class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 font-bold">
                                    Battery Health: {{ $qcDetailPayload['battery_health'] }}
                                </span>
                            @endif
                        </div>
                        @if (!empty($qcDetailPayload['noted_issues']))
                            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700">
                                <span class="font-bold">Temuan Minus QC:</span>
                                {{ implode(', ', $qcDetailPayload['noted_issues']) }}
                            </div>
                        @endif
                        @if (!empty($qcDetailPayload['inspector_notes']))
                            <p class="text-gray-600"><span class="font-bold">Catatan Inspector:</span>
                                {{ $qcDetailPayload['inspector_notes'] }}</p>
                        @endif
                    @else
                        <p class="text-gray-500 italic">Belum ada sertifikat DeviceInspection untuk IMEI ini.</p>
                    @endif

                    @if (!empty($qcDetailPayload['minus_desc']))
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-gray-700">
                            <span class="font-bold">Catatan Pembelian (SellPhone):</span>
                            {{ $qcDetailPayload['minus_desc'] }}
                        </div>
                    @endif

                    @if (!empty($qcDetailPayload['qc_photos']))
                        <div class="grid grid-cols-3 gap-2 pt-2">
                            @foreach ($qcDetailPayload['qc_photos'] as $photoUrl)
                                <a href="{{ $photoUrl }}" target="_blank"
                                    class="block rounded-xl overflow-hidden border border-gray-200 aspect-square">
                                    <img src="{{ $photoUrl }}" alt="Foto QC Unit"
                                        class="w-full h-full object-cover">
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Modal Import Harga Unit Per-IMEI (Excel / CSV) --}}
    @if ($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
            <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden border border-gray-100">
                <div class="p-5 bg-gray-50 border-b border-gray-100 flex justify-between items-center">
                    <div>
                        <h3 class="font-black text-gray-900 text-base">Import Harga Unit (IMEI)</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Update massal harga jual unit per-IMEI dari file Excel
                            (.xlsx / .csv).</p>
                    </div>
                    <button type="button" wire:click="closeImportModal"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="importExcel" class="p-5 space-y-4 text-xs">
                    <div
                        class="p-3.5 rounded-2xl bg-indigo-50/70 border border-indigo-200/70 space-y-2 text-indigo-950">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-black">Panduan Singkat Update via Excel</span>
                            <button type="button" wire:click="exportExcel"
                                class="px-3 py-1.5 bg-white hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg font-bold transition cursor-pointer">
                                Download Template Data
                            </button>
                        </div>
                        <ul class="list-disc list-inside space-y-0.5 text-[11px] text-indigo-900/90">
                            <li>Klik <strong>Download Template Data</strong> untuk mengunduh stok sesuai filter toko
                                saat ini (sudah menyertakan kolom <strong>Proyek</strong>, <strong>Merek</strong>, dan
                                <strong>Gudang / Toko</strong> lengkap dengan AutoFilter agar mudah difilter di Excel lalu
                                langsung di-import kembali).</li>
                            <li>Isi kolom <strong>Harga Jual IMEI</strong> (angka tanpa/dengan titik) dan opsional
                                <strong>Catatan Harga</strong>.</li>
                            <li>Baris dengan kolom <strong>Harga Jual IMEI</strong> kosong (atau nominal &amp; catatan
                                tidak berubah) otomatis dilewati agar proses cepat &amp; histori harga lama aman.</li>
                            <li>Isi kata <strong>RESET</strong> (atau <strong>KOSONG</strong> / <strong>CLEAR</strong>)
                                di kolom <strong>Harga Jual IMEI</strong> jika ingin mengembalikan unit menjadi belum
                                diset / ditahan.</li>
                            <li>Harga di bawah HPP tetap ditolak saat import dan harus diajukan Approval via tombol Ubah
                                Harga. Unit tanpa data HPP (<strong>Rp 0</strong>) juga otomatis ditahan agar tidak
                                terjadi jual rugi tanpa sengaja.</li>
                        </ul>
                    </div>

                    @if ($isCrossWh)
                        <label
                            class="flex items-start gap-2.5 p-3 rounded-2xl bg-amber-50/80 border border-amber-200 cursor-pointer">
                            <input type="checkbox" wire:model="importBlockZeroHpp"
                                class="mt-0.5 rounded border-amber-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-[11px] text-amber-950 leading-snug">
                                <strong class="block">Tolak otomatis unit yang belum memiliki data HPP / Modal (Rp
                                    0)</strong>
                                Mencegah unit yang HPP Accurate-nya belum tersinkron terpasang harga di bawah modal
                                tanpa sengaja.
                            </span>
                        </label>
                    @endif

                    <div>
                        <label class="block font-bold text-gray-700 mb-1.5">Pilih File Excel / CSV (.xlsx, .xls,
                            .csv)</label>
                        <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                            class="w-full px-3.5 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-100 file:text-indigo-700 hover:file:bg-indigo-200">
                        <div wire:loading wire:target="importFile"
                            class="text-[11px] text-indigo-600 font-semibold mt-1">
                            Mengunggah file...
                        </div>
                        @error('importFile')
                            <p class="text-rose-600 font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($importSummary !== null)
                        <div
                            class="p-3.5 rounded-2xl border {{ $importSummary['errors'] > 0 || $importSummary['below_hpp'] > 0 ? 'bg-amber-50 border-amber-200' : 'bg-emerald-50 border-emerald-200' }} space-y-2">
                            <div class="grid grid-cols-5 gap-2 text-center">
                                <div class="p-2 rounded-xl bg-white border border-gray-100">
                                    <span class="block text-[10px] text-gray-500 font-bold">Diupdate</span>
                                    <span
                                        class="text-sm font-black text-emerald-700">{{ $importSummary['updated'] }}</span>
                                </div>
                                <div class="p-2 rounded-xl bg-white border border-gray-100">
                                    <span class="block text-[10px] text-gray-500 font-bold">Dikosongkan</span>
                                    <span
                                        class="text-sm font-black text-indigo-700">{{ $importSummary['reset'] ?? 0 }}</span>
                                </div>
                                <div class="p-2 rounded-xl bg-white border border-gray-100">
                                    <span class="block text-[10px] text-gray-500 font-bold">Dilewati</span>
                                    <span
                                        class="text-sm font-black text-gray-700">{{ $importSummary['skipped'] }}</span>
                                </div>
                                <div class="p-2 rounded-xl bg-white border border-gray-100">
                                    <span class="block text-[10px] text-gray-500 font-bold">&lt; HPP</span>
                                    <span
                                        class="text-sm font-black text-amber-700">{{ $importSummary['below_hpp'] }}</span>
                                </div>
                                <div class="p-2 rounded-xl bg-white border border-gray-100">
                                    <span class="block text-[10px] text-gray-500 font-bold">Gagal</span>
                                    <span
                                        class="text-sm font-black text-rose-700">{{ $importSummary['errors'] }}</span>
                                </div>
                            </div>
                            @if (($importSummary['unchanged'] ?? 0) > 0 || ($importSummary['missing_hpp'] ?? 0) > 0)
                                <div class="flex flex-wrap gap-2 text-[11px]">
                                    @if (($importSummary['unchanged'] ?? 0) > 0)
                                        <span
                                            class="px-2 py-0.5 rounded-md bg-white border border-gray-200 text-gray-700 font-semibold">
                                            {{ $importSummary['unchanged'] }} baris dilewati karena harga &amp; catatan
                                            tidak berubah
                                        </span>
                                    @endif
                                    @if (($importSummary['missing_hpp'] ?? 0) > 0)
                                        <span
                                            class="px-2 py-0.5 rounded-md bg-white border border-amber-200 text-amber-800 font-semibold">
                                            {{ $importSummary['missing_hpp'] }} unit ditolak karena HPP masih Rp 0
                                        </span>
                                    @endif
                                </div>
                            @endif
                            @if (!empty($importSummary['messages']))
                                <ul
                                    class="max-h-36 overflow-y-auto list-disc list-inside space-y-0.5 text-[11px] text-gray-700 bg-white/80 p-2.5 rounded-xl border border-gray-200/60">
                                    @foreach ($importSummary['messages'] as $msg)
                                        <li>{{ $msg }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                        <button type="button" wire:click="closeImportModal"
                            class="px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold transition cursor-pointer">
                            Tutup
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="importExcel,importFile"
                            class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold transition shadow-xs cursor-pointer disabled:opacity-60">
                            <span wire:loading.remove wire:target="importExcel">Proses Import</span>
                            <span wire:loading wire:target="importExcel">Memproses...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div wire:ignore>
    {{-- Modal 1: Preview & Print Label Unit (Niimbot B1) --}}
    <div x-show="showPrintModal" x-cloak style="display: none;" @keydown.escape.window="if (showPrintModal) closePrintModal()"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-3 md:p-4">
        <div @click.outside="closePrintModal()"
            class="bg-white rounded-3xl shadow-2xl max-w-xl w-full max-h-[92vh] overflow-hidden flex flex-col border border-gray-100">
            <div class="px-5 py-4 bg-gray-50 border-b border-gray-100 flex justify-between items-center shrink-0">
                <div>
                    <h3 class="font-black text-gray-900 text-base">Preview &amp; Cetak Label Unit</h3>
                    <p class="text-xs text-gray-500 mt-0.5"
                        x-text="activeUnit ? (activeUnit.imei + ' • Rp. ' + Number(activeUnit.sell_price || 0).toLocaleString('id-ID')) : ''"></p>
                </div>
                <button type="button" @click="closePrintModal()"
                    class="text-gray-400 hover:text-gray-600 cursor-pointer p-1">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-4 text-xs flex-1">
                {{-- Preview Canvas --}}
                <div class="bg-gray-100 rounded-2xl border border-gray-200 p-4 flex flex-col items-center gap-2">
                    <div class="bg-white shadow-md rounded border border-gray-300 overflow-hidden max-w-full">
                        <canvas x-ref="unitPreviewCanvas" class="block max-w-full h-auto" style="image-rendering: pixelated;"></canvas>
                    </div>
                    <div class="flex flex-wrap items-center justify-center gap-2 text-[11px] text-gray-500">
                        <span x-text="config.widthMm + '×' + config.heightMm + ' mm'"></span>
                        <span>&bull;</span>
                        <span x-text="pixelInfo.widthPx + '×' + pixelInfo.heightPx + ' px (203 DPI)'"></span>
                        <span>&bull;</span>
                        <button type="button" @click="openSettingsFromPrintModal()"
                            class="font-bold text-indigo-600 hover:underline cursor-pointer">
                            Edit Tata Letak / Ukuran
                        </button>
                    </div>
                </div>

                {{-- Editable Unit Label Fields --}}
                <div class="p-4 rounded-2xl bg-gray-50 border border-gray-200 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-black text-gray-800 uppercase tracking-wider text-[11px]">Edit Data Label Unit</span>
                        <button type="button" @click="saveActiveUnitMeta()" :disabled="actionBusy"
                            class="text-[11px] font-bold text-indigo-600 hover:underline cursor-pointer disabled:opacity-50">
                            Simpan Info Label
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-gray-200">
                            <span class="font-bold text-gray-600">Profil Label</span>
                            <div class="inline-flex rounded-xl bg-gray-200/80 p-0.5 gap-0.5">
                                <button type="button" @click="switchUnitProfile('ios')"
                                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="editLabel.device_profile === 'ios' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'">
                                    iOS / Apple (BH)
                                </button>
                                <button type="button" @click="switchUnitProfile('android')"
                                    class="px-3 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="editLabel.device_profile === 'android' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'">
                                    Android (RAM/Internal)
                                </button>
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block font-bold text-gray-600 mb-1">Nama Produk di Label</label>
                            <input type="text" maxlength="80" x-model="editLabel.product_name"
                                @input="schedulePrintPreview()"
                                placeholder="Contoh: iPhone 13 128"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>

                        <div>
                            <label class="block font-bold text-gray-600 mb-1">Garansi</label>
                            <input type="text" maxlength="30" x-model="editLabel.garansi"
                                @input="schedulePrintPreview()"
                                placeholder="RESMI / INTER"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['RESMI', 'INTER', 'BEACUKAI', 'TOKO']" :key="opt">
                                    <button type="button" @click="editLabel.garansi = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.garansi === opt ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                            </div>
                        </div>

                        <div x-show="editLabel.device_profile === 'ios'">
                            <label class="block font-bold text-gray-600 mb-1">BH (Battery Health)</label>
                            <input type="text" maxlength="20" x-model="editLabel.bh"
                                @input="schedulePrintPreview()"
                                placeholder="Contoh: 83% atau -"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['100%', '95+%', 'Service', '-']" :key="opt">
                                    <button type="button" @click="editLabel.bh = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.bh === opt ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                            </div>
                        </div>

                        <div x-show="editLabel.device_profile === 'android'" x-cloak>
                            <label class="block font-bold text-gray-600 mb-1">RAM / Internal</label>
                            <input type="text" maxlength="30" x-model="editLabel.ram_internal"
                                @input="schedulePrintPreview()"
                                placeholder="Contoh: 8/256GB"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-emerald-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['4/64GB', '4/128GB', '6/128GB', '8/128GB', '8/256GB', '12/256GB', '12/512GB']" :key="opt">
                                    <button type="button" @click="editLabel.ram_internal = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.ram_internal === opt ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block font-bold text-gray-600 mb-1">Kondisi Fisik</label>
                            <input type="text" maxlength="30" x-model="editLabel.kondisi_fisik"
                                @input="schedulePrintPreview()"
                                placeholder="Contoh: Normal, Lecet Ringan, 87-90"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['Normal', 'Lecet Ringan', 'Lecet Sedang', '95-99', '91-94', '87-90']" :key="opt">
                                    <button type="button" @click="editLabel.kondisi_fisik = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.kondisi_fisik === opt ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                            </div>
                        </div>

                        <div>
                            <label class="block font-bold text-gray-600 mb-1">Garansi s/d (Opsional)</label>
                            <input type="text" maxlength="40" x-model="editLabel.warranty_until"
                                @input="schedulePrintPreview()"
                                placeholder="Contoh: 30 Hari, Mei 2027"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['7 Hari', '14 Hari', '30 Hari', '3 Bulan', '6 Bulan', '1 Tahun']" :key="opt">
                                    <button type="button" @click="editLabel.warranty_until = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.warranty_until === opt ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                                <button type="button" @click="editLabel.warranty_until = ''; refreshPrintPreview()"
                                    class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition bg-white text-rose-600 border-rose-200 hover:bg-rose-50">
                                    Kosong
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block font-bold text-gray-600 mb-1">Tag Pojok Kanan Bawah (Opsional)</label>
                            <input type="text" maxlength="20" x-model="editLabel.corner_tag"
                                @input="schedulePrintPreview()"
                                placeholder="Kosongkan jika tidak perlu (contoh: TAM)"
                                class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="opt in ['TAM', 'BLIBLI', 'IBOX', 'GDN', 'DIGIMAP']" :key="opt">
                                    <button type="button" @click="editLabel.corner_tag = opt; refreshPrintPreview()"
                                        class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition"
                                        :class="editLabel.corner_tag === opt ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-100'"
                                        x-text="opt"></button>
                                </template>
                                <button type="button" @click="editLabel.corner_tag = ''; refreshPrintPreview()"
                                    class="px-2 py-0.5 rounded-md border text-[10px] font-bold cursor-pointer transition bg-white text-rose-600 border-rose-200 hover:bg-rose-50">
                                    Kosong
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Connection Bar --}}
                <div class="p-3 rounded-2xl border flex flex-wrap items-center justify-between gap-2"
                    :class="status.connected ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-200'">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full shrink-0"
                            :class="status.connected ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                        <div>
                            <p class="font-bold"
                                :class="status.connected ? 'text-emerald-900' : 'text-amber-900'"
                                x-text="status.connected ? ('Terhubung: ' + (status.deviceName || 'Niimbot B1') + ' (' + (status.transport === 'serial' ? 'USB' : 'BT') + ')') : 'Printer Niimbot B1 Belum Terhubung'"></p>
                            <p class="text-[11px]"
                                :class="status.connected ? 'text-emerald-700' : 'text-amber-800'"
                                x-show="!status.connected && capabilities.isIos && !capabilities.supportsBluetooth">
                                Safari/Chrome iOS tidak mendukung Web Bluetooth. Gunakan <strong>Bluefy</strong> (BT) atau tombol <strong>Share PNG</strong> ke app Niimbot.
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5" x-show="!status.connected">
                        <button type="button" @click="connectBt()" :disabled="status.connecting || actionBusy"
                            class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-bold transition cursor-pointer disabled:opacity-50">
                            <span x-show="!status.connecting">Konek BT</span>
                            <span x-show="status.connecting">Menghubungkan...</span>
                        </button>
                        <button type="button" x-show="capabilities.supportsSerial" @click="connectUsb()"
                            :disabled="status.connecting || actionBusy"
                            class="px-3 py-1.5 bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 rounded-lg font-bold transition cursor-pointer disabled:opacity-50">
                            Kabel USB
                        </button>
                    </div>
                    <button type="button" x-show="status.connected" @click="disconnectPrinter()"
                        :disabled="status.printing"
                        class="px-2.5 py-1 bg-white text-gray-700 border border-gray-200 rounded-lg text-[11px] font-bold hover:bg-gray-50 cursor-pointer">
                        Putus
                    </button>
                </div>

                {{-- Feedback --}}
                <div x-show="feedbackMsg" x-cloak class="p-3 rounded-xl font-semibold border"
                    :class="feedbackType === 'success'
                        ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                        : (feedbackType === 'error'
                            ? 'bg-rose-50 border-rose-200 text-rose-700'
                            : 'bg-sky-50 border-sky-200 text-sky-800')"
                    x-text="feedbackMsg"></div>

                {{-- Copies --}}
                <div class="flex items-center justify-between gap-3">
                    <label class="font-bold text-gray-700">Jumlah Salinan (Copy)</label>
                    <input type="number" min="1" max="10" x-model.number="printCopies"
                        class="w-20 px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-center outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div x-show="exportedPngPendingMark" x-cloak
                    class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 flex items-center justify-between gap-2">
                    <span class="text-[11px] text-indigo-900 font-semibold">Sudah selesai cetak lewat aplikasi Niimbot?</span>
                    <button type="button" @click="markExportedAsPrinted()" :disabled="actionBusy"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-[11px] font-bold cursor-pointer shrink-0">
                        Tandai Sudah Print
                    </button>
                </div>
            </div>

            {{-- Footer Actions --}}
            <div class="px-5 py-4 bg-gray-50 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-2 gap-2 shrink-0 text-xs">
                <button type="button" @click="printActiveUnit()"
                    :disabled="!status.connected || status.printing || actionBusy"
                    class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <span x-show="!status.printing">Cetak ke Niimbot B1</span>
                    <span x-show="status.printing">Mencetak...</span>
                </button>
                <button type="button" @click="exportActiveUnitPng(true)" :disabled="actionBusy"
                    class="w-full py-2.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl font-bold transition cursor-pointer disabled:opacity-50">
                    Share / Simpan PNG (iOS/App)
                </button>
            </div>
        </div>
    </div>

    {{-- Modal 2: Pengaturan & Desainer Bebas Label Niimbot B1 --}}
    <div x-show="showSettingsModal" x-cloak style="display: none;" @keydown.escape.window="if (showSettingsModal) closeSettingsModal()"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-3 md:p-6">
        <div @click.outside="closeSettingsModal()"
            class="bg-white rounded-3xl shadow-2xl max-w-6xl w-full max-h-[92vh] overflow-hidden flex flex-col border border-gray-100">
            {{-- Header --}}
            <div class="px-5 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between shrink-0">
                <div>
                    <h3 class="font-black text-gray-900 text-base">Desainer &amp; Pengaturan Label Niimbot B1</h3>
                    <p class="text-xs text-gray-500 mt-0.5">Geser langsung elemen di preview untuk mengatur posisi bebas, ukuran teks, kapsul, dan kertas.</p>
                </div>
                <button type="button" @click="closeSettingsModal()"
                    class="text-gray-400 hover:text-gray-600 cursor-pointer p-1">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Body --}}
            <div class="flex-1 overflow-y-auto p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 text-xs">
                {{-- Left Controls --}}
                <div class="lg:col-span-6 space-y-4 order-2 lg:order-1">
                    {{-- Tabs --}}
                    <div class="flex flex-wrap gap-1.5 bg-gray-100 p-1 rounded-2xl">
                        <button type="button" @click="activeTab = 'layout'"
                            class="flex-1 py-2 px-3 rounded-xl font-bold transition cursor-pointer"
                            :class="activeTab === 'layout' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'">
                            Tata Letak Bebas
                        </button>
                        <button type="button" @click="activeTab = 'size'"
                            class="flex-1 py-2 px-3 rounded-xl font-bold transition cursor-pointer"
                            :class="activeTab === 'size' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'">
                            Ukuran &amp; Kalibrasi
                        </button>
                        <button type="button" @click="activeTab = 'connect'"
                            class="flex-1 py-2 px-3 rounded-xl font-bold transition cursor-pointer"
                            :class="activeTab === 'connect' ? 'bg-white text-indigo-700 shadow-2xs' : 'text-gray-600 hover:text-gray-900'">
                            Koneksi Printer
                        </button>
                    </div>

                    {{-- Tab: Free-Position Layout Designer --}}
                    <div x-show="activeTab === 'layout'" class="space-y-4">
                        <div class="grid grid-cols-2 gap-1.5 p-1 bg-indigo-50 border border-indigo-100 rounded-2xl">
                            <button type="button" @click="switchEditingProfile('ios')"
                                class="py-2 px-3 rounded-xl font-bold transition cursor-pointer"
                                :class="editingProfile === 'ios' ? 'bg-indigo-600 text-white shadow-2xs' : 'text-indigo-900 hover:bg-white/70'">
                                Profil iOS / Apple (BH)
                            </button>
                            <button type="button" @click="switchEditingProfile('android')"
                                class="py-2 px-3 rounded-xl font-bold transition cursor-pointer"
                                :class="editingProfile === 'android' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-emerald-900 hover:bg-white/70'">
                                Profil Android (RAM/Internal)
                            </button>
                        </div>

                        <div>
                            <label class="block font-bold text-gray-700 mb-2">Pilih Elemen (centang untuk tampilkan)</label>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="key in activeElementOrder" :key="editingProfile + '-' + key">
                                    <div class="inline-flex items-center rounded-xl border overflow-hidden transition"
                                        :class="selectedElementKey === key
                                            ? 'bg-indigo-600 text-white border-indigo-600'
                                            : (activeDraftElements[key]?.visible
                                                ? 'bg-white text-gray-800 border-gray-200 hover:bg-gray-50'
                                                : 'bg-gray-100 text-gray-400 border-gray-200')">
                                        <label class="px-2 py-1.5 flex items-center cursor-pointer border-r"
                                            :class="selectedElementKey === key ? 'border-indigo-500' : 'border-gray-200'">
                                            <input type="checkbox" x-model="activeDraftElements[key].visible"
                                                @change="refreshSettingsPreview()"
                                                class="rounded border-gray-300 text-indigo-600 w-3.5 h-3.5">
                                        </label>
                                        <button type="button" @click="selectElement(key)"
                                            class="px-2.5 py-1.5 font-bold cursor-pointer"
                                            x-text="activeDraftElements[key]?.label || key"></button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Selected Element Inspector --}}
                        <template x-if="selectedEl">
                            <div class="p-4 rounded-2xl bg-gray-50 border border-gray-200 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-gray-200">
                                    <span class="font-black text-gray-900" x-text="'Edit: ' + selectedEl.label"></span>
                                    <div class="flex items-center gap-2">
                                        <label class="inline-flex items-center gap-1.5 font-bold text-gray-700 cursor-pointer">
                                            <input type="checkbox" x-model="selectedEl.visible" @change="refreshSettingsPreview()"
                                                class="rounded border-gray-300 text-indigo-600">
                                            <span>Tampil</span>
                                        </label>
                                        <button type="button" @click="centerSelectedHorizontally()"
                                            class="px-2.5 py-1 bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg text-[11px] font-bold cursor-pointer">
                                            Tengah Horizontal
                                        </button>
                                    </div>
                                </div>

                                {{-- Editable static text (header / default corner tag / default warranty) --}}
                                <div x-show="selectedEl.kind === 'warranty'">
                                    <label class="block font-bold text-gray-600 mb-1">Prefix Teks Garansi</label>
                                    <input type="text" maxlength="24" x-model="selectedEl.prefix"
                                        @input="scheduleSettingsPreview()"
                                        placeholder="Garansi s/d "
                                        class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                                </div>

                                <div x-show="selectedEl.text !== undefined">
                                    <label class="block font-bold text-gray-600 mb-1"
                                        x-text="selectedElementKey === 'cornerTag' ? 'Teks Default Tag (jika kosong di unit)' : (selectedElementKey === 'warrantyUntil' ? 'Isi Default (jika kosong di unit)' : 'Teks Tetap')"></label>
                                    <input type="text" maxlength="60" x-model="selectedEl.text"
                                        @input="scheduleSettingsPreview()"
                                        placeholder="Ketik teks..."
                                        class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                                </div>

                                {{-- Capsule title --}}
                                <div x-show="selectedEl.kind === 'capsule'" class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Judul di Atas Kapsul</label>
                                        <input type="text" maxlength="30" x-model="selectedEl.title"
                                            @input="scheduleSettingsPreview()"
                                            class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                    </div>
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Ukuran Judul (<span x-text="selectedEl.titleFontSize"></span>px)</label>
                                        <input type="range" min="9" max="22" x-model.number="selectedEl.titleFontSize"
                                            @input="scheduleSettingsPreview()" class="w-full accent-indigo-600 mt-2">
                                    </div>
                                </div>

                                {{-- Price prefix & format --}}
                                <div x-show="selectedEl.kind === 'price'" class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Prefix Harga</label>
                                        <input type="text" maxlength="12" x-model="selectedEl.prefix"
                                            @input="scheduleSettingsPreview()"
                                            placeholder="Rp. "
                                            class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                    </div>
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Format Harga</label>
                                        <select x-model="selectedEl.priceFormat" @change="refreshSettingsPreview()"
                                            class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                            <option value="full">Lengkap (8.199.000)</option>
                                            <option value="short">Singkat (8,2 Jt)</option>
                                        </select>
                                    </div>
                                </div>

                                {{-- Barcode / QR mode --}}
                                <div x-show="selectedEl.kind === 'code'">
                                    <label class="block font-bold text-gray-600 mb-1">Jenis Kode IMEI</label>
                                    <select x-model="selectedEl.codeType" @change="refreshSettingsPreview()"
                                        class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                        <option value="barcode">Barcode 1D (Code128)</option>
                                        <option value="qr">QR Code</option>
                                    </select>
                                </div>

                                {{-- Position X / Y --}}
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Posisi X (px)</label>
                                        <input type="number" min="0" :max="settingsPixelInfo.widthPx"
                                            x-model.number="selectedEl.x" @input="scheduleSettingsPreview()"
                                            class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                    </div>
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Posisi Y (px)</label>
                                        <input type="number" min="0" :max="settingsPixelInfo.heightPx"
                                            x-model.number="selectedEl.y" @input="scheduleSettingsPreview()"
                                            class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                    </div>
                                </div>

                                {{-- Font size, Bold & Align --}}
                                <div x-show="selectedEl.fontSize !== undefined" class="grid grid-cols-2 sm:grid-cols-3 gap-3 items-end">
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Font (<span x-text="selectedEl.fontSize"></span>px)</label>
                                        <input type="range" min="10" max="56" x-model.number="selectedEl.fontSize"
                                            @input="scheduleSettingsPreview()" class="w-full accent-indigo-600">
                                    </div>
                                    <div x-show="selectedEl.align !== undefined">
                                        <label class="block font-bold text-gray-600 mb-1">Rata Teks</label>
                                        <select x-model="selectedEl.align" @change="refreshSettingsPreview()"
                                            class="w-full px-2.5 py-1.5 bg-white border border-gray-200 rounded-xl font-bold outline-none">
                                            <option value="left">Kiri</option>
                                            <option value="center">Tengah</option>
                                            <option value="right">Kanan</option>
                                        </select>
                                    </div>
                                    <label class="inline-flex items-center gap-2 py-2 px-3 bg-white border border-gray-200 rounded-xl cursor-pointer font-bold">
                                        <input type="checkbox" x-model="selectedEl.bold" @change="refreshSettingsPreview()"
                                            class="rounded border-gray-300 text-indigo-600">
                                        <span>Tebal (Bold)</span>
                                    </label>
                                </div>

                                {{-- Box Width & Height for capsules and barcode/QR --}}
                                <div x-show="selectedEl.boxW !== undefined" class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Lebar Kotak (<span x-text="selectedEl.boxW"></span>px)</label>
                                        <input type="range" min="40" max="380" x-model.number="selectedEl.boxW"
                                            @input="scheduleSettingsPreview()" class="w-full accent-indigo-600">
                                    </div>
                                    <div>
                                        <label class="block font-bold text-gray-600 mb-1">Tinggi Kotak (<span x-text="selectedEl.boxH"></span>px)</label>
                                        <input type="range" min="20" max="160" x-model.number="selectedEl.boxH"
                                            @input="scheduleSettingsPreview()" class="w-full accent-indigo-600">
                                    </div>
                                </div>

                                {{-- Max width for text/price --}}
                                <div x-show="selectedEl.maxWidth !== undefined && selectedEl.kind !== 'capsule'">
                                    <label class="block font-bold text-gray-600 mb-1">Lebar Maks Teks (<span x-text="selectedEl.maxWidth"></span>px)</label>
                                    <input type="range" min="60" max="384" x-model.number="selectedEl.maxWidth"
                                        @input="scheduleSettingsPreview()" class="w-full accent-indigo-600">
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Tab: Size & Calibration --}}
                    <div x-show="activeTab === 'size'" class="space-y-4">
                        <div>
                            <label class="block font-bold text-gray-700 mb-2">Preset Ukuran Kertas</label>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="(preset, key) in presets" :key="key">
                                    <button type="button" @click="selectSizePreset(key)"
                                        class="px-3 py-1.5 rounded-xl border font-bold transition cursor-pointer"
                                        :class="draftConfig.sizePreset === key
                                            ? 'bg-indigo-600 text-white border-indigo-600'
                                            : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                                        x-text="preset.label">
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 p-4 rounded-2xl bg-gray-50 border border-gray-200">
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Lebar Label (mm, maks 50)</label>
                                <input type="number" min="20" max="50" step="1"
                                    x-model.number="draftConfig.widthMm" @input="onCustomSizeInput()"
                                    class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Tinggi Label (mm, 15–100)</label>
                                <input type="number" min="15" max="100" step="1"
                                    x-model.number="draftConfig.heightMm" @input="onCustomSizeInput()"
                                    class="w-full px-3 py-2 bg-white border border-gray-200 rounded-xl font-bold outline-none focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <p class="col-span-2 text-[11px] text-gray-500">
                                Resolusi render aktual: <strong class="text-gray-800" x-text="settingsPixelInfo.widthPx + ' × ' + settingsPixelInfo.heightPx + ' px'"></strong> (203 DPI, lebar cetak Niimbot B1 maks 384 px).
                            </p>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Kegelapan (1–5)</label>
                                <select x-model.number="draftConfig.density"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                                    <option value="1">1 (Terang)</option>
                                    <option value="2">2</option>
                                    <option value="3">3 (Standar)</option>
                                    <option value="4">4</option>
                                    <option value="5">5 (Pekat)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Jenis Kertas</label>
                                <select x-model.number="draftConfig.labelType"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                                    <template x-for="opt in labelTypes" :key="opt.value">
                                        <option :value="opt.value" x-text="opt.label"></option>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Copy Default</label>
                                <input type="number" min="1" max="10" x-model.number="draftConfig.copies"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Offset Cetak X (px)</label>
                                <input type="number" min="-40" max="40" x-model.number="draftConfig.offsetX"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Offset Cetak Y (px)</label>
                                <input type="number" min="-40" max="40" x-model.number="draftConfig.offsetY"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                            </div>
                            <div>
                                <label class="block font-bold text-gray-600 mb-1">Threshold Tinta</label>
                                <input type="number" min="80" max="230" x-model.number="draftConfig.threshold"
                                    @input="scheduleSettingsPreview()"
                                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-xl font-bold outline-none">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <label class="flex items-center gap-2.5 p-3 rounded-2xl bg-gray-50 border border-gray-200 cursor-pointer">
                                <input type="checkbox" x-model="draftConfig.rotate180"
                                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="font-bold text-gray-700">Putar 180&deg; saat cetak</span>
                            </label>
                            <label class="flex items-center gap-2.5 p-3 rounded-2xl bg-gray-50 border border-gray-200 cursor-pointer">
                                <input type="checkbox" x-model="draftConfig.showBorder" @change="refreshSettingsPreview()"
                                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="font-bold text-gray-700">Tampilkan Bingkai Luar</span>
                            </label>
                        </div>
                    </div>

                    {{-- Tab: Connection --}}
                    <div x-show="activeTab === 'connect'" class="space-y-3">
                        <div class="p-4 rounded-2xl border space-y-3"
                            :class="status.connected ? 'bg-emerald-50 border-emerald-200' : 'bg-gray-50 border-gray-200'">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-3 h-3 rounded-full"
                                        :class="status.connected ? 'bg-emerald-500' : 'bg-gray-400'"></span>
                                    <div>
                                        <p class="font-black text-gray-900"
                                            x-text="status.connected ? (status.deviceName || 'Niimbot B1') : 'Belum Terhubung'"></p>
                                        <p class="text-[11px] text-gray-600"
                                            x-text="status.connected ? ('Model: ' + (status.printerModel || 'B1') + ' • Jalur: ' + (status.transport === 'serial' ? 'Kabel USB' : 'Bluetooth') + (status.batteryPercent !== null ? ' • Baterai: ' + status.batteryPercent + '%' : '') + (status.rfidLabelSize ? ' • Stiker: ' + status.rfidLabelSize : '')) : 'Pilih koneksi Bluetooth atau Kabel USB di bawah.'"></p>
                                    </div>
                                </div>
                                <button type="button" x-show="status.connected" @click="disconnectPrinter()"
                                    class="px-3 py-1.5 bg-white text-rose-700 border border-rose-200 rounded-xl font-bold hover:bg-rose-50 cursor-pointer">
                                    Putus
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button type="button" @click="connectBt()" :disabled="status.connecting || actionBusy"
                                    class="py-2.5 px-4 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold transition cursor-pointer disabled:opacity-50">
                                    <span x-show="!status.connecting">Hubungkan Bluetooth (B1)</span>
                                    <span x-show="status.connecting">Menghubungkan...</span>
                                </button>
                                <button type="button" @click="connectUsb()"
                                    :disabled="!capabilities.supportsSerial || status.connecting || actionBusy"
                                    class="py-2.5 px-4 bg-white hover:bg-gray-100 text-gray-800 border border-gray-300 rounded-xl font-bold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                    Hubungkan Kabel USB (PC)
                                </button>
                            </div>
                        </div>

                        <div x-show="capabilities.isIos && !capabilities.supportsBluetooth" x-cloak
                            class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1">
                            <p class="font-black">Catatan Khusus iPhone / iPad (iOS)</p>
                            <p class="text-[11px] leading-relaxed">
                                Browser bawaan iOS (Safari &amp; Chrome iOS) membatasi Web Bluetooth. Anda punya 2 opsi:
                            </p>
                            <ul class="list-disc list-inside text-[11px] space-y-0.5">
                                <li>Buka halaman ini di browser <strong>Bluefy</strong> (App Store) untuk print langsung via Bluetooth.</li>
                                <li>Atau di Safari/Chrome tekan tombol <strong>Share / Simpan PNG</strong> lalu cetak lewat aplikasi resmi <strong>Niimbot</strong>.</li>
                            </ul>
                        </div>

                        <div x-show="!capabilities.isSecureContext" x-cloak
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-semibold">
                            Web Bluetooth/USB hanya aktif di halaman <strong>HTTPS</strong> atau <strong>localhost</strong>.
                        </div>
                    </div>

                    {{-- Feedback Banner --}}
                    <div x-show="feedbackMsg" x-cloak class="p-3 rounded-xl font-semibold border"
                        :class="feedbackType === 'success'
                            ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                            : (feedbackType === 'error'
                                ? 'bg-rose-50 border-rose-200 text-rose-700'
                                : 'bg-sky-50 border-sky-200 text-sky-800')"
                        x-text="feedbackMsg"></div>
                </div>

                {{-- Right Sticky Interactive Drag-and-Drop Canvas --}}
                <div class="lg:col-span-6 order-1 lg:order-2">
                    <div class="lg:sticky lg:top-0 bg-gray-100 rounded-2xl border border-gray-200 p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-black text-gray-800 uppercase tracking-wider text-[11px]">Canvas Interaktif</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="editingProfile === 'android' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800'"
                                    x-text="editingProfile === 'android' ? 'ANDROID' : 'iOS / APPLE'"></span>
                            </div>
                            <span class="text-[11px] font-mono font-bold text-gray-500"
                                x-text="draftConfig.widthMm + '×' + draftConfig.heightMm + 'mm (' + settingsPixelInfo.widthPx + '×' + settingsPixelInfo.heightPx + 'px)'"></span>
                        </div>

                        <div class="bg-white rounded-xl border border-dashed border-gray-300 p-3 flex items-center justify-center min-h-[220px]">
                            <canvas x-ref="settingsPreviewCanvas"
                                @pointerdown="onEditorPointerDown($event)"
                                @pointermove="onEditorPointerMove($event)"
                                @pointerup="onEditorPointerUp($event)"
                                @pointercancel="onEditorPointerUp($event)"
                                class="block max-w-full h-auto shadow-md border border-gray-300 select-none"
                                :class="draggingKey ? 'cursor-grabbing' : 'cursor-grab'"
                                style="touch-action: none; image-rendering: pixelated; width: 100%; max-width: 460px;"></canvas>
                        </div>

                        <p class="text-[11px] text-gray-600 text-center font-medium">
                            Klik &amp; geser elemen langsung di preview untuk memindahkan posisi. Kotak biru putus-putus <strong>tidak ikut tercetak</strong>.
                        </p>

                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" @click="testPrintFromSettings()"
                                :disabled="!status.connected || status.printing || actionBusy"
                                class="py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <span x-show="!status.printing">Test Print B1</span>
                                <span x-show="status.printing">Mencetak...</span>
                            </button>
                            <button type="button" @click="exportSettingsPng()" :disabled="actionBusy"
                                class="py-2.5 bg-white hover:bg-gray-50 text-gray-800 border border-gray-300 rounded-xl font-bold transition cursor-pointer disabled:opacity-50">
                                Download PNG
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Footer --}}
            <div class="px-5 py-4 bg-gray-50 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 shrink-0 text-xs">
                <button type="button" @click="resetActiveProfile()"
                    class="px-3.5 py-2 text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl font-bold transition cursor-pointer"
                    x-text="editingProfile === 'android' ? 'Reset Layout Android' : 'Reset Layout iOS'">
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" @click="closeSettingsModal()"
                        class="px-4 py-2 bg-gray-200/80 hover:bg-gray-300/80 text-gray-700 rounded-xl font-bold transition cursor-pointer">
                        Tutup
                    </button>
                    <button type="button" @click="saveSettings()"
                        class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold transition shadow-xs cursor-pointer">
                        Simpan Pengaturan
                    </button>
                </div>
            </div>
        </div>
    </div>
    </div>
</div>
