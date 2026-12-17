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
                <a href="{{ route('zoffline.reporting') }}" wire:navigate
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
                    Syihab · Proyek SJU
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">
                Cut-off per <span class="font-semibold text-gray-700">{{ $cutoffFormatted }} (23:59:59)</span> — mencakup Stock, Piutang, Saldo, LDU, Total Persediaan, Hutang, dan Modal.
                @if ($report['last_synced_at'])
                    <span class="ml-2 inline-flex items-center text-xs font-medium text-emerald-700">
                        ● Sync Accurate terakhir: {{ \Carbon\Carbon::parse($report['last_synced_at'])->format('d M Y H:i') }}
                    </span>
                @else
                    <span class="ml-2 inline-flex items-center text-xs font-medium text-amber-600">
                        ● Belum pernah sync Piutang & Hutang Accurate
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

            <button type="button" wire:click="exportExcel"
                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>Export Excel</span>
            </button>

            @if ($canManageTarget)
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
    @if ($report['needs_historical_sync'])
        <div class="mb-4 px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-amber-900">
            <div>
                <span class="font-bold">Histori Pelunasan Accurate Belum Ditarik s/d {{ $cutoffFormatted }}:</span>
                <span>Agar Piutang &amp; Hutang yang sudah lunas setelah {{ $cutoffFormatted }} ikut terhitung mundur secara akurat, silakan tarik histori Accurate untuk tanggal cut-off ini.</span>
            </div>
            <button type="button" wire:click="syncAccurate(false)" wire:loading.attr="disabled" wire:target="syncAccurate"
                class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg whitespace-nowrap shadow-sm">
                Sync Histori Accurate untuk Cut-Off {{ $cutoffFormatted }}
            </button>
        </div>
    @endif

    {{-- Summary KPI Cards --}}
    @php
        $fmt = fn($v) => $v == 0 ? '-' : ($v < 0 ? '(' . number_format(abs($v), 0, '.', ',') . ')' : number_format($v, 0, '.', ','));
        $t = $report['totals'];
    @endphp
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
            <p class="text-[11px] font-bold text-gray-400 uppercase">Total Persediaan</p>
            <p class="text-lg font-extrabold text-gray-900 mt-1 font-mono">{{ $fmt($t['total_persediaan']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Per {{ $cutoffFormatted }}</p>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
            <p class="text-[11px] font-bold text-gray-400 uppercase">Total Hutang</p>
            <p class="text-lg font-extrabold text-rose-700 mt-1 font-mono">{{ $fmt($t['hutang']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Accurate per {{ $cutoffFormatted }}</p>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
            <p class="text-[11px] font-bold text-gray-400 uppercase">Total Modal</p>
            <p class="text-lg font-extrabold text-[#1B5670] mt-1 font-mono">{{ $fmt($t['modal']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Persediaan - Hutang</p>
        </div>
        <div class="bg-white rounded-2xl p-4 border border-gray-200 shadow-sm">
            <p class="text-[11px] font-bold text-gray-400 uppercase">Total Target</p>
            <p class="text-lg font-extrabold text-gray-900 mt-1 font-mono">{{ $fmt($t['target']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Target tim Purchase</p>
        </div>
        <div class="rounded-2xl p-4 border shadow-sm col-span-2 md:col-span-1 {{ $t['selisih'] > 0 ? 'bg-rose-50 border-rose-200' : ($t['selisih'] < 0 ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200') }}">
            <p class="text-[11px] font-bold text-gray-500 uppercase">Total Selisih</p>
            <p class="text-lg font-extrabold mt-1 font-mono {{ $t['selisih'] > 0 ? 'text-rose-800' : ($t['selisih'] < 0 ? 'text-amber-800' : 'text-gray-900') }}">
                {{ $fmt($t['selisih']) }}
            </p>
            <p class="text-[11px] text-gray-500 mt-0.5">Modal - Target</p>
        </div>
    </div>

    {{-- Main Matrix Table --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-[#1B5670] text-white uppercase tracking-wider text-[11px]">
                        <th class="px-3 py-3 text-left font-bold border-r border-white/15 whitespace-nowrap">MEREK</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">STOCK</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">PIUTANG</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">SALDO</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">LDU</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">TOTAL PERSEDIAAN</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">HUTANG</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">MODAL</th>
                        <th class="px-3 py-3 text-right font-bold border-r border-white/15 whitespace-nowrap">TARGET</th>
                        <th class="px-3 py-3 text-right font-bold whitespace-nowrap">SELISIH</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 font-mono">
                    @foreach ($report['rows'] as $row)
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-3 py-2.5 font-sans font-bold text-gray-800 border-r border-gray-200 whitespace-nowrap">
                                <div class="flex items-center justify-between gap-2">
                                    <span>{{ $row['name'] }}</span>
                                    @if ($canManageTarget)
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

                            @foreach (['stock', 'piutang', 'saldo', 'ldu'] as $metric)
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
                </tbody>
                <tfoot>
                    <tr class="bg-[#1B5670] text-white font-bold font-mono text-xs">
                        <td class="px-3 py-3 font-sans border-r border-white/15">TOTAL</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['stock']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['piutang']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['saldo']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['ldu']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['total_persediaan']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['hutang']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['modal']) }}</td>
                        <td class="px-3 py-3 text-right border-r border-white/15">{{ $fmt($t['target']) }}</td>
                        <td class="px-3 py-3 text-right">{{ $fmt($t['selisih']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    {{-- Unmapped SJU Notice --}}
    @if ($report['has_unmapped'])
        <div class="mt-4 bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-900">
            <p class="font-bold mb-1">Info Item Proyek SJU di Luar 12 Grup Merek Utama:</p>
            <div class="flex flex-wrap gap-4 font-mono">
                <span>Stock: {{ $fmt($report['unmapped']['stock']) }}</span>
                <span>Piutang: {{ $fmt($report['unmapped']['piutang']) }}</span>
                <span>Saldo: {{ $fmt($report['unmapped']['saldo']) }}</span>
                <span>LDU: {{ $fmt($report['unmapped']['ldu']) }}</span>
                <span>Hutang: {{ $fmt($report['unmapped']['hutang']) }}</span>
            </div>
        </div>
    @endif

    {{-- Modal: Edit Target Purchase --}}
    @if ($showTargetModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-4 bg-[#1B5670] text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">Set Target Modal — {{ $editingGroupName }}</h3>
                    <button type="button" wire:click="$set('showTargetModal', false)" class="text-white/80 hover:text-white">✕</button>
                </div>
                <form wire:submit="saveTarget" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">Nominal Target (Rp)</label>
                        <input type="number" step="1" min="0" wire:model="editingTargetAmount"
                            class="w-full rounded-xl border-gray-300 text-sm font-mono font-bold focus:ring-[#1B5670] focus:border-[#1B5670]"
                            autofocus>
                        <p class="text-[11px] text-gray-400 mt-1">Masukkan angka penuh tanpa titik/koma, contoh: 3000000000</p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showTargetModal', false)"
                            class="px-4 py-2 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-4 py-2 text-xs font-bold text-white bg-[#1B5670] hover:bg-[#15455a] rounded-xl">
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
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
                <div class="px-5 py-4 bg-[#1B5670] text-white flex items-center justify-between">
                    <h3 class="font-bold text-sm">
                        {{ $mappingGroupId ? 'Atur Mapping Merek: ' . $mappingName : 'Tambah Grup Merek Baru' }}
                    </h3>
                    <button type="button" wire:click="$set('showMappingModal', false)" class="text-white/80 hover:text-white">✕</button>
                </div>
                <form wire:submit="saveMapping" class="p-5 space-y-3 text-xs">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="col-span-2">
                            <label class="block font-bold text-gray-700 mb-1">Nama Baris Merek</label>
                            <input type="text" wire:model="mappingName"
                                class="w-full rounded-xl border-gray-300 text-xs font-bold uppercase">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">Urutan</label>
                            <input type="number" wire:model="mappingSortOrder"
                                class="w-full rounded-xl border-gray-300 text-xs font-mono">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Brand di Accurate (pisahkan koma)</label>
                        <input type="text" wire:model="mappingBrands" placeholder="Contoh: VIVO, IQOO"
                            class="w-full rounded-xl border-gray-300 text-xs">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Kategori Khusus (opsional, pisahkan koma)</label>
                        <input type="text" wire:model="mappingCategories" placeholder="Contoh: LAPTOP"
                            class="w-full rounded-xl border-gray-300 text-xs">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">Kecualikan Brand</label>
                            <input type="text" wire:model="mappingExcludedBrands" placeholder="Contoh: APPLE"
                                class="w-full rounded-xl border-gray-300 text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">Kecualikan Kategori</label>
                            <input type="text" wire:model="mappingExcludedCategories" placeholder="Contoh: LAPTOP"
                                class="w-full rounded-xl border-gray-300 text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">Keyword Nama Produk LDU (pisahkan koma)</label>
                        <textarea rows="2" wire:model="mappingLduKeywords"
                            placeholder="Contoh: APPLE, IPHONE, IPAD, MACBOOK"
                            class="w-full rounded-xl border-gray-300 text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showMappingModal', false)"
                            class="px-4 py-2 text-xs font-bold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-4 py-2 text-xs font-bold text-white bg-[#1B5670] hover:bg-[#15455a] rounded-xl">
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
