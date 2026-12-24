<div class="p-4 sm:p-6 bg-[#f7f7f7] min-h-screen">
    @php
        $cutoffFormatted = \Carbon\Carbon::parse($cutoffDate)->format('d M Y');
        $todayStr = now()->toDateString();
        $yesterdayStr = now()->subDay()->toDateString();
        $twoDaysAgoStr = now()->subDays(2)->toDateString();
    @endphp

    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route($inAdminWorkspace ? 'admin.reporting.index' : 'zoffline.reporting') }}" wire:navigate
                    class="text-gray-400 hover:text-gray-700 transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">
                    Laporan Modal & Persediaan Merek
                </h1>
                <span class="px-2.5 py-0.5 text-xs font-bold rounded-full bg-[#1B5670]/10 text-[#1B5670]">
                    Syihab · Proyek SJU &amp; SAB
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">
                Cut-off per <span class="font-semibold text-gray-700">{{ $cutoffFormatted }} (23:59:59)</span> — mencakup Stock, Piutang, Saldo Bank (Arus Kas), LDU, Total Persediaan, Hutang, dan Modal.
                @if ($report['last_synced_at'])
                    <span class="ml-2 inline-flex items-center text-xs font-medium text-emerald-700">
                        ● Sync Accurate terakhir: {{ \Carbon\Carbon::parse($report['last_synced_at'])->format('d M Y H:i') }}
                    </span>
                @else
                    <span class="ml-2 inline-flex items-center text-xs font-medium text-amber-600">
                        ● Belum pernah sync Piutang &amp; Hutang Accurate
                    </span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="syncAccurate(false)" wire:loading.attr="disabled"
                wire:target="syncAccurate"
                class="px-4 py-2 bg-[#1B5670] hover:bg-[#15455a] text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2 disabled:opacity-60">
                <svg wire:loading.remove wire:target="syncAccurate" class="w-4 h-4" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <svg wire:loading wire:target="syncAccurate" class="w-4 h-4 animate-spin" fill="none"
                    viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span wire:loading.remove wire:target="syncAccurate">Sync Accurate (Cut-Off {{ $cutoffFormatted }})</span>
                <span wire:loading wire:target="syncAccurate">Menarik data Accurate...</span>
            </button>

            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel"
                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2 disabled:opacity-60">
                <svg wire:loading.remove wire:target="exportExcel" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <svg wire:loading wire:target="exportExcel" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span wire:loading.remove wire:target="exportExcel">Export Excel</span>
                <span wire:loading wire:target="exportExcel">Menyiapkan Excel...</span>
            </button>

            @if ($isSuperadmin)
                <a href="{{ route('admin.brand-capital.settings') }}" wire:navigate
                    class="px-4 py-2 bg-white hover:bg-gray-50 text-[#1B5670] border border-[#1B5670]/30 rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Setting Margin &amp; Saldo Awal</span>
                </a>

                <button type="button" wire:click="openMappingModal()"
                    class="px-4 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Tambah Merek</span>
                </button>
            @endif
        </div>
    </div>

    {{-- Flash Notification --}}
    @if ($flashMessage)
        <div
            class="mb-4 px-4 py-3 rounded-xl border text-xs font-semibold flex items-center justify-between {{ $flashType === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : ($flashType === 'warning' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800') }}">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="ml-4 opacity-70 hover:opacity-100">✕</button>
        </div>
    @endif

    {{-- Filter Bar (Single Cut-Off Date) --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 mb-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-gray-600 uppercase tracking-wider mr-1">
                Tanggal Cut-Off (s/d 23:59:59):
            </span>
            <button type="button" wire:click="setCutoffOffset(0)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $cutoffDate === $todayStr ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                Hari Ini
            </button>
            <button type="button" wire:click="setCutoffOffset(1)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $cutoffDate === $yesterdayStr ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                Kemarin
            </button>
            <button type="button" wire:click="setCutoffOffset(2)"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $cutoffDate === $twoDaysAgoStr ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                2 Hari Lalu
            </button>
        </div>

        <div class="flex items-center gap-2">
            <label for="cutoff-date-input" class="text-xs font-semibold text-gray-500">Pilih Tanggal:</label>
            <input id="cutoff-date-input" type="date" wire:model.live="cutoffDate" max="{{ $todayStr }}"
                class="text-xs font-bold text-gray-800 border border-gray-200 rounded-lg px-3 py-1.5 focus:ring-[#1B5670] focus:border-[#1B5670]">
        </div>
    </div>

    {{-- Historical Sync Warning Banner --}}
    @if ($needsHistoricalSync)
        <div class="mb-4 px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-amber-900">
            <div>
                <span class="font-bold">Data Historis Cut-Off {{ $cutoffFormatted }} Belum Lengkap:</span>
                <span>
                    Agar Piutang &amp; Hutang (yang lunas setelah {{ $cutoffFormatted }})
                    @if (!empty($sabReport['needs_historical_non_sn_stock_sync']))
                        dan <strong>Snapshot Stok Non-SN SAB</strong> per {{ $cutoffFormatted }}
                    @endif
                    terhitung mundur secara akurat, silakan jalankan Sync Accurate untuk tanggal ini.
                </span>
            </div>
            <button type="button" wire:click="syncAccurate(false)" wire:loading.attr="disabled" wire:target="syncAccurate"
                class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg whitespace-nowrap shadow-sm">
                Sync Accurate untuk Cut-Off {{ $cutoffFormatted }}
            </button>
        </div>
    @endif

    {{-- Tab Switcher --}}
    <div class="flex items-center gap-2 mb-5">
        <button type="button" wire:click="setTab('capital')"
            class="px-4 py-2 rounded-xl text-xs font-bold transition-all {{ $activeTab === 'capital' ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
            1. Modal &amp; Persediaan Merek
        </button>
        <button type="button" wire:click="setTab('cashflow')"
            class="px-4 py-2 rounded-xl text-xs font-bold transition-all {{ $activeTab === 'cashflow' ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
            2. Rincian Saldo Bank &amp; Arus Kas
        </button>
    </div>

    @php
        $fmt = fn($v) => $v == 0 ? '-' : ($v < 0 ? '(' . number_format(abs($v), 0, '.', ',') . ')' : number_format($v, 0, '.', ','));
        $tSju = $report['totals'];
        $tSab = $sabReport['totals'];
        $tGrand = $grand['totals'];
        $cfSju = $report['cashflow_totals'] ?? [];
        $cfSab = $sabReport['cashflow_totals'] ?? [];
        $cfGrand = $grand['cashflow_totals'] ?? [];
    @endphp

    @if ($activeTab === 'capital')
        {{-- Grand Total Summary KPI Cards (SJU + SAB) --}}
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
            <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
                <p class="text-[11px] font-bold text-gray-400 uppercase">Grand Total Persediaan</p>
                <p class="text-lg font-extrabold text-gray-900 mt-1 font-mono">{{ $fmt($tGrand['total_persediaan']) }}</p>
                <p class="text-[10px] text-gray-500 mt-0.5 font-mono">SJU: {{ $fmt($tSju['total_persediaan']) }} · SAB: {{ $fmt($tSab['total_persediaan']) }}</p>
            </div>
            <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
                <p class="text-[11px] font-bold text-gray-400 uppercase">Grand Total Hutang</p>
                <p class="text-lg font-extrabold text-rose-700 mt-1 font-mono">{{ $fmt($tGrand['hutang']) }}</p>
                <p class="text-[10px] text-gray-500 mt-0.5 font-mono">SJU: {{ $fmt($tSju['hutang']) }} · SAB: {{ $fmt($tSab['hutang']) }}</p>
            </div>
            <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
                <p class="text-[11px] font-bold text-gray-400 uppercase">Grand Total Modal</p>
                <p class="text-lg font-extrabold text-[#1B5670] mt-1 font-mono">{{ $fmt($tGrand['modal']) }}</p>
                <p class="text-[10px] text-gray-500 mt-0.5 font-mono">SJU: {{ $fmt($tSju['modal']) }} · SAB: {{ $fmt($tSab['modal']) }}</p>
            </div>
            <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
                <p class="text-[11px] font-bold text-gray-400 uppercase">Grand Total Target</p>
                <p class="text-lg font-extrabold text-gray-900 mt-1 font-mono">{{ $fmt($tGrand['target']) }}</p>
                <p class="text-[10px] text-gray-500 mt-0.5 font-mono">SJU: {{ $fmt($tSju['target']) }} · SAB: {{ $fmt($tSab['target']) }}</p>
            </div>
            <div class="rounded-2xl p-4 border shadow-sm col-span-2 md:col-span-1 {{ $tGrand['selisih'] > 0 ? 'bg-rose-50 border-rose-200' : ($tGrand['selisih'] < 0 ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200') }}">
                <p class="text-[11px] font-bold text-gray-500 uppercase">Grand Total Selisih</p>
                <p class="text-lg font-extrabold mt-1 font-mono {{ $tGrand['selisih'] > 0 ? 'text-rose-800' : ($tGrand['selisih'] < 0 ? 'text-amber-800' : 'text-gray-900') }}">
                    {{ $fmt($tGrand['selisih']) }}
                </p>
                <p class="text-[10px] text-gray-500 mt-0.5 font-mono">SJU: {{ $fmt($tSju['selisih']) }} · SAB: {{ $fmt($tSab['selisih']) }}</p>
            </div>
        </div>

        @php
            $capitalSections = [
                [
                    'title' => 'Proyek SJU',
                    'totalLabel' => 'TOTAL SJU',
                    'rep' => $report,
                    'isSab' => false,
                ],
                [
                    'title' => 'Proyek SAB · Aksesoris',
                    'totalLabel' => 'TOTAL SAB',
                    'rep' => $sabReport,
                    'isSab' => true,
                ],
            ];
        @endphp

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#1B5670] text-white uppercase tracking-wider text-[11px]">
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">MEREK</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">STOCK</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">PIUTANG</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">SALDO</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">LDU</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">TOTAL PERSEDIAAN</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">HUTANG</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">MODAL</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">TARGET</th>
                            <th class="px-3 py-3 text-center font-bold whitespace-nowrap">SELISIH</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 font-mono">
                        @foreach ($capitalSections as $sec)
                            @php
                                $secRep = $sec['rep'];
                                $secTotals = $secRep['totals'];
                            @endphp
                            @if ($loop->index > 0)
                                <tr class="bg-gray-100/90">
                                    <td colspan="10" class="h-3 p-0 border-y border-gray-200"></td>
                                </tr>
                            @endif
                            <tr class="bg-slate-100/90 border-b border-gray-200">
                                <td colspan="10" class="px-3 py-2 font-sans">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-extrabold text-[#1B5670] uppercase tracking-wider">{{ $sec['title'] }}</span>
                                        @if ($sec['isSab'])
                                            @if ($secRep['non_sn_stock_source'] === 'accurate_snapshot')
                                                <span class="px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-emerald-100 text-emerald-800">
                                                    Snapshot Stok Accurate per {{ $cutoffFormatted }}
                                                </span>
                                            @elseif ($secRep['non_sn_stock_source'] === 'live_fallback')
                                                <span class="px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-amber-100 text-amber-800">
                                                    Stok Live Saat Ini (Klik Sync Accurate untuk Cut-Off {{ $cutoffFormatted }})
                                                </span>
                                            @else
                                                <span class="px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-sky-100 text-sky-800">
                                                    Stok Live Gudang Aktif (Non-Retur/Rusak)
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>

                            @foreach ($secRep['rows'] as $row)
                                <tr class="hover:bg-slate-50 transition-colors">
                                    <td class="px-3 py-2.5 font-sans font-bold text-gray-800 border-r border-gray-200 whitespace-nowrap">
                                        <div class="flex items-center justify-between gap-2">
                                            <span>{{ $row['name'] }}</span>
                                            @if ($isSuperadmin)
                                                <button type="button" wire:click="openMappingModal({{ $row['group_id'] }})"
                                                    title="Atur mapping merek {{ $row['name'] }}"
                                                    class="text-gray-300 hover:text-[#1B5670] transition-colors">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    </svg>
                                                </button>
                                            @endif
                                        </div>
                                    </td>

                                    @foreach (['stock', 'piutang'] as $metric)
                                        <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                            @if ($row[$metric] != 0)
                                                <button type="button"
                                                    wire:click="openDrilldown({{ $row['group_id'] }}, '{{ $metric }}')"
                                                    class="text-gray-800 hover:text-[#1B5670] hover:underline font-medium">
                                                    {{ $fmt($row[$metric]) }}
                                                </button>
                                            @else
                                                <span class="text-gray-400">-</span>
                                            @endif
                                        </td>
                                    @endforeach

                                    {{-- SALDO (klik langsung menuju Tab Rincian Saldo Bank & Arus Kas) --}}
                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        <button type="button" wire:click="setTab('cashflow')"
                                            title="Lihat rincian arus kas Saldo Bank"
                                            class="hover:text-[#1B5670] hover:underline font-medium {{ $row['saldo'] < 0 ? 'text-rose-700' : 'text-gray-800' }}">
                                            {{ $fmt($row['saldo']) }}
                                        </button>
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($row['ldu'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $row['group_id'] }}, 'ldu')"
                                                class="text-gray-800 hover:text-[#1B5670] hover:underline font-medium">
                                                {{ $fmt($row['ldu']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right font-semibold text-gray-900 bg-slate-50/70 border-r border-gray-200 whitespace-nowrap">
                                        {{ $fmt($row['total_persediaan']) }}
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($row['hutang'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $row['group_id'] }}, 'hutang')"
                                                class="text-gray-800 hover:text-rose-700 hover:underline font-medium">
                                                {{ $fmt($row['hutang']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right font-bold text-gray-900 bg-slate-50/70 border-r border-gray-200 whitespace-nowrap">
                                        {{ $fmt($row['modal']) }}
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($canManageTarget)
                                            <button type="button" wire:click="openTargetModal({{ $row['group_id'] }})"
                                                class="inline-flex items-center gap-1.5 text-gray-900 hover:text-[#1B5670] font-semibold group">
                                                <span>{{ $fmt($row['target']) }}</span>
                                                <svg class="w-3 h-3 text-gray-400 group-hover:text-[#1B5670]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                                </svg>
                                            </button>
                                        @else
                                            <span class="text-gray-800">{{ $fmt($row['target']) }}</span>
                                        @endif
                                    </td>

                                    @php
                                        $sel = $row['selisih'];
                                        $selClass = $sel > 0
                                            ? 'bg-rose-200 text-rose-900 font-bold'
                                            : ($sel < 0 ? 'bg-amber-200 text-amber-900 font-bold' : 'text-gray-500');
                                    @endphp
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap {{ $selClass }}">
                                        {{ $fmt($sel) }}
                                    </td>
                                </tr>
                            @endforeach

                            <tr class="bg-[#1B5670] text-white font-bold font-mono text-xs">
                                <td class="px-3 py-2.5 font-sans border-r border-white/15 whitespace-nowrap">{{ $sec['totalLabel'] }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['stock']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['piutang']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['saldo']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['ldu']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['total_persediaan']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['hutang']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['modal']) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secTotals['target']) }}</td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $fmt($secTotals['selisih']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-[#0F384A] text-white font-bold font-mono text-xs border-t-2 border-white/25">
                            <td class="px-3 py-3 font-sans border-r border-white/15 whitespace-nowrap">GRAND TOTAL (SJU + SAB)</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['stock']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['piutang']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['saldo']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['ldu']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['total_persediaan']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['hutang']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['modal']) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($tGrand['target']) }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">{{ $fmt($tGrand['selisih']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @else
        {{-- Tab 2: Rincian Saldo Bank & Arus Kas --}}
        <div class="mb-4 px-4 py-3 rounded-xl bg-sky-50 border border-sky-200 text-xs text-sky-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <span class="font-bold">Rumus Saldo Bank:</span>
                <span class="font-mono font-semibold">Saldo Akhir = Saldo Bank Awal + Pencairan Piutang + Penjualan Tunai − Pembayaran Utang − Penyisih Margin</span>
                <span class="block text-[11px] text-sky-700 mt-0.5">
                    SJU: Penyisih Margin = % × Penjualan Bersih · SAB: Penyisih Margin = Margin Aktual (Penjualan Bersih − HPP)
                </span>
            </div>
            @if ($isSuperadmin)
                <a href="{{ route('admin.brand-capital.settings') }}" wire:navigate
                    class="font-bold text-[#1B5670] hover:underline whitespace-nowrap">
                    Atur Margin &amp; Saldo Awal →
                </a>
            @endif
        </div>

        @if (empty($report['has_any_opening_balance']) || empty($sabReport['has_any_opening_balance']))
            @php
                $missingOpening = [];
                if (empty($report['has_any_opening_balance'])) $missingOpening[] = 'SJU';
                if (empty($sabReport['has_any_opening_balance'])) $missingOpening[] = 'SAB';
            @endphp
            <div class="mb-4 px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <span class="font-bold">Belum ada Saldo Bank Awal ({{ implode(' & ', $missingOpening) }}):</span>
                    <span>Saat ini Saldo Bank Awal dihitung 0. Silakan input Saldo Bank Awal pertama kali di halaman Setting Admin.</span>
                </div>
                @if ($isSuperadmin)
                    <a href="{{ route('admin.brand-capital.settings') }}" wire:navigate
                        class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg whitespace-nowrap shadow-sm">
                        Buka Setting Margin &amp; Saldo Awal
                    </a>
                @endif
            </div>
        @endif

        @php
            $cashflowSections = [
                [
                    'title' => 'Proyek SJU',
                    'totalLabel' => 'TOTAL SJU',
                    'rows' => $report['cashflow_rows'] ?? [],
                    'totals' => $cfSju,
                    'isSab' => false,
                ],
                [
                    'title' => 'Proyek SAB · Aksesoris',
                    'totalLabel' => 'TOTAL SAB',
                    'rows' => $sabReport['cashflow_rows'] ?? [],
                    'totals' => $cfSab,
                    'isSab' => true,
                ],
            ];
        @endphp

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#1B5670] text-white uppercase tracking-wider text-[11px]">
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">MEREK</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">SALDO BANK AWAL</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">(+) PENCAIRAN PIUTANG</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">(+) PENJUALAN TUNAI</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">(-) PEMBAYARAN UTANG</th>
                            <th class="px-3 py-3 text-center font-bold border-r border-white/15 whitespace-nowrap">(-) PENYISIH MARGIN</th>
                            <th class="px-3 py-3 text-center font-bold whitespace-nowrap">SALDO AKHIR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 font-mono">
                        @foreach ($cashflowSections as $sec)
                            @php
                                $secCfRows = $sec['rows'];
                                $secCfTotals = $sec['totals'];
                            @endphp
                            @if ($loop->index > 0)
                                <tr class="bg-gray-100/90">
                                    <td colspan="7" class="h-3 p-0 border-y border-gray-200"></td>
                                </tr>
                            @endif
                            <tr class="bg-slate-100/90 border-b border-gray-200">
                                <td colspan="7" class="px-3 py-2 font-sans">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-extrabold text-[#1B5670] uppercase tracking-wider">{{ $sec['title'] }}</span>
                                        @if ($sec['isSab'])
                                            <span class="px-2.5 py-0.5 text-[11px] font-bold rounded-full bg-emerald-100 text-emerald-800">
                                                Penyisih Margin: Margin Aktual (Penjualan Bersih − HPP)
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>

                            @foreach ($secCfRows as $cf)
                                <tr class="hover:bg-slate-50 transition-colors">
                                    <td class="px-3 py-2.5 font-sans font-bold text-gray-800 border-r border-gray-200 whitespace-nowrap">
                                        {{ $cf['name'] }}
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap {{ $cf['saldo_awal'] < 0 ? 'text-rose-700' : 'text-gray-800' }}">
                                        {{ $fmt($cf['saldo_awal']) }}
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($cf['pencairan_piutang'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $cf['group_id'] }}, 'pencairan_piutang')"
                                                class="text-emerald-700 hover:underline font-medium">
                                                {{ $fmt($cf['pencairan_piutang']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($cf['penjualan_tunai'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $cf['group_id'] }}, 'penjualan_tunai')"
                                                class="text-emerald-700 hover:underline font-medium">
                                                {{ $fmt($cf['penjualan_tunai']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($cf['pembayaran_utang'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $cf['group_id'] }}, 'pembayaran_utang')"
                                                class="text-rose-700 hover:underline font-medium">
                                                {{ $fmt($cf['pembayaran_utang']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right border-r border-gray-200 whitespace-nowrap">
                                        @if ($cf['pemisahan_margin'] != 0)
                                            <button type="button"
                                                wire:click="openDrilldown({{ $cf['group_id'] }}, 'pemisahan_margin')"
                                                class="text-amber-700 hover:underline font-medium">
                                                {{ $fmt($cf['pemisahan_margin']) }}
                                            </button>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>

                                    <td class="px-3 py-2.5 text-right font-bold whitespace-nowrap bg-slate-50/70 {{ $cf['saldo_akhir'] < 0 ? 'text-rose-700' : 'text-gray-900' }}">
                                        {{ $fmt($cf['saldo_akhir']) }}
                                    </td>
                                </tr>
                            @endforeach

                            <tr class="bg-[#1B5670] text-white font-bold font-mono text-xs">
                                <td class="px-3 py-2.5 font-sans border-r border-white/15 whitespace-nowrap">{{ $sec['totalLabel'] }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secCfTotals['saldo_awal'] ?? 0) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secCfTotals['pencairan_piutang'] ?? 0) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secCfTotals['penjualan_tunai'] ?? 0) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secCfTotals['pembayaran_utang'] ?? 0) }}</td>
                                <td class="px-3 py-2.5 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($secCfTotals['pemisahan_margin'] ?? 0) }}</td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $fmt($secCfTotals['saldo_akhir'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-[#0F384A] text-white font-bold font-mono text-xs border-t-2 border-white/25">
                            <td class="px-3 py-3 font-sans border-r border-white/15 whitespace-nowrap">GRAND TOTAL (SJU + SAB)</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($cfGrand['saldo_awal'] ?? 0) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($cfGrand['pencairan_piutang'] ?? 0) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($cfGrand['penjualan_tunai'] ?? 0) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($cfGrand['pembayaran_utang'] ?? 0) }}</td>
                            <td class="px-3 py-3 text-right border-r border-white/15 whitespace-nowrap">{{ $fmt($cfGrand['pemisahan_margin'] ?? 0) }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">{{ $fmt($cfGrand['saldo_akhir'] ?? 0) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endif

    {{-- Modal: Edit Target Purchase --}}
    @if ($showTargetModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
                <div class="px-6 py-4 bg-[#1B5670] text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">Set Target Modal — {{ $editingGroupName }}</h3>
                    <button type="button" wire:click="$set('showTargetModal', false)" class="text-white/80 hover:text-white">✕</button>
                </div>
                <form wire:submit="saveTarget" class="p-6 space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-2">Nominal Target (Rp)</label>
                        <div class="relative" x-data="{
                            formatRupiah(raw) {
                                let digits = String(raw || '').replace(/\D/g, '').replace(/^0+(?=\d)/, '');
                                if (!digits) return '';
                                return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                            }
                        }">
                            <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-gray-500 font-bold text-base pointer-events-none">Rp</span>
                            <input type="text" inputmode="numeric"
                                wire:model="editingTargetAmount"
                                x-on:input="$el.value = formatRupiah($el.value); $wire.editingTargetAmount = $el.value"
                                placeholder="0"
                                class="w-full pl-12 pr-4 py-3.5 rounded-xl border border-gray-300 text-lg font-mono font-bold text-gray-900 focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]"
                                autofocus>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1.5">Titik pemisah ribuan otomatis muncul saat mengetik, contoh: 3.000.000.000</p>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-2">
                        <button type="button" wire:click="$set('showTargetModal', false)"
                            class="px-5 py-2.5 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-5 py-2.5 text-xs font-bold text-white bg-[#1B5670] hover:bg-[#15455a] rounded-xl shadow-sm">
                            Simpan Target
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Edit / Tambah Mapping Merek --}}
    @if ($showMappingModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden">
                <div class="px-6 py-4 bg-[#1B5670] text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">
                        {{ $mappingGroupId ? 'Atur Mapping Merek: ' . $mappingName : 'Tambah Grup Merek Baru' }}
                    </h3>
                    <button type="button" wire:click="$set('showMappingModal', false)" class="text-white/80 hover:text-white">✕</button>
                </div>
                <form wire:submit="saveMapping" class="p-6 space-y-4 text-xs">
                    <div class="grid grid-cols-3 gap-4">
                        <div class="col-span-2">
                            <label class="block font-bold text-gray-700 mb-1.5">Nama Baris Merek</label>
                            <input type="text" wire:model="mappingName"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm font-bold uppercase focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1.5">Urutan</label>
                            <input type="number" wire:model="mappingSortOrder"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm font-mono focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1.5">Brand di Accurate (pisahkan koma)</label>
                        <input type="text" wire:model="mappingBrands" placeholder="Contoh: VIVO, IQOO"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1.5">Kategori Khusus (opsional, pisahkan koma)</label>
                        <input type="text" wire:model="mappingCategories" placeholder="Contoh: LAPTOP"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1.5">Kecualikan Brand</label>
                            <input type="text" wire:model="mappingExcludedBrands" placeholder="Contoh: APPLE"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1.5">Kecualikan Kategori</label>
                            <input type="text" wire:model="mappingExcludedCategories" placeholder="Contoh: LAPTOP"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1.5">Keyword Nama Produk LDU (pisahkan koma)</label>
                        <textarea rows="3" wire:model="mappingLduKeywords"
                            placeholder="Contoh: APPLE, IPHONE, IPAD, MACBOOK"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:ring-2 focus:ring-[#1B5670]/25 focus:border-[#1B5670]"></textarea>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-2">
                        <button type="button" wire:click="$set('showMappingModal', false)"
                            class="px-5 py-2.5 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-5 py-2.5 text-xs font-bold text-white bg-[#1B5670] hover:bg-[#15455a] rounded-xl shadow-sm">
                            Simpan Mapping
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Drill-down Detail --}}
    @if ($showDrilldownModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden">
                <div class="px-5 py-4 bg-[#1B5670] text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">{{ $drilldownTitle }}</h3>
                    <button type="button" wire:click="$set('showDrilldownModal', false)" class="text-white/80 hover:text-white">✕</button>
                </div>
                <div class="overflow-y-auto flex-1">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50 sticky top-0">
                            <tr>
                                <th class="px-4 py-2.5 text-left font-bold text-gray-600">No. Dok / SKU</th>
                                <th class="px-4 py-2.5 text-left font-bold text-gray-600">Item / Produk</th>
                                <th class="px-4 py-2.5 text-left font-bold text-gray-600">Info / Gudang / Pihak</th>
                                <th class="px-4 py-2.5 text-right font-bold text-gray-600">Qty</th>
                                <th class="px-4 py-2.5 text-right font-bold text-gray-600">Nominal (Rp)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($drilldownItems as $it)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-2 font-mono text-[11px] text-gray-700 whitespace-nowrap">{{ $it['col1'] }}</td>
                                    <td class="px-4 py-2 font-medium text-gray-900">{{ $it['col2'] }}</td>
                                    <td class="px-4 py-2 text-gray-500">{{ $it['col3'] }}</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ number_format($it['qty'], 0, '.', ',') }}</td>
                                    <td class="px-4 py-2 text-right font-mono font-bold text-gray-900">{{ number_format($it['amount'], 0, '.', ',') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-gray-400">Tidak ada rincian data.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3 bg-gray-50 border-t border-gray-200 flex items-center justify-between text-xs">
                    <span class="font-semibold text-gray-600">
                        Total ({{ count($drilldownItems) }} baris):
                        <span class="font-mono font-bold text-gray-900">
                            Rp {{ number_format(collect($drilldownItems)->sum('amount'), 0, '.', ',') }}
                        </span>
                    </span>
                    <button type="button" wire:click="$set('showDrilldownModal', false)"
                        class="px-4 py-1.5 bg-gray-800 hover:bg-gray-900 text-white font-bold rounded-xl">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
