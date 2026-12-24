<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Admin Dashboard - TokoPun' }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('zlogoblack.svg') }}" sizes="any">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-[#F8FAFC] text-slate-800 font-sans antialiased overflow-hidden selection:bg-[#1c69d4] selection:text-white"
    x-data="{
        sidebarOpen: false,
        sidebarCollapsed: localStorage.getItem('admin_sidebar_collapsed') === '1'
    }"
    x-init="$watch('sidebarCollapsed', val => localStorage.setItem('admin_sidebar_collapsed', val ? '1' : '0'))">
    <div class="flex h-dvh w-full relative overflow-hidden">
        {{-- Overlay for mobile --}}
        <div x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"
            class="fixed inset-0 bg-slate-900/40 backdrop-blur-[2px] z-30 lg:hidden" style="display: none;" x-cloak></div>

        {{-- Sidebar --}}
        <livewire:admin-sidebar />

        {{-- Main Content --}}
        <div class="flex-1 flex flex-col h-full min-w-0 overflow-hidden">
            <x-admin.topbar :title="$title ?? null" />

            <main class="admin-workspace flex-1 overflow-y-auto overflow-x-hidden p-4 sm:p-6 lg:px-8 lg:py-6 scroll-smooth">
                <div class="admin-page-container mx-auto w-full max-w-[1440px]">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    <livewire:confirm-modal />
    <x-toast />
    <livewire:toast-notification />
    <livewire:zoffline.printer-settings-modal />
    @include('partials.livewire-image-compressor-script')
    @include('partials.escpos-print-script')
</body>

</html>
