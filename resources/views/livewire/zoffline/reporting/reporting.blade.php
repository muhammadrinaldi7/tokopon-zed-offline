<div class="min-h-[calc(100vh-120px)] flex flex-col items-center justify-center w-full px-4 sm:px-6 lg:px-8 py-6">
    <div class="max-w-7xl mx-auto w-full mb-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-2">Pusat Laporan</h1>
        <p class="text-gray-500">Lihat semua data dan laporan aktivitas toko</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 max-w-7xl mx-auto gap-6 w-full">
        <!-- Card 1: Penjualan -->
        <div wire:click="navigateToSales"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-blue-50 flex items-center justify-center text-blue-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Penjualan</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Rekapitulasi transaksi penjualan</p>
            </div>
        </div>

        <!-- Card: Laporan Account Marketing -->
        <div wire:click="navigateToAccountManager"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-indigo-100">
            <div class="rounded-full w-16 h-16 bg-indigo-50 flex items-center justify-center text-indigo-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Account Marketing</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Analisis efektivitas promo Instagram: sebelum vs selama promo</p>
            </div>
        </div>

        <!-- Card: Penjualan Management -->
        @can('sales-management')
            <div wire:click="navigateToSalesManagement"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-purple-100">
                <div class="flex items-center justify-between">
                    <div class="rounded-full w-16 h-16 bg-purple-50 flex items-center justify-center text-purple-600">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                    <span
                        class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-purple-100 text-purple-800">Management</span>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Penjualan Management</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Laporan penjualan bersih, HPP riil/rata-rata, dan
                        analisa margin laba.</p>
                </div>
            </div>
        @endcan

        <!-- Card: Penjualan Per Proyek -->
        @can('laporan-penjualan-perproyek')
            <div wire:click="navigateToSalesProject"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-sky-100">
                <div class="rounded-full w-16 h-16 bg-sky-50 flex items-center justify-center text-sky-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M3 10h18M3 14h18m-9-4v8m-7 4h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Penjualan Per Proyek</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Matriks pivot ringkasan performa penjualan harian
                        per kategori proyek.</p>
                </div>
            </div>
        @endcan

        <!-- Card: Modal & Persediaan Merek (SJU) -->
        <div wire:click="navigateToBrandCapital"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-teal-100">
            <div class="flex items-center justify-between">
                <div class="rounded-full w-16 h-16 bg-teal-50 flex items-center justify-center text-[#1B5670]">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-teal-100 text-[#1B5670]">SJU · Accurate</span>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Modal & Persediaan Merek</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Stock, Piutang, Saldo, LDU, Hutang Accurate, Modal vs Target Purchase.</p>
            </div>
        </div>

        <!-- Card 2: Stok -->
        <div wire:click="navigateToStock"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-green-50 flex items-center justify-center text-green-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Stok</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Ketersediaan barang secara umum</p>
            </div>
        </div>

        <!-- Card 3: Promo -->
        <div wire:click="navigateToPromo"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-red-50 flex items-center justify-center text-red-500">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Promo</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Efektivitas promo dan diskon</p>
            </div>
        </div>

        <!-- Card: Laporan Pembelian -->
        <div wire:click="navigateToLaporanPembelian"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-emerald-50 flex items-center justify-center text-emerald-500">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Pembelian</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Data pembelian barang dari pelanggan (Tukar Tambah
                    & Jual HP).</p>
            </div>
        </div>

        <!-- Card 4: Kinerja Produk -->
        <div wire:click="navigateToProducts"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-purple-50 flex items-center justify-center text-purple-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Kinerja Produk</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Analisis produk paling laku</p>
            </div>
        </div>

        <!-- Card 5: Stok by SN -->
        <div wire:click="navigateToLaporanStok"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-orange-50 flex items-center justify-center text-orange-500">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm14 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Stok by SN</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Detail stok per Serial Number</p>
            </div>
        </div>

        <!-- Card: Cek Unit Rentang Harga -->
        @can('cek-unit-rentang-harga')
            <div wire:click="navigateToLaporanUnitHarga"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-blue-100">
                <div class="rounded-full w-16 h-16 bg-blue-50 flex items-center justify-center text-[#1c69d4]">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Cek Unit Rentang Harga</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Cari unit stok Serial Number berdasarkan budget/rentang harga tertentu</p>
                </div>
            </div>
        @endcan

        <!-- Card 6: Report Sales -->
        <div wire:click="navigateToStaff"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-indigo-50 flex items-center justify-center text-indigo-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Report Sales</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Kinerja penjualan per Staff/Sales</p>
            </div>
        </div>

        <!-- @can('laba-rugi')
            <div wire:click="navigateToIncomeStatement"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-indigo-50 flex items-center justify-center text-indigo-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Report Laba rugi</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Ringkasan laba kotor</p>
                </div>
            </div>

            <!-- New Profit Report -->
            <div wire:click="navigateToProfitReport"
                class="w-full h-64 bg-gradient-to-br from-blue-600 to-blue-800 rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out text-white">
                <div class="rounded-full w-16 h-16 bg-blue-500/30 flex items-center justify-center text-white">
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-white">Laba Bersih Transaksi</h2>
                    <p class="text-blue-100 text-sm mt-2 line-clamp-2">Analisis Net Profit & HPP per Invoice</p>
                </div>
            </div>
        @endcan -->

        @can('closing-kasir-report')
            <!-- Card 8: Closing Kasir -->
            <div wire:click="navigateToClosingKasir"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-rose-50 flex items-center justify-center text-rose-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Closing Kasir</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Riwayat shift dan setoran kasir</p>
                </div>
            </div>
        @endcan

        @can('report-monitoring-kasir')
            <!-- Card: Monitoring Kasir Report -->
            <div wire:click="navigateToMonitoringKasirReport"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-blue-50 flex items-center justify-center text-blue-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Monitoring Kasir</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Riwayat setoran settlement per kasir</p>
                </div>
            </div>
        @endcan

        <div wire:click="navigateToInvoiceReport"
            class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
            <div class="rounded-full w-16 h-16 bg-indigo-50 flex items-center justify-center text-indigo-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
            <div>
                <h2 class="text-xl font-bold text-gray-800">Laporan Pembayaran</h2>
                <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Ringkasan pembayaran pelanggan</p>
            </div>
        </div>

        @can('laporan-cancel-order')
            <div wire:click="navigateToCancellation"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-red-50 flex items-center justify-center text-red-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Pembatalan</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Performa kasir dan histori order batal</p>
                </div>
            </div>
        @endcan

        @can('laporan-sales-order')
            <div wire:click="navigateToSalesOrder"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-blue-50 flex items-center justify-center text-blue-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Sales Order</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Pantau SO outstanding dan sisa piutang DP</p>
                </div>
            </div>
        @endcan

        @can('laporan-garansi')
            <div wire:click="navigateToWarranty"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-teal-50 flex items-center justify-center text-teal-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Aktivasi Garansi</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Pantau performa promotor/inspektur garansi</p>
                </div>
            </div>

            <div wire:click="navigateToReturnReport"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-fuchsia-50 flex items-center justify-center text-fuchsia-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Retur</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Pantau dan kontrol barang klaim retur</p>
                </div>
            </div>
        @endcan

        @can('manage-orders')
            <div wire:click="navigateToOrderIssues"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-rose-50 flex items-center justify-center text-rose-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Kendala Pesanan</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Pantau, tindak lanjuti, dan rekap seluruh catatan
                        kendala transaksi pesanan pelanggan.</p>
                </div>
            </div>
        @endcan

        @can('manage-trade-in')
            <div wire:click="navigateToSellPhoneIssues"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out">
                <div class="rounded-full w-16 h-16 bg-amber-50 flex items-center justify-center text-amber-600">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                            d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Kendala Penjualan HP</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Pantau dan tindak lanjuti catatan kendala
                        penjualan HP bekas (salah norek, nominal, QC, dll).</p>
                </div>
            </div>
        @endcan

        {{-- Card: Laporan Pesan (WA & Email) --}}
        @can('view-message-logs')
            <div wire:click="navigateToMessageLogs"
                class="w-full h-64 bg-white rounded-2xl relative flex flex-col justify-between overflow-hidden p-6 lg:p-8 group cursor-pointer shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all duration-200 ease-out border border-emerald-100">
                <div class="flex items-center justify-between">
                    <div class="rounded-full w-16 h-16 bg-emerald-50 flex items-center justify-center text-emerald-600">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                        </svg>
                    </div>
                    <span class="px-2.5 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800">Tracking is_sent</span>
                </div>
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Laporan Pesan WA & Email</h2>
                    <p class="text-neutral-500 text-sm mt-2 line-clamp-2">Tracking status terkirim (is_sent), riwayat pengiriman struk/bukti bayar, dan rincian konten pesan yang dikirim.</p>
                </div>
            </div>
        @endcan

    </div>
</div>
