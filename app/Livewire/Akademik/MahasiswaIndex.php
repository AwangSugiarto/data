<?php

namespace App\Livewire\Akademik;

use App\Models\DimProgramStudi;
use App\Models\DimStatusMahasiswa;
use App\Models\DimTahunAkademik;
use App\Models\DimTarifUkt;
use App\Models\Mahasiswa;
use App\Models\SimakRekapMahasiswa;
use App\Services\Simak\SimakClient;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class MahasiswaIndex extends Component
{
    use WithPagination;

    // ── Filter infografis ─────────────────────────────────────────────────────
    public string $filterTahunId = '';      // '' = semua tahun

    // ── Filter tabel ──────────────────────────────────────────────────────────
    public string $search         = '';
    public string $filterStatus   = '';
    public string $filterProdiId  = '';
    public string $filterTahunTbl = ''; // bisa beda dari infografis
    public string $filterWarganegara = '';
    public int $perPage = 10;
    public string $sortBy        = 'created_at';
    public string $sortDirection = 'desc';

    public function updatingSearch()      { $this->resetPage(); }
    public function updatingFilterStatus(){ $this->resetPage(); }
    public function updatingFilterProdiId(){ $this->resetPage(); }
    public function updatingFilterTahunTbl(){ $this->resetPage(); }
    public function updatingFilterWarganegara(){ $this->resetPage(); }
    public function updatedFilterTahunId(){ $this->resetPage(); }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy       = $column;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }

    // ── Update status individu ────────────────────────────────────────────────
    public function updateStatus(int $id, string $status): void
    {
        if (!auth()->user()->hasAnyRole(['super-admin', 'admin', 'admin-pmb'])) {
            session()->flash('error', 'Akses ditolak. Anda tidak memiliki izin untuk mengubah status.');
            return;
        }

        $mhs = Mahasiswa::findOrFail($id);
        $mhs->update(['status_akademik' => $status]);
        session()->flash('success', "Status {$mhs->calonMahasiswa?->nama} berhasil diubah ke {$status}.");
    }

    // ── Auto-DO: batch ubah yang sudah > 14 semester ─────────────────────────
    public function prosesAutoDo(): void
    {
        if (!auth()->user()->hasAnyRole(['super-admin', 'admin', 'admin-pmb'])) {
            session()->flash('error', 'Akses ditolak. Anda tidak memiliki izin untuk memproses auto-DO.');
            return;
        }

        $now       = now();
        $tahunNow  = (int) $now->format('Y');
        $bulanNow  = (int) $now->format('m');

        $count = 0;
        Mahasiswa::where('status_akademik', 'Aktif')
            ->with('tahunMasuk')
            ->get()
            ->each(function (Mahasiswa $mhs) use ($tahunNow, $bulanNow, &$count) {
                $tahunMasuk = (int) ($mhs->tahunMasuk?->tahun ?? 0);
                if (!$tahunMasuk) return;

                $semester = ($tahunNow - $tahunMasuk) * 2 + ($bulanNow >= 9 ? 1 : 0);
                if ($semester > 14) {
                    $mhs->update(['status_akademik' => 'Drop Out']);
                    $count++;
                }
            });

        session()->flash('success', "Proses Auto-DO selesai: {$count} mahasiswa diubah statusnya ke Drop Out.");
    }

    /**
     * Hitung semester ke-N dari tahun masuk.
     * Format tahun: YYYYS (contoh 20261 = tahun 2026, semester 1/Ganjil).
     * Semester 1 = Ganjil (mulai ~Sept), Semester 2 = Genap (mulai ~Feb).
     */
    private function semesterAbsolute(int $tahunKode): int
    {
        $year = intdiv($tahunKode, 10); // 20261 → 2026
        $smt  = $tahunKode % 10;        // 20261 → 1
        return $year * 2 + ($smt - 1);  // absolut
    }

    private function currentSemesterAbsolute(): int
    {
        $now  = now();
        $year = (int) $now->format('Y');
        $smt  = (int) $now->format('n') >= 9 ? 1 : 2; // >=Sept → Ganjil(1), lainnya Genap(2)
        return $year * 2 + ($smt - 1);
    }

    // ── Render ────────────────────────────────────────────────────────────────
    public function render(SimakClient $simak)
    {
        $selectedTahunKode = $this->filterTahunId
            ? (string) (DimTahunAkademik::find($this->filterTahunId)?->tahun ?? '')
            : '';

        // Tarik rekap resmi dari API SIMAK V2 (GET /rekap-mahasiswa, cached 10 menit)
        // Tanpa filter angkatan => mengambil SELURUH mahasiswa aktif ber-KHS lintas angkatan pada Tahun Akademik terpilih.
        $rekapFilters = [];
        if ($selectedTahunKode !== '') {
            $rekapFilters['tahun_akademik'] = $selectedTahunKode;
        }
        $simakRekap = $simak->fetchRekapMahasiswa($rekapFilters);

        // Rentang 7 tahun / 14 semester hingga Tahun Akademik terpilih (mis. TA 20261 => 2020..2026, TA 20252 => 2019..2025)
        $activeTa = $selectedTahunKode !== ''
            ? $selectedTahunKode
            : (string) ($simakRekap['filter']['tahun_akademik'] ?? '20261');
        $maxYear = (strlen($activeTa) >= 4 && ctype_digit(substr($activeTa, 0, 4)))
            ? (int) substr($activeTa, 0, 4)
            : (int) now()->format('Y');
        $minYear = $maxYear - 6; // 7 tahun akademik (14 semester)
        $rentangAngkatan = array_map('strval', range($minYear, $maxYear));

        // ── Infografis: statistik ─────────────────────────────────────────────
        $statsQuery = Mahasiswa::query()
            ->when($this->filterTahunId, fn($q) => $q->where('mahasiswas.tahun_masuk_id', $this->filterTahunId));

        $rentangStats = $simak->fetchRekapStatusRentangAngkatan($rentangAngkatan);
        if (($rentangStats['total'] ?? 0) > 0) {
            $stats = $rentangStats;
        } elseif ($simakRekap !== null && ! empty($simakRekap['status_angkatan'] ?? $simakRekap['status_mahasiswa'] ?? [])) {
            $stats = SimakClient::mapRekapStatusCounts($simakRekap['status_angkatan'] ?? $simakRekap['status_mahasiswa'] ?? []);
            if ($stats['total'] === 0 && ! empty($simakRekap['total_mahasiswa'])) {
                $stats['total'] = (int) $simakRekap['total_mahasiswa'];
            }
        } else {
            $stats = [
                'aktif'             => (clone $statsQuery)->where('status_akademik', 'Aktif')->count(),
                'stop_out'          => (clone $statsQuery)->where('status_akademik', 'Stop Out')->count(),
                'drop_out'          => (clone $statsQuery)->whereIn('status_akademik', ['Drop Out'])->count(),
                'lulus'             => (clone $statsQuery)->whereIn('status_akademik', ['Lulus', 'Alumni'])->count(),
                'undur_diri'        => (clone $statsQuery)->whereIn('status_akademik', ['Mengundurkan Diri', 'Undur Diri'])->count(),
                'meninggal'         => (clone $statsQuery)->whereIn('status_akademik', ['Meninggal Dunia', 'Meninggal'])->count(),
                'lainnya'           => (clone $statsQuery)->whereIn('status_akademik', ['Lainnya'])->count(),
                'kosong'            => 0,
                'total'             => (clone $statsQuery)->count(),
            ];
        }

        // Hitung Mahasiswa Baru khusus Tahun Akademik terpilih (atau TA terbaru bila Semua Tahun)
        $mabaTahunId = $this->filterTahunId ?: SimakRekapMahasiswa::query()
            ->join('dim_tahun_akademik as t', 't.id', '=', 'simak_rekap_mahasiswa.tahun_akademik_id')
            ->where('simak_rekap_mahasiswa.jumlah_mahasiswa', '>', 0)
            ->orderByDesc('t.tahun')
            ->value('t.id');
        $mabaTahunKode = $mabaTahunId
            ? (string) (DimTahunAkademik::find($mabaTahunId)?->tahun ?? '')
            : $activeTa;

        $mahasiswaBaru = $mabaTahunId
            ? (int) SimakRekapMahasiswa::where('tahun_akademik_id', $mabaTahunId)->sum('jumlah_mahasiswa')
            : 0;
        if ($mahasiswaBaru === 0 && ! empty($simakRekap['pendaftar']['registrasi'])) {
            $mahasiswaBaru = (int) $simakRekap['pendaftar']['registrasi'];
        }
        if ($mahasiswaBaru === 0 && $mabaTahunId) {
            $mahasiswaBaru = (int) Mahasiswa::where('tahun_masuk_id', $mabaTahunId)->count();
        }
        $stats['mahasiswa_baru'] = $mahasiswaBaru;
        $stats['mahasiswa_baru_label'] = $this->filterTahunId
            ? "Masuk pada TA {$mabaTahunKode}"
            : "Masuk pada TA terbaru {$mabaTahunKode}";

        $aktifBerKhs = (int) ($simakRekap['total_aktif'] ?? 0);
        $rentangLabel = "Angkatan {$minYear}–{$maxYear} (7 tahun / 14 smt)";

        // Mahasiswa Aktif = seluruh mahasiswa lintas angkatan yang ber-KHS pada TA terpilih (mis. 18.738 di TA 20252, 19.787 di TA 20261).
        // Selisih status A pada rentang 7 tahun yang tidak ber-KHS masuk kategori "Tidak Ber-KHS".
        $masterAktif = (int) ($stats['aktif'] ?? 0);
        $stats['tidak_berkhs'] = 0;
        if ($aktifBerKhs > 0) {
            $stats['aktif'] = $aktifBerKhs;
            $stats['tidak_berkhs'] = max(0, $masterAktif - $aktifBerKhs);
            // Pastikan total konsisten jika aktifBerKhs sedikit melebihi masterAktif rentang 7 tahun (mis. mhs >14 smt yg masih aktif)
            if ($aktifBerKhs > $masterAktif) {
                $stats['total'] += ($aktifBerKhs - $masterAktif);
            }
        }

        $stats['aktif_periode_label'] = "Seluruh angkatan ber-KHS TA {$activeTa}";
        $stats['tidak_berkhs_label'] = "Status A ({$minYear}–{$maxYear}) tanpa KHS TA {$activeTa}";
        $stats['total_periode_label'] = "Periode {$minYear}1–{$activeTa} (14 smt)";
        $stats['periode_banner'] = "Cakupan Data: Tahun Akademik {$activeTa} ({$rentangLabel}) — "
            . 'Mahasiswa Aktif lintas angkatan ber-KHS TA ' . $activeTa . ': ' . number_format($stats['aktif'], 0, ',', '.') . ' mhs'
            . ' · Mahasiswa Baru TA ' . $mabaTahunKode . ': ' . number_format($stats['mahasiswa_baru'], 0, ',', '.') . ' mhs'
            . ' · Tidak Ber-KHS: ' . number_format($stats['tidak_berkhs'], 0, ',', '.') . ' mhs.';

        // ── Chart 1: Per-Prodi (prioritaskan rekap SIMAK, fallback ke lokal) ──
        $perProdiRekap = SimakRekapMahasiswa::query()
            ->join('dim_program_studi as p', 'p.id', '=', 'simak_rekap_mahasiswa.program_studi_id')
            ->when($this->filterTahunId, fn($q) => $q->where('simak_rekap_mahasiswa.tahun_akademik_id', $this->filterTahunId))
            ->select('p.nama_prodi', DB::raw('SUM(simak_rekap_mahasiswa.jumlah_mahasiswa) as total'))
            ->groupBy('p.nama_prodi')
            ->orderByDesc('total')
            ->limit(12)
            ->pluck('total', 'nama_prodi')
            ->map(fn ($v) => (int) $v);

        $perProdi = $perProdiRekap->isNotEmpty()
            ? $perProdiRekap
            : (clone $statsQuery)
                ->where('status_akademik', 'Aktif')
                ->with('calonMahasiswa.programStudi')
                ->get()
                ->groupBy(fn($m) => $m->calonMahasiswa?->programStudi?->nama_prodi ?? 'Tidak Diketahui')
                ->map->count()
                ->sortDesc()
                ->take(12);

        // ── Chart 2: Distribusi Status ────────────────────────────────────────
        $statusDist = [
            ['Aktif (Ber-KHS)',    $stats['aktif'],        '#22C55E'],
            ['Tidak Ber-KHS',      $stats['tidak_berkhs'], '#0EA5E9'],
            ['Stop Out',           $stats['stop_out'],     '#F59E0B'],
            ['Drop Out',           $stats['drop_out'],     '#EF4444'],
            ['Lulus/Alumni',       $stats['lulus'],        '#3B82F6'],
            ['Mengundurkan Diri',  $stats['undur_diri'],   '#8B5CF6'],
            ['Meninggal Dunia',    $stats['meninggal'],    '#64748B'],
            ['Lainnya',            $stats['lainnya'],      '#94A3B8'],
        ];

        // ── Chart 3: Tren Tahunan (prioritaskan per_tahun dari SIMAK rentang 7 tahun) ──
        $perTahunSimak = is_array($rentangStats['per_tahun'] ?? null) ? $rentangStats['per_tahun'] : [];
        if (! empty($perTahunSimak)) {
            $trenTahunan = [
                'labels' => array_map('strval', array_keys($perTahunSimak)),
                'aktif'  => array_map(fn ($r) => (int) ($r['aktif'] ?? 0), array_values($perTahunSimak)),
                'lulus'  => array_map(fn ($r) => (int) ($r['lulus'] ?? 0), array_values($perTahunSimak)),
                'do'     => array_map(fn ($r) => (int) ($r['do'] ?? 0), array_values($perTahunSimak)),
            ];
        } else {
            $trenTahunDB = (clone $statsQuery)
                ->join('dim_tahun_akademik', 'dim_tahun_akademik.id', '=', 'mahasiswas.tahun_masuk_id')
                ->selectRaw("dim_tahun_akademik.tahun, COALESCE(status_akademik, 'Aktif') as status, count(mahasiswas.id) as total")
                ->groupBy('dim_tahun_akademik.tahun', 'status_akademik')
                ->orderBy('dim_tahun_akademik.tahun')
                ->get();

            $trenData = [];
            foreach ($trenTahunDB as $r) {
                $t = $r->tahun ?? '?';
                $s = $r->status;
                if (! isset($trenData[$t])) {
                    $trenData[$t] = ['aktif' => 0, 'lulus' => 0, 'do' => 0];
                }
                if ($s === 'Aktif') {
                    $trenData[$t]['aktif'] += $r->total;
                } elseif (in_array($s, ['Lulus', 'Alumni'])) {
                    $trenData[$t]['lulus'] += $r->total;
                } elseif (in_array($s, ['Drop Out', 'DO'])) {
                    $trenData[$t]['do'] += $r->total;
                }
            }
            $trenTahunan = [
                'labels' => array_keys($trenData),
                'aktif'  => array_column(array_values($trenData), 'aktif'),
                'lulus'  => array_column(array_values($trenData), 'lulus'),
                'do'     => array_column(array_values($trenData), 'do'),
            ];
        }

        // ── Chart 4: Komposisi Jalur (prioritaskan GET /rekap-mahasiswa SIMAK) ──
        $simakJalurRows = is_array($simakRekap['pendaftar']['per_jalur'] ?? null) ? $simakRekap['pendaftar']['per_jalur'] : [];
        if (! empty($simakJalurRows)) {
            $jalurCol = collect($simakJalurRows)
                ->map(fn ($r) => [
                    'jalur' => (string) ($r['jalur'] ?? 'Lainnya'),
                    'total' => (int) ($r['registrasi'] ?? $r['daftar'] ?? 0),
                ])
                ->filter(fn ($r) => $r['total'] > 0)
                ->sortByDesc('total')
                ->values();

            $komposisiJalur = [
                'labels' => $jalurCol->pluck('jalur')->all(),
                'data'   => $jalurCol->pluck('total')->all(),
            ];
        } else {
            $komposisiDB = (clone $statsQuery)
                ->join('calon_mahasiswas', 'calon_mahasiswas.id', '=', 'mahasiswas.calon_mahasiswa_id')
                ->join('dim_jalur_seleksi', 'dim_jalur_seleksi.id', '=', 'calon_mahasiswas.jalur_seleksi_id')
                ->selectRaw('dim_jalur_seleksi.nama_jalur, count(mahasiswas.id) as total')
                ->groupBy('dim_jalur_seleksi.nama_jalur')
                ->orderByDesc('total')
                ->get();

            $komposisiJalur = [
                'labels' => $komposisiDB->pluck('nama_jalur')->toArray(),
                'data'   => $komposisiDB->pluck('total')->toArray(),
            ];
        }

        // ── Mahasiswa Asing (prioritaskan GET /rekap-mahasiswa SIMAK) ─────────
        $asingQuery = Mahasiswa::query()
            ->whereHas('calonMahasiswa', fn($q) =>
                $q->whereHas('warganegara', fn($q2) =>
                    $q2->where('nama_negara', '!=', 'Indonesia')
                )
            )
            ->when($this->filterTahunId, fn($q) => $q->where('tahun_masuk_id', $this->filterTahunId));

        $simakAsing = is_array($simakRekap['mahasiswa_asing'] ?? null) ? $simakRekap['mahasiswa_asing'] : null;
        if ($simakAsing !== null && ((int) ($simakAsing['total'] ?? 0) > 0 || ! empty($simakAsing['per_negara']))) {
            $perNegaraList = collect($simakAsing['per_negara'] ?? [])
                ->mapWithKeys(fn ($r) => [(string) ($r['negara'] ?? 'Lainnya') => (int) ($r['jumlah'] ?? 0)])
                ->sortDesc()
                ->take(15);

            $statsAsing = [
                'total'  => (int) ($simakAsing['total'] ?? $perNegaraList->sum()),
                'aktif'  => (int) ($simakAsing['total'] ?? $perNegaraList->sum()),
                'negara' => $perNegaraList->count(),
            ];
            $asingPerNegara = $perNegaraList;
        } else {
            $statsAsing = [
                'total'  => (clone $asingQuery)->count(),
                'aktif'  => (clone $asingQuery)->where('status_akademik', 'Aktif')->count(),
                'negara' => (clone $asingQuery)
                    ->with('calonMahasiswa.warganegara')
                    ->get()
                    ->pluck('calonMahasiswa.warganegara.nama_negara')
                    ->filter()
                    ->unique()
                    ->count(),
            ];

            // Per negara asal
            $asingPerNegara = (clone $asingQuery)
                ->with('calonMahasiswa.warganegara')
                ->get()
                ->groupBy(fn($m) => $m->calonMahasiswa?->warganegara?->nama_negara ?? 'Tidak Diketahui')
                ->map->count()
                ->sortDesc()
                ->take(15);
        }

        // Per program studi
        $asingPerProdiRaw = (clone $asingQuery)
            ->with('calonMahasiswa.programStudi')
            ->get();

        $asingPerProdi = collect(['S1', 'S2', 'S3'])->mapWithKeys(function ($jenjang) use ($asingPerProdiRaw) {
            return [$jenjang => $asingPerProdiRaw
                ->filter(fn($m) => ($m->calonMahasiswa?->programStudi?->jenjang ?? '') === $jenjang)
                ->groupBy(fn($m) => $m->calonMahasiswa?->programStudi?->nama_prodi ?? 'Tidak Diketahui')
                ->map->count()
                ->sortDesc()
                ->take(10)];
        });

        // Per jalur seleksi
        $asingPerJalur = (clone $asingQuery)
            ->with('calonMahasiswa.jalurSeleksi')
            ->get()
            ->groupBy(fn($m) => $m->calonMahasiswa?->jalurSeleksi?->nama_jalur ?? 'Tidak Diketahui')
            ->map->count()
            ->sortDesc();

        // Tren per tahun masuk
        $asingPerTahun = (clone $asingQuery)
            ->with('tahunMasuk')
            ->get()
            ->groupBy(fn($m) => $m->tahunMasuk?->tahun ?? '?')
            ->map->count()
            ->sortKeys();

        // Data mahasiswa detail tidak dimuat massal di sini (ringan: pakai fitur Pencarian live SIMAK + indeks NIM & Nama)
        $tahunList = DimTahunAkademik::orderByDesc('tahun')->get();

        // Kirim data chart ke JS via browser event (agar re-render saat filter berubah)
        $this->dispatch('chartsUpdated',
            perProdi:       $perProdi->toArray(),
            statusDist:     $statusDist,
            trenTahunan:    $trenTahunan,
            komposisiJalur: $komposisiJalur,
            asingPerNegara: $asingPerNegara->toArray(),
            asingPerProdi:  $asingPerProdi->toArray(),
            asingPerJalur:  $asingPerJalur->toArray(),
            asingPerTahun:  $asingPerTahun->toArray(),
        );

        return view('livewire.akademik.mahasiswa-index', compact(
            'stats', 'perProdi', 'statusDist', 'trenTahunan', 'komposisiJalur',
            'statsAsing', 'asingPerNegara', 'asingPerProdi', 'asingPerJalur', 'asingPerTahun',
            'tahunList'
        ))->layout('layouts.app', ['title' => 'Dashboard Akademik']);
    }
}
