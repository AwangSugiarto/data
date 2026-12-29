<?php

namespace App\Livewire\Pengaturan;

use App\Models\DimProgramStudi;
use App\Models\DimTahunAkademik;
use App\Models\Mahasiswa;
use App\Models\SimakSyncLog;
use App\Services\Simak\SimakClient;
use App\Services\Simak\SimakSyncService;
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

    public function jalankanSync(string $jenis, SimakSyncService $sync): void
    {
        $tahun = filled($this->filterTahun) ? trim($this->filterTahun) : null;
        $prodi = filled($this->filterProdi) ? trim($this->filterProdi) : null;
        $userId = auth()->id();

        $maxMhsPages = $tahun !== null ? 400 : 50;

        $log = match ($jenis) {
            'master' => $sync->syncMaster($tahun, $prodi, 20, 'manual', $userId),
            'mahasiswa' => $sync->syncMahasiswa($tahun, $prodi, $maxMhsPages, 'manual', $userId),
            'pembayaran' => $sync->syncPembayaranPmb($tahun, $prodi, null, 200, 'manual', $userId),
            'kirim_maba' => $sync->kirimMahasiswaBaru($tahun, $prodi, 100, 'manual', $userId),
            default => null,
        };

        if (! $log) {
            session()->flash('error', 'Jenis sinkronisasi tidak dikenal.');

            return;
        }

        if ($log->status === 'failed') {
            session()->flash('error', $log->ringkasan ?: 'Sinkronisasi gagal.');
        } elseif ($log->status === 'partial') {
            session()->flash('warning', $log->ringkasan ?: 'Sinkronisasi selesai sebagian.');
        } else {
            session()->flash('success', $log->ringkasan ?: 'Sinkronisasi berhasil.');
        }

        $this->resetPage();
    }

    public function lihatDetail(int $id): void
    {
        $this->selectedLogId = $this->selectedLogId === $id ? null : $id;
    }

    public function tutupDetail(): void
    {
        $this->selectedLogId = null;
    }

    public function render(SimakClient $client)
    {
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
            'lastLog' => SimakSyncLog::latest('id')->first(),
            'logs' => $logs,
            'selectedLog' => $selectedLog,
        ]);
    }
}
