<?php

namespace App\Services\Simak;

use Illuminate\Http\Client\Response;
use RuntimeException;

class SimakException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
    ) {
        parent::__construct($message, $statusCode ?? 0);
    }

    public static function koneksiGagal(string $aksi, string $detail): self
    {
        return new self("Gagal terhubung ke API SIMAK saat {$aksi}: {$detail}");
    }

    public static function fromResponse(Response $response, string $aksi): self
    {
        $msg = $response->json('meta.message')
            ?? $response->json('message')
            ?? $response->json('error')
            ?? "HTTP {$response->status()}";

        return new self("Gagal {$aksi} (HTTP {$response->status()}): {$msg}", $response->status());
    }
}
