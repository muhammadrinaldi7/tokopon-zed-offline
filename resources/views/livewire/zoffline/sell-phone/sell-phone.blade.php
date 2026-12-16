<div class="max-w-7xl mx-auto p-2 md:p-6 min-h-screen" x-data="{ step: 1 }"
    @go-to-step.window="step = $event.detail.step" x-cloak>
    {{-- Header Navigation --}}
    <div class="flex gap-2">
        <a href="/"
            class="bg-neutral-500 hover:bg-neutral-600 transition-colors text-white px-3 flex justify-center items-center rounded-md">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"
                class="size-6 md:size-8 rotate-180">
                <path fill-rule="evenodd"
                    d="M4.5 5.653c0-1.427 1.529-2.33 2.779-1.643l11.54 6.347c1.295.712 1.295 2.573 0 3.286L7.28 19.99c-1.25.687-2.779-.217-2.779-1.643V5.653Z"
                    clip-rule="evenodd" />
            </svg>
        </a>
        <div class="w-full flex items-center bg-linear-to-r from-[#D3AD7B] to-[#A28153] py-3 px-6 rounded-md shadow-sm">
            <h1 class="text-white text-xl md:text-4xl font-bold">Transaksi Pembelian</h1>
        </div>
    </div>

    {{-- Title Section --}}
    {{-- <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8 mt-10 text-left">
        <div class="space-y-2 mx-auto md:mx-0">
            <h1 class="text-3xl md:text-5xl font-black text-neutral-900 tracking-tight">
                Jual HP <span class="text-violet-600">Instan.</span>
            </h1>
            <p class="text-neutral-500 text-sm md:text-base  font-medium max-w-md">Ubah gadget lamamu menjadi uang tunai
                dengan proses yang
                cepat dan transparan.</p>
        </div>
    </div> --}}

    {{-- Stepper Indicator (Visual Progress) - Amber Version --}}
    <div class="mb-14 w-full max-w-7xl mx-auto  mt-4">
        <div class="flex justify-between items-start relative">
            <!-- Progress Line Background -->
            {{-- Posisi top disetel 20px agar tepat memotong tengah lingkaran --}}
            <div
                class="absolute left-0 top-[20px] transform -translate-y-1/2 w-full h-1 bg-neutral-200 rounded-full z-0">
            </div>

            <!-- Progress Line Active -->
            <div class="absolute left-0 top-[20px] transform -translate-y-1/2 h-1 bg-linear-to-r from-[#D3AD7B] to-[#A28153] rounded-full z-0 transition-all duration-500 ease-in-out"
                :style="'width: ' + ((step - 1) * 33.33) + '%'"></div>

            <!-- Step 1 Dot -->
            <div class="relative z-10 flex flex-col items-center cursor-pointer group" @click="step = 1">
                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm transition-all duration-300 shrink-0"
                    :class="step >= 1 ?
                        'bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-white shadow-lg shadow-[#A28153]/40 ring-4 ring-[#D3AD7B]/30' :
                        'bg-white text-neutral-400 border-2 border-neutral-200'">
                    1
                </div>
                {{-- Teks sekarang fleksibel dan wrap otomatis --}}
                <span
                    class="mt-3 text-[10px] md:text-xs font-bold text-center leading-tight transition-colors duration-300 w-auto"
                    :class="step >= 1 ? 'text-[#A28153]' : 'text-neutral-400'">
                    Spesifikasi
                </span>
            </div>

            <!-- Step 2 Dot -->
            <div class="relative z-10 flex flex-col items-center cursor-pointer group" @click="if(step > 2) step = 2">
                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm transition-all duration-300 shrink-0"
                    :class="step >= 2 ?
                        'bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-white shadow-lg shadow-[#A28153]/40 ring-4 ring-[#D3AD7B]/30' :
                        'bg-white text-neutral-400 border-2 border-neutral-200'">
                    2
                </div>
                <span
                    class="mt-3 text-[10px] md:text-xs font-bold text-center leading-tight transition-colors duration-300 w-auto"
                    :class="step >= 2 ? 'text-[#A28153]' : 'text-neutral-400'">
                    QC Fisik
                </span>
            </div>

            <!-- Step 3 Dot -->
            <div class="relative z-10 flex flex-col items-center cursor-pointer group" @click="if(step > 3) step = 3">
                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm transition-all duration-300 shrink-0"
                    :class="step >= 3 ?
                        'bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-white shadow-lg shadow-[#A28153]/40 ring-4 ring-[#D3AD7B]/30' :
                        'bg-white text-neutral-400 border-2 border-neutral-200'">
                    3
                </div>
                <span
                    class="mt-3 text-[10px] md:text-xs font-bold text-center leading-tight transition-colors duration-300 w-sauto"
                    :class="step >= 3 ? 'text-[#A28153]' : 'text-neutral-400'">
                    Kondisi
                </span>
            </div>

            <!-- Step 4 Dot -->
            <div class="relative z-10 flex flex-col items-center group">
                <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-sm transition-all duration-300 shrink-0"
                    :class="step >= 4 ?
                        'bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-white shadow-lg shadow-[#A28153]/40 ring-4 ring-[#D3AD7B]/30' :
                        'bg-white text-neutral-400 border-2 border-neutral-200'">
                    4
                </div>
                <span
                    class="mt-3 text-[10px] md:text-xs font-bold text-center leading-tight transition-colors duration-300 w-sauto"
                    :class="step >= 4 ? 'text-[#A28153]' : 'text-neutral-400'">
                    Ringkasan
                </span>
            </div>
        </div>
    </div>

    {{-- Form Steps Container --}}
    <div class="mt-16 max-w-7xl mx-auto">

        {{-- STEP 1: Device Info --}}
        <div x-show="step === 1" x-transition:enter="transition ease-out duration-300 delay-100"
            x-transition:enter-start="opacity-0 translate-x-4" x-transition:enter-end="opacity-100 translate-x-0"
            class="space-y-8">

            {{-- Brand Selection Cards (Classy Typographic Design - No Logo - Large Premium Size) --}}
            <div>
                <div class="flex items-center justify-between mb-5">
                    <div class="flex items-center gap-2.5">
                        <span
                            class="w-2.5 h-6 bg-linear-to-b from-[#D3AD7B] to-[#A28153] rounded-full inline-block"></span>
                        <h2 class="text-sm md:text-base font-black text-neutral-800 uppercase tracking-widest">
                            Pilih Merk Perangkat
                        </h2>
                    </div>
                    @if (!empty($brands) && count($brands) > 0)
                        <span
                            class="text-xs font-bold text-neutral-500 bg-neutral-100 px-3 py-1.5 rounded-full border border-neutral-200/60">
                            {{ count($brands) }} Pilihan Brand
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-6">
                    @foreach ($brands ?? [] as $brand)
                        <label wire:key="brand-{{ $brand->id }}" class="relative cursor-pointer group select-none">
                            <input type="radio" wire:model.live="selected_brand_id" value="{{ $brand->id }}"
                                class="peer hidden">
                            <div
                                class="relative overflow-hidden rounded-3xl md:rounded-[2rem] p-6 md:p-8 transition-all duration-300 bg-white border-2 border-neutral-100 shadow-[0_4px_20px_-4px_rgba(0,0,0,0.05)] hover:border-[#D3AD7B] hover:shadow-[0_12px_32px_-6px_rgba(211,173,123,0.18)] hover:-translate-y-1 peer-checked:border-[#A28153] peer-checked:bg-linear-to-br peer-checked:from-[#D3AD7B] peer-checked:to-[#A28153] peer-checked:shadow-xl peer-checked:shadow-[#A28153]/40 peer-checked:scale-[1.02] peer-checked:[&_.brand-name]:text-white peer-checked:[&_.brand-tag]:text-white/80 peer-checked:[&_.check-badge]:border-white peer-checked:[&_.check-badge]:bg-white peer-checked:[&_.check-icon]:opacity-100 peer-checked:[&_.watermark]:text-white/10 flex flex-col justify-between min-h-[140px] md:min-h-[165px]">

                                {{-- Monogram Watermark --}}
                                <span
                                    class="watermark absolute -right-2 -bottom-4 text-8xl md:text-9xl font-black tracking-tighter text-neutral-900/[0.04] select-none pointer-events-none group-hover:scale-110 group-hover:text-neutral-900/[0.06] transition-all duration-300 uppercase">
                                    {{ substr($brand->name, 0, 1) }}
                                </span>

                                {{-- Top Row: Tag & Check Indicator --}}
                                <div class="flex items-center justify-between z-10">
                                    <span
                                        class="brand-tag text-[10px] md:text-xs font-black uppercase tracking-widest text-neutral-400 group-hover:text-[#A28153] transition-colors">
                                        BRAND PERANGKAT
                                    </span>
                                    <div
                                        class="check-badge w-6 h-6 md:w-7 md:h-7 rounded-full border-2 border-neutral-200 group-hover:border-[#D3AD7B] flex items-center justify-center transition-all duration-200">
                                        <svg class="check-icon w-3.5 h-3.5 md:w-4 md:h-4 text-[#A28153] opacity-0 transition-opacity"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                </div>

                                {{-- Brand Name --}}
                                <div class="z-10 mt-4">
                                    <h3 class="brand-name text-xl md:text-2xl lg:text-3xl font-black tracking-wider uppercase text-neutral-800 group-hover:text-[#A28153] transition-colors truncate"
                                        title="{{ $brand->name }}">
                                        {{ $brand->name }}
                                    </h3>
                                </div>

                            </div>
                        </label>
                    @endforeach
                </div>
                @error('selected_brand_id')
                    <span class="text-xs text-rose-500 font-bold block mt-3">{{ $message }}</span>
                @enderror
            </div>

            {{-- Detail Inputs (Hanya muncul jika brand sudah dipilih) --}}
            <div x-show="$wire.selected_brand_id" x-cloak x-transition:enter="transition ease-out duration-500"
                x-transition:enter-start="opacity-0 -translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
                class="space-y-6">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-2 md:col-span-1">
                        <div x-data="{
                            open: false,
                            search: '',
                            selected: @entangle('selected_categoryName').live,
                            get filteredOptions() {
                                let opts = $wire.available_categories || [];
                                if (this.search === '') return opts;
                                return opts.filter(i => i && i.toLowerCase().includes(this.search.toLowerCase()));
                            }
                        }" @click.away="open = false" class="relative">
                            <label
                                class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider block mb-2">Kategori</label>

                            <div @click="open = !open"
                                class="w-full p-4 bg-white shadow-sm border-2 border-transparent rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all font-bold cursor-pointer flex justify-between items-center"
                                :class="selected ? 'text-neutral-700' : 'text-neutral-400'">
                                <span x-text="selected ? selected : 'Pilih Kategori'"></span>
                                <svg class="w-5 h-5 transition-transform"
                                    :class="open ? 'rotate-180 text-[#D3AD7B]' : 'text-neutral-400'" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>

                            <div x-show="open" x-transition x-cloak
                                class="absolute z-50 w-full mt-2   bg-white border border-neutral-100 rounded-2xl shadow-xl shadow-neutral-200/50 flex flex-col overflow-hidden">
                                <div class="p-3 border-b border-neutral-100 bg-neutral-50/50">
                                    <input type="text" x-model="search" placeholder="Cari Kategori..."
                                        class="w-full bg-white border border-neutral-200 rounded-xl py-2.5 px-4 text-sm focus:border-[#D3AD7B] focus:ring-2 focus:ring-[#D3AD7B]/20 transition-all outline-none font-medium">
                                </div>
                                <div class="p-2">
                                    <ul class="max-h-52 overflow-y-auto space-y-1">
                                        <li @click="selected = ''; open = false; search = ''"
                                            class="px-4 py-3 text-sm rounded-xl cursor-pointer hover:bg-neutral-100 font-medium text-neutral-500 transition-colors">
                                            Pilih Kategori
                                        </li>
                                        <template x-for="item in filteredOptions" :key="item">
                                            <li @click="typeof item !== 'undefined' ? (selected = item, open = false, search = '') : null"
                                                class="px-4 py-3 text-sm rounded-xl cursor-pointer hover:bg-[#D3AD7B]/10 transition-colors font-bold text-neutral-700 flex items-center justify-between"
                                                :class="typeof item !== 'undefined' && selected === item ?
                                                    'bg-[#D3AD7B]/10 text-[#A28153]' : ''">
                                                <span x-text="typeof item !== 'undefined' ? item : ''"></span>
                                                <svg x-show="typeof item !== 'undefined' && selected === item"
                                                    class="w-4 h-4 text-[#D3AD7B]" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="3" d="M5 13l4 4L19 7" />
                                                </svg>
                                            </li>
                                        </template>
                                        <li x-show="filteredOptions.length === 0"
                                            class="px-4 py-4 text-sm text-center text-neutral-400 font-medium">
                                            Tidak ditemukan
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        @error('selected_categoryName')
                            <span class="text-xs text-rose-500 font-bold block mt-1">{{ $message }}</span>
                        @enderror
                    </div>

                    <div x-show="$wire.selected_categoryName" x-cloak class="space-y-2 md:col-span-1">
                        <div x-data="{
                            open: false,
                            search: '',
                            selected: @entangle('selected_proyek').live,
                            get filteredOptions() {
                                let opts = $wire.available_proyek || [];
                                if (this.search === '') return opts;
                                return opts.filter(i => i && i.toLowerCase().includes(this.search.toLowerCase()));
                            }
                        }" @click.away="open = false" class="relative">
                            <label
                                class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider block mb-2">Status
                                Perangkat</label>

                            <div @click="open = !open"
                                class="w-full p-4 bg-white shadow-sm border-2 border-transparent rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all font-bold cursor-pointer flex justify-between items-center"
                                :class="selected ? 'text-neutral-700' : 'text-neutral-400'">
                                <span x-text="selected ? selected : 'Pilih Status Perangkat'"></span>
                                <svg class="w-5 h-5 transition-transform"
                                    :class="open ? 'rotate-180 text-[#D3AD7B]' : 'text-neutral-400'" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>

                            <div x-show="open" x-transition x-cloak
                                class="absolute z-50 w-full mt-2 bg-white border border-neutral-100 rounded-2xl shadow-xl shadow-neutral-200/50 flex flex-col overflow-hidden">
                                <div class="p-3 border-b border-neutral-100 bg-neutral-50/50">
                                    <input type="text" x-model="search" placeholder="Cari Status..."
                                        class="w-full bg-white border border-neutral-200 rounded-xl py-2.5 px-4 text-sm focus:border-[#D3AD7B] focus:ring-2 focus:ring-[#D3AD7B]/20 transition-all outline-none font-medium">
                                </div>
                                <div class="p-2">
                                    <ul class="max-h-52 overflow-y-auto space-y-1">
                                        <li @click="selected = ''; open = false; search = ''"
                                            class="px-4 py-3 text-sm rounded-xl cursor-pointer hover:bg-neutral-100 font-medium text-neutral-500 transition-colors">
                                            Pilih Status Perangkat
                                        </li>
                                        <template x-for="item in filteredOptions" :key="item">
                                            <li @click="typeof item !== 'undefined' ? (selected = item, open = false, search = '') : null"
                                                class="px-4 py-3 text-sm rounded-xl cursor-pointer hover:bg-[#D3AD7B]/10 transition-colors font-bold text-neutral-700 flex items-center justify-between"
                                                :class="typeof item !== 'undefined' && selected === item ?
                                                    'bg-[#D3AD7B]/10 text-[#A28153]' : ''">
                                                <span x-text="typeof item !== 'undefined' ? item : ''"></span>
                                                <svg x-show="typeof item !== 'undefined' && selected === item"
                                                    class="w-4 h-4 text-[#D3AD7B]" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="3" d="M5 13l4 4L19 7" />
                                                </svg>
                                            </li>
                                        </template>
                                        <li x-show="filteredOptions.length === 0"
                                            class="px-4 py-4 text-sm text-center text-neutral-400 font-medium">
                                            Tidak ditemukan
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        @error('selected_proyek')
                            <span class="text-xs text-rose-500 font-bold block mt-1">{{ $message }}</span>
                        @enderror
                    </div>

                    <div x-show="$wire.selected_proyek" x-cloak class="space-y-2 md:col-span-2">
                        <label class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider">Model /
                            Seri</label>

                        <!-- Input Combobox dengan Dropdown bergaya Select (Alpine.js) -->
                        <div x-data="{
                            open: false,
                            search: @entangle('selected_model_name').live,
                            models: @entangle('available_models'),
                            get filteredModels() {
                                let searchStr = (this.search || '').toString().toLowerCase();
                                if (!searchStr) return this.models;
                                return this.models.filter(m => (m || '').toString().toLowerCase().includes(searchStr));
                            },
                            selectModel(model) {
                                this.search = model;
                                this.open = false;
                            }
                        }" wire:key="model-combo" @click.away="open = false"
                            class="relative w-full">

                            <!-- Input Pencarian (Langsung di input field utama) -->
                            <div class="relative w-full">
                                <input type="text" x-model="search" @focus="open = true" @click="open = true"
                                    placeholder="Ketik atau pilih Model HP..." autocomplete="off"
                                    class="w-full p-4 bg-white shadow-sm border-2 border-transparent rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all font-bold text-neutral-700 cursor-text pr-12">

                                <!-- Ikon Panah (Agar terlihat persis seperti select dropdown) -->
                                <div class="absolute inset-y-0 right-4 flex items-center pointer-events-none">
                                    <svg class="w-5 h-5 text-neutral-400 transition-transform duration-200"
                                        :class="{ 'rotate-180': open }" xmlns="http://www.w3.org/2000/svg"
                                        fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 9l-7 7-7-7" />
                                    </svg>
                                </div>
                            </div>

                            <!-- Dropdown List yang muncul ke bawah -->
                            <div x-show="open" x-transition.opacity.duration.200ms x-cloak
                                class="absolute z-50 w-full mt-2 bg-white border border-neutral-100 rounded-2xl shadow-xl max-h-60 overflow-y-auto p-2 space-y-1">

                                <template x-for="model in filteredModels" :key="model">
                                    <button @mousedown="selectModel(model)" @click="selectModel(model)"
                                        type="button"
                                        class="w-full text-left px-4 py-3 rounded-xl text-sm font-bold transition-colors"
                                        :class="model === search ? 'bg-[#D3AD7B]/20 text-[#A28153]' :
                                            'text-neutral-600 hover:bg-neutral-100'">
                                        <span x-text="model"></span>
                                    </button>
                                </template>

                                <!-- Jika tidak ada hasil -->
                                <div x-show="filteredModels.length === 0"
                                    class="px-4 py-3 text-sm text-neutral-500 text-center font-medium">
                                    Model tidak ditemukan
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            {{-- Card Validasi Status Harga Beli & Kualifikasi --}}
            @if ($selected_model_name)
                @php
                    $isPriceValid = (float) $base_price > 0;
                    $isTierValid = count($device_rules) > 0;
                    $isReady = $isPriceValid && $isTierValid;
                @endphp

                <div
                    class="rounded-3xl p-5 md:p-6 transition-all duration-300 {{ $isReady ? 'bg-emerald-50/80 border-2 border-emerald-200/80 shadow-xs' : 'bg-rose-50/80 border-2 border-rose-200 shadow-xs' }}">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
                        <div class="flex items-start gap-4">
                            <div
                                class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 shadow-xs {{ $isReady ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white animate-pulse' }}">
                                @if ($isReady)
                                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                @else
                                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                        stroke-width="2.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                @endif
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center gap-2.5 flex-wrap">
                                    <h4
                                        class="font-black text-sm md:text-base {{ $isReady ? 'text-emerald-950' : 'text-rose-950' }}">
                                        {{ $isReady ? 'Model Terverifikasi & Siap Lanjut QC' : 'Perhatian: Pengaturan Pembelian Belum Lengkap' }}
                                    </h4>
                                    @if ($isReady)
                                        <span
                                            class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full bg-emerald-200 text-emerald-900 border border-emerald-300/60">
                                            ✓ Siap Dibeli
                                        </span>
                                    @else
                                        <span
                                            class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full bg-rose-200 text-rose-900 border border-rose-300/60">
                                            ⚠️ Butuh Setting Admin
                                        </span>
                                    @endif
                                </div>

                                @if ($isReady)
                                    <p class="text-xs text-emerald-800 font-medium leading-relaxed">
                                        Harga acuan dan standar kualifikasi unit telah siap. Silakan
                                        lanjutkan ke tahap pemeriksaan fisik & fungsi (QC).
                                    </p>
                                @else
                                    <div class="space-y-1 mt-1 text-xs font-medium text-rose-800">
                                        @if (!$isPriceValid)
                                            <div class="flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full bg-rose-600 shrink-0"></span>
                                                <span><strong>Harga Beli Dasar Kosong (Rp 0):</strong> Belum disetting
                                                    di sistem Accurate. Hubungi Tim Purchasing/Admin.</span>
                                            </div>
                                        @endif
                                        @if (!$isTierValid)
                                            <div class="flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                                                <span><strong>Kualifikasi Belum Ditemukan:</strong> Model ini belum
                                                    memiliki standar kualifikasi kondisi fisik/layar. Hubungi Admin
                                                    Master Data.</span>
                                            </div>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-rose-600 italic mt-1 font-semibold">
                                        * Tahap QC dikunci sementara agar proses inspeksi dan penentuan harga dapat
                                        berjalan akurat.
                                    </p>
                                @endif
                            </div>
                        </div>

                        {{-- Ringkasan Info Parameter Harga & Kualifikasi --}}
                        <div
                            class="flex items-center gap-3 shrink-0 pt-3 md:pt-0 border-t md:border-t-0 border-neutral-200/70">
                            <div
                                class="bg-white/90 px-4 py-2.5 rounded-2xl border {{ $isReady ? 'border-emerald-200 shadow-2xs' : 'border-rose-200 shadow-2xs' }} text-right min-w-[130px]">
                                <span
                                    class="text-[10px] uppercase font-bold text-neutral-400 block tracking-wider">Harga
                                    Dasar (Mulus)</span>
                                <span
                                    class="text-sm md:text-base font-black {{ $isPriceValid ? 'text-neutral-900' : 'text-rose-600' }}">
                                    {{ $isPriceValid ? 'Rp ' . number_format($base_price, 0, ',', '.') : 'Rp 0' }}
                                </span>
                            </div>

                            <div
                                class="bg-white/90 px-4 py-2.5 rounded-2xl border {{ $isReady ? 'border-emerald-200 shadow-2xs' : 'border-rose-200 shadow-2xs' }} text-right min-w-[120px]">
                                <span
                                    class="text-[10px] uppercase font-bold text-neutral-400 block tracking-wider">Kualifikasi</span>
                                <span
                                    class="text-xs md:text-sm font-bold {{ $isTierValid ? 'text-neutral-800' : 'text-amber-600' }}">
                                    {{ $selected_tier_name ?? ($isTierValid ? 'Terhubung' : 'Belum Ada') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Warning Badge Khusus Produk Finance (OPPO, XIAOMI, VIVO) --}}
            @if ($selected_model_name && $this->isFinanceRiskBrand)
                @php
                    $displayBrand = strtoupper(trim($selected_brand_id ?? ''));
                    if (empty($displayBrand) && !empty($selected_model_name)) {
                        $displayBrand = strtoupper(
                            trim(
                                \App\Models\ProductAccurate::where('business_unit_id', 2)
                                    ->where('name', $selected_model_name)
                                    ->value('brandName') ?? '',
                            ),
                        );
                    }
                @endphp
                <div
                    class="mt-4 rounded-3xl p-5 md:p-6 bg-gradient-to-r from-amber-500/10 via-orange-500/10 to-amber-500/10 border-2 border-amber-400/80 shadow-xs flex items-start gap-4 animate-in fade-in slide-in-from-top-2 duration-300">
                    <div
                        class="w-11 h-11 rounded-2xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm mt-0.5">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h4 class="font-black text-sm md:text-base text-amber-950 uppercase tracking-tight">
                                Peringatan Khusus Unit {{ $displayBrand ?: 'OPPO / SAMSUNG / VIVO' }}: Pastikan Bukan
                                Produk Finance
                            </h4>
                            <span
                                class="text-[10px] font-black uppercase px-2.5 py-0.5 rounded-full bg-amber-200 text-amber-900 border border-amber-300 font-mono">
                                Wajib Cek Finance Lock
                            </span>
                        </div>
                        {{-- <p class="text-xs md:text-sm text-amber-900 leading-relaxed font-medium">
                            Pastikan perangkat <strong>tidak terkunci aplikasi pembiayaan / cicilan leasing</strong> (seperti <em>PayJoy, Kredivo, Home Credit, Akulaku, Mega Finance, Finance+, dll</em>) dan tidak ada aplikasi <em>Device Admin</em> yang mencurigakan sebelum melanjutkan ke tahap QC.
                        </p> --}}
                    </div>
                </div>
            @endif

            <div class="flex justify-end pt-4 pb-10">
                @php
                    $isPriceValid = (float) $base_price > 0;
                    $isTierValid = count($device_rules) > 0;
                    $canProceed = !empty($selected_model_name) && $isPriceValid && $isTierValid;
                @endphp

                <button type="button" wire:click="proceedToQc" {{ $canProceed ? '' : 'disabled' }}
                    class="px-8 py-4 rounded-2xl font-black transition-all flex items-center gap-2 shadow-lg active:scale-95 select-none {{ $canProceed ? 'bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-white shadow-[#A28153]/30 cursor-pointer' : 'bg-neutral-200 text-neutral-400 cursor-not-allowed pointer-events-none' }}">

                    @if (empty($selected_model_name))
                        <span>Pilih Model Terlebih Dahulu</span>
                    @elseif(!$isPriceValid)
                        <span>⚠️ Harga Beli Belum Disetting</span>
                    @elseif(!$isTierValid)
                        <span>⚠️ Kualifikasi Belum Dikonfigurasi</span>
                    @else
                        <span>Lanjut QC Kelayakan</span>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                        </svg>
                    @endif
                </button>
            </div>
        </div>

        {{-- STEP 2: QC Kelayakan Fisik --}}
        <div x-show="step === 2" x-transition:enter="transition ease-out duration-300 delay-100"
            x-transition:enter-start="opacity-0 translate-x-4" x-transition:enter-end="opacity-100 translate-x-0"
            style="display: none;" class="space-y-8">

            <h3 class="text-lg md:text-xl uppercase font-black text-neutral-800 px-1">Inspeksi Kelayakan</h3>

            @php
                // Mengelompokkan item QC berdasarkan kategori
                $groupedQc = collect($qc_results)->groupBy('category');
                $categories = $groupedQc->keys();
                // Sub-step: 0 = Foto & IMEI, 1..N = Kategori QC, N+1 = Verdict
                $maxQcStep = $categories->count() + 1;
            @endphp

            <div x-data="{ qcStep: 0 }" @set-qc-step.window="qcStep = $event.detail.qcStep"
                class="bg-white p-4 md:p-6 rounded-2xl shadow-sm border border-neutral-100 relative">

                {{-- Progress Bar QC --}}
                <div class="mb-6 relative">
                    <div class="h-2 bg-neutral-100 rounded-full overflow-hidden">
                        <div class="h-full bg-linear-to-r from-[#D3AD7B] to-[#A28153] transition-all duration-300"
                            :style="'width: ' + ((qcStep / {{ $maxQcStep }}) * 100) + '%'"></div>
                    </div>
                    <div class="mt-2 text-xs font-bold text-neutral-500 text-right">Tahap <span
                            x-text="qcStep"></span>
                        dari <span>{{ $maxQcStep }}</span></div>
                </div>

                {{-- QC SUB-STEP 0: Foto Produk & IMEI --}}
                <div x-show="qcStep === 0" x-transition.opacity class="space-y-6">
                    <div class="space-y-2" x-data="{
                        rawInput: @js($imei ?? ''),
                        init() {
                            this.$watch('$wire.imei', (val) => {
                                if ((val ?? '') !== this.rawInput) {
                                    this.rawInput = val ?? '';
                                }
                            });
                        },
                        cleanVal() {
                            return (this.rawInput || '').replace(/[\s\-\.]/g, '').toUpperCase();
                        },
                        checkLuhn(clean) {
                            if (!/^\d{15}$/.test(clean)) return null;
                            let sum = 0;
                            const parity = 15 % 2;
                            for (let i = 0; i < 15; i++) {
                                let d = parseInt(clean[i], 10);
                                if (i % 2 === parity) {
                                    d *= 2;
                                    if (d > 9) d -= 9;
                                }
                                sum += d;
                            }
                            return sum % 10 === 0;
                        },
                        getStatus() {
                            const clean = this.cleanVal();
                            if (!clean) return 'empty';
                            if (!/^[A-Z0-9]+$/.test(clean)) return 'invalid_chars';
                            const len = clean.length;
                            if (/^\d+$/.test(clean)) {
                                if (len === 15) {
                                    return this.checkLuhn(clean) ? 'imei_valid' : 'imei_invalid_luhn';
                                }
                                if (len === 14) return 'imei_14_digit';
                                if (len < 8 || len > 18) return 'invalid_length';
                                return 'numeric_sn';
                            }
                            if (len >= 6 && len <= 20) return 'alphanumeric_sn';
                            return 'invalid_sn';
                        }
                    }">
                        <label class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider">IMEI / Serial Number Perangkat
                            <span class="text-rose-500">*</span></label>
                        <input type="text" wire:model.live.debounce.500ms="imei"
                            @input="rawInput = $event.target.value"
                            placeholder="Scan atau ketik IMEI / SN..."
                            :class="{
                                'border-emerald-500 bg-emerald-50/30 focus:border-emerald-500 focus:ring-emerald-100': getStatus() === 'imei_valid',
                                'border-rose-500 bg-rose-50/40 focus:border-rose-500 focus:ring-rose-100': ['imei_invalid_luhn', 'invalid_chars'].includes(getStatus()),
                                'border-amber-400 bg-amber-50/30 focus:border-amber-500 focus:ring-amber-100': ['invalid_length', 'invalid_sn', 'imei_14_digit'].includes(getStatus()),
                                'border-sky-400 bg-sky-50/20 focus:border-sky-500 focus:ring-sky-100': ['alphanumeric_sn', 'numeric_sn'].includes(getStatus()),
                                'border-transparent bg-gray-50 focus:border-[#D3AD7B] focus:ring-[#D3AD7B]/20': getStatus() === 'empty'
                            }"
                            class="w-full p-4 shadow-sm border-2 rounded-2xl focus:ring-4 outline-none transition-all font-mono font-bold uppercase tracking-wider text-neutral-700">

                        {{-- Realtime Visual Validation Banner --}}
                        <div x-show="cleanVal().length > 0" x-cloak class="flex flex-wrap items-center justify-between gap-2 text-xs px-1 pt-1">
                            <div class="flex items-center gap-1.5">
                                <template x-if="getStatus() === 'imei_valid'">
                                    <span class="text-emerald-700 font-bold inline-flex items-center gap-1 bg-emerald-100 px-2.5 py-1 rounded-lg">
                                        ✓ IMEI 15 Digit Valid (Luhn Terverifikasi)
                                    </span>
                                </template>
                                <template x-if="getStatus() === 'imei_invalid_luhn'">
                                    <span class="text-rose-700 font-bold inline-flex items-center gap-1 bg-rose-100 px-2.5 py-1 rounded-lg animate-pulse">
                                        ⚠ Kemungkinan Salah Ketik! (Luhn Tidak Cocok)
                                    </span>
                                </template>
                                <template x-if="getStatus() === 'imei_14_digit'">
                                    <span class="text-amber-700 font-bold inline-flex items-center gap-1 bg-amber-100 px-2.5 py-1 rounded-lg">
                                        ⚠ IMEI 14 Digit (Tanpa Check Digit)
                                    </span>
                                </template>
                                <template x-if="['invalid_length', 'invalid_sn'].includes(getStatus())">
                                    <span class="text-amber-700 font-bold inline-flex items-center gap-1 bg-amber-100 px-2.5 py-1 rounded-lg">
                                        ⚠ Panjang Tidak Standar (<span x-text="cleanVal().length"></span> karakter)
                                    </span>
                                </template>
                                <template x-if="getStatus() === 'invalid_chars'">
                                    <span class="text-rose-700 font-bold inline-flex items-center gap-1 bg-rose-100 px-2.5 py-1 rounded-lg">
                                        ✕ Karakter simbol tidak diperbolehkan
                                    </span>
                                </template>
                                <template x-if="getStatus() === 'alphanumeric_sn'">
                                    <span class="text-sky-700 font-bold inline-flex items-center gap-1 bg-sky-100 px-2.5 py-1 rounded-lg">
                                        ℹ Serial Number Alfanumerik (<span x-text="cleanVal().length"></span> karakter) — Tanpa Cek Luhn
                                    </span>
                                </template>
                                <template x-if="getStatus() === 'numeric_sn'">
                                    <span class="text-sky-700 font-bold inline-flex items-center gap-1 bg-sky-100 px-2.5 py-1 rounded-lg">
                                        ℹ Serial Number Numerik (<span x-text="cleanVal().length"></span> digit)
                                    </span>
                                </template>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <span class="text-[11px] font-mono text-neutral-600 bg-neutral-100 px-2 py-0.5 rounded border border-neutral-200">
                                    <strong x-text="cleanVal().length"></strong> karakter
                                </span>
                                <template x-if="cleanVal().length >= 4">
                                    <span class="text-[11px] font-mono text-blue-700 bg-blue-50 px-2 py-0.5 rounded border border-blue-200">
                                        Akhiran: <strong class="font-black text-xs" x-text="cleanVal().slice(-4)"></strong>
                                    </span>
                                </template>
                            </div>
                        </div>

                        {{-- Persuasive Soft-Guard Warning Box + Deliberate-Friction Checkbox --}}
                        <div x-show="['imei_invalid_luhn', 'invalid_length', 'invalid_sn'].includes(getStatus())" x-cloak
                            class="mt-2 p-3.5 rounded-2xl border transition-all"
                            :class="getStatus() === 'imei_invalid_luhn' ? 'bg-rose-50/80 border-rose-200 text-rose-800' : 'bg-amber-50/80 border-amber-200 text-amber-900'">
                            <p class="text-xs font-semibold leading-relaxed" x-show="getStatus() === 'imei_invalid_luhn'">
                                Nomor IMEI 15 digit ini tidak lolos pengecekan rumus standar (Luhn). Besar kemungkinan ada 1 angka salah ketik atau tertukar. Mohon cocokkan ulang dengan <span class="font-mono font-black">*#06#</span> atau stiker box.
                            </p>
                            <p class="text-xs font-semibold leading-relaxed" x-show="['invalid_length', 'invalid_sn'].includes(getStatus())">
                                Panjang IMEI/SN tidak sesuai standar umum (IMEI HP biasanya 15 digit, SN alfanumerik 6–20 karakter). Mohon periksa ulang apakah ada karakter kurang atau berlebih.
                            </p>
                            <label class="mt-2.5 flex items-start gap-2.5 cursor-pointer select-none pt-2 border-t border-current/15">
                                <input type="checkbox" wire:model.live="imeiOverrideConfirmed"
                                    class="mt-0.5 w-4 h-4 rounded border-neutral-300 text-[#A28153] focus:ring-[#D3AD7B] cursor-pointer">
                                <span class="text-xs font-bold leading-snug">
                                    Saya sudah cek ulang fisik perangkat (<span class="font-mono">*#06#</span> / stiker box) dan yakin IMEI/SN ini memang benar.
                                </span>
                            </label>
                        </div>

                        @error('imei')
                            <span class="text-xs text-rose-500 font-bold block mt-1">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="space-y-4" x-data="{ activeSlot: null }">
                        <h1 class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider block">
                            Ambil Foto HP Live (Maks. 5MB/Foto)
                        </h1>
                        <p class="text-xs text-neutral-400 -mt-2 mb-4 ml-1">Semua foto harus diambil langsung dari
                            kamera saat ini.</p>

                        @php
                            $slots = [
                                'depan' => 'Tampak Depan',
                                'belakang' => 'Tampak Belakang',
                                'kiri' => 'Samping Kiri',
                                'kanan' => 'Samping Kanan',
                                'atas' => 'Tampak Atas',
                                'bawah' => 'Tampak Bawah',
                                'box' => 'Box Belakang',
                                'kelengkapan' => 'Kelengkapan / Box',
                            ];
                        @endphp

                        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
                            @foreach ($slots as $key => $label)
                                @php
                                    $propertyName = 'photo_' . $key;
                                    $photoFile = $this->{$propertyName};
                                    $hasError = $errors->has($propertyName);
                                @endphp

                                <div x-data="{
                                    localPreview: null,
                                    triggerCamera() {
                                        this.localPreview = null;
                                        if (this.$refs.fileInput) {
                                            this.$refs.fileInput.value = '';
                                            this.$refs.fileInput.click();
                                        }
                                    }
                                }"
                                    @reset-missing-photo-previews.window="if ($event.detail.slots && $event.detail.slots.includes('{{ $propertyName }}')) { localPreview = null; }"
                                    @reset-photo-slot.window="if ($event.detail.property === '{{ $propertyName }}') { localPreview = null; }"
                                    class="relative aspect-square rounded-3xl overflow-hidden transition-all duration-300 group
                                 {{ $photoFile ? 'border-2 border-emerald-400/80 bg-white shadow-sm' : ($hasError ? 'border-2 border-rose-400 bg-rose-50/30' : 'border-2 border-dashed bg-neutral-50/50 hover:bg-neutral-50/100 border-neutral-200 hover:border-neutral-300 cursor-pointer') }}">

                                    {{-- PREVIEW MURNI DARI BROWSER (ALPINE JS) --}}
                                    <template x-if="localPreview && !{{ $hasError ? 'true' : 'false' }}">
                                        <div class="absolute inset-0 z-20">
                                            <img :src="localPreview"
                                                class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">

                                            {{-- Label Bawah --}}
                                            <div
                                                class="absolute inset-x-0 bottom-0 bg-black/40 backdrop-blur-xs py-2 px-3 text-center pointer-events-none z-30">
                                                <span
                                                    class="text-[11px] font-bold text-white tracking-wide block truncate">{{ $label }}</span>
                                            </div>

                                            {{-- Tombol Hapus --}}
                                            <button type="button"
                                                @click.stop="localPreview = null; if ($refs.fileInput) { $refs.fileInput.value = ''; } $wire.removePhoto('{{ $propertyName }}')"
                                                class="absolute top-2 right-2 bg-white/80 hover:bg-white text-neutral-800 p-2 rounded-xl backdrop-blur-md shadow-sm transition hover:scale-105 active:scale-95 z-40 flex items-center justify-center cursor-pointer"
                                                title="Hapus foto ini">
                                                <svg class="w-3.5 h-3.5 text-rose-500" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-16v1M4 7h16" />
                                                </svg>
                                            </button>

                                            {{-- Loading Overlay (Saat proses upload ke Livewire berlangsung) --}}
                                            <div wire:loading.flex wire:target="{{ $propertyName }}"
                                                class="absolute inset-0 bg-white/60 backdrop-blur-[2px] flex items-center justify-center z-30">
                                                <svg class="animate-spin w-8 h-8 text-[#A28153]" fill="none"
                                                    viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                                        stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor"
                                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                    </path>
                                                </svg>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- TOMBOL UPLOAD KAMERA --}}
                                    <label x-show="!localPreview || {{ $hasError ? 'true' : 'false' }}"
                                        class="absolute inset-0 flex flex-col items-center justify-center p-3 text-center select-none overflow-hidden cursor-pointer z-10">
                                        <input type="file" x-ref="fileInput" accept="image/*"
                                            capture="environment" class="hidden"
                                            @change="if($event.target.files.length > 0) { localPreview = URL.createObjectURL($event.target.files[0]); } customCompressHandler($event, '{{ $propertyName }}')">
                                        <div
                                            class="absolute inset-0 flex items-center justify-center z-0 group-hover:scale-110 transition-transform duration-300">
                                            <img src="{{ asset('assets/png/' . $key . '.png') }}"
                                                alt="{{ $label }}"
                                                class="w-50 h-auto object-contain drop-shadow-sm {{ $hasError ? 'opacity-20' : 'opacity-30' }}"
                                                onerror="this.onerror=null; this.src='{{ asset('assets/png/default.png') }}';">
                                        </div>
                                        <div class="absolute bottom-3 inset-x-0">
                                            <span
                                                class="block text-[11px] font-bold tracking-wide {{ $hasError ? 'text-rose-500' : 'text-neutral-500 group-hover:text-neutral-700' }}">
                                                {{ $label }}
                                            </span>
                                        </div>
                                    </label>

                                    {{-- OVERLAY JIKA TERJADI ERROR (DILENGKAPI TOMBOL ULANGI UPLOAD) --}}
                                    @error($propertyName)
                                        <div @click="triggerCamera(); $wire.removePhoto('{{ $propertyName }}')"
                                            class="absolute inset-0 bg-rose-950/85 backdrop-blur-xs text-white p-3 z-40 flex flex-col items-center justify-center text-center cursor-pointer transition-all duration-200 hover:bg-rose-900/90"
                                            title="Klik untuk ambil ulang foto">
                                            <div
                                                class="w-7 h-7 rounded-full bg-rose-500 text-white flex items-center justify-center mb-1 shadow-sm shrink-0">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5"
                                                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                                </svg>
                                            </div>
                                            <span
                                                class="text-[9.5px] font-black uppercase text-rose-300 tracking-wider">Gagal
                                                Upload</span>
                                            <span
                                                class="text-[9.5px] font-bold text-white leading-tight mt-0.5 line-clamp-2 px-1 max-w-full">
                                                {{ $message }}
                                            </span>

                                            {{-- Tombol Ambil Ulang --}}
                                            <button type="button"
                                                @click.stop="triggerCamera(); $wire.removePhoto('{{ $propertyName }}')"
                                                class="mt-2 px-2.5 py-1 bg-white text-rose-700 hover:bg-rose-50 rounded-xl text-[10px] font-black shadow-md flex items-center gap-1.5 transition-all hover:scale-105 active:scale-95 cursor-pointer shrink-0">
                                                <svg class="w-3 h-3 text-rose-600" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5"
                                                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                                <span>Ambil Ulang</span>
                                            </button>
                                        </div>
                                    @enderror
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- QC SUB-STEPS (Categories) --}}
                @foreach ($categories as $index => $categoryName)
                    <div x-show="qcStep === {{ $index + 1 }}" x-transition.opacity style="display: none;"
                        class="space-y-6">
                        <h4
                            class="text-lg font-black text-[#A28153] uppercase tracking-wider border-b border-[#D3AD7B]/30 pb-2">
                            Pengecekan {{ $categoryName }}
                        </h4>

                        <div class="space-y-4">
                            @foreach ($qc_results as $i => $item)
                                @if ($item['category'] === $categoryName)
                                    <div class="bg-gray-50 p-4 rounded-xl border border-gray-100">
                                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                                            <span
                                                class="text-sm font-bold text-neutral-700">{{ $item['name'] }}</span>

                                            @if ($item['type'] === 'boolean')
                                                <div class="flex items-center gap-2">
                                                    <label class="flex items-center gap-1.5 cursor-pointer">
                                                        <input type="radio"
                                                            wire:model="qc_results.{{ $i }}.value"
                                                            value="1" class="peer hidden">
                                                        <div
                                                            class="px-4 py-2 rounded-lg text-xs font-bold border transition-all
                                                            peer-checked:bg-emerald-500 peer-checked:text-white peer-checked:border-emerald-500
                                                            text-neutral-400 border-neutral-200 bg-white hover:bg-neutral-50 flex items-center gap-1">
                                                            <svg class="w-3.5 h-3.5" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3" d="M5 13l4 4L19 7"></path>
                                                            </svg>
                                                            Berfungsi Normal
                                                        </div>
                                                    </label>
                                                    <label class="flex items-center gap-1.5 cursor-pointer">
                                                        <input type="radio"
                                                            wire:model="qc_results.{{ $i }}.value"
                                                            value="0" class="peer hidden">
                                                        <div
                                                            class="px-4 py-2 rounded-lg text-xs font-bold border transition-all
                                                            peer-checked:bg-rose-500 peer-checked:text-white peer-checked:border-rose-500
                                                            text-neutral-400 border-neutral-200 bg-white hover:bg-neutral-50 flex items-center gap-1">
                                                            <svg class="w-3.5 h-3.5" fill="none"
                                                                stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3" d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                            Bermasalah
                                                        </div>
                                                    </label>
                                                </div>
                                            @else
                                                <input type="text"
                                                    wire:model.lazy="qc_results.{{ $i }}.value"
                                                    class="p-2 text-sm border border-gray-200 rounded-lg focus:ring-[#D3AD7B] focus:border-[#D3AD7B] bg-white"
                                                    placeholder="Isi data...">
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach

                {{-- QC SUB-STEP N+1: VERDICT --}}
                <div x-show="qcStep === {{ $maxQcStep }}" x-transition.opacity style="display: none;"
                    class="space-y-6">
                    <h4
                        class="text-lg font-black text-[#A28153] uppercase tracking-wider border-b border-[#D3AD7B]/30 pb-2">
                        Kesimpulan Sistem (Auto-Verdict)</h4>
                    <p class="text-sm text-neutral-500">Berdasarkan data inspeksi yang Anda masukkan, sistem menentukan
                        bahwa perangkat ini:</p>

                    <div class="mt-4">
                        {{-- Tampilan Dinamis Berdasarkan qc_verdict --}}
                        <div x-show="$wire.qc_verdict === 'pass'"
                            class="p-6 border-2 border-emerald-500 bg-emerald-50 rounded-2xl flex flex-col items-center justify-center text-center">
                            <div
                                class="w-16 h-16 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mb-4">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                        d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <h5 class="text-xl font-black text-emerald-700 mb-1">LAYAK BELI (PASS)</h5>
                            <p class="text-sm text-emerald-600 font-medium">Seluruh komponen perangkat berfungsi 100%
                                normal.</p>
                        </div>

                        <div x-show="$wire.qc_verdict === 'conditional'"
                            class="p-6 border-2 border-[#D3AD7B] bg-[#D3AD7B]/10 rounded-2xl flex flex-col items-center justify-center text-center">
                            <div
                                class="w-16 h-16 bg-[#D3AD7B]/20 text-[#A28153] rounded-full flex items-center justify-center mb-4">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                    </path>
                                </svg>
                            </div>
                            <h5 class="text-xl font-black text-[#A28153] mb-1">BERSYARAT (NEEDS SERVICE)</h5>
                            <p class="text-sm text-[#A28153]/80 font-medium whitespace-pre-line"
                                x-text="$wire.qc_notes">
                            </p>
                        </div>

                        <div x-show="$wire.qc_verdict === 'fail'"
                            class="p-6 border-2 border-rose-500 bg-rose-50 rounded-2xl flex flex-col items-center justify-center text-center">
                            <div
                                class="w-16 h-16 bg-rose-100 text-rose-600 rounded-full flex items-center justify-center mb-4">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                        d="M6 18L18 6M6 6l12 12"></path>
                                </svg>
                            </div>
                            <h5 class="text-xl font-black text-rose-700 mb-1">TIDAK LAYAK (FAIL)</h5>
                            <p class="text-sm text-rose-700/80 font-medium whitespace-pre-line"
                                x-text="$wire.qc_notes">
                            </p>
                        </div>

                        {{-- Loading State saat hitung verdict --}}
                        <div x-show="!$wire.qc_verdict"
                            class="p-10 border-2 border-dashed border-neutral-200 bg-neutral-50 rounded-2xl flex flex-col items-center justify-center text-center">
                            <span
                                class="animate-spin w-8 h-8 border-4 border-[#A28153] border-t-transparent rounded-full mb-4"></span>
                            <p class="text-sm text-neutral-500 font-bold">Sistem sedang menganalisa data inspeksi...
                            </p>
                        </div>
                    </div>

                    <div class="space-y-2 mt-6 border-t border-neutral-100 pt-6">
                        <label class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider">Tambahan
                            Catatan Manual (Opsional)</label>
                        <textarea wire:model.live.debounce.1000ms="old_phone_additional_note" rows="3"
                            placeholder="Ketik catatan tambahan di luar analisa sistem jika ada..."
                            class="w-full p-4 bg-gray-50 shadow-sm border-2 border-transparent rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all text-sm font-medium text-neutral-700"></textarea>
                    </div>
                </div>

                {{-- Wizard Navigation Buttons --}}
                @php
                    // Validasi foto dan imei (Soft-Guard) untuk sub-step 0
                    $isPhotoValid =
                        !empty($photo_depan) &&
                        !empty($photo_belakang) &&
                        !empty($photo_kiri) &&
                        !empty($photo_kanan) &&
                        !empty($photo_kelengkapan);
                    $imeiCheck = !empty(trim((string) $imei))
                        ? ($imeiValidation ?? \App\Support\ImeiValidator::validate((string) $imei))
                        : null;
                    $isImeiHardBlocked = $imeiCheck && ($imeiCheck['type'] ?? '') === 'invalid_chars';
                    $needsImeiOverride = $imeiCheck && !($imeiCheck['valid'] ?? false) && !$isImeiHardBlocked;
                    $isImeiValid = !empty(trim((string) $imei)) && !$isImeiHardBlocked && (!$needsImeiOverride || $imeiOverrideConfirmed);
                    $isStep0Valid = $isImeiValid && $isPhotoValid;
                @endphp
                <div
                    class="flex flex-col md:flex-row justify-between items-center mt-8 pt-4 border-t border-neutral-100 gap-4">
                    <div class="w-full md:w-auto flex justify-start">
                        <button x-show="qcStep > 0" type="button" @click="qcStep--"
                            class="text-neutral-500 hover:text-neutral-800 font-bold px-4 py-3 transition-colors flex items-center gap-2 border md:border-none border-neutral-200 rounded-xl md:rounded-none w-full md:w-auto justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Mundur
                        </button>
                        <button x-show="qcStep === 0" type="button" @click="step = 1"
                            class="text-neutral-500 hover:text-neutral-800 font-bold px-4 py-3 transition-colors flex items-center gap-2 border md:border-none border-neutral-200 rounded-xl md:rounded-none w-full md:w-auto justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Kembali ke Specs
                        </button>
                    </div>

                    <div class="w-full md:w-auto flex justify-end">
                        <button x-show="qcStep === 0" type="button" @click="qcStep++"
                            {{ $isStep0Valid ? '' : 'disabled' }}
                            class="px-6 py-3 rounded-xl font-bold transition-all flex items-center justify-center gap-2 w-full md:w-auto
                            {{ $isStep0Valid ? 'bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-white shadow-md shadow-[#A28153]/30' : 'bg-neutral-200 text-neutral-400 cursor-not-allowed' }}">
                            Mulai Ceklis
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                            </svg>
                        </button>

                        <button x-show="qcStep > 0 && qcStep < {{ $maxQcStep }}" type="button"
                            x-data="{ isCalculating: false }"
                            @click="if (qcStep === {{ $maxQcStep - 1 }}) { isCalculating = true; $wire.calculateAutoVerdict().then(() => { qcStep++; isCalculating = false; }) } else { qcStep++ }"
                            :disabled="isCalculating"
                            class="px-6 py-3 rounded-xl font-bold transition-all flex items-center justify-center gap-2 w-full md:w-auto"
                            :class="isCalculating ? 'bg-[#D3AD7B]/80 text-white cursor-not-allowed' :
                                'bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-white shadow-md shadow-[#A28153]/30'">

                            <span x-show="!isCalculating" class="flex items-center gap-2">
                                Lanjut
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                                </svg>
                            </span>

                            <span x-show="isCalculating" class="flex items-center gap-2" style="display: none;">
                                <svg class="animate-spin w-4 h-4 text-white" xmlns="http://www.w3.org/2000/svg"
                                    fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                        stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor"
                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                    </path>
                                </svg>
                                Memproses Kesimpulan...
                            </span>
                        </button>

                        <button x-show="qcStep === {{ $maxQcStep }}" type="button"
                            @click="$wire.qc_verdict === 'fail' ? $wire.submit() : step = 3"
                            :disabled="!$wire.qc_verdict"
                            class="px-6 py-3 rounded-xl font-bold transition-all flex items-center justify-center gap-2 w-full md:w-auto"
                            :class="!$wire.qc_verdict ? 'bg-neutral-200 text-neutral-400 cursor-not-allowed' : ($wire
                                .qc_verdict === 'fail' ? 'bg-rose-600 hover:bg-rose-700 text-white' :
                                'bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-white shadow-md shadow-[#A28153]/30'
                            )">
                            <span
                                x-text="$wire.qc_verdict === 'fail' ? 'Batalkan Transaksi' : 'Lanjut Kondisi Harga'"></span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                            </svg>
                        </button>
                    </div>
                </div>

            </div>
        </div>

        {{-- STEP 3: Condition & Price (Original) --}}
        <div x-show="step === 3" x-transition:enter="transition ease-out duration-300 delay-100"
            x-transition:enter-start="opacity-0 translate-x-4" x-transition:enter-end="opacity-100 translate-x-0"
            style="display: none;" class="space-y-8">

            <h3 class="text-lg md:text-xl uppercase font-black text-neutral-800 px-1">Inspeksi Minus / Penyesuaian
                Harga</h3>
            <div class="bg-[#D3AD7B]/10 border border-[#D3AD7B]/30 p-4 rounded-xl">
                <p class="text-sm font-bold text-[#A28153] mb-1">Potongan Harga Otomatis</p>
                <p class="text-xs text-[#A28153]/90">Tandai cacat fisik atau fungsi yang mengurangi nilai jual. Data
                    dari
                    Ceklis QC sebelumnya bisa Anda gunakan sebagai patokan.</p>
            </div>

            <div class="space-y-8 bg-white p-6 rounded-2xl shadow-sm border border-neutral-100">
                @if ($base_price > 0 && count($device_rules) > 0)
                    <div class="p-4 bg-[#D3AD7B]/10 border border-[#D3AD7B]/30 rounded-xl mb-6">
                        <p class="text-sm font-bold text-[#A28153] mb-2">Harga Dasar (Mulus 100%): Rp
                            {{ number_format($base_price, 0, ',', '.') }}</p>
                    </div>

                    @php
                        $groupedRules = collect($device_rules)->groupBy('category');
                    @endphp

                    @foreach ($groupedRules as $category => $rules)
                        <div class="space-y-3 mb-8"
                            wire:key="rule-cat-{{ \Illuminate\Support\Str::slug($category) }}">
                            <h1 class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider block">
                                {{ $category }}
                            </h1>

                            <div class="flex flex-wrap gap-3">
                                @foreach ($rules as $rule)
                                    @php
                                        $isSelected = $rule['is_multiple']
                                            ? !empty($selected_rules[$rule['key']])
                                            : ($selected_rules[$category] ?? '') === $rule['key'];
                                    @endphp
                                    <button type="button" wire:key="rule-btn-{{ $rule['key'] }}"
                                        wire:click="toggleRule('{{ $rule['key'] }}', '{{ $category }}', {{ $rule['is_multiple'] ? 'true' : 'false' }})"
                                        class="py-2.5 px-4 rounded-xl flex items-center justify-center transition-all cursor-pointer select-none text-sm font-bold border-2
                                        {{ $isSelected
                                            ? 'border-[#D3AD7B] bg-[#D3AD7B]/15 text-[#A28153] shadow-xs ring-2 ring-[#D3AD7B]/20'
                                            : 'border-transparent bg-white text-neutral-600 shadow-xs hover:border-[#D3AD7B]/40 hover:bg-neutral-50' }}">

                                        @if ($isSelected)
                                            <svg class="w-4 h-4 mr-1.5 text-[#A28153] shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                            </svg>
                                        @endif
                                        <span>{{ $rule['name'] }}</span>
                                    </button>
                                @endforeach
                            </div>

                            @php
                                $selectedDesc = null;
                                $selectedTitle = null;
                                if (str_contains(strtolower($category), 'kelengkapan')) {
                                    $descs = [];
                                    foreach ($rules as $rule) {
                                        if (!empty($selected_rules[$rule['key']]) && !empty($rule['description'])) {
                                            $descs[] = "<strong>{$rule['name']}</strong>: {$rule['description']}";
                                        }
                                    }
                                    if (count($descs) > 0) {
                                        $selectedDesc = implode('<br>', $descs);
                                        $selectedTitle = 'Catatan ' . $category;
                                    }
                                } else {
                                    if (isset($selected_rules[$category])) {
                                        $selectedKey = $selected_rules[$category];
                                        $selectedRule = collect($rules)->firstWhere('key', $selectedKey);
                                        if ($selectedRule && !empty($selectedRule['description'])) {
                                            $selectedDesc = $selectedRule['description'];
                                            $selectedTitle = 'Info ' . $selectedRule['name'];
                                        }
                                    }
                                }
                            @endphp

                            @if ($selectedDesc)
                                <div
                                    class="mt-3 p-3 rounded-xl flex items-start gap-3 transition-all duration-300 ease-out">
                                    <div class="mt-0.5 text-[#D3AD7B]">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-[#A28153] mb-0.5">{{ $selectedTitle }}</p>
                                        <p class="text-xs text-[#A28153]/80 leading-relaxed">{!! $selectedDesc !!}
                                        </p>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                @else
                    <div class="p-6 bg-neutral-50 rounded-2xl text-center border border-neutral-200">
                        <p class="text-sm font-medium text-neutral-500">Silakan pilih perangkat pada langkah
                            sebelumnya untuk memuat formulir kondisi.</p>
                    </div>
                @endif

                <div class="space-y-3 pt-6 border-t border-neutral-100">
                    <h1 class="text-xs font-black text-neutral-500 uppercase ml-1 tracking-wider block">Catatan
                        Tambahan Minus Harga</h1>
                    <textarea wire:model.lazy="old_phone_additional_note" rows="3"
                        placeholder="Jelaskan kondisi detail jika ada minus..."
                        class="w-full p-4 bg-gray-50 shadow-sm border-2 border-transparent rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all font-medium text-neutral-700"></textarea>
                </div>

                <div class="space-y-3 pt-4 border-t border-neutral-100">
                    <div class="flex items-center justify-between gap-2">
                        <h1 class="text-xs font-black text-amber-700 uppercase ml-1 tracking-wider block">
                            Catatan Nego Harga <span class="text-neutral-400 font-semibold normal-case">(Opsional — Untuk Approval Pusat)</span>
                        </h1>
                    </div>
                    <textarea wire:model.lazy="catatan_harga" rows="3"
                        placeholder="Contoh: Customer nego harga menjadi Rp X.XXX.XXX karena unit masih mulus / fullset / baterai sehat..."
                        class="w-full p-4 bg-amber-50/40 shadow-sm border-2 border-amber-200/70 rounded-2xl focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 outline-none transition-all font-medium text-neutral-700"></textarea>
                    @error('catatan_harga')
                        <span class="text-xs text-rose-500 font-bold block mt-1">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            @php
                $rulesValid = false;
                if ($base_price > 0 && count($device_rules) > 0) {
                    $requiredCategories = collect($device_rules)
                        ->filter(function ($rule) {
                            return !$rule['is_multiple'];
                        })
                        ->pluck('category')
                        ->unique();

                    $filledCategoriesCount = collect($selected_rules)
                        ->filter(function ($value, $key) use ($requiredCategories) {
                            return $requiredCategories->contains($key) && !empty($value);
                        })
                        ->count();

                    $rulesValid = $filledCategoriesCount === $requiredCategories->count();
                }
            @endphp

            <div class="flex justify-between items-center pt-4 pb-10">
                <button type="button" @click="step = 2"
                    class="text-neutral-500 hover:text-neutral-800 font-bold px-6 py-4 transition-colors flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Kembali ke QC
                </button>
                <button type="button" @click="step = 4" {{ $rulesValid ? '' : 'disabled' }}
                    class="px-8 py-4 rounded-2xl font-black transition-all flex items-center gap-2 shadow-lg active:scale-95
                {{ $rulesValid ? 'bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-white shadow-[#A28153]/30' : 'bg-neutral-200 text-neutral-400 cursor-not-allowed pointer-events-none' }}">
                    Cek Ringkasan
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M14 5l7 7m0 0l7-7m-7 7h18"></path>
                    </svg>
                </button>
            </div>
        </div>

        {{-- STEP 4: Summary & Submit --}}
        <div x-show="step === 4" x-transition:enter="transition ease-out duration-300 delay-100"
            x-transition:enter-start="opacity-0 translate-x-4" x-transition:enter-end="opacity-100 translate-x-0"
            style="display: none;" class="space-y-6">
            <div
                class="bg-white text-neutral-900 rounded-[2.5rem] p-8 md:p-10 shadow-sm border border-neutral-100 relative overflow-hidden">
                <h4
                    class="text-[#A28153] font-bold uppercase tracking-widest text-xs mb-6 relative z-10 flex items-center gap-2">
                    Ringkasan Unit Anda
                    <span class="w-2 h-2 bg-[#D3AD7B] rounded-full animate-pulse"></span>
                </h4>
                {{-- Form Input Khusus Role FL --}}
                @if (Auth::user())
                    <div class="mb-8 space-y-6">
                        {{-- Section: Data Identitas Pelanggan (Pemilik Unit) --}}
                        <div class="p-6 bg-neutral-50 rounded-3xl border border-neutral-100 space-y-4">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-black text-neutral-400 uppercase tracking-widest">
                                    Informasi Pelanggan (Pemilik Perangkat)
                                </p>
                                @if ($isExistingUserFound)
                                    <span
                                        class="text-[10px] font-bold text-amber-700 bg-amber-100/80 px-2.5 py-1 rounded-lg border border-amber-300/60 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Pelanggan Terdaftar
                                    </span>
                                @endif
                            </div>

                            {{-- Card Preview Data Pelanggan Lama --}}
                            @if ($isExistingUserFound && $existingUserPreview)
                                <div
                                    class="p-4 md:p-5 bg-linear-to-r from-amber-50 via-[#D3AD7B]/10 to-amber-50 border-2 border-[#D3AD7B]/50 rounded-2xl flex flex-col gap-3 shadow-xs transition-all animate-fadeIn">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="w-9 h-9 rounded-xl bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-black flex items-center justify-center shrink-0 shadow-xs font-bold text-sm">
                                                {{ strtoupper(substr($existingUserPreview['name'], 0, 2)) }}
                                            </div>
                                            <div>
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <h4 class="font-bold text-neutral-900 text-sm md:text-base">
                                                        {{ $existingUserPreview['name'] }}
                                                    </h4>
                                                    <span
                                                        class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-[#A28153] text-black">
                                                        User Terdaftar
                                                    </span>
                                                </div>
                                                <p class="text-xs text-neutral-600 font-medium mt-0.5">
                                                    {{ $existingUserPreview['email'] }} &bull;
                                                    {{ $existingUserPreview['phone'] }}
                                                </p>
                                            </div>
                                        </div>
                                        <button type="button" wire:click="resetExistingCustomer"
                                            class="text-xs font-bold text-rose-600 hover:text-rose-700 hover:bg-rose-50 px-2.5 py-1.5 rounded-lg transition-colors shrink-0 cursor-pointer">
                                            Reset Form
                                        </button>
                                    </div>

                                    <div
                                        class="text-xs text-neutral-700 bg-white/90 p-3 rounded-xl border border-[#D3AD7B]/30 space-y-1.5">
                                        <p class="text-[11px] text-[#A28153] font-bold flex items-center gap-1.5">
                                            <svg class="w-4 h-4 text-[#A28153] shrink-0" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            Data pelanggan lama telah dimuat otomatis. Anda dapat langsung
                                            menggunakannya atau mengedit formulir di bawah jika ada perubahan data.
                                        </p>
                                    </div>
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {{-- Input Mobile Phone (Model B: Tombol Cek di Kanan Luar Inputan) --}}
                                <div class="flex flex-col gap-1">
                                    <div class="flex items-center justify-between">
                                        <label for="mobilePhone"
                                            class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">
                                            Nomor HP <span class="text-rose-500">*</span>
                                        </label>
                                        <span class="text-[10px] text-neutral-400 font-medium">
                                            Tekan Enter atau klik Cek
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="relative flex-1">
                                            <input type="tel" id="mobilePhone" wire:model="mobilePhone"
                                                wire:keydown.enter.prevent="searchCustomerByPhone" required
                                                class="w-full px-4 py-3 text-sm bg-white border @error('mobilePhone') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                                placeholder="Contoh: 08123456789">
                                        </div>
                                        <button type="button" wire:click="searchCustomerByPhone"
                                            wire:loading.attr="disabled" wire:target="searchCustomerByPhone"
                                            class="shrink-0 px-4 py-3 bg-[#D3AD7B] hover:bg-[#A28153] text-black font-bold text-xs rounded-xl shadow-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50 active:scale-[0.98]">
                                            <span wire:loading.remove wire:target="searchCustomerByPhone"
                                                class="flex items-center gap-1.5">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24"
                                                    stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2.5"
                                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                </svg>
                                                <span>Cek No HP</span>
                                            </span>
                                            <span wire:loading wire:target="searchCustomerByPhone"
                                                class="flex items-center gap-1.5">
                                                <svg class="animate-spin h-4 w-4 text-black"
                                                    xmlns="http://www.w3.org/2000/svg" fill="none"
                                                    viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10"
                                                        stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor"
                                                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                    </path>
                                                </svg>
                                                <span>Mencari...</span>
                                            </span>
                                        </button>
                                    </div>
                                    @error('mobilePhone')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>

                                {{-- Input Nama --}}
                                <div class="flex flex-col gap-1">
                                    <label for="name"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Nama
                                        Lengkap <span class="text-rose-500">*</span></label>
                                    <input type="text" id="name" wire:model="name" required
                                        class="w-full px-4 py-3 text-sm bg-white border @error('name') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Masukkan nama lengkap">
                                    @error('name')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>

                                {{-- Input Email --}}
                                <div class="flex flex-col gap-1">
                                    <label for="email"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Email
                                        <span class="text-rose-500">*</span></label>
                                    <input type="email" id="email" wire:model="email" required
                                        class="w-full px-4 py-3 text-sm bg-white border @error('email') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Contoh: user@email.com">
                                    @error('email')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>

                                {{-- Input Domisili --}}
                                <div class="flex flex-col gap-1">
                                    <label for="domisili"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Domisili
                                        (Alamat Singkat) <span class="text-rose-500">*</span></label>
                                    <input type="text" id="domisili" wire:model="domisili" required
                                        class="w-full px-4 py-3 text-sm bg-white border @error('domisili') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Contoh: Jakarta Selatan">
                                    @error('domisili')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        {{-- Section: Pilihan Mode Transaksi (Jual Putus vs Tukar Tambah / Trade-In) --}}
                        <div
                            class="p-5 bg-linear-to-br from-indigo-50/80 to-purple-50/70 rounded-3xl border border-indigo-200/70 space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-black text-indigo-800 uppercase tracking-widest">
                                    Jenis Transaksi Pembelian
                                </p>
                                @if ($isTradeIn)
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-indigo-600 text-white uppercase tracking-wider">
                                        Mode Trade-In Aktif
                                    </span>
                                @endif
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <button type="button" wire:click="$set('isTradeIn', false)"
                                    class="p-3.5 rounded-2xl border-2 text-left transition-all cursor-pointer {{ !$isTradeIn ? 'bg-white border-neutral-900 shadow-sm' : 'bg-white/60 border-neutral-200 hover:bg-white text-neutral-600' }}">
                                    <div class="font-black text-sm text-neutral-900">Jual Saja</div>
                                    <div class="text-[11px] text-neutral-500 mt-0.5">Uang ditransfer penuh oleh Finance
                                        ke rekening customer.</div>
                                </button>
                                <button type="button" wire:click="$set('isTradeIn', true)"
                                    class="p-3.5 rounded-2xl border-2 text-left transition-all cursor-pointer {{ $isTradeIn ? 'bg-indigo-600 border-indigo-700 text-white shadow-md shadow-indigo-600/20' : 'bg-white/60 border-indigo-200 hover:bg-white text-neutral-700' }}">
                                    <div
                                        class="font-black text-sm {{ $isTradeIn ? 'text-white' : 'text-indigo-900' }}">
                                        Tukar Tambah</div>
                                    <div
                                        class="text-[11px] {{ $isTradeIn ? 'text-indigo-100' : 'text-neutral-500' }} mt-0.5">
                                        Potong langsung di POS Kasir tanpa transfer bolak-balik.</div>
                                </button>
                            </div>
                            @if ($isTradeIn)
                                <div
                                    class="text-xs text-indigo-900 bg-white/80 border border-indigo-200 rounded-xl p-3 leading-relaxed">
                                    <strong>Alur Trade-In:</strong> Setelah pengajuan ini disetujui (Approved), status
                                    menjadi <strong>Siap Trade-In</strong> dan langsung bisa ditarik di layar
                                    <strong>POS Kasir</strong>. Rekening bank customer di bawah bersifat
                                    <strong>opsional</strong> (hanya diperlukan jika HP target lebih murah / Downgrade).
                                </div>
                            @endif
                        </div>

                        {{-- Section: Informasi Account Transfer User --}}
                        <div class="p-6 bg-neutral-50 rounded-3xl border border-neutral-100 space-y-4">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-black text-neutral-400 uppercase tracking-widest">
                                    Informasi Rekening Transfer User @if ($isTradeIn)
                                        <span class="text-indigo-600">(Opsional untuk Upgrade/Impas)</span>
                                    @endif
                                </p>
                                @if ($isExistingUserFound)
                                    <span class="text-[10px] font-bold text-neutral-500">
                                        * Dapat diubah jika menggunakan rekening baru
                                    </span>
                                @endif
                            </div>

                            {{-- Pilihan Rekening Tersimpan (Multi-Bank jika ada) --}}
                            @if ($isExistingUserFound && !empty($existingUserPreview['banks']))
                                <div class="p-3 bg-white/90 rounded-2xl border border-[#D3AD7B]/40 space-y-2">
                                    <p class="text-[10px] font-black text-[#A28153] uppercase tracking-widest">
                                        Pilih Rekening Tersimpan (Klik untuk Memuat ke Form):
                                    </p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        @foreach ($existingUserPreview['banks'] as $bankItem)
                                            @php
                                                $isSelectedBank =
                                                    (!empty($bankItem['id']) && $selectedBankId == $bankItem['id']) ||
                                                    ($bank_name === $bankItem['bank_name'] &&
                                                        $account_number == $bankItem['account_number']);
                                            @endphp
                                            <button type="button"
                                                wire:click="selectBankAccount({{ $bankItem['id'] ?? 'null' }})"
                                                class="p-2.5 rounded-xl border text-left transition-all flex items-center justify-between gap-2 cursor-pointer {{ $isSelectedBank ? 'bg-[#A28153] text-black border-[#A28153] shadow-xs' : 'bg-white hover:bg-neutral-50 text-neutral-800 border-neutral-200/80' }}">
                                                <div class="truncate">
                                                    <span
                                                        class="font-bold text-xs uppercase block">{{ $bankItem['bank_name'] }}
                                                        - {{ $bankItem['account_number'] }}</span>
                                                    <span class="text-[11px] block truncate opacity-85">a.n
                                                        {{ $bankItem['account_name'] }}</span>
                                                </div>
                                                @if ($isSelectedBank)
                                                    <svg class="w-4 h-4 text-black shrink-0" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            d="M5 13l4 4L19 7" />
                                                    </svg>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                {{-- Input Nama Bank --}}
                                <div class="flex flex-col gap-1">
                                    <label for="bank_name"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Nama
                                        Bank @if (!$isTradeIn)
                                            <span class="text-rose-500">*</span>
                                        @endif
                                    </label>
                                    <input type="text" id="bank_name" wire:model="bank_name"
                                        @if (!$isTradeIn) required @endif
                                        class="w-full px-4 py-3 text-sm bg-white border @error('bank_name') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Masukkan Nama Bank">
                                    @error('bank_name')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>

                                {{-- Input Nomor Rekening --}}
                                <div class="flex flex-col gap-1">
                                    <label for="account_number"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Nomor
                                        Rekening @if (!$isTradeIn)
                                            <span class="text-rose-500">*</span>
                                        @endif
                                    </label>
                                    <input type="number" id="account_number" wire:model="account_number"
                                        @if (!$isTradeIn) required @endif
                                        class="w-full px-4 py-3 text-sm bg-white border @error('account_number') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Contoh: 3121321312312">
                                    @error('account_number')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>

                                {{-- Input Nama Pemilik Rekening --}}
                                <div class="flex flex-col gap-1 md:col-span-2">
                                    <label for="account_name"
                                        class="text-[10px] font-black text-neutral-500 uppercase tracking-widest">Nama
                                        Pemilik Rekening @if (!$isTradeIn)
                                            <span class="text-rose-500">*</span>
                                        @endif
                                    </label>
                                    <input type="text" id="account_name" wire:model="account_name"
                                        @if (!$isTradeIn) required @endif
                                        class="w-full px-4 py-3 text-sm bg-white border @error('account_name') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                        placeholder="Contoh: Nama Pemilik Rekening">
                                    @error('account_name')
                                        <span class="text-red-500 text-xs mt-0.5">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        {{-- Section: Pilih Tenaga Penjual (Sales) --}}
                        <div class="p-6 bg-neutral-50 rounded-3xl border border-neutral-100 space-y-4">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-black text-neutral-400 uppercase tracking-widest">
                                    Tenaga Penjual (Sales)
                                </p>
                                <span
                                    class="text-[10px] font-bold text-amber-600 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200/60">
                                    Wajib Dipilih
                                </span>
                            </div>

                            @if ($selected_sales_id)
                                @php
                                    $salesObj = \App\Models\Employe::with('branch')->find($selected_sales_id);
                                @endphp
                                <div
                                    class="p-4 bg-[#D3AD7B]/10 border border-[#D3AD7B]/30 rounded-2xl flex items-center justify-between gap-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="w-10 h-10 rounded-xl bg-linear-to-br from-[#D3AD7B] to-[#A28153] text-black flex items-center justify-center font-bold text-sm shadow-sm">
                                            {{ strtoupper(substr($salesObj->name ?? 'S', 0, 2)) }}
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black text-[#A28153] uppercase tracking-widest">
                                                Sales Terpilih</p>
                                            <h4 class="font-bold text-neutral-800 text-sm md:text-base">
                                                {{ $salesObj->name ?? '-' }}</h4>
                                            <p class="text-xs text-neutral-500 font-mono">
                                                No. Karyawan: {{ $salesObj->employee_no ?? 'N/A' }}
                                                @if ($salesObj && $salesObj->branch)
                                                    &bull; Cabang: {{ $salesObj->branch->name }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    <button type="button" wire:click="clearSelectedSales"
                                        class="text-rose-500 hover:bg-rose-50 px-3 py-1.5 rounded-lg transition-colors font-bold text-sm">
                                        Ganti Sales
                                    </button>
                                </div>
                            @else
                                <div class="relative" x-data="{ openSalesDropdown: true }"
                                    @click.outside="openSalesDropdown = false">
                                    <div class="relative flex items-center">
                                        <div
                                            class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-neutral-400">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                                stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0z" />
                                            </svg>
                                        </div>
                                        <input type="text" wire:model.live.debounce.300ms="searchSales"
                                            @focus="openSalesDropdown = true"
                                            class="w-full pl-11 pr-12 py-3 text-sm bg-white border @error('selected_sales_id') border-red-500 @else border-neutral-200 @enderror rounded-xl focus:outline-none focus:border-[#D3AD7B] focus:ring-4 focus:ring-[#D3AD7B]/20 transition-colors"
                                            placeholder="Ketik nama sales atau nomor karyawan (min. 2 karakter)...">
                                        <div wire:loading wire:target="searchSales"
                                            class="absolute right-4 text-[#A28153]">
                                            <svg class="animate-spin h-5 w-5" xmlns="http://www.w3.org/2000/svg"
                                                fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                                    stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor"
                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                </path>
                                            </svg>
                                        </div>
                                    </div>

                                    @if (strlen($searchSales) >= 2)
                                        <div x-show="openSalesDropdown"
                                            class="bg-white border border-[#D3AD7B]/30 rounded-2xl shadow-xl max-h-60 overflow-y-auto divide-y divide-neutral-100 mt-2 z-50 relative overflow-hidden">
                                            @forelse($this->salesResults as $salesEmp)
                                                <div wire:click="selectSales({{ $salesEmp->id }})"
                                                    class="p-4 hover:bg-[#D3AD7B]/10 cursor-pointer transition-colors flex justify-between items-center group">
                                                    <div class="flex items-center gap-3">
                                                        <div
                                                            class="w-8 h-8 rounded-lg bg-neutral-100 group-hover:bg-white text-neutral-700 flex items-center justify-center font-bold text-xs">
                                                            {{ strtoupper(substr($salesEmp->name, 0, 2)) }}
                                                        </div>
                                                        <div>
                                                            <h4
                                                                class="font-bold text-neutral-800 text-sm group-hover:text-[#A28153] transition-colors">
                                                                {{ $salesEmp->name }}
                                                            </h4>
                                                            <p class="text-xs text-neutral-500 font-mono">
                                                                {{ $salesEmp->employee_no ?? 'N/A' }}
                                                                @if ($salesEmp->branch)
                                                                    &bull; {{ $salesEmp->branch->name }}
                                                                @endif
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <span
                                                        class="text-[#A28153] font-bold text-xs opacity-0 group-hover:opacity-100 transition-opacity bg-white px-2.5 py-1 rounded-md border border-[#D3AD7B]/30">
                                                        Pilih
                                                    </span>
                                                </div>
                                            @empty
                                                <div class="p-4 text-center text-neutral-500 text-xs font-medium">
                                                    Karyawan / Sales tidak ditemukan di unit bisnis & cabang ini.
                                                </div>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @error('selected_sales_id')
                                <span class="text-red-500 text-xs font-bold block">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                @endif
                <div class="space-y-6 relative">
                    <div class="bg-neutral-50 rounded-3xl p-6">
                        <div class="flex flex-col gap-1 border-b border-neutral-200 pb-5 mb-5">
                            <span class="text-[10px] font-black text-neutral-400 uppercase tracking-widest">Model
                                Perangkat</span>
                            <span class="text-2xl font-bold text-neutral-800">{{ $selected_model_name ?? '-' }}</span>
                        </div>

                        <div class="grid grid-cols-2 gap-6">
                            <div class="flex flex-col gap-1">
                                <span
                                    class="text-[10px] font-black text-neutral-400 uppercase tracking-widest">Brand</span>
                                <span class="font-bold text-[#A28153]">{{ $selected_brand_id ?? '-' }}</span>
                            </div>
                            <div class="flex flex-col gap-1">
                                <span
                                    class="text-[10px] font-black text-neutral-400 uppercase tracking-widest">Kategori
                                    /
                                    Proyek</span>
                                <span class="font-bold text-neutral-800">
                                    {{ $selected_categoryName ?? '-' }} / {{ $selected_proyek ?? '-' }}
                                </span>
                            </div>
                        </div>

                        @php
                            $summaryImeiRaw = trim((string) ($imei ?? ''));
                            $summaryImeiCheck = $summaryImeiRaw !== ''
                                ? ($imeiValidation ?? \App\Support\ImeiValidator::validate($summaryImeiRaw))
                                : null;
                            $summaryImeiClean = $summaryImeiCheck['clean'] ?? strtoupper(preg_replace('/[\s\-\.]/', '', $summaryImeiRaw));
                            $summaryImeiType = $summaryImeiCheck['type'] ?? 'empty';
                            $summaryImeiLen = strlen($summaryImeiClean);
                            $summaryImeiPrefix = $summaryImeiLen >= 4 ? substr($summaryImeiClean, 0, -4) : $summaryImeiClean;
                            $summaryImeiSuffix = $summaryImeiLen >= 4 ? substr($summaryImeiClean, -4) : '';
                        @endphp

                        <div class="border-t border-neutral-200 pt-5 mt-5">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                <span class="text-[10px] font-black text-neutral-400 uppercase tracking-widest">
                                    IMEI / Serial Number Perangkat
                                </span>
                                <button type="button"
                                    @click="step = 2; $dispatch('set-qc-step', { qcStep: 0 }); window.scrollTo({ top: 0, behavior: 'smooth' })"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-[#A28153] hover:text-neutral-900 bg-white hover:bg-[#D3AD7B]/15 border border-[#D3AD7B]/40 px-3 py-1.5 rounded-xl transition-colors cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                    </svg>
                                    Ubah di Step 2
                                </button>
                            </div>

                            @if ($summaryImeiClean !== '')
                                <div class="font-mono text-lg md:text-xl font-black tracking-wider text-neutral-900 break-all">
                                    @if ($summaryImeiLen >= 4)
                                        <span>{{ $summaryImeiPrefix }}</span><span class="text-[#A28153] bg-[#D3AD7B]/20 px-1.5 py-0.5 rounded-lg border border-[#D3AD7B]/40">{{ $summaryImeiSuffix }}</span>
                                    @else
                                        <span>{{ $summaryImeiClean }}</span>
                                    @endif
                                </div>
                            @else
                                <span class="text-sm font-bold text-rose-500">Belum diisi</span>
                            @endif

                            <div class="flex flex-wrap items-center gap-2 mt-2.5 text-xs">
                                @if ($summaryImeiType === 'imei_valid')
                                    <span class="bg-emerald-100 text-emerald-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ✓ IMEI 15 Digit Valid (Luhn Terverifikasi)
                                    </span>
                                @elseif ($summaryImeiType === 'imei_14_digit')
                                    <span class="bg-amber-100 text-amber-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ⚠ IMEI 14 Digit (Tanpa Check Digit)
                                    </span>
                                @elseif ($summaryImeiType === 'alphanumeric_sn')
                                    <span class="bg-sky-100 text-sky-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ℹ Serial Number Alfanumerik
                                    </span>
                                @elseif ($summaryImeiType === 'numeric_sn')
                                    <span class="bg-sky-100 text-sky-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ℹ Serial Number Numerik
                                    </span>
                                @elseif ($summaryImeiType === 'imei_invalid_luhn')
                                    @if ($imeiOverrideConfirmed)
                                        <span class="bg-amber-100 text-amber-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                            ⚠ Luhn Tidak Cocok (Override Dikonfirmasi)
                                        </span>
                                    @else
                                        <span class="bg-rose-100 text-rose-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                            ⚠ Luhn Tidak Cocok (Perlu Cek Ulang)
                                        </span>
                                    @endif
                                @elseif (in_array($summaryImeiType, ['invalid_length', 'invalid_sn']))
                                    @if ($imeiOverrideConfirmed)
                                        <span class="bg-amber-100 text-amber-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                            ⚠ Panjang Tidak Standar (Override Dikonfirmasi)
                                        </span>
                                    @else
                                        <span class="bg-rose-100 text-rose-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                            ⚠ Panjang Tidak Standar (Perlu Cek Ulang)
                                        </span>
                                    @endif
                                @elseif ($summaryImeiType === 'invalid_chars')
                                    <span class="bg-rose-100 text-rose-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ✕ Karakter Simbol Tidak Valid
                                    </span>
                                @else
                                    <span class="bg-rose-100 text-rose-700 font-bold inline-flex items-center gap-1 px-2.5 py-1 rounded-lg">
                                        ⚠ IMEI / SN Belum Diisi
                                    </span>
                                @endif

                                @if ($summaryImeiClean !== '')
                                    <span class="text-[11px] font-mono text-neutral-600 bg-white px-2 py-0.5 rounded border border-neutral-200">
                                        <strong>{{ $summaryImeiLen }}</strong> karakter
                                    </span>
                                    @if ($summaryImeiLen >= 4)
                                        <span class="text-[11px] font-mono text-blue-700 bg-blue-50 px-2 py-0.5 rounded border border-blue-200">
                                            Akhiran: <strong class="font-black text-xs">{{ $summaryImeiSuffix }}</strong>
                                        </span>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    <div
                        class="bg-[#D3AD7B]/10 rounded-3xl p-5 border border-[#D3AD7B]/30 flex items-center justify-between gap-4">
                        <div class="text-xs">
                            <p class="font-black text-[#A28153]">Estimasi Harga Jual Anda</p>
                            <p class="text-[#A28153]/80 font-medium">Berdasarkan kondisi yang Anda cantumkan.</p>

                        </div>
                        <div class="text-right">
                            {{-- TAMPILAN NORMAL --}}
                            <div class="flex items-center justify-end gap-3">
                                <p class="text-2xl md:text-3xl font-black text-[#A28153]">
                                    Rp <span
                                        x-text="new Intl.NumberFormat('id-ID').format($wire.final_price || 0)"></span>
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- Input Opsional Rencana Harga Jual Per-IMEI (Khusus Unit Bisnis Second) --}}
                    @if(\App\Models\BusinessUnit::isSecondUnitBuId(auth()->user()?->getActiveBusinessUnitId()))
                        <div class="mt-4 bg-neutral-50 rounded-3xl p-5 border border-neutral-200/80">
                            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                                <div>
                                    <label for="target_sell_price" class="text-xs font-black text-neutral-800 uppercase tracking-wider flex items-center gap-1.5">
                                        <span>Rencana Harga Jual Toko (Opsional)</span>
                                        <span class="px-2 py-0.5 text-[10px] font-bold bg-indigo-100 text-indigo-700 rounded-full normal-case">Per-IMEI</span>
                                    </label>
                                    <p class="text-[11px] text-neutral-500 mt-1">
                                        Otomatis dipasang ke stok IMEI setelah pembayaran selesai. Unit second akan ditahan dari katalog online hingga harga jual terisi.
                                    </p>
                                </div>
                                <div class="w-full md:w-64 shrink-0">
                                    <div class="relative">
                                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-xs font-bold text-neutral-400">Rp</span>
                                        <input id="target_sell_price" type="text" inputmode="numeric"
                                            wire:model.live.debounce.300ms="target_sell_price"
                                            placeholder="Contoh: 11500000"
                                            class="w-full pl-10 pr-4 py-3 bg-white border border-neutral-200 rounded-2xl text-sm font-bold text-neutral-900 focus:ring-2 focus:ring-[#A28153]/30 focus:border-[#A28153] outline-none">
                                    </div>
                                    @error('target_sell_price')
                                        <p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex flex-col-reverse md:flex-row justify-between items-center gap-4 pt-2">
                <button type="button" @click="step = 3"
                    class="w-full md:w-auto text-neutral-500 hover:text-neutral-800 font-bold px-6 py-4 transition-colors flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Edit Data
                </button>
                <div class="w-full md:w-auto">
                    @if ($errors->any())
                        <div
                            class="mb-3 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs shadow-xs text-left">
                            <div class="flex items-center gap-1.5 font-bold mb-1">
                                <svg class="w-4 h-4 text-rose-500 shrink-0" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <span>Data belum lengkap / ada kesalahan:</span>
                            </div>
                            <ul class="list-disc list-inside space-y-0.5 pl-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            @php
                                $hasPhotoErrors = false;
                                foreach (
                                    ['depan', 'belakang', 'kiri', 'kanan', 'atas', 'bawah', 'box', 'kelengkapan']
                                    as $k
                                ) {
                                    if ($errors->has('photo_' . $k)) {
                                        $hasPhotoErrors = true;
                                        break;
                                    }
                                }
                            @endphp
                            @if ($hasPhotoErrors)
                                <div class="mt-2.5 pt-2 border-t border-rose-200/80 flex justify-end">
                                    <button type="button" @click="step = 2; $dispatch('set-qc-step', { qcStep: 0 })"
                                        class="inline-flex items-center gap-1.5 text-[11px] font-bold text-rose-800 bg-rose-100 hover:bg-rose-200 px-3 py-1.5 rounded-lg transition-colors cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        Ambil Ulang Foto di Step 2 &rarr;
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif

                    <button type="button" wire:click="submit" wire:loading.attr="disabled"
                        class="w-full md:w-auto bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-black px-10 py-4 rounded-2xl font-black text-lg transition-all active:scale-[0.97] shadow-xl shadow-[#A28153]/30 flex items-center justify-center gap-2 disabled:opacity-70 disabled:cursor-not-allowed disabled:pointer-events-none">

                        {{-- Kondisi 1: Teks Normal (Akan hilang/tersembunyi saat loading) --}}
                        <span wire:loading.remove wire:target="submit">
                            Kirim Penawaran Sekarang
                        </span>

                        {{-- Kondisi 2: Konten Loading (Hanya muncul saat method submit berjalan) --}}
                        <span wire:loading.flex wire:target="submit" class="items-center justify-center gap-2">
                            <svg class="animate-spin h-5 w-5 text-black" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                    stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor"
                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                </path>
                            </svg>
                            Mengirim...
                        </span>

                    </button>
                    <p class="text-center text-[10px] text-neutral-400 mt-3 italic font-medium">
                        Dengan mengirim, Anda setuju dengan proses pengecekan teknis.
                    </p>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal Konfirmasi Perubahan Data Pelanggan Terdaftar --}}
    @if ($showConfirmUpdateCustomerModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-neutral-950/60 backdrop-blur-sm">
            <div
                class="bg-white rounded-3xl shadow-2xl w-full max-w-lg overflow-hidden border border-neutral-100 transform transition-all animate-scale-up">
                {{-- Modal Header --}}
                <div
                    class="p-6 bg-gradient-to-r from-amber-500/10 via-[#D3AD7B]/20 to-amber-500/10 border-b border-[#D3AD7B]/30 flex items-start gap-4">
                    <div
                        class="w-12 h-12 rounded-2xl bg-[#A28153] text-white flex items-center justify-center shrink-0 shadow-md shadow-[#A28153]/30">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-black text-neutral-900">Perubahan Data Pelanggan Terdaftar</h3>
                        <p class="text-xs text-neutral-600 mt-0.5">
                            Nomor HP <span
                                class="font-bold text-neutral-900">{{ $customerDiff['phone'] ?? $mobilePhone }}</span>
                            sudah terdaftar di database.
                        </p>
                    </div>
                </div>

                {{-- Modal Body --}}
                <div class="p-6 space-y-4">
                    <p class="text-xs md:text-sm text-neutral-600 leading-relaxed">
                        Terdapat perbedaan antara data yang tersimpan di sistem dengan data yang baru saja Anda masukkan
                        di formulir:
                    </p>

                    <div class="space-y-2.5 bg-neutral-50 rounded-2xl p-4 border border-neutral-200/80 text-xs">
                        @if (!empty($customerDiff['name_changed']))
                            <div
                                class="flex items-start justify-between gap-3 pb-2.5 {{ !empty($customerDiff['email_changed']) || !empty($customerDiff['domisili_changed']) ? 'border-b border-neutral-200/60' : '' }}">
                                <span class="font-bold text-neutral-500 shrink-0 w-20">Nama:</span>
                                <div class="text-right">
                                    <span
                                        class="text-neutral-400 line-through mr-1.5">{{ $customerDiff['old_name'] }}</span>
                                    <span
                                        class="font-black text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 inline-block">
                                        ➔ {{ $customerDiff['new_name'] }}
                                    </span>
                                </div>
                            </div>
                        @endif

                        @if (!empty($customerDiff['email_changed']))
                            <div
                                class="flex items-start justify-between gap-3 pb-2.5 {{ !empty($customerDiff['domisili_changed']) ? 'border-b border-neutral-200/60' : '' }}">
                                <span class="font-bold text-neutral-500 shrink-0 w-20">Email:</span>
                                <div class="text-right">
                                    <span
                                        class="text-neutral-400 line-through mr-1.5">{{ $customerDiff['old_email'] }}</span>
                                    <span
                                        class="font-black text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 inline-block">
                                        ➔ {{ $customerDiff['new_email'] }}
                                    </span>
                                </div>
                            </div>
                        @endif

                        @if (!empty($customerDiff['domisili_changed']))
                            <div class="flex items-start justify-between gap-3">
                                <span class="font-bold text-neutral-500 shrink-0 w-20">Domisili:</span>
                                <div class="text-right">
                                    <span
                                        class="text-neutral-400 line-through mr-1.5">{{ $customerDiff['old_domisili'] }}</span>
                                    <span
                                        class="font-black text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 inline-block">
                                        ➔ {{ $customerDiff['new_domisili'] }}
                                    </span>
                                </div>
                            </div>
                        @endif
                    </div>

                    <p class="text-xs text-neutral-700 font-semibold text-center pt-1">
                        Apakah Anda ingin memperbarui data pelanggan tersebut di database?
                    </p>

                    {{-- Modal Buttons --}}
                    <div class="flex flex-col gap-2.5 pt-2">
                        <button type="button" wire:click="confirmUpdateCustomerAndSubmit"
                            wire:loading.attr="disabled"
                            class="w-full py-3.5 px-4 bg-linear-to-r from-[#D3AD7B] to-[#A28153] hover:from-[#C39D6B] hover:to-[#927143] text-black font-black rounded-xl shadow-lg shadow-[#A28153]/30 transition-all active:scale-[0.98] text-sm flex items-center justify-center gap-2 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                    d="M5 13l4 4L19 7" />
                            </svg>
                            <span>Ya, Perbarui Data Pelanggan & Lanjutkan</span>
                        </button>

                        <button type="button" wire:click="cancelUpdateCustomerAndSubmit"
                            wire:loading.attr="disabled"
                            class="w-full py-3 px-4 bg-neutral-100 hover:bg-neutral-200 text-neutral-700 font-bold rounded-xl transition-colors text-sm flex items-center justify-center gap-2 cursor-pointer">
                            <span>Tidak, Gunakan Data Lama</span>
                        </button>

                        <button type="button" wire:click="closeConfirmCustomerModal"
                            class="text-xs text-neutral-400 hover:text-neutral-600 font-medium py-1.5 text-center transition-colors cursor-pointer">
                            Kembali ke Formulir
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
