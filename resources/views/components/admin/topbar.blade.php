@props(['title' => null])

@php
    $pageContext = \App\Livewire\AdminSidebar::resolvePageContext($title);
    $pageTitle = $pageContext['title'];
    $pageSection = $pageContext['section'];
    $subTabs = $pageContext['subTabs'] ?? [];
@endphp

<div class="shrink-0 z-20 bg-white/95 backdrop-blur-xs border-b border-slate-200/80">
    {{-- Main Header Row --}}
    <header class="h-14 px-4 lg:px-8 flex items-center justify-between gap-3">
        {{-- Left: Sidebar toggles + Breadcrumb & Active Page Title --}}
        <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
            <!-- Hamburger Menu (Mobile) -->
            <button type="button" @click="sidebarOpen = true"
                class="lg:hidden p-2 -ml-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded-xl transition-colors shrink-0 cursor-pointer"
                aria-label="Buka Menu">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>

            <!-- Toggle Collapse (Desktop) -->
            <button type="button" @click="sidebarCollapsed = !sidebarCollapsed"
                class="hidden lg:inline-flex p-2 -ml-1.5 text-slate-500 hover:text-slate-800 hover:bg-slate-100 rounded-xl transition-colors shrink-0 cursor-pointer"
                title="Ciutkan / Perluas Sidebar"
                aria-label="Ciutkan atau perluas sidebar">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                    stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7" />
                </svg>
            </button>

            <div class="min-w-0">
                <div class="hidden sm:flex items-center gap-1.5 text-[11px] font-medium text-slate-400 leading-none mb-0.5 truncate">
                    <span>Admin</span>
                    <span>/</span>
                    <span class="text-slate-500 font-semibold truncate">{{ $pageSection }}</span>
                </div>
                <h1 class="text-sm sm:text-[15px] font-bold text-slate-900 tracking-tight truncate leading-tight">
                    {{ $pageTitle }}
                </h1>
            </div>
        </div>

        {{-- Right: Quick Search (Ctrl+K) + Business Unit Switcher + Printer + POS Hub --}}
        <div class="flex items-center gap-2 sm:gap-2.5 shrink-0">
            <button type="button" @click="$dispatch('open-admin-command-palette')"
                class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-xl bg-slate-100/90 hover:bg-slate-200/70 border border-slate-200/80 text-slate-500 hover:text-slate-700 text-xs font-medium transition-colors cursor-pointer"
                title="Cari menu admin (Ctrl+K)">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                </svg>
                <span class="hidden md:inline">Cari menu...</span>
                <kbd class="hidden md:inline-block px-1.5 py-0.5 text-[10px] font-mono font-semibold bg-white text-slate-500 rounded border border-slate-200 leading-none">
                    Ctrl+K
                </kbd>
            </button>

            <livewire:admin.components.business-unit-switcher />

            <button type="button" @click="$dispatch('open-printer-settings')"
                class="p-2 rounded-xl border border-slate-200 bg-white hover:bg-[#EFF6FF] hover:border-[#BFDBFE] text-slate-600 hover:text-[#1c69d4] transition-colors cursor-pointer shrink-0"
                title="Pengaturan Printer Kasir"
                aria-label="Pengaturan Printer Kasir">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4a1 1 0 011-1h10a1 1 0 011 1v5M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v7H6v-7z" />
                </svg>
            </button>

            <a href="{{ route('zoffline') }}" wire:navigate
                class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-[#EFF6FF] hover:border-[#BFDBFE] text-xs font-semibold text-slate-700 hover:text-[#1c69d4] transition-colors shrink-0"
                title="Kembali ke Beranda Toko / POS Hub">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L4.5 4h15L21 9.5M4 9.5h16M5 9.5V20h14V9.5M9.5 20v-5h5v5" />
                </svg>
                <span>POS Hub</span>
            </a>
        </div>
    </header>

    {{-- Contextual Horizontal Module Sub-Tabs Bar (ala CRM Suite) --}}
    @if (count($subTabs) > 1)
        <div class="px-4 lg:px-8 border-t border-slate-100 flex items-center gap-1 overflow-x-auto no-scrollbar">
            @foreach ($subTabs as $tab)
                @php
                    $isTabActive = !empty($tab['active']);
                    $isTabDanger = !empty($tab['danger']);
                    $tabClass = $isTabActive
                        ? 'text-[#1c69d4] font-bold'
                        : ($isTabDanger
                            ? 'text-rose-500 hover:text-rose-700 font-medium'
                            : 'text-slate-500 hover:text-slate-900 font-medium');
                    $tabTagClass = match ($tab['tagTone'] ?? 'blue') {
                        'amber' => 'bg-amber-50 text-amber-700 border border-amber-200/80',
                        'purple' => 'bg-purple-50 text-purple-700 border border-purple-200/80',
                        default => 'bg-[#EFF6FF] text-[#1c69d4] border border-[#BFDBFE]/80',
                    };
                @endphp
                <a href="{{ $tab['url'] }}" wire:navigate
                    class="relative py-2.5 px-3 text-xs whitespace-nowrap transition-colors flex items-center gap-1.5 shrink-0 {{ $tabClass }}">
                    <span>{{ $tab['label'] }}</span>
                    @if (!empty($tab['tag']))
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-bold uppercase {{ $tabTagClass }}">
                            {{ $tab['tag'] }}
                        </span>
                    @elseif (!empty($tab['badge']))
                        <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-bold bg-amber-500 text-white leading-none">
                            {{ $tab['badge'] }}
                        </span>
                    @endif
                    @if ($isTabActive)
                        <span class="absolute bottom-0 left-2 right-2 h-0.5 bg-[#1c69d4] rounded-t-full"></span>
                    @endif
                </a>
            @endforeach
        </div>
    @endif
</div>
