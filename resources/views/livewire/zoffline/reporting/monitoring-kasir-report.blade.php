<div>
    <div class="p-6">
        <div class="max-w-7xl mx-auto">
            <!-- Header section -->
            <div class="flex flex-col md:flex-row md:items-center justify-between mb-8 gap-4">
                <div>
                    <!-- Breadcrumbs -->
                    <nav class="flex text-sm text-gray-500 mb-2">
                        <a href="{{ route($inAdminWorkspace ? 'admin.reporting.index' : 'zoffline.reporting') }}" wire:navigate class="hover:text-blue-600">Pusat
                            Laporan</a>
                        <span class="mx-2">/</span>
                        <span class="text-gray-900 font-medium">Monitoring Kasir</span>
                    </nav>
                    <h1 class="text-3xl font-bold text-gray-900">Laporan Monitoring Kasir</h1>
                    <p class="text-gray-500 mt-1">Riwayat setoran dan settlement dari transaksi kasir offline.</p>
                </div>

                <div class="flex items-center gap-3">
                    <button wire:click="exportXls" wire:loading.attr="disabled"
                        class="px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-xl hover:bg-gray-50 hover:text-green-600 transition-colors shadow-sm flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                d="M12 10v6m0 0l-3-3m3 3l3-3M3 17V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z" />
                        </svg>
                        <span class="font-medium">Export XLS</span>
                    </button>
                </div>
            </div>

            <!-- Alert Tunggakan Hari Sebelumnya -->
            @if ($pastUnsettledAlert)
                <div
                    class="mb-6 bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-sm">
                    <div class="flex items-start gap-3">
                        <div class="p-2 bg-amber-100 text-amber-700 rounded-xl shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-amber-900">
                                Ada {{ number_format($pastUnsettledAlert['total_struk']) }} struk tunai dari hari
                                sebelumnya yang belum di-settle
                            </h4>
                            <p class="text-xs text-amber-700 mt-0.5">
                                Total nominal tunai tertunda: <span class="font-semibold">Rp
                                    {{ number_format($pastUnsettledAlert['total_tunai'], 0, ',', '.') }}</span>
                                ({{ \Carbon\Carbon::parse($pastUnsettledAlert['min_date'])->format('d M Y') }}
                                @if ($pastUnsettledAlert['min_date'] !== $pastUnsettledAlert['max_date'])
                                    - {{ \Carbon\Carbon::parse($pastUnsettledAlert['max_date'])->format('d M Y') }}
                                @endif) · Khusus Business Unit ID 2.
                            </p>
                        </div>
                    </div>
                    <button wire:click="focusPastUnsettled"
                        class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-xl transition-colors shrink-0 shadow-sm">
                        Lihat yang Belum Settle
                    </button>
                </div>
            @endif

            <!-- Filters section -->
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 mb-6 flex flex-wrap gap-4 items-end">
                <div class="w-full md:w-auto">
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Pilih Tanggal</label>
                    <select wire:model.live="dateRange"
                        class="w-full md:w-44 bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5">
                        <option value="today">Hari Ini</option>
                        <option value="yesterday">Kemarin</option>
                        <option value="this_week">Minggu Ini</option>
                        <option value="this_month">Bulan Ini</option>
                        <option value="last_month">Bulan Lalu</option>
                        <option value="this_year">Tahun Ini</option>
                        <option value="custom">Kustom</option>
                    </select>
                </div>

                @if ($dateRange === 'custom')
                    <div class="w-full md:w-auto flex items-center gap-2">
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Mulai</label>
                            <input type="date" wire:model.live="startDate"
                                class="bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5 w-36">
                        </div>
                        <span class="text-gray-400 mt-5">-</span>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Sampai</label>
                            <input type="date" wire:model.live="endDate"
                                class="bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5 w-36">
                        </div>
                    </div>
                @endif

                @if ($activeTab === 'settled')
                    <div class="w-full md:w-auto">
                        <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Business Unit</label>
                        <select wire:model.live="businessUnitFilter"
                            class="w-full md:w-44 bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5">
                            <option value="">Semua BU</option>
                            @foreach ($availableBusinessUnits as $bu)
                                <option value="{{ $bu }}">{{ $bu }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div class="w-full md:w-auto">
                        <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Business Unit</label>
                        <div
                            class="w-full md:w-44 bg-gray-100 border border-gray-200 text-gray-600 text-sm rounded-xl p-2.5 font-medium">
                            BU ID 2 (Offline)
                        </div>
                    </div>
                @endif

                <div class="w-full md:w-auto">
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Cabang</label>
                    <select wire:model.live="branchFilter"
                        class="w-full md:w-44 bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5">
                        <option value="">Semua Cabang</option>
                        @foreach ($availableBranches as $branch)
                            <option value="{{ $branch }}">{{ $branch }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="w-full md:w-auto">
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Kasir (FL)</label>
                    <select wire:model.live="kasirFilter"
                        class="w-full md:w-44 bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block p-2.5">
                        <option value="">Semua Kasir</option>
                        @foreach ($availableCashiers as $cashier)
                            <option value="{{ $cashier->id }}">{{ $cashier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="w-full md:w-auto flex-1 min-w-[200px]">
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Cari Kasir / Penerima /
                        Order</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                            <svg class="w-4 h-4 text-gray-500" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 20 20">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                    stroke-width="2" d="m19 19-4-4m0-7A7 7 0 1 1 1 8a7 7 0 0 1 14 0Z" />
                            </svg>
                        </div>
                        <input type="text" wire:model.live.debounce.500ms="search"
                            class="bg-gray-50 border border-gray-200 text-gray-900 text-sm rounded-xl focus:ring-blue-500 focus:border-blue-500 block w-full pl-10 p-2.5"
                            placeholder="Cari nama atau order...">
                    </div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="flex items-center gap-2 mb-6">
                <button wire:click="setActiveTab('settled')"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-all flex items-center gap-2 {{ $activeTab === 'settled' ? 'bg-gray-900 text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                    <span>Sudah Settle</span>
                    <span
                        class="px-2 py-0.5 text-xs rounded-full {{ $activeTab === 'settled' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600' }}">
                        {{ number_format($summary['total_settlements']) }}
                    </span>
                </button>
                <button wire:click="setActiveTab('unsettled')"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-all flex items-center gap-2 {{ $activeTab === 'unsettled' ? 'bg-amber-600 text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                    <span>Belum Settle</span>
                    <span
                        class="px-2 py-0.5 text-xs rounded-full {{ $activeTab === 'unsettled' ? 'bg-white/20 text-white' : ($unsettledSummary['total_struk'] > 0 ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600') }}">
                        {{ number_format($unsettledSummary['total_struk']) }}
                    </span>
                </button>
            </div>

            @if ($activeTab === 'settled')
                <!-- Summary Cards (Settled) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
                    <div
                        class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 bg-gray-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Struk</p>
                            <h3 class="text-3xl font-bold text-gray-800">
                                {{ number_format($summary['total_settlements']) }}
                            </h3>
                        </div>
                    </div>

                    <div
                        class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 bg-blue-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Tunai Sistem</p>
                            <h3 class="text-3xl font-bold text-gray-800">Rp
                                {{ number_format($summary['total_tunai'], 0, ',', '.') }}</h3>
                        </div>
                    </div>

                    <div
                        class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 bg-green-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Fisik Disetor</p>
                            <h3 class="text-3xl font-bold text-gray-800">Rp
                                {{ number_format($summary['total_settle'], 0, ',', '.') }}</h3>
                        </div>
                    </div>

                    <div
                        class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 {{ $summary['total_selisih'] < 0 ? 'bg-red-50' : ($summary['total_selisih'] > 0 ? 'bg-orange-50' : 'bg-gray-50') }} rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Selisih</p>
                            <h3
                                class="text-3xl font-bold {{ $summary['total_selisih'] < 0 ? 'text-red-600' : ($summary['total_selisih'] > 0 ? 'text-orange-500' : 'text-gray-800') }}">
                                Rp {{ number_format($summary['total_selisih'], 0, ',', '.') }}
                            </h3>
                        </div>
                    </div>
                </div>

                <!-- Table Settled -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-gray-50/50 border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-4">Tanggal Settle</th>
                                    <th class="px-6 py-4">Cabang</th>
                                    <th class="px-6 py-4">Diterima Oleh</th>
                                    <th class="px-6 py-4">Kasir (FL)</th>
                                    <th class="px-6 py-4 text-center">Total Struk</th>
                                    <th class="px-6 py-4 text-right">Total Tunai Sistem</th>
                                    <th class="px-6 py-4 text-right">Total Setoran Fisik</th>
                                    <th class="px-6 py-4 text-right">Total Selisih</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($settlements as $s)
                                    <tr class="hover:bg-gray-50/50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-600">
                                            {{ \Carbon\Carbon::parse($s->date)->format('d M Y') }}
                                        </td>
                                        <td class="px-6 py-4 text-gray-600 font-medium">
                                            {{ $s->branch_name ?? '-' }}
                                        </td>
                                        <td class="px-6 py-4 text-gray-600">
                                            {{ $s->monitoringBy ? $s->monitoringBy->name : '-' }}
                                        </td>
                                        <td class="px-6 py-4 font-medium text-gray-800">
                                            {{ $s->handledBy ? $s->handledBy->name : '-' }}
                                        </td>
                                        <td class="px-6 py-4 text-center font-bold text-gray-700">
                                            {{ $s->total_struk }}
                                        </td>
                                        <td class="px-6 py-4 text-right font-medium text-gray-800">
                                            Rp {{ number_format($s->total_tunai, 0, ',', '.') }}
                                        </td>
                                        <td class="px-6 py-4 text-right font-medium text-gray-800">
                                            Rp {{ number_format($s->total_settle, 0, ',', '.') }}
                                        </td>
                                        <td
                                            class="px-6 py-4 text-right font-bold {{ $s->total_selisih < 0 ? 'text-red-500' : ($s->total_selisih > 0 ? 'text-orange-500' : 'text-gray-500') }}">
                                            Rp {{ number_format($s->total_selisih, 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                                            <div class="flex flex-col items-center justify-center">
                                                <svg class="w-12 h-12 text-gray-300 mb-3" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="1.5"
                                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                </svg>
                                                <p>Tidak ada data settlement yang ditemukan</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($settlements && $settlements->hasPages())
                        <div class="px-6 py-4 border-t border-gray-100">
                            {{ $settlements->links(data: ['scrollTo' => false]) }}
                        </div>
                    @endif
                </div>
            @else
                <!-- Summary Cards (Unsettled) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8">
                    <div
                        class="bg-white rounded-2xl p-5 border border-amber-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 bg-amber-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Struk Belum Settle</p>
                            <h3 class="text-3xl font-bold text-amber-700">
                                {{ number_format($unsettledSummary['total_struk']) }}
                            </h3>
                        </div>
                    </div>

                    <div
                        class="bg-white rounded-2xl p-5 border border-red-100 shadow-sm relative overflow-hidden group">
                        <div
                            class="absolute right-0 top-0 w-24 h-24 bg-red-50 rounded-bl-full -mr-4 -mt-4 transition-transform group-hover:scale-110">
                        </div>
                        <div class="relative">
                            <p class="text-sm font-medium text-gray-500 mb-1">Total Tunai Belum Settle</p>
                            <h3 class="text-3xl font-bold text-red-600">Rp
                                {{ number_format($unsettledSummary['total_tunai'], 0, ',', '.') }}</h3>
                        </div>
                    </div>
                </div>

                <!-- Table Unsettled -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-gray-50/50 border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-4">Tanggal Transaksi</th>
                                    <th class="px-6 py-4">Cabang</th>
                                    <th class="px-6 py-4">Kasir (FL)</th>
                                    <th class="px-6 py-4 text-center">Struk Belum Settle</th>
                                    <th class="px-6 py-4 text-right">Nominal Tunai Sistem</th>
                                    <th class="px-6 py-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($unsettledGroups as $u)
                                    <tr class="hover:bg-gray-50/50 transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-600 font-medium">
                                            {{ \Carbon\Carbon::parse($u->date)->format('d M Y') }}
                                        </td>
                                        <td class="px-6 py-4 text-gray-600 font-medium">
                                            {{ $u->branch_name ?? '-' }}
                                        </td>
                                        <td class="px-6 py-4 font-medium text-gray-800">
                                            {{ $u->kasir_name ?? 'Unknown Kasir' }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                                                {{ $u->total_struk }} Struk
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-right font-semibold text-red-600">
                                            Rp {{ number_format($u->total_tunai, 0, ',', '.') }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            <button
                                                wire:click="openUnsettledDetail('{{ $u->date }}', {{ $u->branch_id ?? 'null' }}, {{ $u->handled_by ?? 'null' }})"
                                                class="px-4 py-2 bg-indigo-50 text-indigo-600 hover:bg-indigo-100 font-semibold text-xs rounded-xl transition-colors">
                                                @can('monitoring-kasir')
                                                    Lihat & Settle
                                                @else
                                                    Lihat Detail
                                                @endcan
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-12 text-center text-gray-500">
                                            <div class="flex flex-col items-center justify-center">
                                                <svg class="w-12 h-12 text-emerald-300 mb-3" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="1.5"
                                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                                <p>Semua transaksi tunai pada periode ini sudah di-settle</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($unsettledGroups && $unsettledGroups->hasPages())
                        <div class="px-6 py-4 border-t border-gray-100">
                            {{ $unsettledGroups->links(data: ['scrollTo' => false]) }}
                        </div>
                    @endif
                </div>
            @endif

        </div>
    </div>

    {{-- Modal Detail & Settle Transaksi Belum Settle --}}
    @if ($showUnsettledModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
            <div class="bg-white rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl">
                {{-- Header --}}
                <div
                    class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50 rounded-t-2xl">
                    <h3 class="text-lg font-bold text-gray-800">{{ $selectedModalTitle }}</h3>
                    <button wire:click="closeUnsettledModal"
                        class="text-gray-400 hover:text-gray-600 transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                @can('monitoring-kasir')
                    {{-- Pemilih Petugas Monitoring (Searchable) --}}
                    <div wire:key="monitoring-picker-{{ $selectedModalDate }}-{{ $selectedModalBranchId ?? 'none' }}-{{ $selectedModalKasirId ?? 'none' }}"
                        class="px-6 py-3.5 border-b border-gray-100 bg-blue-50/40 relative z-20"
                        x-data="{
                            open: false,
                            search: '',
                            selectedId: @entangle('selectedMonitoringBy'),
                            users: @js($availableMonitoringUsers),
                            get selectedUser() {
                                return this.users.find(u => Number(u.id) === Number(this.selectedId));
                            },
                            get filteredUsers() {
                                const q = this.search.trim().toLowerCase();
                                if (!q) return this.users;
                                return this.users.filter(u =>
                                    (u.name || '').toLowerCase().includes(q) ||
                                    (u.branch_name || '').toLowerCase().includes(q)
                                );
                            },
                            selectUser(user) {
                                this.selectedId = user.id;
                                this.open = false;
                                this.search = '';
                            }
                        }"
                        @click.outside="open = false">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 uppercase">
                                    Diterima / Monitoring By
                                </label>
                                <p class="text-xs text-gray-500">
                                    Pilih staf operasional yang menerima/memonitoring setoran cash (sesuai cabang).
                                </p>
                            </div>
                            <div class="relative w-full sm:w-80">
                                <button type="button"
                                    @click="open = !open; if (open) { $nextTick(() => $refs.monitoringSearchInput.focus()); }"
                                    class="w-full flex items-center justify-between gap-2 px-3.5 py-2 bg-white border border-gray-300 rounded-xl text-sm text-left shadow-sm hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <div class="truncate">
                                        <span class="font-medium text-gray-800"
                                            x-text="selectedUser ? selectedUser.name : 'Pilih Petugas Monitoring...'"></span>
                                        <span class="text-xs text-gray-400 ml-1"
                                            x-show="selectedUser"
                                            x-text="selectedUser ? '(' + selectedUser.branch_name + ')' : ''"></span>
                                    </div>
                                    <svg class="w-4 h-4 text-gray-400 shrink-0 transition-transform"
                                        :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div x-show="open" x-transition
                                    class="absolute right-0 mt-1.5 w-full bg-white border border-gray-200 rounded-xl shadow-xl z-30 overflow-hidden">
                                    <div class="p-2 border-b border-gray-100 bg-gray-50/70">
                                        <input type="text" x-ref="monitoringSearchInput" x-model="search"
                                            placeholder="Cari nama staf..."
                                            class="w-full px-3 py-1.5 text-sm bg-white border border-gray-200 rounded-lg focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <ul class="max-h-56 overflow-y-auto divide-y divide-gray-50">
                                        <template x-for="u in filteredUsers" :key="u.id">
                                            <li>
                                                <button type="button" @click="selectUser(u)"
                                                    class="w-full px-3.5 py-2 text-left text-sm hover:bg-blue-50 flex items-center justify-between gap-2 transition-colors"
                                                    :class="{ 'bg-blue-50/80 font-semibold text-blue-700': Number(u.id) === Number(selectedId) }">
                                                    <div class="truncate">
                                                        <div class="text-gray-800 truncate" x-text="u.name"></div>
                                                        <div class="text-xs text-gray-400 truncate" x-text="u.branch_name">
                                                        </div>
                                                    </div>
                                                    <svg x-show="Number(u.id) === Number(selectedId)"
                                                        class="w-4 h-4 text-blue-600 shrink-0" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2.5" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </button>
                                            </li>
                                        </template>
                                        <li x-show="filteredUsers.length === 0"
                                            class="px-3.5 py-4 text-center text-xs text-gray-400">
                                            Staf operasional tidak ditemukan.
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                @endcan

                {{-- Body --}}
                <div class="p-6 overflow-y-auto rounded-b-2xl">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50/50 border-b border-gray-100">
                                <th class="py-3 px-4 text-sm font-semibold text-gray-600">No Transaksi</th>
                                <th class="py-3 px-4 text-sm font-semibold text-gray-600 text-center">Waktu</th>
                                <th class="py-3 px-4 text-sm font-semibold text-gray-600 text-right">Nominal Tunai</th>
                                <th class="py-3 px-4 text-sm font-semibold text-gray-600 text-right">Aksi / Settle</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($unsettledOrders as $order)
                                <tr wire:key="unsettled-order-{{ $order['order_id'] }}"
                                    class="hover:bg-gray-50/50 transition-colors">
                                    <td class="py-3 px-4 font-medium text-gray-800">{{ $order['order_number'] }}</td>
                                    <td class="py-3 px-4 text-center text-gray-500 text-sm">
                                        {{ $order['order_time'] }}</td>
                                    <td class="py-3 px-4 text-right font-semibold text-gray-800">Rp
                                        {{ number_format($order['nominal_tunai'], 0, ',', '.') }}</td>
                                    <td class="py-3 px-4 text-right">
                                        @can('monitoring-kasir')
                                            <div class="flex items-center justify-end gap-2" x-data="{
                                                val: @entangle('formSettle.' . $order['order_id']),
                                                formatValue(v) {
                                                    if (!v && v !== 0) return '';
                                                    let num = parseInt(v.toString().replace(/\D/g, '')) || 0;
                                                    return num.toLocaleString('id-ID');
                                                }
                                            }"
                                                x-init="val = formatValue(val)">
                                                <div class="relative">
                                                    <div
                                                        class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none">
                                                        <span class="text-gray-500 sm:text-sm">Rp</span>
                                                    </div>
                                                    <input type="text" x-model="val"
                                                        @input="val = formatValue($event.target.value)"
                                                        class="w-36 pl-8 pr-3 py-1.5 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500 text-right">
                                                </div>
                                                <button wire:click="terimaSettlement({{ $order['order_id'] }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="terimaSettlement({{ $order['order_id'] }})"
                                                    class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                                                    Terima
                                                </button>
                                            </div>
                                        @else
                                            <span class="text-xs text-gray-400 italic">Butuh izin monitoring-kasir</span>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-8 text-center text-gray-500">
                                        Semua transaksi pada grup ini sudah di-settle.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
