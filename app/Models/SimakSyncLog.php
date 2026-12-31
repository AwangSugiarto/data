<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SimakSyncLog extends Model
{
    protected $table = 'simak_sync_logs';

    protected $fillable = [
        'jenis',
        'trigger',
        'user_id',
        'status',
        'filter_tahun',
        'filter_prodi',
        'total_diproses',
        'created_count',
        'updated_count',
        'skipped_count',
        'failed_count',
        'ringkasan',
        'detail_errors',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'detail_errors' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getJenisLabelAttribute(): string
    {
        return match ($this->jenis) {
            'master' => 'Master Data (Fakultas, Prodi, Status)',
            'rekap' => 'Rekap Cepat (Mhs, Dosen, Kelas, Ruangan)',
            'indeks_nama' => 'Indeks NIM & Nama (Pencarian)',
            'mahasiswa' => 'Data Mahasiswa (Akademik)',
            'pembayaran' => 'Cek Pembayaran / Registrasi PMB',
            'kirim_maba' => 'Kirim Mahasiswa Baru ke SIMAK',
            'all' => 'Sinkronisasi Penuh',
            default => ucfirst($this->jenis),
        };
    }

    public function getDurasiDetikAttribute(): ?int
    {
        if (! $this->started_at || ! $this->finished_at) {
            return null;
        }

        return max(0, (int) $this->started_at->diffInSeconds($this->finished_at));
    }
}
