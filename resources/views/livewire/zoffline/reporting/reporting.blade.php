<div class="{{ $inAdminWorkspace ? 'space-y-5' : 'max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5' }}"
    x-data="{
        q: '',
        cat: 'all',
        match(title, desc, group) {
            if (this.cat !== 'all' && this.cat !== group) return false;
            const s = this.q.trim().toLowerCase();
            if (!s) return true;
            return title.toLowerCase().includes(s) || desc.toLowerCase().includes(s);
        },
        showSection(group) {
            return this.cat === 'all' || this.cat === group;
        }
    }">

    {{-- Top Control Bar: Heading + Search + Category Filter Tabs --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Pusat Laporan &amp; Analitik</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                    Akses seluruh rekapitulasi penjualan, stok, kasir, garansi, dan audit operasional.
                </p>
            </div>

            <div class="relative w-full md:w-72 shrink-0">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                </svg>
                <input type="text" x-model="q" placeholder="Cari nama laporan..."
                    class="w-full pl-9 pr-8 py-2 bg-slate-50 hover:bg-slate-100/80 focus:bg-white border border-slate-200 focus:border-[#1c69d4] rounded-xl text-xs sm:text-sm text-slate-800 placeholder-slate-400 outline-none focus:ring-2 focus:ring-[#1c69d4]/15 transition-all" />
                <button type="button" x-show="q !== ''" x-cloak @click="q = ''"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer" aria-label="Hapus pencarian">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pt-1 border-t border-slate-100">
            @php
                $reportTabs = [
                    'all' => 'Semua Laporan',
                    'sales' => 'Penjualan & Marketing',
                    'stock' => 'Stok & Produk',
                    'finance' => 'Kasir & Pembayaran',
                    'ops' => 'Garansi & Operasional',
                ];
            @endphp
            @foreach ($reportTabs as $tabKey => $tabLabel)
                <button type="button" @click="cat = '{{ $tabKey }}'"
                    :class="cat === '{{ $tabKey }}'
                        ? 'bg-[#1c69d4] text-white border-[#1c69d4] shadow-xs'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50 hover:text-slate-900'"
                    class="px-3.5 py-1.5 rounded-xl border text-xs font-semibold whitespace-nowrap transition-all cursor-pointer shrink-0">
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- Section 1: Penjualan & Marketing --}}
    <section x-show="showSection('sales')" class="space-y-3">
        <div class="flex items-center justify-between px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Penjualan &amp; Marketing</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
            <div wire:click="navigateToSales"
                x-show="match('Laporan Penjualan', 'Rekapitulasi transaksi penjualan harian dan bulanan', 'sales')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] text-[#1c69d4] flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Penjualan</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Rekapitulasi transaksi penjualan per cabang, metode bayar, dan periode.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            @can('sales-management')
                <div wire:click="navigateToSalesManagement"
                    x-show="match('Penjualan Management', 'Laporan penjualan bersih HPP riil rata-rata dan analisa margin laba', 'sales')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Penjualan Management</h3>
                            <span class="px-1.5 py-0.2 rounded-md bg-purple-50 border border-purple-200/80 text-purple-700 text-[9.5px] font-bold">Management</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Penjualan bersih, HPP riil/rata-rata, dan analisa margin laba.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('laporan-penjualan-perproyek')
                <div wire:click="navigateToSalesProject"
                    x-show="match('Penjualan Per Proyek', 'Matriks pivot ringkasan performa penjualan harian per kategori proyek', 'sales')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Penjualan Per Proyek</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Matriks pivot ringkasan performa penjualan harian per kategori proyek.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('laporan-sales-order')
                <div wire:click="navigateToSalesOrder"
                    x-show="match('Laporan Sales Order (SO)', 'Pantau SO outstanding dan sisa piutang DP', 'sales')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Sales Order (SO)</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Pantau SO outstanding dan sisa piutang DP pelanggan.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            <div wire:click="navigateToAccountManager"
                x-show="match('Laporan Account Marketing', 'Analisis efektivitas promo Instagram sebelum vs selama promo', 'sales')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Account Marketing</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Analisis efektivitas promo Instagram: sebelum vs selama promo.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToPromo"
                x-show="match('Laporan Promo', 'Efektivitas promo dan diskon', 'sales')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-500 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Promo</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Efektivitas penggunaan promo, voucher, dan diskon toko.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToStaff"
                x-show="match('Report Sales Staff', 'Kinerja penjualan per Staff atau Sales', 'sales')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Report Sales / Staff</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Kinerja dan kontribusi penjualan per staff atau sales.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>
        </div>
    </section>

    {{-- Section 2: Stok, Produk & Pembelian --}}
    <section x-show="showSection('stock')" class="space-y-3">
        <div class="flex items-center justify-between px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Stok, Produk &amp; Pembelian</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
            <div wire:click="navigateToStock"
                x-show="match('Laporan Stok (Rekap)', 'Ketersediaan barang secara umum', 'stock')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Stok (Rekap)</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Ketersediaan stok barang secara umum di seluruh gudang.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToLaporanStok"
                x-show="match('Stok by Serial Number (SN)', 'Detail stok per Serial Number IMEI', 'stock')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Stok by Serial Number (SN)</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Rincian stok fisik per unit Serial Number / IMEI.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToProducts"
                x-show="match('Kinerja Produk', 'Analisis produk paling laku', 'stock')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Kinerja Produk</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Analisis produk terlaris dan pergerakan item.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToBrandCapital"
                x-show="match('Modal & Persediaan Merek', 'Stock Piutang Saldo LDU Hutang Accurate Modal vs Target Purchase SJU', 'stock')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Modal &amp; Persediaan Merek</h3>
                        <span class="px-1.5 py-0.2 rounded-md bg-teal-50 border border-teal-200/80 text-teal-700 text-[9.5px] font-bold">SJU · Accurate</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Stock, Piutang, Saldo, LDU, Hutang Accurate, dan Modal vs Target Purchase.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            <div wire:click="navigateToLaporanPembelian"
                x-show="match('Laporan Pembelian (Buyback)', 'Data pembelian barang dari pelanggan Tukar Tambah dan Jual HP', 'stock')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Pembelian (Buyback)</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Data pembelian barang dari pelanggan (Tukar Tambah &amp; Jual HP).</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            @can('cek-unit-rentang-harga')
                <div wire:click="navigateToLaporanUnitHarga"
                    x-show="match('Cek Unit Rentang Harga', 'Cari unit stok Serial Number berdasarkan budget rentang harga tertentu', 'stock')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] text-[#1c69d4] flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Cek Unit Rentang Harga</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Cari unit stok Serial Number berdasarkan budget atau rentang harga.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @if (auth()->user()?->hasRole(['admin', 'superadmin']))
                <div wire:click="navigateToKoreksiMinusUnit"
                    x-show="match('Koreksi Catatan Minus Unit Available', 'Lihat edit export import minus_desc catatan minus unit SN Available sell phone', 'stock')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Koreksi Catatan Minus Unit Available</h3>
                            <span class="px-1.5 py-0.2 rounded-md bg-indigo-50 border border-indigo-200/80 text-indigo-700 text-[9.5px] font-bold">Admin</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Lihat, edit, export &amp; import perbaikan catatan minus (minus_desc) unit SN Available.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endif
        </div>
    </section>

    {{-- Section 3: Kasir & Pembayaran --}}
    <section x-show="showSection('finance')" class="space-y-3">
        <div class="flex items-center justify-between px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Kasir &amp; Pembayaran</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
            <div wire:click="navigateToInvoiceReport"
                x-show="match('Laporan Pembayaran', 'Ringkasan pembayaran pelanggan', 'finance')"
                class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Pembayaran</h3>
                    <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Ringkasan pembayaran pelanggan per metode &amp; rekening.</p>
                </div>
                <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
            </div>

            @can('closing-kasir-report')
                <div wire:click="navigateToClosingKasir"
                    x-show="match('Closing Kasir', 'Riwayat shift dan setoran kasir', 'finance')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Closing Kasir</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Riwayat shift, selisih kas, dan setoran kasir harian.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('report-monitoring-kasir')
                <div wire:click="navigateToMonitoringKasirReport"
                    x-show="match('Laporan Monitoring Kasir', 'Riwayat setoran settlement per kasir', 'finance')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Monitoring Kasir</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Riwayat setoran dan settlement per kasir.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('laporan-cancel-order')
                <div wire:click="navigateToCancellation"
                    x-show="match('Laporan Pembatalan', 'Performa kasir dan histori order batal', 'finance')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Pembatalan</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Performa kasir dan histori transaksi yang dibatalkan.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan
        </div>
    </section>

    {{-- Section 4: Garansi, Retur & Kendala Operasional --}}
    <section x-show="showSection('ops')" class="space-y-3">
        <div class="flex items-center justify-between px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Garansi, Retur &amp; Kendala Operasional</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
            @can('laporan-garansi')
                <div wire:click="navigateToWarranty"
                    x-show="match('Laporan Aktivasi Garansi', 'Pantau performa promotor inspektur garansi', 'ops')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Aktivasi Garansi</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Pantau performa promotor/inspektur aktivasi garansi unit.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>

                <div wire:click="navigateToReturnReport"
                    x-show="match('Laporan Retur', 'Pantau dan kontrol barang klaim retur', 'ops')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-fuchsia-50 text-fuchsia-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Retur</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Pantau dan kontrol barang hasil klaim retur pelanggan.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('manage-orders')
                <div wire:click="navigateToOrderIssues"
                    x-show="match('Laporan Kendala Pesanan', 'Pantau tindak lanjuti rekap catatan kendala transaksi pesanan', 'ops')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Kendala Pesanan</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Rekap dan tindak lanjut seluruh catatan kendala pesanan pelanggan.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('manage-trade-in')
                <div wire:click="navigateToSellPhoneIssues"
                    x-show="match('Kendala Penjualan HP', 'Pantau tindak lanjuti catatan kendala penjualan HP bekas salah norek nominal QC', 'ops')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Kendala Penjualan HP</h3>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Catatan kendala buyback HP bekas (salah norek, nominal, QC, dll).</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan

            @can('view-message-logs')
                <div wire:click="navigateToMessageLogs"
                    x-show="match('Laporan Pesan WA & Email', 'Tracking status terkirim is_sent riwayat pengiriman struk bukti bayar', 'ops')"
                    class="group bg-white rounded-2xl border border-slate-200/80 hover:border-[#1c69d4]/50 p-4 flex items-start gap-3.5 cursor-pointer shadow-2xs hover:shadow-md transition-all">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <h3 class="text-sm font-bold text-slate-900 group-hover:text-[#1c69d4] transition-colors truncate">Laporan Pesan WA &amp; Email</h3>
                            <span class="px-1.5 py-0.2 rounded-md bg-emerald-50 border border-emerald-200/80 text-emerald-700 text-[9.5px] font-bold">Tracking WA</span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5 line-clamp-2 leading-relaxed">Tracking status terkirim (is_sent), riwayat struk/bukti bayar, &amp; isi pesan.</p>
                    </div>
                    <svg class="w-4 h-4 text-slate-300 group-hover:text-[#1c69d4] group-hover:translate-x-0.5 transition-all shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            @endcan
        </div>
    </section>
</div>
