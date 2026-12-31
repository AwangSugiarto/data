<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title . ' — ' : '' }}{{ config('app.name', 'Sistem Informasi Data') }}</title>
        <link rel="icon" type="image/jpeg" href="{{ asset('images/logo.jpg') }}">

        <!-- Fonts: Outfit (selaras dengan /beranda UIN Raden Fatah) -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Chart.js: local copy to avoid CDN latency on first page load -->
        <script src="{{ asset('js/chart.umd.min.js') }}"></script>
        <script src="{{ asset('js/chart-value-labels.js') }}?v=3"></script>

        <style>
            body {
                font-family: 'Outfit', sans-serif !important;
                background-color: #f8fafc;
            }
            .bg-uin-cyber {
                background-color: #04244A;
                background-image:
                    linear-gradient(rgba(142,211,244,0.05) 1px, transparent 1px),
                    linear-gradient(90deg, rgba(142,211,244,0.05) 1px, transparent 1px);
                background-size: 20px 20px;
                position: relative;
            }
            .bg-uin-cyber::after {
                content: "";
                position: absolute;
                bottom: 0; left: 0; right: 0; height: 2px;
                background: linear-gradient(90deg, transparent, #0096D6, #E9B949, #0096D6, transparent);
                opacity: 0.8;
                pointer-events: none;
            }
            .uin-glass-nav {
                background: rgba(255, 255, 255, 0.95);
                backdrop-filter: blur(14px);
            }
            /* Selaraskan seluruh halaman internal dengan palet /beranda (Navy #04244A, Royal Blue #0A57A6, Gold #E9B949) */
            main table thead {
                background-color: #EAF5FC !important;
                border-bottom: 1px solid rgba(10, 87, 166, 0.16) !important;
            }
            main table thead th {
                color: #04244A !important;
            }
            main .bg-indigo-600,
            main .bg-blue-600 {
                background-color: #0A57A6 !important;
            }
            main .bg-indigo-600:hover,
            main .bg-blue-600:hover,
            main .hover\:bg-indigo-700:hover,
            main .hover\:bg-blue-700:hover {
                background-color: #04244A !important;
            }
            main .text-indigo-700,
            main .text-indigo-600 {
                color: #0A57A6 !important;
            }
            main .border-indigo-200,
            main .border-indigo-300 {
                border-color: rgba(10, 87, 166, 0.25) !important;
            }
            main input:focus,
            main select:focus,
            main textarea:focus {
                border-color: #0A57A6 !important;
                --tw-ring-color: rgba(10, 87, 166, 0.35) !important;
            }
        </style>

        <!-- Inline utility scripts (registered via @push('head-scripts')) -->
        @stack('head-scripts')
    </head>
    <body class="font-sans antialiased text-slate-900">
        <div class="min-h-screen flex flex-col bg-[#f8fafc]">
            <livewire:layout.navigation />

            <!-- Page Heading -->
            @if (isset($header))
                <header class="bg-white shadow-sm border-b border-slate-200/70">
                    <div class="max-w-7xl mx-auto py-5 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <!-- Page Content -->
            <main class="flex-grow pb-16">
                {{ $slot }}
            </main>

            <!-- Footer (selaras dengan /beranda #02152e) -->
            <footer class="bg-uin-cyber text-slate-300 py-5 print:hidden" style="background-color: #02152e;">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs">
                    <span>
                        &copy; {{ date('Y') }} <strong class="text-white">PUSTIPD</strong> — <span style="color: #8ED3F4;">UIN Raden Fatah Palembang</span>
                    </span>
                    <span class="text-slate-400">Sistem Informasi Data · <span style="color: #E9B949;">Satu Data Terpadu</span></span>
                </div>
            </footer>
        </div>

        {{-- Slot untuk chart scripts (Chart.js, dll) --}}
        @stack('scripts')
    </body>
</html>
