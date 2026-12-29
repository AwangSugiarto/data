<?php

namespace App\Services\Simak;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien HTTP untuk API SIMAK V2 UIN Raden Fatah Palembang
 * (https://adminsimak.radenfatah.ac.id/api/v1)
 */
class SimakClient
{
    private const CONNECT_TIMEOUT = 5;

    /** @var list<int> */
    private const RETRY_DELAYS_MS = [200, 1000];

    public function isConfigured(): bool
    {
        return filled($this->baseUrl()) && filled($this->token());
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.simak.base_url', 'https://adminsimak.radenfatah.ac.id/api/v1'), '/');
    }

    protected function token(): string
    {
        return trim((string) config('services.simak.token', ''));
    }

    protected function endpoint(string $key, string $default): string
    {
        return '/' . ltrim((string) config("services.simak.{$key}", $default), '/');
    }

    protected function request(?int $timeout = null): PendingRequest
    {
        $token = $this->token();
        if ($token === '') {
            throw new SimakException('Token API SIMAK belum diatur (SIMAK_TOKEN di file .env).');
        }

        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);

        return Http::baseUrl($this->baseUrl())
            ->withOptions(['verify' => $verifyTls])
            ->withToken($token)
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout($timeout ?? (int) config('services.simak.timeout', 30));
    }

    /**
     * Uji koneksi & validitas token API SIMAK menggunakan GET /mahasiswa?page=1.
     *
     * @return array{ok: bool, message: string, status: int|null}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'SIMAK_BASE_URL atau SIMAK_TOKEN belum diatur di .env.',
                'status' => null,
            ];
        }

        try {
            $response = $this->request(10)->get($this->endpoint('mahasiswa_endpoint', '/mahasiswa'), ['page' => 1]);
            if ($response->successful()) {
                $total = $response->json('meta.pagination.total');
                $extra = $total !== null ? " (total record mahasiswa: {$total})" : '';

                return [
                    'ok' => true,
                    'message' => "Terhubung ke API SIMAK V2{$extra}.",
                    'status' => $response->status(),
                ];
            }

            $msg = $response->json('meta.message') ?? $response->json('message') ?? "HTTP {$response->status()}";

            return [
                'ok' => false,
                'message' => "API SIMAK merespons error: {$msg} (HTTP {$response->status()}).",
                'status' => $response->status(),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Gagal terhubung ke API SIMAK: ' . $e->getMessage(),
                'status' => null,
            ];
        }
    }

    /**
     * GET /mahasiswa dengan paginasi & filter opsional TahunID dan prodi.
     * Termasuk fallback otomatis TahunID 5 digit (20251) -> 4 digit (2025).
     *
     * @return array{data: list<array<string, mixed>>, pagination: array<string, mixed>}
     */
    public function fetchMahasiswaPage(int $page = 1, ?string $tahunId = null, ?string $prodi = null): array
    {
        $cleanTahun = filled($tahunId) ? trim($tahunId) : null;
        $cleanProdi = filled($prodi) ? trim($prodi) : null;

        $query = ['page' => max(1, $page)];
        $usedFourDigit = false;
        if ($cleanTahun !== null) {
            // Di SIMAK V2 UIN RF, GET /mahasiswa memakai TahunID 4 digit untuk angkatan reguler/ganjil (2026, 2021, dst.),
            // sedangkan semester genap (mis. 20252) tetap 5 digit.
            if (strlen($cleanTahun) === 5 && ctype_digit($cleanTahun) && str_ends_with($cleanTahun, '1')) {
                $query['TahunID'] = substr($cleanTahun, 0, 4);
                $usedFourDigit = true;
            } else {
                $query['TahunID'] = $cleanTahun;
            }
        }
        if ($cleanProdi !== null) {
            $query['prodi'] = $cleanProdi;
        }

        $endpoint = $this->endpoint('mahasiswa_endpoint', '/mahasiswa');

        try {
            $response = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($endpoint, $query);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal('mengambil data mahasiswa', $e->getMessage());
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, 'mengambil data mahasiswa');
        }

        $data = $response->json('data');
        $pagination = $response->json('meta.pagination') ?? [];

        if (empty($data) && $cleanTahun !== null && strlen($cleanTahun) === 5 && ctype_digit($cleanTahun)) {
            $query['TahunID'] = $usedFourDigit ? $cleanTahun : substr($cleanTahun, 0, 4);
            try {
                $retry = $this->request()->get($endpoint, $query);
                if ($retry->successful()) {
                    $data = $retry->json('data');
                    $pagination = $retry->json('meta.pagination') ?? [];
                }
            } catch (ConnectionException) {
                // Keep initial empty response
            }
        }

        return [
            'data' => is_array($data) ? array_values($data) : [],
            'pagination' => is_array($pagination) ? $pagination : [],
        ];
    }

    /**
     * GET /mahasiswa/{nim}
     *
     * @return array<string, mixed>|null
     */
    public function fetchMahasiswaByNim(string $nim): ?array
    {
        $nim = trim($nim);
        if ($nim === '') {
            return null;
        }

        $endpoint = $this->endpoint('mahasiswa_endpoint', '/mahasiswa') . '/' . urlencode($nim);

        try {
            $response = $this->request()->get($endpoint);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal("mengambil mahasiswa {$nim}", $e->getMessage());
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, "mengambil mahasiswa {$nim}");
        }

        $data = $response->json('data');

        return is_array($data) ? $data : null;
    }

    /**
     * GET /prodi — daftar resmi Program Studi dan Fakultas dari SIMAK V2.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchProdi(): array
    {
        $endpoint = $this->endpoint('prodi_endpoint', '/prodi');

        try {
            $response = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($endpoint);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal('mengambil data prodi & fakultas', $e->getMessage());
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, 'mengambil data prodi & fakultas');
        }

        $data = $response->json('data');

        return is_array($data) ? array_values($data) : [];
    }

    /**
     * GET /kurikulum untuk memperkaya referensi Program Studi.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchKurikulum(): array
    {
        $endpoint = $this->endpoint('kurikulum_endpoint', '/kurikulum');

        try {
            $response = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($endpoint);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal('mengambil data kurikulum', $e->getMessage());
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, 'mengambil data kurikulum');
        }

        $data = $response->json('data');

        return is_array($data) ? array_values($data) : [];
    }

    /**
     * GET /payment-status untuk memeriksa status pembayaran UKT/PMB.
     *
     * @return array{is_lunas: bool, status: string, jumlah: int|null, raw: array<string, mixed>}
     */
    public function cekPembayaran(string $billkey, string $tahunAkademik, ?string $billCode = null): array
    {
        $endpoint = $this->endpoint('payment_status_endpoint', '/payment-status');
        $code = $billCode ?: (string) config('services.simak.bill_code_ukt', '98');

        try {
            $response = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($endpoint, [
                    'billkey' => $billkey,
                    'bill_code' => $code,
                    'TahunID' => $tahunAkademik,
                ]);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal("mengecek pembayaran {$billkey}", $e->getMessage());
        }

        if ($response->status() === 404) {
            return [
                'is_lunas' => false,
                'status' => 'NOT_FOUND',
                'jumlah' => null,
                'raw' => [],
            ];
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, "mengecek pembayaran {$billkey}");
        }

        $data = $response->json('data');
        if (! is_array($data)) {
            throw new SimakException("Respons status pembayaran SIMAK untuk {$billkey} tidak dikenali.", $response->status());
        }

        return [
            'is_lunas' => (int) ($data['paid_flag'] ?? 0) === 1,
            'status' => (string) ($data['status'] ?? 'UNKNOWN'),
            'jumlah' => isset($data['amount']) && is_numeric($data['amount']) ? (int) $data['amount'] : null,
            'raw' => $data,
        ];
    }

    /**
     * POST /mahasiswa-baru untuk mengirim data mahasiswa baru yang sudah registrasi ke SIMAK.
     *
     * @param  array<string, mixed>  $payload
     */
    public function kirimMahasiswaBaru(array $payload): void
    {
        $endpoint = $this->endpoint('mahasiswa_baru_endpoint', '/mahasiswa-baru');

        try {
            $response = $this->request()->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal('mengirim mahasiswa baru', $e->getMessage());
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, 'mengirim mahasiswa baru');
        }
    }

    private function isRetryable(Throwable $e): bool
    {
        return $e instanceof ConnectionException
            || ($e instanceof RequestException
                && ($e->response->serverError() || $e->response->tooManyRequests()));
    }
}
