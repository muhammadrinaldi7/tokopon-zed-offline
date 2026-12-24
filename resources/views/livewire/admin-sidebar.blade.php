<aside
    x-data="{
        menuQuery: '',
        paletteOpen: false,
        paletteQuery: '',
        activeIdx: 0,
        tipText: '',
        tipY: 0,
        items: @js($searchableItems),
        get filteredSidebar() {
            const q = this.menuQuery.trim().toLowerCase();
            if (!q) return [];
            return this.items.filter(it =>
                it.label.toLowerCase().includes(q) || it.group.toLowerCase().includes(q)
            );
        },
        get filteredPalette() {
            const q = this.paletteQuery.trim().toLowerCase();
            if (!q) return this.items;
            return this.items.filter(it =>
                it.label.toLowerCase().includes(q) || it.group.toLowerCase().includes(q)
            );
        },
        openPalette() {
            this.paletteOpen = true;
            this.paletteQuery = '';
            this.activeIdx = 0;
            this.$nextTick(() => this.$refs.paletteInput?.focus());
        },
        closePalette() {
            this.paletteOpen = false;
            this.paletteQuery = '';
        },
        go(url) {
            this.closePalette();
            this.sidebarOpen = false;
            if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                window.Livewire.navigate(url);
            } else {
                window.location.href = url;
            }
        },
        moveSelection(delta) {
            const len = this.filteredPalette.length;
            if (!len) return;
            this.activeIdx = (this.activeIdx + delta + len) % len;
        },
        enterSelection() {
            const target = this.filteredPalette[this.activeIdx];
            if (target) this.go(target.url);
        },
        showTip(el, text) {
            if (!this.sidebarCollapsed || !text) return;
            const rect = el.getBoundingClientRect();
            this.tipText = text;
            this.tipY = rect.top + (rect.height / 2);
        },
        hideTip() {
            this.tipText = '';
        }
    }"
    @keydown.window.ctrl.k.prevent="paletteOpen ? closePalette() : openPalette()"
    @keydown.window.meta.k.prevent="paletteOpen ? closePalette() : openPalette()"
    @open-admin-command-palette.window="openPalette()"
    @keydown.escape.window="if (paletteOpen) closePalette()"
    :class="(sidebarCollapsed ? 'lg:w-[72px]' : 'lg:w-64') + ' ' + (sidebarOpen ? 'translate-x-0' : '-translate-x-full')"
    class="w-[272px] bg-white border-r border-slate-200/80 flex flex-col h-dvh shrink-0 fixed lg:sticky top-0 left-0 z-40 transform transition-all duration-200 ease-out lg:translate-x-0 shadow-xl lg:shadow-none select-none">

    {{-- Brand Header --}}
    <div class="h-14 px-3.5 border-b border-slate-200/80 flex items-center justify-between gap-2 shrink-0">
        <a href="{{ route('admin.dashboard') }}" wire:navigate
            :class="sidebarCollapsed ? 'lg:justify-center lg:w-full' : ''"
            class="flex items-center gap-2.5 min-w-0 group"
            @mouseenter="showTip($el, 'TokoPun Admin')"
            @mouseleave="hideTip()">
            <div class="w-9 h-9 rounded-xl bg-[#1c69d4] text-white font-extrabold text-xs tracking-tight flex items-center justify-center shadow-xs shadow-[#1c69d4]/25 shrink-0 group-hover:bg-[#1557B0] transition-colors">
                TP
            </div>
            <div x-show="!sidebarCollapsed" class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <span class="text-xs font-extrabold tracking-tight text-slate-900 truncate">TOKOPON</span>
                    <span class="px-1.5 py-0.2 rounded bg-[#EFF6FF] border border-[#BFDBFE] text-[#1c69d4] text-[9px] font-bold uppercase tracking-wide">Admin</span>
                </div>
                <span class="block text-[10.5px] font-medium text-slate-400 truncate leading-tight">Backoffice &amp; ERP</span>
            </div>
        </a>

        <button type="button" @click="sidebarOpen = false"
            class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors shrink-0"
            aria-label="Tutup menu">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    {{-- Inline Quick Filter / Command Palette Trigger --}}
    <div x-show="!sidebarCollapsed" class="px-3 pt-3 pb-1 shrink-0">
        <div class="relative flex items-center">
            <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
            </svg>
            <input type="text" x-model="menuQuery" placeholder="Filter menu..."
                class="w-full pl-8 pr-14 py-1.5 bg-slate-100/90 hover:bg-slate-100 focus:bg-white border border-slate-200/80 focus:border-[#1c69d4] rounded-xl text-xs text-slate-800 placeholder-slate-400 outline-none transition-all focus:ring-2 focus:ring-[#1c69d4]/15" />
            <button type="button" x-show="menuQuery !== ''" x-cloak @click="menuQuery = ''"
                class="absolute right-2 p-0.5 text-slate-400 hover:text-slate-700 cursor-pointer" title="Hapus filter">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <button type="button" x-show="menuQuery === ''" @click="openPalette()"
                class="absolute right-1.5 px-1.5 py-0.5 rounded-md bg-white border border-slate-200 text-[9.5px] font-mono font-semibold text-slate-400 hover:text-[#1c69d4] hover:border-[#BFDBFE] transition-colors cursor-pointer"
                title="Buka pencarian cepat (Ctrl+K)">
                Ctrl+K
            </button>
        </div>
    </div>

    {{-- Collapsed Quick Search Icon --}}
    <div x-show="sidebarCollapsed" x-cloak class="px-3 pt-3 pb-1 shrink-0 flex justify-center">
        <button type="button" @click="openPalette()"
            @mouseenter="showTip($el, 'Cari Menu (Ctrl+K)')"
            @mouseleave="hideTip()"
            class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-[#EFF6FF] text-slate-500 hover:text-[#1c69d4] flex items-center justify-center transition-colors cursor-pointer"
            aria-label="Cari Menu">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
            </svg>
        </button>
    </div>

    {{-- Main Scrollable Navigation --}}
    <nav class="flex-1 py-3 px-2.5 overflow-y-auto no-scrollbar">
        {{-- Filtered Results (when typing in sidebar filter) --}}
        <div x-show="menuQuery.trim() !== '' && !sidebarCollapsed" x-cloak class="space-y-0.5">
            <p class="px-2.5 pb-1.5 text-[10.5px] font-bold uppercase tracking-wider text-slate-400">
                Hasil Filter (<span x-text="filteredSidebar.length"></span>)
            </p>
            <template x-for="item in filteredSidebar" :key="item.url + item.label">
                <a :href="item.url" @click.prevent="go(item.url)"
                    :class="item.active
                        ? 'bg-[#EFF6FF] text-[#1c69d4] font-semibold border border-[#BFDBFE]'
                        : (item.danger
                            ? 'text-rose-600 hover:bg-rose-50 font-semibold border border-transparent'
                            : 'text-slate-600 hover:bg-slate-100/90 hover:text-slate-900 font-medium border border-transparent')"
                    class="flex flex-col px-3 py-2 rounded-xl text-xs transition-colors">
                    <span class="truncate" x-text="item.label"></span>
                    <span class="text-[10px] text-slate-400 font-normal truncate" x-text="item.group"></span>
                </a>
            </template>
            <div x-show="filteredSidebar.length === 0" class="px-3 py-6 text-center text-xs text-slate-400">
                Menu tidak ditemukan.
            </div>
        </div>

        {{-- Structured Menu Groups --}}
        <div x-show="menuQuery.trim() === '' || sidebarCollapsed" class="space-y-4">
            @foreach ($menuGroups as $group)
                <div class="space-y-0.5">
                    @if (!empty($group['label']))
                        <div x-show="!sidebarCollapsed" class="px-3 pt-1 pb-1">
                            <p class="text-[10.5px] font-bold uppercase tracking-wider text-slate-400">
                                {{ $group['label'] }}
                            </p>
                        </div>
                        <div x-show="sidebarCollapsed && {{ $loop->index > 0 ? 'true' : 'false' }}" x-cloak class="mx-2 my-2 h-px bg-slate-200/80"></div>
                    @endif

                    @foreach ($group['items'] as $item)
                        @if ($item['type'] === 'link')
                            @php
                                $linkClass = $item['active']
                                    ? 'bg-[#1c69d4] text-white font-semibold shadow-xs shadow-[#1c69d4]/20'
                                    : (!empty($item['danger'])
                                        ? 'text-rose-600 hover:bg-rose-50 font-semibold'
                                        : 'text-slate-600 hover:bg-slate-100/90 hover:text-slate-900 font-medium');
                                $iconColor = $item['active'] ? 'text-white' : (!empty($item['danger']) ? 'text-rose-500' : 'text-slate-400 group-hover:text-slate-600');
                            @endphp
                            <a href="{{ $item['url'] }}" wire:navigate
                                @click="sidebarOpen = false"
                                @mouseenter="showTip($el, @js($item['label']))"
                                @mouseleave="hideTip()"
                                :class="sidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-3'"
                                class="group relative flex items-center gap-2.5 px-3 py-2 rounded-xl text-[13px] transition-all cursor-pointer {{ $linkClass }}">
                                <span class="w-[18px] h-[18px] shrink-0 flex items-center justify-center {{ $iconColor }}">
                                    @switch($item['icon'])
                                        @case('home')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5M5 9.5V20a1 1 0 001 1h4.5v-5.5a1 1 0 011-1h1a1 1 0 011 1V21H18a1 1 0 001-1V9.5" /></svg>
                                            @break
                                        @case('storefront')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L4.5 4h15L21 9.5M4 9.5h16M5 9.5V20h14V9.5M9.5 20v-5h5v5" /></svg>
                                            @break
                                        @case('tag')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" /></svg>
                                            @break
                                        @case('currency')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            @break
                                        @case('calculator')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                                            @break
                                        @case('doc-search')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m5.231 13.481L15 17.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v16.5c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9zm3.75 11.625a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                                            @break
                                        @case('cube')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                                            @break
                                        @case('clipboard-check')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                                            @break
                                        @case('passport')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M10 21h7a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v11m0 5l4.879-4.879m0 0a3 3 0 104.243-4.242 3 3 0 00-4.243 4.242z" /></svg>
                                            @break
                                        @case('shopping-bag')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" /></svg>
                                            @break
                                        @case('document-text')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                            @break
                                        @case('chat-alert')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" /></svg>
                                            @break
                                        @case('reply')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" /></svg>
                                            @break
                                        @case('alert')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                                            @break
                                        @case('chart-bar')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                                            @break
                                        @case('check-circle')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                            @break
                                        @case('sparkles')
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z" /></svg>
                                            @break
                                        @default
                                            <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="4" /></svg>
                                    @endswitch
                                </span>
                                <span x-show="!sidebarCollapsed" class="flex-1 truncate">{{ $item['label'] }}</span>
                                @if (!empty($item['badge']))
                                    <span x-show="!sidebarCollapsed" class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white leading-none shrink-0">
                                        {{ $item['badge'] }}
                                    </span>
                                @endif
                            </a>
                        @else
                            {{-- Accordion Item --}}
                            <div x-data="{ open: {{ $item['active'] ? 'true' : 'false' }} }">
                                <button type="button"
                                    @click="if (sidebarCollapsed) { sidebarCollapsed = false; open = true; hideTip(); } else { open = !open; }"
                                    @mouseenter="showTip($el, @js($item['label']))"
                                    @mouseleave="hideTip()"
                                    :class="[
                                        sidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-3',
                                        {{ $item['active'] ? 'true' : 'false' }}
                                            ? (sidebarCollapsed ? 'bg-[#1c69d4] text-white font-semibold shadow-xs shadow-[#1c69d4]/20' : 'bg-[#EFF6FF] text-[#1c69d4] font-semibold')
                                            : 'text-slate-600 hover:bg-slate-100/90 hover:text-slate-900 font-medium'
                                    ]"
                                    class="group relative w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-[13px] transition-all cursor-pointer">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="w-[18px] h-[18px] shrink-0 flex items-center justify-center relative"
                                            :class="{{ $item['active'] ? 'true' : 'false' }} ? (sidebarCollapsed ? 'text-white' : 'text-[#1c69d4]') : 'text-slate-400 group-hover:text-slate-600'">
                                            @switch($item['icon'])
                                                @case('shopping-bag')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" /></svg>
                                                    @break
                                                @case('tag')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" /></svg>
                                                    @break
                                                @case('clipboard-check')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                                                    @break
                                                @case('cube')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                                                    @break
                                                @case('arrows-switch')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" /></svg>
                                                    @break
                                                @case('currency')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                    @break
                                                @case('document-text')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                                                    @break
                                                @case('shield-check')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                                                    @break
                                                @case('clipboard-list')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                                                    @break
                                                @case('check-circle')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                                    @break
                                                @case('users')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                                                    @break
                                                @case('cog')
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                                                    @break
                                                @default
                                                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="4" /></svg>
                                            @endswitch
                                            @if (!empty($item['badge']))
                                                <span x-show="sidebarCollapsed" x-cloak class="absolute -top-1 -right-1 w-2 h-2 rounded-full bg-amber-500 ring-2 ring-white"></span>
                                            @endif
                                        </span>
                                        <span x-show="!sidebarCollapsed" class="truncate">{{ $item['label'] }}</span>
                                    </div>
                                    <div x-show="!sidebarCollapsed" class="flex items-center gap-1.5 shrink-0">
                                        @if (!empty($item['badge']))
                                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-500 text-white leading-none">
                                                {{ $item['badge'] }}
                                            </span>
                                        @endif
                                        <svg :class="{ 'rotate-180': open }" class="w-3.5 h-3.5 opacity-60 transition-transform duration-150" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </div>
                                </button>

                                <div x-show="open && !sidebarCollapsed" x-collapse style="display: none;"
                                    class="mt-1 ml-4 pl-3 border-l border-slate-200 space-y-0.5">
                                    @foreach ($item['children'] as $child)
                                        @php
                                            $childClass = $child['active']
                                                ? 'bg-[#EFF6FF] text-[#1c69d4] font-semibold'
                                                : (!empty($child['danger'])
                                                    ? 'text-rose-600 hover:bg-rose-50 font-semibold'
                                                    : 'text-slate-500 hover:bg-slate-100/80 hover:text-slate-900 font-medium');
                                            $tagClass = match ($child['tagTone'] ?? 'blue') {
                                                'amber' => 'bg-amber-50 text-amber-700 border border-amber-200/80',
                                                'purple' => 'bg-purple-50 text-purple-700 border border-purple-200/80',
                                                default => 'bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]/80',
                                            };
                                        @endphp
                                        <a href="{{ $child['url'] }}" wire:navigate
                                            @click="sidebarOpen = false"
                                            class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg text-xs transition-colors cursor-pointer {{ $childClass }}">
                                            <span class="truncate">{{ $child['label'] }}</span>
                                            @if (!empty($child['tag']))
                                                <span class="px-1.5 py-0.2 rounded text-[9px] font-bold uppercase shrink-0 {{ $tagClass }}">
                                                    {{ $child['tag'] }}
                                                </span>
                                            @elseif (!empty($child['badge']))
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-bold bg-amber-500 text-white leading-none shrink-0">
                                                    {{ $child['badge'] }}
                                                </span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </div>
    </nav>

    {{-- User Profile Footer & Logout --}}
    <div class="p-3 border-t border-slate-200/80 bg-slate-50/70 shrink-0">
        <div :class="sidebarCollapsed ? 'lg:flex-col lg:items-center lg:gap-2' : 'items-center justify-between gap-2'"
            class="flex">
            <div class="flex items-center gap-2.5 min-w-0"
                @mouseenter="showTip($el, @js(auth()->user()->name ?? 'Admin User'))"
                @mouseleave="hideTip()">
                <div class="w-8 h-8 rounded-lg bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE] font-bold text-xs flex items-center justify-center shrink-0">
                    {{ strtoupper(substr(auth()->user()->name ?? 'A', 0, 2)) }}
                </div>
                <div x-show="!sidebarCollapsed" class="min-w-0">
                    <div class="text-xs font-bold text-slate-800 truncate leading-tight">
                        {{ auth()->user()->name ?? 'Admin User' }}
                    </div>
                    <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wide truncate">
                        {{ auth()->user()->roles->pluck('name')->first() ?? 'Member' }}
                    </div>
                </div>
            </div>

            <form action="{{ route('logout') }}" method="POST" class="shrink-0">
                @csrf
                <button type="submit"
                    @mouseenter="showTip($el, 'Keluar')"
                    @mouseleave="hideTip()"
                    title="Keluar Aplikasi"
                    class="w-8 h-8 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors cursor-pointer"
                    aria-label="Keluar Aplikasi">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                </button>
            </form>
        </div>
    </div>

    {{-- Non-Clipped Fixed Tooltip for Collapsed Mode --}}
    <div x-show="sidebarCollapsed && tipText" x-cloak
        :style="'top:' + tipY + 'px'"
        class="hidden lg:block fixed left-[80px] -translate-y-1/2 px-2.5 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold shadow-lg pointer-events-none z-50 whitespace-nowrap"
        x-text="tipText"></div>

    {{-- Ctrl+K Quick Menu Command Palette (teleported to body, single root preserved) --}}
    <template x-teleport="body">
        <div x-show="paletteOpen" x-cloak
            class="fixed inset-0 z-[70] flex items-start justify-center pt-[12vh] px-4">
            <div x-show="paletteOpen" x-transition.opacity
                @click="closePalette()"
                class="fixed inset-0 bg-slate-900/40 backdrop-blur-[2px]"></div>

            <div x-show="paletteOpen" x-transition
                @click.stop
                class="relative w-full max-w-lg bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden z-10">
                <div class="px-4 py-3 border-b border-slate-200/80 flex items-center gap-2.5">
                    <svg class="w-4 h-4 text-[#1c69d4] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                    </svg>
                    <input type="text" x-ref="paletteInput" x-model="paletteQuery"
                        @input="activeIdx = 0"
                        @keydown.arrow-down.prevent="moveSelection(1)"
                        @keydown.arrow-up.prevent="moveSelection(-1)"
                        @keydown.enter.prevent="enterSelection()"
                        placeholder="Ketik nama menu atau modul admin..."
                        class="flex-1 text-sm text-slate-900 placeholder-slate-400 bg-transparent outline-none" />
                    <button type="button" @click="closePalette()"
                        class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-[10px] font-mono font-semibold text-slate-500 cursor-pointer">
                        ESC
                    </button>
                </div>

                <div class="max-h-80 overflow-y-auto p-2 space-y-0.5">
                    <template x-for="(item, idx) in filteredPalette" :key="item.url + '-' + idx">
                        <button type="button"
                            @mouseenter="activeIdx = idx"
                            @click="go(item.url)"
                            :class="idx === activeIdx
                                ? 'bg-[#EFF6FF] text-[#1c69d4]'
                                : (item.danger ? 'text-rose-600 hover:bg-rose-50' : 'text-slate-700 hover:bg-slate-50')"
                            class="w-full px-3 py-2 rounded-xl flex items-center justify-between gap-3 text-left transition-colors cursor-pointer">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold truncate" x-text="item.label"></div>
                                <div class="text-[10.5px] text-slate-400 truncate" x-text="item.group"></div>
                            </div>
                            <span x-show="item.active" class="px-1.5 py-0.5 rounded bg-[#1c69d4] text-white text-[9.5px] font-bold shrink-0">
                                Aktif
                            </span>
                        </button>
                    </template>
                    <div x-show="filteredPalette.length === 0" class="py-8 text-center text-xs text-slate-400">
                        Tidak ada menu yang cocok dengan "<span x-text="paletteQuery"></span>".
                    </div>
                </div>

                <div class="px-4 py-2 border-t border-slate-100 bg-slate-50 flex items-center justify-between text-[10.5px] text-slate-400">
                    <span>↑↓ navigasi • Enter buka menu</span>
                    <span>Ctrl+K / ⌘K</span>
                </div>
            </div>
        </div>
    </template>
</aside>
