<?php

namespace App\Console\Commands;

use App\Services\Simak\SimakSyncService;
use Illuminate\Console\Command;

class SimakSyncCommand extends Command
{
    protected $signature = 'simak:sync
        {jenis=all : Jenis sinkronisasi: master, mahasiswa, pembayaran, kirim-maba, atau all}
        {--tahun= : Filter TahunID, bisa dipisah koma (contoh: 20261,20251)}
        {--prodi= : Filter kode/nama prodi}
        {--max-pages=500 : Batas maksimal halaman paginasi per tahun}
        {--trigger=manual : Sumber eksekusi (manual atau scheduler)}';

    protected $description = 'Sinkronisasi data antara InformasiData dan API SIMAK V2';

    public function handle(SimakSyncService $sync): int
    {
        $jenis = strtolower(trim((string) $this->argument('jenis')));
        $tahunRaw = trim((string) ($this->option('tahun') ?? ''));
        $prodi = $this->option('prodi') ?: null;
        $maxPages = max(1, (int) $this->option('max-pages'));
        $trigger = in_array($this->option('trigger'), ['manual', 'scheduler'], true)
            ? (string) $this->option('trigger')
            : 'manual';

        if ($tahunRaw === '' && $trigger === 'scheduler') {
            $tahunRaw = trim((string) config('services.simak.sync_tahun', ''));
        }

        $tahunList = $tahunRaw !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $tahunRaw))))
            : [null];

        if (! in_array($jenis, ['master', 'mahasiswa', 'pembayaran', 'kirim-maba', 'kirim_maba', 'all'], true)) {
            $this->error("Jenis tidak dikenal: {$jenis}. Gunakan: master, mahasiswa, pembayaran, kirim-maba, atau all.");

            return self::INVALID;
        }

        $hasFailure = false;

        foreach ($tahunList as $tahun) {
            $labelTahun = $tahun ?? 'semua';
            $this->info("Menjalankan sinkronisasi SIMAK [{$jenis}] (tahun: {$labelTahun}, trigger: {$trigger})...");

            $logs = match ($jenis) {
                'master' => [$sync->syncMaster($tahun, $prodi, min($maxPages, 50), $trigger)],
                'mahasiswa' => [$sync->syncMahasiswa($tahun, $prodi, $maxPages, $trigger)],
                'pembayaran' => [$sync->syncPembayaranPmb($tahun, $prodi, null, 500, $trigger)],
                'kirim-maba', 'kirim_maba' => [$sync->kirimMahasiswaBaru($tahun, $prodi, 200, $trigger)],
                'all' => array_values($sync->syncAll($tahun, $prodi, $trigger)),
            };

            foreach ($logs as $log) {
                $line = "[{$log->jenis} | tahun={$labelTahun}] status={$log->status} | {$log->ringkasan}";
                if ($log->status === 'failed') {
                    $hasFailure = true;
                    $this->error($line);
                } elseif ($log->status === 'partial') {
                    $this->warn($line);
                } else {
                    $this->info($line);
                }
            }
        }

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }
}
