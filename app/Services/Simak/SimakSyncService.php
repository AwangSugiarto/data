<?php

namespace App\Services\Simak;

use App\Models\CalonMahasiswa;
use App\Models\DimFakultas;
use App\Models\DimProgramStudi;
use App\Models\DimStatusMahasiswa;
use App\Models\DimTahunAkademik;
use App\Models\Mahasiswa;
use App\Models\SimakMahasiswaCache;
use App\Models\SimakRekapKampus;
use App\Models\SimakRekapMahasiswa;
use App\Models\SimakSyncLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class SimakSyncService
{
    public function __construct(
        private readonly SimakClient $client,
    ) {}

    /**
     * 1. Sinkronisasi Master Data (Fakultas, Program Studi, Status Mahasiswa) dari SIMAK.
     */
    public function syncMaster(
        ?string $tahunId = null,
        ?string $prodi = null,
        int $maxPages = 20,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(300);
        $log = $this->startLog('master', $trigger, $userId, $tahunId, $prodi, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            $this->reportProgress($log, $stats, 10, 100, 'Menyiapkan master status mahasiswa...');
            // Pastikan status mahasiswa standar SIMAK tersedia di dim_status_mahasiswas
            $defaultStatuses = [
                ['kode_status' => 'A', 'nama_status' => 'Aktif', 'warna' => 'green', 'is_aktif_akademik' => true, 'urutan' => 1],
                ['kode_status' => 'C', 'nama_status' => 'Cuti', 'warna' => 'yellow', 'is_aktif_akademik' => false, 'urutan' => 2],
                ['kode_status' => 'N', 'nama_status' => 'Stop Out', 'warna' => 'amber', 'is_aktif_akademik' => false, 'urutan' => 3],
                ['kode_status' => 'L', 'nama_status' => 'Lulus', 'warna' => 'indigo', 'is_aktif_akademik' => false, 'urutan' => 4],
                ['kode_status' => 'D', 'nama_status' => 'Drop Out', 'warna' => 'red', 'is_aktif_akademik' => false, 'urutan' => 5],
                ['kode_status' => 'K', 'nama_status' => 'Mengundurkan Diri', 'warna' => 'orange', 'is_aktif_akademik' => false, 'urutan' => 6],
                ['kode_status' => 'M', 'nama_status' => 'Meninggal', 'warna' => 'gray', 'is_aktif_akademik' => false, 'urutan' => 7],
            ];

            foreach ($defaultStatuses as $st) {
                $stats['total']++;
                $existing = DimStatusMahasiswa::where('kode_status', $st['kode_status'])
                    ->orWhereRaw('LOWER(nama_status) = ?', [strtolower($st['nama_status'])])
                    ->first();
                if (! $existing) {
                    DimStatusMahasiswa::create($st);
                    $stats['created']++;
                } else {
                    if (blank($existing->kode_status)) {
                        $existing->update(['kode_status' => $st['kode_status']]);
                        $stats['updated']++;
                    } else {
                        $stats['skipped']++;
                    }
                }
            }

            // Tarik Fakultas & Prodi dari endpoint resmi GET /prodi
            $seenFakultas = [];
            $seenProdi = [];
            $prodiRows = [];

            try {
                $prodiRows = $this->client->fetchProdi();
            } catch (Throwable $e) {
                $errors[] = 'GET /prodi: ' . $e->getMessage();
            }

            if (! empty($prodiRows)) {
                $totalProdiRows = count($prodiRows);
                $this->reportProgress($log, $stats, 20, 100, "Memproses {$totalProdiRows} prodi & fakultas dari SIMAK...");
                foreach ($prodiRows as $idx => $row) {
                    $fakultasNama = trim((string) ($row['NamaFakultas'] ?? $row['Fakultas'] ?? ''));
                    $fakultasKode = trim((string) ($row['KodeFakultas'] ?? ''));
                    $prodiKode = trim((string) ($row['KodeProdi'] ?? $row['ProdiID'] ?? ''));
                    $prodiNama = trim((string) ($row['NamaProdi'] ?? $row['Prodi'] ?? ''));

                    $fakultas = null;
                    if ($fakultasNama !== '') {
                        $fKey = strtolower($this->normalizeFakultasName($fakultasNama));
                        if (! isset($seenFakultas[$fKey])) {
                            $stats['total']++;
                            [$fakultas, $action] = $this->upsertFakultas($fakultasNama, $fakultasKode);
                            $seenFakultas[$fKey] = $fakultas;
                            $stats[$action]++;
                        } else {
                            $fakultas = $seenFakultas[$fKey];
                        }
                    }

                    if ($prodiNama !== '' || $prodiKode !== '') {
                        $pKey = strtolower($prodiKode . '|' . $prodiNama);
                        if (! isset($seenProdi[$pKey])) {
                            $stats['total']++;
                            [$prodiModel, $action] = $this->upsertProdi($prodiKode, $prodiNama, $fakultas);
                            $seenProdi[$pKey] = $prodiModel;
                            $stats[$action]++;
                        }
                    }
                }
            } else {
                // Fallback ke GET /mahasiswa jika /prodi tidak tersedia
                $page = 1;
                while ($page <= $maxPages) {
                    $result = $this->client->fetchMahasiswaPage($page, $tahunId, $prodi);
                    $rows = $result['data'];
                    if (empty($rows)) {
                        break;
                    }

                    foreach ($rows as $row) {
                        $fakultasNama = trim((string) ($row['Fakultas'] ?? $row['NamaFakultas'] ?? ''));
                        $prodiKode = trim((string) ($row['ProdiID'] ?? $row['KodeProdi'] ?? ''));
                        $prodiNama = trim((string) ($row['Prodi'] ?? $row['NamaProdi'] ?? ''));

                        $fakultas = null;
                        if ($fakultasNama !== '') {
                            $fKey = strtolower($this->normalizeFakultasName($fakultasNama));
                            if (! isset($seenFakultas[$fKey])) {
                                $stats['total']++;
                                [$fakultas, $action] = $this->upsertFakultas($fakultasNama);
                                $seenFakultas[$fKey] = $fakultas;
                                $stats[$action]++;
                            } else {
                                $fakultas = $seenFakultas[$fKey];
                            }
                        }

                        if ($prodiNama !== '' || $prodiKode !== '') {
                            $pKey = strtolower($prodiKode . '|' . $prodiNama);
                            if (! isset($seenProdi[$pKey])) {
                                $stats['total']++;
                                [$prodiModel, $action] = $this->upsertProdi($prodiKode, $prodiNama, $fakultas);
                                $seenProdi[$pKey] = $prodiModel;
                                $stats[$action]++;
                            }
                        }
                    }

                    $pagination = $result['pagination'];
                    $lastPage = (int) ($pagination['last_page'] ?? $pagination['total_pages'] ?? 0);
                    if ($lastPage > 0 && $page >= $lastPage) {
                        break;
                    }
                    if (count($rows) < 50 && $lastPage === 0) {
                        break;
                    }
                    $page++;
                }
            }

            // Tambahan dari GET /kurikulum hanya jika GET /prodi kosong
            if (empty($prodiRows)) {
                try {
                    $kurikulums = $this->client->fetchKurikulum();
                    foreach ($kurikulums as $k) {
                        $namaProdi = trim((string) ($k['NamaProdi'] ?? ''));
                        $kodeProdi = trim((string) ($k['ProdiID'] ?? ''));
                        if ($namaProdi === '' && $kodeProdi === '') {
                            continue;
                        }
                        $pKey = strtolower($kodeProdi . '|' . $namaProdi);
                        if (! isset($seenProdi[$pKey])) {
                            $stats['total']++;
                            [$prodiModel, $action] = $this->upsertProdi($kodeProdi, $namaProdi, null);
                            $seenProdi[$pKey] = $prodiModel;
                            $stats[$action]++;
                        }
                    }
                } catch (Throwable $e) {
                    $errors[] = 'Kurikulum (opsional): ' . $e->getMessage();
                }
            }

            return $this->finishLog(
                $log,
                empty($errors) ? 'success' : 'partial',
                $stats,
                "Master Data selesai: {$stats['created']} baru, {$stats['updated']} diperbarui, {$stats['skipped']} sudah ada.",
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal sinkronisasi Master Data: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * 1c. Tarik Indeks Ringan (hanya NIM & Nama) dari API SIMAK V2 ke tabel simak_mahasiswa_cache.
     *     Tidak menyimpan data detail; data detail yang sudah pernah dicari tetap utuh.
     */
    public function syncIndeksNimNama(
        ?string $tahunId = null,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(600);
        $log = $this->startLog('indeks_nama', $trigger, $userId, $tahunId, null, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            if (filled($tahunId)) {
                $tahunTargets = [trim($tahunId)];
            } else {
                $cfgTahun = trim((string) config('services.simak.sync_tahun', ''));
                $tahunTargets = $cfgTahun !== ''
                    ? array_values(array_filter(array_map('trim', explode(',', $cfgTahun))))
                    : ['20261', '20252', '20251', '20241', '20231', '20221', '20211', '20201'];
            }

            $totalYears = max(1, count($tahunTargets));
            $this->reportProgress($log, $stats, 1, 100, "Menarik indeks NIM & Nama dari SIMAK ({$totalYears} periode)...");

            foreach ($tahunTargets as $yIdx => $tKode) {
                try {
                    $this->client->fetchMahasiswaIndexBatch($tKode, function (array $batchRows, int $donePage, int $lastPage, int $totalTahun) use ($log, &$stats, $tKode, $yIdx, $totalYears): void {
                        if (! empty($batchRows)) {
                            $now = now();
                            // Deduplikasi per batch berdasarkan NIM agar upsert bersih
                            $unique = [];
                            foreach ($batchRows as $item) {
                                $unique[$item['nim']] = [
                                    'nim' => $item['nim'],
                                    'nama' => $item['nama'],
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ];
                            }
                            $payload = array_values($unique);
                            foreach (array_chunk($payload, 500) as $chunk) {
                                SimakMahasiswaCache::upsert($chunk, ['nim'], ['nama', 'updated_at']);
                            }

                            $countBatch = count($payload);
                            $stats['total'] += $countBatch;
                            $stats['updated'] += $countBatch;
                        }

                        $yearProgress = ($yIdx + ($donePage / max(1, $lastPage))) / $totalYears;
                        $pct = max(2, min(99, (int) round($yearProgress * 100)));
                        $this->reportProgress(
                            $log,
                            $stats,
                            $pct,
                            100,
                            "Periode {$tKode}: halaman {$donePage}/{$lastPage} (" . number_format($stats['total'], 0, ',', '.') . ' NIM & Nama diproses)...'
                        );
                    });
                } catch (Throwable $e) {
                    $stats['failed']++;
                    $errors[] = "Indeks {$tKode}: " . $e->getMessage();
                }
            }

            $totalIndeksSekarang = SimakMahasiswaCache::count();
            $status = empty($errors) ? 'success' : ($stats['total'] > 0 ? 'partial' : 'failed');

            return $this->finishLog(
                $log,
                $status,
                $stats,
                'Indeks NIM & Nama selesai (' . number_format($stats['total'], 0, ',', '.') . " diproses dari {$totalYears} periode): total indeks lokal " . number_format($totalIndeksSekarang, 0, ',', '.') . ' mahasiswa.',
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal menarik indeks NIM & Nama: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * 1b. Sinkronisasi Rekap Cepat (tanpa simpan detail NIM/Nama):
     *     - Statistik kampus global & per tahun: Dosen, Ruangan, Kelas, Jadwal, Total Mahasiswa
     *     - Rekap jumlah mahasiswa per (Tahun Akademik, Program Studi) menggunakan meta.pagination.total (page=1).
     */
    public function syncRekap(
        ?string $tahunId = null,
        ?string $prodi = null,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(300);
        $log = $this->startLog('rekap', $trigger, $userId, $tahunId, $prodi, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            $this->reportProgress($log, $stats, 1, 100, 'Mengambil statistik global (Dosen, Ruangan, Kelas, Mahasiswa)...');

            // 1. Statistik global kampus (Ruangan, Kelas, Jadwal, Mahasiswa total; Dosen Aktif dihitung dari /jadwal)
            $totalRuangan = $this->client->countResource('/ruangan');
            $totalKelasGlobal = $this->client->countResource('/kelas');
            $totalJadwalGlobal = $this->client->countResource('/jadwal');
            $totalMhsGlobal = $this->client->countMahasiswa();
            $latestDosenAktif = (int) (SimakRekapKampus::where('tahun_kode', 'global')->value('total_dosen') ?? 0);

            // 2. Tentukan daftar tahun target
            if (filled($tahunId)) {
                $tahunTargets = [trim($tahunId)];
            } else {
                $cfgTahun = trim((string) config('services.simak.sync_tahun', ''));
                $tahunTargets = $cfgTahun !== ''
                    ? array_values(array_filter(array_map('trim', explode(',', $cfgTahun))))
                    : DimTahunAkademik::orderByDesc('tahun')->limit(5)->pluck('tahun')->map(fn ($t) => (string) $t)->all();
            }

            // 3. Daftar prodi yang punya kode_prodi
            $prodiList = DimProgramStudi::query()
                ->whereNotNull('kode_prodi')
                ->where('kode_prodi', '!=', '')
                ->where('status_terkini', true)
                ->when(filled($prodi), fn ($q) => $q->where('kode_prodi', trim($prodi))->orWhere('nama_prodi', 'like', '%' . trim($prodi) . '%'))
                ->orderBy('id')
                ->get(['id', 'kode_prodi', 'nama_prodi']);

            $totalSteps = max(1, count($tahunTargets) * ($prodiList->count() + 1));
            $doneSteps = 0;

            foreach ($tahunTargets as $tKode) {
                $tahunModel = $this->resolveTahunAkademik($tKode);

                // Rekap kampus per tahun (kelas, jadwal, total mahasiswa, & dosen aktif mengajar dari /jadwal)
                $dosenAktifTahun = 0;
                try {
                    $mhsTahun = $this->client->countMahasiswa($tKode);
                    $kelasTahun = $this->client->countResource('/kelas', ['tahun' => $tKode]);
                    $jadwalStats = $this->client->countDosenAktifMengajar($tKode);
                    $dosenAktifTahun = $jadwalStats['total_dosen_aktif'];
                    $jadwalTahun = $jadwalStats['total_jadwal'];

                    if ($dosenAktifTahun > 0 && ($latestDosenAktif === 0 || $tKode === $tahunTargets[0])) {
                        $latestDosenAktif = $dosenAktifTahun;
                    }

                    SimakRekapKampus::updateOrCreate(
                        ['tahun_kode' => (string) $tahunModel->tahun],
                        [
                            'total_mahasiswa' => $mhsTahun,
                            'total_dosen' => $dosenAktifTahun,
                            'total_ruangan' => $totalRuangan,
                            'total_kelas' => $kelasTahun,
                            'total_jadwal' => $jadwalTahun,
                            'synced_at' => now(),
                        ],
                    );
                } catch (Throwable $e) {
                    $errors[] = "Rekap kampus {$tKode}: " . $e->getMessage();
                }

                $doneSteps++;

                foreach ($prodiList as $p) {
                    $stats['total']++;
                    $doneSteps++;

                    try {
                        $jumlah = $this->client->countMahasiswa($tKode, $p->kode_prodi);
                        $existing = SimakRekapMahasiswa::where('tahun_akademik_id', $tahunModel->id)
                            ->where('program_studi_id', $p->id)
                            ->first();

                        if ($existing) {
                            $existing->update([
                                'jumlah_mahasiswa' => $jumlah,
                                'synced_at' => now(),
                            ]);
                            $stats['updated']++;
                        } else {
                            SimakRekapMahasiswa::create([
                                'tahun_akademik_id' => $tahunModel->id,
                                'program_studi_id' => $p->id,
                                'jumlah_mahasiswa' => $jumlah,
                                'synced_at' => now(),
                            ]);
                            $stats['created']++;
                        }
                    } catch (Throwable $e) {
                        $stats['failed']++;
                        if (count($errors) < 50) {
                            $errors[] = "Tahun {$tKode} Prodi {$p->kode_prodi}: " . $e->getMessage();
                        }
                    }

                    if ($doneSteps % 5 === 0 || $doneSteps === $totalSteps) {
                        $this->reportProgress(
                            $log,
                            $stats,
                            $doneSteps,
                            $totalSteps,
                            "Rekap Tahun {$tKode} — {$doneSteps}/{$totalSteps} titik data (Dosen Aktif: {$dosenAktifTahun}, Ruangan: {$totalRuangan})..."
                        );
                    }
                }
            }

            // Simpan statistik global dengan jumlah Dosen Aktif Mengajar terbaru
            SimakRekapKampus::updateOrCreate(
                ['tahun_kode' => 'global'],
                [
                    'total_mahasiswa' => $totalMhsGlobal,
                    'total_dosen' => $latestDosenAktif,
                    'total_ruangan' => $totalRuangan,
                    'total_kelas' => $totalKelasGlobal,
                    'total_jadwal' => $totalJadwalGlobal,
                    'synced_at' => now(),
                ],
            );

            $status = $stats['failed'] > 0 ? ($stats['created'] + $stats['updated'] > 0 ? 'partial' : 'failed') : 'success';

            return $this->finishLog(
                $log,
                $status,
                $stats,
                "Rekap Cepat selesai (" . count($tahunTargets) . " tahun, {$stats['total']} prodi): {$stats['created']} baru, {$stats['updated']} diperbarui, {$stats['failed']} gagal. (Dosen Aktif: " . number_format($latestDosenAktif) . ", Ruangan: " . number_format($totalRuangan) . ", Kelas: " . number_format($totalKelasGlobal) . ")",
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal sinkronisasi Rekap Cepat: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * 2. Sinkronisasi Data Mahasiswa dari SIMAK (GET /mahasiswa) ke tabel mahasiswas & calon_mahasiswas.
     */
    public function syncMahasiswa(
        ?string $tahunId = null,
        ?string $prodi = null,
        int $maxPages = 200,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(600);
        $log = $this->startLog('mahasiswa', $trigger, $userId, $tahunId, $prodi, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            $this->reportProgress($log, $stats, 0, 0, 'Menghubungi API SIMAK (GET /mahasiswa)...');
            $page = 1;
            while ($page <= $maxPages) {
                $result = $this->client->fetchMahasiswaPage($page, $tahunId, $prodi);
                $rows = $result['data'];
                if (empty($rows)) {
                    break;
                }

                $pagination = $result['pagination'];
                $lastPage = (int) ($pagination['last_page'] ?? $pagination['total_pages'] ?? 0);
                $effectiveLastPage = $lastPage > 0 ? min($lastPage, $maxPages) : $maxPages;
                $totalTarget = (int) ($pagination['total'] ?? 0);
                if ($totalTarget > $maxPages * 50) {
                    $totalTarget = $maxPages * 50;
                }

                foreach ($rows as $row) {
                    $stats['total']++;
                    try {
                        $action = $this->upsertMahasiswaRow($row, $tahunId);
                        $stats[$action]++;
                    } catch (Throwable $e) {
                        $stats['failed']++;
                        if (count($errors) < 50) {
                            $nim = (string) ($row['MhswID'] ?? $row['Nim'] ?? '?');
                            $errors[] = "NIM {$nim}: " . $e->getMessage();
                        }
                    }
                }

                $targetLabel = $totalTarget > 0 ? number_format($totalTarget) : '?';
                $pageLabel = $lastPage > 0 ? "{$page}/{$effectiveLastPage}" : (string) $page;
                $this->reportProgress(
                    $log,
                    $stats,
                    $stats['total'],
                    $totalTarget > 0 ? $totalTarget : max($stats['total'], $effectiveLastPage * 50),
                    "Halaman {$pageLabel} — " . number_format($stats['total']) . " / {$targetLabel} mahasiswa diproses..."
                );

                if ($lastPage > 0 && $page >= $lastPage) {
                    break;
                }
                if (count($rows) < 50 && $lastPage === 0) {
                    break;
                }
                $page++;
            }

            $status = $stats['failed'] > 0 ? ($stats['created'] + $stats['updated'] > 0 ? 'partial' : 'failed') : 'success';

            return $this->finishLog(
                $log,
                $status,
                $stats,
                "Mahasiswa selesai ({$stats['total']} diproses): {$stats['created']} baru, {$stats['updated']} diperbarui, {$stats['skipped']} dilewati, {$stats['failed']} gagal.",
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal sinkronisasi Mahasiswa: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * 3. Cek Status Pembayaran / Registrasi PMB dari SIMAK (GET /payment-status).
     */
    public function syncPembayaranPmb(
        ?string $tahunId = null,
        ?string $prodi = null,
        ?string $billCode = null,
        int $limit = 500,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(300);
        $log = $this->startLog('pembayaran', $trigger, $userId, $tahunId, $prodi, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            $query = CalonMahasiswa::query()
                ->with(['tahunAkademik', 'programStudi'])
                ->where('is_lulus', true)
                ->whereDoesntHave('mahasiswa')
                ->whereNotNull('nomor_pendaftaran')
                ->where('nomor_pendaftaran', '!=', '');

            if (filled($tahunId)) {
                $query->whereHas('tahunAkademik', fn ($q) => $q->where('tahun', (int) $tahunId));
            }
            if (filled($prodi)) {
                $query->whereHas('programStudi', function ($q) use ($prodi) {
                    $q->where('kode_prodi', $prodi)
                        ->orWhere('nama_prodi', 'like', "%{$prodi}%");
                });
            }

            $candidates = $query->limit($limit)->get();
            $totalCandidates = $candidates->count();
            $this->reportProgress($log, $stats, 0, $totalCandidates, "Memeriksa status pembayaran {$totalCandidates} calon mahasiswa...");
            $notFoundCount = 0;
            $unpaidCount = 0;

            foreach ($candidates as $idx => $cama) {
                $stats['total']++;
                $tahunKode = (string) ($cama->tahunAkademik?->tahun ?? $tahunId ?? '');
                if ($tahunKode === '') {
                    $stats['skipped']++;
                    continue;
                }

                try {
                    $res = $this->client->cekPembayaran($cama->nomor_pendaftaran, $tahunKode, $billCode);
                    if ($res['is_lunas']) {
                        $nimBaru = trim((string) ($res['raw']['nim'] ?? $res['raw']['MhswID'] ?? ''));
                        if ($nimBaru === '') {
                            $nimBaru = 'REG-' . $cama->nomor_pendaftaran;
                        }

                        Mahasiswa::updateOrCreate(
                            ['calon_mahasiswa_id' => $cama->id],
                            [
                                'nim' => $nimBaru,
                                'tahun_masuk_id' => $cama->tahun_akademik_id,
                                'kelompok_ukt_id' => $cama->kelompok_ukt_id,
                                'status_akademik' => 'Aktif',
                                'simak_synced_at' => now(),
                            ],
                        );
                        $stats['created']++;
                    } else {
                        $stats['skipped']++;
                        if ($res['status'] === 'NOT_FOUND') {
                            $notFoundCount++;
                        } else {
                            $unpaidCount++;
                        }
                    }
                } catch (Throwable $e) {
                    $stats['failed']++;
                    if (count($errors) < 50) {
                        $errors[] = "No. Daftar {$cama->nomor_pendaftaran}: " . $e->getMessage();
                    }
                }

                if ($stats['total'] % 10 === 0 || $stats['total'] === $totalCandidates) {
                    $this->reportProgress($log, $stats, $stats['total'], $totalCandidates, "Memeriksa {$stats['total']} / {$totalCandidates} calon mahasiswa...");
                }
            }

            $status = $stats['failed'] > 0 ? ($stats['created'] > 0 ? 'partial' : 'failed') : 'success';

            return $this->finishLog(
                $log,
                $status,
                $stats,
                "Cek pembayaran selesai ({$stats['total']} diperiksa): {$stats['created']} lunas & ditetapkan registrasi, {$unpaidCount} belum lunas, {$notFoundCount} belum ada tagihan di SIMAK, {$stats['failed']} gagal.",
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal cek pembayaran PMB: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * 4. Kirim Data Mahasiswa Baru yang sudah registrasi & memiliki NIM ke SIMAK (POST /mahasiswa-baru).
     */
    public function kirimMahasiswaBaru(
        ?string $tahunId = null,
        ?string $prodi = null,
        int $limit = 200,
        string $trigger = 'manual',
        ?int $userId = null,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        @set_time_limit(300);
        $log = $this->startLog('kirim_maba', $trigger, $userId, $tahunId, $prodi, $existingLogId);
        $stats = ['total' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $errors = [];

        try {
            $query = Mahasiswa::query()
                ->with([
                    'tahunMasuk',
                    'kelompokUkt',
                    'calonMahasiswa.programStudi.fakultas',
                    'calonMahasiswa.jalurSeleksi',
                    'calonMahasiswa.tahunAkademik',
                    'calonMahasiswa.wilayah',
                    'calonMahasiswa.warganegara',
                ])
                ->whereNotNull('nim')
                ->where('nim', '!=', '')
                ->whereNull('simak_pushed_at')
                ->whereHas('calonMahasiswa', fn ($q) => $q->where('nomor_pendaftaran', 'not like', 'SIMAK-%'));

            if (filled($tahunId)) {
                $query->where(function ($q) use ($tahunId) {
                    $q->whereHas('tahunMasuk', fn ($t) => $t->where('tahun', (int) $tahunId))
                        ->orWhereHas('calonMahasiswa.tahunAkademik', fn ($t) => $t->where('tahun', (int) $tahunId));
                });
            }
            if (filled($prodi)) {
                $query->whereHas('calonMahasiswa.programStudi', function ($q) use ($prodi) {
                    $q->where('kode_prodi', $prodi)
                        ->orWhere('nama_prodi', 'like', "%{$prodi}%");
                });
            }

            $list = $query->limit($limit)->get();
            $totalList = $list->count();
            $this->reportProgress($log, $stats, 0, $totalList, "Mengirim {$totalList} mahasiswa baru ke SIMAK...");

            foreach ($list as $mhs) {
                $stats['total']++;
                $cama = $mhs->calonMahasiswa;
                if (! $cama) {
                    $stats['skipped']++;
                    continue;
                }

                $payload = [
                    'nim' => $mhs->nim,
                    'nomor_peserta' => $cama->nomor_pendaftaran,
                    'tahun_akademik' => (string) ($mhs->tahunMasuk?->tahun ?? $cama->tahunAkademik?->tahun ?? ''),
                    'jalur_masuk' => $cama->jalurSeleksi?->nama_jalur,
                    'nama_lengkap' => $cama->nama,
                    'jenis_kelamin' => $cama->jenis_kelamin,
                    'kode_prodi' => $cama->programStudi?->kode_prodi,
                    'nama_prodi' => $cama->programStudi?->nama_prodi,
                    'kode_fakultas' => $cama->programStudi?->fakultas?->kode_fakultas,
                    'kelompok_ukt' => $mhs->kelompokUkt?->nama_kelompok ?? $cama->kelompokUkt?->nama_kelompok,
                    'biodata_pddikti' => [
                        'nisn' => $cama->nisn,
                        'asal_sekolah' => $cama->asal_sekolah,
                        'npsn' => $cama->npsn,
                        'kewarganegaraan' => $cama->warganegara?->nama_negara ?? 'ID',
                        'provinsi' => $cama->wilayah?->provinsi ?? null,
                        'kabupaten_kota' => $cama->wilayah?->kabupaten_kota ?? null,
                    ],
                ];

                try {
                    $this->client->kirimMahasiswaBaru($payload);
                    $mhs->forceFill([
                        'simak_pushed_at' => now(),
                        'simak_last_error' => null,
                    ])->save();
                    $stats['created']++;
                } catch (Throwable $e) {
                    $mhs->forceFill(['simak_last_error' => $e->getMessage()])->save();
                    $stats['failed']++;
                    if (count($errors) < 50) {
                        $errors[] = "NIM {$mhs->nim}: " . $e->getMessage();
                    }
                }

                if ($stats['total'] % 10 === 0 || $stats['total'] === $totalList) {
                    $this->reportProgress($log, $stats, $stats['total'], $totalList, "Mengirim {$stats['total']} / {$totalList} mahasiswa baru...");
                }
            }

            $status = $stats['failed'] > 0 ? ($stats['created'] > 0 ? 'partial' : 'failed') : 'success';

            return $this->finishLog(
                $log,
                $status,
                $stats,
                "Kirim mahasiswa baru selesai ({$stats['total']} diproses): {$stats['created']} terkirim, {$stats['skipped']} dilewati, {$stats['failed']} gagal.",
                $errors,
            );
        } catch (Throwable $e) {
            $stats['failed']++;
            $errors[] = $e->getMessage();

            return $this->finishLog($log, 'failed', $stats, 'Gagal kirim mahasiswa baru: ' . $e->getMessage(), $errors);
        }
    }

    /**
     * Jalankan semua 4 jenis sinkronisasi berurutan.
     *
     * @return array<string, SimakSyncLog>
     */
    public function syncAll(?string $tahunId = null, ?string $prodi = null, string $trigger = 'manual', ?int $userId = null): array
    {
        return [
            'master' => $this->syncMaster($tahunId, $prodi, 20, $trigger, $userId),
            'mahasiswa' => $this->syncMahasiswa($tahunId, $prodi, 200, $trigger, $userId),
            'pembayaran' => $this->syncPembayaranPmb($tahunId, $prodi, null, 500, $trigger, $userId),
            'kirim_maba' => $this->kirimMahasiswaBaru($tahunId, $prodi, 200, $trigger, $userId),
        ];
    }

    /**
     * Upsert 1 baris data mahasiswa dari respons GET /mahasiswa SIMAK.
     *
     * @param  array<string, mixed>  $row
     * @return 'created'|'updated'|'skipped'
     */
    private function upsertMahasiswaRow(array $row, ?string $fallbackTahunId = null): string
    {
        $nim = trim((string) ($row['MhswID'] ?? $row['Nim'] ?? $row['nim'] ?? $row['NIM'] ?? ''));
        $nama = trim((string) ($row['Nama'] ?? $row['nama'] ?? $row['nama_lengkap'] ?? ''));

        if ($nim === '' || $nama === '') {
            return 'skipped';
        }

        $fakultasNama = trim((string) ($row['Fakultas'] ?? $row['NamaFakultas'] ?? ''));
        $fakultas = $fakultasNama !== '' ? $this->upsertFakultas($fakultasNama)[0] : null;

        $prodiKode = trim((string) ($row['ProdiID'] ?? $row['KodeProdi'] ?? ''));
        $prodiNama = trim((string) ($row['Prodi'] ?? $row['NamaProdi'] ?? ''));
        $prodi = ($prodiKode !== '' || $prodiNama !== '')
            ? $this->upsertProdi($prodiKode, $prodiNama, $fakultas)[0]
            : $this->upsertProdi('SIMAK-LAIN', 'Program Studi Lainnya (SIMAK)', $fakultas)[0];

        $tahunRaw = trim((string) ($row['TahunID'] ?? $row['tahun_masuk'] ?? $fallbackTahunId ?? ''));
        $tahunAkademik = $this->resolveTahunAkademik($tahunRaw, $nim);

        $statusAkademik = $this->mapStatusAkademik(
            (string) ($row['StatusMhswID'] ?? ''),
            (string) ($row['StatusMhsw'] ?? $row['status'] ?? ''),
            $row['TanggalLulus'] ?? $row['tanggal_lulus'] ?? null,
        );

        $tanggalLulus = $this->parseDate($row['TanggalLulus'] ?? $row['tanggal_lulus'] ?? null);
        $jkRaw = strtoupper(trim((string) ($row['Kelamin'] ?? $row['jenis_kelamin'] ?? '')));
        $jenisKelamin = match ($jkRaw) {
            'L', 'LAKI-LAKI', 'P_M', 'M' => 'L',
            'P', 'W', 'PEREMPUAN', 'WANITA', 'F' => 'P',
            default => null,
        };

        $existing = Mahasiswa::with('calonMahasiswa')->where('nim', $nim)->first();

        if ($existing) {
            $existing->update([
                'tahun_masuk_id' => $tahunAkademik?->id ?? $existing->tahun_masuk_id,
                'status_akademik' => $statusAkademik,
                'tanggal_lulus' => $tanggalLulus ?? $existing->tanggal_lulus,
                'simak_synced_at' => now(),
                'simak_pushed_at' => $existing->simak_pushed_at ?? now(),
            ]);

            if ($existing->calonMahasiswa) {
                $existing->calonMahasiswa->update(array_filter([
                    'nama' => $nama,
                    'program_studi_id' => $prodi?->id,
                    'jenis_kelamin' => $jenisKelamin,
                ], fn ($v) => $v !== null));
            }

            return 'updated';
        }

        // Cari CalonMahasiswa terkait berdasarkan nomor pendaftaran atau buat baru
        $noDaftar = trim((string) ($row['PMBID'] ?? $row['NoPendaftaran'] ?? ''));
        $cama = null;
        if ($noDaftar !== '') {
            $cama = CalonMahasiswa::where('nomor_pendaftaran', $noDaftar)->first();
        }
        if (! $cama) {
            $cama = CalonMahasiswa::where('nomor_pendaftaran', 'SIMAK-' . $nim)->first();
        }

        if (! $cama) {
            $cama = CalonMahasiswa::create([
                'nomor_pendaftaran' => $noDaftar !== '' ? $noDaftar : 'SIMAK-' . $nim,
                'nama' => $nama,
                'tahun_akademik_id' => $tahunAkademik?->id,
                'program_studi_id' => $prodi?->id,
                'jenis_kelamin' => $jenisKelamin,
                'is_lulus' => true,
            ]);
        }

        Mahasiswa::updateOrCreate(
            ['calon_mahasiswa_id' => $cama->id],
            [
                'nim' => $nim,
                'tahun_masuk_id' => $tahunAkademik?->id ?? $cama->tahun_akademik_id,
                'status_akademik' => $statusAkademik,
                'tanggal_lulus' => $tanggalLulus,
                'simak_synced_at' => now(),
                'simak_pushed_at' => now(),
            ],
        );

        return 'created';
    }

    /**
     * Hilangkan awalan "Fakultas " agar cocok dengan master lokal (mis. "Syariah dan Hukum").
     */
    private function normalizeFakultasName(string $nama): string
    {
        return trim((string) preg_replace('/^fakultas\s+/i', '', trim($nama)));
    }

    /**
     * Hilangkan awalan jenjang (S1/S2/S3/D3/Profesi) saat mencocokkan nama prodi.
     */
    private function normalizeProdiName(string $nama): string
    {
        return trim((string) preg_replace('/^(s1|s2|s3|d3|d4|profesi)\s+/i', '', trim($nama)));
    }

    /**
     * @return array{0: DimFakultas, 1: 'created'|'updated'|'skipped'}
     */
    private function upsertFakultas(string $nama, ?string $kodeSimak = null): array
    {
        $clean = trim($nama);
        $stripped = $this->normalizeFakultasName($clean);

        $existing = DimFakultas::whereRaw('LOWER(nama_fakultas) = ?', [strtolower($clean)])
            ->orWhereRaw('LOWER(nama_fakultas) = ?', [strtolower($stripped)])
            ->orWhereRaw('LOWER(nama_fakultas) = ?', [strtolower('Fakultas ' . $stripped)])
            ->first();

        if ($existing) {
            return [$existing, 'skipped'];
        }

        $words = preg_split('/\s+/', $stripped) ?: [];
        $initials = '';
        foreach ($words as $w) {
            if ($w !== '' && ! in_array(strtolower($w), ['dan', 'di', 'of'], true)) {
                $initials .= strtoupper($w[0]);
            }
        }
        $kode = 'F' . $initials;
        if (strlen($kode) < 2) {
            $kode = filled($kodeSimak) ? 'FAK-' . $kodeSimak : 'FAK';
        }
        if (DimFakultas::where('kode_fakultas', $kode)->exists()) {
            $kode .= '-' . ($kodeSimak ?: random_int(10, 99));
        }

        $created = DimFakultas::create([
            'nama_fakultas' => $stripped !== '' ? $stripped : $clean,
            'kode_fakultas' => $kode,
            'status_terkini' => true,
        ]);

        return [$created, 'created'];
    }

    /**
     * @return array{0: DimProgramStudi, 1: 'created'|'updated'|'skipped'}
     */
    private function upsertProdi(string $kode, string $nama, ?DimFakultas $fakultas): array
    {
        $cleanKode = trim($kode);
        $cleanNama = trim($nama);
        $strippedNama = $this->normalizeProdiName($cleanNama);
        $jenjang = $this->guessJenjang($cleanNama);

        $existing = null;
        if ($cleanKode !== '') {
            $existing = DimProgramStudi::where(function ($q) use ($cleanKode) {
                $q->where('kode_prodi', $cleanKode)
                    ->orWhere('kode_dikti', $cleanKode);
            })
                ->when($fakultas, fn ($q) => $q->orderByRaw('CASE WHEN fakultas_id = ? THEN 0 ELSE 1 END', [$fakultas->id]))
                ->orderByDesc('status_terkini')
                ->orderBy('id')
                ->first();
        }
        if (! $existing && $cleanNama !== '') {
            $existing = DimProgramStudi::where(function ($q) use ($cleanNama, $strippedNama, $jenjang) {
                $q->whereRaw('LOWER(nama_prodi) = ?', [strtolower($cleanNama)])
                    ->orWhere(function ($q2) use ($strippedNama, $jenjang) {
                        $q2->whereRaw('LOWER(nama_prodi) = ?', [strtolower($strippedNama)])
                            ->where('jenjang', $jenjang);
                    });
            })
                ->when($fakultas, fn ($q) => $q->orderByRaw('CASE WHEN fakultas_id = ? THEN 0 ELSE 1 END', [$fakultas->id]))
                ->orderByDesc('status_terkini')
                ->orderBy('id')
                ->first();
        }

        if ($existing) {
            $updates = [];
            if ($cleanKode !== '' && blank($existing->kode_prodi)) {
                $updates['kode_prodi'] = $cleanKode;
            }
            if ($cleanKode !== '' && blank($existing->kode_dikti) && ctype_digit($cleanKode)) {
                $updates['kode_dikti'] = $cleanKode;
            }
            if ($fakultas && ! $existing->fakultas_id) {
                $updates['fakultas_id'] = $fakultas->id;
            }
            if (! empty($updates)) {
                $existing->update($updates);

                return [$existing, 'updated'];
            }

            return [$existing, 'skipped'];
        }

        $fakultasId = $fakultas?->id ?? DimFakultas::query()->value('id');
        if (! $fakultasId) {
            $fakultasId = $this->upsertFakultas('Umum / SIMAK')[0]->id;
        }

        $created = DimProgramStudi::create([
            'fakultas_id' => $fakultasId,
            'nama_prodi' => $strippedNama !== '' ? $strippedNama : ($cleanNama !== '' ? $cleanNama : $cleanKode),
            'kode_prodi' => $cleanKode !== '' ? $cleanKode : Str::upper(Str::substr(Str::slug($cleanNama, ''), 0, 10)),
            'kode_dikti' => ctype_digit($cleanKode) ? $cleanKode : null,
            'jenjang' => $jenjang,
            'status_terkini' => false,
            'keterangan' => 'Otomatis dari API SIMAK (menunggu verifikasi aktif di Master Prodi)',
        ]);

        return [$created, 'created'];
    }

    private function resolveTahunAkademik(string $tahunRaw, string $nim = ''): DimTahunAkademik
    {
        $digits = preg_replace('/\D/', '', $tahunRaw);
        $kode = null;

        if ($digits !== '' && strlen($digits) >= 4) {
            $kode = strlen($digits) === 4 ? (int) ($digits . '1') : (int) substr($digits, 0, 5);
        } elseif (preg_match('/^(\d{2})/', trim($nim), $m)) {
            $yy = (int) $m[1];
            $maxYY = ((int) date('y')) + 1;
            if ($yy <= $maxYY) {
                $kode = (int) sprintf('20%02d1', $yy);
            } elseif ($yy >= 80) {
                $kode = (int) sprintf('19%02d1', $yy);
            }
        }

        if ($kode === null) {
            $latest = DimTahunAkademik::orderByDesc('tahun')->first();
            if ($latest) {
                return $latest;
            }
            $kode = (int) (date('Y') . '1');
        }

        $tahun4 = substr((string) $kode, 0, 4);
        $smt = substr((string) $kode, 4, 1) === '2' ? 'Genap' : 'Ganjil';

        return DimTahunAkademik::firstOrCreate(
            ['tahun' => $kode],
            ['keterangan' => "Tahun Akademik {$tahun4} {$smt} (SIMAK)"],
        );
    }

    private function mapStatusAkademik(string $kode, string $label, mixed $tanggalLulus): string
    {
        $k = strtoupper(trim($kode));
        $l = strtolower(trim($label));

        if ($k === 'L' || str_contains($l, 'lulus') || str_contains($l, 'alumni') || filled($tanggalLulus)) {
            return 'Lulus';
        }
        if ($k === 'D' || str_contains($l, 'drop') || $l === 'do') {
            return 'Drop Out';
        }
        if ($k === 'K' || str_contains($l, 'undur') || str_contains($l, 'keluar')) {
            return 'Mengundurkan Diri';
        }
        if ($k === 'M' || str_contains($l, 'meninggal')) {
            return 'Meninggal';
        }
        if ($k === 'C' || $k === 'N' || str_contains($l, 'cuti') || str_contains($l, 'stop') || str_contains($l, 'non')) {
            return 'Stop Out';
        }

        return 'Aktif';
    }

    private function guessJenjang(string $namaProdi): string
    {
        $upper = strtoupper($namaProdi);
        if (str_contains($upper, 'S3') || str_contains($upper, 'DOKTOR')) {
            return 'S3';
        }
        if (str_contains($upper, 'S2') || str_contains($upper, 'MAGISTER')) {
            return 'S2';
        }
        if (str_contains($upper, 'D3') || str_contains($upper, 'DIPLOMA')) {
            return 'D3';
        }
        if (str_contains($upper, 'PROFESI') || str_contains($upper, 'PPG')) {
            return 'Profesi';
        }

        return 'S1';
    }

    private function parseDate(mixed $value): ?string
    {
        if (! filled($value)) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '' || str_starts_with($str, '0000-00-00')) {
            return null;
        }
        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    public static function progressCacheKey(int $logId): string
    {
        return "simak_sync_progress_{$logId}";
    }

    /**
     * @param  array{total: int, created: int, updated: int, skipped: int, failed: int}  $stats
     */
    private function reportProgress(SimakSyncLog $log, array $stats, int $current, int $total, string $message): void
    {
        $percent = $total > 0 ? min(99, (int) round(($current / $total) * 100)) : 0;

        Cache::put(self::progressCacheKey($log->id), [
            'current' => $current,
            'total' => $total,
            'percent' => $percent,
            'message' => $message,
            'updated_at' => now()->format('H:i:s'),
        ], 900);

        $log->update([
            'total_diproses' => $stats['total'],
            'created_count' => $stats['created'],
            'updated_count' => $stats['updated'],
            'skipped_count' => $stats['skipped'],
            'failed_count' => $stats['failed'],
            'ringkasan' => $message,
        ]);
    }

    private function startLog(
        string $jenis,
        string $trigger,
        ?int $userId,
        ?string $tahunId,
        ?string $prodi,
        ?int $existingLogId = null,
    ): SimakSyncLog {
        if ($existingLogId !== null) {
            $existing = SimakSyncLog::find($existingLogId);
            if ($existing) {
                $existing->update([
                    'status' => 'running',
                    'started_at' => $existing->started_at ?? now(),
                ]);

                return $existing;
            }
        }

        return SimakSyncLog::create([
            'jenis' => $jenis,
            'trigger' => $trigger,
            'user_id' => $userId,
            'status' => 'running',
            'filter_tahun' => filled($tahunId) ? trim($tahunId) : null,
            'filter_prodi' => filled($prodi) ? trim($prodi) : null,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array{total: int, created: int, updated: int, skipped: int, failed: int}  $stats
     * @param  list<string>  $errors
     */
    private function finishLog(
        SimakSyncLog $log,
        string $status,
        array $stats,
        string $ringkasan,
        array $errors = [],
    ): SimakSyncLog {
        Cache::forget(self::progressCacheKey($log->id));

        $log->update([
            'status' => $status,
            'total_diproses' => $stats['total'],
            'created_count' => $stats['created'],
            'updated_count' => $stats['updated'],
            'skipped_count' => $stats['skipped'],
            'failed_count' => $stats['failed'],
            'ringkasan' => $ringkasan,
            'detail_errors' => ! empty($errors) ? $errors : null,
            'finished_at' => now(),
        ]);

        \App\Http\Controllers\LandingController::clearCache();

        return $log->fresh();
    }
}
