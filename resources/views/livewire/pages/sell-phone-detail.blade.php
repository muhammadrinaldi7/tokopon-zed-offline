<div x-data="{ showQcModal: false }" class="max-w-7xl mx-auto p-4 md:p-8 space-y-6">

    {{-- ========================================== --}}
    {{-- 1. BANNER UTAMA (Desain Asli) --}}
    {{-- ========================================== --}}
    <div
        class="bg-[#4E44DB] rounded-2xl p-4 md:p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 text-white shadow-md relative overflow-hidden">
        {{-- Tombol Back & Judul --}}
        <div class="flex items-center gap-4 z-10">
            <a href="{{ route('zoffline.sell-phone-history') }}" wire:navigate
                class="bg-black/10 hover:bg-black/20 p-2.5 rounded-xl transition">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div class="flex items-center gap-3">
                <h1 class="text-xl md:text-2xl font-bold tracking-wide">Detail Jual HP Bekas</h1>
                <span class="text-xs bg-light-200 text-neutral-400 font-medium">SPL-{{ $sellPhone->id }}</span>
            </div>
        </div>

        {{-- Badge Status --}}
        <div class="z-10">
            @php
                $statusColors = [
                    'PENDING' => 'bg-amber-100 text-amber-800 border-amber-200',
                    'OFFERED' => 'bg-blue-100 text-blue-800 border-blue-200',
                    'WAITING_FOR_DEVICE' => 'bg-purple-100 text-purple-800 border-purple-200',
                    'INSPECTING' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                    'PAYING' => 'bg-teal-100 text-teal-800 border-teal-200',
                    'COMPLETED' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                    'CANCELLED' => 'bg-rose-100 text-rose-800 border-rose-200',
                ];
                $statusLabels = [
                    'PENDING' => 'Menunggu Taksiran Admin',
                    'OFFERED' => 'Penawaran Tersedia',
                    'REVISED_OFFER' => 'Tawaran Revisi',
                    'WAITING_FOR_DEVICE' => 'Menunggu Pengiriman Fisik',
                    'INSPECTING' => 'Fisik Diinspeksi Admin',
                    'PAYING' => 'Proses Pencairan Dana',
                    'COMPLETED' => 'Transaksi Lunas',
                    'CANCELLED' => 'Dibatalkan',
                ];
            @endphp
            <span
                class="inline-block px-4 py-2.5 text-sm font-bold border rounded-xl {{ $statusColors[$sellPhone->status] ?? 'bg-white text-gray-800' }}">
                {{ $statusLabels[$sellPhone->status] ?? $sellPhone->status }}
            </span>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- 2. KARTU STRUK / RECEIPT --}}
    {{-- ========================================== --}}
    <div class="bg-white border border-neutral-200 shadow-sm rounded-3xl overflow-hidden mt-2">
        {{-- Header Produk --}}
        <div class="p-6 md:p-8 flex items-center justify-between gap-4">
            <div>
                <p class="text-xs font-bold text-indigo-500 uppercase tracking-widest">{{ $sellPhone->phone_brand }}</p>
                <h3 class="text-2xl font-black text-neutral-900">{{ $sellPhone->phone_model }}</h3>
                <p class="text-sm text-neutral-500 mt-1 font-medium">
                    {{ $sellPhone->phone_ram ?? $sellPhone->phone_ram . 'RAM' }} •
                    {{ $sellPhone->phone_storage }} Storage</p>
                @if ($sellPhone->inspections->isNotEmpty())
                    <p class="text-sm text-neutral-500 mt-1 font-medium">
                        IMEI: {{ $sellPhone->inspections->first()->imei }}
                    </p>
                    <button @click="showQcModal = true" type="button" 
                        class="mt-3 text-xs font-bold text-violet-600 bg-violet-50 hover:bg-violet-100 px-3 py-1.5 rounded-lg transition-colors inline-flex items-center gap-1.5 border border-violet-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                        Lihat Hasil QC ({{ $sellPhone->inspections->first()->passed_count }}/{{ $sellPhone->inspections->first()->total_items }} Lulus)
                    </button>
                @endif
            </div>

        </div>

        {{-- Divider Garis Putus-Putus ala Struk --}}
        <div class="relative flex items-center justify-center h-4">
            <div class="absolute w-full border-t-[3px] border-dashed border-neutral-200"></div>
            <div class="absolute -left-3 w-6 h-6 bg-gray-50 rounded-full border border-neutral-200"></div>
            <div class="absolute -right-3 w-6 h-6 bg-gray-50 rounded-full border border-neutral-200"></div>
        </div>

        {{-- Harga --}}
        <div class="p-6 md:p-8">
            {{-- Catatan Nego Harga --}}
            <div class="mb-6">
                <p class="text-xs font-black text-neutral-400 uppercase tracking-widest mb-2">Catatan Nego Harga</p>
                @if (filled(trim((string) $sellPhone->catatan_harga)))
                    <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl">
                        <p class="text-sm font-semibold text-amber-950 whitespace-pre-line">{{ $sellPhone->catatan_harga }}</p>
                    </div>
                @else
                    <p class="text-sm font-medium text-neutral-400">-</p>
                @endif
            </div>

            <p class="text-xs font-black text-neutral-400 uppercase tracking-widest mb-2">Penawaran Harga Toko</p>
            @if ($sellPhone->appraised_value)
                <h2 class="text-4xl font-black text-emerald-600">Rp
                    {{ number_format($sellPhone->appraised_value, 0, ',', '.') }}</h2>
                @if ($sellPhone->is_price_adjusted)
                    <p
                        class="text-xs font-bold text-amber-500 mt-2 bg-amber-50 inline-block px-2 py-1 rounded-md border border-amber-200 flex items-center w-fit gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Nominal disesuaikan oleh Admin
                    </p>
                @endif
            @else
                <h2 class="text-4xl font-black text-neutral-300">Menunggu...</h2>
            @endif
        </div>
    </div>


    {{-- ========================================== --}}
    {{-- 4. AREA AKSI & FLOW --}}
    {{-- ========================================== --}}
    <div class="pt-2">
        @if ($sellPhone->status === 'PENDING')
            <button wire:click="cancel" wire:confirm="Batalkan pengajuan ini?"
                class="w-full py-4 bg-white border border-rose-200 text-rose-500 rounded-2xl font-bold text-sm hover:bg-rose-50 transition shadow-sm">
                Batalkan Pengajuan Ini
            </button>
        @elseif (in_array($sellPhone->status, ['OFFERED', 'REVISED_OFFER']))
            <div class="flex gap-3">
                <button wire:click="cancel" wire:confirm="Tolak tawaran?"
                    class="w-1/3 py-4 bg-white border border-neutral-200 text-neutral-600 rounded-2xl font-bold hover:bg-neutral-50 transition shadow-sm">Tolak</button>
                <button wire:click="acceptOffer" wire:confirm="Terima tawaran?"
                    class="w-2/3 py-4 bg-emerald-500 text-white rounded-2xl font-bold text-lg hover:bg-emerald-600 transition shadow-lg shadow-emerald-500/25">Terima
                    Tawaran</button>
            </div>
        @elseif ($sellPhone->status === 'WAITING_FOR_DEVICE')
            <div class="bg-blue-50 border border-blue-200 rounded-3xl p-6 md:p-8 shadow-sm">
                <p class="font-bold text-blue-900 mb-2">Input Resi Kurir Anda</p>
                <p class="text-sm text-blue-700 mb-6">Kirim HP Anda ke <strong>TokoPun Pusat (Setiabudi)</strong>, lalu
                    masukkan nomor resinya di bawah ini.</p>
                <form wire:submit="submitReceipt" class="flex flex-col sm:flex-row gap-3">
                    <input type="text" wire:model="customerShippingReceipt"
                        class="flex-1 px-4 py-3.5 rounded-xl border border-blue-300 bg-white font-mono text-sm focus:ring-blue-500"
                        placeholder="Ketik Nomor Resi...">
                    <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-8 py-3.5 rounded-xl font-bold transition shadow-md shadow-blue-600/20 shrink-0">Kirim
                        Resi</button>
                </form>
                @error('customerShippingReceipt')
                    <span class="text-xs text-rose-500 font-bold block mt-2">{{ $message }}</span>
                @enderror
            </div>
        @elseif (Auth::user()->hasRole('fl') && $sellPhone->status === 'PAYING')
            <div class="bg-white border border-neutral-200 rounded-3xl p-6 shadow-sm mb-4 text-center">
                <p class="text-teal-600 font-bold text-sm">Pencairan Dana Sedang Diproses</p>
                {{-- <button wire:click="submitComplete"
                    class="w-full py-4 bg-teal-500 text-white rounded-2xl font-bold hover:bg-teal-600 transition shadow-lg shadow-teal-500/25">
                    Tandai Transaksi Selesai
                </button> --}}
            </div>
        @endif
        @if ($sellPhone->payment_receipt_path)
            <div class="mt-4">
                <div class="flex justify-between items-center mb-2">
                    <h4 class="text-sm font-bold text-gray-700">Bukti Pembayaran (Transfer)</h4>
                    <div class="flex items-center gap-2">
                        {{-- Kirim Email Button --}}
                        <button type="button" wire:click="openEmailModal"
                            class="text-blue-600 hover:text-blue-700 font-bold text-xs flex items-center gap-1.5 transition px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 border border-blue-200">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                            Kirim Email
                        </button>

                        {{-- Kirim WA Button (Sesuai Gateway Aktif & Pengaturan) --}}
                        @if (\App\Services\CrmWhatsAppService::isPaymentProofWaEnabled())
                            @if (\App\Services\CrmWhatsAppService::isCrmActive())
                                <button wire:click="sendPaymentReceiptToCrm" wire:loading.attr="disabled"
                                    class="text-teal-600 hover:text-teal-700 font-bold text-xs flex items-center gap-1.5 transition px-3 py-1.5 rounded-lg bg-teal-50 hover:bg-teal-100 border border-teal-200 disabled:opacity-50"
                                    title="Kirim Bukti Pembayaran via CRM WhatsApp Zed Group">
                                    <svg wire:loading.remove wire:target="sendPaymentReceiptToCrm" class="w-4 h-4 text-teal-600" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946C.06 5.348 5.397 0 11.983 0c3.192.001 6.192 1.242 8.447 3.498c2.256 2.255 3.497 5.255 3.497 8.447c-.004 6.585-5.342 11.93-11.93 11.93c-2.002-.001-3.973-.503-5.729-1.457L0 24zm6.59-4.846c1.6.95 3.188 1.449 4.825 1.451c5.436 0 9.86-4.42 9.864-9.858c.002-2.634-1.023-5.11-2.887-6.974c-1.864-1.864-4.341-2.887-6.973-2.889c-5.44 0-9.865 4.42-9.869 9.859c-.001 1.706.469 3.372 1.36 4.866l-.993 3.626l3.71-.973zm11.233-6.17c-.3-.149-1.774-.875-2.046-.974c-.272-.1-.471-.149-.669.149c-.198.299-.768.974-.941 1.173c-.173.199-.347.224-.647.075c-.3-.15-1.266-.466-2.41-1.487c-.89-.794-1.49-1.774-1.664-2.073c-.173-.3-.018-.462.13-.61c.134-.133.298-.348.446-.521c.15-.173.199-.298.298-.497c.099-.198.05-.372-.025-.521c-.075-.149-.669-1.612-.916-2.207c-.242-.579-.487-.501-.669-.51l-.57-.01c-.199 0-.52.074-.792.372c-.272.297-1.04 1.016-1.04 2.479c0 1.462 1.065 2.875 1.213 3.074c.149.198 2.095 3.2 5.076 4.487c.709.306 1.263.489 1.694.626c.712.226 1.36.194 1.872.118c.571-.085 1.774-.726 2.022-1.392c.247-.667.247-1.241.173-1.392c-.074-.15-.272-.249-.571-.398z" />
                                    </svg>
                                    <svg wire:loading wire:target="sendPaymentReceiptToCrm" class="animate-spin w-4 h-4 text-teal-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Kirim WA
                                </button>
                            @else
                                <button wire:click="sendPaymentReceiptToQontak" wire:loading.attr="disabled"
                                    class="text-emerald-600 hover:text-emerald-700 font-bold text-xs flex items-center gap-1.5 transition px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-50"
                                    title="Kirim Bukti Pembayaran via Mekari Qontak">
                                    <svg wire:loading.remove wire:target="sendPaymentReceiptToQontak" class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946C.06 5.348 5.397 0 11.983 0c3.192.001 6.192 1.242 8.447 3.498c2.256 2.255 3.497 5.255 3.497 8.447c-.004 6.585-5.342 11.93-11.93 11.93c-2.002-.001-3.973-.503-5.729-1.457L0 24zm6.59-4.846c1.6.95 3.188 1.449 4.825 1.451c5.436 0 9.86-4.42 9.864-9.858c.002-2.634-1.023-5.11-2.887-6.974c-1.864-1.864-4.341-2.887-6.973-2.889c-5.44 0-9.865 4.42-9.869 9.859c-.001 1.706.469 3.372 1.36 4.866l-.993 3.626l3.71-.973zm11.233-6.17c-.3-.149-1.774-.875-2.046-.974c-.272-.1-.471-.149-.669.149c-.198.299-.768.974-.941 1.173c-.173.199-.347.224-.647.075c-.3-.15-1.266-.466-2.41-1.487c-.89-.794-1.49-1.774-1.664-2.073c-.173-.3-.018-.462.13-.61c.134-.133.298-.348.446-.521c.15-.173.199-.298.298-.497c.099-.198.05-.372-.025-.521c-.075-.149-.669-1.612-.916-2.207c-.242-.579-.487-.501-.669-.51l-.57-.01c-.199 0-.52.074-.792.372c-.272.297-1.04 1.016-1.04 2.479c0 1.462 1.065 2.875 1.213 3.074c.149.198 2.095 3.2 5.076 4.487c.709.306 1.263.489 1.694.626c.712.226 1.36.194 1.872.118c.571-.085 1.774-.726 2.022-1.392c.247-.667.247-1.241.173-1.392c-.074-.15-.272-.249-.571-.398z" />
                                    </svg>
                                    <svg wire:loading wire:target="sendPaymentReceiptToQontak" class="animate-spin w-4 h-4 text-emerald-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Kirim WA
                                </button>
                            @endif
                        @endif
                    </div>
                </div>
                <div class="rounded-xl overflow-hidden border border-gray-200">
                    {{-- Menggunakan Storage::url() untuk memanggil gambar dari folder public --}}
                    <img src="{{ Storage::url($sellPhone->payment_receipt_path) }}" alt="Bukti Pembayaran"
                        class="w-full h-auto object-cover max-w-sm">
                </div>
                <div class="mt-2 text-xs text-gray-500">
                    Dibayarkan menggunakan Rekening Toko: <span
                        class="font-bold">{{ $sellPhone->store_bank_no }}</span>
                </div>
            </div>

            {{-- Modal Kirim Bukti Transfer ke Email --}}
            <div x-data="{ open: @entangle('isEmailModalOpen') }" x-show="open" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center bg-neutral-900/50 backdrop-blur-sm p-4"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0">
                
                <div class="bg-white rounded-3xl p-6 w-full max-w-md shadow-2xl text-left" @click.away="open = false"
                    x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100">
                    
                    <div class="flex justify-between items-center mb-5">
                        <div class="flex items-center gap-2.5">
                            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-neutral-800">Kirim Bukti Transfer</h3>
                                <p class="text-xs text-neutral-400">Ke Email Customer</p>
                            </div>
                        </div>
                        <button @click="open = false" type="button" class="text-neutral-400 hover:text-neutral-600 transition-colors bg-neutral-100 hover:bg-neutral-200 p-2 rounded-full">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>

                    <div class="bg-neutral-50 rounded-2xl p-4 border border-neutral-100 space-y-2 mb-5">
                        <div class="flex justify-between text-xs">
                            <span class="text-neutral-400">No. Transaksi</span>
                            <span class="font-mono font-bold text-neutral-800">SPL-{{ $sellPhone->id }}</span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-neutral-400">Customer</span>
                            <span class="font-bold text-neutral-800">{{ $sellPhone->user->name ?? '-' }}</span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-neutral-400">Unit</span>
                            <span class="font-bold text-neutral-800">{{ $sellPhone->phone_brand }} {{ $sellPhone->phone_model }}</span>
                        </div>
                        <div class="flex justify-between text-xs pt-1 border-t border-neutral-200">
                            <span class="text-neutral-400">Total Ditransfer</span>
                            <span class="font-black text-emerald-600">Rp {{ number_format($sellPhone->appraised_value, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    <div class="space-y-4 mb-6">
                        <div>
                            <label class="block text-[10px] font-black text-neutral-500 uppercase tracking-widest mb-1.5">Alamat Email Customer</label>
                            <input type="email" wire:model="recipientEmail" 
                                class="w-full px-4 py-3 border-2 border-neutral-200 rounded-xl text-sm focus:border-blue-500 focus:outline-none transition-colors" 
                                placeholder="customer@example.com">
                            @error('recipientEmail') <span class="text-xs text-rose-500 mt-1 block font-bold">{{ $message }}</span> @enderror
                            <p class="text-[11px] text-neutral-400 mt-1.5">Bukti transfer asli akan dilampirkan otomatis dalam email.</p>
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <button type="button" @click="open = false" class="w-1/3 py-3 bg-neutral-100 hover:bg-neutral-200 text-neutral-700 font-bold rounded-xl transition-colors text-sm">
                            Batal
                        </button>
                        <button type="button" wire:click="sendPaymentReceiptToEmail" wire:loading.attr="disabled" class="w-2/3 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl transition-colors shadow-lg shadow-blue-600/30 text-sm flex items-center justify-center gap-2 disabled:opacity-50">
                            <svg wire:loading.remove wire:target="sendPaymentReceiptToEmail" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                            <svg wire:loading wire:target="sendPaymentReceiptToEmail" class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>Kirim Email</span>
                        </button>
                    </div>
                </div>
            </div>
        @else
            <p class="text-xs text-gray-400 italic">Bukti pembayaran belum diunggah oleh Admin.</p>
        @endif

        {{-- Info Readonly Resi / Bank Customer --}}
        @if (in_array($sellPhone->status, ['INSPECTING', 'PAYING', 'COMPLETED']))
            <div class="mt-6 text-center bg-white border border-neutral-200 rounded-2xl p-4">

                <p class="text-xs text-neutral-400 font-medium">Customer: <strong
                        class="text-neutral-700">{{ $sellPhone->user->name ?? '-' }}</strong> 
                    @if($sellPhone->salesBy || $this->canEditSales)
                        • Sales:
                        @if($sellPhone->salesBy)
                            <strong class="text-indigo-600">{{ $sellPhone->salesBy->name }} ({{ $sellPhone->salesBy->employee_no ?? '-' }})</strong>
                        @else
                            <strong class="text-neutral-500 italic">Belum ada sales</strong>
                        @endif
                        @if($this->canEditSales)
                            <button type="button" wire:click="openEditSalesModal"
                                class="ml-1.5 inline-flex items-center gap-1 px-2.5 py-0.5 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 text-[10px] font-bold rounded-lg transition-colors">
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                Ubah Sales
                            </button>
                        @endif
                    @endif
                    @php
                        $fallbackBank = $sellPhone->user 
                            ? ($sellPhone->user->bankAccounts->where('is_primary', true)->first() ?? $sellPhone->user->bankAccounts->sortByDesc('id')->first())
                            : null;
                        $displayBankName = $sellPhone->bank_name ?: ($fallbackBank?->bank_name);
                        $displayBankAccNo = $sellPhone->bank_account_number ?: ($fallbackBank?->account_number);
                    @endphp
                    @if($displayBankName && $displayBankAccNo)
                        • Rekening: <strong class="text-neutral-700">{{ $displayBankName }}
                        ({{ $displayBankAccNo }})</strong>
                    @else
                        • Rekening: <strong class="text-neutral-500 italic">Belum diisi</strong>
                        <button type="button" @click="$wire.set('isEditBankOpen', true)" class="ml-2 px-3 py-1 bg-violet-100 text-violet-700 hover:bg-violet-200 text-[10px] font-bold uppercase rounded-lg transition-colors">
                            Isi Rekening
                        </button>
                    @endif
                </p>

            </div>

            {{-- Modal Isi Rekening Bank --}}
            <div x-data="{ open: @entangle('isEditBankOpen') }" x-show="open" x-cloak class="fixed inset-0 z-[100] flex items-center justify-center bg-neutral-900/50 backdrop-blur-sm p-4"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0">
                
                <div class="bg-white rounded-3xl p-6 w-full max-w-md shadow-2xl text-left" @click.away="open = false"
                    x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100">
                    
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-neutral-800">Lengkapi Rekening Bank</h3>
                        <button @click="open = false" type="button" class="text-neutral-400 hover:text-neutral-600 transition-colors bg-neutral-100 hover:bg-neutral-200 p-2 rounded-full">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>

                    <div class="space-y-4 mb-6">
                        <div>
                            <label class="block text-[10px] font-black text-neutral-500 uppercase tracking-widest mb-1.5">Nama Bank</label>
                            <input type="text" wire:model="bank_name" class="w-full px-4 py-3 border-2 border-neutral-200 rounded-xl text-sm focus:border-violet-500 focus:outline-none transition-colors" placeholder="Contoh: BCA / Mandiri / BNI">
                            @error('bank_name') <span class="text-xs text-rose-500 mt-1 block font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-neutral-500 uppercase tracking-widest mb-1.5">Nomor Rekening</label>
                            <input type="number" wire:model="account_number" class="w-full px-4 py-3 border-2 border-neutral-200 rounded-xl text-sm focus:border-violet-500 focus:outline-none transition-colors" placeholder="Contoh: 1234567890">
                            @error('account_number') <span class="text-xs text-rose-500 mt-1 block font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-neutral-500 uppercase tracking-widest mb-1.5">Nama Pemilik Rekening</label>
                            <input type="text" wire:model="account_name" class="w-full px-4 py-3 border-2 border-neutral-200 rounded-xl text-sm focus:border-violet-500 focus:outline-none transition-colors" placeholder="Sesuai buku tabungan">
                            @error('account_name') <span class="text-xs text-rose-500 mt-1 block font-bold">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <button type="button" @click="open = false" class="w-full py-3 bg-neutral-100 hover:bg-neutral-200 text-neutral-700 font-bold rounded-xl transition-colors">
                            Batal
                        </button>
                        <button type="button" wire:click="saveBankInfo" class="w-full py-3 bg-violet-600 hover:bg-violet-700 text-white font-bold rounded-xl transition-colors shadow-lg shadow-violet-600/30">
                            Simpan Data
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </div>
    {{-- ========================================== --}}
    {{-- 3. KONDISI & FOTO UNIT --}}
    {{-- ========================================== --}}
    <div class="bg-white border border-neutral-200 shadow-sm rounded-3xl p-6 md:p-8">
        <h4 class="text-sm font-black text-neutral-800 mb-4 border-b border-neutral-100 pb-3">Kondisi & Bukti Foto</h4>

        <div class="mb-5">
            @if ($sellPhone->minus_desc)
                <ul
                    class="space-y-2 text-sm font-medium text-neutral-600 list-disc list-inside ml-2 marker:text-rose-500">

                    {{-- 1. Pecah dulu berdasarkan titik (. ) untuk memisahkan bagian Catatan Tambahan --}}
                    @foreach (array_filter(explode('. ', $sellPhone->minus_desc)) as $sentence)
                        {{-- 2. Pecah lagi berdasarkan garis vertikal ( | ) untuk memisahkan kategori kondisi --}}
                        @foreach (array_filter(explode(' | ', $sentence)) as $item)
                            @php
                                $cleanItem = trim($item);
                                // Pecah berdasarkan ': ' untuk memisahkan "Nama Kategori" dan "Isi" (Maksimal 2 bagian)
                                $parts = explode(': ', $cleanItem, 2);
                            @endphp

                            <li>
                                {{-- Jika formatnya adalah "Kategori: Isi", tebalkan nama kategorinya --}}
                                @if (count($parts) === 2)
                                    <strong class="text-neutral-800">{{ $parts[0] }}:</strong> {{ $parts[1] }}
                                @else
                                    {{-- Jika tidak ada titik dua (misal kalimat biasa), tampilkan apa adanya --}}
                                    {{ $cleanItem }}
                                @endif
                            </li>
                        @endforeach
                    @endforeach

                </ul>
            @else
                <p class="text-sm font-medium text-emerald-600 bg-emerald-50 px-3 py-2 rounded-lg inline-block">
                    ✅ Mulus Normal / Tidak ada minus
                </p>
            @endif
        </div>

        @php $photos = $sellPhone->getMedia('photos'); @endphp
        @if ($photos->count() > 0)
            <div class="flex overflow-x-auto gap-4 pb-2 snap-x hide-scroll">
                @foreach ($photos as $photo)
                    @php $labelPosisi = $photo->getCustomProperty('label') ?? 'Foto Unit'; @endphp
                    <a href="{{ $photo->getUrl() }}" target="_blank"
                        class="shrink-0 w-32 flex flex-col gap-2 snap-center group">
                        <div
                            class="w-32 h-32 rounded-2xl overflow-hidden border border-neutral-200 bg-neutral-50 relative">
                            <img src="{{ $photo->getUrl() }}"
                                class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                            <div
                                class="absolute inset-0 bg-black/10 opacity-0 group-hover:opacity-100 transition-opacity">
                            </div>
                        </div>
                        <span
                            class="text-xs font-bold text-neutral-500 text-center truncate">{{ $labelPosisi }}</span>
                    </a>
                @endforeach
            </div>
            <style>
                .hide-scroll::-webkit-scrollbar {
                    display: none;
                }
            </style>
        @else
            <p class="text-sm text-neutral-400 italic">Tidak ada foto terlampir.</p>
        @endif
    </div>

{{-- MODAL QC RESULTS --}}
@if ($sellPhone->inspections->isNotEmpty())
<div x-show="showQcModal" style="display: none;"
    class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-6">
    
    {{-- Backdrop --}}
    <div x-transition.opacity.duration.300ms class="absolute inset-0 bg-neutral-900/60 backdrop-blur-sm" @click="showQcModal = false"></div>

    {{-- Modal Content --}}
    <div class="relative bg-white rounded-[2rem] shadow-2xl w-full max-w-2xl max-h-[85vh] flex flex-col overflow-hidden"
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-8 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-8 scale-95" @click.stop>

        {{-- Header --}}
        <div class="flex items-center justify-between p-6 border-b border-neutral-100 bg-neutral-50/50">
            <div>
                <h3 class="text-lg font-black text-neutral-800">Detail Inspeksi QC</h3>
                <p class="text-xs text-neutral-500 font-medium mt-1">Status: <span class="uppercase font-bold {{ $sellPhone->inspections->first()->verdict === 'fail' ? 'text-rose-500' : 'text-emerald-500' }}">{{ $sellPhone->inspections->first()->verdict }}</span></p>
            </div>
            <button @click="showQcModal = false" type="button"
                class="p-2 text-neutral-400 hover:text-rose-500 hover:bg-rose-50 rounded-xl transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                        d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        {{-- Body (Scrollable) --}}
        <div class="p-6 overflow-y-auto">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach ($sellPhone->inspections->first()->checklist_results ?? [] as $item)
                    @php
                        $isOk = ($item['type'] ?? 'boolean') === 'boolean' ? !empty($item['value']) : true;
                    @endphp
                    <div class="flex items-center justify-between p-3 rounded-2xl border {{ $isOk ? 'border-emerald-100 bg-emerald-50/30' : 'border-rose-100 bg-rose-50/50' }}">
                        <span class="text-sm font-bold {{ $isOk ? 'text-neutral-700' : 'text-rose-700' }}">{{ $item['name'] ?? '-' }}</span>
                        @if (($item['type'] ?? 'boolean') === 'boolean')
                            @if ($isOk)
                                <span class="text-emerald-500 bg-white px-2 py-1 rounded-lg text-xs font-black shadow-sm border border-emerald-100">Lulus</span>
                            @else
                                <span class="text-rose-600 bg-white px-2 py-1 rounded-lg text-xs font-black shadow-sm border border-rose-100">Gagal</span>
                            @endif
                        @else
                            <span class="text-neutral-600 font-bold text-sm bg-white px-2 py-1 rounded-lg shadow-sm border border-neutral-100">{{ $item['value'] ?? '-' }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
            
            @if($sellPhone->inspections->first()->inspector_notes)
            <div class="mt-6 bg-neutral-50 rounded-2xl p-4 border border-neutral-100">
                <p class="text-xs font-black text-neutral-400 uppercase tracking-widest mb-2">Catatan Inspektor</p>
                <p class="text-sm font-medium text-neutral-700">{{ $sellPhone->inspections->first()->inspector_notes }}</p>
            </div>
            @endif
        </div>
        
        {{-- Footer --}}
        <div class="p-5 border-t border-neutral-100 bg-neutral-50/50 text-right">
            <button @click="showQcModal = false" type="button" class="px-6 py-2.5 bg-neutral-800 text-white font-bold rounded-xl shadow-sm hover:bg-neutral-900 transition-colors">Tutup</button>
        </div>
    </div>
</div>
@endif

{{-- MODAL UBAH TENAGA PENJUAL (SALES) --}}
@if ($showEditSalesModal)
    <div class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-neutral-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden border border-neutral-100 max-h-[90vh] flex flex-col"
            @click.outside="$wire.closeEditSalesModal()">
            {{-- Header --}}
            <div class="p-5 bg-gradient-to-r from-indigo-50 to-blue-50 border-b border-indigo-100/60 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-md shadow-indigo-600/20">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-neutral-900">Ubah Tenaga Penjual (Sales)</h3>
                        <p class="text-xs text-neutral-500 font-medium">Transaksi: <span class="font-mono font-bold text-indigo-700">SPL-{{ $sellPhone->id }}</span></p>
                    </div>
                </div>
                <button wire:click="closeEditSalesModal" type="button" class="text-neutral-400 hover:text-neutral-600 transition p-1">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Body Content --}}
            <div class="p-6 space-y-4 overflow-y-auto">
                {{-- Info Transaksi Singkat --}}
                <div class="bg-neutral-50 rounded-xl p-3.5 border border-neutral-200/70 text-xs grid grid-cols-2 gap-2">
                    <div>
                        <span class="text-neutral-400 block font-medium">Cabang / BU:</span>
                        <span class="font-bold text-neutral-800">{{ $sellPhone->branch->name ?? ($sellPhone->handledBy?->branch?->name ?? 'Semua Cabang') }} ({{ $sellPhone->businessUnit->code ?? ($sellPhone->businessUnit->name ?? '-') }})</span>
                    </div>
                    <div>
                        <span class="text-neutral-400 block font-medium">Ditangani Oleh:</span>
                        <span class="font-bold text-neutral-800">{{ $sellPhone->handledBy->name ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-neutral-400 block font-medium">Sales Saat Ini:</span>
                        <span class="font-bold text-indigo-700">{{ $sellPhone->salesBy->name ?? 'Belum ada sales' }}</span>
                        @if($sellPhone->salesBy?->employee_no)
                            <span class="text-neutral-400 font-mono text-[10px]">({{ $sellPhone->salesBy->employee_no }})</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-neutral-400 block font-medium">Status:</span>
                        <span class="inline-flex items-center gap-1 font-bold text-emerald-600">
                            Transaksi Lunas (COMPLETED)
                        </span>
                    </div>
                </div>

                {{-- Form Pilih Sales Baru --}}
                <div>
                    <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-2">
                        Pilih Tenaga Penjual Baru <span class="text-red-500">*</span>
                    </label>

                    {{-- Search Input --}}
                    <div class="relative mb-2">
                        <input type="text" wire:model.live.debounce.250ms="searchNewSales"
                            class="w-full pl-9 pr-4 py-2 bg-neutral-50 border border-neutral-200 rounded-xl text-xs font-medium text-neutral-800 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition"
                            placeholder="Cari nama atau NIK sales...">
                        <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    {{-- Sales List Box --}}
                    <div class="max-h-48 overflow-y-auto border border-neutral-200 rounded-xl divide-y divide-neutral-100 bg-white shadow-inner">
                        @forelse ($this->availableSalesList as $sales)
                            <button type="button" wire:click="selectNewSales({{ $sales->id }})"
                                class="w-full text-left px-3.5 py-2.5 flex items-center justify-between text-xs transition {{ $selectedNewSalesId == $sales->id ? 'bg-indigo-50/90 text-indigo-900 font-bold border-l-4 border-indigo-600' : 'hover:bg-neutral-50 text-neutral-700 font-medium' }}">
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <span>{{ $sales->name }}</span>
                                        @if ($sellPhone->sales_id == $sales->id)
                                            <span class="text-[9px] bg-neutral-200 text-neutral-700 px-1.5 py-0.5 rounded font-normal">(Saat Ini)</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-neutral-400 font-mono mt-0.5">
                                        {{ $sales->employee_no ?? 'No NIK' }} &bull; {{ $sales->branch->name ?? 'Semua Cabang' }}
                                    </div>
                                </div>
                                @if ($selectedNewSalesId == $sales->id)
                                    <svg class="w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                @endif
                            </button>
                        @empty
                            <div class="p-4 text-center text-xs text-neutral-400">
                                Tidak ada tenaga penjual yang cocok.
                            </div>
                        @endforelse
                    </div>
                    @error('selectedNewSalesId')
                        <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Catatan Alasan Perubahan (Opsional) --}}
                <div>
                    <label class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        Catatan Perubahan (Opsional)
                    </label>
                    <input type="text" wire:model="editSalesNotes"
                        class="w-full px-3.5 py-2 border border-neutral-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 outline-none transition"
                        placeholder="Contoh: Koreksi input salah sales oleh kasir">
                    @error('editSalesNotes')
                        <span class="text-xs text-red-500 font-medium mt-1 block">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Riwayat Perubahan Sales (Audit Trail) --}}
                @if ($sellPhone->relationLoaded('salesLogs') && $sellPhone->salesLogs->count() > 0)
                    <div class="border-t border-neutral-200/80 pt-4 mt-2">
                        <h4 class="text-xs font-bold text-neutral-800 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Riwayat Perubahan Sales ({{ $sellPhone->salesLogs->count() }})
                        </h4>
                        <div class="space-y-2 max-h-44 overflow-y-auto pr-1">
                            @foreach ($sellPhone->salesLogs as $log)
                                <div class="p-2.5 bg-neutral-50 rounded-xl border border-neutral-200/70 text-xs">
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <span class="text-neutral-500 font-mono text-[10px]">{{ $log->created_at->format('d/m/Y H:i') }}</span>
                                        <span class="text-[10px] text-neutral-400">oleh <strong class="text-neutral-700">{{ $log->changedBy->name ?? 'Sistem' }}</strong></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 font-medium text-neutral-800 flex-wrap">
                                        <span class="text-neutral-500 line-through">{{ $log->previousSales->name ?? 'Tanpa Sales' }}</span>
                                        <span class="text-neutral-400 font-bold">➔</span>
                                        <span class="font-bold text-indigo-700">{{ $log->newSales->name ?? '-' }}</span>
                                    </div>
                                    @if ($log->notes)
                                        <div class="mt-1 text-[11px] text-neutral-600 italic bg-white p-1.5 rounded border border-neutral-100">
                                            "{{ $log->notes }}"
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- Footer Actions --}}
            <div class="p-4 bg-neutral-50 border-t border-neutral-100 flex items-center justify-end gap-2.5 shrink-0">
                <button wire:click="closeEditSalesModal" type="button"
                    class="px-4 py-2 text-xs font-bold text-neutral-600 bg-white border border-neutral-200 rounded-xl hover:bg-neutral-100 transition">
                    Batal
                </button>
                <button wire:click="updateSalesperson" wire:loading.attr="disabled" type="button"
                    class="px-5 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-md shadow-indigo-600/20 transition flex items-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed">
                    <svg wire:loading wire:target="updateSalesperson" class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span wire:loading.remove wire:target="updateSalesperson">Simpan Perubahan</span>
                    <span wire:loading wire:target="updateSalesperson">Menyimpan...</span>
                </button>
            </div>
        </div>
    </div>
@endif

</div>
