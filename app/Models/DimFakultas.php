<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class DimFakultas extends Model
{
    protected $table = 'dim_fakultas';

    protected $fillable = [
        'nama_fakultas', 'kode_fakultas', 'status_terkini',
        'berlaku_dari', 'berlaku_sampai', 'fakultas_induk_id',
        'pejabat', 'nip_pejabat', 'telepon', 'email', 'keterangan',
    ];

    protected $casts = [
        'status_terkini' => 'boolean',
        'berlaku_dari'   => 'date',
        'berlaku_sampai' => 'date',
    ];

    public function fakultasInduk(): BelongsTo
    {
        return $this->belongsTo(DimFakultas::class, 'fakultas_induk_id');
    }

    public function cabangFakultas(): HasMany
    {
        return $this->hasMany(DimFakultas::class, 'fakultas_induk_id');
    }

    public function alias(): HasMany
    {
        return $this->hasMany(FakultasAlias::class, 'fakultas_id');
    }

    public function programStudi(): HasMany
    {
        return $this->hasMany(DimProgramStudi::class, 'fakultas_id');
    }

    /**
     * Filter fakultas yang berlaku pada kode Tahun Akademik tertentu (SCD Type-2: berlaku_dari & berlaku_sampai).
     */
    public function scopeAktifPadaPeriode($query, ?string $tahunKode)
    {
        $refDate = self::periodeToDate($tahunKode);
        if ($refDate === null) {
            return $query->where('status_terkini', true);
        }

        return $query->where(function ($q) use ($refDate) {
            $q->where(function ($dated) use ($refDate) {
                $dated->where(function ($d) {
                    $d->whereNotNull('berlaku_dari')->orWhereNotNull('berlaku_sampai');
                })
                    ->where(fn ($d) => $d->whereNull('berlaku_dari')->orWhere('berlaku_dari', '<=', $refDate))
                    ->where(fn ($d) => $d->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $refDate));
            })->orWhere(function ($undated) {
                $undated->whereNull('berlaku_dari')
                    ->whereNull('berlaku_sampai')
                    ->where('status_terkini', true);
            });
        });
    }

    /**
     * Konversi kode Tahun Akademik (mis. 20252 -> 2026-02-01, 20261 -> 2026-09-01, 20271 -> 2027-09-01).
     */
    public static function periodeToDate(?string $tahunKode): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $tahunKode);
        if ($digits === '' || strlen($digits) < 4) {
            return null;
        }

        $year = (int) substr($digits, 0, 4);
        $smt = strlen($digits) >= 5 ? (int) substr($digits, 4, 1) : 1;

        if ($smt === 2) {
            return sprintf('%04d-02-01', $year + 1);
        }

        return sprintf('%04d-09-01', $year);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable();
    }
}
