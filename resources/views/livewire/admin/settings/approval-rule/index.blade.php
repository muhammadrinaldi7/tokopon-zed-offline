<div class="{{ request()->routeIs('admin.*') ? 'space-y-5' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5' }}">
    {{-- Header Card --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap mb-1">
                <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]">
                    Multi-Unit &amp; Multi-Level
                </span>
                <span class="text-xs font-medium text-slate-400">
                    Hierarki: Unit Usaha Spesifik → Global Default
                </span>
            </div>
            <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Aturan Persetujuan Transaksi</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Buat, ubah, duplikat, dan atur jenjang approval beserta batasan nominal maupun cabang tanpa perlu mengedit database manual.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if (Route::has('admin.approvals.index'))
                <a href="{{ request()->routeIs('zoffline.*') ? route('zoffline.approvals.index') : route('admin.approvals.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors">
                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Lihat Antrean Approval</span>
                </a>
            @endif

            <button type="button" wire:click="openCreateModal"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white text-xs font-bold shadow-xs shadow-[#1c69d4]/20 transition-colors cursor-pointer">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Buat Aturan Baru</span>
            </button>
        </div>
    </div>

    {{-- 3 KPI Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Kelompok Aturan Aktif</p>
                <p class="text-2xl font-black text-slate-900 mt-1">{{ $stats['totalGroups'] }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] border border-[#BFDBFE] text-[#1c69d4] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Jenjang Level</p>
                <p class="text-2xl font-black text-slate-900 mt-1">{{ $stats['totalLevels'] }}</p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10" />
                </svg>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs flex items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Modul Terkonfigurasi</p>
                <p class="text-2xl font-black text-slate-900 mt-1">
                    {{ $stats['configuredModulesCount'] }}
                    <span class="text-sm font-semibold text-slate-400">/ {{ $stats['totalKnownModulesCount'] }}</span>
                </p>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-50 border border-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
            </div>
        </div>
    </div>

    {{-- Quick Strip: Modul Belum Punya Aturan --}}
    @if (count($unconfiguredModules) > 0)
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-4 space-y-2.5">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    Modul Belum Dikonfigurasi ({{ count($unconfiguredModules) }})
                </span>
                <span class="text-[11px] text-slate-400">Klik modul di bawah untuk langsung membuat aturan pertamanya</span>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($unconfiguredModules as $modCode => $modLabel)
                    <button type="button" wire:click="openCreateModal('{{ $modCode }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-[#EFF6FF] border border-slate-200 hover:border-[#BFDBFE] text-[11px] font-semibold text-slate-600 hover:text-[#1c69d4] transition-colors cursor-pointer">
                        <span class="text-[#1c69d4] font-bold">+</span>
                        <span>{{ $modLabel }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Filter Bar & Master Table --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="p-4 border-b border-slate-100 flex flex-col md:flex-row md:items-center gap-3">
            <div class="relative flex-1">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                </svg>
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama modul, kode modul, unit usaha, atau role penyetuju..."
                    class="w-full pl-9 pr-4 py-2 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-[#1c69d4]/15 transition-all" />
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <select wire:model.live="filterScope"
                    class="px-3 py-2 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-semibold text-slate-700 outline-none cursor-pointer">
                    <option value="all">Semua Cakupan</option>
                    <option value="global">Global Default (Semua Unit)</option>
                    @foreach ($businessUnits as $bu)
                        <option value="bu:{{ $bu->id }}">Unit: {{ $bu->name }}</option>
                    @endforeach
                </select>

                @if ($search !== '' || $filterScope !== 'all')
                    <button type="button" wire:click="$set('search', ''); $set('filterScope', 'all')"
                        class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-500 hover:text-slate-800 hover:bg-slate-50 cursor-pointer">
                        Reset
                    </button>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200/70">
                        <th class="px-5 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500">Modul</th>
                        <th class="px-5 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500">Cakupan Unit</th>
                        <th class="px-5 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500">Alur Jenjang Approval</th>
                        <th class="px-5 py-3 text-[11px] font-bold uppercase tracking-wider text-slate-500 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($ruleGroups as $group)
                        <tr class="hover:bg-slate-50/70 transition-colors align-top">
                            <td class="px-5 py-4 min-w-[220px]">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-sm font-bold text-slate-900">{{ $group['module_label'] }}</span>
                                    @if ($group['is_custom'])
                                        <span class="px-1.5 py-0.2 rounded bg-purple-50 text-purple-700 border border-purple-200/80 text-[9.5px] font-bold uppercase">
                                            Kustom
                                        </span>
                                    @endif
                                </div>
                                <span class="inline-block mt-1 px-2 py-0.5 rounded bg-slate-100 text-slate-500 font-mono text-[10.5px]">
                                    {{ $group['module'] }}
                                </span>
                            </td>

                            <td class="px-5 py-4 whitespace-nowrap">
                                @if ($group['business_unit_id'] === null)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200/80">
                                        Global Default
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]">
                                        {{ $group['business_unit_name'] ?? ('Unit #' . $group['business_unit_id']) }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 min-w-[320px]">
                                <div class="flex flex-wrap items-center gap-2">
                                    @foreach ($group['levels'] as $lv)
                                        @php
                                            $min = $lv['min_amount'];
                                            $max = $lv['max_amount'];
                                            if ($min <= 0 && $max === null) {
                                                $rangeLabel = 'Semua Nominal';
                                            } elseif ($max === null) {
                                                $rangeLabel = '≥ Rp ' . number_format($min, 0, ',', '.');
                                            } else {
                                                $rangeLabel = 'Rp ' . number_format($min, 0, ',', '.') . ' – ' . number_format($max, 0, ',', '.');
                                            }
                                        @endphp
                                        <div class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200/80">
                                            <span class="w-5 h-5 rounded-full bg-[#1c69d4] text-white text-[10px] font-extrabold flex items-center justify-center shrink-0">
                                                {{ $lv['level'] }}
                                            </span>
                                            <div class="leading-tight">
                                                <div class="text-[11px] font-extrabold text-slate-800 uppercase">
                                                    {{ $lv['role_name'] }}
                                                </div>
                                                <div class="text-[10px] text-slate-500">
                                                    {{ $rangeLabel }}
                                                    @if ($lv['branch_name'])
                                                        <span class="text-[#1c69d4] font-semibold">• {{ $lv['branch_name'] }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        @if (!$loop->last)
                                            <svg class="w-3.5 h-3.5 text-slate-300 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                            </svg>
                                        @endif
                                    @endforeach
                                </div>
                            </td>

                            <td class="px-5 py-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                        wire:click="editRuleGroup('{{ $group['module'] }}', {{ $group['business_unit_id'] ?? 'null' }})"
                                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-[#EFF6FF] hover:border-[#BFDBFE] text-xs font-semibold text-slate-700 hover:text-[#1c69d4] transition-colors cursor-pointer">
                                        Edit
                                    </button>
                                    <button type="button"
                                        wire:click="duplicateRuleGroup('{{ $group['module'] }}', {{ $group['business_unit_id'] ?? 'null' }})"
                                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 transition-colors cursor-pointer"
                                        title="Salin aturan ke unit atau modul lain">
                                        Duplikat
                                    </button>
                                    <button type="button"
                                        wire:click="deleteRuleGroup('{{ $group['module'] }}', {{ $group['business_unit_id'] ?? 'null' }})"
                                        wire:confirm="Hapus seluruh jenjang aturan untuk modul {{ $group['module_label'] }} ({{ $group['business_unit_name'] ?? 'Global Default' }})?"
                                        class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 hover:border-rose-200 text-slate-400 hover:text-rose-600 transition-colors cursor-pointer"
                                        title="Hapus kelompok aturan">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-14 text-center">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                </div>
                                <p class="text-sm font-bold text-slate-700">Belum ada aturan persetujuan yang cocok</p>
                                <p class="text-xs text-slate-400 mt-1">Klik tombol di bawah untuk membuat aturan baru secara langsung.</p>
                                <button type="button" wire:click="openCreateModal"
                                    class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white text-xs font-bold cursor-pointer">
                                    + Buat Aturan Baru
                                </button>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Buat / Edit / Duplikat Aturan Persetujuan --}}
    @if ($isModalOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto">
            <div wire:click="closeModal" class="fixed inset-0 bg-slate-900/45 backdrop-blur-[2px]"></div>

            <div class="relative w-full max-w-3xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh] z-10">
                {{-- Modal Header --}}
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/70 flex items-center justify-between gap-3 shrink-0">
                    <div>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900">
                            @if ($isEditingExisting)
                                Edit Aturan Persetujuan
                            @elseif ($isDuplicating)
                                Duplikat Aturan Persetujuan
                            @else
                                Buat Aturan Persetujuan Baru
                            @endif
                        </h3>
                        <p class="text-[11.5px] text-slate-500 mt-0.5">
                            Seluruh jenjang level akan disimpan secara atomik menggantikan konfigurasi lama untuk modul &amp; unit yang dipilih.
                        </p>
                    </div>
                    <button type="button" wire:click="closeModal"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Modal Body --}}
                <div class="p-6 overflow-y-auto flex-1 space-y-5">
                    {{-- Target Modul & Cakupan Unit --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                    Modul Transaksi <span class="text-rose-500">*</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-[#1c69d4] cursor-pointer">
                                    <input type="checkbox" wire:model.live="useCustomModule"
                                        class="rounded border-slate-300 text-[#1c69d4] focus:ring-[#1c69d4]" />
                                    <span>Kode Kustom</span>
                                </label>
                            </div>

                            @if ($useCustomModule)
                                <input type="text" wire:model.live.debounce.300ms="customModuleCode"
                                    placeholder="Contoh: CUSTOM_DISCOUNT_APPROVAL"
                                    class="w-full px-3.5 py-2.5 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-mono font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#1c69d4]/15" />
                                @error('customModuleCode')
                                    <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                                @enderror
                            @else
                                <select wire:model.live="formModule"
                                    class="w-full px-3.5 py-2.5 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#1c69d4]/15 cursor-pointer">
                                    @foreach ($moduleOptions as $mKey => $mLabel)
                                        <option value="{{ $mKey }}">{{ $mLabel }} ({{ $mKey }})</option>
                                    @endforeach
                                </select>
                                @error('formModule')
                                    <p class="text-[11px] font-semibold text-rose-600">{{ $message }}</p>
                                @enderror
                            @endif
                        </div>

                        <div class="space-y-1.5">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                Cakupan Unit Usaha
                            </label>
                            <select wire:model.live="formBusinessUnitId"
                                class="w-full px-3.5 py-2.5 bg-slate-50 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#1c69d4]/15 cursor-pointer">
                                <option value="">Global Default (Semua Unit Usaha)</option>
                                @foreach ($businessUnits as $bu)
                                    <option value="{{ $bu->id }}">Khusus Unit: {{ $bu->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Contextual Info / Copy from Global --}}
                    @if ($existingScopeDetected && !$isEditingExisting)
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2">
                            <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                            </svg>
                            <span>
                                Kombinasi <strong>modul &amp; unit usaha</strong> ini sudah memiliki aturan tersimpan. Menyimpan akan mengganti seluruh jenjang level yang lama.
                            </span>
                        </div>
                    @endif

                    @if ($canCopyGlobal)
                        <div class="p-3 rounded-xl bg-[#EFF6FF] border border-[#BFDBFE] text-xs text-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <span>Modul ini sudah memiliki aturan <strong>Global Default</strong>.</span>
                            <button type="button" wire:click="copyFromGlobal"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-[#BFDBFE] text-[#1c69d4] hover:bg-[#1c69d4] hover:text-white text-[11px] font-bold transition-colors cursor-pointer shrink-0">
                                Salin Level dari Global Default
                            </button>
                        </div>
                    @endif

                    {{-- Builder Jenjang Level --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700">
                                    Jenjang Level Approval ({{ count($formRules) }})
                                </h4>
                                <p class="text-[11px] text-slate-400">
                                    Pengajuan ditinjau berurutan dari Level 1 hingga level terakhir yang memenuhi batas nominal.
                                </p>
                            </div>
                            <button type="button" wire:click="addFormLevel"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-[#EFF6FF] hover:bg-[#DBEAFE] border border-[#BFDBFE] text-[#1c69d4] text-xs font-bold transition-colors cursor-pointer shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                                </svg>
                                <span>Tambah Level</span>
                            </button>
                        </div>

                        @error('formRules')
                            <p class="text-xs font-semibold text-rose-600">{{ $message }}</p>
                        @enderror

                        <div class="space-y-3">
                            @forelse ($formRules as $index => $row)
                                <div wire:key="approval-rule-row-{{ $index }}"
                                    class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span class="w-7 h-7 rounded-full bg-[#1c69d4] text-white text-xs font-extrabold flex items-center justify-center shrink-0">
                                                {{ $index + 1 }}
                                            </span>
                                            <span class="text-xs font-bold text-slate-800">Level {{ $index + 1 }}</span>
                                        </div>

                                        <div class="flex items-center gap-1">
                                            <button type="button" wire:click="moveLevelUp({{ $index }})"
                                                @disabled($index === 0)
                                                class="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-500 hover:text-[#1c69d4] hover:border-[#BFDBFE] disabled:opacity-35 cursor-pointer"
                                                title="Naikkan urutan">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" />
                                                </svg>
                                            </button>
                                            <button type="button" wire:click="moveLevelDown({{ $index }})"
                                                @disabled($index === count($formRules) - 1)
                                                class="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-500 hover:text-[#1c69d4] hover:border-[#BFDBFE] disabled:opacity-35 cursor-pointer"
                                                title="Turunkan urutan">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                                </svg>
                                            </button>
                                            <button type="button" wire:click="removeFormLevel({{ $index }})"
                                                class="p-1.5 rounded-lg border border-slate-200 bg-white text-slate-400 hover:text-rose-600 hover:bg-rose-50 hover:border-rose-200 cursor-pointer"
                                                title="Hapus level">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                        <div>
                                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                Role Penyetuju <span class="text-rose-500">*</span>
                                            </label>
                                            <select wire:model="formRules.{{ $index }}.role_id"
                                                class="w-full px-3 py-2 bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-semibold text-slate-800 outline-none cursor-pointer">
                                                <option value="">-- Pilih Role --</option>
                                                @foreach ($roles as $role)
                                                    <option value="{{ $role->id }}">{{ strtoupper($role->name) }}</option>
                                                @endforeach
                                            </select>
                                            @error('formRules.' . $index . '.role_id')
                                                <p class="text-[10.5px] font-semibold text-rose-600 mt-0.5">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                Cabang (Opsional)
                                            </label>
                                            <select wire:model="formRules.{{ $index }}.branch_id"
                                                class="w-full px-3 py-2 bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-medium text-slate-700 outline-none cursor-pointer">
                                                <option value="">Semua Cabang</option>
                                                @foreach ($availableBranches as $br)
                                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('formRules.' . $index . '.branch_id')
                                                <p class="text-[10.5px] font-semibold text-rose-600 mt-0.5">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                Min. Nominal (Rp)
                                            </label>
                                            <input type="number" min="0" step="1000" wire:model="formRules.{{ $index }}.min_amount"
                                                placeholder="0"
                                                class="w-full px-3 py-2 bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-mono font-semibold text-slate-800 outline-none" />
                                            @error('formRules.' . $index . '.min_amount')
                                                <p class="text-[10.5px] font-semibold text-rose-600 mt-0.5">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                Maks. Nominal (Rp)
                                            </label>
                                            <input type="number" min="0" step="1000" wire:model="formRules.{{ $index }}.max_amount"
                                                placeholder="Tanpa batas"
                                                class="w-full px-3 py-2 bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs font-mono font-semibold text-slate-800 outline-none" />
                                            @error('formRules.' . $index . '.max_amount')
                                                <p class="text-[10.5px] font-semibold text-rose-600 mt-0.5">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="p-6 rounded-2xl border border-dashed border-slate-300 text-center text-xs text-slate-400">
                                    Belum ada level. Klik <strong>+ Tambah Level</strong> untuk menambahkan role penyetuju.
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="px-6 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2 shrink-0">
                    <button type="button" wire:click="closeModal"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-600 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" wire:click="saveRuleGroup" wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white text-xs font-bold shadow-xs shadow-[#1c69d4]/20 disabled:opacity-60 cursor-pointer">
                        <span wire:loading.remove wire:target="saveRuleGroup">Simpan Aturan Persetujuan</span>
                        <span wire:loading wire:target="saveRuleGroup">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
