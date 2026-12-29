<div class="max-w-7xl mx-auto p-3 md:p-6 min-h-screen space-y-6">
    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white rounded-3xl p-5 md:p-6 shadow-xs border border-gray-100">
        <div class="flex items-start gap-3">
            <button type="button" wire:click="back"
                class="bg-neutral-100 hover:bg-neutral-200 text-neutral-700 p-2.5 rounded-xl transition shrink-0 cursor-pointer"
                title="Kembali ke Pusat Laporan">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl md:text-2xl font-black text-gray-900 tracking-tight">
                        Koreksi Catatan Minus Unit Available
                    </h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700">
                        {{ $isSuperadmin ? 'Semua BU (Superadmin)' : ($activeBuModel?->name ?? 'BU Aktif') }}
                    </span>
                </div>
                <p class="text-xs md:text-sm text-gray-500 mt-1">
                    Daftar unit fisik berstatus SN <strong>Available</strong> (1 baris = transaksi <code>COMPLETED</code> terbaru). Lihat, edit satuan, atau export &amp; import perbaikan kolom <code>minus_desc</code>.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel"
                class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-2xs cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span wire:loading.remove wire:target="exportExcel">Export Excel</span>
                <span wire:loading wire:target="exportExcel">Menyiapkan...</span>
            </button>

            <button type="button" wire:click="openImportModal"
                class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-2xs cursor-pointer inline-flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                <span>Import Excel</span>
            </button>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 md:gap-4">
        <button type="button" wire:click="setMinusStatusFilter('')"
            class="text-left p-4 md:p-5 rounded-2xl border transition cursor-pointer {{ $filterMinusStatus === '' ? 'bg-indigo-50 border-indigo-300 ring-2 ring-indigo-500/20' : 'bg-white border-gray-100 hover:border-indigo-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Total Unit SN Available</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['total_available']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Transaksi COMPLETED terbaru per IMEI</p>
        </button>

        <button type="button" wire:click="setMinusStatusFilter('edited')"
            class="text-left p-4 md:p-5 rounded-2xl border transition cursor-pointer {{ $filterMinusStatus === 'edited' ? 'bg-emerald-50 border-emerald-300 ring-2 ring-emerald-500/20' : 'bg-white border-gray-100 hover:border-emerald-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Pernah Dikoreksi</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['edited_count']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Memiliki riwayat audit perubahan</p>
        </button>

        <button type="button" wire:click="setMinusStatusFilter('empty')"
            class="text-left p-4 md:p-5 rounded-2xl border transition cursor-pointer {{ $filterMinusStatus === 'empty' ? 'bg-amber-50 border-amber-300 ring-2 ring-amber-500/20' : 'bg-white border-gray-100 hover:border-amber-200' }}">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Catatan Minus Kosong</p>
            <p class="text-2xl font-black text-gray-900 mt-1 tabular-nums">{{ number_format($stats['empty_count']) }}</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Kolom minus_desc belum terisi</p>
        </button>
    </div>

    {{-- Filters --}}
    <div class="bg-white rounded-3xl p-4 md:p-5 shadow-xs border border-gray-100 space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
            {{-- Search --}}
            <div class="lg:col-span-4">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Cari Unit / Catatan Minus</label>
                <div class="relative">
                    <input type="text" wire:model.live.debounce.300ms="search"
                        placeholder="IMEI, #SPL-ID, SKU, model, teks minus..."
                        class="w-full pl-9 pr-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition">
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
            </div>

            {{-- Start Date --}}
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Dari Tanggal</label>
                <input type="date" wire:model.live="filterStartDate"
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition">
            </div>

            {{-- End Date --}}
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Sampai Tanggal</label>
                <input type="date" wire:model.live="filterEndDate"
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition">
            </div>

            {{-- Business Unit --}}
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Business Unit</label>
                @if ($isSuperadmin)
                    <select wire:model.live="filterBuId"
                        class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-bold text-gray-900 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition">
                        <option value="">Semua BU</option>
                        @foreach ($businessUnits as $bu)
                            <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                        @endforeach
                    </select>
                @else
                    <div class="w-full px-3 py-2.5 bg-indigo-50 border border-indigo-200 rounded-xl text-xs font-bold text-indigo-800 truncate">
                        {{ $activeBuModel?->name ?? 'BU Aktif' }}
                    </div>
                @endif
            </div>

            {{-- Warehouse --}}
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1">Gudang / Toko</label>
                <select wire:model.live="filterWarehouseId"
                    class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-xs font-medium text-gray-900 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition">
                    <option value="">Semua Gudang</option>
                    @foreach ($warehouses as $wh)
                        <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-2">
                <label class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Status Catatan:</label>
                <select wire:model.live="filterMinusStatus"
                    class="px-3 py-1.5 bg-gray-50 border border-gray-200 rounded-lg text-xs font-bold text-gray-800 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none">
                    <option value="">Semua Status</option>
                    <option value="filled">Terisi</option>
                    <option value="empty">Kosong</option>
                    <option value="edited">Pernah Dikoreksi</option>
                </select>
            </div>

            <button type="button" wire:click="resetFilters"
                class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold transition cursor-pointer">
                Reset Filter
            </button>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-3xl shadow-xs border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3.5 text-left font-bold text-gray-600 uppercase tracking-wider whitespace-nowrap">Transaksi / Tgl</th>
                        <th class="px-4 py-3.5 text-left font-bold text-gray-600 uppercase tracking-wider whitespace-nowrap">IMEI / SKU</th>
                        <th class="px-4 py-3.5 text-left font-bold text-gray-600 uppercase tracking-wider">Merek &amp; Model</th>
                        <th class="px-4 py-3.5 text-right font-bold text-gray-600 uppercase tracking-wider whitespace-nowrap">Harga Beli</th>
                        <th class="px-4 py-3.5 text-left font-bold text-gray-600 uppercase tracking-wider min-w-[260px]">Catatan Minus (minus_desc)</th>
                        <th class="px-4 py-3.5 text-center font-bold text-gray-600 uppercase tracking-wider whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($units as $unit)
                        <tr class="hover:bg-indigo-50/30 transition-colors">
                            <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                <div class="font-mono font-bold text-indigo-700">#SPL-{{ $unit->id }}</div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    {{ $unit->created_at ? $unit->created_at->format('d/m/Y') : '-' }}
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top whitespace-nowrap">
                                <div class="font-mono font-bold text-gray-900">{{ $unit->imei }}</div>
                                <div class="text-[10px] font-mono text-gray-500 mt-0.5">
                                    SKU: {{ $unit->sn_item_no ?: ($unit->productAccurate?->item_no ?? '-') }}
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top">
                                <div class="font-bold text-gray-900">{{ $unit->phone_model ?: ($unit->productAccurate?->name ?? '-') }}</div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-bold">
                                        {{ $unit->phone_brand ?: '-' }}
                                    </span>
                                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">
                                        {{ $unit->businessUnit?->code ? strtoupper($unit->businessUnit->code) : ($unit->businessUnit?->name ?? '-') }}
                                    </span>
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-semibold">
                                        {{ $unit->sn_warehouse_name ?? 'Tanpa Gudang' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top text-right whitespace-nowrap">
                                <span class="font-bold text-gray-900 tabular-nums">
                                    Rp {{ number_format((float) ($unit->appraised_value ?? 0), 0, ',', '.') }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 align-top">
                                @if (filled(trim((string) $unit->minus_desc)))
                                    <div class="text-gray-800 whitespace-pre-line line-clamp-4 leading-relaxed">{{ $unit->minus_desc }}</div>
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold italic">
                                        Kosong
                                    </span>
                                @endif

                                @if (($unit->minus_desc_logs_count ?? 0) > 0)
                                    <div class="mt-1.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                            ✓ {{ $unit->minus_desc_logs_count }}× dikoreksi
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 align-top text-center whitespace-nowrap">
                                <button type="button" wire:click="openEditModal({{ $unit->id }})"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-lg text-[11px] font-bold transition cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                    </svg>
                                    Edit / Riwayat
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <p class="text-sm font-bold text-gray-500">Tidak ada unit SN Available yang sesuai filter.</p>
                                <p class="text-xs text-gray-400 mt-1">Coba ubah rentang tanggal, pencarian, atau reset filter.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($units->hasPages())
            <div class="px-4 py-3 border-t border-gray-100 bg-gray-50/50">
                {{ $units->links() }}
            </div>
        @endif
    </div>

    {{-- MODAL EDIT CATATAN MINUS & RIWAYAT --}}
    @if ($showEditModal && $this->editingUnit)
        @php $editing = $this->editingUnit; @endphp
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-neutral-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden border border-neutral-100 max-h-[90vh] flex flex-col"
                @click.outside="$wire.closeEditModal()">
                {{-- Header --}}
                <div class="p-5 bg-gradient-to-r from-indigo-50 to-blue-50 border-b border-indigo-100/60 flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-base font-bold text-neutral-900">Edit Catatan Minus (minus_desc)</h3>
                        <p class="text-xs text-neutral-500 font-medium mt-0.5">
                            Transaksi <span class="font-mono font-bold text-indigo-700">#SPL-{{ $editing->id }}</span>
                            &bull; IMEI <span class="font-mono font-bold text-neutral-800">{{ $editing->imei }}</span>
                        </p>
                    </div>
                    <button wire:click="closeEditModal" type="button" class="text-neutral-400 hover:text-neutral-600 transition p-1 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-6 space-y-4 overflow-y-auto">
                    <div class="bg-neutral-50 rounded-xl p-3.5 border border-neutral-200/70 text-xs grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <span class="text-neutral-400 block font-medium">Merek / Model:</span>
                            <span class="font-bold text-neutral-800">{{ $editing->phone_brand }} {{ $editing->phone_model }}</span>
                        </div>
                        <div>
                            <span class="text-neutral-400 block font-medium">Business Unit / Gudang:</span>
                            <span class="font-bold text-neutral-800">
                                {{ $editing->businessUnit?->name ?? '-' }} &bull; {{ $editing->inventoryStatus?->warehouse?->name ?? 'Tanpa Gudang' }}
                            </span>
                        </div>
                        <div>
                            <span class="text-neutral-400 block font-medium">Tanggal Pembelian:</span>
                            <span class="font-bold text-neutral-800">{{ $editing->created_at ? $editing->created_at->format('d/m/Y H:i') : '-' }}</span>
                        </div>
                        <div>
                            <span class="text-neutral-400 block font-medium">Harga Beli:</span>
                            <span class="font-bold text-emerald-700">Rp {{ number_format((float) ($editing->appraised_value ?? 0), 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                            Catatan Minus (minus_desc)
                        </label>
                        <textarea wire:model="editMinusDesc" rows="5"
                            class="w-full px-3.5 py-2.5 border border-neutral-200 rounded-xl text-xs font-medium text-neutral-900 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition"
                            placeholder="Kosongkan jika ingin menghapus catatan minus..."></textarea>
                        @error('editMinusDesc')
                            <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                        @enderror
                        <p class="text-[11px] text-neutral-400 mt-1">
                            Tips: biarkan kosong lalu simpan jika ingin mengosongkan nilai <code>minus_desc</code> menjadi <code>NULL</code>.
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                            Catatan Alasan Perubahan (Opsional)
                        </label>
                        <input type="text" wire:model="editNotes"
                            class="w-full px-3.5 py-2 border border-neutral-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition"
                            placeholder="Contoh: Rapikan format BH dan hapus typo">
                        @error('editNotes')
                            <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                    {{-- Audit Trail --}}
                    @if ($editing->relationLoaded('minusDescLogs') && $editing->minusDescLogs->count() > 0)
                        <div class="border-t border-neutral-200/80 pt-4">
                            <h4 class="text-xs font-bold text-neutral-800 uppercase tracking-wider mb-2.5">
                                Riwayat Perubahan ({{ $editing->minusDescLogs->count() }})
                            </h4>
                            <div class="space-y-2.5 max-h-56 overflow-y-auto pr-1">
                                @foreach ($editing->minusDescLogs as $log)
                                    <div class="p-3 bg-neutral-50 rounded-xl border border-neutral-200/70 text-xs space-y-1.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5">
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $log->source === 'IMPORT' ? 'bg-blue-100 text-blue-700' : 'bg-indigo-100 text-indigo-700' }}">
                                                    {{ $log->source }}
                                                </span>
                                                <span class="font-mono text-[10px] text-neutral-500">{{ $log->created_at->format('d/m/Y H:i') }}</span>
                                            </div>
                                            <span class="text-[10px] text-neutral-500">
                                                oleh <strong class="text-neutral-800">{{ $log->changedBy?->name ?? 'Sistem' }}</strong>
                                            </span>
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <div class="bg-rose-50/70 border border-rose-100 rounded-lg p-2">
                                                <span class="text-[9px] font-bold uppercase text-rose-600 block mb-0.5">Sebelumnya</span>
                                                <div class="text-[11px] text-neutral-700 whitespace-pre-line">{{ $log->previous_minus_desc ?? '(kosong)' }}</div>
                                            </div>
                                            <div class="bg-emerald-50/70 border border-emerald-100 rounded-lg p-2">
                                                <span class="text-[9px] font-bold uppercase text-emerald-600 block mb-0.5">Sesudahnya</span>
                                                <div class="text-[11px] text-neutral-800 font-medium whitespace-pre-line">{{ $log->new_minus_desc ?? '(kosong)' }}</div>
                                            </div>
                                        </div>

                                        @if ($log->notes)
                                            <div class="text-[11px] text-neutral-600 italic">
                                                Catatan: "{{ $log->notes }}"
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="p-4 bg-neutral-50 border-t border-neutral-100 flex items-center justify-end gap-2.5 shrink-0">
                    <button wire:click="closeEditModal" type="button"
                        class="px-4 py-2 text-xs font-bold text-neutral-600 bg-white border border-neutral-200 rounded-xl hover:bg-neutral-100 transition cursor-pointer">
                        Batal
                    </button>
                    <button wire:click="saveMinusDesc" wire:loading.attr="disabled" wire:target="saveMinusDesc" type="button"
                        class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-md shadow-indigo-600/20 transition inline-flex items-center gap-1.5 disabled:opacity-50 cursor-pointer">
                        <span wire:loading.remove wire:target="saveMinusDesc">Simpan Perubahan</span>
                        <span wire:loading wire:target="saveMinusDesc">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL IMPORT EXCEL --}}
    @if ($showImportModal)
        <div class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-neutral-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden border border-neutral-100 max-h-[90vh] flex flex-col"
                @click.outside="$wire.closeImportModal()">
                {{-- Header --}}
                <div class="p-5 bg-gradient-to-r from-indigo-50 to-emerald-50 border-b border-indigo-100/60 flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-base font-bold text-neutral-900">Import Perbaikan Catatan Minus (Excel)</h3>
                        <p class="text-xs text-neutral-500 mt-0.5">
                            Cakupan: <strong>{{ $isSuperadmin ? 'Semua Business Unit (Superadmin)' : ($activeBuModel?->name ?? 'BU Aktif') }}</strong>
                        </p>
                    </div>
                    <button wire:click="closeImportModal" type="button" class="text-neutral-400 hover:text-neutral-600 transition p-1 cursor-pointer">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-6 space-y-4 overflow-y-auto text-xs">
                    <div class="bg-blue-50/70 border border-blue-200 rounded-xl p-3.5 text-blue-900 space-y-1.5">
                        <p class="font-bold">Panduan Import:</p>
                        <ul class="list-disc list-inside space-y-1 text-[11px] leading-relaxed">
                            <li>Klik <strong>Export Excel</strong> terlebih dahulu agar header &amp; <code>SellPhone ID</code> sesuai.</li>
                            <li>Edit langsung pada kolom <strong>Minus Desc</strong> (kolom K).</li>
                            <li>Kunci pencocokan utama memakai <code>SellPhone ID</code> (fallback ke <code>IMEI / SN</code> bila kosong).</li>
                            <li>Baris dengan kolom <strong>Minus Desc</strong> <em>kosong</em> akan <strong>dilewati</strong> (tidak menimpa data lama).</li>
                            <li>Untuk mengosongkan catatan ke <code>NULL</code>, ketik <code>CLEAR</code> / <code>HAPUS</code> / <code>KOSONG</code>.</li>
                            <li>Setiap perubahan otomatis dicatat ke riwayat audit (<code>source: IMPORT</code>).</li>
                        </ul>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                            File Excel / CSV <span class="text-red-500">*</span>
                        </label>
                        <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                            class="w-full px-3 py-2 border border-neutral-200 rounded-xl bg-neutral-50 text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:text-white file:font-bold file:text-xs hover:file:bg-indigo-700 cursor-pointer">
                        @error('importFile')
                            <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                        @enderror
                        <div wire:loading wire:target="importFile" class="text-[11px] text-indigo-600 font-semibold mt-1">
                            Mengunggah file...
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                            Catatan Batch Import (Opsional)
                        </label>
                        <input type="text" wire:model="importNotes"
                            class="w-full px-3.5 py-2 border border-neutral-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition"
                            placeholder="Contoh: Rapikan minus stok GSK bulan Desember">
                        @error('importNotes')
                            <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                        @enderror
                    </div>

                    @if ($importSummary !== null)
                        <div class="border-t border-neutral-200 pt-4 space-y-3">
                            <p class="font-bold text-neutral-800 uppercase tracking-wider text-[11px]">Ringkasan Hasil Import</p>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
                                <div class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200">
                                    <div class="text-lg font-black text-emerald-700">{{ $importSummary['updated'] }}</div>
                                    <div class="text-[10px] font-bold text-emerald-700">Diperbarui</div>
                                </div>
                                <div class="p-2.5 rounded-xl bg-gray-50 border border-gray-200">
                                    <div class="text-lg font-black text-gray-700">{{ $importSummary['unchanged'] }}</div>
                                    <div class="text-[10px] font-bold text-gray-600">Sama</div>
                                </div>
                                <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200">
                                    <div class="text-lg font-black text-amber-700">{{ $importSummary['skipped'] }}</div>
                                    <div class="text-[10px] font-bold text-amber-700">Dilewati</div>
                                </div>
                                <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200">
                                    <div class="text-lg font-black text-rose-700">{{ $importSummary['errors'] }}</div>
                                    <div class="text-[10px] font-bold text-rose-700">Gagal</div>
                                </div>
                            </div>

                            @if (!empty($importSummary['messages']))
                                <div class="max-h-40 overflow-y-auto bg-rose-50/60 border border-rose-200 rounded-xl p-3 space-y-1">
                                    @foreach ($importSummary['messages'] as $msg)
                                        <p class="text-[11px] text-rose-700 font-medium">&bull; {{ $msg }}</p>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="p-4 bg-neutral-50 border-t border-neutral-100 flex items-center justify-end gap-2.5 shrink-0">
                    <button wire:click="closeImportModal" type="button"
                        class="px-4 py-2 text-xs font-bold text-neutral-600 bg-white border border-neutral-200 rounded-xl hover:bg-neutral-100 transition cursor-pointer">
                        Tutup
                    </button>
                    <button wire:click="importExcel" wire:loading.attr="disabled" wire:target="importExcel,importFile" type="button"
                        class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-md shadow-indigo-600/20 transition inline-flex items-center gap-1.5 disabled:opacity-50 cursor-pointer">
                        <span wire:loading.remove wire:target="importExcel">Proses Import</span>
                        <span wire:loading wire:target="importExcel">Memproses...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
