<?php

namespace App\Livewire\Pengaturan;

use App\Models\DimProgramStudi;
use App\Models\DimTahunAkademik;
use App\Models\Mahasiswa;
use App\Models\SimakSyncLog;
use App\Services\Simak\SimakClient;
use App\Services\Simak\SimakSyncService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Integrasi API SIMAK')]
class SimakSyncIndex extends Component
{
    use WithPagination;

    public string $filterTahun = '';
    public string $filterProdi = '';
    public string $logFilterJenis = '';
    public string $logFilterStatus = '';

    public ?array $connectionResult = null;
    public ?int $selectedLogId = null;

    public function updatingLogFilterJenis(): void
    {
        $this->resetPage();
    }

    public function updatingLogFilterStatus(): void
    {
        $this->resetPage();
    }

    public function tesKoneksi(SimakClient $client): void
    {
        $this->connectionResult = $client->testConnection();
    }

    public function jalankanSync(string $jenis): void
    {
        $valid = ['master', 'rekap', 'mahasiswa', 'pembayaran', 'kirim_maba'];
        if (! in_array($jenis, $valid, true)) {
            session()->flash('error', 'Jenis sinkronisasi tidak dikenal.');

            return;
        }

        // Cegah proses tarik/sinkron bersamaan (jenis apa pun yang masih RUNNING)
        $activeRun = SimakSyncLog::where('status', 'running')
            ->latest('id')
            ->first();

        if ($activeRun) {
            $tahunInfo = $activeRun->filter_tahun ? " (Tahun {$activeRun->filter_tahun})" : '';
            session()->flash(
                'warning',
                "Tidak dapat memulai sinkronisasi baru karena proses \"{$activeRun->jenis_label}\"{$tahunInfo} sedang berjalan. Tunggu hingga selesai atau klik Hentikan terlebih dahulu."
            );

            return;
        }

        $tahun = filled($this->filterTahun) ? trim($this->filterTahun) : null;
        $prodi = filled($this->filterProdi) ? trim($this->filterProdi) : null;
        $userId = auth()->id();
        $maxPages = $jenis === 'mahasiswa' ? ($tahun !== null ? 400 : 100) : 50;

        $log = SimakSyncLog::create([
            'jenis' => $jenis,
            'trigger' => 'manual',
            'user_id' => $userId,
            'status' => 'running',
            'filter_tahun' => $tahun,
            'filter_prodi' => $prodi,
            'ringkasan' => 'Memulai proses sinkronisasi di background...',
            'started_at' => now(),
        ]);

        Cache::put(SimakSyncService::progressCacheKey($log->id), [
            'current' => 0,
            'total' => 0,
            'percent' => 2,
            'message' => 'Memulai proses sinkronisasi...',
            'updated_at' => now()->format('H:i:s'),
        ], 900);

        $this->spawnBackgroundSync($jenis, $log->id, $tahun, $prodi, $maxPages, $userId);

        session()->flash('success', "Sinkronisasi {$log->jenis_label} dimulai. Progres akan diperbarui otomatis.");
        $this->resetPage();
    }

    public function tandaiStuckGagal(int $logId): void
    {
        $log = SimakSyncLog::where('id', $logId)->where('status', 'running')->first();
        if (! $log) {
            return;
        }

        Cache::forget(SimakSyncService::progressCacheKey($log->id));
        $log->update([
            'status' => 'failed',
            'ringkasan' => 'Dihentikan manual / timeout sebelum selesai.',
            'finished_at' => now(),
        ]);

        session()->flash('warning', "Log #{$log->id} ditandai selesai/gagal.");
    }

    public function lihatDetail(int $id): void
    {
        $this->selectedLogId = $this->selectedLogId === $id ? null : $id;
    }

    public function tutupDetail(): void
    {
        $this->selectedLogId = null;
    }

    private function spawnBackgroundSync(
        string $jenis,
        int $logId,
        ?string $tahun,
        ?string $prodi,
        int $maxPages,
        ?int $userId,
    ): void {
        $cliJenis = $jenis === 'kirim_maba' ? 'kirim-maba' : $jenis;
        $phpBin = $this->resolvePhpCliBinary();
        $artisan = base_path('artisan');

        $args = [
            escapeshellarg($artisan),
            'simak:sync',
            escapeshellarg($cliJenis),
            '--max-pages=' . $maxPages,
            '--trigger=manual',
            '--log-id=' . $logId,
        ];
        if ($tahun !== null) {
            $args[] = '--tahun=' . escapeshellarg($tahun);
        }
        if ($prodi !== null) {
            $args[] = '--prodi=' . escapeshellarg($prodi);
        }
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

    public function render(SimakClient $client)
    {
        $runningLogs = SimakSyncLog::with('user:id,name')
            ->where('status', 'running')
            ->latest('id')
            ->get()
            ->map(function (SimakSyncLog $log): array {
                $progress = Cache::get(SimakSyncService::progressCacheKey($log->id), []);
                $percent = (int) ($progress['percent'] ?? 0);
                $current = (int) ($progress['current'] ?? $log->total_diproses);
                $total = (int) ($progress['total'] ?? 0);

                return [
                    'id' => $log->id,
                    'jenis_label' => $log->jenis_label,
                    'filter_tahun' => $log->filter_tahun,
                    'filter_prodi' => $log->filter_prodi,
                    'percent' => $percent,
                    'current' => $current,
                    'total' => $total,
                    'created' => (int) $log->created_count,
                    'updated' => (int) $log->updated_count,
                    'failed' => (int) $log->failed_count,
                    'message' => (string) ($progress['message'] ?? $log->ringkasan ?? 'Sedang memproses...'),
                    'started_at' => $log->started_at?->format('H:i:s'),
                    'is_stale' => $log->started_at ? $log->started_at->lt(now()->subMinutes(10)) : false,
                ];
            })
            ->values()
            ->all();

        $logs = SimakSyncLog::query()
            ->with('user:id,name')
            ->when($this->logFilterJenis !== '', fn ($q) => $q->where('jenis', $this->logFilterJenis))
            ->when($this->logFilterStatus !== '', fn ($q) => $q->where('status', $this->logFilterStatus))
            ->latest('id')
            ->paginate(15);

        $selectedLog = $this->selectedLogId
            ? SimakSyncLog::with('user:id,name')->find($this->selectedLogId)
            : null;

        return view('livewire.pengaturan.simak-sync-index', [
            'isConfigured' => $client->isConfigured(),
            'baseUrl' => $client->baseUrl(),
            'syncTahunConfig' => trim((string) config('services.simak.sync_tahun', '')),
            'tahunList' => DimTahunAkademik::orderByDesc('tahun')->get(['id', 'tahun', 'keterangan']),
            'prodiList' => DimProgramStudi::orderBy('nama_prodi')->get(['id', 'kode_prodi', 'nama_prodi']),
            'totalSyncedMhs' => Mahasiswa::whereNotNull('simak_synced_at')->count(),
            'totalPushedMaba' => Mahasiswa::whereNotNull('simak_pushed_at')->count(),
            'pendingPushMaba' => Mahasiswa::whereNotNull('nim')
                ->where('nim', '!=', '')
                ->whereNull('simak_pushed_at')
                ->whereHas('calonMahasiswa', fn ($q) => $q->where('nomor_pendaftaran', 'not like', 'SIMAK-%'))
                ->count(),
            'runningLogs' => $runningLogs,
            'hasRunning' => ! empty($runningLogs),
            'logs' => $logs,
            'selectedLog' => $selectedLog,
        ]);
    }
}
