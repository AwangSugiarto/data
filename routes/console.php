<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── Sinkronisasi Harian Otomatis API SIMAK V2 (WIB / Asia/Jakarta) ───────────
$simakReady = fn (): bool => filled(config('services.simak.token'));

Schedule::command('simak:sync master --trigger=scheduler')
    ->dailyAt('01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->when($simakReady);

Schedule::command('simak:sync rekap --trigger=scheduler')
    ->dailyAt('01:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->when($simakReady);

Schedule::command('simak:sync mahasiswa --trigger=scheduler')
    ->dailyAt('01:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->when($simakReady);

Schedule::command('simak:sync pembayaran --trigger=scheduler')
    ->dailyAt('02:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->when($simakReady);

Schedule::command('simak:sync kirim-maba --trigger=scheduler')
    ->dailyAt('02:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->when($simakReady);
