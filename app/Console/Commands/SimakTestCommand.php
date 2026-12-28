<?php

namespace App\Console\Commands;

use App\Services\Simak\SimakClient;
use Illuminate\Console\Command;

class SimakTestCommand extends Command
{
    protected $signature = 'simak:test';

    protected $description = 'Uji koneksi dan validitas token API SIMAK V2';

    public function handle(SimakClient $client): int
    {
        $this->info('Menguji koneksi ke: ' . $client->baseUrl());
        $result = $client->testConnection();

        if ($result['ok']) {
            $this->info('OK: ' . $result['message']);

            return self::SUCCESS;
        }

        $this->error('GAGAL: ' . $result['message']);

        return self::FAILURE;
    }
}
