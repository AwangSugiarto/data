<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimakRekapKampus extends Model
{
    protected $table = 'simak_rekap_kampus';

    protected $fillable = [
        'tahun_kode',
        'total_mahasiswa',
        'total_dosen',
        'total_ruangan',
        'total_kelas',
        'total_jadwal',
        'synced_at',
    ];

    protected $casts = [
        'total_mahasiswa' => 'integer',
        'total_dosen' => 'integer',
        'total_ruangan' => 'integer',
        'total_kelas' => 'integer',
        'total_jadwal' => 'integer',
        'synced_at' => 'datetime',
    ];
}
