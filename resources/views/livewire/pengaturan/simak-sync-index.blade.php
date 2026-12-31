<div class="py-8" @if($hasRunning) wire:poll.2s @endif>
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        {{-- Header (selaras dengan /beranda #04244A + #E9B949) --}}
        <div class="bg-uin-cyber rounded-3xl p-6 sm:p-7 text-white shadow-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 overflow-hidden">
            <div class="relative z-10">
                <div class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.22em] mb-1.5" style="color: #8ED3F4;">
                    <span class="w-2 h-2 rounded-full" style="background-color: #E9B949;"></span>
                    Satu Data Terpadu · UIN Raden Fatah Palembang
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                    Integrasi <span style="color: #E9B949;">API SIMAK V2</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 mt-1">
                    Sinkronisasi otomatis &amp; manual antara InformasiData dan SIMAK UIN Raden Fatah Palembang.
                </p>
            </div>
            <button wire:click="tesKoneksi" wire:loading.attr="disabled"
                class="relative z-10 inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-bold disabled:opacity-50 transition shadow-lg"
                style="background-color: #E9B949; color: #04244A;">
                <span wire:loading.remove wire:target="tesKoneksi">🔌 Tes Koneksi SIMAK</span>
                <span wire:loading wire:target="tesKoneksi">Menguji koneksi...</span>
            </button>
        </div>

        {{-- Flash Messages --}}
        @if (session()->has('success'))
            <div class="p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm">
                ✅ {{ session('success') }}
            </div>
        @endif
        @if (session()->has('warning'))
            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                ⚠️ {{ session('warning') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
                ❌ {{ session('error') }}
            </div>
        @endif

        @if ($connectionResult)
            <div class="p-4 rounded-xl border text-sm {{ $connectionResult['ok'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-800' }}">
                <strong>{{ $connectionResult['ok'] ? 'Koneksi Berhasil:' : 'Koneksi Gagal:' }}</strong>
                {{ $connectionResult['message'] }}
            </div>
        @endif

        {{-- Kartu Status & Ringkasan --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <div class="text-xs font-medium text-gray-500 uppercase">Status Konfigurasi</div>
                <div class="mt-2 flex items-center gap-2">
                    @if ($isConfigured)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-800">Token Terpasang</span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800">SIMAK_TOKEN Kosong</span>
                    @endif
                </div>
                <div class="mt-2 text-xs text-gray-400 truncate" title="{{ $baseUrl }}">{{ $baseUrl }}</div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <div class="text-xs font-medium text-gray-500 uppercase">Mahasiswa Tersinkron</div>
                <div class="mt-2 text-2xl font-bold text-gray-900">{{ number_format($totalSyncedMhs) }}</div>
                <div class="mt-1 text-xs text-gray-400">Record di tabel mahasiswas</div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <div class="text-xs font-medium text-gray-500 uppercase">Maba Terkirim ke SIMAK</div>
                <div class="mt-2 text-2xl font-bold text-indigo-700">{{ number_format($totalPushedMaba) }}</div>
                <div class="mt-1 text-xs text-gray-400">Menunggu kirim: {{ number_format($pendingPushMaba) }}</div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 overflow-hidden">
                <div class="text-xs font-medium text-gray-500 uppercase">Jadwal Otomatis (WIB)</div>
                <div class="mt-2 text-xs text-gray-700 space-y-1">
                    <div>01:00 Master · 01:30 Mahasiswa</div>
                    <div>02:00 Bayar · 02:30 Kirim Maba</div>
                    <div class="pt-1">
                        <div class="text-[11px] font-semibold text-indigo-700 mb-1">Target Tahun:</div>
                        @php
                            $targetYears = array_values(array_filter(array_map('trim', explode(',', $syncTahunConfig))));
                        @endphp
                        @if (!empty($targetYears))
                            <div class="flex flex-wrap gap-1">
                                @foreach ($targetYears as $yr)
                                    <span class="inline-block px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 font-mono text-[10px] font-semibold border border-indigo-100">{{ $yr }}</span>
                                @endforeach
                            </div>
                        @else
                            <span class="text-indigo-600 font-medium">Semua (default)</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Live Progress Banner saat proses tarik/sinkron sedang berjalan --}}
        @if ($hasRunning)
            <div class="space-y-3">
                @foreach ($runningLogs as $run)
                    <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-5 shadow-sm space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <svg class="animate-spin h-5 w-5 text-indigo-600 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <div>
                                    <div class="text-sm font-bold text-indigo-950">
                                        Sedang Memproses: {{ $run['jenis_label'] }}
                                        @if ($run['filter_tahun']) · Tahun {{ $run['filter_tahun'] }} @endif
                                        @if ($run['filter_prodi']) · Prodi {{ $run['filter_prodi'] }} @endif
                                    </div>
                                    <div class="text-xs text-indigo-700">{{ $run['message'] }}</div>
                                </div>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="text-lg font-extrabold text-indigo-700 tabular-nums">
                                    {{ $run['percent'] }}%
                                </span>
                                <button wire:click="tandaiStuckGagal({{ $run['id'] }})"
                                    wire:confirm="Tandai proses #{{ $run['id'] }} ini sebagai dihentikan/gagal?"
                                    class="text-xs px-2.5 py-1 rounded-lg border border-red-200 bg-white text-red-600 hover:bg-red-50 transition">
                                    Hentikan
                                </button>
                            </div>
                        </div>

                        {{-- Progress Bar --}}
                        <div class="w-full rounded-full overflow-hidden" style="height: 12px; background-color: #EAF5FC;">
                            <div class="rounded-full transition-all duration-500"
                                 style="height: 12px; width: {{ max(4, $run['percent']) }}%; background: linear-gradient(90deg, #0A57A6, #0096D6, #E9B949);"></div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-indigo-800">
                            <div class="font-mono">
                                Diproses: <strong>{{ number_format($run['current']) }}</strong>
                                @if ($run['total'] > 0) / {{ number_format($run['total']) }} @endif
                                · <span class="text-green-700">+{{ number_format($run['created']) }} baru</span>
                                · <span class="text-blue-700">~{{ number_format($run['updated']) }} update</span>
                                · <span class="text-red-700">!{{ number_format($run['failed']) }} gagal</span>
                            </div>
                            <div class="text-indigo-500">
                                Mulai {{ $run['started_at'] ?? '-' }} WIB · Auto-refresh tiap 2 detik
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Panel Sinkronisasi Manual --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">⚡ Jalankan Sinkronisasi Manual</h2>
                    <p class="text-xs text-gray-500">Filter opsional berlaku untuk semua tombol sinkronisasi di bawah.</p>
                </div>
                <div wire:loading wire:target="jalankanSync" class="text-xs font-medium text-indigo-600">
                    ⏳ Sedang menyinkronkan dengan API SIMAK...
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Filter Tahun Akademik (Opsional)</label>
                    <select wire:model="filterTahun" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">— Semua Tahun —</option>
                        @foreach ($tahunList as $t)
                            <option value="{{ $t->tahun }}">{{ $t->tahun }} {{ $t->keterangan ? "({$t->keterangan})" : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Filter Program Studi (Opsional)</label>
                    <select wire:model="filterProdi" class="w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">— Semua Prodi —</option>
                        @foreach ($prodiList as $p)
                            <option value="{{ $p->kode_prodi ?: $p->nama_prodi }}">
                                {{ $p->kode_prodi ? "[{$p->kode_prodi}] " : '' }}{{ $p->nama_prodi }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if ($hasRunning)
                <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2">
                    <span>⚠️</span>
                    <span>
                        <strong>Sinkronisasi sedang berlangsung.</strong> Tombol tarik data / sinkronisasi sementara dinonaktifkan agar tidak berjalan bersamaan. Tunggu hingga selesai atau klik <strong>Hentikan</strong> pada panel progres di atas.
                    </span>
                </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-1">
                <button wire:click="jalankanSync('rekap')" wire:loading.attr="disabled" @disabled($hasRunning)
                    class="px-3 py-2.5 rounded-lg border-2 border-indigo-300 bg-indigo-50/70 hover:bg-indigo-100 text-left transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <div class="text-sm font-bold text-indigo-900">⚡ Rekap Cepat</div>
                    <div class="text-xs text-indigo-700 mt-0.5">Mhs/Prodi, Dosen, Kelas, Ruang</div>
                </button>

                <button wire:click="jalankanSync('master')" wire:loading.attr="disabled" @disabled($hasRunning)
                    class="px-3 py-2.5 rounded-lg border border-gray-200 bg-gray-50 hover:bg-indigo-50 hover:border-indigo-300 text-left transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <div class="text-sm font-semibold text-gray-900">🏛️ Master Data</div>
                    <div class="text-xs text-gray-500 mt-0.5">Fakultas, Prodi &amp; Status</div>
                </button>

                <button wire:click="jalankanSync('mahasiswa')" wire:loading.attr="disabled" @disabled($hasRunning)
                    class="px-3 py-2.5 rounded-lg border border-gray-200 bg-gray-50 hover:bg-indigo-50 hover:border-indigo-300 text-left transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <div class="text-sm font-semibold text-gray-900">🎓 Tarik Mahasiswa</div>
                    <div class="text-xs text-gray-500 mt-0.5">GET /mahasiswa → Akademik</div>
                </button>

                <button wire:click="jalankanSync('pembayaran')" wire:loading.attr="disabled" @disabled($hasRunning)
                    class="px-3 py-2.5 rounded-lg border border-gray-200 bg-gray-50 hover:bg-indigo-50 hover:border-indigo-300 text-left transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <div class="text-sm font-semibold text-gray-900">💳 Cek Pembayaran PMB</div>
                    <div class="text-xs text-gray-500 mt-0.5">GET /payment-status → Registrasi</div>
                </button>

                <button wire:click="jalankanSync('kirim_maba')" wire:loading.attr="disabled" @disabled($hasRunning)
                    class="px-3 py-2.5 rounded-lg border border-gray-200 bg-gray-50 hover:bg-indigo-50 hover:border-indigo-300 text-left transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <div class="text-sm font-semibold text-gray-900">📤 Kirim Maba ke SIMAK</div>
                    <div class="text-xs text-gray-500 mt-0.5">POST /mahasiswa-baru</div>
                </button>
            </div>
        </div>

        {{-- Log Riwayat Sync --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="p-5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <h2 class="text-base font-semibold text-gray-900">📋 Log Riwayat Sinkronisasi</h2>
                <div class="flex flex-wrap gap-2">
                    <select wire:model.live="logFilterJenis" class="rounded-lg border-gray-300 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Jenis</option>
                        <option value="rekap">Rekap Cepat</option>
                        <option value="master">Master Data</option>
                        <option value="mahasiswa">Data Mahasiswa</option>
                        <option value="pembayaran">Cek Pembayaran PMB</option>
                        <option value="kirim_maba">Kirim Maba</option>
                    </select>
                    <select wire:model.live="logFilterStatus" class="rounded-lg border-gray-300 text-xs focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Semua Status</option>
                        <option value="success">Success</option>
                        <option value="partial">Partial</option>
                        <option value="failed">Failed</option>
                        <option value="running">Running</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Waktu</th>
                            <th class="px-4 py-3 text-left">Jenis &amp; Trigger</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Diproses</th>
                            <th class="px-4 py-3 text-right">Baru / Update / Gagal</th>
                            <th class="px-4 py-3 text-left">Ringkasan</th>
                            <th class="px-4 py-3 text-center">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($logs as $item)
                            @php
                                $badge = match ($item->status) {
                                    'success' => 'bg-green-100 text-green-800',
                                    'partial' => 'bg-amber-100 text-amber-800',
                                    'failed'  => 'bg-red-100 text-red-800',
                                    default   => 'bg-blue-100 text-blue-800',
                                };
                            @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-600">
                                    <div>{{ $item->started_at?->format('d M Y H:i:s') ?? '-' }}</div>
                                    @if ($item->durasi_detik !== null)
                                        <div class="text-gray-400">{{ $item->durasi_detik }} detik</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900">{{ $item->jenis_label }}</div>
                                    <div class="text-xs text-gray-400">
                                        {{ $item->trigger === 'scheduler' ? '🕒 Cron Otomatis' : '👤 ' . ($item->user?->name ?? 'Manual CLI') }}
                                        @if ($item->filter_tahun) · Tahun: {{ $item->filter_tahun }} @endif
                                        @if ($item->filter_prodi) · Prodi: {{ $item->filter_prodi }} @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $badge }}">
                                        {{ strtoupper($item->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-xs text-gray-700">
                                    {{ number_format($item->total_diproses) }}
                                </td>
                                <td class="px-4 py-3 text-right font-mono text-xs whitespace-nowrap">
                                    <span class="text-green-700">+{{ $item->created_count }}</span> /
                                    <span class="text-blue-700">~{{ $item->updated_count }}</span> /
                                    <span class="text-red-700">!{{ $item->failed_count }}</span>
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-600 max-w-xs truncate" title="{{ $item->ringkasan }}">
                                    {{ $item->ringkasan ?: '-' }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if (! empty($item->detail_errors))
                                        <button wire:click="lihatDetail({{ $item->id }})"
                                            class="text-xs font-medium text-indigo-600 hover:text-indigo-800 underline">
                                            Lihat ({{ count($item->detail_errors) }})
                                        </button>
                                    @else
                                        <span class="text-xs text-gray-300">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-sm text-gray-400">
                                    Belum ada riwayat sinkronisasi SIMAK.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-gray-100">
                {{ $logs->links() }}
            </div>
        </div>

        {{-- Panel Detail Error --}}
        @if ($selectedLog && ! empty($selectedLog->detail_errors))
            <div class="bg-red-50 border border-red-200 rounded-xl p-5 space-y-2">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-red-900">
                        Detail Error — #{{ $selectedLog->id }} ({{ $selectedLog->jenis_label }})
                    </h3>
                    <button wire:click="tutupDetail" class="text-xs text-red-700 hover:underline">Tutup</button>
                </div>
                <ul class="list-disc pl-5 text-xs text-red-800 space-y-1 max-h-60 overflow-y-auto">
                    @foreach ($selectedLog->detail_errors as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
