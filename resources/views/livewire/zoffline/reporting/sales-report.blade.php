<div class="p-6 bg-[#f7f7f7] min-h-screen">
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-1.5">
                <a href="{{ route($inAdminWorkspace ? 'admin.reporting.index' : 'zoffline.reporting') }}" wire:navigate class="hover:text-[#1c69d4] transition-colors inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Pusat Laporan
                </a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-700 font-bold">Laporan Penjualan</span>
            </div>
            <h1 class="text-2xl font-bold text-gray-800 tracking-tight">Laporan Penjualan</h1>
            <p class="text-sm text-gray-500 mt-1">Rekapitulasi transaksi dan performa penjualan per vendor untuk seluruh
                cabang</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route($inAdminWorkspace ? 'admin.reporting.account-manager' : 'reporting.account-manager') }}" wire:navigate
                class="inline-flex items-center gap-2 bg-white hover:bg-gray-50 text-indigo-700 border border-indigo-200 text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                <span>Account Marketing</span>
            </a>
            @can('laporan-penjualan-perproyek')
                <a href="{{ route($inAdminWorkspace ? 'admin.reporting.sales-project' : 'reporting.sales-project') }}" wire:navigate
                    class="inline-flex items-center gap-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-200 text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                    <span>Penjualan Proyek</span>
                </a>
            @endcan
            @can('sinkron-retur-accurate')
                <button wire:click="openSyncModal"
                    class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 active:scale-95 text-white text-xs font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Sinkronkan Retur Accurate</span>
                </button>
            @endcan
        </div>
    </div>

    <div class="flex flex-col items-start mb-6 gap-4">

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-7 gap-3 w-full">
            {{-- Separator CSV --}}
            <div
                class="bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center justify-between">
                <span class="text-xs text-gray-500 mr-2 font-medium">Separator:</span>
                <select wire:model="csvSeparator"
                    class="text-sm border-none bg-transparent focus:ring-0 text-gray-700 p-0 font-medium cursor-pointer w-full text-right truncate">
                    <option value=";">Semicolon (;)</option>
                    <option value=",">Comma (,)</option>
                </select>
            </div>

            {{-- Filter Unit Bisnis --}}
            <div class="bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center">
                <select wire:model.live="businessUnitFilter"
                    class="border-none text-sm font-bold text-gray-800 focus:ring-0 bg-transparent p-0 cursor-pointer w-full truncate">
                    <option value="all">Semua Bisnis Unit</option>
                    @foreach ($businessUnits as $bu)
                        <option value="{{ $bu->id }}">{{ $bu->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Cabang --}}
            <div class="bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center">
                <select wire:model.live="branchFilter"
                    class="border-none text-sm font-medium focus:ring-0 text-gray-700 bg-transparent p-0 cursor-pointer w-full truncate">
                    <option value="">Semua Cabang</option>
                    @foreach ($availableBranches as $branch)
                        <option value="{{ $branch }}">{{ $branch }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Filter Vendor (Searchable Dropdown) --}}
            <div x-data="{
                open: false,
                search: '',
                selected: @entangle('vendorFilter').live,
                vendors: {{ json_encode($availableVendors) }},
                get filteredVendors() {
                    if (!this.search) return this.vendors;
                    return this.vendors.filter(v => v.toLowerCase().includes(this.search.toLowerCase()));
                },
                get displayLabel() {
                    if (!this.selected) return 'Semua Vendor';
                    if (this.selected === 'unknown') return 'Tanpa Vendor / Unknown';
                    return this.selected;
                },
                selectVendor(val) {
                    this.selected = val;
                    this.open = false;
                    this.search = '';
                }
            }" @click.outside="open = false"
                class="relative bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center">
                <!-- Trigger Button -->
                <div @click="open = !open" class="w-full flex items-center justify-between cursor-pointer select-none">
                    <span class="text-sm font-medium text-gray-700 truncate" x-text="displayLabel">Semua Vendor</span>
                    <div class="flex items-center gap-1 shrink-0 ml-1">
                        <button type="button" x-show="selected" @click.stop="selectVendor('')"
                            class="text-gray-400 hover:text-gray-600 p-0.5" title="Reset filter vendor">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                        <svg class="w-4 h-4 text-gray-400 transition-transform duration-200"
                            :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7">
                            </path>
                        </svg>
                    </div>
                </div>

                <!-- Dropdown Search Panel -->
                <div x-show="open" x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="transform opacity-0 scale-95"
                    x-transition:enter-end="transform opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="transform opacity-100 scale-100"
                    x-transition:leave-end="transform opacity-0 scale-95"
                    class="absolute left-0 top-full mt-1.5 w-64 max-h-72 bg-white rounded-xl shadow-xl border border-gray-200 py-2 z-50 flex flex-col"
                    style="display: none;">

                    <!-- Search Input -->
                    <div class="px-2 pb-2 border-b border-gray-100">
                        <div class="relative">
                            <input x-model="search" x-ref="vendorSearchInput" @keydown.escape="open = false"
                                type="text" placeholder="Ketik cari vendor..."
                                class="w-full pl-8 pr-3 py-1.5 text-xs bg-gray-50 border border-gray-200 rounded-lg focus:outline-none focus:ring-1 focus:ring-[#1c69d4] focus:border-[#1c69d4]"
                                x-init="$watch('open', value => { if (value) setTimeout(() => $refs.vendorSearchInput.focus(), 50) })">
                            <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-2" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                    </div>

                    <!-- Vendor List -->
                    <div class="overflow-y-auto flex-1 max-h-56 divide-y divide-gray-50 text-xs">
                        <div @click="selectVendor('')"
                            class="px-3 py-2 cursor-pointer hover:bg-blue-50 hover:text-[#1c69d4] flex items-center justify-between transition-colors"
                            :class="{ 'font-bold text-[#1c69d4] bg-blue-50/60': !selected }">
                            <span>Semua Vendor</span>
                            <span x-show="!selected" class="text-[#1c69d4] font-bold">✓</span>
                        </div>

                        <div @click="selectVendor('unknown')"
                            class="px-3 py-2 cursor-pointer hover:bg-blue-50 hover:text-[#1c69d4] flex items-center justify-between transition-colors"
                            :class="{ 'font-bold text-[#1c69d4] bg-blue-50/60': selected === 'unknown' }">
                            <span>Tanpa Vendor / Unknown</span>
                            <span x-show="selected === 'unknown'" class="text-[#1c69d4] font-bold">✓</span>
                        </div>

                        <template x-for="v in filteredVendors" :key="v">
                            <div @click="selectVendor(v)"
                                class="px-3 py-2 cursor-pointer hover:bg-blue-50 hover:text-[#1c69d4] flex items-center justify-between transition-colors"
                                :class="{ 'font-bold text-[#1c69d4] bg-blue-50/60': selected === v }">
                                <span x-text="v" class="truncate pr-2"></span>
                                <span x-show="selected === v" class="text-[#1c69d4] font-bold">✓</span>
                            </div>
                        </template>

                        <div x-show="filteredVendors.length === 0 && search"
                            class="px-3 py-4 text-center text-gray-400 italic">
                            Vendor tidak ditemukan
                        </div>
                    </div>
                </div>
            </div>

            {{-- Filter Proyek (Multi Select) --}}
            <div x-data="{
                open: false,
                search: '',
                selected: @entangle('proyekFilter').live,
                projects: {{ json_encode($availableProjects) }},
                get filteredProjects() {
                    if (!this.search) return this.projects;
                    return this.projects.filter(p => p.toLowerCase().includes(this.search.toLowerCase()));
                },
                get displayLabel() {
                    if (!this.selected || this.selected.length === 0) return 'Semua Proyek';
                    if (this.selected.length === 1) return this.selected[0];
                    return this.selected.length + ' Proyek Terpilih';
                },
                clearSelection() {
                    this.selected = [];
                }
            }" @click.outside="open = false"
                class="relative bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center">
                <!-- Trigger Button -->
                <div @click="open = !open"
                    class="w-full flex items-center justify-between cursor-pointer select-none">
                    <span class="text-sm font-medium text-gray-700 truncate" x-text="displayLabel">Semua Proyek</span>
                    <div class="flex items-center gap-1 shrink-0 ml-1">
                        <button type="button" x-show="selected && selected.length > 0"
                            @click.stop="clearSelection()" class="text-gray-400 hover:text-gray-600 p-0.5"
                            title="Reset filter proyek">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                        <svg class="w-4 h-4 text-gray-400 transition-transform duration-200"
                            :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7">
                            </path>
                        </svg>
                    </div>
                </div>

                <!-- Dropdown Search Panel -->
                <div x-show="open" x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="transform opacity-0 scale-95"
                    x-transition:enter-end="transform opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="transform opacity-100 scale-100"
                    x-transition:leave-end="transform opacity-0 scale-95"
                    class="absolute left-0 top-full mt-1.5 w-64 max-h-72 bg-white rounded-xl shadow-xl border border-gray-200 py-2 z-50 flex flex-col"
                    style="display: none;">

                    <!-- Search Input -->
                    <div class="px-2 pb-2 border-b border-gray-100">
                        <div class="relative">
                            <input x-model="search" x-ref="projectSearchInput" @keydown.escape="open = false"
                                type="text" placeholder="Ketik cari proyek..."
                                class="w-full pl-8 pr-3 py-1.5 text-xs bg-gray-50 border border-gray-200 rounded-lg focus:outline-none focus:ring-1 focus:ring-[#1c69d4] focus:border-[#1c69d4]"
                                x-init="$watch('open', value => { if (value) setTimeout(() => $refs.projectSearchInput.focus(), 50) })">
                            <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-2" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>
                    </div>

                    <!-- Project List -->
                    <div class="overflow-y-auto flex-1 max-h-56 divide-y divide-gray-50 text-xs">
                        <template x-for="p in filteredProjects" :key="p">
                            <label
                                class="px-3 py-2 cursor-pointer hover:bg-blue-50 flex items-center gap-2 transition-colors">
                                <input type="checkbox" :value="p" x-model="selected"
                                    class="rounded text-[#1c69d4] focus:ring-[#1c69d4] w-3.5 h-3.5 border-gray-300">
                                <span x-text="p" class="truncate pr-2"
                                    :class="{
                                        'font-bold text-[#1c69d4]': selected && selected.includes(p),
                                        'text-gray-700': !(
                                            selected && selected.includes(p))
                                    }"></span>
                            </label>
                        </template>

                        <div x-show="filteredProjects.length === 0 && search"
                            class="px-3 py-4 text-center text-gray-400 italic">
                            Proyek tidak ditemukan
                        </div>
                    </div>
                </div>
            </div>

            {{-- Filter Rentang Tanggal (Default: Bulan Ini) --}}
            <div class="bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm col-span-1 flex items-center">
                <select wire:model.live="dateRange"
                    class="border-none text-sm font-bold text-blue-600 focus:ring-0 bg-transparent p-0 cursor-pointer w-full truncate">
                    <option value="today">Hari Ini</option>
                    <option value="yesterday">Kemarin</option>
                    <option value="this_week">Minggu Ini</option>
                    <option value="last_30_days">30 Hari Terakhir</option>
                    <option value="this_month">Bulan Ini</option>
                    <option value="last_month">Bulan Lalu</option>
                    <option value="this_year">Tahun Ini</option>
                    <option value="custom">Kustom</option>
                </select>
            </div>

            @if ($dateRange === 'custom')
                <div
                    class="md:col-span-2 lg:col-span-2 flex items-center justify-between gap-2 bg-white px-3 py-2 rounded-xl border border-gray-200 shadow-sm">
                    <input type="date" wire:model.live="startDate"
                        class="border-none bg-transparent p-0 text-sm focus:ring-0 text-gray-700 w-full text-center">
                    <span class="text-gray-400 text-sm font-bold">-</span>
                    <input type="date" wire:model.live="endDate"
                        class="border-none bg-transparent p-0 text-sm focus:ring-0 text-gray-700 w-full text-center">
                </div>
            @endif

            {{-- Export Buttons (CSV & Excel) --}}
            <div
                class="flex items-center gap-2 col-span-1 {{ $dateRange === 'custom' ? 'lg:col-span-6' : 'lg:col-span-2' }}">
                @if ($activeTab === 'transactions')
                    {{-- Tombol CSV Transaksi --}}
                    <button wire:click="exportCsvOpsi3" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-slate-700 hover:bg-slate-800 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportCsvOpsi3" class="w-4 h-4 shrink-0 text-slate-300"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportCsvOpsi3"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportCsvOpsi3">Export CSV</span>
                        <span wire:loading wire:target="exportCsvOpsi3">Memproses...</span>
                    </button>

                    {{-- Tombol Excel Transaksi --}}
                    <button wire:click="exportExcelOpsi3" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportExcelOpsi3"
                            class="w-4 h-4 shrink-0 text-emerald-200" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportExcelOpsi3"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportExcelOpsi3">Export Excel</span>
                        <span wire:loading wire:target="exportExcelOpsi3">Memproses...</span>
                    </button>
                @elseif ($activeTab === 'unit_details')
                    {{-- Tombol CSV Detail Per IMEI --}}
                    <button wire:click="exportUnitDetailCsv" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-slate-700 hover:bg-slate-800 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportUnitDetailCsv" class="w-4 h-4 shrink-0 text-slate-300"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportUnitDetailCsv"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportUnitDetailCsv">CSV Detail IMEI</span>
                        <span wire:loading wire:target="exportUnitDetailCsv">Memproses...</span>
                    </button>

                    {{-- Tombol Excel Detail Per IMEI --}}
                    <button wire:click="exportUnitDetailExcel" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportUnitDetailExcel"
                            class="w-4 h-4 shrink-0 text-emerald-200" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportUnitDetailExcel"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportUnitDetailExcel">Excel Detail IMEI</span>
                        <span wire:loading wire:target="exportUnitDetailExcel">Memproses...</span>
                    </button>
                @else
                    {{-- Tombol CSV Vendor --}}
                    <button wire:click="exportVendorCsv" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-slate-700 hover:bg-slate-800 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportVendorCsv" class="w-4 h-4 shrink-0 text-slate-300"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportVendorCsv"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportVendorCsv">CSV Vendor</span>
                        <span wire:loading wire:target="exportVendorCsv">Memproses...</span>
                    </button>

                    {{-- Tombol Excel Vendor --}}
                    <button wire:click="exportVendorExcel" wire:loading.attr="disabled"
                        class="flex-1 flex items-center justify-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-75 disabled:cursor-wait text-white text-xs font-bold py-2 px-3 rounded-xl shadow-sm transition-colors h-full min-h-10.5">
                        <svg wire:loading.remove wire:target="exportVendorExcel"
                            class="w-4 h-4 shrink-0 text-emerald-200" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                            </path>
                        </svg>
                        <svg wire:loading wire:target="exportVendorExcel"
                            class="animate-spin w-4 h-4 text-white shrink-0" xmlns="http://www.w3.org/2000/svg"
                            fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span wire:loading.remove wire:target="exportVendorExcel">Excel Vendor</span>
                        <span wire:loading wire:target="exportVendorExcel">Memproses...</span>
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="flex gap-2 mb-6 border-b border-gray-200 pb-px overflow-x-auto">
        <button wire:click="$set('activeTab', 'transactions')"
            class="px-4 py-2.5 text-sm font-bold border-b-2 transition-all duration-150 flex items-center gap-2 {{ $activeTab === 'transactions' ? 'border-[#1c69d4] text-[#1c69d4]' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2">
                </path>
            </svg>
            Semua Transaksi
        </button>
        <button wire:click="$set('activeTab', 'vendor')"
            class="px-4 py-2.5 text-sm font-bold border-b-2 transition-all duration-150 flex items-center gap-2 {{ $activeTab === 'vendor' ? 'border-[#1c69d4] text-[#1c69d4]' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4">
                </path>
            </svg>
            Penjualan Per Vendor (Semua Cabang)
        </button>
        <button wire:click="$set('activeTab', 'unit_details')"
            class="px-4 py-2.5 text-sm font-bold border-b-2 transition-all duration-150 flex items-center gap-2 whitespace-nowrap {{ $activeTab === 'unit_details' ? 'border-[#1c69d4] text-[#1c69d4]' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M4 6h1m4 0h1m4 0h1m4 0h1M4 10h16M4 14h16M4 18h1m4 0h1m4 0h1m4 0h1" />
            </svg>
            <span>Detail Per Unit (IMEI)</span>
            <span class="px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">1 Baris = 1 IMEI</span>
        </button>
    </div>

    {{-- Summary Cards --}}
    @if ($activeTab === 'transactions')
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Transaksi</p>
                <h3 class="text-xl font-black text-gray-800">{{ number_format($summary['count']) }} <span
                        class="text-sm font-medium text-gray-400">Nota</span></h3>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Gross</p>
                <h3 class="text-xl font-bold text-gray-700">Rp {{ number_format($summary['gross'], 0, ',', '.') }}
                </h3>
            </div>
            <div
                class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)] relative overflow-hidden">
                <div class="absolute -right-4 -top-4 w-16 h-16 bg-blue-50 rounded-full opacity-50"></div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Net Sales</p>
                <h3 class="text-xl font-black text-[#1c69d4]">Rp {{ number_format($summary['net'], 0, ',', '.') }}
                </h3>
            </div>
        </div>
    @elseif ($activeTab === 'unit_details')
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Unit Terjual</p>
                <h3 class="text-xl font-black text-gray-800">
                    {{ number_format($unitDetailSummary['total_qty'] ?? 0) }}
                    <span class="text-sm font-medium text-gray-400">Unit</span>
                </h3>
                <p class="text-[11px] text-gray-400 mt-1">{{ number_format($unitDetailSummary['order_count'] ?? 0) }} Nota ({{ number_format($unitDetailSummary['total_rows'] ?? 0) }} Baris)</p>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-1">Total Penjualan Bersih</p>
                <h3 class="text-xl font-black text-[#1c69d4]">Rp {{ number_format($unitDetailSummary['total_net'] ?? 0, 0, ',', '.') }}</h3>
                <p class="text-[11px] text-gray-400 mt-1">Setelah diskon, promo, voucher &amp; poin</p>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total HPP (Modal Riil)</p>
                <h3 class="text-xl font-bold text-gray-800">Rp {{ number_format($unitDetailSummary['total_hpp'] ?? 0, 0, ',', '.') }}</h3>
                <p class="text-[11px] text-gray-400 mt-1">Akumulasi modal per masing-masing IMEI</p>
            </div>
            @php
                $udTotalMargin = (float) ($unitDetailSummary['total_margin'] ?? 0);
                $udMarginPct = (float) ($unitDetailSummary['margin_pct'] ?? 0);
            @endphp
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)] relative overflow-hidden">
                <div class="absolute -right-4 -top-4 w-16 h-16 {{ $udTotalMargin >= 0 ? 'bg-emerald-50' : 'bg-rose-50' }} rounded-full opacity-60"></div>
                <p class="text-xs font-bold {{ $udTotalMargin >= 0 ? 'text-emerald-600' : 'text-rose-600' }} uppercase tracking-wider mb-1">Total Margin Kotor</p>
                <div class="flex items-baseline gap-2 flex-wrap">
                    <h3 class="text-xl font-black {{ $udTotalMargin >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">Rp {{ number_format($udTotalMargin, 0, ',', '.') }}</h3>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $udTotalMargin >= 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                        {{ number_format($udMarginPct, 2) }}%
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Penjualan bersih dikurangi HPP riil</p>
            </div>
        </div>
    @else
        @php
            $totalVendorCount = count($vendorSummary);
            $totalVendorQty = array_sum(array_column($vendorSummary, 'qty'));
            $totalVendorNet = array_sum(array_column($vendorSummary, 'net'));
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Vendor Aktif</p>
                <h3 class="text-xl font-black text-gray-800">{{ number_format($totalVendorCount) }} <span
                        class="text-sm font-medium text-gray-400">Supplier/Vendor</span></h3>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)]">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Total Unit Terjual</p>
                <h3 class="text-xl font-bold text-gray-700">{{ number_format($totalVendorQty) }} <span
                        class="text-sm font-medium text-gray-400">Unit / Pcs</span></h3>
            </div>
            <div
                class="bg-white rounded-2xl p-5 border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)] relative overflow-hidden">
                <div class="absolute -right-4 -top-4 w-16 h-16 bg-emerald-50 rounded-full opacity-50"></div>
                <p class="text-xs font-bold text-emerald-600 uppercase tracking-wider mb-1">Total Net Sales Vendor</p>
                <h3 class="text-xl font-black text-emerald-600">Rp {{ number_format($totalVendorNet, 0, ',', '.') }}
                </h3>
            </div>
        </div>
    @endif

    {{-- Data Table --}}
    <div
        class="relative bg-white rounded-2xl border border-gray-100 shadow-[0_2px_10px_-3px_rgba(6,81,237,0.05)] overflow-hidden">
        <div wire:loading.flex
            wire:target="activeTab, dateRange, startDate, endDate, businessUnitFilter, branchFilter, vendorFilter, proyekFilter, search, gotoPage, nextPage, previousPage"
            class="absolute inset-0 z-20 bg-white/70 backdrop-blur-[1px] items-center justify-center">
            <div class="flex items-center gap-2.5 px-4 py-2.5 rounded-xl bg-white border border-gray-200 shadow-sm text-xs font-bold text-[#1c69d4]">
                <svg class="animate-spin h-4 w-4 text-[#1c69d4]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Memuat data tabel...</span>
            </div>
        </div>
        <div
            class="p-4 border-b border-gray-100 bg-gray-50/50 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
            <h3 class="font-bold text-gray-700 text-sm">
                @if ($activeTab === 'transactions')
                    Daftar Transaksi
                @elseif ($activeTab === 'unit_details')
                    Detail Penjualan Per Unit / IMEI (1 Baris = 1 Unit IMEI)
                @else
                    Rekap Penjualan Per Vendor (Semua Cabang)
                @endif
            </h3>
            <div class="relative w-full sm:w-auto">
                <input type="text" wire:model.live.debounce.450ms="search"
                    placeholder="{{ $activeTab === 'transactions' ? 'Cari No Order / Pelanggan / Sales...' : ($activeTab === 'unit_details' ? 'Cari IMEI / No Order / Produk / SKU / Vendor / Pelanggan...' : 'Cari Nama Vendor...') }}"
                    class="w-full sm:w-80 pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:border-[#1c69d4] focus:ring-[#1c69d4] bg-white">
                <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                </svg>
            </div>
        </div>

        @if ($activeTab === 'transactions')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr
                            class="bg-white border-b border-gray-100 text-[11px] uppercase tracking-wider text-gray-500">
                            <th class="px-5 py-4 font-bold">Tanggal & Nota</th>
                            <th class="px-5 py-4 font-bold">Pelanggan & Sales</th>
                            <th class="px-5 py-4 font-bold">Cabang</th>
                            <th class="px-5 py-4 font-bold">Proyek</th>
                            <th class="px-5 py-4 font-bold">Pembayaran</th>
                            <th class="px-5 py-4 font-bold text-right">Gross</th>
                            <th class="px-5 py-4 font-bold text-right">Potongan</th>
                            <th class="px-5 py-4 font-bold text-right">Net Sales</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($orders as $order)
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-5 py-3">
                                    <p class="text-xs font-semibold text-gray-800">
                                        {{ $order->receipt_date_formatted }}</p>
                                    @if ($order->so_created_date_label)
                                        <p class="text-[10px] text-amber-600 font-medium">
                                            Tgl SO: {{ $order->so_created_date_label }}
                                        </p>
                                    @endif
                                    <p class="text-[11px] text-gray-500 mt-0.5 font-mono">{{ $order->order_number }}
                                    </p>
                                    @if ($order->accurate_invoice_no)
                                        <span
                                            class="inline-block mt-1 px-1.5 py-0.5 bg-blue-50 text-blue-600 rounded text-[10px] font-bold">Accurate:
                                            {{ $order->accurate_invoice_no }}</span>
                                    @endif
                                    <div class="mt-2 text-[10px] text-gray-500 leading-tight">
                                        @foreach ($order->items as $item)
                                            @php
                                                $variant = $item->variant;
                                                $name =
                                                    $variant?->name ??
                                                    ($variant?->product?->name ??
                                                        ($item->product_name ?? 'Unknown Product'));
                                            @endphp
                                            <div class="truncate w-40 sm:w-48" title="{{ $name }}">
                                                {{ $name }} ({{ $item->qty }}x)
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <p class="text-xs font-bold text-gray-800">
                                        {{ $order->user ? $order->user->name : 'Walk-in' }}</p>
                                    <p class="text-[11px] text-gray-500 mt-0.5 flex items-center gap-1">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z">
                                            </path>
                                        </svg>
                                        {{ $order->salesBy ? $order->salesBy->name : '-' }}
                                    </p>
                                </td>
                                <td class="px-5 py-3">
                                    <span
                                        class="px-2 py-1 bg-gray-100 text-gray-700 rounded-md text-[11px] font-medium">
                                        {{ $order->shipping_address_snapshot['store'] ?? 'Unknown' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3">
                                    @php
                                        $projects = collect($order->items)
                                            ->map(function ($item) {
                                                return $item->variant?->proyek;
                                            })
                                            ->filter()
                                            ->unique()
                                            ->implode(', ');
                                    @endphp
                                    <span class="text-[11px] font-medium text-gray-700">
                                        {{ empty($projects) ? '-' : $projects }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-xs font-medium text-gray-700">
                                    {{ $order->payments->first()->paymentMethod->name ?? '-' }}
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <p class="text-xs font-bold text-gray-800">Rp
                                        {{ number_format($order->total_amount, 0, ',', '.') }}</p>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    @if ($order->discount_amount > 0)
                                        <p class="text-[11px] text-red-500 font-medium">Diskon: Rp
                                            {{ number_format($order->discount_amount, 0, ',', '.') }}</p>
                                    @endif
                                    @if (($order->coupon_discount_amount ?? 0) > 0)
                                        <p class="text-[11px] text-purple-600 font-medium">
                                            Voucher ({{ $order->coupon_code }}): -Rp
                                            {{ number_format($order->coupon_discount_amount, 0, ',', '.') }}
                                        </p>
                                    @endif
                                    @if (($order->loyalty_discount_amount ?? 0) > 0)
                                        <p class="text-[11px] text-emerald-600 font-medium">
                                            Poin: -Rp {{ number_format($order->loyalty_discount_amount, 0, ',', '.') }}
                                        </p>
                                    @endif
                                    @if ($order->mdr_amount > 0)
                                        <p class="text-[11px] text-orange-500 font-medium">MDR: Rp
                                            {{ number_format($order->mdr_amount, 0, ',', '.') }}</p>
                                    @endif
                                    @if (
                                        $order->discount_amount == 0 &&
                                            ($order->coupon_discount_amount ?? 0) == 0 &&
                                            ($order->loyalty_discount_amount ?? 0) == 0 &&
                                            $order->mdr_amount == 0)
                                        <p class="text-[11px] text-gray-400">-</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right">
                                    @php $net = $order->grand_total - $order->mdr_amount; @endphp
                                    <p class="text-sm font-black text-[#1c69d4]">Rp
                                        {{ number_format($net, 0, ',', '.') }}</p>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-8 text-center text-gray-400 text-sm">
                                    Tidak ada transaksi yang ditemukan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($orders)
                <div class="p-4 border-t border-gray-100 bg-white">
                    {{ $orders->links() }}
                </div>
            @endif
        @elseif ($activeTab === 'unit_details')
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-white border-b border-gray-100 text-[11px] uppercase tracking-wider text-gray-500">
                            <th class="px-4 py-4 font-bold">Tanggal &amp; Nota</th>
                            <th class="px-4 py-4 font-bold">Produk &amp; Proyek</th>
                            <th class="px-4 py-4 font-bold">IMEI / SN</th>
                            <th class="px-4 py-4 font-bold">Vendor Asal &amp; Cabang</th>
                            <th class="px-4 py-4 font-bold text-center">Qty</th>
                            <th class="px-4 py-4 font-bold text-right">Penjualan Bersih</th>
                            <th class="px-4 py-4 font-bold text-right">Modal / HPP Riil</th>
                            <th class="px-4 py-4 font-bold text-right">Margin (Laba)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 text-xs">
                        @forelse ($unitDetails as $u)
                            @php
                                $totalDisc = (float) ($u['discount_item'] + $u['discount_promo'] + $u['discount_coupon'] + $u['discount_loyalty']);
                            @endphp
                            <tr class="hover:bg-blue-50/30 transition-colors {{ (float) $u['qty'] < 0 ? 'bg-rose-50/20' : '' }}">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <p class="font-semibold text-gray-800">{{ $u['date'] }}</p>
                                    <p class="text-[11px] font-mono text-gray-500 mt-0.5">{{ $u['order_number'] }}</p>
                                    @if ($u['invoice_no'] !== '-')
                                        <span class="inline-block mt-0.5 px-1.5 py-0.5 bg-blue-50 text-blue-600 rounded text-[10px] font-bold">
                                            {{ $u['invoice_no'] }}
                                        </span>
                                    @endif
                                    <p class="text-[10px] text-gray-400 mt-1 truncate max-w-[160px]" title="{{ $u['customer_name'] }} / Sales: {{ $u['sales_name'] }}">
                                        {{ $u['customer_name'] }} &bull; {{ $u['sales_name'] }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 min-w-[200px]">
                                    <p class="font-bold text-gray-900 leading-snug">{{ $u['product_name'] }}</p>
                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                        <span class="text-[10px] font-mono text-gray-500">{{ $u['sku'] }}</span>
                                        <span class="text-[10px] text-gray-400">&bull; {{ $u['merk'] }}</span>
                                        @if ($u['proyek'] !== '-')
                                            <span class="px-1.5 py-0.5 rounded bg-violet-50 text-violet-700 border border-violet-200 font-bold text-[10px]">
                                                {{ $u['proyek'] }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if ($u['is_serialized'])
                                        <span class="px-2 py-1 rounded-md bg-slate-100 text-slate-800 font-mono font-bold text-[11px] border border-slate-200">
                                            {{ $u['imei'] }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md bg-gray-100 text-gray-500 text-[10px] font-semibold">
                                            Non-IMEI
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 min-w-[180px]">
                                    @php
                                        $isBuybackVendor = str_starts_with((string) $u['vendor'], 'Customer:');
                                    @endphp
                                    <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isBuybackVendor ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                        {{ $u['vendor'] }}
                                    </span>
                                    <p class="text-[10px] text-gray-500 mt-1">{{ $u['branch'] }}</p>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span class="font-bold {{ (float) $u['qty'] < 0 ? 'text-rose-600' : 'text-gray-800' }}">
                                        {{ rtrim(rtrim(number_format((float) $u['qty'], 2, '.', ''), '0'), '.') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <p class="font-bold text-[#1c69d4] tabular-nums">Rp {{ number_format((float) $u['net_sales'], 0, ',', '.') }}</p>
                                    @if ($totalDisc > 0)
                                        <p class="text-[10px] text-rose-500 mt-0.5">Diskon: -Rp {{ number_format($totalDisc, 0, ',', '.') }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <p class="font-bold text-gray-800 tabular-nums">Rp {{ number_format((float) $u['total_hpp'], 0, ',', '.') }}</p>
                                    @if (abs((float) $u['qty']) > 1)
                                        <p class="text-[10px] text-gray-400 mt-0.5">@ Rp {{ number_format((float) $u['unit_hpp'], 0, ',', '.') }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <p class="font-black tabular-nums {{ (float) $u['margin'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                        Rp {{ number_format((float) $u['margin'], 0, ',', '.') }}
                                    </p>
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-bold {{ (float) $u['margin'] >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                        {{ number_format((float) $u['margin_pct'], 2) }}%
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-gray-400 text-sm">
                                    Tidak ada rincian unit / IMEI yang ditemukan pada filter saat ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($unitDetails && $unitDetails->hasPages())
                <div class="p-4 border-t border-gray-100 bg-white">
                    {{ $unitDetails->links() }}
                </div>
            @endif
        @else
            {{-- Tabel Rekap Vendor --}}
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr
                            class="bg-white border-b border-gray-100 text-[11px] uppercase tracking-wider text-gray-500">
                            <th class="px-5 py-4 font-bold w-12 text-center">No</th>
                            <th class="px-5 py-4 font-bold">Nama Vendor / Supplier</th>
                            <th class="px-5 py-4 font-bold">Distribusi Cabang</th>
                            <th class="px-5 py-4 font-bold text-center">Total Qty</th>
                            <th class="px-5 py-4 font-bold text-right">Gross Sales</th>
                            <th class="px-5 py-4 font-bold text-right">Total Diskon</th>
                            <th class="px-5 py-4 font-bold text-right">Net Sales</th>
                            <th class="px-5 py-4 font-bold text-center">Jumlah Nota</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($vendorSummary as $index => $vnd)
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-5 py-3 text-center text-xs text-gray-500">{{ $index + 1 }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-2">
                                        <div
                                            class="w-8 h-8 rounded-lg bg-blue-50 text-[#1c69d4] flex items-center justify-center font-bold text-xs shrink-0">
                                            {{ strtoupper(substr($vnd['vendor_name'], 0, 2)) }}
                                        </div>
                                        <div>
                                            <p class="text-xs font-bold text-gray-800">{{ $vnd['vendor_name'] }}</p>
                                            <span
                                                class="text-[10px] text-gray-400 font-medium">{{ count($vnd['branches']) }}
                                                Cabang Aktif</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap gap-1.5 max-w-sm">
                                        @foreach ($vnd['branches'] as $bName => $bData)
                                            <span
                                                class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 text-gray-700 rounded-md text-[10px] font-medium"
                                                title="Gross: Rp {{ number_format($bData['gross']) }}">
                                                <span class="font-semibold">{{ $bName }}:</span>
                                                <span
                                                    class="text-blue-600 font-bold">{{ number_format($bData['qty']) }}x</span>
                                                <span class="text-gray-500 text-[9px]">(Rp
                                                    {{ number_format($bData['net'] / 1000000, 1) }}M)</span>
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-center text-xs font-semibold text-gray-700">
                                    {{ number_format($vnd['qty']) }}</td>
                                <td class="px-5 py-3 text-right text-xs text-gray-700">Rp
                                    {{ number_format($vnd['gross'], 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-right text-xs text-red-500">Rp
                                    {{ number_format($vnd['discount'], 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-right text-xs font-black text-[#1c69d4]">Rp
                                    {{ number_format($vnd['net'], 0, ',', '.') }}</td>
                                <td class="px-5 py-3 text-center text-xs font-semibold text-gray-700">
                                    {{ number_format($vnd['transaction_count']) }} Nota</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-8 text-center text-gray-400 text-sm">
                                    Tidak ada data penjualan vendor yang ditemukan pada periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Modal Sinkronisasi Retur Accurate --}}
    @if ($showSyncModal)
        <div
            class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
            <div
                class="bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden border border-gray-100 animate-in fade-in zoom-in duration-150">

                {{-- Modal Header --}}
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="p-2 bg-indigo-500/20 text-indigo-400 rounded-xl border border-indigo-500/30">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold">Sinkronisasi Retur Penjualan Accurate</h3>
                            <p class="text-xs text-slate-400">Tarik dokumen Sales Return untuk menyeimbangkan laporan
                                penjualan POS</p>
                        </div>
                    </div>
                    <button wire:click="closeSyncModal"
                        class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-slate-800 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Modal Filter Bar --}}
                <div class="p-4 bg-slate-50 border-b border-gray-200">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                        <div class="md:col-span-3">
                            <label class="block text-xs font-bold text-gray-600 mb-1">Unit Usaha Accurate</label>
                            <select wire:model="syncBuCode"
                                class="w-full text-xs font-semibold rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 bg-white py-2">
                                <option value="syihab">Syihab (Utama)</option>
                                <option value="second">GSK Second</option>
                                <option value="distri">GSK Distri</option>
                            </select>
                        </div>

                        <div class="md:col-span-3">
                            <label class="block text-xs font-bold text-gray-600 mb-1">Dari Tanggal</label>
                            <input type="date" wire:model="syncStartDate"
                                class="w-full text-xs rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 bg-white py-1.5 text-center">
                        </div>

                        <div class="md:col-span-3">
                            <label class="block text-xs font-bold text-gray-600 mb-1">Sampai Tanggal</label>
                            <input type="date" wire:model="syncEndDate"
                                class="w-full text-xs rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 bg-white py-1.5 text-center">
                        </div>

                        <div class="md:col-span-3">
                            <button wire:click="loadSyncPreview" wire:loading.attr="disabled"
                                class="w-full bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold py-2 px-4 rounded-lg flex items-center justify-center gap-2 shadow-sm transition-all disabled:opacity-50">
                                <svg wire:loading.remove wire:target="loadSyncPreview" class="w-4 h-4" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                                <svg wire:loading wire:target="loadSyncPreview"
                                    class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg"
                                    fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                    </path>
                                </svg>
                                <span>Cek Data Retur</span>
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Alert Notification --}}
                @if ($syncResultMessage)
                    <div
                        class="p-3 mx-4 mt-3 rounded-xl text-xs font-semibold flex items-center gap-2 {{ $syncResultType === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200' }}">
                        @if ($syncResultType === 'success')
                            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                    clip-rule="evenodd" />
                            </svg>
                        @else
                            <svg class="w-4 h-4 text-rose-600 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                    d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                                    clip-rule="evenodd" />
                            </svg>
                        @endif
                        <span>{{ $syncResultMessage }}</span>
                    </div>
                @endif

                {{-- Modal Body: Preview Results --}}
                <div class="p-4 flex-1 overflow-y-auto min-h-[300px]">
                    @if ($isSyncLoading)
                        <div class="h-64 flex flex-col items-center justify-center gap-3 text-slate-500">
                            <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
                            <span class="text-xs font-medium">Menghubungi server Accurate Online & memproses
                                data...</span>
                        </div>
                    @elseif ($syncPreviewData)
                        {{-- Summary Cards --}}
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                            <div class="bg-slate-50 p-3 rounded-xl border border-slate-200">
                                <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider block">Total
                                    di Accurate</span>
                                <span
                                    class="text-lg font-black text-slate-800">{{ $syncPreviewData['summary']['total_count'] }}</span>
                                <span class="text-[10px] text-slate-400 block">Dokumen</span>
                            </div>

                            <div class="bg-emerald-50 p-3 rounded-xl border border-emerald-200">
                                <span
                                    class="text-[10px] text-emerald-700 font-bold uppercase tracking-wider block">Sudah
                                    Ada di POS</span>
                                <span
                                    class="text-lg font-black text-emerald-700">{{ $syncPreviewData['summary']['already_synced_count'] }}</span>
                                <span class="text-[10px] text-emerald-600 block">Tersinkron</span>
                            </div>

                            <div class="bg-amber-50 p-3 rounded-xl border border-amber-200">
                                <span class="text-[10px] text-amber-700 font-bold uppercase tracking-wider block">Belum
                                    Ada di POS</span>
                                <span
                                    class="text-lg font-black text-amber-700">{{ $syncPreviewData['summary']['ready_to_sync_count'] }}</span>
                                <span class="text-[10px] text-amber-600 block">Siap Ditarik</span>
                            </div>

                            <div class="bg-indigo-50 p-3 rounded-xl border border-indigo-200">
                                <span
                                    class="text-[10px] text-indigo-700 font-bold uppercase tracking-wider block">Nilai
                                    Pengurang Omset</span>
                                <span class="text-base font-black text-indigo-700 truncate block"
                                    title="Rp {{ number_format($syncPreviewData['summary']['ready_to_sync_total_amount'], 0, ',', '.') }}">
                                    Rp
                                    {{ number_format($syncPreviewData['summary']['ready_to_sync_total_amount'], 0, ',', '.') }}
                                </span>
                                <span class="text-[10px] text-indigo-600 block">Total Selisih</span>
                            </div>
                        </div>

                        {{-- Returns Table --}}
                        <div class="border border-gray-200 rounded-xl overflow-x-auto bg-white shadow-sm">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr
                                        class="bg-slate-100 text-slate-700 text-[11px] font-bold uppercase border-b border-gray-200">
                                        <th class="px-3 py-2.5">No. Dokumen Accurate</th>
                                        <th class="px-3 py-2.5">Tanggal</th>
                                        <th class="px-3 py-2.5">Pelanggan</th>
                                        <th class="px-3 py-2.5">Cabang</th>
                                        <th class="px-3 py-2.5 text-right">Nilai Retur</th>
                                        <th class="px-3 py-2.5 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-xs">
                                    @forelse ($syncPreviewData['items'] as $item)
                                        <tr
                                            class="hover:bg-slate-50/80 transition-colors {{ $item['status'] === 'READY_TO_SYNC' ? 'bg-amber-50/20' : '' }}">
                                            <td class="px-3 py-2.5 font-bold text-slate-800">
                                                {{ $item['number'] }}
                                                @if (!empty($item['description']))
                                                    <span
                                                        class="block text-[10px] text-slate-400 font-normal truncate max-w-xs">{{ $item['description'] }}</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2.5 text-slate-600 whitespace-nowrap">
                                                {{ $item['trans_date'] }}</td>
                                            <td class="px-3 py-2.5 text-slate-700 font-medium truncate max-w-[150px]">
                                                {{ $item['customer_name'] }}</td>
                                            <td class="px-3 py-2.5 text-slate-600 truncate max-w-[120px]">
                                                {{ $item['branch_name'] }}</td>
                                            <td
                                                class="px-3 py-2.5 text-right font-black text-rose-600 whitespace-nowrap">
                                                - Rp {{ number_format($item['total_amount'], 0, ',', '.') }}
                                            </td>
                                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                                @if ($item['status'] === 'ALREADY_SYNCED')
                                                    <span
                                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                                        <span>✓ Sudah Ada</span>
                                                        @if (!empty($item['pos_order_number']))
                                                            <span
                                                                class="text-[9px] text-emerald-600 font-normal">({{ $item['pos_order_number'] }})</span>
                                                        @endif
                                                    </span>
                                                @else
                                                    <span
                                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 animate-pulse">
                                                        ★ Siap Ditarik
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6"
                                                class="px-4 py-8 text-center text-slate-400 text-xs italic">
                                                Tidak ada transaksi Sales Return ditemukan di Accurate pada periode ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="h-64 flex flex-col items-center justify-center gap-2 text-slate-400">
                            <svg class="w-10 h-10 text-slate-300" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="text-xs">Klik tombol <strong>"Cek Data Retur"</strong> untuk memuat daftar
                                retur dari Accurate Online.</span>
                        </div>
                    @endif
                </div>

                {{-- Modal Footer --}}
                <div
                    class="p-4 bg-slate-50 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="flex items-center gap-2 text-[11px] text-slate-500">
                        <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        <span>Proteksi Data: Sinkronisasi retur hanya memotong omset & HPP laporan, tanpa mengubah stok
                            fisik opname.</span>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button type="button" wire:click="closeSyncModal"
                            class="flex-1 sm:flex-none px-4 py-2 bg-white border border-gray-300 text-gray-700 text-xs font-bold rounded-xl hover:bg-gray-50 transition-colors">
                            Tutup
                        </button>

                        @if ($syncPreviewData && $syncPreviewData['summary']['ready_to_sync_count'] > 0)
                            <button type="button" wire:click="executeSyncReturns" wire:loading.attr="disabled"
                                class="flex-1 sm:flex-none px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-sm transition-all flex items-center justify-center gap-1.5 disabled:opacity-50">
                                <svg wire:loading.remove wire:target="executeSyncReturns" class="w-4 h-4"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                <svg wire:loading wire:target="executeSyncReturns"
                                    class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg"
                                    fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                    </path>
                                </svg>
                                <span>Proses Sinkronisasi ({{ $syncPreviewData['summary']['ready_to_sync_count'] }}
                                    Dokumen)</span>
                            </button>
                        @endif
                    </div>
                </div>

            </div>
        </div>
    @endif
</div>
