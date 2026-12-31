<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimakMahasiswaCache extends Model
{
    protected $table = 'simak_mahasiswa_cache';

    protected $fillable = [
        'nim',
        'nama',
        'tahun_id',
        'prodi_kode',
        'prodi_nama',
        'fakultas_nama',
        'program_id',
        'status_mhsw_id',
        'status_mhsw',
        'kelamin',
        'penasehat_akademik',
        'detail_payload',
        'detail_fetched_at',
        'searched_count',
        'last_searched_at',
    ];

    protected $casts = [
        'detail_payload' => 'array',
        'detail_fetched_at' => 'datetime',
        'last_searched_at' => 'datetime',
        'searched_count' => 'integer',
    ];

    /**
     * Simpan atau perbarui record dari respons live GET /mahasiswa/{nim} SIMAK V2.
     *
     * @param  array<string, mixed>  $data
     */
    public static function saveFromSimakDetail(array $data, bool $incrementSearch = true): self
    {
        $nim = trim((string) ($data['MhswID'] ?? $data['Nim'] ?? $data['nim'] ?? ''));
        $nama = trim((string) ($data['Nama'] ?? $data['nama'] ?? ''));

        $record = self::firstOrNew(['nim' => $nim]);
        $record->fill([
            'nim' => $nim,
            'nama' => $nama !== '' ? $nama : ($record->nama ?: '-'),
            'tahun_id' => trim((string) ($data['TahunID'] ?? '')) ?: $record->tahun_id,
            'prodi_kode' => trim((string) ($data['ProdiID'] ?? $data['KodeProdi'] ?? '')) ?: $record->prodi_kode,
            'prodi_nama' => trim((string) ($data['Prodi'] ?? $data['NamaProdi'] ?? '')) ?: $record->prodi_nama,
            'fakultas_nama' => trim((string) ($data['Fakultas'] ?? $data['NamaFakultas'] ?? '')) ?: $record->fakultas_nama,
            'program_id' => trim((string) ($data['ProgramID'] ?? '')) ?: $record->program_id,
            'status_mhsw_id' => trim((string) ($data['StatusMhswID'] ?? '')) ?: $record->status_mhsw_id,
            'status_mhsw' => trim((string) ($data['StatusMhsw'] ?? '')) ?: $record->status_mhsw,
            'kelamin' => trim((string) ($data['Kelamin'] ?? '')) ?: $record->kelamin,
            'penasehat_akademik' => trim((string) ($data['PenasehatAkademik'] ?? '')) ?: $record->penasehat_akademik,
            'detail_payload' => $data,
            'detail_fetched_at' => now(),
            'last_searched_at' => now(),
        ]);

        if ($incrementSearch) {
            $record->searched_count = ((int) $record->searched_count) + 1;
        }

        $record->save();

        return $record;
    }
}
