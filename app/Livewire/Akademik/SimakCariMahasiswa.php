<?php

namespace App\Livewire\Akademik;

use App\Models\SimakMahasiswaCache;
use App\Models\SimakSyncLog;
use App\Services\Simak\SimakClient;
use App\Services\Simak\SimakSyncService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.app')]
#[Title('Pencarian')]
class SimakCariMahasiswa extends Component
{
    use WithPagination;

    public bool $embedded = false;
    public string $keyword = '';
    public string $historySearch = '';

    /** @var array<string, mixed>|null */
    public ?array $activeDetail = null;
    public ?string $searchError = null;
    public ?string $searchInfo = null;
    public bool $hasSearched = false;
    public string $lastSearchedKeyword = '';

    public function mount(SimakClient $client): void
    {
        $q = trim((string) request()->query('q', ''));
        if (! $this->embedded && $q !== '') {
            $this->keyword = $q;
            $this->cariLive($client);
        }
    }

    public function updatedKeyword(): void
    {
        $this->activeDetail = null;
        $this->hasSearched = false;
        $this->searchError = null;
        $this->searchInfo = null;
    }

    public function updatingHistorySearch(): void
    {
        $this->resetPage();
    }

    /**
     * Cari live ke API SIMAK V2 (GET /mahasiswa/{nim}) jika input berupa NIM,
     * atau cari di indeks ringan (NIM & Nama) lalu tampilkan kandidatnya.
     */
    public function cariLive(SimakClient $client): void
    {
        $this->searchError = null;
        $this->searchInfo = null;
        $this->activeDetail = null;

        $q = trim($this->keyword);
        if ($q === '') {
            $this->hasSearched = false;
            $this->lastSearchedKeyword = '';
            $this->searchError = 'Masukkan NIM atau Nama mahasiswa yang ingin dicari.';

            return;
        }

        $this->hasSearched = true;
        $this->lastSearchedKeyword = $q;

        // Jika input berupa NIM (angka / tanpa spasi & minimal 5 karakter), langsung tembak GET /mahasiswa/{nim}
        if (preg_match('/^[A-Za-z0-9._-]{5,30}$/', $q) && preg_match('/\d{4,}/', $q)) {
            $this->ambilDetailByNim($q, $client);

            return;
        }

        // Jika berupa Nama, cek di indeks lokal (NIM & Nama)
        $matchesCount = SimakMahasiswaCache::where('nama', 'like', "%{$q}%")
            ->orWhere('nim', 'like', "%{$q}%")
            ->count();

        if ($matchesCount === 0) {
            $this->searchError = "Data mahasiswa \"{$q}\" tidak ditemukan.";
        } else {
            $this->searchInfo = "Ditemukan {$matchesCount} kandidat. Klik \"Lihat Detail\" untuk menampilkan profil lengkap.";
        }
    }

    /**
     * Ambil detail 1 mahasiswa secara live dari SIMAK (GET /mahasiswa/{nim}) dan simpan ke cache hasil pencarian.
     */
    public function ambilDetailByNim(string $nim, SimakClient $client): void
    {
        $this->searchError = null;
        $this->searchInfo = null;
        $cleanNim = trim($nim);

        if ($cleanNim === '') {
            return;
        }

        try {
            $data = $client->fetchMahasiswaByNim($cleanNim);
            if ($data === null) {
                $this->activeDetail = null;
                $this->searchError = "Mahasiswa dengan NIM \"{$cleanNim}\" tidak ditemukan.";

                return;
            }

            $saved = SimakMahasiswaCache::saveFromSimakDetail($data, true);
            $this->activeDetail = $this->formatDetail($saved);
            $this->searchInfo = "Data mahasiswa NIM {$saved->nim} berhasil ditemukan dan disimpan.";
            $this->resetPage();
        } catch (Throwable $e) {
            $this->searchError = 'Gagal mengambil data: ' . $e->getMessage();
        }
    }

    public function lihatTersimpan(int $id): void
    {
        $rec = SimakMahasiswaCache::find($id);
        if (! $rec) {
            return;
        }
        $this->activeDetail = $this->formatDetail($rec);
        $this->searchError = null;
        $this->searchInfo = "Menampilkan hasil tersimpan untuk NIM {$rec->nim}. Klik \"Perbarui\" jika ingin menyegarkan data.";
    }

    public function hapusTersimpan(int $id): void
    {
        $rec = SimakMahasiswaCache::find($id);
        if ($rec) {
            if (($this->activeDetail['id'] ?? null) === $rec->id) {
                $this->activeDetail = null;
            }
            $rec->delete();
            session()->flash('success', "Riwayat pencarian NIM {$rec->nim} dihapus.");
        }
    }

    /**
     * Tarik indeks ringan (hanya NIM & Nama) dari API SIMAK V2 di background dengan progress bar.
     */
    public function seedIndeksNimNama(): void
    {
        $activeRun = SimakSyncLog::where('status', 'running')->latest('id')->first();
        if ($activeRun) {
            session()->flash(
                'warning',
                "Proses \"{$activeRun->jenis_label}\" sedang berjalan. Tunggu hingga selesai sebelum memulai tarik indeks baru."
            );

            return;
        }

        $userId = auth()->id();
        $log = SimakSyncLog::create([
            'jenis' => 'indeks_nama',
            'trigger' => 'manual',
            'user_id' => $userId,
            'status' => 'running',
            'ringkasan' => 'Memulai penarikan indeks NIM & Nama dari SIMAK...',
            'started_at' => now(),
        ]);

        Cache::put(SimakSyncService::progressCacheKey($log->id), [
            'current' => 0,
            'total' => 100,
            'percent' => 2,
            'message' => 'Menghubungi API SIMAK V2...',
            'updated_at' => now()->format('H:i:s'),
        ], 900);

        $this->spawnIndeksSync($log->id, $userId);

        session()->flash('success', 'Penarikan indeks ringan NIM & Nama dari SIMAK dimulai. Progres diperbarui otomatis.');
    }

