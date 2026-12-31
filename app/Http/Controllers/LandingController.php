<?php

namespace App\Http\Controllers;

use App\Models\DimFakultas;
use App\Models\DimProgramStudi;
use App\Models\DimTahunAkademik;
use App\Models\SimakRekapKampus;
use App\Models\SimakRekapMahasiswa;
use App\Models\SimakSyncLog;
use App\Services\Simak\SimakClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LandingController extends Controller
{
    public const CACHE_KEY = 'landing_page_stats_v4';

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('landing_page_stats_v3');
        Cache::forget('landing_page_stats_v2');
    }

    public function index(Request $request): View
    {
        $filterTahun = trim((string) $request->query('tahun', ''));
        $filterJenjang = trim((string) $request->query('jenjang', ''));
        $filterStatus = trim((string) $request->query('status', ''));

        $isDefault = $filterTahun === '' && $filterJenjang === '' && $filterStatus === '';

        $builder = fn (): array => $this->buildData($filterTahun, $filterJenjang, $filterStatus);

        $data = $isDefault
            ? Cache::remember(self::CACHE_KEY, 300, $builder)
            : $builder();

        $data['filters'] = [
            'tahun' => $filterTahun,
            'jenjang' => $filterJenjang,
            'status' => $filterStatus,
        ];
        $data['tahunOptions'] = DimTahunAkademik::orderByDesc('tahun')->get(['id', 'tahun', 'keterangan']);
        $data['jenjangOptions'] = DimProgramStudi::where('status_terkini', true)
            ->whereNotNull('jenjang')->where('jenjang', '!=', '')
            ->distinct()->orderBy('jenjang')->pluck('jenjang')->all();
        $data['statusOptions'] = ['Aktif', 'Lulus / Alumni', 'Stop Out', 'Drop Out', 'Mengundurkan Diri', 'Meninggal'];

        return view('portal', $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildData(string $filterTahun, string $filterJenjang, string $filterStatus): array
    {
        $tahunId = null;
        if ($filterTahun !== '') {
            $tahunId = DimTahunAkademik::where('tahun', (int) $filterTahun)->value('id');
        }

        // Cek apakah data rekap cepat tersedia (dipakai jika tidak filter status akademik atau status = Aktif)
        $rekapQuery = DB::table('simak_rekap_mahasiswa as r')
            ->join('dim_program_studi as p', 'p.id', '=', 'r.program_studi_id')
            ->when($tahunId !== null, fn ($q) => $q->where('r.tahun_akademik_id', $tahunId))
            ->when($filterJenjang !== '', fn ($q) => $q->where('p.jenjang', $filterJenjang));

        $useRekap = ($filterStatus === '' || $filterStatus === 'Aktif') && (clone $rekapQuery)->exists();

        // Statistik Kampus dari SIMAK (Dosen, Ruangan, Kelas, Jadwal)
        $rekapKampusGlobal = SimakRekapKampus::where('tahun_kode', 'global')->first();
        $rekapKampusTahun = $filterTahun !== ''
            ? SimakRekapKampus::where('tahun_kode', $filterTahun)->first()
            : null;
        $rekapKampus = $rekapKampusTahun ?? $rekapKampusGlobal;

        $kampusStats = [
            'total_dosen' => (int) ($rekapKampus?->total_dosen ?? $rekapKampusGlobal?->total_dosen ?? 0),
            'total_ruangan' => (int) ($rekapKampusGlobal?->total_ruangan ?? $rekapKampus?->total_ruangan ?? 0),
            'total_kelas' => (int) ($rekapKampus?->total_kelas ?? 0),
            'total_jadwal' => (int) ($rekapKampus?->total_jadwal ?? 0),
            'total_mhs_simak_global' => (int) ($rekapKampusGlobal?->total_mahasiswa ?? 0),
            'is_filtered_tahun' => $rekapKampusTahun !== null,
        ];

        // Base query detail mahasiswa (fallback jika filterStatus dipilih atau rekap belum ditarik)
        $mhsBase = DB::table('mahasiswas as m')
            ->join('calon_mahasiswas as c', 'c.id', '=', 'm.calon_mahasiswa_id')
            ->join('dim_program_studi as p', 'p.id', '=', 'c.program_studi_id')
            ->when($tahunId !== null, fn ($q) => $q->where('m.tahun_masuk_id', $tahunId))
            ->when($filterJenjang !== '', fn ($q) => $q->where('p.jenjang', $filterJenjang))
            ->when($filterStatus !== '', fn ($q) => $q->where('m.status_akademik', $filterStatus));

        $prodiAktifQuery = DimProgramStudi::aktifPadaPeriode($filterTahun)
            ->when($filterJenjang !== '', fn ($q) => $q->where('jenjang', $filterJenjang));

        $fakultasAktifQuery = DimFakultas::aktifPadaPeriode($filterTahun);

        $totalMahasiswa = $useRekap
            ? (int) (clone $rekapQuery)->sum('r.jumlah_mahasiswa')
            : (int) (clone $mhsBase)->count('m.id');

        $stats = [
            'total_mahasiswa' => $totalMahasiswa,
            'total_dosen' => $kampusStats['total_dosen'],
            'total_fakultas' => (clone $fakultasAktifQuery)->count(),
            'total_prodi' => $prodiAktifQuery->count(),
        ];

        // Jumlah mahasiswa per fakultas (terfilter)
        $mhsPerFakultas = $useRekap
            ? (clone $rekapQuery)
                ->select('p.fakultas_id', DB::raw('SUM(r.jumlah_mahasiswa) as total'))
                ->groupBy('p.fakultas_id')
                ->pluck('total', 'fakultas_id')
            : (clone $mhsBase)
                ->select('p.fakultas_id', DB::raw('COUNT(m.id) as total'))
                ->groupBy('p.fakultas_id')
                ->pluck('total', 'fakultas_id');

        $simakStatusCode = match ($filterStatus) {
            'Aktif' => 'A',
            'Lulus / Alumni', 'Lulus', 'Alumni' => 'L',
            'Stop Out' => 'C',
            'Drop Out' => 'D',
            'Mengundurkan Diri' => 'MN',
            'Meninggal' => 'W',
            default => '',
        };

        // Jumlah mahasiswa per fakultas langsung dari GET /rekap-mahasiswa SIMAK V2 (mendukung tahun_akademik + jenjang + status!)
        $aktifPerFakultasNama = app(SimakClient::class)->fetchRekapAktifPerFakultas(
            $filterTahun !== '' ? $filterTahun : null,
            $filterJenjang !== '' ? $filterJenjang : null,
            $simakStatusCode !== '' ? $simakStatusCode : null,
        );

        $fakultasCards = (clone $fakultasAktifQuery)
            ->with(['programStudi' => fn ($q) => $q
                ->aktifPadaPeriode($filterTahun)
                ->when($filterJenjang !== '', fn ($q2) => $q2->where('jenjang', $filterJenjang))
                ->orderBy('nama_prodi')
                ->select('id', 'fakultas_id', 'nama_prodi', 'jenjang')])
            ->orderBy('id')
            ->get()
            ->map(function (DimFakultas $f) use ($mhsPerFakultas, $aktifPerFakultasNama): array {
                $normNama = strtolower(trim(preg_replace('/^fakultas\s+/i', '', $f->nama_fakultas)));
                $mhsCount = array_key_exists($normNama, $aktifPerFakultasNama)
                    ? (int) $aktifPerFakultasNama[$normNama]
                    : (int) ($mhsPerFakultas[$f->id] ?? 0);

                return [
                    'id' => $f->id,
                    'kode' => $f->kode_fakultas,
                    'nama' => $f->nama_fakultas,
                    'prodi_count' => $f->programStudi->count(),
                    'prodi_names' => $f->programStudi->pluck('nama_prodi')->values()->all(),
                    'mahasiswa_count' => $mhsCount,
                ];
            })
            ->values()
            ->all();

        // Grafik Bar: Distribusi Mahasiswa per Tahun Angkatan (8 tahun terbaru)
        $tahunRows = $useRekap
            ? (clone $rekapQuery)
                ->join('dim_tahun_akademik as t', 't.id', '=', 'r.tahun_akademik_id')
                ->select('t.tahun', DB::raw('SUM(r.jumlah_mahasiswa) as total'))
                ->groupBy('t.tahun')
                ->orderByDesc('t.tahun')
                ->limit(8)
                ->get()
                ->reverse()
                ->values()
            : (clone $mhsBase)
                ->join('dim_tahun_akademik as t', 't.id', '=', 'm.tahun_masuk_id')
                ->select('t.tahun', DB::raw('COUNT(m.id) as total'))
                ->groupBy('t.tahun')
                ->orderByDesc('t.tahun')
                ->limit(8)
                ->get()
                ->reverse()
                ->values();

        $tahunChart = [
            'labels' => $tahunRows->pluck('tahun')->map(fn ($t) => (string) $t)->all(),
            'values' => $tahunRows->pluck('total')->map(fn ($v) => (int) $v)->all(),
        ];

        // Tarik rekap resmi dari GET /rekap-mahasiswa SIMAK V2 (mendukung tahun_akademik + jenjang + status!)
        $rekapParams = [];
        if ($filterTahun !== '') {
            $rekapParams['tahun_akademik'] = $filterTahun;
        }
        if ($filterJenjang !== '') {
            $rekapParams['jenjang'] = $filterJenjang;
        }
        if ($simakStatusCode !== '') {
            $rekapParams['status'] = $simakStatusCode;
        }
        $simakRekapStatus = app(SimakClient::class)->fetchRekapMahasiswa($rekapParams);

        $rekapTaKode = (string) ($simakRekapStatus['filter']['tahun_akademik'] ?? ($filterTahun !== '' ? $filterTahun : '20261'));
        $totalDihitung = (int) ($simakRekapStatus['total_dihitung'] ?? $simakRekapStatus['total_aktif'] ?? $totalMahasiswa);

        // Susun judul & keterangan dinamis sesuai kombinasi filter aktif
        $filterParts = [];
        if ($filterStatus !== '' && $filterStatus !== 'Aktif') {
            $heroMetricTitle = 'Total Mahasiswa · ' . $filterStatus;
            $infografisMhsLabel = 'Mhs ' . $filterStatus;
            $fakultasCountLabel = 'Mhs ' . $filterStatus;
            $filterParts[] = "Status {$filterStatus}";
        } else {
            $heroMetricTitle = 'Total Mahasiswa Aktif';
            $infografisMhsLabel = 'Mahasiswa Aktif';
            $fakultasCountLabel = 'Mhs Aktif';
            $filterParts[] = "Ber-KHS TA {$rekapTaKode}";
        }
        if ($filterJenjang !== '') {
            $heroMetricTitle .= " ({$filterJenjang})";
            $infografisMhsLabel .= " {$filterJenjang}";
            $filterParts[] = "Jenjang {$filterJenjang}";
        }

        $aktifTaLabel = implode(' · ', $filterParts) . ' · Sumber: API SIMAK V2';

        $stats['total_mahasiswa_aktif'] = $totalDihitung;
        $stats['hero_metric_title'] = $heroMetricTitle;
        $stats['infografis_mhs_label'] = $infografisMhsLabel;
        $stats['fakultas_count_label'] = $fakultasCountLabel;
        $stats['rekap_ta_kode'] = $rekapTaKode;
        $stats['filter_badge_label'] = implode(' · ', $filterParts);

        $simakStatusList = ! empty($simakRekapStatus['status_angkatan'])
            ? $simakRekapStatus['status_angkatan']
            : ($simakRekapStatus['status_mahasiswa'] ?? []);

        if ($simakRekapStatus !== null && ! empty($simakStatusList)) {
            $mapped = SimakClient::mapRekapStatusCounts($simakStatusList);
            $chartLabels = [];
            $chartValues = [];
            foreach ($simakStatusList as $sr) {
                $val = (int) ($sr['jumlah'] ?? 0);
                if ($val <= 0) {
                    continue;
                }
                $kode = strtoupper(trim((string) ($sr['kode'] ?? '')));
                $lbl = trim((string) ($sr['status'] ?? ''));
                if ($lbl === '') {
                    $lbl = $kode !== '' ? "Status {$kode}" : 'Belum Diisi';
                }
                $chartLabels[] = $lbl;
                $chartValues[] = $val;
            }
            $statusChart = [
                'labels' => $chartLabels,
                'values' => $chartValues,
            ];
            $aktifKhs = (int) ($simakRekapStatus['total_aktif'] ?? 0);
            $statusSummary = [
                'aktif' => $aktifKhs > 0 ? $aktifKhs : $mapped['aktif'],
                'lulus' => $mapped['lulus'],
                'stop_out' => $mapped['stop_out'],
                'lainnya' => $mapped['drop_out'] + $mapped['undur_diri'] + $mapped['meninggal'] + $mapped['lainnya'],
            ];
        } else {
            $statusRows = (clone $mhsBase)
                ->select('m.status_akademik', DB::raw('COUNT(m.id) as total'))
                ->groupBy('m.status_akademik')
                ->orderByDesc('total')
                ->get();

            $statusChart = [
                'labels' => $statusRows->pluck('status_akademik')->map(fn ($s) => (string) ($s ?: 'Lainnya'))->all(),
                'values' => $statusRows->pluck('total')->map(fn ($v) => (int) $v)->all(),
            ];

            $statusSummary = [
                'aktif' => (int) ($statusRows->firstWhere('status_akademik', 'Aktif')->total ?? 0),
                'lulus' => (int) (($statusRows->firstWhere('status_akademik', 'Lulus')->total ?? 0)
                    + ($statusRows->firstWhere('status_akademik', 'Alumni')->total ?? 0)),
                'stop_out' => (int) ($statusRows->firstWhere('status_akademik', 'Stop Out')->total ?? 0),
                'lainnya' => (int) $statusRows
                    ->reject(fn ($r) => in_array($r->status_akademik, ['Aktif', 'Lulus', 'Alumni', 'Stop Out'], true))
                    ->sum('total'),
            ];
        }

        // Informasi Asal Sekolah dari GET /rekap-mahasiswa SIMAK V2
        $rawSekolah = is_array($simakRekapStatus['sekolah_asal'] ?? null) ? $simakRekapStatus['sekolah_asal'] : [];
        $jenisSekolah = collect($rawSekolah['jenis'] ?? [])
            ->map(fn ($r) => [
                'jenis' => (string) ($r['jenis'] ?? 'Lainnya'),
                'jumlah' => (int) ($r['jumlah'] ?? 0),
            ])
            ->sortByDesc('jumlah')
            ->values()
            ->all();
        $statusSekolah = collect($rawSekolah['status'] ?? [])
            ->mapWithKeys(fn ($r) => [strtolower(trim((string) ($r['status'] ?? ''))) => (int) ($r['jumlah'] ?? 0)])
            ->all();
        $teratasSekolah = collect($rawSekolah['teratas'] ?? [])
            ->map(fn ($r) => [
                'nama' => (string) ($r['nama'] ?? '-'),
                'npsn' => (string) ($r['npsn'] ?? ''),
                'kabupaten' => (string) ($r['kabupaten'] ?? ''),
                'jenis' => (string) ($r['jenis'] ?? ''),
                'status' => (string) ($r['status'] ?? ''),
                'jumlah' => (int) ($r['jumlah'] ?? 0),
            ])
            ->values()
            ->all();

        $rawWilayah = is_array($simakRekapStatus['sebaran_wilayah'] ?? null) ? $simakRekapStatus['sebaran_wilayah'] : [];
        $wilayahProvinsi = collect($rawWilayah['provinsi'] ?? [])
            ->map(fn ($r) => [
                'provinsi' => (string) ($r['provinsi'] ?? '-'),
                'jumlah' => (int) ($r['jumlah'] ?? 0),
            ])
            ->filter(fn ($r) => $r['jumlah'] > 0)
            ->sortByDesc('jumlah')
            ->values()
            ->all();
        $wilayahKabupaten = collect($rawWilayah['kabupaten'] ?? [])
            ->map(fn ($r) => [
                'kabupaten' => (string) ($r['kabupaten'] ?? '-'),
                'provinsi' => (string) ($r['provinsi'] ?? '-'),
                'jumlah' => (int) ($r['jumlah'] ?? 0),
            ])
            ->filter(fn ($r) => $r['jumlah'] > 0)
            ->sortByDesc('jumlah')
            ->values()
            ->all();

        $sekolahAsal = [
            'diisi' => (int) ($rawSekolah['diisi'] ?? 0),
            'tidak_diisi' => (int) ($rawSekolah['tidak_diisi'] ?? 0),
            'npsn_cocok' => (int) ($rawSekolah['npsn_cocok'] ?? 0),
            'jumlah_sekolah' => (int) ($rawSekolah['jumlah_sekolah'] ?? 0),
            'negeri' => (int) ($statusSekolah['negeri'] ?? 0),
            'swasta' => (int) ($statusSekolah['swasta'] ?? 0),
            'jenis' => $jenisSekolah,
            'teratas' => $teratasSekolah,
            'per_provinsi' => $wilayahProvinsi,
            'per_kabupaten' => $wilayahKabupaten,
        ];

        $latestSyncModels = SimakSyncLog::where('status', 'success')
            ->latest('id')
            ->limit(5)
            ->get();

        $latestSyncs = $latestSyncModels
            ->map(fn (SimakSyncLog $s): array => [
                'jenis_label' => $s->jenis_label,
                'filter_tahun' => $s->filter_tahun,
                'ringkasan' => $s->ringkasan,
                'total_diproses' => (int) $s->total_diproses,
                'waktu' => ($s->finished_at ?? $s->created_at)?->format('d M Y · H:i') . ' WIB',
            ])
            ->values()
            ->all();

        $lastSyncAt = $latestSyncModels->first()?->finished_at?->format('d M Y · H:i') . ' WIB';
        if ($latestSyncModels->isEmpty() || ! $latestSyncModels->first()?->finished_at) {
            $lastSyncAt = null;
        }

        $dataSourceMode = $useRekap ? 'rekap' : 'detail';

        // Keterangan rentang angkatan / periode data secara dinamis
        if ($filterTahun !== '') {
            $periodeRangeLabel = "Periode Angkatan {$filterTahun} · Sumber: API SIMAK V2";
        } else {
            $rangeRow = $useRekap
                ? DB::table('simak_rekap_mahasiswa as r')
                    ->join('dim_tahun_akademik as t', 't.id', '=', 'r.tahun_akademik_id')
                    ->where('r.jumlah_mahasiswa', '>', 0)
                    ->selectRaw('MIN(t.tahun) as min_t, MAX(t.tahun) as max_t, COUNT(DISTINCT t.tahun) as cnt_t')
                    ->first()
                : DB::table('mahasiswas as m')
                    ->join('dim_tahun_akademik as t', 't.id', '=', 'm.tahun_masuk_id')
                    ->selectRaw('MIN(t.tahun) as min_t, MAX(t.tahun) as max_t, COUNT(DISTINCT t.tahun) as cnt_t')
                    ->first();

            if ($rangeRow && $rangeRow->min_t && $rangeRow->max_t) {
                $periodeRangeLabel = $rangeRow->min_t === $rangeRow->max_t
                    ? "Periode Angkatan {$rangeRow->min_t} · Sumber: API SIMAK V2"
                    : "Akumulasi {$rangeRow->cnt_t} periode (Angkatan {$rangeRow->min_t} s.d. {$rangeRow->max_t}) · Sumber: API SIMAK V2";
            } else {
                $periodeRangeLabel = 'Sumber: API SIMAK V2';
            }
        }

        return compact(
            'stats',
            'kampusStats',
            'fakultasCards',
            'tahunChart',
            'statusChart',
            'statusSummary',
            'sekolahAsal',
            'latestSyncs',
            'lastSyncAt',
            'dataSourceMode',
            'periodeRangeLabel',
            'aktifTaLabel',
        );
    }
}
