<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sistem Informasi Data — UIN Raden Fatah Palembang</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/logo.jpg') }}">

    <!-- Fonts: Outfit (matching JDIH UIN Raden Fatah) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN + Dark Mode class support -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Outfit', 'sans-serif'],
                    }
                }
            }
        }
    </script>

    <!-- Local Chart.js + Lucide Icons -->
    <script src="{{ asset('js/chart.umd.min.js') }}"></script>
    <script src="{{ asset('js/chart-value-labels.js') }}?v=2"></script>
    <script src="https://unpkg.com/lucide@latest"></script>

    <style>
        body { font-family: 'Outfit', sans-serif; }
        .glass { background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(16px); }
        .dark .glass { background: rgba(4, 36, 74, 0.90) !important; border-bottom: 1px solid rgba(142, 211, 244, 0.1) !important; }
        .bg-islami { background-color: #0A57A6; }
        .bg-gold { background-color: #E9B949; }
        .text-islami { color: #0A57A6; }
        .text-gold { color: #E9B949; }

        /* UIN RADEN FATAH CYBER NAVY PATTERN STYLE */
        .bg-cyber {
            background-color: #04244A;
            background-image:
                linear-gradient(rgba(142,211,244,0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(142,211,244,0.05) 1px, transparent 1px);
            background-size: 20px 20px;
            position: relative;
        }
        .bg-cyber::after {
            content: "";
            position: absolute;
            bottom: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, #0096D6, #E9B949, #0096D6, transparent);
            opacity: 0.75;
            pointer-events: none;
        }
        header { z-index: 1000; }
        html { scroll-padding-top: 152px; }
    </style>
</head>
<body class="antialiased font-sans text-slate-900 bg-[#f8fafc] dark:bg-slate-950 dark:text-slate-100 transition-colors">

    <!-- HEADER -->
    <header class="sticky top-0 w-full shadow-sm">
        <!-- CYBER NAVY TOP BAR -->
        <div class="bg-cyber py-3 relative">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 relative z-10">
                <div class="flex justify-between items-center text-white gap-3">
                    <!-- Left: Portal Launchers -->
                    <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
                        <a href="https://radenfatah.ac.id" target="_blank" rel="noopener"
                           class="flex items-center gap-2 px-3 sm:px-4 py-2 bg-[#0096D6] hover:bg-[#0A57A6] text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-[0_4px_0_rgb(6,56,111)] hover:shadow-[0_2px_0_rgb(6,56,111)] active:shadow-none hover:translate-y-[2px] border border-white/15 group">
                            <i data-lucide="globe" class="w-3.5 h-3.5 group-hover:rotate-12 transition-transform"></i>
                            <span class="hidden xs:inline">UIN Raden Fatah</span>
                            <span class="xs:hidden">UIN RF</span>
                        </a>
                        <a href="https://simak.radenfatah.ac.id" target="_blank" rel="noopener"
                           class="hidden sm:flex items-center gap-2 px-4 py-2 bg-islami hover:bg-[#06386F] text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-[0_4px_0_rgb(2,21,46)] hover:shadow-[0_2px_0_rgb(2,21,46)] active:shadow-none hover:translate-y-[2px] border border-white/15 group">
                            <i data-lucide="database" class="w-3.5 h-3.5 group-hover:scale-110 transition-transform"></i>
                            SIMAK
                        </a>
                        <a href="https://ppid.radenfatah.ac.id" target="_blank" rel="noopener"
                           class="hidden md:flex items-center gap-2 px-4 py-2 bg-gold hover:bg-amber-600 text-slate-900 hover:text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-[0_4px_0_rgb(161,120,25)] hover:shadow-[0_2px_0_rgb(161,120,25)] active:shadow-none hover:translate-y-[2px] border border-white/20 group">
                            <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                            PPID
                        </a>
                    </div>

                    <!-- Right: Controls & Auth -->
                    <div class="flex items-center gap-2 sm:gap-3">
                        <button id="themeToggle" class="w-9 h-9 sm:w-10 sm:h-10 flex items-center justify-center text-white bg-white/5 hover:bg-white/20 rounded-xl transition-all border border-white/20" title="Ganti Tema">
                            <i data-lucide="sun" class="w-4 h-4 hidden text-yellow-400" id="sunIcon"></i>
                            <i data-lucide="moon" class="w-4 h-4" id="moonIcon"></i>
                        </button>
                        <button id="fullscreenToggle" class="hidden sm:flex w-10 h-10 items-center justify-center text-white bg-white/5 hover:bg-white/20 rounded-xl transition-all border border-white/20" title="Layar Penuh">
                            <i data-lucide="maximize" class="w-4 h-4"></i>
                        </button>

                        <div class="hidden sm:block h-6 w-[1px] bg-white/10 mx-1"></div>

                        <a href="{{ route('pencarian') }}"
                           class="flex items-center gap-2 px-4 py-2 bg-gold hover:bg-amber-400 text-slate-900 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg border border-white/20">
                            <i data-lucide="search" class="w-3.5 h-3.5"></i>
                            Pencarian
                        </a>
                        <a href="{{ route('dashboard') }}"
                           class="flex items-center gap-2 px-4 py-2 bg-[#0096D6] hover:bg-[#0A57A6] text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg border border-white/15">
                            <i data-lucide="bar-chart-2" class="w-3.5 h-3.5"></i>
                            Laporan PMB
                        </a>
                        <a href="{{ route('akademik.mahasiswa') }}"
                           class="hidden md:flex items-center gap-2 px-4 py-2 bg-[#0A57A6] hover:bg-[#0096D6] text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all border border-[#8ED3F4]/30 shadow-lg">
                            <i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>
                            Akademik
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- MAIN GLASS NAVIGATION -->
        <nav class="glass border-b border-slate-200 dark:border-white/5 relative">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 h-20 sm:h-24 flex justify-between items-center">
                <a href="{{ route('beranda') }}" class="flex items-center gap-4 group">
                    <img src="{{ asset('images/logo.jpg') }}" alt="Logo UIN Raden Fatah Palembang"
                         class="h-12 sm:h-14 w-12 sm:w-14 rounded-2xl object-cover shadow-md border border-slate-200/70 transition-transform duration-300 group-hover:scale-105">
                    <div class="text-left">
                        <h1 class="text-base sm:text-lg font-black tracking-tight text-slate-900 dark:text-white leading-none uppercase mb-1">
                            Sistem Informasi Data
                        </h1>
                        <p class="text-[10px] sm:text-[11px] uppercase tracking-[0.25em] text-[#0A57A6] dark:text-[#8ED3F4] font-bold">
                            UIN Raden Fatah Palembang
                        </p>
                    </div>
                </a>

                <div class="hidden lg:flex items-center gap-7">
                    <a href="#home" class="text-xs font-black uppercase tracking-widest text-slate-500 dark:text-slate-300 hover:text-islami transition-colors">Beranda</a>
                    <a href="#infografis" class="text-xs font-black uppercase tracking-widest text-slate-500 dark:text-slate-300 hover:text-islami transition-colors">Infografis</a>
                    <a href="#fakultas" class="text-xs font-black uppercase tracking-widest text-slate-500 dark:text-slate-300 hover:text-islami transition-colors">Fakultas &amp; Prodi</a>
                    <a href="#sekolah" class="text-xs font-black uppercase tracking-widest text-slate-500 dark:text-slate-300 hover:text-islami transition-colors">Sekolah Asal</a>
                    <a href="#statistik" class="text-xs font-black uppercase tracking-widest text-slate-500 dark:text-slate-300 hover:text-islami transition-colors">Statistik</a>
                    <a href="{{ route('pencarian') }}" class="text-xs font-black uppercase tracking-widest text-[#0A57A6] dark:text-[#8ED3F4] hover:underline transition-colors">Pencarian</a>
                    <a href="{{ route('dashboard') }}" class="text-xs font-black uppercase tracking-widest text-[#0A57A6] dark:text-[#8ED3F4] hover:underline transition-colors">Laporan PMB</a>
                </div>
            </div>
        </nav>

        <!-- STICKY FILTER PERIODE BAR (tetap terlihat saat di-scroll) -->
        @php
            $hasFilter = !empty($filters['tahun']) || !empty($filters['jenjang']) || !empty($filters['status']);
        @endphp
        <div class="bg-white/95 dark:bg-slate-900/95 backdrop-blur-md border-b border-slate-200/80 dark:border-slate-800">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 py-2.5">
                <form id="portalFilterForm" method="GET" action="{{ route('beranda') }}"
                      class="flex flex-col lg:flex-row lg:items-center gap-2.5">
                    <div class="flex items-center gap-2 text-[11px] font-black uppercase tracking-widest text-[#0A57A6] dark:text-[#8ED3F4] pr-2 whitespace-nowrap">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 text-[#E9B949]"></i>
                        Filter Periode
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 flex-grow">
                        <select name="tahun" onchange="this.form.submit()"
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-medium px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#0A57A6]">
                            <option value="">📅 Semua Tahun Akademik</option>
                            @foreach($tahunOptions as $t)
                                @php
                                    $tStr = (string) $t->tahun;
                                    $smtLbl = strlen($tStr) === 5
                                        ? (str_ends_with($tStr, '1') ? ' (Ganjil)' : (str_ends_with($tStr, '2') ? ' (Genap)' : ''))
                                        : '';
                                @endphp
                                <option value="{{ $t->tahun }}" @selected(($filters['tahun'] ?? '') == $tStr)>
                                    Tahun Akademik {{ $t->tahun }}{{ $smtLbl }}
                                </option>
                            @endforeach
                        </select>

                        <select name="jenjang" onchange="this.form.submit()"
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-medium px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#0A57A6]">
                            <option value="">🎓 Semua Jenjang</option>
                            @foreach($jenjangOptions as $j)
                                <option value="{{ $j }}" @selected(($filters['jenjang'] ?? '') === $j)>Jenjang {{ $j }}</option>
                            @endforeach
                        </select>

                        <select name="status" onchange="this.form.submit()"
                                class="w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-medium px-3 py-2 focus:outline-none focus:ring-2 focus:ring-[#0A57A6]">
                            <option value="">📋 Semua Status Mahasiswa</option>
                            @foreach($statusOptions as $st)
                                <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>Status: {{ $st }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 flex-shrink-0">
                        <button type="submit"
                                class="px-4 py-2 rounded-xl bg-[#0A57A6] hover:bg-[#06386F] text-white text-[10px] font-black uppercase tracking-widest transition-all">
                            Terapkan
                        </button>
                        @if($hasFilter)
                            <a href="{{ route('beranda') }}"
                               class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 text-slate-600 dark:text-slate-200 text-[10px] font-bold uppercase tracking-wider transition-all">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </header>

    <!-- HERO SECTION -->
    <main id="home" class="relative overflow-hidden pt-10 pb-20 lg:pt-14 lg:pb-24 dark:bg-slate-900 transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            <div class="lg:grid lg:grid-cols-12 lg:gap-10 gap-y-12 items-center">
                <!-- Left Column -->
                <div class="text-left md:max-w-2xl md:mx-auto lg:col-span-6 lg:mx-0">
                    <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-semibold tracking-wide uppercase bg-[#EAF5FC] dark:bg-sky-900/30 text-[#0A57A6] dark:text-[#8ED3F4] mb-7 border border-[#0A57A6]/15">
                        <span class="w-2 h-2 rounded-full bg-[#0096D6] animate-pulse"></span>
                        Satu Data Terpadu · API SIMAK V2
                    </span>
                    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight mb-6 leading-[1.18] text-[#0A57A6] dark:text-white">
                        Transparansi Data Akademik <br class="hidden sm:block"/>
                        Berbasis <span class="text-[#E9B949]">Digital Terpadu</span>
                    </h2>
                    <p class="text-base sm:text-lg text-slate-600 dark:text-slate-400 mb-10 leading-relaxed max-w-xl">
                        Pusat pangkalan data Penerimaan Mahasiswa Baru (PMB), sebaran mahasiswa aktif, dan profil program studi di lingkungan UIN Raden Fatah Palembang secara akurat dan <em>real-time</em>.
                    </p>

                    <!-- Unified Smart Search Bar (Fakultas/Prodi + Sekolah/NPSN + Mahasiswa NIM/Nama) -->
                    <div class="max-w-2xl">
                        <div class="flex flex-wrap items-center gap-1.5 mb-3 pl-2" role="tablist" aria-label="Mode Pencarian">
                            <button type="button" data-search-mode="auto"
                                    class="search-mode-pill px-3.5 py-1.5 rounded-full text-[11px] font-bold tracking-wide transition-all bg-[#0A57A6] text-white shadow-sm">
                                ✨ Otomatis
                            </button>
                            <button type="button" data-search-mode="fakultas"
                                    class="search-mode-pill px-3.5 py-1.5 rounded-full text-[11px] font-bold tracking-wide transition-all bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:border-[#0A57A6]/40">
                                🏛️ Fakultas &amp; Prodi
                            </button>
                            <button type="button" data-search-mode="sekolah"
                                    class="search-mode-pill px-3.5 py-1.5 rounded-full text-[11px] font-bold tracking-wide transition-all bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:border-[#0A57A6]/40">
                                🏫 Sekolah / NPSN
                            </button>
                            <button type="button" data-search-mode="mahasiswa"
                                    class="search-mode-pill px-3.5 py-1.5 rounded-full text-[11px] font-bold tracking-wide transition-all bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:border-[#0A57A6]/40">
                                🎓 Mahasiswa (NIM / Nama)
                            </button>
                        </div>

                        <form id="heroSearchForm" data-pencarian-url="{{ route('pencarian') }}"
                              class="relative flex flex-col sm:flex-row items-stretch sm:items-center bg-white dark:bg-slate-800 rounded-[2rem] sm:rounded-full shadow-2xl border border-slate-100 dark:border-slate-700 p-2 gap-2">
                            <div class="hidden sm:flex items-center pl-5">
                                <i data-lucide="search" class="w-5 h-5 text-[#0A57A6] dark:text-[#8ED3F4]"></i>
                            </div>
                            <input type="text" id="heroSearchInput"
                                   placeholder="Cari fakultas, prodi, sekolah/NPSN, NIM, atau nama..."
                                   class="flex-grow bg-transparent border-none focus:outline-none focus:ring-0 px-5 sm:px-3 py-4 dark:text-white text-sm sm:text-base font-medium">
                            <button type="submit" id="heroSearchBtn" style="background-color: #0A57A6;"
                                    class="px-8 py-4 rounded-[1.5rem] sm:rounded-full font-black uppercase tracking-[0.2em] text-[10px] text-white hover:brightness-110 transition-all shadow-lg shadow-blue-600/20 whitespace-nowrap flex items-center justify-center gap-2">
                                <span id="heroSearchBtnLabel">CARI</span>
                                <i data-lucide="arrow-right" class="w-4 h-4"></i>
                            </button>
                        </form>

                        <p id="heroSearchHint" class="hidden mt-2.5 pl-4 text-xs font-medium text-[#0A57A6] dark:text-[#8ED3F4]"></p>
                    </div>
                </div>

                <!-- Right Column: Interactive Executive Summary Card (Navy Glow Banner) -->
                <div class="relative mt-12 lg:mt-0 lg:col-span-6">
                    <div class="relative mx-auto w-full rounded-[2rem] shadow-2xl overflow-hidden bg-cyber p-8 sm:p-10 text-white border border-[#8ED3F4]/20 group">
                        <div class="absolute -right-16 -top-16 w-64 h-64 bg-[#0096D6]/25 rounded-full blur-3xl pointer-events-none"></div>
                        <div class="absolute -left-16 -bottom-16 w-64 h-64 bg-[#E9B949]/15 rounded-full blur-3xl pointer-events-none"></div>

                        <div class="relative z-10 space-y-6">
                            <div class="flex items-center justify-between gap-4">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-3 h-3 bg-emerald-400 rounded-full animate-pulse"></span>
                                    <span class="text-[11px] font-bold uppercase tracking-[0.22em] text-[#8ED3F4]">Live Sync SIMAK V2</span>
                                </div>
                                <span class="text-[10px] font-bold uppercase tracking-widest px-3 py-1 rounded-full bg-white/10 border border-white/15 text-slate-200">
                                    {{ $lastSyncAt ?: 'Real-Time' }}
                                </span>
                            </div>

                            <div>
                                <p class="text-xs uppercase tracking-[0.25em] text-slate-300 mb-1">{{ $stats['hero_metric_title'] ?? 'Total Mahasiswa Aktif' }}</p>
                                <div class="text-4xl sm:text-5xl font-black tracking-tight tabular-nums text-white">
                                    {{ number_format($stats['total_mahasiswa_aktif'] ?? $stats['total_mahasiswa'], 0, ',', '.') }}
                                </div>
                                <p class="text-[11px] font-medium mt-1.5" style="color: #8ED3F4;">
                                    {{ $aktifTaLabel ?? 'Mahasiswa Aktif Ber-KHS · Sumber: API SIMAK V2' }}
                                </p>
                            </div>

                            <div class="grid grid-cols-3 gap-3 pt-2">
                                <div class="bg-white/10 backdrop-blur-md rounded-2xl p-4 border border-white/15">
                                    <div class="text-xl sm:text-2xl font-black text-[#E9B949] tabular-nums">{{ number_format($stats['total_fakultas']) }}</div>
                                    <div class="text-[10px] uppercase tracking-widest text-slate-300 mt-1">Fakultas</div>
                                </div>
                                <div class="bg-white/10 backdrop-blur-md rounded-2xl p-4 border border-white/15">
                                    <div class="text-xl sm:text-2xl font-black text-[#8ED3F4] tabular-nums">{{ number_format($stats['total_prodi']) }}</div>
                                    <div class="text-[10px] uppercase tracking-widest text-slate-300 mt-1">Prodi</div>
                                </div>
                                <div class="bg-white/10 backdrop-blur-md rounded-2xl p-4 border border-white/15">
                                    <div class="text-xl sm:text-2xl font-black text-emerald-300 tabular-nums">{{ number_format($kampusStats['total_dosen'] ?? 0, 0, ',', '.') }}</div>
                                    <div class="text-[10px] uppercase tracking-widest text-slate-300 mt-1">Dosen Aktif</div>
                                </div>
                            </div>

                            <div class="pt-4 border-t border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <p class="text-xs text-slate-300 italic">
                                    "Mewujudkan Tata Kelola Kampus Berbasis Data Akurat &amp; Akuntabel"
                                </p>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('pencarian') }}"
                                       class="inline-flex items-center justify-center gap-1.5 px-4 py-3 rounded-xl bg-white/15 hover:bg-white/25 text-white text-[10px] font-black uppercase tracking-[0.18em] transition-all border border-white/20 whitespace-nowrap">
                                        <i data-lucide="search" class="w-3.5 h-3.5"></i>
                                        Pencarian
                                    </a>
                                    <a href="{{ route('dashboard') }}"
                                       class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-gold hover:bg-amber-400 text-slate-900 text-[10px] font-black uppercase tracking-[0.18em] transition-all shadow-lg whitespace-nowrap">
                                        Laporan PMB
                                        <i data-lucide="arrow-up-right" class="w-4 h-4"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- DARK NAVY AURORA INFOGRAFIS SECTION -->
    <section id="infografis" class="relative py-16 lg:py-20 overflow-hidden" style="background-color: #04244A;">
        <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
            <div class="absolute top-0 left-1/4 rounded-full mix-blend-screen" style="width: 400px; height: 400px; background-color: #0A57A6; opacity: 0.35; filter: blur(130px);"></div>
            <div class="absolute bottom-0 right-1/4 rounded-full mix-blend-screen" style="width: 500px; height: 500px; background-color: #0096D6; opacity: 0.18; filter: blur(140px);"></div>
        </div>

        <div class="relative z-10 max-w-7xl mx-auto px-6 lg:px-10">
            <div class="max-w-3xl mx-auto mb-14 text-center">
                <h2 class="text-3xl lg:text-4xl font-light text-white mb-4 tracking-tight leading-tight">
                    Infografis <span class="font-bold text-[#eab308]">Satu Data</span>
                </h2>
                <p class="text-sm lg:text-base text-slate-300 font-light leading-relaxed">
                    Ringkasan statistik akademik UIN Raden Fatah Palembang secara transparan dan akuntabel.
                </p>
                <p class="text-xs font-semibold uppercase tracking-widest mt-2" style="color: #8ED3F4;">
                    {{ $periodeRangeLabel ?? 'Sumber: API SIMAK V2' }}
                </p>
            </div>

            @php
                $kpiCards = [
                    ['value' => $stats['total_mahasiswa_aktif'] ?? $stats['total_mahasiswa'], 'label' => $stats['infografis_mhs_label'] ?? 'Mahasiswa Aktif', 'icon' => 'graduation-cap'],
                    ['value' => $kampusStats['total_dosen'] ?? 0, 'label' => 'Dosen Aktif Mengajar', 'icon' => 'user-check'],
                    ['value' => $kampusStats['total_kelas'] ?? 0, 'label' => !empty($kampusStats['is_filtered_tahun']) ? 'Kelas Periode Ini' : 'Total Kelas', 'icon' => 'school'],
                    ['value' => $kampusStats['total_ruangan'] ?? 0, 'label' => 'Ruangan Kuliah', 'icon' => 'building-2'],
                ];
            @endphp

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-5 lg:gap-8">
                @foreach($kpiCards as $kpi)
                    <div class="group relative bg-white/10 backdrop-blur-md border border-white/20 p-6 sm:p-8 rounded-3xl transition-all duration-500 hover:bg-white/20 hover:-translate-y-2 text-center flex flex-col items-center shadow-lg">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-white/20 flex items-center justify-center text-white mb-5 group-hover:scale-110 transition-transform duration-500 shadow-inner border border-white/20">
                            <i data-lucide="{{ $kpi['icon'] }}" class="w-7 h-7 text-[#eab308]"></i>
                        </div>
                        <h3 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white mb-2 tabular-nums tracking-tight">
                            {{ number_format($kpi['value'], 0, ',', '.') }}
                        </h3>
                        <p class="text-[10px] sm:text-xs font-bold text-white/75 uppercase tracking-[0.2em] leading-relaxed">
                            {{ $kpi['label'] }}
                        </p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- COLORED & ANIMATED FACULTY GRID (JDIH CATEGORY GRID STYLE) -->
    <section id="fakultas" class="py-16 lg:py-24 bg-slate-50/50 dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800/50">
        <div class="max-w-7xl mx-auto px-6 lg:px-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-14 gap-6">
                <div class="max-w-xl">
                    <h2 class="text-3xl lg:text-5xl font-light text-slate-800 dark:text-white mb-4 tracking-tight">
                        Sebaran <span class="font-bold text-[#eab308]">Fakultas &amp; Prodi</span>
                    </h2>
                    <p class="text-sm lg:text-base text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                        Data riil Fakultas, Pascasarjana, dan Program Studi yang tersinkronisasi langsung dengan pangkalan data SIMAK V2.
                    </p>
                </div>
                <div class="flex items-center gap-4">
                    <span id="facultyFilterBadge" class="hidden text-xs font-bold text-[#0A57A6] bg-[#EAF5FC] px-3 py-1.5 rounded-full"></span>
                    <a href="{{ auth()->check() ? route('master.fakultas') : route('login') }}"
                       class="group inline-flex items-center gap-2 text-sm font-bold uppercase tracking-widest text-slate-400 hover:text-[#0A57A6] transition-colors pb-1 border-b-2 border-transparent hover:border-[#0A57A6]">
                        Detail Master
                        <i data-lucide="arrow-right" class="w-4 h-4 transform group-hover:translate-x-1 transition-transform"></i>
                    </a>
                </div>
            </div>

            @php
                $accents = ['#0A57A6', '#eab308', '#0096D6'];
                $icons = ['scale', 'graduation-cap', 'book-open-check', 'scroll-text', 'megaphone', 'briefcase', 'globe-2', 'cpu', 'brain', 'award', 'stethoscope'];
            @endphp

            <div id="facultyGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 lg:gap-8">
                @foreach($fakultasCards as $idx => $fak)
                    @php
                        $accentColor = $accents[$idx % count($accents)];
                        $icon = $icons[$idx % count($icons)];
                        $searchBlob = strtolower($fak['kode'] . ' ' . $fak['nama'] . ' ' . implode(' ', $fak['prodi_names']));
                    @endphp
                    <div data-faculty-card data-search="{{ $searchBlob }}"
                         class="group flex flex-col bg-white dark:bg-slate-800/40 rounded-[2rem] p-7 sm:p-8 transition-all duration-700 relative overflow-hidden"
                         style="border: 1px solid {{ $accentColor }}25; border-top: 5px solid {{ $accentColor }}; box-shadow: 0 4px 20px -10px {{ $accentColor }}20;">

                        <!-- Soft Background Wash -->
                        <div class="absolute inset-0 z-0 opacity-[0.07] dark:opacity-[0.04]" style="background: linear-gradient(135deg, transparent 40%, {{ $accentColor }} 100%);"></div>
                        <!-- Blooming Circle Hover -->
                        <div class="absolute -right-8 -top-8 w-44 h-44 rounded-full opacity-[0.06] scale-100 group-hover:scale-[2] group-hover:opacity-[0.15] transition-all duration-1000 ease-out z-0 pointer-events-none" style="background: radial-gradient(circle, {{ $accentColor }}, transparent 70%);"></div>
                        <!-- Climbing Left Accent Line -->
                        <div class="absolute left-0 bottom-0 w-[4px] h-0 group-hover:h-full transition-all duration-700 ease-in-out z-20" style="background-color: {{ $accentColor }};"></div>

                        <div class="flex-grow flex flex-col relative z-10 transition-transform duration-500 group-hover:translate-x-1">
                            <div class="mb-5 flex justify-between items-start">
                                <div class="w-13 h-13 p-3 rounded-2xl flex items-center justify-center transition-all duration-500 group-hover:-rotate-6 group-hover:scale-110"
                                     style="background-color: {{ $accentColor }}1A; color: {{ $accentColor }};">
                                    <i data-lucide="{{ $icon }}" class="w-7 h-7"></i>
                                </div>
                                <span class="text-[10px] font-black uppercase tracking-widest px-3 py-1 rounded-full"
                                      style="background-color: {{ $accentColor }}15; color: {{ $accentColor }};">
                                    {{ $fak['kode'] }}
                                </span>
                            </div>

                            <h3 class="text-xl font-bold text-slate-800 dark:text-slate-100 mb-2 leading-tight">
                                {{ $fak['nama'] }}
                            </h3>

                            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed line-clamp-2">
                                {{ implode(' · ', array_slice($fak['prodi_names'], 0, 4)) }}{{ count($fak['prodi_names']) > 4 ? ' · +' . (count($fak['prodi_names']) - 4) . ' lainnya' : '' }}
                            </p>
                        </div>

                        <div class="mt-7 flex items-center justify-between pt-4 border-t border-slate-100 dark:border-slate-700/60 relative z-10">
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-bold text-slate-800 dark:text-slate-100 tabular-nums">
                                    {{ number_format($fak['mahasiswa_count'], 0, ',', '.') }}
                                </span>
                                <span class="text-[10px] uppercase font-bold text-slate-400 tracking-widest">{{ $stats['fakultas_count_label'] ?? 'Mhs Aktif' }}</span>
                            </div>
                            <span class="text-xs font-bold px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-200">
                                {{ $fak['prodi_count'] }} Prodi
                            </span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div id="facultyEmptyState" class="hidden text-center py-14 bg-white dark:bg-slate-800 rounded-3xl border border-dashed border-slate-200 dark:border-slate-700 mt-6 space-y-3">
                <p class="text-slate-400 text-sm">Tidak ditemukan fakultas atau program studi yang cocok dengan pencarian Anda.</p>
                <a id="facultyFallbackMahasiswaLink" href="{{ route('pencarian') }}"
                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full text-xs font-bold text-white shadow transition-all hover:brightness-110"
                   style="background-color: #0A57A6;">
                    <i data-lucide="graduation-cap" class="w-4 h-4"></i>
                    <span id="facultyFallbackMahasiswaText">Cari di Pencarian Mahasiswa</span>
                </a>
            </div>
        </div>
    </section>

    <!-- INFORMASI ASAL SEKOLAH SECTION -->
    <section id="sekolah" class="py-16 lg:py-24 bg-white dark:bg-slate-950 border-t border-slate-100 dark:border-slate-800 transition-colors">
        <div class="max-w-7xl mx-auto px-6 lg:px-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-10 gap-6">
                <div class="max-w-xl text-left">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="text-[10px] font-black uppercase text-gold tracking-[0.3em]">Sebaran Pendidikan Menengah</span>
                        <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full"
                              style="background-color: #EAF5FC; color: #0A57A6;">
                            {{ $stats['filter_badge_label'] ?? ('TA ' . ($stats['rekap_ta_kode'] ?? 'Berjalan')) }}
                        </span>
                    </div>
                    <h2 class="text-3xl lg:text-5xl font-light text-slate-800 dark:text-white mb-3 tracking-tight">
                        Informasi <span class="font-bold text-[#eab308]">Asal Sekolah</span>
                    </h2>
                    <p class="text-sm lg:text-base text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                        Ringkasan asal sekolah &amp; wilayah berdasarkan filter <strong>{{ $stats['filter_badge_label'] ?? 'Mahasiswa Aktif' }}</strong> (API SIMAK V2).
                    </p>
                </div>
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    <span id="sekolahFilterBadge" class="hidden text-xs font-bold text-[#0A57A6] bg-[#EAF5FC] px-3 py-1.5 rounded-full whitespace-nowrap"></span>
                    <div class="relative">
                        <input type="text" id="sekolahSectionSearch"
                               placeholder="Cari nama sekolah / NPSN..."
                               class="w-full sm:w-72 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-200 text-xs sm:text-sm px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-[#0A57A6]">
                    </div>
                </div>
            </div>

            @php
                $sk = $sekolahAsal ?? ['diisi' => 0, 'tidak_diisi' => 0, 'npsn_cocok' => 0, 'jumlah_sekolah' => 0, 'negeri' => 0, 'swasta' => 0, 'jenis' => [], 'teratas' => []];
                $totalSkJenis = max(1, (int) collect($sk['jenis'])->sum('jumlah'));
            @endphp

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                <!-- Kiri: Ringkasan KPI & Distribusi Jenis Sekolah -->
                <div class="lg:col-span-5 space-y-6">
                    @php
                        $totalMhsStatusSk = max(1, (int) ($sk['negeri'] + $sk['swasta']));
                        $pctNegeri = round(($sk['negeri'] / $totalMhsStatusSk) * 100, 1);
                        $pctSwasta = round(($sk['swasta'] / $totalMhsStatusSk) * 100, 1);
                    @endphp
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-2xl p-4 bg-[#EAF5FC] dark:bg-slate-900 border border-[#0A57A6]/15">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Sekolah</p>
                            <div class="text-xl sm:text-2xl font-black text-[#0A57A6] dark:text-[#8ED3F4] tabular-nums mt-1">
                                {{ number_format($sk['jumlah_sekolah'], 0, ',', '.') }}
                            </div>
                            <p class="text-[10px] font-medium text-slate-500 mt-0.5">unit sekolah unik</p>
                        </div>
                        <div class="rounded-2xl p-4 bg-emerald-50/70 dark:bg-slate-900 border border-emerald-200/60 dark:border-slate-800">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Sekolah Negeri</p>
                            <div class="text-xl sm:text-2xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums mt-1">
                                {{ number_format($sk['negeri'], 0, ',', '.') }}
                            </div>
                            <p class="text-[10px] font-medium text-slate-500 mt-0.5">mhs ({{ $pctNegeri }}%)</p>
                        </div>
                        <div class="rounded-2xl p-4 bg-amber-50/70 dark:bg-slate-900 border border-amber-200/60 dark:border-slate-800">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Sekolah Swasta</p>
                            <div class="text-xl sm:text-2xl font-black text-amber-700 dark:text-amber-400 tabular-nums mt-1">
                                {{ number_format($sk['swasta'], 0, ',', '.') }}
                            </div>
                            <p class="text-[10px] font-medium text-slate-500 mt-0.5">mhs ({{ $pctSwasta }}%)</p>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-slate-900 rounded-[2rem] border border-slate-100 dark:border-slate-800 p-6 shadow-lg shadow-slate-200/40 dark:shadow-none">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-black uppercase tracking-widest text-[#04244A] dark:text-white">
                                Distribusi Jenis Sekolah
                            </h3>
                            <span class="text-[11px] font-medium text-slate-400">
                                Terisi: {{ number_format($sk['diisi'], 0, ',', '.') }} mhs
                            </span>
                        </div>
                        <div class="space-y-3.5">
                            @forelse($sk['jenis'] as $idx => $j)
                                @php
                                    $pctJ = round(($j['jumlah'] / $totalSkJenis) * 100, 1);
                                    $barClr = ['#0A57A6', '#E9B949', '#0096D6', '#059669', '#64748b'][$idx % 5];
                                @endphp
                                <div>
                                    <div class="flex items-center justify-between text-xs mb-1">
                                        <span class="font-bold text-slate-700 dark:text-slate-200">{{ $j['jenis'] }}</span>
                                        <span class="font-bold tabular-nums text-slate-800 dark:text-white">
                                            {{ number_format($j['jumlah'], 0, ',', '.') }}
                                            <span class="text-slate-400 font-medium">({{ $pctJ }}%)</span>
                                        </span>
                                    </div>
                                    <div class="w-full h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                        <div class="h-full rounded-full" style="width: {{ max(2, min(100, $pctJ)) }}%; background-color: {{ $barClr }};"></div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-xs text-slate-400 text-center py-6">Belum ada data jenis sekolah.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <!-- Kanan: Tabbed Panel (Top Sekolah / Per Provinsi / Per Kabupaten) -->
                @php
                    $provList = $sk['per_provinsi'] ?? [];
                    $kabList = $sk['per_kabupaten'] ?? [];
                    $totalProvMhs = max(1, (int) collect($provList)->sum('jumlah'));
                @endphp
                <div class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-[2rem] border border-slate-100 dark:border-slate-800 shadow-lg shadow-slate-200/40 dark:shadow-none overflow-hidden flex flex-col">
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2" style="background-color: #EAF5FC;">
                        <div class="flex flex-wrap items-center gap-1.5" role="tablist">
                            <button type="button" data-sekolah-tab="teratas"
                                    class="sekolah-tab-btn px-3.5 py-1.5 rounded-xl text-[11px] font-extrabold uppercase tracking-wider transition shadow-sm"
                                    style="background-color: #0A57A6; color: #ffffff;">
                                🏫 Top Sekolah ({{ count($sk['teratas']) }})
                            </button>
                            <button type="button" data-sekolah-tab="provinsi"
                                    class="sekolah-tab-btn px-3.5 py-1.5 rounded-xl text-[11px] font-extrabold uppercase tracking-wider transition"
                                    style="background-color: #ffffff; color: #04244A;">
                                🗺️ Per Provinsi ({{ count($provList) }})
                            </button>
                            <button type="button" data-sekolah-tab="kabupaten"
                                    class="sekolah-tab-btn px-3.5 py-1.5 rounded-xl text-[11px] font-extrabold uppercase tracking-wider transition"
                                    style="background-color: #ffffff; color: #04244A;">
                                📍 Per Kabupaten ({{ count($kabList) }})
                            </button>
                        </div>
                        <a href="{{ route('dashboard') }}" class="text-[11px] font-bold hover:underline whitespace-nowrap" style="color: #0A57A6;">
                            Laporan PMB →
                        </a>
                    </div>

                    <!-- Panel 1: Top Sekolah -->
                    <div data-sekolah-panel="teratas">
                        <div class="overflow-x-auto" style="max-height: 410px; overflow-y: auto;">
                            <table class="min-w-full text-xs sm:text-sm">
                                <thead style="position: sticky; top: 0; background-color: #f8fafc; z-index: 2;">
                                    <tr class="text-[10px] uppercase tracking-wider text-slate-500 border-b border-slate-200">
                                        <th class="px-4 py-3 text-left">#</th>
                                        <th class="px-4 py-3 text-left">Nama Sekolah</th>
                                        <th class="px-4 py-3 text-left">NPSN</th>
                                        <th class="px-4 py-3 text-left">Kategori</th>
                                        <th class="px-4 py-3 text-right">Mahasiswa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @forelse($sk['teratas'] as $i => $row)
                                        @php
                                            $skBlob = strtolower($row['nama'] . ' ' . $row['npsn'] . ' ' . $row['kabupaten'] . ' ' . $row['jenis'] . ' ' . $row['status']);
                                        @endphp
                                        <tr data-sekolah-row data-search="{{ $skBlob }}" class="hover:bg-sky-50/50 dark:hover:bg-slate-800/60 transition-colors">
                                            <td class="px-4 py-3 font-bold text-slate-400 tabular-nums">{{ $i + 1 }}</td>
                                            <td class="px-4 py-3">
                                                <div class="font-bold text-slate-800 dark:text-slate-100">{{ $row['nama'] }}</div>
                                                @if($row['kabupaten'])
                                                    <div class="text-[11px] text-slate-400">{{ $row['kabupaten'] }}</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 font-mono text-xs font-semibold text-[#0A57A6] dark:text-[#8ED3F4] whitespace-nowrap">
                                                {{ $row['npsn'] ?: '-' }}
                                            </td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                                      style="background-color: #EAF5FC; color: #04244A;">
                                                    {{ $row['jenis'] ?: '-' }}{{ $row['status'] ? ' · ' . $row['status'] : '' }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-right font-black tabular-nums text-[#0A57A6] dark:text-[#E9B949] whitespace-nowrap">
                                                {{ number_format($row['jumlah'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-10 text-center text-slate-400 text-xs">Belum ada data sekolah asal.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div id="sekolahEmptyState" class="hidden text-center py-8 px-4 text-xs text-slate-400 border-t border-slate-100">
                            Tidak ditemukan sekolah dengan nama atau NPSN tersebut pada daftar Top {{ count($sk['teratas']) }} sekolah.
                        </div>
                    </div>

                    <!-- Panel 2: Rekap Per Provinsi -->
                    <div data-sekolah-panel="provinsi" class="hidden">
                        <div class="overflow-x-auto" style="max-height: 410px; overflow-y: auto;">
                            <table class="min-w-full text-xs sm:text-sm">
                                <thead style="position: sticky; top: 0; background-color: #f8fafc; z-index: 2;">
                                    <tr class="text-[10px] uppercase tracking-wider text-slate-500 border-b border-slate-200">
                                        <th class="px-4 py-3 text-left">#</th>
                                        <th class="px-4 py-3 text-left">Provinsi Asal</th>
                                        <th class="px-4 py-3 text-left w-40">Proporsi</th>
                                        <th class="px-4 py-3 text-right">Mahasiswa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @forelse($provList as $i => $pr)
                                        @php $pctP = round(($pr['jumlah'] / $totalProvMhs) * 100, 1); @endphp
                                        <tr data-provinsi-row data-search="{{ strtolower($pr['provinsi']) }}" class="hover:bg-sky-50/50 dark:hover:bg-slate-800/60 transition-colors">
                                            <td class="px-4 py-3 font-bold text-slate-400 tabular-nums">{{ $i + 1 }}</td>
                                            <td class="px-4 py-3 font-bold text-slate-800 dark:text-slate-100">{{ $pr['provinsi'] }}</td>
                                            <td class="px-4 py-3">
                                                <div class="flex items-center gap-2">
                                                    <div class="w-24 h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                        <div class="h-full rounded-full" style="width: {{ max(2, min(100, $pctP)) }}%; background-color: #0A57A6;"></div>
                                                    </div>
                                                    <span class="text-[11px] font-semibold text-slate-500 tabular-nums">{{ $pctP }}%</span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3 text-right font-black tabular-nums text-[#0A57A6] dark:text-[#E9B949] whitespace-nowrap">
                                                {{ number_format($pr['jumlah'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-4 py-10 text-center text-slate-400 text-xs">Belum ada data provinsi.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Panel 3: Rekap Per Kabupaten/Kota -->
                    <div data-sekolah-panel="kabupaten" class="hidden">
                        <div class="overflow-x-auto" style="max-height: 410px; overflow-y: auto;">
                            <table class="min-w-full text-xs sm:text-sm">
                                <thead style="position: sticky; top: 0; background-color: #f8fafc; z-index: 2;">
                                    <tr class="text-[10px] uppercase tracking-wider text-slate-500 border-b border-slate-200">
                                        <th class="px-4 py-3 text-left">#</th>
                                        <th class="px-4 py-3 text-left">Kabupaten / Kota</th>
                                        <th class="px-4 py-3 text-left">Provinsi</th>
                                        <th class="px-4 py-3 text-right">Mahasiswa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @forelse($kabList as $i => $kb)
                                        <tr data-kabupaten-row data-search="{{ strtolower($kb['kabupaten'] . ' ' . $kb['provinsi']) }}" class="hover:bg-sky-50/50 dark:hover:bg-slate-800/60 transition-colors">
                                            <td class="px-4 py-3 font-bold text-slate-400 tabular-nums">{{ $i + 1 }}</td>
                                            <td class="px-4 py-3 font-bold text-slate-800 dark:text-slate-100">{{ $kb['kabupaten'] }}</td>
                                            <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">{{ $kb['provinsi'] }}</td>
                                            <td class="px-4 py-3 text-right font-black tabular-nums text-[#0A57A6] dark:text-[#E9B949] whitespace-nowrap">
                                                {{ number_format($kb['jumlah'], 0, ',', '.') }}
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="px-4 py-10 text-center text-slate-400 text-xs">Belum ada data kabupaten/kota.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- STATISTICS & CHARTS SECTION (JDIH 2-COLUMN CHART STYLE) -->
    <section id="statistik" class="py-20 lg:py-24 bg-white dark:bg-slate-950 transition-colors">
        <div class="max-w-7xl mx-auto px-6 lg:px-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-12 gap-6">
                <div class="text-left">
                    <span class="text-[10px] font-black uppercase text-gold tracking-[0.3em] mb-3 block">Transparansi Data</span>
                    <h2 class="text-3xl lg:text-5xl font-light text-slate-800 dark:text-white tracking-tight">
                        Statistik &amp; <span class="font-bold text-[#eab308]">Matriks Data</span>
                    </h2>
                </div>
                <a href="{{ auth()->check() ? route('akademik.mahasiswa') : route('login') }}"
                   class="group flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-slate-400 hover:text-[#0A57A6] transition-colors">
                    Lihat Dashboard Akademik
                    <i data-lucide="arrow-right" class="w-4 h-4 transform group-hover:translate-x-1 transition-transform"></i>
                </a>
            </div>

            <div class="flex flex-col lg:flex-row gap-8">
                <!-- Left: Bar Chart Distribusi Mahasiswa per Tahun Angkatan -->
                <div class="w-full lg:w-7/12 bg-white dark:bg-slate-900 rounded-[2.5rem] border border-slate-100 dark:border-slate-800 p-7 sm:p-10 shadow-2xl shadow-slate-200/50 dark:shadow-none flex flex-col h-[460px]">
                    <div class="flex items-center gap-3 mb-6">
                        <i data-lucide="bar-chart-3" class="w-6 h-6 text-gold"></i>
                        <h3 class="text-sm sm:text-base font-bold text-slate-800 dark:text-slate-100 uppercase tracking-widest">
                            Mahasiswa per Tahun Akademik
                        </h3>
                    </div>
                    <div class="flex-grow min-h-0">
                        <canvas id="tahunBarChart"></canvas>
                    </div>
                </div>

                <!-- Right: Donut Chart Status Akademik -->
                <div class="w-full lg:w-5/12 bg-white dark:bg-slate-900 rounded-[2.5rem] border border-slate-100 dark:border-slate-800 p-7 sm:p-10 shadow-2xl shadow-slate-200/50 dark:shadow-none flex flex-col justify-between h-[460px]">
                    <div class="flex items-center gap-3 mb-4">
                        <i data-lucide="pie-chart" class="w-6 h-6 text-gold"></i>
                        <h3 class="text-sm sm:text-base font-bold text-slate-800 dark:text-slate-100 uppercase tracking-widest">
                            Status Akademik
                        </h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 items-center flex-grow min-h-0">
                        <div class="relative h-48 sm:h-56 flex items-center justify-center">
                            <canvas id="statusDonutChart"></canvas>
                        </div>

                        <div class="space-y-3">
                            <div class="p-4 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-100 dark:border-white/5">
                                <p class="text-[9px] font-black uppercase text-slate-400 tracking-widest mb-0.5">Total Mahasiswa</p>
                                <h4 class="text-2xl font-black text-slate-800 dark:text-white tabular-nums">{{ number_format($stats['total_mahasiswa'], 0, ',', '.') }}</h4>
                            </div>
                            <div class="flex items-center justify-between p-2.5 bg-white dark:bg-slate-900 rounded-xl border border-slate-100 dark:border-white/5">
                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Aktif</span>
                                <span class="text-sm font-black text-[#0A57A6] dark:text-[#8ED3F4] tabular-nums">{{ number_format($statusSummary['aktif'], 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2.5 bg-white dark:bg-slate-900 rounded-xl border border-slate-100 dark:border-white/5">
                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Lulus / Alumni</span>
                                <span class="text-sm font-black text-emerald-600 tabular-nums">{{ number_format($statusSummary['lulus'], 0, ',', '.') }}</span>
                            </div>
                            <div class="flex items-center justify-between p-2.5 bg-[#EAF5FC] dark:bg-sky-900/20 rounded-xl border border-sky-200/60 dark:border-sky-800/30">
                                <span class="flex items-center gap-2 text-[10px] font-bold text-[#0A57A6] dark:text-[#8ED3F4] uppercase tracking-wider">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                    API SIMAK
                                </span>
                                <span class="text-xs font-black text-[#06386F] dark:text-[#8ED3F4]">Terhubung</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- LATEST SYNC UPDATES (JDIH LATEST DOCUMENTS STYLE) -->
    <section id="sinkronisasi" class="py-20 lg:py-24 bg-slate-50/70 dark:bg-slate-900 transition-colors border-t border-slate-100 dark:border-slate-800">
        <div class="max-w-7xl mx-auto px-6 lg:px-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-12 gap-6">
                <div class="max-w-xl text-left">
                    <h2 class="text-3xl lg:text-5xl font-light text-slate-800 dark:text-white mb-4 tracking-tight">
                        Pembaruan <span class="font-bold text-[#eab308]">Terkini</span>
                    </h2>
                    <p class="text-sm lg:text-base text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                        Log sinkronisasi data terbaru antara pangkalan data InformasiData dan API SIMAK V2 UIN Raden Fatah.
                    </p>
                </div>
                <a href="{{ auth()->check() ? route('dashboard') : route('login') }}"
                   class="group inline-flex items-center gap-2 text-sm font-bold uppercase tracking-widest text-slate-400 hover:text-[#0A57A6] transition-colors pb-1 border-b-2 border-transparent hover:border-[#0A57A6]">
                    Masuk ke Panel
                    <i data-lucide="arrow-right" class="w-4 h-4 transform group-hover:translate-x-1 transition-transform"></i>
                </a>
            </div>

            <div class="grid gap-4">
                @forelse($latestSyncs as $sync)
                    @php
                        $isGold = $loop->index % 2 !== 0;
                        $brandColor = $isGold ? '#eab308' : '#0A57A6';
                    @endphp
                    <div class="group relative p-6 sm:p-7 rounded-[2rem] bg-white dark:bg-slate-800/70 border border-slate-100 dark:border-slate-700/60 shadow-sm hover:shadow-xl transition-all duration-500 overflow-hidden"
                         style="border-left: 8px solid {{ $brandColor }};">
                        <div class="relative z-10 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-5 text-left">
                            <div class="flex items-center gap-5 min-w-0">
                                <div class="w-12 h-12 rounded-2xl flex items-center justify-center flex-shrink-0 bg-slate-50 dark:bg-slate-900 shadow-sm border border-slate-100 dark:border-slate-700">
                                    <i data-lucide="refresh-cw" class="w-5 h-5" style="color: {{ $brandColor }};"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2.5 mb-1.5">
                                        <span class="text-[9px] font-black uppercase tracking-widest px-2.5 py-0.5 rounded-md border"
                                              style="color: {{ $brandColor }}; border-color: {{ $brandColor }}40; background-color: {{ $brandColor }}12;">
                                            {{ $sync['jenis_label'] }}
                                        </span>
                                        @if(!empty($sync['filter_tahun']))
                                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">
                                                TAHUN {{ $sync['filter_tahun'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <h4 class="text-sm sm:text-base font-medium text-slate-700 dark:text-slate-200 leading-relaxed">
                                        {{ $sync['ringkasan'] }}
                                    </h4>
                                </div>
                            </div>

                            <div class="flex items-center gap-6 flex-shrink-0 w-full lg:w-auto justify-between lg:justify-end pt-3 lg:pt-0 border-t lg:border-t-0 border-slate-100 dark:border-slate-700">
                                <div class="text-left lg:text-right">
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-[0.2em] mb-0.5">Diperbarui</p>
                                    <p class="text-xs font-bold text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                        {{ $sync['waktu'] }}
                                    </p>
                                </div>
                                <span class="inline-flex items-center gap-1.5 text-[10px] font-black uppercase tracking-[0.18em] text-white py-2.5 px-5 rounded-xl shadow"
                                      style="background-color: {{ $brandColor }};">
                                    {{ number_format($sync['total_diproses'], 0, ',', '.') }} Data
                                </span>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-12 bg-white dark:bg-slate-800 rounded-3xl border border-dashed border-slate-200 dark:border-slate-700">
                        <p class="text-slate-400 text-sm">Belum ada riwayat sinkronisasi terbaru.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <!-- SIGNATURE OVAL / ARCH TOP FOR FOOTER -->
    <div class="relative w-full bg-[#02152e] h-20 md:h-32 transform translate-y-1 border-t border-[#8ED3F4]/10"
         style="border-radius: 50% 50% 0 0 / 100% 100% 0 0; box-shadow: 0 -10px 40px rgba(4,36,74,0.18);">
        <div class="absolute inset-0 bg-cyber opacity-30 pointer-events-none" style="border-radius: 50% 50% 0 0 / 100% 100% 0 0;"></div>
    </div>

    <!-- FOOTER -->
    <footer class="bg-[#02152e] text-white pt-6 pb-10 relative overflow-hidden">
        <div class="absolute inset-0 bg-cyber opacity-30 pointer-events-none"></div>
        <div class="absolute right-0 top-0 w-[450px] h-[450px] bg-[#0096D6]/15 blur-[120px] rounded-full pointer-events-none transform translate-x-1/2 -translate-y-1/2"></div>

        <div class="max-w-7xl mx-auto px-6 relative z-10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-10 mb-12">
                <div class="lg:col-span-5 space-y-4">
                    <div class="flex items-center gap-4">
                        <img src="{{ asset('images/logo.jpg') }}" alt="Logo UIN Raden Fatah" class="h-14 w-14 rounded-2xl object-cover shadow-lg border border-white/15">
                        <div>
                            <h3 class="text-base font-black uppercase tracking-tight">Sistem Informasi Data</h3>
                            <p class="text-[10px] uppercase tracking-[0.25em] text-[#8ED3F4] font-bold">UIN Raden Fatah Palembang</p>
                        </div>
                    </div>
                    <p class="text-sm text-slate-300 leading-relaxed max-w-md">
                        Portal pangkalan data terintegrasi untuk monitoring PMB, distribusi mahasiswa, dan profil program studi yang dikelola oleh PUSTIPD UIN Raden Fatah Palembang.
                    </p>
                </div>

                <div class="lg:col-span-3 space-y-3">
                    <h4 class="text-xs font-black uppercase tracking-[0.2em] text-[#E9B949]">Navigasi Portal</h4>
                    <ul class="space-y-2 text-sm text-slate-300">
                        <li><a href="#home" class="hover:text-[#8ED3F4] transition-colors">Beranda</a></li>
                        <li><a href="#infografis" class="hover:text-[#8ED3F4] transition-colors">Infografis Satu Data</a></li>
                        <li><a href="#fakultas" class="hover:text-[#8ED3F4] transition-colors">Fakultas &amp; Prodi</a></li>
                        <li><a href="#statistik" class="hover:text-[#8ED3F4] transition-colors">Statistik &amp; Matriks</a></li>
                        <li><a href="{{ route('login') }}" class="hover:text-[#8ED3F4] transition-colors">Login Pengelola</a></li>
                    </ul>
                </div>

                <div class="lg:col-span-4 space-y-3">
                    <h4 class="text-xs font-black uppercase tracking-[0.2em] text-[#E9B949]">Ekosistem Digital Kampus</h4>
                    <ul class="space-y-2 text-sm text-slate-300">
                        <li><a href="https://radenfatah.ac.id" target="_blank" rel="noopener" class="hover:text-[#8ED3F4] transition-colors">Website Resmi UIN Raden Fatah</a></li>
                        <li><a href="https://simak.radenfatah.ac.id" target="_blank" rel="noopener" class="hover:text-[#8ED3F4] transition-colors">SIMAK — Sistem Informasi Akademik</a></li>
                        <li><a href="https://jdih.radenfatah.ac.id" target="_blank" rel="noopener" class="hover:text-[#8ED3F4] transition-colors">JDIH — Dokumentasi &amp; Informasi Hukum</a></li>
                        <li><a href="https://ppid.radenfatah.ac.id" target="_blank" rel="noopener" class="hover:text-[#8ED3F4] transition-colors">PPID — Pejabat Pengelola Informasi</a></li>
                    </ul>
                </div>
            </div>

            <div class="pt-6 border-t border-white/10 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-400">
                <span>&copy; {{ date('Y') }} <strong class="text-white">PUSTIPD UIN Raden Fatah Palembang</strong>. All rights reserved.</span>
                <span>Jl. Prof. K. H. Zainal Abidin Fikri No.Km.3, Palembang</span>
            </div>
        </div>
    </footer>

    <script>
        // Render Lucide icons
        lucide.createIcons();

        // Dark mode toggle
        const htmlEl = document.documentElement;
        const themeBtn = document.getElementById('themeToggle');
        const sunIcon = document.getElementById('sunIcon');
        const moonIcon = document.getElementById('moonIcon');

        function applyTheme(dark) {
            htmlEl.classList.toggle('dark', dark);
            sunIcon.classList.toggle('hidden', !dark);
            moonIcon.classList.toggle('hidden', dark);
        }
        applyTheme(localStorage.getItem('data_theme') === 'dark');
        themeBtn?.addEventListener('click', () => {
            const next = !htmlEl.classList.contains('dark');
            localStorage.setItem('data_theme', next ? 'dark' : 'light');
            applyTheme(next);
        });

        // Fullscreen toggle
        document.getElementById('fullscreenToggle')?.addEventListener('click', () => {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen?.();
            } else {
                document.exitFullscreen?.();
            }
        });

        // Unified Hero Search: Otomatis (Fakultas/Prodi + Sekolah/NPSN + Mahasiswa NIM/Nama)
        const heroForm = document.getElementById('heroSearchForm');
        const heroInput = document.getElementById('heroSearchInput');
        const heroHint = document.getElementById('heroSearchHint');
        const heroBtnLabel = document.getElementById('heroSearchBtnLabel');
        const modePills = Array.from(document.querySelectorAll('.search-mode-pill'));
        const cards = Array.from(document.querySelectorAll('[data-faculty-card]'));
        const sekolahRows = Array.from(document.querySelectorAll('[data-sekolah-row]'));
        const provinsiRows = Array.from(document.querySelectorAll('[data-provinsi-row]'));
        const kabupatenRows = Array.from(document.querySelectorAll('[data-kabupaten-row]'));
        const sekolahTabBtns = Array.from(document.querySelectorAll('.sekolah-tab-btn'));
        const sekolahPanels = Array.from(document.querySelectorAll('[data-sekolah-panel]'));
        const sekolahSectionSearch = document.getElementById('sekolahSectionSearch');

        sekolahTabBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const target = btn.getAttribute('data-sekolah-tab');
                sekolahTabBtns.forEach(b => {
                    const active = b.getAttribute('data-sekolah-tab') === target;
                    b.style.backgroundColor = active ? '#0A57A6' : '#ffffff';
                    b.style.color = active ? '#ffffff' : '#04244A';
                    b.classList.toggle('shadow-sm', active);
                });
                sekolahPanels.forEach(p => {
                    p.classList.toggle('hidden', p.getAttribute('data-sekolah-panel') !== target);
                });
            });
        });
        const sekolahFilterBadge = document.getElementById('sekolahFilterBadge');
        const sekolahEmptyState = document.getElementById('sekolahEmptyState');
        const emptyState = document.getElementById('facultyEmptyState');
        const filterBadge = document.getElementById('facultyFilterBadge');
        const fallbackMhsLink = document.getElementById('facultyFallbackMahasiswaLink');
        const fallbackMhsText = document.getElementById('facultyFallbackMahasiswaText');
        const pencarianBaseUrl = heroForm?.getAttribute('data-pencarian-url') || '/pencarian';

        let searchMode = 'auto';

        function isNimPattern(raw) {
            return /^[A-Za-z0-9._-]{5,30}$/.test(raw) && /\d{4,}/.test(raw);
        }

        function countSekolahMatches(qLower) {
            if (!qLower) return sekolahRows.length;
            return sekolahRows.filter(r => (r.getAttribute('data-search') || '').includes(qLower)).length;
        }

        function filterSekolah(queryRaw, scrollToSection = false) {
            const raw = (queryRaw || '').trim();
            const q = raw.toLowerCase();
            let visible = 0;
            sekolahRows.forEach(row => {
                const hay = row.getAttribute('data-search') || '';
                const match = q === '' || hay.includes(q);
                row.classList.toggle('hidden', !match);
                if (match) visible++;
            });
            provinsiRows.forEach(row => {
                const hay = row.getAttribute('data-search') || '';
                row.classList.toggle('hidden', q !== '' && !hay.includes(q));
            });
            kabupatenRows.forEach(row => {
                const hay = row.getAttribute('data-search') || '';
                row.classList.toggle('hidden', q !== '' && !hay.includes(q));
            });
            sekolahEmptyState?.classList.toggle('hidden', visible > 0 || sekolahRows.length === 0);
            if (sekolahFilterBadge) {
                if (q !== '') {
                    sekolahFilterBadge.textContent = `Filter: "${raw}" (${visible} sekolah)`;
                    sekolahFilterBadge.classList.remove('hidden');
                } else {
                    sekolahFilterBadge.classList.add('hidden');
                }
            }
            if (sekolahSectionSearch && sekolahSectionSearch.value !== raw) {
                sekolahSectionSearch.value = raw;
            }
            if (scrollToSection) {
                scrollToAnchor('#sekolah');
            }
            return visible;
        }

        sekolahSectionSearch?.addEventListener('input', () => {
            filterSekolah(sekolahSectionSearch.value, false);
        });

        function setSearchMode(mode) {
            searchMode = mode;
            modePills.forEach(btn => {
                const active = btn.getAttribute('data-search-mode') === mode;
                btn.classList.toggle('bg-[#0A57A6]', active);
                btn.classList.toggle('text-white', active);
                btn.classList.toggle('shadow-sm', active);
                btn.classList.toggle('bg-white', !active);
                btn.classList.toggle('dark:bg-slate-800', !active);
                btn.classList.toggle('text-slate-600', !active);
                btn.classList.toggle('dark:text-slate-300', !active);
                btn.classList.toggle('border', !active);
                btn.classList.toggle('border-slate-200', !active);
                btn.classList.toggle('dark:border-slate-700', !active);
            });

            if (mode === 'mahasiswa') {
                heroInput.placeholder = 'Ketik NIM lengkap atau Nama mahasiswa...';
                heroBtnLabel.textContent = 'CARI MAHASISWA';
                resetFacultyFilter();
                filterSekolah('', false);
            } else if (mode === 'sekolah') {
                heroInput.placeholder = 'Ketik nama sekolah atau NPSN (mis. MAN 1, 10648909)...';
                heroBtnLabel.textContent = 'CARI SEKOLAH';
                resetFacultyFilter();
                filterSekolah(heroInput.value, false);
            } else if (mode === 'fakultas') {
                heroInput.placeholder = 'Cari fakultas atau program studi (mis. Syariah, Kedokteran, S2)...';
                heroBtnLabel.textContent = 'CARI';
                filterFaculties(false);
            } else {
                heroInput.placeholder = 'Cari fakultas, prodi, sekolah/NPSN, NIM, atau nama...';
                heroBtnLabel.textContent = 'CARI';
                filterFaculties(false);
                filterSekolah(heroInput.value, false);
            }
            updateSearchHint();
        }

        function resetFacultyFilter() {
            cards.forEach(card => card.classList.remove('hidden'));
            emptyState?.classList.add('hidden');
            filterBadge?.classList.add('hidden');
        }

        function countFacultyMatches(qLower) {
            if (!qLower) return cards.length;
            return cards.filter(c => (c.getAttribute('data-search') || '').includes(qLower)).length;
        }

        function updateSearchHint() {
            if (!heroHint) return;
            const raw = (heroInput?.value || '').trim();
            if (!raw) {
                heroHint.classList.add('hidden');
                heroHint.textContent = '';
                return;
            }
            const qLower = raw.toLowerCase();
            if (searchMode === 'mahasiswa') {
                heroHint.textContent = 'Tekan Enter atau klik Cari Mahasiswa untuk membuka hasil pencarian.';
                heroHint.classList.remove('hidden');
                return;
            }
            if (searchMode === 'sekolah') {
                const cntSk = countSekolahMatches(qLower);
                heroHint.textContent = cntSk > 0
                    ? `🏫 Ditemukan ${cntSk} sekolah cocok — tekan Enter atau klik Cari Sekolah untuk melihat daftar.`
                    : `🏫 Tidak ditemukan di Top Sekolah — coba kata kunci lain atau nomor NPSN.`;
                heroHint.classList.remove('hidden');
                return;
            }
            if (searchMode === 'auto') {
                const cntSk = countSekolahMatches(qLower);
                const cntFak = countFacultyMatches(qLower);
                if (cntSk > 0 && cntFak === 0) {
                    heroHint.textContent = `🏫 Ditemukan ${cntSk} sekolah cocok (Nama/NPSN) — tekan Enter untuk melihat bagian Sekolah Asal.`;
                    heroHint.classList.remove('hidden');
                    return;
                }
                if (isNimPattern(raw)) {
                    heroHint.textContent = '🎓 Terdeteksi format NIM — tekan Enter atau klik Cari untuk langsung melihat detail mahasiswa.';
                    heroHint.classList.remove('hidden');
                    return;
                }
                if (cntFak === 0 && cntSk === 0) {
                    heroHint.textContent = `🎓 Tidak ada fakultas/sekolah "${raw}" — tekan Enter atau klik Cari untuk mencari mahasiswa bernama "${raw}".`;
                    heroHint.classList.remove('hidden');
                    return;
                }
            }
            heroHint.classList.add('hidden');
        }

        function filterFaculties(scrollToSection = false) {
            const raw = (heroInput.value || '').trim();
            const q = raw.toLowerCase();
            let visible = 0;
            cards.forEach(card => {
                const hay = card.getAttribute('data-search') || '';
                const match = q === '' || hay.includes(q);
                card.classList.toggle('hidden', !match);
                if (match) visible++;
            });
            emptyState?.classList.toggle('hidden', visible > 0);
            if (fallbackMhsLink && fallbackMhsText && raw !== '') {
                fallbackMhsLink.href = `${pencarianBaseUrl}?q=${encodeURIComponent(raw)}`;
                fallbackMhsText.textContent = `Cari "${raw}" di Pencarian Mahasiswa`;
            }
            if (q !== '') {
                filterBadge.textContent = `Filter: "${raw}" (${visible} fakultas)`;
                filterBadge.classList.remove('hidden');
            } else {
                filterBadge.classList.add('hidden');
            }
            if (scrollToSection) {
                scrollToAnchor('#fakultas');
            }
            return visible;
        }

        modePills.forEach(btn => {
            btn.addEventListener('click', () => {
                setSearchMode(btn.getAttribute('data-search-mode') || 'auto');
                heroInput?.focus();
            });
        });

        heroInput?.addEventListener('input', () => {
            if (searchMode === 'sekolah') {
                filterSekolah(heroInput.value, false);
            } else if (searchMode === 'fakultas') {
                filterFaculties(false);
            } else if (searchMode === 'auto') {
                filterFaculties(false);
                filterSekolah(heroInput.value, false);
            }
            updateSearchHint();
        });

        heroForm?.addEventListener('submit', (e) => {
            e.preventDefault();
            const raw = (heroInput?.value || '').trim();

            if (searchMode === 'mahasiswa') {
                window.location.href = raw ? `${pencarianBaseUrl}?q=${encodeURIComponent(raw)}` : pencarianBaseUrl;
                return;
            }

            if (searchMode === 'sekolah') {
                filterSekolah(raw, true);
                return;
            }

            if (searchMode === 'fakultas') {
                filterFaculties(true);
                return;
            }

            // Mode Otomatis:
            if (raw === '') {
                filterFaculties(true);
                return;
            }
            const visibleSk = filterSekolah(raw, false);
            const visibleFak = filterFaculties(false);
            if (visibleSk > 0 && visibleFak === 0) {
                scrollToAnchor('#sekolah');
                return;
            }
            if (isNimPattern(raw)) {
                window.location.href = `${pencarianBaseUrl}?q=${encodeURIComponent(raw)}`;
                return;
            }
            if (visibleFak > 0) {
                scrollToAnchor('#fakultas');
            } else {
                window.location.href = `${pencarianBaseUrl}?q=${encodeURIComponent(raw)}`;
            }
        });

        // Pertahankan posisi section (#hash) saat ganti Filter Periode di sticky bar
        const portalFilterForm = document.getElementById('portalFilterForm');
        portalFilterForm?.addEventListener('submit', () => {
            if (window.location.hash) {
                portalFilterForm.action = "{{ route('beranda') }}" + window.location.hash;
            }
        });
        portalFilterForm?.querySelectorAll('select').forEach(sel => {
            sel.onchange = () => {
                if (window.location.hash) {
                    portalFilterForm.action = "{{ route('beranda') }}" + window.location.hash;
                }
                portalFilterForm.submit();
            };
        });
        if (window.location.hash && document.querySelector(window.location.hash)) {
            setTimeout(() => scrollToAnchor(window.location.hash), 120);
        }

        // Pixel-perfect smooth scroll tepat di bawah sticky header
        function scrollToAnchor(hash) {
            const target = document.querySelector(hash);
            if (!target) return;
            const header = document.querySelector('header');
            const offset = header ? header.getBoundingClientRect().height : 0;
            const top = target.getBoundingClientRect().top + window.scrollY - offset;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        }

        document.querySelectorAll('a[href^="#"]').forEach(link => {
            link.addEventListener('click', (e) => {
                const hash = link.getAttribute('href');
                if (hash && hash.length > 1 && document.querySelector(hash)) {
                    e.preventDefault();
                    scrollToAnchor(hash);
                    history.replaceState(null, '', hash);
                }
            });
        });

        // Chart.js: Bar Chart Mahasiswa per Tahun Akademik
        const tahunLabels = @json($tahunChart['labels']);
        const tahunValues = @json($tahunChart['values']);
        const barCtx = document.getElementById('tahunBarChart');
        if (barCtx && tahunLabels.length) {
            new Chart(barCtx, {
                type: 'bar',
                data: {
                    labels: tahunLabels,
                    datasets: [{
                        label: 'Jumlah Mahasiswa',
                        data: tahunValues,
                        backgroundColor: tahunLabels.map((_, i) => i % 2 === 0 ? '#0A57A6' : '#E9B949'),
                        borderRadius: 12,
                        maxBarThickness: 44,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(148,163,184,0.15)' },
                            ticks: { color: '#64748b' }
                        },
                        x: {
                            grid: { display: false },
                            ticks: { color: '#64748b', font: { weight: 'bold' } }
                        }
                    }
                }
            });
        }

        // Chart.js: Donut Chart Status Akademik
        const statusLabels = @json($statusChart['labels']);
        const statusValues = @json($statusChart['values']);
        const donutCtx = document.getElementById('statusDonutChart');
        if (donutCtx && statusLabels.length) {
            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: statusLabels,
                    datasets: [{
                        data: statusValues,
                        backgroundColor: ['#0A57A6', '#E9B949', '#0096D6', '#10b981', '#ef4444', '#64748b'],
                        borderWidth: 0,
                        hoverOffset: 8,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: { display: false }
                    }
                }
            });
        }
    </script>
</body>
</html>
