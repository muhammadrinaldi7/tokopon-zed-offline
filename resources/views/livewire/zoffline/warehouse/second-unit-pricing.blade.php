<div class="max-w-7xl mx-auto p-3 md:p-6 min-h-screen space-y-6">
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
                            </td>

                            <td class="px-4 py-3.5 text-center whitespace-nowrap">
                                <button type="button" wire:click="openPriceModal({{ $sn->id }})"
                                    class="px-3.5 py-2 {{ $sn->hasCustomSellPrice() ? 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100' : 'bg-indigo-600 text-white hover:bg-indigo-700' }} rounded-xl text-xs font-bold transition cursor-pointer">
                                    {{ $sn->hasCustomSellPrice() ? 'Ubah Harga' : 'Set Harga' }}
                                </button>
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
</div>
