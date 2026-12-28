<?php

namespace App\Console\Commands;

use App\Services\Simak\SimakSyncService;
use Illuminate\Console\Command;

class SimakSyncCommand extends Command
{
    protected $signature = 'simak:sync
        {jenis=all : Jenis sinkronisasi: master, mahasiswa, pembayaran, kirim-maba, atau all}
        {--tahun= : Filter TahunID (contoh: 20251 atau 2025)}
        {--prodi= : Filter kode/nama prodi}
        {--max-pages=200 : Batas maksimal halaman paginasi}
        {--trigger=manual : Sumber eksekusi (manual atau scheduler)}';

    protected $description = 'Sinkronisasi data antara InformasiData dan API SIMAK V2';

    public function handle(SimakSyncService $sync): int
    {
        $jenis = strtolower(trim((string) $this->argument('jenis')));
        $tahun = $this->option('tahun') ?: null;
        $prodi = $this->option('prodi') ?: null;
        $maxPages = max(1, (int) $this->option('max-pages'));
        $trigger = in_array($this->option('trigger'), ['manual', 'scheduler'], true)
            ? (string) $this->option('trigger')
            : 'manual';

        $this->info("Menjalankan sinkronisasi SIMAK [{$jenis}] (trigger: {$trigger})...");

        $logs = match ($jenis) {
            'master' => [$sync->syncMaster($tahun, $prodi, min($maxPages, 50), $trigger)],
            'mahasiswa' => [$sync->syncMahasiswa($tahun, $prodi, $maxPages, $trigger)],
            'pembayaran' => [$sync->syncPembayaranPmb($tahun, $prodi, null, 500, $trigger)],
            'kirim-maba', 'kirim_maba' => [$sync->kirimMahasiswaBaru($tahun, $prodi, 200, $trigger)],
            'all' => array_values($sync->syncAll($tahun, $prodi, $trigger)),
            default => null,
        };

        if ($logs === null) {
            $this->error("Jenis tidak dikenal: {$jenis}. Gunakan: master, mahasiswa, pembayaran, kirim-maba, atau all.");

            return self::INVALID;
        }

        $hasFailure = false;
        foreach ($logs as $log) {
            $line = "[{$log->jenis}] status={$log->status} | {$log->ringkasan}";
            if ($log->status === 'failed') {
                $hasFailure = true;
                $this->error($line);
            } elseif ($log->status === 'partial') {
                $this->warn($line);
            } else {
                $this->info($line);
            }
        }

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }
}
