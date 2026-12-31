<div class="py-6 px-4 sm:px-6 lg:px-8 max-w-6xl mx-auto" x-data="{ activeMainTab: 'overview' }">

    {{-- Header (selaras dengan /beranda #04244A + #E9B949) --}}
    <div class="bg-uin-cyber rounded-3xl p-6 sm:p-7 mb-5 text-white shadow-lg flex items-center justify-between flex-wrap gap-4 overflow-hidden">
        <div class="relative z-10">
            <div class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.22em] mb-1.5" style="color: #8ED3F4;">
                <span class="w-2 h-2 rounded-full" style="background-color: #E9B949;"></span>
                Satu Data Terpadu · UIN Raden Fatah Palembang
            </div>
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                Dashboard <span style="color: #E9B949;">Akademik</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 mt-1">Rekapitulasi status akademik &amp; pencarian mahasiswa langsung dari API SIMAK V2.</p>
        </div>
    </div>

    {{-- Flash --}}
    @if(session('success'))
    <div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-800 rounded-lg text-sm flex items-center gap-2">
        ✅ {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm flex items-center gap-2">
        ⚠️ {{ session('error') }}
    </div>
    @endif

    {{-- ── Sticky Bar: Navigation Tabs + Filter Tahun Akademik (tetap muncul saat di-scroll) ── --}}
    <div class="rounded-2xl p-3 mb-6 shadow-sm border flex flex-wrap items-center justify-between gap-3"
         style="position: sticky; top: 108px; z-index: 30; background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(12px); border-color: rgba(10,87,166,0.16);">
        <div class="flex flex-wrap gap-1 p-1 rounded-xl border" style="background-color: #EAF5FC; border-color: rgba(10,87,166,0.12);">
            <button @click="activeMainTab = 'overview'; setTimeout(() => renderChartsWhenReady(), 100)"
                :style="activeMainTab === 'overview' ? 'background-color: #0A57A6; color: #ffffff;' : 'color: #04244A;'"
                class="px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200">
                Ringkasan (Overview)
            </button>
            <button @click="activeMainTab = 'asing'; setTimeout(() => renderAsingChartsFromDOM(), 100)"
                :style="activeMainTab === 'asing' ? 'background-color: #0A57A6; color: #ffffff;' : 'color: #04244A;'"
                class="px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200">
                Mahasiswa Asing
            </button>
            <button @click="activeMainTab = 'tabel'"
                :style="activeMainTab === 'tabel' ? 'background-color: #0A57A6; color: #ffffff;' : 'color: #04244A;'"
                class="px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-all duration-200">
                Pencarian Mahasiswa
            </button>
        </div>

        <div class="flex items-center gap-2">
            <span class="text-[11px] font-bold uppercase tracking-wider hidden sm:inline" style="color: #0A57A6;">Periode:</span>
            <select wire:model.live="filterTahunId"
                class="rounded-xl pl-3.5 pr-9 py-2 text-xs sm:text-sm font-bold focus:outline-none shadow-sm border"
                style="background-color: #EAF5FC; color: #04244A; border-color: rgba(10,87,166,0.22);">
                <option value="">📅 Semua Tahun (20201–20261)</option>
                @foreach($tahunList as $t)
                <option value="{{ $t->id }}">Tahun {{ $t->tahun }}</option>
                @endforeach
            </select>
        </div>
    </div>

    {{-- ── TAB 1: OVERVIEW ─────────────────────────────────────────────── --}}
    <div x-show="activeMainTab === 'overview'" x-transition.opacity>

    @if(!empty($stats['periode_banner']))
    <div class="mb-4 px-4 py-2.5 rounded-xl text-xs font-medium border flex items-center gap-2"
         style="background-color: #EAF5FC; border-color: rgba(10,87,166,0.18); color: #04244A;">
        <span>ℹ️</span>
        <span>{{ $stats['periode_banner'] }}</span>
    </div>
    @endif

    {{-- ══════════════════ STAT CARDS (3x3 Grid = 9 Kartu) ══════════════════ --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
        @php
        $cards = [
            ['label' => 'Mahasiswa Baru',    'sub' => $stats['mahasiswa_baru_label'] ?? null, 'note' => null,                                 'value' => $stats['mahasiswa_baru'] ?? 0, 'icon' => '✨', 'accent' => '#0A57A6', 'soft' => '#EAF5FC', 'highlight' => false],
            ['label' => 'Mahasiswa Aktif',   'sub' => null,                                   'note' => $stats['aktif_periode_label'] ?? null, 'value' => $stats['aktif'],                'icon' => '🎓', 'accent' => '#059669', 'soft' => '#ECFDF5', 'highlight' => false],
            ['label' => 'Tidak Ber-KHS',     'sub' => null,                                   'note' => $stats['tidak_berkhs_label'] ?? null,  'value' => $stats['tidak_berkhs'] ?? 0,   'icon' => '📋', 'accent' => '#0284C7', 'soft' => '#F0F9FF', 'highlight' => false],
            ['label' => 'Stop Out',          'sub' => null,                                   'note' => 'Cuti / Non-Aktif sementara',          'value' => $stats['stop_out'],             'icon' => '⏸️', 'accent' => '#D97706', 'soft' => '#FFFBEB', 'highlight' => false],
            ['label' => 'Drop Out',          'sub' => null,                                   'note' => 'Dikeluarkan (DO)',                    'value' => $stats['drop_out'],             'icon' => '❌', 'accent' => '#DC2626', 'soft' => '#FEF2F2', 'highlight' => false],
            ['label' => 'Lulus / Alumni',    'sub' => null,                                   'note' => 'Berstatus Lulus (L)',                 'value' => $stats['lulus'],                'icon' => '🏆', 'accent' => '#2563EB', 'soft' => '#EFF6FF', 'highlight' => false],
            ['label' => 'Mengundurkan Diri', 'sub' => null,                                   'note' => 'Status Undur Diri (MN/K)',            'value' => $stats['undur_diri'],           'icon' => '🚪', 'accent' => '#7C3AED', 'soft' => '#F5F3FF', 'highlight' => false],
            ['label' => 'Meninggal Dunia',   'sub' => null,                                   'note' => 'Status Wafat (W/M)',                  'value' => $stats['meninggal'],            'icon' => '⚰️', 'accent' => '#475569', 'soft' => '#F1F5F9', 'highlight' => false],
            ['label' => 'Total Mahasiswa',   'sub' => null,                                   'note' => $stats['total_periode_label'] ?? null, 'value' => $stats['total'],                'icon' => '👥', 'accent' => '#04244A', 'soft' => '#EAF5FC', 'highlight' => true],
        ];
        @endphp
        @foreach($cards as $card)
        @php
            $pct = $stats['total'] > 0 ? min(100, round($card['value'] / $stats['total'] * 100, 1)) : 0;
            $barWidth = $card['value'] > 0 ? max(3, round($pct)) : 0;
        @endphp
        <div class="rounded-2xl p-5 flex flex-col justify-between gap-3 transition-all duration-200 hover:shadow-md"
             style="background: {{ $card['highlight'] ? 'linear-gradient(135deg, #04244A 0%, #0A57A6 100%)' : 'linear-gradient(180deg, ' . $card['soft'] . ' 0%, #ffffff 55%)' }};
                    border: 1px solid {{ $card['highlight'] ? '#0A57A6' : $card['accent'] . '33' }};
                    border-top: 4px solid {{ $card['highlight'] ? '#E9B949' : $card['accent'] }};
                    box-shadow: 0 2px 10px -4px rgba(4, 36, 74, 0.08);">
            {{-- Baris Atas: Ikon + Judul + Badge Persentase --}}
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex items-center justify-center rounded-xl shrink-0"
                         style="width: 40px; height: 40px; background-color: {{ $card['highlight'] ? 'rgba(255,255,255,0.14)' : '#ffffff' }}; border: 1px solid {{ $card['highlight'] ? 'rgba(233,185,73,0.4)' : $card['accent'] . '28' }}; font-size: 1.2rem;">
                        {{ $card['icon'] }}
                    </div>
                    <p class="font-bold leading-tight truncate"
                       style="font-size: 0.92rem; color: {{ $card['highlight'] ? '#ffffff' : '#04244A' }};">
                        {{ $card['label'] }}
                    </p>
                </div>
                @if($stats['total'] > 0 && ! $card['sub'])
                    <span class="rounded-full font-bold tabular-nums shrink-0"
                          style="font-size: 0.72rem; padding: 3px 9px;
                                 background-color: {{ $card['highlight'] ? '#E9B949' : $card['soft'] }};
                                 color: {{ $card['highlight'] ? '#04244A' : $card['accent'] }};
                                 border: 1px solid {{ $card['highlight'] ? '#E9B949' : $card['accent'] . '30' }};">
                        {{ $pct }}%
                    </span>
                @endif
            </div>

            {{-- Angka Utama --}}
            <div class="font-extrabold tabular-nums tracking-tight leading-none"
                 style="font-size: 2rem; color: {{ $card['highlight'] ? '#E9B949' : $card['accent'] }};">
                {{ number_format($card['value'], 0, ',', '.') }}
            </div>

            {{-- Progress Bar Berwarna + Keterangan --}}
            <div class="space-y-1.5">
                @if($stats['total'] > 0)
                <div class="w-full rounded-full overflow-hidden"
                     style="height: 6px; background-color: {{ $card['highlight'] ? 'rgba(255,255,255,0.18)' : '#e2e8f0' }};">
                    <div class="h-full rounded-full transition-all duration-500"
                         style="width: {{ $barWidth }}%; background-color: {{ $card['highlight'] ? '#E9B949' : $card['accent'] }};">
                    </div>
                </div>
                @endif
                <p class="font-medium leading-snug"
                   style="font-size: 0.76rem; color: {{ $card['highlight'] ? '#cbd5e1' : '#475569' }};">
                    {{ $card['sub'] ?: ($card['note'] ?: ($pct . '% dari total')) }}
                </p>
            </div>
        </div>
        @endforeach
    </div>

    {{-- ══════════════════ CHARTS ══════════════════ --}}
    <div id="mhs-chart-data"
        data-per-prodi='@json($perProdi)'
        data-status-dist='@json($statusDist)'
        data-tren-tahunan='@json($trenTahunan)'
        data-komposisi-jalur='@json($komposisiJalur)'
        style="display:none"></div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-8">
        {{-- Bar chart: per Prodi --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h3 class="text-xs font-semibold text-gray-700 mb-3">📊 Mahasiswa Aktif per Prodi</h3>
            <div class="relative h-56" wire:ignore>
                <canvas id="chartProdi"></canvas>
            </div>
        </div>

        {{-- Donut: per Status --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h3 class="text-xs font-semibold text-gray-700 mb-3">🍩 Distribusi Status</h3>
            <div class="relative h-56" wire:ignore>
                <canvas id="chartStatus"></canvas>
            </div>
        </div>

        {{-- Tren Tahunan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h3 class="text-xs font-semibold text-gray-700 mb-3">📈 Tren Tahunan</h3>
            <div class="relative h-56" wire:ignore>
                <canvas id="chartTrenTahunan"></canvas>
            </div>
        </div>

        {{-- Komposisi Jalur --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h3 class="text-xs font-semibold text-gray-700 mb-3">🛤️ Komposisi Jalur</h3>
            <div class="relative h-56" wire:ignore>
                <canvas id="chartKomposisiJalur"></canvas>
            </div>
        </div>
    </div>

    </div>

    {{-- ── TAB 2: MAHASISWA ASING ──────────────────────────────────────── --}}
    <div x-show="activeMainTab === 'asing'" x-transition.opacity style="display: none;">

    {{-- ══════════════════ MAHASISWA ASING ══════════════════ --}}
    <div class="mb-8">
        <div class="flex items-center gap-2 mb-4">
            <span class="text-xl">🌏</span>
            <div>
                <h2 class="text-base font-bold text-gray-800">Mahasiswa Asing</h2>
                <p class="text-xs text-gray-500">Mahasiswa dengan kewarganegaraan non-Indonesia</p>
            </div>
        </div>

        {{-- KPI Asing --}}
        <div class="grid gap-3 mb-5" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            @php
            $asingCards = [
                ['label'=>'Total Mahasiswa Asing', 'value'=>number_format($statsAsing['total']), 'icon'=>'🌍', 'text'=>'text-indigo-700', 'border'=>'border-indigo-100'],
                ['label'=>'Aktif saat ini',         'value'=>number_format($statsAsing['aktif']), 'icon'=>'✅', 'text'=>'text-green-700',  'border'=>'border-green-100'],
                ['label'=>'Asal Negara',            'value'=>number_format($statsAsing['negara']),'icon'=>'🗺️', 'text'=>'text-blue-700',   'border'=>'border-blue-100'],
            ];
            @endphp
            @foreach($asingCards as $ac)
            <div class="bg-white rounded-xl border {{ $ac['border'] }} shadow-sm p-3 flex flex-col gap-1">
                <div class="flex items-center justify-between">
                    <span class="text-lg">{{ $ac['icon'] }}</span>
                    <span class="text-xl font-bold {{ $ac['text'] }}">{{ $ac['value'] }}</span>
                </div>
                <p class="text-xs font-medium text-gray-500 mt-0.5">{{ $ac['label'] }}</p>
            </div>
            @endforeach
        </div>

        @if($statsAsing['total'] === 0)
        <div class="bg-white rounded-xl border border-dashed border-gray-200 p-10 text-center">
            <div class="text-4xl mb-3">🌏</div>
            <p class="text-gray-500 font-medium">Belum ada data mahasiswa asing</p>
            <p class="text-gray-400 text-sm mt-1">Data akan tampil setelah mahasiswa dengan kewarganegaraan non-Indonesia diimport ke sistem.</p>
        </div>
        @else
        <div id="asing-chart-data"
            data-per-negara='@json($asingPerNegara)'
            data-per-prodi='@json($asingPerProdi)'
            data-per-jalur='@json($asingPerJalur)'
            data-per-tahun='@json($asingPerTahun)'
            style="display:none"></div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <h3 class="text-xs font-semibold text-gray-700 mb-3">🗺️ Sebaran Asal Negara</h3>
                <div class="relative h-48">
                    <canvas id="chartAsingNegara"></canvas>
                </div>
            </div>
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4" x-data="{ tab: 'S1' }">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-semibold text-gray-700">🎓 Sebaran per Program Studi (Top 10)</h3>
                    <div class="flex space-x-1 bg-gray-100 p-0.5 rounded-lg">
                        <button @click="tab = 'S1'; window.renderAsingProdiChart('S1')" :class="tab === 'S1' ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500 hover:text-gray-700'" class="px-2 py-1 text-[10px] font-medium rounded-md transition">S1</button>
                        <button @click="tab = 'S2'; window.renderAsingProdiChart('S2')" :class="tab === 'S2' ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500 hover:text-gray-700'" class="px-2 py-1 text-[10px] font-medium rounded-md transition">S2</button>
                        <button @click="tab = 'S3'; window.renderAsingProdiChart('S3')" :class="tab === 'S3' ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500 hover:text-gray-700'" class="px-2 py-1 text-[10px] font-medium rounded-md transition">S3</button>
                    </div>
                </div>
                <div class="relative h-48">
                    <canvas id="chartAsingProdi"></canvas>
                </div>
            </div>
        </div>
        <div class="grid grid-cols-1 gap-5">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <h3 class="text-xs font-semibold text-gray-700 mb-3">📈 Tren Mahasiswa Asing per Tahun Masuk</h3>
                <div class="relative h-48">
                    <canvas id="chartAsingTahun"></canvas>
                </div>
            </div>
        </div>
        @endif
    </div>
    </div>

    {{-- ── TAB 3: PENCARIAN MAHASISWA (Ringan: indeks NIM & Nama + live SIMAK) ── --}}
    <div x-show="activeMainTab === 'tabel'" x-transition.opacity style="display: none;">
        <livewire:akademik.simak-cari-mahasiswa :embedded="true" />
    </div>

</div>

{{-- Chart.js --}}
<script>
// Helper: baca data chart dari DOM attribute yang di-embed server
function renderChartsFromDOM() {
    const dataEl = document.getElementById('mhs-chart-data');
    if (!dataEl) return;
    const perProdi   = JSON.parse(dataEl.dataset.perProdi   || '{}');
    const statusDist = JSON.parse(dataEl.dataset.statusDist || '[]');
    const trenTahunan = JSON.parse(dataEl.dataset.trenTahunan || '{}');
    const komposisiJalur = JSON.parse(dataEl.dataset.komposisiJalur || '{}');
    renderCharts(perProdi, statusDist, trenTahunan, komposisiJalur);
}

function renderCharts(perProdi, statusDist, trenTahunan, komposisiJalur) {
    // Palette warna UIN Raden Fatah (selaras dengan /beranda)
    const barPalette = [
        '#0A57A6', '#E9B949', '#0096D6', '#04244A', '#10B981',
        '#38BDF8', '#D97706', '#1E40AF', '#0F766E', '#64748B',
        '#0284C7', '#CA8A04', '#1D4ED8', '#0D9488', '#475569'
    ];

    // ── Bar chart: per Prodi ─────────────────────────────────────────────
    const prodiEl = document.getElementById('chartProdi');
    if (prodiEl) {
        const oldProdi = Chart.getChart(prodiEl);
        if (oldProdi) oldProdi.destroy();

        const labels = Object.keys(perProdi);
        const values = Object.values(perProdi);

        if (labels.length > 0) {
            new Chart(prodiEl, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Mahasiswa Aktif',
                        data: values,
                        backgroundColor: barPalette.slice(0, labels.length).map(c => c + 'CC'),
                        borderColor: barPalette.slice(0, labels.length),
                        borderWidth: 1,
                        borderRadius: 4,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: 'y',
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.04)' }, ticks: { font: { size: 9 } } },
                        y: { ticks: { font: { size: 9 } } }
                    }
                }
            });
        }
    }

    // ── Donut chart: per Status ──────────────────────────────────────────
    try {
        const statusEl = document.getElementById('chartStatus');
        if (statusEl) {
            const oldStatus = Chart.getChart(statusEl);
            if (oldStatus) oldStatus.destroy();

            const nonZero = (Array.isArray(statusDist) ? statusDist : []).filter(d => Number(d[1]) > 0);
            if (nonZero.length > 0) {
                new Chart(statusEl, {
                    type: 'doughnut',
                    data: {
                        labels: nonZero.map(d => `${d[0]} (${Number(d[1]).toLocaleString('id-ID')})`),
                        datasets: [{
                            data: nonZero.map(d => Number(d[1])),
                            backgroundColor: nonZero.map(d => d[2]),
                            borderWidth: 2,
                            borderColor: '#fff',
                            hoverOffset: 4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'right', labels: { font: { size: 10 }, boxWidth: 10 } },
                        }
                    }
                });
            }
        }
    } catch (e) { console.error('chartStatus error:', e); }

    // ── Chart 3: Tren Tahunan ─────────────────────────────────────────────
    try {
        const trenEl = document.getElementById('chartTrenTahunan');
        if (trenEl && trenTahunan && Array.isArray(trenTahunan.labels) && trenTahunan.labels.length > 0) {
            const oldTren = Chart.getChart(trenEl);
            if (oldTren) oldTren.destroy();

            new Chart(trenEl, {
                type: 'line',
                data: {
                    labels: trenTahunan.labels,
                    datasets: [
                        { label: 'Aktif', data: trenTahunan.aktif, borderColor: '#10B981', backgroundColor: 'rgba(16,185,129,0.12)', fill: true, tension: 0.3 },
                        { label: 'Lulus', data: trenTahunan.lulus, borderColor: '#0A57A6', backgroundColor: 'rgba(10,87,166,0.12)', fill: true, tension: 0.3 },
                        { label: 'Drop Out', data: trenTahunan.do, borderColor: '#EF4444', backgroundColor: 'rgba(239,68,68,0.1)', fill: true, tension: 0.3 },
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'top', labels: { font: { size: 10 }, boxWidth: 10 } } },
                    scales: {
                        x: { ticks: { font: { size: 10 } } },
                        y: { beginAtZero: true, ticks: { font: { size: 10 } } }
                    }
                }
            });
        }
    } catch (e) { console.error('chartTrenTahunan error:', e); }

    // ── Chart 4: Komposisi Jalur (Donut) ──────────────────────────────────
    try {
        const jalurEl = document.getElementById('chartKomposisiJalur');
        if (jalurEl && komposisiJalur && Array.isArray(komposisiJalur.labels) && komposisiJalur.labels.length > 0) {
            const oldJalur = Chart.getChart(jalurEl);
            if (oldJalur) oldJalur.destroy();

            new Chart(jalurEl, {
                type: 'doughnut',
                data: {
                    labels: komposisiJalur.labels.map((lbl, i) => `${lbl} (${Number(komposisiJalur.data[i] || 0).toLocaleString('id-ID')})`),
                    datasets: [{
                        data: komposisiJalur.data,
                        backgroundColor: barPalette.slice(0, komposisiJalur.labels.length).map(c => c + 'CC'),
                        borderColor: barPalette.slice(0, komposisiJalur.labels.length),
                        borderWidth: 1,
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'right', labels: { font: { size: 10 }, boxWidth: 10 } }
                    }
                }
            });
        }
    } catch (e) { console.error('chartKomposisiJalur error:', e); }
}

// ── Render via DOM data (tidak bergantung pada timing event) ─────────────
function renderChartsWhenReady() {
    requestAnimationFrame(() => {
        renderChartsFromDOM();
    });
}

// Selalu render dari #mhs-chart-data saat load awal, navigasi, & setiap kali Livewire selesai update (ganti PERIODE)
document.addEventListener('DOMContentLoaded', renderChartsWhenReady);
document.addEventListener('livewire:navigated', renderChartsWhenReady);
function bindLivewireChartHook() {
    if (window.__mhsChartHookBound || !window.Livewire) return;
    window.__mhsChartHookBound = true;
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => {
            setTimeout(() => {
                renderChartsFromDOM();
                renderAsingChartsFromDOM();
            }, 100);
        });
    });
}
bindLivewireChartHook();
document.addEventListener('livewire:init', bindLivewireChartHook);
setTimeout(renderChartsWhenReady, 100);

// Backup: filter berubah → Livewire dispatch chartsUpdated → re-render
window.addEventListener('chartsUpdated', event => {
    const d = event.detail;
    const payload = Array.isArray(d) ? d[0] : d;
    setTimeout(() => {
        renderCharts(payload.perProdi ?? {}, payload.statusDist ?? [], payload.trenTahunan ?? {}, payload.komposisiJalur ?? {});
        renderAsingCharts(
            payload.asingPerNegara ?? {},
            payload.asingPerProdi  ?? {},
            payload.asingPerJalur  ?? {},
            payload.asingPerTahun  ?? {}
        );
    }, 80);
});

// ── Mahasiswa Asing Charts ────────────────────────────────────────────────
function renderAsingChartsFromDOM() {
    const el = document.getElementById('asing-chart-data');
    if (!el) return;
    renderAsingCharts(
        JSON.parse(el.dataset.perNegara || '{}'),
        JSON.parse(el.dataset.perProdi  || '{}'),
        JSON.parse(el.dataset.perJalur  || '{}'),
        JSON.parse(el.dataset.perTahun  || '{}')
    );
}

function renderAsingCharts(perNegara, perProdi, perJalur, perTahun) {
    const palette = [
        '#6366F1','#8B5CF6','#EC4899','#EF4444','#F59E0B',
        '#10B981','#3B82F6','#14B8A6','#F97316','#84CC16',
        '#06B6D4','#A855F7','#E11D48','#D97706','#059669'
    ];

    // Doughnut: Per Negara
    const negaraEl = document.getElementById('chartAsingNegara');
    if (negaraEl && Object.keys(perNegara).length) {
        const old = Chart.getChart(negaraEl); if (old) old.destroy();
        new Chart(negaraEl, {
            type: 'doughnut',
            data: {
                labels: Object.keys(perNegara),
                datasets: [{ data: Object.values(perNegara), backgroundColor: palette, borderWidth: 2 }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false,
                plugins: { legend: { position: 'right', labels: { font: { size: 9 }, boxWidth: 10 } } } 
            }
        });
    }

    // Horizontal Bar: Per Prodi
    window.asingProdiData = perProdi;
    if(!window.currentAsingProdiTab) window.currentAsingProdiTab = 'S1';
    window.renderAsingProdiChart = function(tab) {
        window.currentAsingProdiTab = tab;
        const prodiEl = document.getElementById('chartAsingProdi');
        if (!prodiEl) return;
        
        const old = Chart.getChart(prodiEl); if (old) old.destroy();
        
        const dataForTab = window.asingProdiData[tab] || {};
        const prodiLabels = Object.keys(dataForTab);
        
        new Chart(prodiEl, {
            type: 'bar',
            data: {
                labels: prodiLabels,
                datasets: [{ 
                    label: 'Mahasiswa Asing', 
                    data: Object.values(dataForTab),
                    backgroundColor: palette.slice(0, prodiLabels.length).map(c => c + 'CC'), 
                    borderColor: palette.slice(0, prodiLabels.length),
                    borderWidth: 1, 
                    borderRadius: 4 
                }]
            },
            options: {
                responsive: true, 
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, ticks: { font: { size: 9 }, stepSize: 1 }, grid: { color: 'rgba(0,0,0,0.04)' } },
                    y: { ticks: { font: { size: 9 } } }
                }
            }
        });
    };
    window.renderAsingProdiChart(window.currentAsingProdiTab);

    // Line: Tren per Tahun
    const tahunEl = document.getElementById('chartAsingTahun');
    if (tahunEl && Object.keys(perTahun).length) {
        const old = Chart.getChart(tahunEl); if (old) old.destroy();
        new Chart(tahunEl, {
            type: 'line',
            data: {
                labels: Object.keys(perTahun),
                datasets: [{ label: 'Mahasiswa Asing', data: Object.values(perTahun),
                    borderColor: '#6366F1', backgroundColor: 'rgba(99,102,241,0.1)',
                    fill: true, tension: 0.4, pointRadius: 5, pointBackgroundColor: '#6366F1' }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { font: { size: 9 } } },
                    y: { beginAtZero: true, ticks: { precision: 0, font: { size: 9 } } }
                }
            }
        });
    }
}

// Render saat script ini dieksekusi (SPA navigation & full page load)
renderChartsWhenReady();
renderAsingChartsFromDOM();
</script>