    public function hentikanTarikIndeks(int $logId): void
    {
        $log = SimakSyncLog::where('id', $logId)->where('status', 'running')->first();
        if (! $log) {
            return;
        }
        Cache::forget(SimakSyncService::progressCacheKey($log->id));
        $log->update([
            'status' => 'failed',
            'ringkasan' => 'Dihentikan manual sebelum selesai.',
            'finished_at' => now(),
        ]);
        session()->flash('warning', 'Proses penarikan indeks dihentikan.');
    }

    private function spawnIndeksSync(int $logId, ?int $userId): void
    {
        $phpBin = $this->resolvePhpCliBinary();
        $artisan = base_path('artisan');
        $args = [
            escapeshellarg($artisan),
            'simak:sync',
            'indeks-nama',
            '--trigger=manual',
            '--log-id=' . $logId,
        ];
        if ($userId !== null) {
            $args[] = '--user-id=' . $userId;
        }

        $argString = implode(' ', $args);
        $logFile = storage_path('logs/simak-sync-bg.log');

        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = 'cmd /c start /B "" ' . escapeshellarg($phpBin) . ' ' . $argString . ' >> ' . escapeshellarg($logFile) . ' 2>&1';
            @pclose(@popen($cmd, 'r'));
        } else {
            $cmd = escapeshellarg($phpBin) . ' ' . $argString . ' >> ' . escapeshellarg($logFile) . ' 2>&1 &';
            @exec($cmd);
        }
    }

    private function resolvePhpCliBinary(): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $ini = php_ini_loaded_file();
            if ($ini && is_file(dirname($ini) . DIRECTORY_SEPARATOR . 'php.exe')) {
                return dirname($ini) . DIRECTORY_SEPARATOR . 'php.exe';
            }
            if (stripos(PHP_BINARY, 'php') !== false && is_file(PHP_BINARY)) {
                return PHP_BINARY;
            }
            foreach (glob('C:\\laragon\\bin\\php\\*\\php.exe') ?: [] as $found) {
                if (is_file($found)) {
                    return $found;
                }
            }

            return 'php';
        }

        return '/usr/local/bin/php';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDetail(SimakMahasiswaCache $r): array
    {
        return [
            'id' => $r->id,
            'nim' => $r->nim,
            'nama' => $r->nama,
            'tahun_id' => $r->tahun_id ?: '-',
            'prodi_kode' => $r->prodi_kode ?: '-',
            'prodi_nama' => $r->prodi_nama ?: '-',
            'fakultas_nama' => $r->fakultas_nama ?: '-',
            'program_id' => $r->program_id ?: '-',
            'status_mhsw_id' => $r->status_mhsw_id ?: '-',
            'status_mhsw' => $r->status_mhsw ?: '-',
            'kelamin' => match (strtoupper((string) $r->kelamin)) {
                'L' => 'Laki-laki (L)',
                'P' => 'Perempuan (P)',
                default => $r->kelamin ?: '-',
            },
            'penasehat_akademik' => $r->penasehat_akademik ?: '-',
            'detail_fetched_at' => $r->detail_fetched_at?->format('d M Y H:i:s') . ' WIB',
            'searched_count' => $r->searched_count,
        ];
    }

    public function render()
    {
        $q = trim($this->keyword);
        $indexMatches = collect();

        if ($q !== '' && mb_strlen($q) >= 2) {
            $indexMatches = SimakMahasiswaCache::query()
                ->where(function ($sub) use ($q) {
                    $sub->where('nama', 'like', "%{$q}%")
                        ->orWhere('nim', 'like', "%{$q}%");
                })
                ->orderBy('nama')
                ->limit(15)
                ->get();
        }

        $savedHistory = SimakMahasiswaCache::query()
            ->whereNotNull('detail_fetched_at')
            ->when(trim($this->historySearch) !== '', function ($sub) {
                $hs = trim($this->historySearch);
                $sub->where(function ($s) use ($hs) {
                    $s->where('nim', 'like', "%{$hs}%")
                        ->orWhere('nama', 'like', "%{$hs}%")
                        ->orWhere('prodi_nama', 'like', "%{$hs}%");
                });
            })
            ->orderByDesc('last_searched_at')
            ->paginate(10);

        $runningSync = SimakSyncLog::where('status', 'running')->latest('id')->first();
        $runningProgress = null;
        if ($runningSync) {
            $prog = Cache::get(SimakSyncService::progressCacheKey($runningSync->id), []);
            $runningProgress = [
                'id' => $runningSync->id,
                'label' => $runningSync->jenis_label,
                'percent' => (int) ($prog['percent'] ?? 2),
                'message' => (string) ($prog['message'] ?? $runningSync->ringkasan ?? 'Sedang berjalan...'),
                'updated_at' => (string) ($prog['updated_at'] ?? ''),
            ];
        }

        return view('livewire.akademik.simak-cari-mahasiswa', [
            'indexMatches' => $indexMatches,
            'savedHistory' => $savedHistory,
            'totalIndex' => SimakMahasiswaCache::count(),
            'totalSavedDetail' => SimakMahasiswaCache::whereNotNull('detail_fetched_at')->count(),
            'runningProgress' => $runningProgress,
        ]);
    }
}
