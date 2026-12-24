<div x-data="{
        copied: false,
        linkCopied: false,
        customerMode: false,
        showBreakdown: false,
        copyText(text) {
            if (!navigator.clipboard) {
                const textarea = document.createElement('textarea');
                textarea.value = text;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
            } else {
                navigator.clipboard.writeText(text);
            }
            this.copied = true;
            setTimeout(() => this.copied = false, 2500);
        },
        copyLink() {
            navigator.clipboard.writeText(window.location.href);
            this.linkCopied = true;
            setTimeout(() => this.linkCopied = false, 2500);
        },
        shareWhatsApp(text) {
            window.open('https://wa.me/?text=' + encodeURIComponent(text), '_blank');
        },
        printCustomer() {
            window.print();
        }
    }"
    class="min-h-screen bg-neutral-100 py-4 px-4 md:px-6">

    {{-- Print CSS harus berada DI DALAM root element Livewire --}}
    <style>
        @media print {
            body * { visibility: hidden; }
            #customer-estimate-panel,
            #customer-estimate-panel * { visibility: visible; }
            #customer-estimate-panel {
                position: absolute !important;
                inset: 0 !important;
                background: #ffffff !important;
            }
            #customer-estimate-panel .print-bg { background: #ffffff !important; }
            #customer-estimate-panel .print-text { color: #111827 !important; }
            #customer-estimate-panel .print-muted { color: #4b5563 !important; }
            #customer-estimate-panel .print-price { color: #047857 !important; }
            #customer-estimate-panel .print-chip {
                background: #f3f4f6 !important;
                color: #111827 !important;
                border-color: #d1d5db !important;
            }
            #customer-estimate-panel .no-print { display: none !important; }
        }
    </style>

    {{-- Indikator loading: hanya muncul jika request terasa lama (> ~150ms) --}}
    <div wire:loading.delay.flex
        class="fixed inset-0 z-[95] hidden items-center justify-center bg-white/60 backdrop-blur-[1px]">
        <div class="flex items-center gap-2 px-4 py-2.5 rounded-xl bg-neutral-900 text-white text-xs font-bold shadow-lg">
            <svg class="w-4 h-4 animate-spin text-white/80" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            Memuat data...
        </div>
    </div>

    {{-- Container Utama --}}
    <div class="max-w-7xl mx-auto space-y-4">

        {{-- Top Navigation & Header Bar --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white rounded-2xl p-4 md:px-6 shadow-xs border border-neutral-200/80">
            <div class="flex items-center gap-3">
                <a href="{{ route($inAdminWorkspace ? 'admin.buyback.index' : 'zoffline') }}" wire:navigate
                    class="w-10 h-10 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-700 flex items-center justify-center transition-all duration-200 shadow-2xs hover:scale-105 shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 uppercase tracking-wider">
                            Simulasi Buyback HP
                        </span>
                        @if ($selected_tier_name)
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold {{ $isDefaultRules ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' }}">
                                {{ $selected_tier_name }}
                            </span>
                        @endif
                    </div>
                    <h1 class="text-xl md:text-2xl font-black text-neutral-900 tracking-tight mt-0.5">
                        Estimasi Harga Beli HP
                    </h1>
                </div>
            </div>

            <div class="flex items-center gap-2 self-end sm:self-center">
                @if ($selected_model_name || $selected_brand_id)
                    <button type="button" wire:click="resetAll"
                        class="px-3 py-2 rounded-xl border border-neutral-300 hover:bg-neutral-100 text-neutral-700 text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-neutral-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        Ganti HP Baru
                    </button>
                @endif
                @can('sell-phone')
                    <a href="{{ route($inAdminWorkspace ? 'admin.finance.sell-phone' : 'zoffline.sell-phone') }}" wire:navigate
                        class="px-3.5 py-2 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white text-xs font-bold flex items-center gap-1.5 shadow-2xs transition-all">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Transaksi Pembelian
                    </a>
                @endcan
            </div>
        </div>

        {{-- Quick Search Bar --}}
        <div class="bg-white rounded-2xl p-3 md:px-4 shadow-xs border border-neutral-200/80">
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                    <svg class="h-4 w-4 text-neutral-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text" wire:model.live.debounce.300ms="quick_search"
                    placeholder="Pencarian Cepat: Ketik tipe / model HP (contoh: iPhone 13 128, Galaxy S23, dsb)..."
                    class="block w-full pl-10 pr-9 py-2.5 bg-neutral-50/80 border border-neutral-200 rounded-xl text-xs md:text-sm font-medium text-neutral-800 placeholder-neutral-400 focus:outline-none focus:ring-2 focus:ring-[#1c69d4] focus:bg-white transition-all">
                @if (!empty($quick_search))
                    <button type="button" wire:click="$set('quick_search', '')"
                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-neutral-400 hover:text-neutral-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                @endif
            </div>

            {{-- Quick Search Results Dropdown --}}
            @if (!empty($quick_search) && count($quickSearchResults) > 0)
                <div class="mt-2 bg-neutral-50 rounded-xl p-1.5 border border-neutral-200 divide-y divide-neutral-200/70 max-h-60 overflow-y-auto">
                    @foreach ($quickSearchResults as $item)
                        <button type="button" wire:click="selectProduct({{ $item['id'] }})"
                            class="w-full px-3 py-2 text-left hover:bg-white rounded-lg flex items-center justify-between transition-colors group cursor-pointer">
                            <div>
                                <span class="font-bold text-xs md:text-sm text-neutral-800 group-hover:text-[#1c69d4]">{{ $item['name'] }}</span>
                                <div class="flex items-center gap-1.5 mt-0.5 text-[11px] text-neutral-500">
                                    <span class="font-semibold text-neutral-600">{{ $item['brand'] }}</span>
                                    <span>•</span>
                                    <span>{{ $item['category'] }}</span>
                                    <span>•</span>
                                    <span>{{ $item['proyek'] }}</span>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-bold {{ $item['is_official'] ? 'text-emerald-700 bg-emerald-50' : 'text-rose-700 bg-rose-50' }} px-2 py-0.5 rounded">
                                    {{ $item['formatted_price'] }}
                                </span>
                            </div>
                        </button>
                    @endforeach
                </div>
            @elseif (!empty($quick_search))
                <div class="mt-2 p-3 text-center text-xs text-neutral-500 bg-neutral-50 rounded-xl border border-neutral-200">
                    Tidak ditemukan perangkat dengan kata kunci "<span class="font-bold">{{ $quick_search }}</span>". Coba gunakan filter brand di bawah.
                </div>
            @endif
        </div>

        {{-- JIKA BELUM ADA MODEL YANG DIPILIH: TAMPILKAN FILTER BERJENJANG --}}
        @if (!$selected_product)

            {{-- STEP 1: PILIH BRAND --}}
            @if (!$selected_brand_id)
                <div class="bg-white rounded-2xl p-4 md:p-5 shadow-xs border border-neutral-200/80 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black text-neutral-500 uppercase tracking-wider">1. Pilih Merek / Brand Perangkat</span>
                        <span class="text-[11px] text-neutral-400 font-medium">Klik merek untuk memilih</span>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        @foreach ($brands as $brand)
                            <button type="button" wire:click="$set('selected_brand_id', '{{ $brand['id'] }}')"
                                class="px-4 py-2.5 rounded-xl border border-neutral-200 bg-neutral-50/80 hover:bg-white hover:border-[#D3AD7B] hover:shadow-2xs text-neutral-700 hover:text-[#A28153] font-bold text-xs md:text-sm flex items-center gap-2 transition-all cursor-pointer">
                                <span>{{ $brand['name'] }}</span>
                                <span class="text-[10px] text-neutral-400 font-normal">({{ $brand['item_count'] }})</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="bg-white rounded-2xl px-4 md:px-5 py-2.5 shadow-xs border border-neutral-200/80 flex items-center justify-between animate-fade-in">
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-black text-neutral-400 uppercase tracking-wider">Merek:</span>
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-xl bg-[#D3AD7B]/20 text-[#A28153] border border-[#D3AD7B]/40 font-black text-xs md:text-sm">
                            <svg class="w-3.5 h-3.5 text-[#A28153]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                            </svg>
                            <span>{{ $selected_brand_id }}</span>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('selected_brand_id', null)"
                        class="text-xs font-bold text-neutral-600 hover:text-neutral-900 hover:bg-neutral-100 px-3 py-1.5 rounded-xl transition-all flex items-center gap-1.5 cursor-pointer border border-neutral-200/80">
                        <svg class="w-3.5 h-3.5 text-neutral-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                        Ganti Merek
                    </button>
                </div>
            @endif

            {{-- STEP 2, 3 & 4: KATEGORI, PROYEK & PENCARIAN MODEL --}}
            @if ($selected_brand_id)
                <div class="bg-white rounded-2xl p-4 md:p-5 shadow-xs border border-neutral-200/80 space-y-4 animate-fade-in">

                    <div class="space-y-2.5 pb-3 border-b border-neutral-100">
                        @if (count($available_categories) > 0)
                            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                <span class="text-xs font-black text-neutral-400 uppercase tracking-wider sm:w-20 shrink-0">Kategori:</span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" wire:click="$set('selected_categoryName', null)"
                                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer
                                        {{ empty($selected_categoryName)
                                            ? 'border-[#D3AD7B] bg-[#D3AD7B]/20 text-[#A28153] shadow-2xs font-black'
                                            : 'border-neutral-200 bg-neutral-50 text-neutral-600 hover:bg-white' }}">
                                        Semua Kategori
                                    </button>
                                    @foreach ($available_categories as $cat)
                                        @php $isCatActive = $selected_categoryName === $cat; @endphp
                                        <button type="button" wire:click="$set('selected_categoryName', '{{ $cat }}')"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer
                                            {{ $isCatActive
                                                ? 'border-[#D3AD7B] bg-[#D3AD7B]/20 text-[#A28153] shadow-2xs font-black ring-1 ring-[#D3AD7B]/30'
                                                : 'border-neutral-200 bg-neutral-50 text-neutral-600 hover:bg-white' }}">
                                            {{ $cat }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if (count($available_proyek) > 0)
                            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                <span class="text-xs font-black text-neutral-400 uppercase tracking-wider sm:w-20 shrink-0">Proyek:</span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" wire:click="$set('selected_proyek', null)"
                                        class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer
                                        {{ empty($selected_proyek)
                                            ? 'border-[#D3AD7B] bg-[#D3AD7B]/20 text-[#A28153] shadow-2xs font-black'
                                            : 'border-neutral-200 bg-neutral-50 text-neutral-600 hover:bg-white' }}">
                                        Semua Proyek
                                    </button>
                                    @foreach ($available_proyek as $proyek)
                                        @php $isProyekActive = $selected_proyek === $proyek; @endphp
                                        <button type="button" wire:click="$set('selected_proyek', '{{ $proyek }}')"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer
                                            {{ $isProyekActive
                                                ? 'border-[#D3AD7B] bg-[#D3AD7B]/20 text-[#A28153] shadow-2xs font-black ring-1 ring-[#D3AD7B]/30'
                                                : 'border-neutral-200 bg-neutral-50 text-neutral-600 hover:bg-white' }}">
                                            {{ $proyek }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    @if ($selected_categoryName || count($available_categories) === 0)
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-black text-neutral-500 uppercase tracking-wider">
                                    Pilih Tipe / Model HP ({{ count($available_models) }} model tersedia)
                                </span>
                            </div>

                            @if (count($available_models) > 0)
                                <div x-data="{
                                    open: false,
                                    search: '',
                                    models: @js($available_models),
                                    get filteredModels() {
                                        let searchStr = (this.search || '').toString().toLowerCase().trim();
                                        if (!searchStr) return this.models;
                                        return this.models.filter(m => (m.name || '').toString().toLowerCase().includes(searchStr) || (m.item_no || '').toString().toLowerCase().includes(searchStr));
                                    },
                                    selectModel(model) {
                                        this.search = model.name;
                                        this.open = false;
                                        $wire.selectProduct(model.id);
                                    }
                                }" wire:key="model-combo-{{ $selected_brand_id }}-{{ $selected_categoryName }}-{{ $selected_proyek }}"
                                    @click.away="open = false" class="relative w-full">

                                    <div class="relative w-full">
                                        <input type="text" x-model="search" @focus="open = true" @click="open = true"
                                            placeholder="Ketik nama tipe model HP untuk mencari (contoh: 13 128GB, Pro Max, dsb)..."
                                            autocomplete="off"
                                            class="w-full p-3.5 bg-neutral-50/70 hover:bg-white shadow-2xs border border-neutral-300 focus:border-[#D3AD7B] focus:ring-3 focus:ring-[#D3AD7B]/20 rounded-xl outline-none transition-all font-bold text-neutral-800 cursor-text pr-10 text-xs md:text-sm">

                                        <div class="absolute inset-y-0 right-3.5 flex items-center pointer-events-none text-neutral-400">
                                            <svg class="w-4 h-4 transition-transform duration-200" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </div>
                                    </div>

                                    <div x-show="open" x-transition.opacity.duration.150ms x-cloak
                                        class="absolute z-50 w-full mt-2 bg-white border border-neutral-200 rounded-2xl shadow-xl max-h-64 overflow-y-auto p-1.5 space-y-1">
                                        <template x-for="model in filteredModels.slice(0, 50)" :key="model.id">
                                            <button @mousedown="selectModel(model)" @click="selectModel(model)"
                                                type="button"
                                                class="w-full text-left px-3.5 py-2.5 rounded-xl text-xs md:text-sm font-bold transition-colors flex items-center justify-between hover:bg-neutral-100 group cursor-pointer text-neutral-700">
                                                <div>
                                                    <span x-text="model.name" class="block leading-snug"></span>
                                                    <span x-show="model.item_no" x-text="model.item_no" class="text-[10px] text-neutral-400 font-mono"></span>
                                                </div>
                                                <span x-show="model.formatted_price" x-text="model.formatted_price"
                                                    class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md shrink-0 ml-2"></span>
                                            </button>
                                        </template>

                                        <div x-show="filteredModels.length === 0" class="px-4 py-3 text-xs text-neutral-400 text-center font-medium">
                                            Tidak ada model yang cocok dengan pencarian "<span x-text="search" class="font-bold"></span>".
                                        </div>
                                        <div x-show="filteredModels.length > 50" class="px-4 py-1.5 text-[10px] text-neutral-400 text-center border-t border-neutral-100">
                                            Menampilkan 50 model pertama. Ketik nama model lebih spesifik untuk mempersempit.
                                        </div>
                                    </div>
                                </div>

                                @if (count($available_models) <= 12)
                                    <div class="pt-1">
                                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2">
                                            @foreach ($available_models as $m)
                                                <button type="button" wire:click="selectProduct({{ $m['id'] }})"
                                                    class="p-3 rounded-xl border border-neutral-200/80 bg-neutral-50/50 hover:bg-white hover:border-[#D3AD7B] hover:shadow-2xs transition-all text-left flex flex-col justify-between group cursor-pointer">
                                                    <span class="font-bold text-xs text-neutral-800 group-hover:text-[#A28153] leading-snug line-clamp-2">
                                                        {{ $m['name'] }}
                                                    </span>
                                                    <div class="mt-1.5 pt-1.5 border-t border-neutral-200/50 flex items-center justify-between text-[11px]">
                                                        <span class="text-neutral-400 font-mono text-[10px]">{{ $m['item_no'] }}</span>
                                                        <span class="font-bold {{ $m['is_official_buy_price'] ? 'text-emerald-700 bg-emerald-50' : 'text-rose-700 bg-rose-50' }} px-1.5 py-0.5 rounded text-[10px]">
                                                            {{ $m['formatted_price'] }}
                                                        </span>
                                                    </div>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @else
                                <div class="p-4 text-center text-xs text-neutral-400 bg-neutral-50 rounded-xl border border-neutral-200">
                                    {{ count($available_proyek) > 0 ? 'Pilih proyek/kondisi di atas untuk memuat daftar model HP.' : 'Tidak ada model pada kategori ini.' }}
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

        @else
            {{-- JIKA MODEL SUDAH DIPILIH: TAMPILKAN CHECKLIST SIMULASI HARGA REAL-TIME --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-6">

                {{-- KOLOM KIRI (2 SPAN): KARTU PERANGKAT & CHECKLIST KONDISI --}}
                <div class="lg:col-span-2 space-y-4">

                    {{-- Info Perangkat Terpilih --}}
                    <div class="bg-white rounded-2xl p-4 md:p-5 shadow-xs border border-neutral-200/80 relative overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-start gap-3.5">
                                <div class="w-12 h-12 rounded-xl bg-amber-50 text-[#A28153] border border-[#D3AD7B]/40 flex items-center justify-center shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-[#A28153] uppercase tracking-wider">
                                            {{ $selected_product['brand'] }}
                                        </span>
                                        <span class="text-neutral-300">•</span>
                                        <span class="text-xs text-neutral-500 font-medium">
                                            {{ $selected_product['proyek'] }}
                                        </span>
                                    </div>
                                    <h2 class="text-lg md:text-xl font-black text-neutral-900 mt-0.5 leading-snug">
                                        {{ $selected_product['name'] }}
                                    </h2>
                                    <span class="text-[11px] text-neutral-400 font-mono mt-0.5 block">
                                        SKU: {{ $selected_product['item_no'] }}
                                    </span>
                                </div>
                            </div>

                            <button type="button" wire:click="resetAll"
                                class="self-start sm:self-center px-3 py-1.5 rounded-xl text-xs font-bold text-neutral-600 hover:text-neutral-900 bg-neutral-100 hover:bg-neutral-200 transition-colors flex items-center gap-1.5 cursor-pointer border border-neutral-200">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                Ganti Tipe HP
                            </button>
                        </div>

                        {{-- Reference Price Banner --}}
                        <div class="mt-4 p-3.5 rounded-xl {{ $hasOfficialPrice ? 'bg-amber-500/10 border-amber-500/20' : 'bg-rose-50 border-rose-200' }} border flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <span class="text-[10px] font-black uppercase tracking-wider {{ $hasOfficialPrice ? 'text-amber-800' : 'text-rose-700' }}">
                                    {{ $hasOfficialPrice ? 'Harga Acuan Grade A (Mulus Prima)' : 'Harga Beli Belum Diset' }}
                                </span>
                                <p class="text-[11px] {{ $hasOfficialPrice ? 'text-amber-900/80' : 'text-rose-700/80' }}">
                                    {{ $hasOfficialPrice
                                        ? 'Patokan awal dari sistem Accurate sebelum dikurangi minus kualifikasi fisik unit.'
                                        : 'Harga pembelian untuk model ini belum diisi di Accurate. Hubungi Admin/Purchasing sebelum menawarkan harga.' }}
                                </p>
                            </div>
                            <span class="text-lg md:text-xl font-black shrink-0 {{ $hasOfficialPrice ? 'text-amber-900' : 'text-rose-700' }}">
                                {{ $hasOfficialPrice ? 'Rp ' . number_format($base_price, 0, ',', '.') : 'Rp -' }}
                            </span>
                        </div>

                        @if ($isDefaultRules)
                            <div class="mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-800 leading-relaxed">
                                <strong>Skema standar (simulasi):</strong> model ini belum memiliki mapping tier kualifikasi resmi.
                                Estimasi tetap bisa ditampilkan, tetapi belum bisa dilanjutkan ke transaksi sampai skema dikonfigurasi di menu Aturan Harga Beli.
                            </div>
                        @endif
                    </div>

                    {{-- CHECKLIST KONDISI UNIT --}}
                    <div class="bg-white rounded-2xl p-4 md:p-5 shadow-xs border border-neutral-200/80 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-neutral-100 pb-3">
                            <div>
                                <h3 class="text-base font-bold text-neutral-900">Kondisi & Kelengkapan HP</h3>
                                <p class="text-xs text-neutral-500 mt-0.5">
                                    Pilih kondisi riil HP customer. Estimasi harga akan berkurang secara otomatis.
                                </p>
                            </div>
                            <button type="button" wire:click="resetConditionRules"
                                class="self-start text-xs font-bold text-neutral-500 hover:text-neutral-800 underline cursor-pointer">
                                Reset Checklist
                            </button>
                        </div>

                        <div class="space-y-4">
                            @foreach ($grouped_rules as $catName => $catData)
                                @php
                                    $isMultiple = $catData['is_multiple'];
                                    $items = $catData['items'];
                                @endphp
                                <div class="space-y-2.5" wire:key="group-{{ \Illuminate\Support\Str::slug($catName) }}">
                                    <div class="flex items-center gap-2">
                                        <h4 class="text-xs font-black uppercase tracking-wider text-neutral-600">
                                            {{ $catName }}
                                        </h4>
                                        <span class="text-[10px] text-neutral-400 font-semibold">
                                            ({{ $isMultiple ? 'Bisa pilih lebih dari 1' : 'Pilih salah satu' }})
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($items as $rule)
                                            @php
                                                $isSelected = $isMultiple
                                                    ? !empty($selected_rules[$rule['key']])
                                                    : ($selected_rules[$catName] ?? '') === $rule['key'];
                                            @endphp
                                            <button type="button" wire:key="btn-rule-{{ $rule['key'] }}"
                                                wire:click="toggleRule('{{ $rule['key'] }}', '{{ addslashes($catName) }}', {{ $isMultiple ? 'true' : 'false' }})"
                                                class="py-2 px-3.5 rounded-xl flex items-center justify-center transition-all cursor-pointer select-none text-xs md:text-sm font-bold border-2
                                                {{ $isSelected
                                                    ? 'border-[#D3AD7B] bg-[#D3AD7B]/15 text-[#A28153] shadow-2xs ring-2 ring-[#D3AD7B]/20'
                                                    : 'border-neutral-200/80 bg-neutral-50/50 text-neutral-700 hover:bg-white hover:border-[#D3AD7B]/50' }}">

                                                @if ($isSelected)
                                                    <svg class="w-3.5 h-3.5 mr-1.5 text-[#A28153] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                                    </svg>
                                                @endif

                                                <span>{{ $rule['name'] }}</span>
                                            </button>
                                        @endforeach
                                    </div>

                                    @php
                                        $activeDescriptions = [];
                                        foreach ($items as $r) {
                                            $active = $isMultiple
                                                ? !empty($selected_rules[$r['key']])
                                                : ($selected_rules[$catName] ?? '') === $r['key'];

                                            if ($active && !empty($r['description'])) {
                                                $activeDescriptions[] = $r['description'];
                                            }
                                        }
                                    @endphp

                                    @if (count($activeDescriptions) > 0)
                                        <div class="p-2.5 bg-neutral-50 rounded-xl text-xs text-neutral-500 border border-neutral-100 flex items-start gap-2">
                                            <svg class="w-4 h-4 text-neutral-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                            </svg>
                                            <div class="space-y-0.5">
                                                @foreach ($activeDescriptions as $desc)
                                                    <p class="leading-relaxed">{{ $desc }}</p>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- KOLOM KANAN (1 SPAN): STICKY ESTIMASI HARGA & AKSI --}}
                <div class="space-y-4">
                    <div class="bg-white rounded-2xl p-5 shadow-xs border border-neutral-200/80 sticky top-4 space-y-4">
                        <div>
                            <span class="text-xs font-bold text-neutral-400 uppercase tracking-wider block">Hasil Perhitungan</span>
                            <h3 class="text-base font-black text-neutral-900 mt-0.5">Estimasi Harga Beli</h3>
                        </div>

                        {{-- KARTU HARGA AKHIR --}}
                        <div class="p-4 rounded-xl {{ $hasOfficialPrice ? 'bg-linear-to-br from-emerald-500 to-teal-700 text-white shadow-md shadow-emerald-500/20' : 'bg-rose-50 border border-rose-200 text-rose-800' }}">
                            <span class="text-xs font-semibold uppercase tracking-wider block {{ $hasOfficialPrice ? 'text-emerald-100' : 'text-rose-600' }}">
                                {{ $hasOfficialPrice ? 'Estimasi Realistis (Net)' : 'Estimasi Belum Tersedia' }}
                            </span>
                            <div class="text-2xl md:text-3xl font-black mt-1.5 tracking-tight">
                                {{ $hasOfficialPrice ? 'Rp ' . number_format($calculated_price, 0, ',', '.') : 'Rp -' }}
                            </div>
                            <p class="text-[11px] mt-1.5 leading-relaxed {{ $hasOfficialPrice ? 'text-emerald-100' : 'text-rose-700' }}">
                                {{ $hasOfficialPrice
                                    ? 'Taksiran harga beli terdekat sesuai kondisi unit yang dicentang.'
                                    : 'Lengkapi harga beli model ini terlebih dahulu agar estimasi bisa ditampilkan.' }}
                            </p>
                        </div>

                        @if ($hasOfficialPrice)
                            <div class="flex items-center justify-between text-xs text-neutral-500 border-t border-neutral-100 pt-3">
                                <span>Total potongan kondisi</span>
                                <span class="font-bold text-rose-600">- Rp {{ number_format($total_deduction, 0, ',', '.') }}</span>
                            </div>
                        @endif

                        {{-- RINGKASAN KONDISI TERPILIH --}}
                        <div class="space-y-2 border-t border-neutral-100 pt-3">
                            <div class="flex items-center justify-between text-xs font-bold text-neutral-600">
                                <span>Kondisi Unit Terpilih:</span>
                                <span>{{ count($selectedConditionLabels) }} catatan minus</span>
                            </div>

                            @if (count($selectedConditionLabels) > 0)
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    @foreach ($selectedConditionLabels as $label)
                                        <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200">
                                            {{ $label }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <div class="p-2.5 text-center text-xs text-emerald-800 bg-emerald-50 rounded-xl font-medium border border-emerald-100">
                                    Kondisi Mulus Prima 99% (Grade A)
                                </div>
                            @endif
                        </div>

                        {{-- RINCIAN POTONGAN (STAFF) --}}
                        @if (count($deductionBreakdown) > 0)
                            <div class="border-t border-neutral-100 pt-3">
                                <button type="button" @click="showBreakdown = !showBreakdown"
                                    class="w-full flex items-center justify-between text-xs font-bold text-neutral-600 hover:text-neutral-900">
                                    <span>Rincian Potongan (Staff)</span>
                                    <svg class="w-4 h-4 transition-transform" :class="{ 'rotate-180': showBreakdown }" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                                <div x-show="showBreakdown" x-cloak x-transition.opacity.duration.150ms class="mt-2 space-y-1.5">
                                    @foreach ($deductionBreakdown as $row)
                                        <div class="flex items-start justify-between gap-3 text-[11px] bg-neutral-50 rounded-lg px-2.5 py-1.5 border border-neutral-200/70">
                                            <div>
                                                <span class="font-semibold text-neutral-700">{{ $row['name'] }}</span>
                                                <span class="block text-neutral-400">{{ $row['category'] }} · {{ $row['type'] === 'fixed' ? 'nominal' : $row['value'] . '%' }}</span>
                                            </div>
                                            <span class="font-bold text-rose-600 shrink-0">- Rp {{ number_format($row['amount'], 0, ',', '.') }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- AKSI --}}
                        <div class="space-y-2.5 pt-1">
                            <button type="button" @click="customerMode = true"
                                class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs md:text-sm flex items-center justify-center gap-2 shadow-xs transition-all duration-200 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                Tampilkan ke Customer
                            </button>

                            <button type="button" wire:click="handoffToSellPhone"
                                @if (!$hasOfficialPrice || $isDefaultRules) disabled @endif
                                class="w-full py-3 px-4 rounded-xl bg-[#1c69d4] hover:bg-[#1557B0] text-white font-bold text-xs md:text-sm flex items-center justify-center gap-2 shadow-xs transition-all duration-200
                                {{ (!$hasOfficialPrice || $isDefaultRules) ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer' }}">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                                Lanjut ke Transaksi Pembelian
                            </button>

                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="copyText(@js($estimateText))"
                                    class="py-2.5 px-3 rounded-xl border border-neutral-200 hover:bg-neutral-50 text-neutral-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-neutral-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                                    </svg>
                                    <span x-text="copied ? 'Tersalin!' : 'Salin Teks'"></span>
                                </button>
                                <button type="button" @click="shareWhatsApp(@js($estimateText))"
                                    class="py-2.5 px-3 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.999-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893A11.821 11.821 0 0020.885 3.488" />
                                    </svg>
                                    WhatsApp
                                </button>
                            </div>
                        </div>

                        {{-- Disclaimer Box --}}
                        <div class="p-3 bg-neutral-50 rounded-xl border border-neutral-200/70 text-[11px] text-neutral-500 leading-relaxed">
                            <strong>Tips CS & Kasir:</strong> Gunakan estimasi ini sebagai taksiran awal yang transparan. Harga final tetap ditentukan setelah QC fisik unit di outlet.
                        </div>
                    </div>
                </div>

            </div>
        @endif

    </div>

    {{-- =========================================================
         MODE CUSTOMER (FULLSCREEN PRESENTATION)
         ========================================================= --}}
    @if ($selected_product)
        <div x-show="customerMode" x-cloak x-transition.opacity.duration.200ms
            id="customer-estimate-panel"
            class="fixed inset-0 z-[80] print-bg"
            style="background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #312e81 100%);">

            <div class="absolute inset-0 flex flex-col overflow-y-auto">
                <div class="max-w-5xl w-full mx-auto min-h-full p-6 md:p-10 flex flex-col justify-between gap-8">

                    {{-- Header --}}
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[10px] md:text-xs font-bold text-emerald-200 uppercase tracking-widest print-chip">
                                {{ $outletName }}
                            </span>
                            <h2 class="text-2xl md:text-4xl font-black text-white mt-3 print-text">
                                Estimasi Harga Beli HP
                            </h2>
                            <p class="text-xs md:text-sm text-slate-300 mt-1 print-muted">
                                {{ now()->translatedFormat('d F Y') }} · Simulasi taksiran buyback
                            </p>
                        </div>

                        <button type="button" @click="customerMode = false"
                            class="no-print w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {{-- Device --}}
                    <div class="text-center space-y-2">
                        <p class="text-sm md:text-base font-bold text-emerald-300 uppercase tracking-wider print-muted">
                            {{ $selected_product['brand'] }} · {{ $selected_product['proyek'] }}
                        </p>
                        <h3 class="text-3xl md:text-5xl font-black text-white leading-tight print-text">
                            {{ $selected_product['name'] }}
                        </h3>
                        <p class="text-xs md:text-sm text-slate-400 font-mono print-muted">
                            SKU: {{ $selected_product['item_no'] }}
                        </p>
                    </div>

                    {{-- Price --}}
                    <div class="text-center">
                        <p class="text-xs md:text-sm font-bold text-slate-300 uppercase tracking-widest print-muted">
                            Estimasi Harga Beli
                        </p>
                        <div class="mt-2 text-5xl md:text-7xl font-black tracking-tight {{ $hasOfficialPrice ? 'text-emerald-300 print-price' : 'text-rose-300' }}">
                            {{ $hasOfficialPrice ? 'Rp ' . number_format($calculated_price, 0, ',', '.') : 'Harga Belum Tersedia' }}
                        </div>
                        @if ($hasOfficialPrice)
                            <p class="mt-3 text-xs md:text-sm text-slate-300 print-muted">
                                Harga acuan kondisi mulus:
                                <span class="font-bold text-white print-text">Rp {{ number_format($base_price, 0, ',', '.') }}</span>
                            </p>
                        @endif
                    </div>

                    {{-- Conditions --}}
                    <div class="text-center space-y-3">
                        <p class="text-xs font-bold text-slate-300 uppercase tracking-widest print-muted">
                            Catatan Kondisi Unit
                        </p>
                        @if (count($selectedConditionLabels) > 0)
                            <div class="flex flex-wrap justify-center gap-2">
                                @foreach ($selectedConditionLabels as $label)
                                    <span class="px-3 py-1.5 rounded-full bg-white/10 border border-white/15 text-xs md:text-sm font-semibold text-white print-chip">
                                        {{ $label }}
                                    </span>
                                @endforeach
                            </div>
                        @else
                            <span class="inline-block px-4 py-2 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-sm font-bold text-emerald-200 print-chip">
                                Kondisi Mulus Prima 99% (Grade A)
                            </span>
                        @endif
                    </div>

                    {{-- Footer --}}
                    <div class="space-y-4">
                        <p class="text-center text-[11px] md:text-xs text-slate-400 leading-relaxed max-w-2xl mx-auto print-muted">
                            Estimasi ini merupakan taksiran awal berdasarkan informasi kondisi unit.
                            Harga final ditentukan setelah pemeriksaan fisik oleh teknisi di outlet TokoPon.
                        </p>

                        <div class="no-print flex flex-wrap items-center justify-center gap-2">
                            <button type="button" @click="shareWhatsApp(@js($estimateText))"
                                class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-bold flex items-center gap-2 transition-colors">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.999-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893A11.821 11.821 0 0020.885 3.488" />
                                </svg>
                                Kirim WhatsApp
                            </button>
                            <button type="button" @click="copyText(@js($estimateText))"
                                class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-xs font-bold flex items-center gap-2 transition-colors">
                                <span x-text="copied ? 'Tersalin!' : 'Salin Teks'"></span>
                            </button>
                            <button type="button" @click="copyLink()"
                                class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-xs font-bold flex items-center gap-2 transition-colors">
                                <span x-text="linkCopied ? 'Link Tersalin!' : 'Salin Link'"></span>
                            </button>
                            <button type="button" @click="printCustomer()"
                                class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-xs font-bold flex items-center gap-2 transition-colors">
                                Cetak
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    @endif
</div>
