<div class="p-4 sm:p-6 space-y-6">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Setting Penyisih Margin &amp; Saldo Bank Merek</h1>
            <p class="text-sm text-gray-500 mt-1">
                Atur penyisih margin (SJU: % × Penjualan Bersih · SAB: Margin Aktual Penjualan Bersih − HPP) dan Saldo Bank Awal untuk unit bisnis Syihab (Proyek {{ $proyek }}).
            </p>
        </div>
        <a href="{{ route('reporting.brand-capital') }}" wire:navigate
            class="px-4 py-2 bg-[#1B5670] hover:bg-[#15455a] text-white rounded-xl text-xs font-bold shadow-sm transition-all inline-flex items-center gap-2 self-start">
            <span>Buka Laporan Modal &amp; Saldo</span>
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
            </svg>
        </a>
    </div>

    {{-- Proyek Switcher --}}
    <div class="flex items-center gap-2">
        <button type="button" wire:click="setProyek('SJU')"
            class="px-4 py-2 rounded-xl text-xs font-bold transition-all {{ $proyek === 'SJU' ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
            Proyek SJU (12 Grup Merek)
        </button>
        <button type="button" wire:click="setProyek('SAB')"
            class="px-4 py-2 rounded-xl text-xs font-bold transition-all {{ $proyek === 'SAB' ? 'bg-[#1B5670] text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
            Proyek SAB (Aksesoris)
        </button>
    </div>

    {{-- Flash Message --}}
    @if ($flashMessage)
        <div
            class="px-4 py-3 rounded-xl border text-xs font-semibold {{ $flashType === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : ($flashType === 'warning' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800') }}">
            <div class="flex items-center justify-between">
                <span>{{ $flashMessage }}</span>
                <button type="button" wire:click="$set('flashMessage', null)" class="ml-4 opacity-70 hover:opacity-100">✕</button>
            </div>
            @if (!empty($importDetails))
                <ul class="mt-2 list-disc list-inside space-y-0.5 font-normal">
                    @foreach ($importDetails as $detail)
                        <li>{{ $detail }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    {{-- Card 1: Template & Import Excel --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-gray-900">1. Import Massal via Template Excel</h2>
                <p class="text-xs text-gray-500 mt-0.5">
                    Download template Excel (sudah disertai sheet <strong>Panduan Pengisian</strong>), isi Margin % &amp; Saldo Bank Awal, lalu upload kembali.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" wire:click="downloadTemplate"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Download Template Excel</span>
                </button>

                <form wire:submit="importExcel" class="flex items-center gap-2">
                    <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                        class="text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200">
                    <button type="submit" wire:loading.attr="disabled" wire:target="importExcel,importFile"
                        class="px-4 py-2 bg-[#1B5670] hover:bg-[#15455a] text-white rounded-xl text-xs font-bold shadow-sm disabled:opacity-50">
                        <span wire:loading.remove wire:target="importExcel">Upload &amp; Import</span>
                        <span wire:loading wire:target="importExcel">Memproses...</span>
                    </button>
                </form>
            </div>
        </div>
        @error('importFile')
            <p class="text-xs text-rose-600 mt-2 font-semibold">{{ $message }}</p>
        @enderror
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Card 2: Setting Pemisahan Margin % --}}
        <form wire:submit="saveMargins" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">2. Penyisih Margin per Merek ({{ $proyek }})</h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        @if ($allGrossMarginMode)
                            Rumus otomatis: <span class="font-mono font-semibold text-emerald-700">Margin Aktual = Penjualan Bersih − HPP</span>
                        @else
                            Rumus harian: <span class="font-mono font-semibold text-gray-700">Penjualan Bersih × % Margin (default 6%)</span>
                        @endif
                    </p>
                </div>
                @if (!$allGrossMarginMode)
                    <button type="submit"
                        class="px-4 py-2 bg-[#1B5670] hover:bg-[#15455a] text-white rounded-xl text-xs font-bold shadow-sm">
                        Simpan Margin
                    </button>
                @endif
            </div>

            <div class="divide-y divide-gray-100">
                @foreach ($groups as $g)
                    <div class="px-5 py-2.5 flex items-center justify-between gap-4 hover:bg-gray-50">
                        <span class="text-xs font-bold text-gray-800">{{ $g->name }}</span>
                        @if ($g->isGrossMarginMode())
                            <span class="px-2.5 py-1 text-[11px] font-bold rounded-full bg-emerald-100 text-emerald-800">
                                Margin Aktual (Penjualan Bersih − HPP)
                            </span>
                        @else
                            <div class="flex items-center gap-2">
                                <input type="number" step="0.01" min="0" max="100"
                                    wire:model="margins.{{ $g->id }}"
                                    class="w-28 text-right rounded-lg border-gray-300 text-xs font-mono font-bold focus:ring-[#1B5670] focus:border-[#1B5670]">
                                <span class="text-xs font-bold text-gray-500">%</span>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </form>

        {{-- Card 3: Input Saldo Bank Awal Pertama Kali --}}
        <form wire:submit="saveInitialBalances" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-gray-900">3. Input Saldo Bank Awal Pertama Kali</h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Otomatis berlanjut (rollforward) ke hari-hari berikutnya.
                        @if (!$isSuperadmin)
                            <span class="text-amber-700 font-semibold">Merek yang sudah diset hanya bisa dikoreksi Superadmin.</span>
                        @endif
                    </p>
                </div>
                <button type="submit"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm self-start sm:self-auto">
                    Simpan Saldo Awal
                </button>
            </div>

            <div class="px-5 py-3 bg-gray-50 border-b border-gray-100 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Tanggal Mulai Berlaku</label>
                    <input type="date" wire:model="initialDate"
                        class="w-full rounded-lg border-gray-300 text-xs font-bold focus:ring-[#1B5670] focus:border-[#1B5670]">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Catatan</label>
                    <input type="text" wire:model="initialNotes"
                        class="w-full rounded-lg border-gray-300 text-xs focus:ring-[#1B5670] focus:border-[#1B5670]">
                </div>
            </div>

            <div class="divide-y divide-gray-100">
                @foreach ($groups as $g)
                    @php
                        $alreadySet = ($balanceCounts[$g->id] ?? 0) > 0;
                        $locked = $alreadySet && !$isSuperadmin;
                    @endphp
                    <div class="px-5 py-2.5 flex items-center justify-between gap-4 hover:bg-gray-50">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-gray-800">{{ $g->name }}</span>
                            @if ($alreadySet)
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Sudah Diset</span>
                            @else
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-gray-100 text-gray-500">Belum Diset</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs text-gray-400 font-bold">Rp</span>
                            <input type="number" step="1"
                                wire:model="initialBalances.{{ $g->id }}"
                                @disabled($locked)
                                class="w-44 text-right rounded-lg border-gray-300 text-xs font-mono font-bold focus:ring-[#1B5670] focus:border-[#1B5670] disabled:bg-gray-100 disabled:text-gray-400">
                        </div>
                    </div>
                @endforeach
            </div>
        </form>
    </div>

    {{-- Card 4: Riwayat & Koreksi Saldo Bank (Superadmin Only) --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-gray-900">4. Riwayat &amp; Koreksi Saldo Bank Awal</h2>
                <p class="text-xs text-gray-500 mt-0.5">
                    Daftar seluruh titik awal / koreksi saldo bank per merek. Penambahan koreksi di tanggal baru hanya dapat dilakukan oleh <strong>Superadmin</strong>.
                </p>
            </div>
        </div>

        @if ($isSuperadmin)
            <form wire:submit="saveCorrection" class="px-5 py-4 bg-slate-50 border-b border-gray-200 grid grid-cols-1 sm:grid-cols-5 gap-3 text-xs items-end">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Merek</label>
                    <select wire:model="correctionGroupId" class="w-full rounded-lg border-gray-300 text-xs font-bold">
                        <option value="">-- Pilih Merek --</option>
                        @foreach ($groups as $g)
                            <option value="{{ $g->id }}">{{ $g->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Tanggal Koreksi</label>
                    <input type="date" wire:model="correctionDate" class="w-full rounded-lg border-gray-300 text-xs font-bold">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Saldo Bank Awal Baru (Rp)</label>
                    <input type="number" step="1" wire:model="correctionAmount" placeholder="Contoh: 500000000"
                        class="w-full rounded-lg border-gray-300 text-xs font-mono font-bold">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Catatan Koreksi</label>
                    <input type="text" wire:model="correctionNotes" class="w-full rounded-lg border-gray-300 text-xs">
                </div>
                <div>
                    <button type="submit"
                        class="w-full px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-sm">
                        + Simpan Koreksi
                    </button>
                </div>
            </form>
        @endif

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-bold text-gray-600">Tanggal Berlaku</th>
                        <th class="px-4 py-2.5 text-left font-bold text-gray-600">Merek</th>
                        <th class="px-4 py-2.5 text-left font-bold text-gray-600">Jenis</th>
                        <th class="px-4 py-2.5 text-right font-bold text-gray-600">Nominal Saldo Awal</th>
                        <th class="px-4 py-2.5 text-left font-bold text-gray-600">Catatan</th>
                        <th class="px-4 py-2.5 text-left font-bold text-gray-600">Diinput Oleh</th>
                        @if ($isSuperadmin)
                            <th class="px-4 py-2.5 text-right font-bold text-gray-600">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($historyBalances as $hb)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 font-mono font-bold text-gray-800">{{ $hb->effective_date?->format('Y-m-d') }}</td>
                            <td class="px-4 py-2.5 font-bold text-gray-900">{{ $hb->brandGroup?->name ?? '-' }}</td>
                            <td class="px-4 py-2.5">
                                @if ($hb->is_correction)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-amber-100 text-amber-800">Koreksi</span>
                                @else
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Saldo Awal</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right font-mono font-bold text-gray-900">
                                Rp {{ number_format($hb->opening_balance, 0, '.', ',') }}
                            </td>
                            <td class="px-4 py-2.5 text-gray-600">{{ $hb->notes ?? '-' }}</td>
                            <td class="px-4 py-2.5 text-gray-500">{{ $hb->createdBy?->name ?? '-' }}</td>
                            @if ($isSuperadmin)
                                <td class="px-4 py-2.5 text-right">
                                    <button type="button" wire:click="deleteCorrection({{ $hb->id }})"
                                        wire:confirm="Hapus entri saldo awal {{ $hb->brandGroup?->name }} tanggal {{ $hb->effective_date?->format('Y-m-d') }}?"
                                        class="text-rose-600 hover:text-rose-800 font-bold">
                                        Hapus
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isSuperadmin ? 7 : 6 }}" class="px-4 py-8 text-center text-gray-400">
                                Belum ada Saldo Bank Awal yang diinput. Silakan isi form di atas atau import lewat template Excel.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
