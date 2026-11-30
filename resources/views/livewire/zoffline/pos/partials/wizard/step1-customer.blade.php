<div>
    <div class="mb-6 px-2 flex justify-between items-start">
        <div>
            <div class="flex gap-2 items-center">
                <div class="rounded-full w-8 h-8 bg-[#DFE7FF] flex items-center justify-center text-black">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-auto" viewBox="0 0 24 24">
                        <path d="M0 0h24v24H0z" fill="none" />
                        <g fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                            stroke-width="1.2">
                            <path d="M14.5 10.5a2.5 2.5 0 1 1-5 0a2.5 2.5 0 0 1 5 0" />
                            <path
                                d="M16 3.5c2.48 0 4.19.384 5.133.676c.543.169.867.683.867 1.251v9.755c0 1.115-1.228 1.954-2.324 1.748c-.94-.178-2.165-.32-3.676-.32c-4.75 0-5.89 1.805-12.855.27A1.47 1.47 0 0 1 2 15.437V5.421c0-.976.92-1.687 1.878-1.497C10.197 5.177 11.421 3.5 16 3.5" />
                            <path
                                d="M2 7.5c1.951 0 3.705-1.595 3.929-3.246M18.5 4c0 2.04 1.765 3.969 3.5 3.969m0 5.531c-1.9 0-3.74 1.31-3.898 3.098M6 16.996a4 4 0 0 0-4-4m17 6.737a18.5 18.5 0 0 0-3-.233c-4.294 0-5.638 1.66-11 .703" />
                        </g>
                    </svg>
                </div>
                <p class="text-sm text-neutral-500">Transaksi Penjualan</p>
            </div>
            <h1 class="text-3xl font-semibold  text-neutral-800 mt-4">Siapa Pelanggan Anda Hari ini?</h1>
        </div>
        <div class="flex items-center gap-3">
            @if ($this->activeShift)
                <a href="{{ route('zoffline.pos.closing-kasir') }}"
                    class="p-4  bg-red-100 text-red-700 hover:bg-red-200 rounded-full  flex items-center gap-2 transition-all shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-auto" viewBox="0 0 24 24">
                        <path d="M0 0h24v24H0z" fill="none" />
                        <path fill="currentColor"
                            d="M17 9V7c0-2.8-2.2-5-5-5S7 4.2 7 7v2c-1.7 0-3 1.3-3 3v7c0 1.7 1.3 3 3 3h10c1.7 0 3-1.3 3-3v-7c0-1.7-1.3-3-3-3M9 7c0-1.7 1.3-3 3-3s3 1.3 3 3v2H9zm4.1 8.5l-.1.1V17c0 .6-.4 1-1 1s-1-.4-1-1v-1.4c-.6-.6-.7-1.5-.1-2.1s1.5-.7 2.1-.1c.6.5.7 1.5.1 2.1" />
                    </svg>


                </a>
            @else
                <a href="{{ route('zoffline.pos.open-shift') }}"
                    class="p-4 bg-emerald-100 text-emerald-700 hover:bg-emerald-200 rounded-full flex items-center gap-2 transition-all shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-auto" viewBox="-5 -2 24 24">
                        <path d="M-5 -2h24v24H-5z" fill="none" />
                        <path fill="currentColor"
                            d="M12 5h-2a3 3 0 1 0-6 0v5h8a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2V5a5 5 0 1 1 10 0M7 17a2 2 0 1 0 0-4a2 2 0 0 0 0 4" />
                    </svg>
                </a>
            @endif
            @can('piutang-penjualan')
                <button wire:click="openPiutang"
                    class="p-4 bg-violet-100 text-violet-700 hover:bg-violet-200 rounded-full flex items-center gap-2 transition-all shadow-sm"
                    title="Lunas Piutang">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-auto" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
                    </svg>
                </button>
            @endcan
            @if (strtolower(Auth::user()?->getActiveBusinessUnit()?->code ?? '') === 'second')
                <button wire:click="openTradeInModal"
                    class="relative p-4 bg-indigo-100 text-indigo-700 hover:bg-indigo-200 rounded-full flex items-center gap-2 transition-all shadow-sm cursor-pointer"
                    title="Tarik Trade-In (GSK)">
                    <svg class="w-5 h-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                    </svg>
                    @if ($this->readyTradeInList->count() > 0)
                        <span class="absolute -top-1 -right-1 min-w-5 h-5 px-1 bg-indigo-600 text-white text-[10px] font-black rounded-full flex items-center justify-center shadow">
                            {{ $this->readyTradeInList->count() }}
                        </span>
                    @endif
                </button>
            @endif
            <button wire:click="openSoList"
                class="p-4 bg-blue-100 text-blue-700 hover:bg-blue-200 rounded-full flex items-center gap-2 transition-all shadow-sm"
                title="Faktur Pesanan (SO)">
                <svg class="w-5 h-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
            </button>
            <button wire:click="openDraft"
                class="p-4 bg-amber-200 text-amber-700 hover:bg-amber-300 rounded-full flex items-center gap-2 transition-all shadow-sm"
                title="Draft">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-auto" viewBox="0 0 24 24">
                    <path d="M0 0h24v24H0z" fill="none" />
                    <path fill="currentColor" d="M13 12H7v-2h6zm4-4H7V6h10z" />
                    <path fill="currentColor"
                        d="M21 13h2v9H1v-9h2V2h18zM5 13h3.901l.194.751a3.001 3.001 0 0 0 5.81 0L15.1 13H19V4H5z" />
                </svg>
            </button>
        </div>
    </div>

    @if ($loadedTradeInSellPhoneId && $tradeInInfo)
        <div class="mb-6 bg-linear-to-r from-indigo-600 to-purple-600 text-white rounded-2xl p-4 shadow-lg flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="bg-white/20 p-2.5 rounded-xl shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                    </svg>
                </div>
                <div>
                    <h3 class="font-black text-base leading-tight">Mode Trade-In Aktif — Kredit Rp {{ number_format($tradeInAmount, 0, ',', '.') }}</h3>
                    <p class="text-xs text-indigo-100 mt-0.5">
                        HP Lama: <strong>{{ $tradeInInfo['phone_model'] }}</strong> (IMEI: <span class="font-mono">{{ $tradeInInfo['imei'] }}</span>)
                    </p>
                </div>
            </div>
            <button type="button" wire:click="clearLoadedTradeIn"
                class="px-3.5 py-1.5 bg-white/15 hover:bg-white/25 text-white text-xs font-bold rounded-xl transition cursor-pointer self-start sm:self-center">
                Lepas Trade-In
            </button>
        </div>
    @endif

    @if ($isPiutangSettlement)
        <div
            class="mb-6 bg-violet-600 text-white rounded-xl p-4 shadow-lg border border-violet-500 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="bg-white/20 p-2 rounded-lg">
                    <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <div>
                    <h3 class="font-bold text-lg leading-tight">Mode Pelunasan Piutang</h3>
                    <p class="text-sm text-violet-100">Menyelesaikan tagihan Piutang. Data Customer dan Item tidak dapat
                        diubah.</p>
                </div>
            </div>
        </div>
    @endif

    <div class="bg-white rounded-3xl shadow-sm p-8 md:p-10">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            {{-- Customer Name/Search Input --}}
            <div class="relative md:col-span-1" x-data="{ showDropdown: false }" @click.outside="showDropdown = false">
                <label class="block text-xs lg:text-sm  text-gray-700 mb-3 font-semibold uppercase tracking-widest">1.
                    Cari Nama /
                    No
                    Telpon</label>
                <div
                    class="relative flex items-center bg-neutral-50/80 border-2 border-neutral-200 rounded-xl min-h-[56px] transition-all hover:border-neutral-300 focus-within:border-[#1c69d4] focus-within:bg-white focus-within:ring-4 focus-within:ring-[#1c69d4]/10">

                    {{-- Icon User (Kiri) --}}
                    <span class="absolute left-5 text-gray-400 pointer-events-none">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 24 24">
                            <path d="M0 0h24v24H0z" fill="none" />
                            <path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"
                                stroke-width="1.5"
                                d="M19.523 21.99H4.488c-1.503 0-2.663-1.134-2.466-2.624l.114-.869c.207-1.2 1.305-1.955 2.497-2.214L11.928 15h.144l7.295 1.283c1.212.28 2.29.993 2.497 2.214l.114.88c.197 1.49-.963 2.623-2.466 2.623zM17 7A5 5 0 1 1 7 7a5 5 0 0 1 10 0" />
                        </svg>
                    </span>

                    @if ($selectedCustomerId)
                        <div class="pl-14 pr-4 py-2 w-full flex items-center">
                            <div
                                class="inline-flex items-center gap-2 bg-[#BDCEFF] text-neutral-800 px-3 py-1.5 rounded-lg shadow-sm">
                                <span class="font-bold text-sm tracking-wide">{{ $customerName }}</span>
                                <button wire:click="clearSelectedCustomer"
                                    class="hover:text-red-200 hover:bg-white/20 rounded-full p-0.5 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    @else
                        {{-- Input Field --}}
                        <input type="text" wire:model.live.debounce.300ms="searchCustomer"
                            @focus="showDropdown = true"
                            class="w-full bg-transparent pl-14 pr-12 py-3 text-lg font-normal text-gray-700 placeholder-gray-400 outline-none"
                            placeholder="Ketik nama pelanggan di sini...">
                    @endif

                    {{-- Loading Spinner Livewire (Kanan) --}}
                    @if (!$selectedCustomerId)
                        <div wire:loading wire:target="searchCustomer" class="absolute right-5">
                            <svg class="animate-spin w-5 h-5 text-neutral-800" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                        </div>
                    @endif
                </div>

                @if (strlen($searchCustomer) >= 2 && !$selectedCustomerId)
                    <div x-show="showDropdown" x-transition
                        class="absolute top-full left-0 w-full mt-3 bg-white border border-gray-100 rounded-2xl shadow-2xl max-h-80 overflow-y-auto z-50">
                        @forelse($this->customerResults as $user)
                            <button wire:click="selectCustomer({{ $user->id }})"
                                class="w-full p-3 hover:bg-blue-50/80 text-left flex flex-col transition border-b border-gray-50 last:border-0 group">
                                <span class="text-neutral-800 group-hover:text-[#1c69d4]">{{ $user->name }}</span>
                                <span
                                    class="text-sm font-bold text-gray-500 mt-1">{{ $user->profile->phone_number ?? $user->email }}</span>
                            </button>
                        @empty
                            {{-- Floating Info Pojok Kanan Atas --}}
                            <div x-data="{ showInfo: true }" x-show="showInfo"
                                class="fixed top-6 right-6 w-full max-w-[420px] bg-white rounded-2xl shadow-[0_20px_50px_-12px_rgba(0,0,0,0.15)] border border-gray-100 p-5 z-[100] animate-[slide-in-right_0.3s_ease-out] ring-1 ring-black/5">

                                <div class="flex items-start gap-4">
                                    {{-- Main Icon (User Not Found) --}}


                                    {{-- Content Wrapper --}}
                                    <div class="flex-1 pt-1">
                                        {{-- Header & Close Button --}}
                                        <div class="flex justify-between items-start">
                                            <p class="font-semibold text-gray-800 leading-none">Pelanggan Baru?</p>

                                            {{-- Close Button --}}
                                            <button type="button" @click="showInfo = false"
                                                class="text-gray-400 hover:text-rose-500 hover:bg-rose-50 rounded-lg p-1 transition-colors -mt-1 -mr-1">
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>

                                        {{-- Search Term Info --}}
                                        <p class="text-sm text-neutral-400">
                                            Data <span class="text-neutral-800">"{{ $searchCustomer }}"</span>
                                            belum terdaftar di sistem.
                                        </p>

                                        {{-- Actionable Instruction Box --}}
                                        <div class="mt-2 b rounded-xl flex items-start gap-2 relative overflow-hidden">

                                            <div class="text-[#1c69d4] mt-0.5 shrink-0 pl-1">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor" stroke-width="3">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                            </div>
                                            <p class="text-xs text-gray-700 font-bold leading-relaxed">
                                                Silakan isi <span class="text-[#1c69d4] font-black">Nomor HP</span> &
                                                <span class="text-[#1c69d4] font-black">Email</span>, lalu pilih Sales.
                                                Sistem akan <span
                                                    class="underline decoration-[#1c69d4]/30 decoration-2 underline-offset-2">otomatis
                                                    mendaftarkannya</span> saat klik "Lanjutkan".
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforelse
                    </div>
                @endif
            </div>

            {{-- Phone Number Input --}}
            <div class="relative md:col-span-1">
                <label class="block text-xs lg:text-sm font-semibold text-gray-700 mb-3 uppercase tracking-widest">2.
                    Nomor
                    WhatsApp</label>

                <div
                    class="relative flex items-center bg-gray-50/80 border-2 border-gray-200 rounded-xl min-h-[56px] transition-all hover:border-gray-300 focus-within:border-[#1c69d4] focus-within:bg-white focus-within:ring-4 focus-within:ring-[#1c69d4]/10">
                    {{-- Icon Phone (Kiri) --}}
                    <span class="absolute left-5 text-gray-400 pointer-events-none">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                        </svg>
                    </span>

                    @if ($selectedCustomerId && $customerPhone)
                        <div class="pl-14 pr-4 py-2 w-full flex items-center">
                            <div
                                class="inline-flex items-center bg-[#D4F1FF] border border-emerald-200 text-neutral-800 px-3 py-1.5 rounded-lg shadow-sm">
                                <span class="font-bold text-sm  tracking-wide">{{ $customerPhone }}</span>
                            </div>
                        </div>
                    @else
                        {{-- Input Field --}}
                        <input type="text" wire:model="customerPhone"
                            @input="$event.target.value = $event.target.value.replace(/[^0-9+]/g, '')"
                            class="w-full bg-transparent pl-14 pr-6 py-3 text-lg font-normal text-gray-700 placeholder-gray-400 outline-none"
                            placeholder="0812...">
                    @endif
                </div>
            </div>

            {{-- Email Input --}}
            <div class="relative md:col-span-1">
                <label
                    class="block text-xs lg:text-sm font-semibold text-gray-700 mb-3 uppercase tracking-widest">Email
                    (Opsional)</label>

                <div
                    class="relative flex items-center bg-gray-50/80 border-2 border-gray-200 rounded-xl min-h-[56px] transition-all hover:border-gray-300 focus-within:border-[#1c69d4] focus-within:bg-white focus-within:ring-4 focus-within:ring-[#1c69d4]/10">
                    {{-- Icon Email (Kiri) --}}
                    <span class="absolute left-5 text-gray-400 pointer-events-none">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>
                    </span>

                    @if ($selectedCustomerId && $customerEmail)
                        <div class="pl-14 pr-4 py-2 w-full flex items-center">
                            <div
                                class="inline-flex items-center bg-[#FFCDA2] border border-gray-300 text-neutral-800 px-3 py-1.5 rounded-lg shadow-sm">
                                <span class="font-bold  text-sm tracking-wide">{{ $customerEmail }}</span>
                            </div>
                        </div>
                    @else
                        {{-- Input Field --}}
                        <input type="email" wire:model="customerEmail"
                            class="w-full bg-transparent pl-14 pr-6 py-3 text-lg font-normal text-gray-700 placeholder-gray-400 outline-none"
                            placeholder="nama@email.com">
                    @endif
                </div>
            </div>

            {{-- Loyalty Member Badge & Points Info (Disembunyikan dari Tampilan POS) --}}
            @if (false && $selectedCustomerId)
                <div class="md:col-span-3 p-4 rounded-2xl bg-gradient-to-r from-amber-500/10 via-amber-500/5 to-transparent border border-amber-200/80 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-2xl bg-amber-500/20 text-amber-700 flex items-center justify-center font-bold text-xl shadow-sm">
                            👑
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-amber-800">Member Tokopon Rewards</span>
                                <span class="px-2 py-0.5 text-[11px] font-black rounded-full uppercase
                                    @if($customerLoyaltyTier === 'PLATINUM') bg-purple-100 text-purple-700 border border-purple-200
                                    @elseif($customerLoyaltyTier === 'GOLD') bg-amber-100 text-amber-800 border border-amber-300
                                    @elseif($customerLoyaltyTier === 'SILVER') bg-slate-100 text-slate-700 border border-slate-300
                                    @else bg-orange-100 text-orange-800 border border-orange-200 @endif">
                                    {{ $customerLoyaltyTier }}
                                </span>
                            </div>
                            <p class="text-xs text-neutral-600 mt-0.5">
                                Saldo: <strong class="text-neutral-900 font-semibold">{{ number_format($availableLoyaltyPoints, 0, ',', '.') }} Poin</strong> 
                                (senilai Rp {{ number_format($availableLoyaltyCashValue, 0, ',', '.') }})
                            </p>
                        </div>
                    </div>
                    <div>
                        @if($availableLoyaltyPoints > 0)
                            <span class="text-xs text-emerald-700 font-semibold bg-emerald-100/80 px-3 py-1.5 rounded-xl border border-emerald-200 flex items-center gap-1.5 shadow-sm">
                                <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                Poin dapat ditukarkan saat pembayaran (Step 4)
                            </span>
                        @else
                            <span class="text-xs text-neutral-500 bg-neutral-100 px-3 py-1.5 rounded-xl">
                                Transaksi ini akan mendapatkan poin reward
                            </span>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Sales Input --}}
            <div class="relative md:col-span-3">
                <label class="block text-xs lg:text-sm font-semibold text-gray-700 mb-3 uppercase tracking-widest">3.
                    Pilih Tenaga
                    Penjual (Sales)</label>

                <div
                    class="relative flex items-center bg-gray-50/80 border-2 border-gray-200 rounded-2xl min-h-[56px] transition-all hover:border-gray-300 focus-within:border-[#1c69d4] focus-within:bg-white focus-within:ring-4 focus-within:ring-[#1c69d4]/10">
                    {{-- Icon Users (Kiri) --}}
                    <span class="absolute left-5 text-gray-400 pointer-events-none">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </span>

                    @if (count($selectedSales) > 0)
                        <div class="pl-14 pr-4 py-2 w-full flex items-center">
                            @php $sales = $selectedSales[0]; @endphp
                            <div
                                class="inline-flex items-center gap-2 bg-neutral-100 text-neutral-800 px-3 py-1.5 rounded-lg shadow-sm">
                                <span class="font-bold text-sm tracking-wide">{{ $sales['name'] }}</span>
                                <button wire:click="removeSales({{ $sales['id'] }})"
                                    class="hover:text-red-200 hover:bg-white/20 rounded-full p-0.5 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    @else
                        {{-- Input Field --}}
                        <input type="text" wire:model.live.debounce.300ms="searchSales"
                            class="w-full bg-transparent pl-14 pr-12 py-3 text-lg font-normal text-gray-700 placeholder-gray-400 outline-none"
                            placeholder="Ketik nama sales...">
                    @endif

                    {{-- Loading Spinner Livewire (Kanan) --}}
                    @if (count($selectedSales) == 0)
                        <div wire:loading wire:target="searchSales" class="absolute right-5">
                            <svg class="animate-spin w-5 h-5 text-[#1c69d4]" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                        </div>
                    @endif
                </div>

                {{-- Dropdown Hasil Pencarian Sales --}}
                @if (strlen($searchSales) >= 2 && count($selectedSales) == 0)
                    <div
                        class="absolute top-full left-0 w-full mt-3 bg-white border border-gray-100 rounded-2xl shadow-[0_10px_40px_-10px_rgba(0,0,0,0.1)] max-h-60 overflow-y-auto z-50 ring-1 ring-black/5">
                        @forelse($this->salesResults as $sales)
                            <button wire:click="selectSales({{ $sales->id }})"
                                class="w-full px-5 py-4 hover:bg-blue-50/80 text-left flex flex-col transition border-b border-gray-50 last:border-0 group">
                                <span
                                    class="font-bold text-gray-800 group-hover:text-[#1c69d4]">{{ $sales->name }}</span>
                                <span
                                    class="text-sm font-medium text-gray-500 mt-1">{{ $sales->employee_no ?? 'N/A' }}
                                    &bull; {{ $sales->branch->name ?? 'Semua Cabang' }}</span>
                            </button>
                        @empty
                            <p class="p-6 text-gray-500 text-center font-medium">Data sales tidak ditemukan</p>
                        @endforelse
                    </div>
                @endif
            </div>
        </div>



        {{-- Lanjutkan Button (Massive) --}}
        @php
            $isReady =
                ($selectedCustomerId || !empty($customerPhone)) && count($selectedSales) > 0 && $this->activeShift;
        @endphp
        <button wire:click="nextStep" @if (!$isReady) disabled @endif wire:loading.attr="disabled"
            wire:target="nextStep"
            class="w-full mt-8 px-8 py-5 font-semibold text-xl rounded-2xl transition-all flex items-center justify-center gap-3 {{ $isReady ? 'bg-[#668DFF] hover:bg-[#1c69d4] text-white shadow-[0_8px_15px_-3px_rgba(28,105,212,0.3)] hover:shadow-[0_12px_20px_-3px_rgba(28,105,212,0.4)] hover:-translate-y-1' : 'bg-gray-200 text-gray-400 cursor-not-allowed' }} disabled:opacity-75 ">
            <span wire:loading.remove wire:target="nextStep">
                @if (!$this->activeShift)
                    Buka Shift Dahulu
                @else
                    Lanjutkan
                @endif
            </span>
            <span wire:loading.inline-flex wire:target="nextStep" class="items-center gap-2">
                <svg class="animate-spin h-6 w-6 text-current" xmlns="http://www.w3.org/2000/svg" fill="none"
                    viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                        stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                    </path>
                </svg>
                Memproses...
            </span>
        </button>
    </div>

    {{-- Modal Confirm Update Customer --}}
    @if ($showConfirmUpdateCustomerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden">
                <div class="p-6 border-b border-gray-100 bg-blue-50/50">
                    <h3 class="text-xl font-black text-gray-800">Nomor HP Terdaftar</h3>
                </div>
                <div class="p-6">
                    <p class="text-gray-600 mb-4 leading-relaxed">
                        Nomor HP <span class="font-bold text-gray-900">{{ $customerPhone }}</span> sudah terdaftar
                        atas nama <span
                            class="font-bold text-gray-900">{{ $existingCustomerToUpdate->name ?? '' }}</span>.<br><br>
                        Yakin ingin mengubah nama pelanggan tersebut menjadi <span
                            class="font-bold text-[#1c69d4]">{{ $customerName }}</span>?
                    </p>
                    <div class="flex flex-col gap-3">
                        <button wire:click="confirmUpdateCustomer"
                            class="w-full py-3.5 bg-[#1c69d4] hover:bg-blue-700 text-white font-bold rounded-xl shadow-lg transition-all">
                            Ya, Ubah Nama
                        </button>
                        <button wire:click="cancelUpdateCustomer"
                            class="w-full py-3.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-xl transition-colors">
                            Tidak, Gunakan Data Lama
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal Piutang List --}}
    @if ($showPiutangModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl overflow-hidden max-h-[90vh] flex flex-col">
                <div class="p-6 border-b border-gray-100 flex justify-between items-center bg-violet-50/50">
                    <div>
                        <h3 class="text-xl font-black text-gray-800">Daftar Tagihan Piutang</h3>
                        <p class="text-sm text-gray-500 mt-1">Pilih faktur untuk dilunasi</p>
                    </div>
                    <button wire:click="$set('showPiutangModal', false)"
                        class="text-gray-400 hover:text-gray-600 focus:outline-none p-2 rounded-xl hover:bg-white transition-colors">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <div class="p-6 overflow-y-auto">
                    @if (count($piutangOrders) > 0)
                        <div class="space-y-4">
                            @foreach ($piutangOrders as $order)
                                <div
                                    class="p-4 border border-gray-100 rounded-2xl hover:border-violet-200 hover:bg-violet-50/30 transition-all group flex justify-between items-center">
                                    <div>
                                        <div class="flex items-center gap-2 mb-1">
                                            <span
                                                class="font-bold text-gray-800 group-hover:text-violet-700">{{ $order->order_number }}</span>
                                            <span
                                                class="px-2 py-0.5 rounded-full bg-violet-100 text-violet-700 text-[10px] font-bold uppercase tracking-wider">PIUTANG</span>
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            {{ $order->user->name ?? 'Tanpa Nama' }} &bull;
                                            {{ \Carbon\Carbon::parse($order->order_date)->format('d M Y') }}
                                        </div>
                                    </div>
                                    <div class="text-right flex flex-col items-end gap-2">
                                        <div class="font-black text-lg text-gray-900 group-hover:text-violet-700">Rp
                                            {{ number_format($order->grand_total, 0, ',', '.') }}</div>
                                        <button wire:click="loadPiutang({{ $order->id }})"
                                            class="px-4 py-1.5 bg-violet-100 text-violet-700 font-bold rounded-lg hover:bg-violet-200 transition-colors text-sm shadow-sm">
                                            Load Piutang
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-center py-10">
                            <div
                                class="bg-gray-50 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 text-gray-400">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <h3 class="text-lg font-bold text-gray-800 mb-1">Tidak ada tagihan Piutang</h3>
                            <p class="text-gray-500 text-sm">Semua transaksi piutang telah dilunasi.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Modal SO List --}}
    @if ($showSoModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-2xl overflow-hidden max-h-[90vh] flex flex-col">
                <div class="p-6 border-b border-gray-100 flex flex-col gap-4 bg-blue-50/50">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-xl font-black text-gray-800">Daftar Pesanan (SO)</h3>
                            <p class="text-sm text-gray-500 mt-1">Pilih pesanan SO untuk dilunasi / input IMEI</p>
                        </div>
                        <button wire:click="$set('showSoModal', false)"
                            class="text-gray-400 hover:text-gray-600 focus:outline-none p-2 rounded-xl hover:bg-white transition-colors">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <!-- Search Input -->
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input type="text" wire:model.live.debounce.300ms="searchSoKeyword"
                            class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:ring-blue-500 focus:border-blue-500 shadow-sm transition-colors"
                            placeholder="Cari berdasarkan No Pesanan SO atau Nama Pelanggan...">
                        <div wire:loading wire:target="searchSoKeyword" class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-blue-500">
                            <svg class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </div>
                    </div>
                </div>
                <div class="p-6 overflow-y-auto">
                    @if (count($soOrders) > 0)
                        <div class="space-y-4">
                            @foreach ($soOrders as $order)
                                <div
                                    class="p-4 border border-gray-100 rounded-2xl hover:border-blue-200 hover:bg-blue-50/30 transition-all group flex justify-between items-center">
                                    <div>
                                        <div class="flex items-center gap-2 mb-1">
                                            <span
                                                class="font-bold text-gray-800 group-hover:text-blue-700">{{ $order->order_number }}</span>
                                            <span
                                                class="px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-bold uppercase tracking-wider">{{ $order->order_status }}</span>
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            No SO: {{ $order->accurate_so_number ?? '-' }} <br>
                                            {{ $order->user->name ?? 'Tanpa Nama' }}
                                            ({{ $order->user->profile->phone_number ?? '-' }})
                                            &bull;
                                            {{ \Carbon\Carbon::parse($order->order_date)->format('d M Y') }}
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            Kasir: {{ $order->handledBy->name ?? 'Tanpa Nama' }}
                                            &bull;
                                            Sales: <span class="{{ $order->salesBy ? 'font-semibold text-gray-700' : 'text-amber-600 font-semibold' }}">{{ $order->salesBy->name ?? 'Belum dipilih' }}</span>
                                        </div>
                                    </div>
                                    <div class="text-right flex flex-col items-end gap-2">
                                        <div class="font-black text-md text-gray-900 group-hover:text-blue-700">Rp
                                            {{ number_format($order->grand_total, 0, ',', '.') }}</div>
                                        <div class="text-xs text-gray-500">
                                            DP:
                                            {{ $order->payments->sum('amount') < $order->grand_total ? 'Rp ' . number_format($order->payments->sum('amount'), 0, ',', '.') : 'Lunas' }}
                                        </div>
                                        <button wire:click="loadSoOrder({{ $order->id }})"
                                            class="px-4 py-1.5 bg-blue-100 text-blue-700 font-bold rounded-lg hover:bg-blue-200 transition-colors text-sm shadow-sm">
                                            Proses Faktur
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-center py-10">
                            <div
                                class="bg-gray-50 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 text-gray-400">
                                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <h3 class="text-lg font-bold text-gray-800 mb-1">Tidak ada pesanan SO</h3>
                            <p class="text-gray-500 text-sm">Belum ada Sales Order yang siap diproses pelunasannya.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
