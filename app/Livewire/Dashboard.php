<?php

namespace App\Livewire;

use App\Models\CalonMahasiswa;
use App\Models\DimFakultas;
use App\Models\DimJalurSeleksi;
use App\Models\DimKelompokUkt;
use App\Models\DimProgramStudi;
use App\Models\DimTahunAkademik;
use App\Models\DimWarganegara;
use App\Models\DimWilayah;
use App\Models\FactKelulusan;
use App\Models\FactKuota;
use App\Models\FactPendaftaran;
use App\Models\FactPendaftarIndividu;
use App\Models\FactRegistrasi;
use App\Models\PmbDayaTampung;
use App\Models\PmbPeminatAgregat;
use App\Models\SimakRekapMahasiswa;
use App\Services\Simak\SimakClient;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Dashboard extends Component
{
    // Filter global
    public int|string|null $tahunId   = '';
    public string          $filterTahun4 = '';   // 4-digit tahun, mis. '2026', '2025'
    public string          $filterSemester = ''; // '' = Semua Semester, '1' = Ganjil, '2' = Genap
    public int|string|null $fakultasId = '';
    public int|string|null $prodiId    = '';
    public string|null     $jalurId    = '';
    public string          $filterWilayahStatus = 'aktif'; // 'aktif' | 'pendaftar' | 'lulus'
    public string          $activeTab = 'overview';
    public bool            $loadUktProdi = false;

    // Filter Khusus Top Sekolah
    public string $searchSekolah = '';
    public string $filterJenisSekolah = '';

    // Filter Drill-down Wilayah
    public ?string $selectedProvinsi = null;
    public ?string $selectedKabupaten = null;
    public array $rekapKabupaten = [];
    public array $mahasiswaList = [];
    public bool $showRekapModal = false;
    public bool $showMahasiswaModal = false;

    /** @var array<string, array<string, mixed>|null> */
    private array $simakRekapMemo = [];

    /**
     * Pecah pilihan filter tahunId (bisa ID DimTahunAkademik tunggal untuk semester 5 digit,
     * atau 'y:2025' untuk Tahun Masehi gabungan 20251+20252) menjadi metadata lengkap.
     *
     * @return array{is_masehi: bool, year4: string, tahun_kode: string, ids: list<int>, is_genap: bool, label: string}
     */
    private function resolveTahunFilter(int|string|null $overrideTahunId = null): array
    {
        $val = (string) ($overrideTahunId !== null ? $overrideTahunId : $this->tahunId);
        if ($val === '') {
            return ['is_masehi' => false, 'year4' => '', 'tahun_kode' => '', 'ids' => [], 'is_genap' => false, 'label' => 'Semua'];
        }

        if (str_starts_with($val, 'y:')) {
            $year4 = substr($val, 2, 4);
            $rows = DimTahunAkademik::whereRaw('LEFT(CAST(tahun AS CHAR), 4) = ?', [$year4])
                ->orderByDesc('tahun')
                ->get(['id', 'tahun']);
            $latestKode = (string) ($rows->first()?->tahun ?? ($year4 . '1'));

            return [
                'is_masehi' => true,
                'year4' => $year4,
                'tahun_kode' => $latestKode,
                'ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
                'is_genap' => false,
                'label' => "Tahun {$year4} ({$year4}1 + {$year4}2)",
            ];
        }

        $row = DimTahunAkademik::find((int) $val);
        $kode = (string) ($row?->tahun ?? '');
        $year4 = strlen($kode) >= 4 ? substr($kode, 0, 4) : $kode;

        return [
            'is_masehi' => false,
            'year4' => $year4,
            'tahun_kode' => $kode,
            'ids' => $row ? [(int) $row->id] : [],
            'is_genap' => strlen($kode) === 5 && str_ends_with($kode, '2'),
            'label' => $kode !== '' ? $kode : 'Semua',
        ];
    }

    /**
     * Ambil rekap dari GET /rekap-mahasiswa SIMAK V2 (cached 10 menit di SimakClient + memo per request).
     * Untuk filter semester 5 digit (mis. 20252), mencoba angkatan 5 digit terlebih dahulu, lalu fallback 4 digit jika SIMAK belum mendukung.
     *
     * @return array<string, mixed>|null
     */
    private function getSimakRekap(int|string|null $tahunId = null): ?array
    {
        $meta = $this->resolveTahunFilter($tahunId);
        $tahunKode = $meta['tahun_kode'];
        $prodiKode = $this->prodiId ? (string) (DimProgramStudi::find($this->prodiId)?->kode_prodi ?? '') : '';
        $fakultasKode = (! $prodiKode && $this->fakultasId)
            ? (string) (DimFakultas::find($this->fakultasId)?->kode_fakultas ?? '')
            : '';

        $key = ($meta['is_masehi'] ? 'y:' . $meta['year4'] : $tahunKode) . "|{$fakultasKode}|{$prodiKode}";
        if (array_key_exists($key, $this->simakRekapMemo)) {
            return $this->simakRekapMemo[$key];
        }

        $baseFilters = [];
        if ($tahunKode !== '') {
            $baseFilters['tahun_akademik'] = $tahunKode;
        }
        if ($prodiKode !== '') {
            $baseFilters['prodi'] = $prodiKode;
        } elseif ($fakultasKode !== '') {
            $baseFilters['fakultas'] = $fakultasKode;
        }

        $client = app(SimakClient::class);
        $res = null;

        // Jika memilih per-semester 5 digit (mis. 20252 / 20251), coba kirim angkatan 5 digit dulu (future-proof)
        if (! $meta['is_masehi'] && strlen($tahunKode) === 5 && ctype_digit($tahunKode)) {
            $res = $client->fetchRekapMahasiswa(array_merge($baseFilters, ['angkatan' => $tahunKode]));
            if ($res !== null) {
                $res['_angkatan_exact_5digit'] = true;
            }
        }

        // Fallback ke angkatan 4 digit (Tahun Masehi) bila SIMAK belum mendukung angkatan 5 digit atau mode Tahun Masehi
        if ($res === null) {
            $filters4 = $baseFilters;
            if ($meta['year4'] !== '' && ctype_digit($meta['year4'])) {
                $filters4['angkatan'] = $meta['year4'];
            }
            $res = $client->fetchRekapMahasiswa($filters4);
            if ($res === null && isset($filters4['fakultas'])) {
                unset($filters4['fakultas']);
                $res = $client->fetchRekapMahasiswa($filters4);
            }
            if ($res !== null) {
                $res['_angkatan_exact_5digit'] = false;
            }
        }

        return $this->simakRekapMemo[$key] = $res;
    }

    public function mount(): void
    {
        // Default ke tahun terbaru yang memiliki data pendaftaran (agregat maupun individu)
        $latest = DimTahunAkademik::where(function($q) {
            $q->whereHas('factPendaftaran')
              ->orWhereHas('calonMahasiswa');
        })->orderByDesc('tahun')->first();
        
        // Fallback jika belum ada data sama sekali
        if (!$latest) {
            $latest = DimTahunAkademik::orderByDesc('tahun')->first();
        }

        if ($latest) {
            $this->tahunId = $latest->id;
            $kodeLatest = (string) $latest->tahun;
            $this->filterTahun4 = strlen($kodeLatest) >= 4 ? substr($kodeLatest, 0, 4) : $kodeLatest;
            $this->filterSemester = strlen($kodeLatest) === 5 ? substr($kodeLatest, 4, 1) : '';
        }
    }

    public function updatedFilterTahun4(): void
    {
        $this->syncTahunIdFromSplitFilters();
    }

    public function updatedFilterSemester(): void
    {
        $this->syncTahunIdFromSplitFilters();
    }

    private function syncTahunIdFromSplitFilters(): void
    {
        $this->loadUktProdi = false;
        $y4 = trim($this->filterTahun4);
        $smt = trim($this->filterSemester);

        if ($y4 === '') {
            $this->tahunId = '';

            return;
        }

        if ($smt === '') {
            $this->tahunId = 'y:' . $y4;

            return;
        }

        $targetKode = (int) ($y4 . $smt);
        $found = DimTahunAkademik::where('tahun', $targetKode)->first();
        if ($found) {
            $this->tahunId = $found->id;
        } else {
            // Jika semester tsb belum ada di tabel (mis. 20262), tetap fallback ke gabungan tahun tsb atau null agar tidak error
            $this->tahunId = 'y:' . $y4;
            $this->filterSemester = '';
        }
    }

    public function updatedProdiId($value): void
    {
        if ($value) {
            $prodi = \App\Models\DimProgramStudi::find($value);
            if ($prodi && $prodi->fakultas_id) {
                $this->fakultasId = $prodi->fakultas_id;
            }
        }
    }

    public function updatedTahunId(): void
    {
        $this->loadUktProdi = false;
    }

    public function updatedFakultasId(): void
    {
        $this->loadUktProdi = false;
    }

    public function muatUktPerProdi(): void
    {
        $this->activeTab = 'ukt';
        $this->loadUktProdi = true;
    }

    public function setWilayahStatus(string $status): void
    {
        if (in_array($status, ['pendaftar', 'lulus', 'aktif'], true)) {
            $this->filterWilayahStatus = $status;
            $this->selectedProvinsi = null;
            $this->selectedKabupaten = null;
        }
    }

    public function resetFilters(): void
    {
        $this->fakultasId = '';
        $this->prodiId = '';
        $this->jalurId = '';
        $this->filterWilayahStatus = 'aktif';
    }

    // ─── KPI Cards ────────────────────────────────────────────────────────────
    private function kpiBase()
    {
        return $this->baseQuery();
    }

    private function baseQuery($overrideTahunId = false)
    {
        $tId = $overrideTahunId !== false ? $overrideTahunId : $this->tahunId;
        $tMeta = $this->resolveTahunFilter($tId);
        $tIds = $tMeta['ids'];

        // Kuota: ambil dari PmbDayaTampung atau FactKuota
        $kuotaPmb = PmbDayaTampung::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId,   fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('daya_tampung');

        $kuotaFact = FactKuota::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId,   fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('kuota_akhir');

        $kuota = max((int)$kuotaPmb, (int)$kuotaFact);

        // Pendaftar: Murni diambil dari entri agregat (PmbPeminatAgregat / FactPendaftaran)
        $pendaftarAgregat = PmbPeminatAgregat::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId,   fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('jumlah_peminat');

        $pendaftarFact = FactPendaftaran::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId,   fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('jumlah_daftar');

        $pendaftar = max((int)$pendaftarAgregat, (int)$pendaftarFact);

        $lulusFact = FactKelulusan::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('jumlah_lulus');

        $lulusCama = CalonMahasiswa::query()
            ->where(function($q) {
                $q->where('is_lulus', true)
                  ->orWhereHas('mahasiswa');
            })
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->count();

        $rekapSimak = ! $this->jalurId
            ? (int) SimakRekapMahasiswa::query()
                ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->sum('jumlah_mahasiswa')
            : 0;

        $lulus = max((int)$lulusFact, (int)$lulusCama, $rekapSimak);

        $regFact = FactRegistrasi::query()
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->sum('jumlah_registrasi');

        $regCama = CalonMahasiswa::query()
            ->whereHas('mahasiswa')
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->count();

        $registrasi = max((int)$regFact, (int)$regCama, $rekapSimak);

        $beasiswaLocal = CalonMahasiswa::query()
            ->whereHas('mahasiswa')
            ->whereHas('kelompokUkt', function($q) {
                $q->where('kelompok', 'like', '%KIP%')->orWhere('kelompok', 'like', '%Beasiswa%');
            })
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->count();

        $alumniLocal = CalonMahasiswa::query()
            ->whereHas('mahasiswa', function($q2) {
                $q2->where('status_akademik', 'Lulus');
            })
            ->when(! empty($tIds), fn($q) => $q->whereIn('tahun_akademik_id', $tIds))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId, fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->count();

        $aktifAngkatan = 0;
        $isSemesterGenap = $tMeta['is_genap'];

        // Lengkapi dari GET /rekap-mahasiswa SIMAK V2 (jika tidak filter jalur spesifik)
        if (! $this->jalurId) {
            $simakRekap = $this->getSimakRekap($tId);
            if ($simakRekap !== null) {
                // pendaftar & daya_tampung di /rekap-mahasiswa bersifat tahunan (4 digit),
                // sehingga hanya dipakai untuk semester Ganjil/Reguler (*1), bukan semester Genap (*2).
                if (! $isSemesterGenap) {
                    if ($kuota === 0) {
                        $kuota = (int) ($simakRekap['daya_tampung']['total'] ?? 0);
                    }
                    if ($pendaftar === 0) {
                        $pendaftar = (int) ($simakRekap['pendaftar']['daftar'] ?? 0);
                    }
                    $simakLulus = (int) ($simakRekap['pendaftar']['lulus'] ?? 0);
                    $simakReg = (int) ($simakRekap['pendaftar']['registrasi'] ?? 0);
                    if ((int) $lulusFact === 0 && (int) $lulusCama === 0 && $simakLulus > 0) {
                        $lulus = max($simakLulus, $rekapSimak);
                    }
                    if ((int) $regFact === 0 && (int) $regCama === 0 && $simakReg > 0) {
                        $registrasi = max($simakReg, $rekapSimak);
                    }
                }
                $beasiswaLocal = max($beasiswaLocal, (int) ($simakRekap['beasiswa']['total_penerima'] ?? 0));
                $statusMasterRows = ! empty($simakRekap['status_angkatan'])
                    ? $simakRekap['status_angkatan']
                    : ($simakRekap['status_mahasiswa'] ?? []);
                $statusCounts = SimakClient::mapRekapStatusCounts($statusMasterRows);
                $alumniLocal = max($alumniLocal, $statusCounts['lulus']);
                $aktifAngkatan = (int) ($simakRekap['total_aktif'] ?? $statusCounts['aktif']);
            }
        }

        if ($aktifAngkatan === 0) {
            $aktifAngkatan = $registrasi;
        }

        return [
            'kuota'      => $kuota,
            'pendaftar'  => $pendaftar,
            'lulus'      => $lulus,
            'registrasi' => $registrasi,
            'aktif'      => $aktifAngkatan,
            'beasiswa'   => $beasiswaLocal,
            'alumni'     => $alumniLocal,
        ];
    }

    // ─── Chart 1: Tren Pendaftar per Tahun ───────────────────────────────────
    private function chartTren(): array
    {
        // Ambil tahun terpilih sebagai batas atas
        $tMetaTren = $this->resolveTahunFilter();
        $selectedTahun = $tMetaTren['tahun_kode'] !== '' ? (int) $tMetaTren['tahun_kode'] : null;

        // 5 tahun akademik terbaru ≤ tahun terpilih, urut ascending untuk tampilan tren
        $tahunList = DimTahunAkademik::query()
            ->when($selectedTahun, fn($q) => $q->where('tahun', '<=', $selectedTahun))
            ->orderByDesc('tahun')
            ->limit(5)
            ->get()
            ->sortBy('tahun'); // ascending untuk sumbu X

        $labels   = [];
        $daftar   = [];
        $lulus    = [];
        $registrasi = [];

        foreach ($tahunList as $t) {
            $labels[] = (string) $t->tahun;
            $kpiTahun = $this->baseQuery($t->id);
            $daftar[] = (int) $kpiTahun['pendaftar'];
            $lulus[] = (int) $kpiTahun['lulus'];
            $registrasi[] = (int) $kpiTahun['registrasi'];
        }

        return compact('labels', 'daftar', 'lulus', 'registrasi');
    }

    // ─── Chart 2: Komposisi per Jalur ────────────────────────────────────────
    private function chartJalur(): array
    {
        $jalurList = DimJalurSeleksi::orderBy('nama_jalur')->get();
        $labels = [];
        $data   = [];

        $tMetaJalur = $this->resolveTahunFilter();
        $tIdsJalur = $tMetaJalur['ids'];

        foreach ($jalurList as $j) {
            $totalFact = FactPendaftaran::where('jalur_seleksi_id', $j->id)
                ->when(! empty($tIdsJalur), fn($q) => $q->whereIn('tahun_akademik_id', $tIdsJalur))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->sum('jumlah_daftar');

            $totalAgregat = PmbPeminatAgregat::where('jalur_seleksi_id', $j->id)
                ->when(! empty($tIdsJalur), fn($q) => $q->whereIn('tahun_akademik_id', $tIdsJalur))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->sum('jumlah_peminat');

            $total = max((int)$totalAgregat, (int)$totalFact);

            if ($total > 0) {
                $labels[] = $j->nama_jalur;
                $data[]   = $total;
            }
        }

        $isSemesterGenap = $tMetaJalur['is_genap'];

        if (empty($labels) && ! $isSemesterGenap) {
            $simakRekap = $this->getSimakRekap();
            foreach ($simakRekap['pendaftar']['per_jalur'] ?? [] as $row) {
                $val = (int) ($row['daftar'] ?? 0);
                if ($val > 0) {
                    $labels[] = (string) ($row['jalur'] ?? 'Lainnya');
                    $data[] = $val;
                }
            }
        }

        return compact('labels', 'data');
    }

    // ─── Chart 3: Top 10 Prodi per Pendaftar ─────────────────────────────────
    private function chartTopProdi(): array
    {
        $hasFact = FactPendaftaran::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))->exists();
        $hasPmb  = PmbPeminatAgregat::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))->exists();

        if ($hasPmb) {
            $rows = PmbPeminatAgregat::query()
                ->selectRaw('program_studi_id, SUM(jumlah_peminat) as total')
                ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
                ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId,    fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->with('programStudi')
                ->groupBy('program_studi_id')
                ->orderByDesc('total')
                ->limit(10)
                ->get();
        } elseif ($hasFact) {
            $rows = FactPendaftaran::query()
                ->selectRaw('program_studi_id, SUM(jumlah_daftar) as total')
                ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
                ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId,    fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->with('programStudi')
                ->groupBy('program_studi_id')
                ->orderByDesc('total')
                ->limit(10)
                ->get();
        } else {
            $rows = collect();
        }

        return [
            'labels' => $rows->map(fn($r) => $r->programStudi?->nama_prodi ?? 'Unknown')->all(),
            'data'   => $rows->pluck('total')->map(fn($v) => (int) $v)->all(),
        ];
    }

    // ─── Chart 4: Perbandingan Kuota vs Pendaftar vs Lulus per Fakultas ───────
    private function chartFakultas(): array
    {
        $labels     = [];
        $kuota      = [];
        $daftar     = [];
        $lulus      = [];
        $registrasi = [];

        // ── DRILL-DOWN: tampilkan per Program Studi jika Fakultas dipilih ─────
        if ($this->fakultasId) {
            $fak   = DimFakultas::find($this->fakultasId);
            $prodis = \App\Models\DimProgramStudi::where('fakultas_id', $this->fakultasId)
                ->where('status_terkini', true)
                ->when($this->prodiId, fn($q) => $q->where('id', $this->prodiId))
                ->orderBy('nama_prodi')
                ->get();

            foreach ($prodis as $prodi) {
                [$k, $d, $l, $r] = $this->getFakultasAggregates(collect([$prodi->id]));
                if ($k > 0 || $d > 0 || $l > 0 || $r > 0) {
                    $labels[]     = $prodi->nama_prodi;
                    $kuota[]      = $k;
                    $daftar[]     = $d;
                    $lulus[]      = $l;
                    $registrasi[] = $r;
                }
            }

            return compact('labels', 'kuota', 'daftar', 'lulus', 'registrasi')
                + ['mode' => 'prodi', 'judul' => 'Analisis Program Studi', 'sub' => ($fak->nama_fakultas ?? 'Fakultas Terpilih') . ' — Kuota vs Pendaftar vs Lulus vs Registrasi'];
        }

        // ── MODE NORMAL: tampilkan per Fakultas ───────────────────────────────
        foreach (DimFakultas::orderBy('nama_fakultas')->get() as $f) {
            $prodiIds = $f->programStudi()->pluck('id');
            if ($prodiIds->isEmpty()) continue;

            [$k, $d, $l, $r] = $this->getFakultasAggregates($prodiIds);
            if ($k > 0 || $d > 0 || $l > 0 || $r > 0) {
                $labels[]     = $f->kode_fakultas ?? $f->nama_fakultas;
                $kuota[]      = $k;
                $daftar[]     = $d;
                $lulus[]      = $l;
                $registrasi[] = $r;
            }
        }

        return compact('labels', 'kuota', 'daftar', 'lulus', 'registrasi')
            + ['mode' => 'fakultas', 'judul' => 'Analisis Fakultas', 'sub' => 'Kuota vs Pendaftar vs Lulus vs Registrasi'];
    }

    /** Helper: hitung agregat (kuota, daftar, lulus, registrasi) untuk kumpulan prodi ID */
    private function getFakultasAggregates(\Illuminate\Support\Collection $prodiIds): array
    {
        $kFact = FactKuota::whereIn('program_studi_id', $prodiIds)
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->sum('kuota_akhir');
        $kPmb = PmbDayaTampung::whereIn('program_studi_id', $prodiIds)
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->sum('daya_tampung');
        $k = max((int) $kFact, (int) $kPmb);

        $dFact = FactPendaftaran::whereIn('program_studi_id', $prodiIds)
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->sum('jumlah_daftar');
        $dPmb = PmbPeminatAgregat::whereIn('program_studi_id', $prodiIds)
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->sum('jumlah_peminat');
        $d = max((int) $dFact, (int) $dPmb);

        $lAgregat = FactKelulusan::whereIn('program_studi_id', $prodiIds)
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->sum('jumlah_lulus');

        $lIndividu = CalonMahasiswa::whereIn('program_studi_id', $prodiIds)
            ->where(fn($q) => $q->where('is_lulus', true)->orWhereHas('mahasiswa'))
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->count();
        $l = max((int) $lAgregat, $lIndividu);

        $rIndividu = CalonMahasiswa::whereIn('program_studi_id', $prodiIds)
            ->whereHas('mahasiswa')
            ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->count();

        $rAgregat = 0;
        if (class_exists(FactRegistrasi::class)) {
            $rAgregat = FactRegistrasi::whereIn('program_studi_id', $prodiIds)
                ->when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
                ->sum('jumlah_registrasi');
        }
        $r = max((int) $rAgregat, $rIndividu);

        return [(int) $k, (int) $d, $l, $r];
    }

    private function getIndividuWilayahModel(): string
    {
        $camaCount = CalonMahasiswa::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->whereNotNull('wilayah_id')->count();
        $factCount = FactPendaftarIndividu::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->whereNotNull('wilayah_id')->count();

        return $camaCount >= $factCount ? CalonMahasiswa::class : FactPendaftarIndividu::class;
    }

    // ─── Chart 5: Sebaran Wilayah Asal ───────────────────────────────────────
    private function chartWilayah(): array
    {
        $model = $this->getIndividuWilayahModel();
        $table = (new $model)->getTable();
        $hasStatusCol = \Illuminate\Support\Facades\Schema::hasColumn($table, 'status');

        $applyStatusFilter = function ($query) use ($table, $hasStatusCol) {
            if ($this->filterWilayahStatus === 'lulus') {
                if ($hasStatusCol) {
                    $query->where("{$table}.status", 'Lulus');
                } else {
                    $query->where(fn ($q) => $q->where("{$table}.is_lulus", true)->orWhereHas('mahasiswa'));
                }
            } elseif ($this->filterWilayahStatus === 'aktif') {
                if ($hasStatusCol) {
                    $query->where("{$table}.status", 'Registrasi');
                } else {
                    $query->whereHas('mahasiswa', fn ($q) => $q->where('status_akademik', 'Aktif'));
                }
            }
            // 'pendaftar' = seluruh pendaftar
            return $query;
        };

        $tMetaWil = $this->resolveTahunFilter();
        $tIdsWil = $tMetaWil['ids'];
        $rows = $applyStatusFilter(
            $model::query()
                ->selectRaw("dim_wilayah.provinsi, count({$table}.id) as total")
                ->join('dim_wilayah', 'dim_wilayah.id', '=', "{$table}.wilayah_id")
                ->when(! empty($tIdsWil), fn($q) => $q->whereIn('tahun_akademik_id', $tIdsWil))
                ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
        )
            ->groupBy('dim_wilayah.provinsi')
            ->get();

        $mapData = $rows->mapWithKeys(function($row) {
            return [strtoupper($row->provinsi) => (int)$row->total];
        })->toArray();

        // Top 10 Kabupaten ATAU Semua Kabupaten di Provinsi terpilih
        $kabQuery = $applyStatusFilter(
            $model::query()
                ->selectRaw("dim_wilayah.kabupaten_kota, dim_wilayah.provinsi, count({$table}.id) as total")
                ->join('dim_wilayah', 'dim_wilayah.id', '=', "{$table}.wilayah_id")
                ->when(! empty($tIdsWil), fn($q) => $q->whereIn('tahun_akademik_id', $tIdsWil))
                ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
                ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
                ->when($this->selectedProvinsi, fn($q) => $q->where('dim_wilayah.provinsi', $this->selectedProvinsi))
        )
            ->groupBy('dim_wilayah.kabupaten_kota', 'dim_wilayah.provinsi')
            ->orderByDesc('total');

        if (!$this->selectedProvinsi) {
            $kabQuery->limit(10);
        }

        $topKabupaten = $kabQuery->get()
            ->map(fn($row) => [
                'nama' => $row->kabupaten_kota . ($this->selectedProvinsi ? '' : ', ' . $row->provinsi),
                'kabupaten_kota' => $row->kabupaten_kota,
                'total' => (int)$row->total
            ])->toArray();

        $wilayahSourceNote = null;

        // Prioritaskan GET /rekap-mahasiswa SIMAK V2 untuk filter 'aktif' agar tidak ketutup sisa beberapa baris lokal
        if ($this->filterWilayahStatus === 'aktif') {
            $simakRekap = $this->getSimakRekap();
            $wilayah = is_array($simakRekap['sebaran_wilayah'] ?? null) ? $simakRekap['sebaran_wilayah'] : null;
            if ($wilayah !== null && ! empty($wilayah['provinsi'])) {
                $mapData = [];
                foreach ($wilayah['provinsi'] ?? [] as $p) {
                    $provName = strtoupper(trim((string) ($p['provinsi'] ?? '')));
                    $cnt = (int) ($p['jumlah'] ?? 0);
                    if ($provName !== '' && $cnt > 0) {
                        $mapData[$provName] = ($mapData[$provName] ?? 0) + $cnt;
                    }
                }

                $kabList = collect($wilayah['kabupaten'] ?? [])
                    ->filter(function ($k) {
                        if (! $this->selectedProvinsi) {
                            return true;
                        }

                        return strtoupper(trim((string) ($k['provinsi'] ?? ''))) === strtoupper($this->selectedProvinsi);
                    })
                    ->sortByDesc(fn ($k) => (int) ($k['jumlah'] ?? 0))
                    ->when(! $this->selectedProvinsi, fn ($c) => $c->take(10))
                    ->map(fn ($k) => [
                        'nama' => trim((string) ($k['kabupaten'] ?? '')) . ($this->selectedProvinsi ? '' : ', ' . trim((string) ($k['provinsi'] ?? ''))),
                        'kabupaten_kota' => trim((string) ($k['kabupaten'] ?? '')),
                        'total' => (int) ($k['jumlah'] ?? 0),
                    ])
                    ->values()
                    ->all();

                $topKabupaten = $kabList;
                $tKodeStr = $tMetaWil['tahun_kode'];
                $angkatan4 = $tMetaWil['year4'];
                $isExact5 = ! empty($simakRekap['_angkatan_exact_5digit']);
                $totalAktifWilayah = number_format((int) ($simakRekap['total_aktif'] ?? array_sum($mapData)), 0, ',', '.');
                if ($tMetaWil['is_masehi']) {
                    $wilayahSourceNote = "Sumber: API SIMAK V2 — Mahasiswa Aktif Tahun {$angkatan4} ({$angkatan4}1 + {$angkatan4}2: {$totalAktifWilayah} mhs).";
                } elseif ($isExact5) {
                    $wilayahSourceNote = "Sumber: API SIMAK V2 — Mahasiswa Aktif khusus Semester {$tKodeStr} ({$totalAktifWilayah} mhs).";
                } else {
                    $wilayahSourceNote = "Sumber: API SIMAK V2 — Mahasiswa Aktif Angkatan {$angkatan4} pada TA {$tKodeStr} ({$totalAktifWilayah} mhs; API SIMAK saat ini baru mendukung filter angkatan 4 digit {$angkatan4}, belum memisahkan {$angkatan4}1 & {$angkatan4}2).";
                }
            }
        } elseif (empty($mapData)) {
            $labelStatus = $this->filterWilayahStatus === 'pendaftar' ? 'Pendaftar' : 'Lulus';
            $wilayahSourceNote = "Data sebaran wilayah untuk kategori {$labelStatus} belum tersedia (API SIMAK /rekap-mahasiswa saat ini hanya menyediakan sebaran wilayah Mahasiswa Aktif).";
        }

        return compact('mapData', 'topKabupaten', 'wilayahSourceNote');
    }

    // ─── Chart 6: Sebaran UKT ──────────────────────────────────────────────
    private function chartUkt(): array
    {
        $useCama = CalonMahasiswa::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->whereNotNull('kelompok_ukt_id')->exists();

        // Crosstab UKT x Jalur
        $jalurList = DimJalurSeleksi::orderBy('nama_jalur')->get();
        $uktList   = DimKelompokUkt::orderBy('kelompok')->get();

        $crosstab = [];
        foreach ($jalurList as $j) {
            $row = ['jalur' => $j->nama_jalur, 'total' => 0, 'ukts' => []];
            foreach ($uktList as $u) {
                if ($useCama) {
                    $count = CalonMahasiswa::where('jalur_seleksi_id', $j->id)
                        ->where('kelompok_ukt_id', $u->id)
                        ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
                        ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                        ->when($this->prodiId,    fn($q) => $q->where('program_studi_id', $this->prodiId))
                        ->count();
                } else {
                    $count = FactPendaftarIndividu::where('jalur_seleksi_id', $j->id)
                        ->where('kelompok_ukt_id', $u->id)
                        ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
                        ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
                        ->when($this->prodiId,    fn($q) => $q->where('program_studi_id', $this->prodiId))
                        ->count();
                }
                $row['ukts'][$u->kelompok] = $count;
                $row['total'] += $count;
            }
            if ($row['total'] > 0) {
                $crosstab[] = $row;
            }
        }

        // Pie chart — sum per kelompok UKT dari crosstab (tidak perlu query tambahan)
        $labels = [];
        $data   = [];
        foreach ($uktList as $u) {
            $total = collect($crosstab)->sum(fn($r) => $r['ukts'][$u->kelompok] ?? 0);
            if ($total > 0) {
                $labels[] = 'Kelompok ' . $u->kelompok;
                $data[]   = $total;
            }
        }
        $chartPie = compact('labels', 'data');

        $simakUktRingkasan = [];
        $simakUktPerFakultas = ['kelompoks' => [], 'rows' => []];
        $simakUktPerProdi = ['kelompoks' => [], 'rows' => []];

        // Prioritaskan GET /rekap-mahasiswa SIMAK V2 saat kategori = aktif (bukan sisa beberapa baris lokal)
        if ($this->filterWilayahStatus === 'aktif') {
            $simakRekap = $this->getSimakRekap();
            $simakUkt = $simakRekap['ukt'] ?? [];
            if (! empty($simakUkt)) {
                $sLabels = [];
                $sData = [];
                $sumUkt = collect($simakUkt)->sum(fn ($u) => (int) ($u['jumlah'] ?? 0));
                foreach ($simakUkt as $u) {
                    $cnt = (int) ($u['jumlah'] ?? 0);
                    if ($cnt > 0) {
                        $klp = (int) ($u['kelompok'] ?? 0);
                        $lbl = ($klp === 0) ? 'Belum Diisi / UKT 0' : 'Kelompok ' . $klp;
                        $sLabels[] = $lbl;
                        $sData[] = $cnt;
                        $simakUktRingkasan[] = [
                            'kelompok' => $klp,
                            'label' => $lbl,
                            'jumlah' => $cnt,
                            'persen' => $sumUkt > 0 ? round(($cnt / $sumUkt) * 100, 1) : 0,
                        ];
                    }
                }
                $chartPie = ['labels' => $sLabels, 'data' => $sData];
                // Kosongkan tabel lokal parsial agar tidak tercampur dengan data lengkap SIMAK
                $crosstab = [];
                $perProvinsi = [];
                $perKabupaten = [];
                $perProdi = [];

                // Hanya tarik breakdown Per Fakultas & Per Prodi saat tab UKT sedang dibuka
                // agar ganti tahun di tab lain cukup 1 request (tidak kena rate-limit 60 req/menit SIMAK)
                if ($this->activeTab === 'ukt') {
                    $tMetaUkt = $this->resolveTahunFilter();
                    $tKodeStr = $tMetaUkt['tahun_kode'];
                    $ang4 = $tMetaUkt['year4'] !== '' ? $tMetaUkt['year4'] : null;
                    $simakClient = app(SimakClient::class);
                    $simakUktPerFakultas = $simakClient->fetchRekapUktPerFakultas($tKodeStr ?: null, $ang4);

                    if ($this->fakultasId) {
                        $prodiMap = DimProgramStudi::where('fakultas_id', $this->fakultasId)
                            ->where('status_terkini', true)
                            ->whereNotNull('kode_prodi')
                            ->where('kode_prodi', '!=', '')
                            ->pluck('nama_prodi', 'kode_prodi')
                            ->all();
                        if (! empty($prodiMap)) {
                            $simakUktPerProdi = $simakClient->fetchRekapUktPerProdi($prodiMap, $tKodeStr ?: null, $ang4);
                        }
                    } elseif ($this->loadUktProdi) {
                        $prodiMap = DimProgramStudi::where('status_terkini', true)
                            ->whereNotNull('kode_prodi')
                            ->where('kode_prodi', '!=', '')
                            ->orderBy('nama_prodi')
                            ->pluck('nama_prodi', 'kode_prodi')
                            ->all();
                        if (! empty($prodiMap)) {
                            $simakUktPerProdi = $simakClient->fetchRekapUktPerProdi($prodiMap, $tKodeStr ?: null, $ang4);
                        }
                    }
                }
            }
        }

        // Helper closure untuk base query individu
        $table = $useCama ? 'calon_mahasiswas' : 'fact_pendaftar_individu';
        $baseQ = fn() => DB::table($table . ' as f')
            ->when($this->tahunId,    fn($q) => $q->where('f.tahun_akademik_id', $this->tahunId))
            ->when($this->jalurId,    fn($q) => $q->where('f.jalur_seleksi_id',  $this->jalurId))
            ->when($this->prodiId,    fn($q) => $q->where('f.program_studi_id',  $this->prodiId))
            ->when($this->fakultasId, fn($q) => $q->join('dim_program_studi as dps','f.program_studi_id','=','dps.id')->where('dps.fakultas_id', $this->fakultasId))
            ->whereNotNull('f.kelompok_ukt_id');

        // ── 2. Per Provinsi (baris: provinsi, kolom: kelompok UKT) ──────────
        $provRaw = (clone $baseQ())
            ->join('dim_wilayah as w',     'f.wilayah_id',      '=', 'w.id')
            ->join('dim_kelompok_ukt as u', 'f.kelompok_ukt_id', '=', 'u.id')
            ->whereNotNull('f.wilayah_id')
            ->selectRaw('w.provinsi, u.kelompok, count(*) as cnt')
            ->groupBy('w.provinsi','u.kelompok')
            ->get();
        $perProvinsi = $this->buildCrosstabRows($provRaw, 'provinsi', $uktList);

        // ── 3. Per Kabupaten (top 25 by total) ──────────────────────────────
        $kabRaw = (clone $baseQ())
            ->join('dim_wilayah as w',     'f.wilayah_id',      '=', 'w.id')
            ->join('dim_kelompok_ukt as u', 'f.kelompok_ukt_id', '=', 'u.id')
            ->whereNotNull('f.wilayah_id')
            ->selectRaw('CONCAT(w.kabupaten_kota, ", ", w.provinsi) as kab, u.kelompok, count(*) as cnt')
            ->groupBy('w.kabupaten_kota','w.provinsi','u.kelompok')
            ->get();
        $perKabupaten = collect($this->buildCrosstabRows($kabRaw, 'kab', $uktList))
            ->sortByDesc('total')->take(25)->values()->all();

        // ── 4. Per Prodi (baris: prodi, kolom: kelompok UKT) ────────────────
        $prodiRaw = (clone $baseQ())
            ->join('dim_program_studi as ps', 'f.program_studi_id', '=', 'ps.id')
            ->join('dim_kelompok_ukt as u',   'f.kelompok_ukt_id',  '=', 'u.id')
            ->selectRaw('ps.nama_prodi as prodi, u.kelompok, count(*) as cnt')
            ->groupBy('ps.nama_prodi','u.kelompok')
            ->get();
        $perProdi = collect($this->buildCrosstabRows($prodiRaw, 'prodi', $uktList))
            ->sortByDesc('total')->values()->all();

        return compact('chartPie','crosstab','uktList',
            'perProvinsi','perKabupaten','perProdi',
            'simakUktRingkasan','simakUktPerFakultas','simakUktPerProdi');
    }

    /**
     * Helper: pivot raw rows [{labelField, kelompok, cnt}] menjadi array tabel.
     * @param \Illuminate\Support\Collection $rows
     * @param string $labelField  nama kolom label (provinsi|kab|prodi)
     * @param \Illuminate\Support\Collection $cols  kolom (kelompok)
     */
    private function buildCrosstabRows($rows, string $labelField, $cols): array
    {
        $result = [];
        $grouped = $rows->groupBy($labelField);
        foreach ($grouped as $label => $items) {
            $row = ['label' => $label, 'total' => 0, 'cols' => []];
            foreach ($cols as $col) {
                $k = $col->kelompok;
                $cnt = (int)($items->where('kelompok', $k)->first()?->cnt ?? 0);
                $row['cols'][$k] = $cnt;
                $row['total'] += $cnt;
            }
            $result[] = $row;
        }
        return $result;
    }

    // ─── Chart 7: Profil Pendaftar (Gender & Sekolah) ──────────────────────
    private function chartProfil(): array
    {
        $useCama = CalonMahasiswa::when($this->tahunId, fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->where(fn($q) => $q->whereNotNull('jenis_kelamin')->orWhereNotNull('asal_sekolah'))->exists();

        $model = $useCama ? CalonMahasiswa::class : FactPendaftarIndividu::class;

        $baseQuery = $model::query()
            ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId));

        $byGender = (clone $baseQuery)
            ->selectRaw('jenis_kelamin, count(id) as total')
            ->whereNotNull('jenis_kelamin')
            ->where('jenis_kelamin', '!=', '')
            ->groupBy('jenis_kelamin')
            ->get();
            
        $byJenisSekolah = (clone $baseQuery)
            ->selectRaw('jenis_sekolah, count(id) as total')
            ->whereNotNull('jenis_sekolah')
            ->where('jenis_sekolah', '!=', '')
            ->groupBy('jenis_sekolah')
            ->orderByDesc('total')
            ->get();

        $topSekolah = (clone $baseQuery)
            ->selectRaw('asal_sekolah, jenis_sekolah, count(id) as total')
            ->whereNotNull('asal_sekolah')
            ->where('asal_sekolah', '!=', '')
            ->when($this->searchSekolah, fn($q) => $q->where('asal_sekolah', 'like', '%' . $this->searchSekolah . '%'))
            ->when($this->filterJenisSekolah, fn($q) => $q->where('jenis_sekolah', $this->filterJenisSekolah))
            ->groupBy('asal_sekolah', 'jenis_sekolah')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->toArray();

        // Ambil list unik jenis sekolah untuk dropdown filter
        $listJenisSekolah = $model::whereNotNull('jenis_sekolah')
            ->where('jenis_sekolah', '!=', '')
            ->select('jenis_sekolah')->distinct()->orderBy('jenis_sekolah')->pluck('jenis_sekolah')->toArray();

        $genderLabels = $byGender->pluck('jenis_kelamin')->all();
        $genderData = $byGender->pluck('total')->map(fn($v) => (int)$v)->all();

        $jenisSekolahLabels = $byJenisSekolah->pluck('jenis_sekolah')->all();
        $jenisSekolahData = $byJenisSekolah->pluck('total')->map(fn($v) => (int)$v)->all();

        if ($this->filterWilayahStatus === 'aktif') {
            $simakRekap = $this->getSimakRekap();

            if ($simakRekap !== null) {
                $jk = is_array($simakRekap['jenis_kelamin'] ?? null) ? $simakRekap['jenis_kelamin'] : null;
                if ($jk !== null) {
                    $lk = (int) ($jk['laki_laki'] ?? 0);
                    $pr = (int) ($jk['perempuan'] ?? 0);
                    if ($lk > 0 || $pr > 0) {
                        $genderLabels = ['Laki-laki', 'Perempuan'];
                        $genderData = [$lk, $pr];
                    }
                }

                $sekolahAsal = is_array($simakRekap['sekolah_asal'] ?? null) ? $simakRekap['sekolah_asal'] : null;
                if ($sekolahAsal !== null) {
                    if (! empty($sekolahAsal['jenis'])) {
                        $jenisSekolahLabels = collect($sekolahAsal['jenis'])
                            ->pluck('jenis')
                            ->map(fn ($v) => (string) $v)
                            ->all();
                        $jenisSekolahData = collect($sekolahAsal['jenis'])
                            ->pluck('jumlah')
                            ->map(fn ($v) => (int) $v)
                            ->all();
                        $listJenisSekolah = collect($sekolahAsal['jenis'])
                            ->pluck('jenis')
                            ->filter()
                            ->map(fn ($v) => (string) $v)
                            ->values()
                            ->all();
                    }

                    if (! empty($sekolahAsal['teratas'])) {
                        $searchLower = mb_strtolower(trim($this->searchSekolah));
                        $filterJenis = trim($this->filterJenisSekolah);

                        $topSekolah = collect($sekolahAsal['teratas'])
                            ->filter(function ($row) use ($searchLower, $filterJenis) {
                                $nama = mb_strtolower((string) ($row['nama'] ?? ''));
                                $jenis = (string) ($row['jenis'] ?? '');
                                if ($searchLower !== '' && ! str_contains($nama, $searchLower)) {
                                    return false;
                                }
                                if ($filterJenis !== '' && strcasecmp($jenis, $filterJenis) !== 0) {
                                    return false;
                                }

                                return true;
                            })
                            ->take(10)
                            ->map(fn ($row) => [
                                'asal_sekolah' => (string) ($row['nama'] ?? '-')
                                    . (! empty($row['kabupaten']) ? ' — ' . $row['kabupaten'] : ''),
                                'jenis_sekolah' => trim((string) ($row['jenis'] ?? '-')
                                    . (! empty($row['status']) ? ' · ' . $row['status'] : '')),
                                'total' => (int) ($row['jumlah'] ?? 0),
                            ])
                            ->values()
                            ->all();
                    }
                }
            }
        }

        return [
            'gender' => [
                'labels' => $genderLabels,
                'data' => $genderData
            ],
            'jenis_sekolah' => [
                'labels' => $jenisSekolahLabels,
                'data' => $jenisSekolahData
            ],
            'top_sekolah' => $topSekolah,
            'list_jenis_sekolah' => $listJenisSekolah
        ];
    }

    // ─── Actions Drill-down Wilayah ──────────────────────────────────────────
    public function selectProvinsi($provinsi)
    {
        $this->selectedProvinsi = strtoupper($provinsi);
        $this->selectedKabupaten = null;
        $this->showRekapModal = false;
        $this->showMahasiswaModal = false;
    }

    public function selectKabupaten($kabupatenNama)
    {
        $this->selectedKabupaten = $kabupatenNama;
        $model = $this->getIndividuWilayahModel();
        $table = (new $model)->getTable();
        
        $baseQuery = $model::query()
            ->join('dim_wilayah', 'dim_wilayah.id', '=', "{$table}.wilayah_id")
            ->where('dim_wilayah.kabupaten_kota', $kabupatenNama)
            ->when($this->selectedProvinsi, fn($q) => $q->where('dim_wilayah.provinsi', $this->selectedProvinsi))
            ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId));

        $total = (clone $baseQuery)->count();
        
        $hasStatusCol = \Illuminate\Support\Facades\Schema::hasColumn($table, 'status');
        if ($hasStatusCol) {
            $byStatus = (clone $baseQuery)
                ->selectRaw("status, count({$table}.id) as count")
                ->groupBy('status')
                ->pluck('count', 'status')->toArray();
        } else {
            $lulusCount = (clone $baseQuery)->where('is_lulus', true)->count();
            $regCount   = (clone $baseQuery)->whereHas('mahasiswa')->count();
            $byStatus   = ['Lulus' => $lulusCount, 'Registrasi' => $regCount];
        }
            
        $byGender = (clone $baseQuery)
            ->selectRaw("jenis_kelamin, count({$table}.id) as count")
            ->whereNotNull('jenis_kelamin')
            ->where('jenis_kelamin', '!=', '')
            ->groupBy('jenis_kelamin')
            ->pluck('count', 'jenis_kelamin')->toArray();
            
        $byJenisSekolah = (clone $baseQuery)
            ->selectRaw("jenis_sekolah, count({$table}.id) as count")
            ->whereNotNull('jenis_sekolah')
            ->where('jenis_sekolah', '!=', '')
            ->groupBy('jenis_sekolah')
            ->pluck('count', 'jenis_sekolah')->toArray();
            
        $byJalur = (clone $baseQuery)
            ->join('dim_jalur_seleksi', 'dim_jalur_seleksi.id', '=', "{$table}.jalur_seleksi_id")
            ->selectRaw("dim_jalur_seleksi.nama_jalur, count({$table}.id) as count")
            ->groupBy('dim_jalur_seleksi.nama_jalur')
            ->pluck('count', 'dim_jalur_seleksi.nama_jalur')->toArray();

        $this->rekapKabupaten = [
            'total' => $total,
            'status' => $byStatus,
            'gender' => $byGender,
            'jenis_sekolah' => $byJenisSekolah,
            'jalur' => $byJalur
        ];

        $this->showRekapModal = true;
    }

    public function showMahasiswaDetail()
    {
        $this->showRekapModal = false;
        $model = $this->getIndividuWilayahModel();
        $table = (new $model)->getTable();
        
        $this->mahasiswaList = $model::query()
            ->select("{$table}.*", 'dim_wilayah.kabupaten_kota', 'dim_jalur_seleksi.nama_jalur')
            ->join('dim_wilayah', 'dim_wilayah.id', '=', "{$table}.wilayah_id")
            ->leftJoin('dim_jalur_seleksi', 'dim_jalur_seleksi.id', '=', "{$table}.jalur_seleksi_id")
            ->where('dim_wilayah.kabupaten_kota', $this->selectedKabupaten)
            ->when($this->selectedProvinsi, fn($q) => $q->where('dim_wilayah.provinsi', $this->selectedProvinsi))
            ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId, fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->with(['programStudi'])
            ->limit(100) // limit untuk performa
            ->get()
            ->toArray();
            
        $this->showMahasiswaModal = true;
    }
    
    public function resetProvinsi()
    {
        $this->selectedProvinsi = null;
        $this->selectedKabupaten = null;
    }

    public function render()
    {
        $tahunList    = DimTahunAkademik::orderByDesc('tahun')->get();
        $fakultasList = DimFakultas::where('status_terkini', true)->orderBy('nama_fakultas')->get();
        $jalurList    = DimJalurSeleksi::where('status_aktif', true)->orderBy('nama_jalur')->get();
        
        $fakultasId = $this->fakultasId;
        $prodiList = \App\Models\DimProgramStudi::where('status_terkini', true)
            ->orderBy('nama_prodi')
            ->when($fakultasId, fn($q) => $q->where('fakultas_id', $fakultasId))
            ->get();

        $kpi          = $this->baseQuery();
        
        // Calculate YoY Growth
        $kpiPrev = null;
        if ($this->tahunId) {
            $currentTahun = $tahunList->firstWhere('id', $this->tahunId);
            if ($currentTahun) {
                $prevTahun = DimTahunAkademik::where('tahun', '<', $currentTahun->tahun)
                                             ->orderByDesc('tahun')
                                             ->first();
                if ($prevTahun) {
                    $kpiPrev = $this->baseQuery($prevTahun->id);
                }
            }
        }
        
        $calcGrowth = function($current, $prev) {
            if (!$prev || $prev == 0) return null;
            return round((($current - $prev) / $prev) * 100, 1);
        };
        
        $growth = [
            'kuota'      => $kpiPrev ? $calcGrowth($kpi['kuota'], $kpiPrev['kuota']) : null,
            'pendaftar'  => $kpiPrev ? $calcGrowth($kpi['pendaftar'], $kpiPrev['pendaftar']) : null,
            'lulus'      => $kpiPrev ? $calcGrowth($kpi['lulus'], $kpiPrev['lulus']) : null,
            'registrasi' => $kpiPrev ? $calcGrowth($kpi['registrasi'], $kpiPrev['registrasi']) : null,
            'beasiswa'   => $kpiPrev ? $calcGrowth($kpi['beasiswa'], $kpiPrev['beasiswa']) : null,
        ];
        
        $chartTren    = $this->chartTren();
        $chartJalur   = $this->chartJalur();
        $chartTopProdi= $this->chartTopProdi();

        $chartFakultas= $this->chartFakultas();
        $chartWilayah = $this->chartWilayah();
        $chartUkt     = $this->chartUkt();
        $chartProfil  = $this->chartProfil();
        $chartAsing   = $this->chartAsing();

        // Rasio konversi
        $rasioLulus = $kpi['pendaftar'] > 0
            ? round($kpi['lulus'] / $kpi['pendaftar'] * 100, 1)
            : 0;
        $rasioReg   = $kpi['lulus'] > 0
            ? round($kpi['registrasi'] / $kpi['lulus'] * 100, 1)
            : 0;
        $ketatanSaing = $kpi['kuota'] > 0
            ? round($kpi['pendaftar'] / $kpi['kuota'], 1)
            : 0;
            
        $growth['rasio_lulus'] = null;
        $growth['rasio_reg'] = null;
        $growth['keketatan'] = null;
        
        if ($kpiPrev) {
            $prevRasioLulus = $kpiPrev['pendaftar'] > 0 ? round($kpiPrev['lulus'] / $kpiPrev['pendaftar'] * 100, 1) : 0;
            $prevRasioReg = $kpiPrev['lulus'] > 0 ? round($kpiPrev['registrasi'] / $kpiPrev['lulus'] * 100, 1) : 0;
            $prevKeketatan = $kpiPrev['kuota'] > 0 ? round($kpiPrev['pendaftar'] / $kpiPrev['kuota'], 1) : 0;
            
            $growth['rasio_lulus'] = $calcGrowth($rasioLulus, $prevRasioLulus);
            $growth['rasio_reg'] = $calcGrowth($rasioReg, $prevRasioReg);
            $growth['keketatan'] = $calcGrowth($ketatanSaing, $prevKeketatan);
        }

        $tMeta = $this->resolveTahunFilter();
        $tahunLabel = $tMeta['label'];
        $tahunMasehiList = $tahunList
            ->map(fn ($t) => substr((string) $t->tahun, 0, 4))
            ->filter(fn ($y) => strlen($y) === 4 && ctype_digit($y))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return view('livewire.dashboard', [
            'tahunId' => $this->tahunId,
            'fakultasId' => $this->fakultasId,
            'prodiId' => $this->prodiId,
            'jalurId' => $this->jalurId,
            'tahunList' => $tahunList,
            'tahunMasehiList' => $tahunMasehiList,
            'fakultasList' => $fakultasList,
            'jalurList' => $jalurList,
            'prodiList' => $prodiList,
            'kpi' => $kpi,
            'growth' => $growth,
            'rasioLulus' => $rasioLulus,
            'rasioReg' => $rasioReg,
            'ketatanSaing' => $ketatanSaing,
            'tahunLabel' => $tahunLabel,
            'chartTren' => $chartTren,
            'chartJalur' => $chartJalur,
            'chartTopProdi' => $chartTopProdi,
            'chartFakultas' => $chartFakultas,
            'chartWilayah' => $chartWilayah,
            'chartUkt' => $chartUkt,
            'chartProfil' => $chartProfil,
            'chartAsing' => $chartAsing
        ])->layout('layouts.app', ['title' => 'Dashboard PMB']);
    }

    // ─── Chart Mahasiswa Asing ─────────────────────────────────────────────────
    private function chartAsing(): array
    {
        // Base query: calon mahasiswa yang warganegara bukan Indonesia
        $baseAsing = \App\Models\CalonMahasiswa::query()
            ->whereHas('warganegara', fn($q) => $q->where('nama_negara', '!=', 'Indonesia'))
            ->when($this->tahunId,    fn($q) => $q->where('tahun_akademik_id', $this->tahunId))
            ->when($this->fakultasId, fn($q) => $q->whereHas('programStudi', fn($q2) => $q2->where('fakultas_id', $this->fakultasId)))
            ->when($this->prodiId,    fn($q) => $q->where('program_studi_id', $this->prodiId))
            ->when($this->jalurId,    fn($q) => $q->where('jalur_seleksi_id', $this->jalurId));

        $totalAsing    = (clone $baseAsing)->count();
        $asingLulus    = (clone $baseAsing)->where(function($q) {
            $q->where('is_lulus', true)->orWhereHas('mahasiswa');
        })->count();
        $asingRegistrasi = (clone $baseAsing)->whereHas('mahasiswa')->count();
        $jumlahNegara  = (clone $baseAsing)->distinct('warganegara_id')->count('warganegara_id');

        // Per Negara (top 10)
        $perNegara = (clone $baseAsing)
            ->join('dim_warganegara as wn', 'calon_mahasiswas.warganegara_id', '=', 'wn.id')
            ->selectRaw('wn.nama_negara, wn.kode_negara, count(*) as total')
            ->groupBy('wn.nama_negara', 'wn.kode_negara')
            ->orderByDesc('total')
            ->limit(15)
            ->get();

        // Per Prodi (top 8)
        $perProdi = (clone $baseAsing)
            ->join('dim_program_studi as ps', 'calon_mahasiswas.program_studi_id', '=', 'ps.id')
            ->selectRaw('ps.nama_prodi, ps.kode_prodi, count(*) as total')
            ->groupBy('ps.nama_prodi', 'ps.kode_prodi')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        // Per Jalur
        $perJalur = (clone $baseAsing)
            ->join('dim_jalur_seleksi as js', 'calon_mahasiswas.jalur_seleksi_id', '=', 'js.id')
            ->selectRaw('js.nama_jalur, count(*) as total')
            ->groupBy('js.nama_jalur')
            ->orderByDesc('total')
            ->get();

        // Tren per Tahun (5 tahun terakhir)
        $selectedTahun = $this->tahunId
            ? DimTahunAkademik::find($this->tahunId)?->tahun
            : null;
        $tahunList = DimTahunAkademik::query()
            ->when($selectedTahun, fn($q) => $q->where('tahun', '<=', $selectedTahun))
            ->orderByDesc('tahun')->limit(5)->get()->sortBy('tahun');

        $trenLabels = [];
        $trenData   = [];
        foreach ($tahunList as $t) {
            $trenLabels[] = (string) $t->tahun;
            $trenData[]   = \App\Models\CalonMahasiswa::whereHas('warganegara', fn($q) => $q->where('nama_negara', '!=', 'Indonesia'))
                ->where('tahun_akademik_id', $t->id)->count();
        }

        if ($totalAsing === 0) {
            $simakRekap = $this->getSimakRekap();
            $simakAsing = is_array($simakRekap['mahasiswa_asing'] ?? null) ? $simakRekap['mahasiswa_asing'] : null;
            if ($simakAsing !== null && (int) ($simakAsing['total'] ?? 0) > 0) {
                $totalAsing = (int) $simakAsing['total'];
                $asingLulus = $totalAsing;
                $asingRegistrasi = $totalAsing;
                $perNegara = collect($simakAsing['per_negara'] ?? [])
                    ->map(fn ($r) => (object) [
                        'nama_negara' => (string) ($r['negara'] ?? 'Lainnya'),
                        'kode_negara' => '',
                        'total' => (int) ($r['jumlah'] ?? 0),
                    ])
                    ->sortByDesc('total')
                    ->take(15)
                    ->values();
                $jumlahNegara = $perNegara->count();
            }
        }

        return compact(
            'totalAsing', 'asingLulus', 'asingRegistrasi', 'jumlahNegara',
            'perNegara', 'perProdi', 'perJalur', 'trenLabels', 'trenData'
        );
    }
}
