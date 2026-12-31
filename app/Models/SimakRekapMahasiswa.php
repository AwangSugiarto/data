<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SimakRekapMahasiswa extends Model
{
    protected $table = 'simak_rekap_mahasiswa';

    protected $fillable = [
        'tahun_akademik_id',
        'program_studi_id',
        'jumlah_mahasiswa',
        'synced_at',
    ];

    protected $casts = [
        'jumlah_mahasiswa' => 'integer',
        'synced_at' => 'datetime',
    ];

    public function tahunAkademik(): BelongsTo
    {
        return $this->belongsTo(DimTahunAkademik::class, 'tahun_akademik_id');
    }

    public function programStudi(): BelongsTo
    {
        return $this->belongsTo(DimProgramStudi::class, 'program_studi_id');
    }
}
