<?php

namespace App\Http\Controllers;

use App\Models\CalonMahasiswa;
use App\Models\DimFakultas;
use App\Models\DimProgramStudi;
use App\Models\Mahasiswa;
use App\Models\SimakSyncLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(): View
    {
        $data = Cache::remember('landing_page_stats_v1', 300, function (): array {
            $stats = [
                'total_mahasiswa' => Mahasiswa::count(),
                'total_cama' => CalonMahasiswa::count(),
                'total_fakultas' => DimFakultas::where('status_terkini', true)->count(),
                'total_prodi' => DimProgramStudi::where('status_terkini', true)->count(),
            ];

            // Hitung jumlah mahasiswa per fakultas
            $mhsPerFakultas = DB::table('mahasiswas as m')
                ->join('calon_mahasiswas as c', 'c.id', '=', 'm.calon_mahasiswa_id')
                ->join('dim_program_studi as p', 'p.id', '=', 'c.program_studi_id')
                ->select('p.fakultas_id', DB::raw('COUNT(m.id) as total'))
                ->groupBy('p.fakultas_id')
                ->pluck('total', 'fakultas_id');

            $fakultasCards = DimFakultas::where('status_terkini', true)
                ->with(['programStudi' => fn ($q) => $q->where('status_terkini', true)->orderBy('nama_prodi')->select('id', 'fakultas_id', 'nama_prodi', 'jenjang')])
                ->orderBy('id')
                ->get()
                ->map(function (DimFakultas $f) use ($mhsPerFakultas): array {
                    return [
                        'id' => $f->id,
                        'kode' => $f->kode_fakultas,
                        'nama' => $f->nama_fakultas,
                        'prodi_count' => $f->programStudi->count(),
                        'prodi_names' => $f->programStudi->pluck('nama_prodi')->values()->all(),
                        'mahasiswa_count' => (int) ($mhsPerFakultas[$f->id] ?? 0),
                    ];
                })
                ->values()
                ->all();

            // Grafik Bar: Distribusi Mahasiswa per Tahun Angkatan (8 tahun terbaru)
            $tahunRows = DB::table('mahasiswas as m')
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

            // Grafik Donut: Distribusi Status Akademik Mahasiswa
            $statusRows = DB::table('mahasiswas')
                ->select('status_akademik', DB::raw('COUNT(*) as total'))
                ->groupBy('status_akademik')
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

            $latestSyncs = SimakSyncLog::where('status', 'success')
                ->latest('id')
                ->limit(5)
                ->get();

            $lastSyncAt = $latestSyncs->first()?->finished_at;

            return compact('stats', 'fakultasCards', 'tahunChart', 'statusChart', 'statusSummary', 'latestSyncs', 'lastSyncAt');
        });

        return view('welcome', $data);
    }
}
