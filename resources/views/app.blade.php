<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-[#F7F6F2]">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title inertia>{{ config('app.name', 'Tokopon') }} - E-Commerce & CRM Suite</title>

    <!-- Google Fonts: Plus Jakarta Sans + Classic Modern Serif (Newsreader) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@0,6..72,500;0,6..72,600;1,6..72,500&family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        .font-editorial {
            font-family: 'Newsreader', Georgia, 'Times New Roman', serif;
        }
    </style>

    <script>
        window.reverbConfig = {
            key: "{{ config('reverb.apps.apps.0.key') ?: env('VITE_REVERB_APP_KEY') ?: env('REVERB_APP_KEY', '') }}",
            host: "{{ env('VITE_REVERB_HOST') ?: env('REVERB_HOST', request()->getHost()) }}",
            port: "{{ env('VITE_REVERB_PORT') ?: env('REVERB_PORT', 443) }}",
            scheme: "{{ env('VITE_REVERB_SCHEME') ?: (request()->secure() ? 'https' : 'http') }}"
        };
    </script>

    <!-- Scripts and Styles -->
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="h-full bg-[#F7F6F2] text-[#23272F] antialiased selection:bg-[#2C333F] selection:text-[#FAF9F6] overflow-hidden">
    <!-- Notification Audio Chime -->
    <audio id="global-chat-chime" preload="auto" src="{{ asset('sounds/notification.wav') }}" class="hidden"></audio>

    @inertia
</body>
</html>
