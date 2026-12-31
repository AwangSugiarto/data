<div class="{{ $embedded ? '' : 'py-8' }}" @if($runningProgress) wire:poll.2s @endif>
    <div class="{{ $embedded ? 'space-y-6' : 'max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6' }}">
        {{-- Header (selaras dengan /beranda #04244A + #E9B949) --}}
        @if (! $embedded)
            <div class="bg-uin-cyber rounded-3xl p-6 sm:p-7 text-white shadow-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 overflow-hidden">
                <div class="relative z-10">
                    <div class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.22em] mb-1.5" style="color: #8ED3F4;">
                        <span class="w-2 h-2 rounded-full" style="background-color: #E9B949;"></span>
                        Satu Data Terpadu · UIN Raden Fatah Palembang
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                        Pencarian <span style="color: #E9B949;">Mahasiswa</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-300 mt-1">
                        Cari detail mahasiswa berdasarkan NIM atau Nama. Sistem hanya menyimpan indeks NIM &amp; Nama serta hasil pencarian.
                    </p>
                </div>
                @if (auth()->user()?->hasAnyRole(['super-admin', 'admin']))
                <div class="relative z-10 flex items-center gap-2">
                    <button wire:click="seedIndeksNimNama" wire:loading.attr="disabled" @disabled($runningProgress !== null)
                        class="inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold transition shadow whitespace-nowrap disabled:opacity-60"
                        style="background-color: #E9B949; color: #04244A;">
                        📥 {{ $runningProgress ? 'Sedang Menarik...' : 'Tarik Indeks NIM & Nama' }}
                    </button>
                </div>
                @endif
            </div>
        @endif

        {{-- Live Progress Bar saat menarik indeks NIM & Nama --}}
        @if ($runningProgress)
            <div class="rounded-2xl p-4 border shadow-sm space-y-2.5" style="background-color: #EAF5FC; border-color: #0096D640;">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs font-bold" style="color: #04244A;">
                        ⏳ {{ $runningProgress['label'] }} sedang berjalan — {{ $runningProgress['percent'] }}%
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-[11px] text-slate-500">Update: {{ $runningProgress['updated_at'] }}</span>
                        <button wire:click="hentikanTarikIndeks({{ $runningProgress['id'] }})"
                            wire:confirm="Hentikan proses penarikan indeks ini?"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-red-100 text-red-700 hover:bg-red-200">
                            Hentikan
                        </button>
                    </div>
                </div>
                <div class="w-full h-2.5 rounded-full bg-white overflow-hidden border border-sky-200">
                    <div class="h-full rounded-full transition-all duration-500"
                         style="width: {{ max(2, min(100, $runningProgress['percent'])) }}%; background-color: #0A57A6;"></div>
                </div>
                <p class="text-xs text-slate-600">{{ $runningProgress['message'] }}</p>
            </div>
        @endif

        {{-- Flash & Status --}}
        @if (session()->has('success'))
            <div class="p-3.5 rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm">
                ✅ {{ session('success') }}
            </div>
        @endif
        @if (session()->has('warning'))
            <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                ⚠️ {{ session('warning') }}
            </div>
        @endif
        @if ($searchError)
            <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
                ❌ {{ $searchError }}
            </div>
        @endif
        @if ($searchInfo)
            <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-800 text-sm">
                ℹ️ {{ $searchInfo }}
            </div>
        @endif

        {{-- Form Pencarian --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Pencarian Mahasiswa</h2>
                    <p class="text-xs text-gray-500">
                        Indeks NIM &amp; Nama: <strong>{{ number_format($totalIndex) }}</strong> · Tersimpan: <strong>{{ number_format($totalSavedDetail) }}</strong>
                    </p>
                </div>
                @if ($embedded && auth()->user()?->hasAnyRole(['super-admin', 'admin']))
                    <button wire:click="seedIndeksNimNama" wire:loading.attr="disabled"
                        class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-gray-50 border border-gray-200 text-gray-600 hover:bg-gray-100 transition self-start sm:self-auto">
                        📥 Impor Indeks NIM &amp; Nama
                    </button>
                @endif
            </div>

            <form wire:submit="cariLive" class="flex flex-col sm:flex-row gap-3">
                <input type="text" wire:model.live.debounce.300ms="keyword"
                    placeholder="Ketik NIM lengkap atau Nama mahasiswa..."
                    class="flex-grow rounded-xl border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                <button type="submit" wire:loading.attr="disabled"
                    class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition whitespace-nowrap disabled:opacity-50">
                    <span wire:loading.remove wire:target="cariLive,ambilDetailByNim">Cari</span>
                    <span wire:loading wire:target="cariLive,ambilDetailByNim">Mencari...</span>
                </button>
            </form>

            {{-- Kandidat Indeks Lokal (NIM & Nama) — otomatis sembunyi saat Detail Mahasiswa tampil --}}
            @if (! $activeDetail && $indexMatches->isNotEmpty())
                <div class="border border-gray-200 rounded-xl overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600 border-b border-gray-200">
                        Hasil Pencarian ({{ $indexMatches->count() }} kandidat):
                    </div>
                    <div class="divide-y divide-gray-100 max-h-64 overflow-y-auto">
                        @foreach ($indexMatches as $m)
                            <div class="px-4 py-2.5 flex items-center justify-between gap-3 hover:bg-indigo-50/40">
                                <div class="min-w-0">
                                    <span class="font-mono text-xs font-bold text-indigo-700">{{ $m->nim }}</span>
                                    <span class="mx-2 text-gray-300">·</span>
                                    <span class="text-sm font-medium text-gray-900">{{ $m->nama }}</span>
                                    @if ($m->detail_fetched_at)
                                        <span class="ml-2 inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-green-100 text-green-800">Tersimpan</span>
                                    @endif
                                </div>
                                <button wire:click="ambilDetailByNim('{{ $m->nim }}')" wire:loading.attr="disabled"
                                    class="px-3 py-1 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-700 text-white transition whitespace-nowrap shrink-0">
                                    Lihat Detail
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @elseif ($hasSearched && ! $activeDetail)
                <div class="border border-red-100 bg-red-50/50 rounded-xl overflow-hidden">
                    <table class="min-w-full text-sm">
                        <thead class="bg-red-50/80 text-xs uppercase text-red-700">
                            <tr>
                                <th class="px-4 py-2.5 text-left">Hasil Pencarian</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="px-4 py-8 text-center">
                                    <div class="text-sm font-semibold text-red-700">
                                        Data tidak ditemukan untuk "{{ $lastSearchedKeyword }}"
                                    </div>
                                    <p class="text-xs text-gray-500 mt-1">
                                        Pastikan NIM sudah benar, atau pastikan indeks NIM &amp; Nama sudah terisi untuk pencarian berdasarkan Nama.
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Kartu Detail Mahasiswa --}}
        @if ($activeDetail)
            <div class="bg-white rounded-2xl shadow-md border-2 border-indigo-200 overflow-hidden">
                <div class="bg-indigo-50 px-6 py-4 border-b border-indigo-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider text-indigo-600">Detail Mahasiswa</div>
                        <h2 class="text-xl font-bold text-gray-900 mt-0.5">
                            {{ $activeDetail['nama'] }}
                            <span class="font-mono text-sm font-semibold text-indigo-700 ml-2">({{ $activeDetail['nim'] }})</span>
                        </h2>
                    </div>
                    <button wire:click="ambilDetailByNim('{{ $activeDetail['nim'] }}')" wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-700 text-white transition whitespace-nowrap shrink-0">
                        🔄 Perbarui
                    </button>
                </div>

                <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Fakultas</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ $activeDetail['fakultas_nama'] }}</div>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Program Studi</div>
                        <div class="font-semibold text-gray-900 mt-0.5">[{{ $activeDetail['prodi_kode'] }}] {{ $activeDetail['prodi_nama'] }}</div>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Tahun Masuk / Program</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ $activeDetail['tahun_id'] }} · {{ $activeDetail['program_id'] }}</div>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Status Akademik</div>
                        <div class="font-semibold text-emerald-700 mt-0.5">{{ $activeDetail['status_mhsw'] }} ({{ $activeDetail['status_mhsw_id'] }})</div>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Jenis Kelamin</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ $activeDetail['kelamin'] }}</div>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 border border-gray-100">
                        <div class="text-xs text-gray-400">Penasehat Akademik (PA)</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ $activeDetail['penasehat_akademik'] }}</div>
                    </div>
                </div>
                <div class="px-6 py-3 bg-gray-50 border-t border-gray-100 text-xs text-gray-500 flex justify-between">
                    <span>Diperbarui: <strong>{{ $activeDetail['detail_fetched_at'] }}</strong></span>
                    <span>Dicari: {{ $activeDetail['searched_count'] }}×</span>
                </div>
            </div>
        @endif

    </div>
</div>
