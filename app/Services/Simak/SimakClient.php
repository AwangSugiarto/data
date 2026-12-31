<?php

namespace App\Services\Simak;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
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

        // Fallback hanya berlaku untuk tahun ganjil 5 digit (yang sudah dicoba 4 digit dulu) dan tanpa filter prodi
        if (empty($data) && $usedFourDigit && $cleanProdi === null && $cleanTahun !== null) {
            $query['TahunID'] = $cleanTahun;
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
     * Ambil total jumlah mahasiswa secara cepat dari meta.pagination.total (hanya page=1).
     */
    public function countMahasiswa(?string $tahunId = null, ?string $prodi = null): int
    {
        $res = $this->fetchMahasiswaPage(1, $tahunId, $prodi);

        return (int) ($res['pagination']['total'] ?? count($res['data']));
    }

    /**
     * Ambil total record dari endpoint list SIMAK (/dosen, /ruangan, /kelas, /jadwal) lewat page=1.
     *
     * @param  array<string, mixed>  $query
     */
    public function countResource(string $endpoint, array $query = []): int
    {
        $ep = '/' . ltrim($endpoint, '/');
        $params = array_merge(['page' => 1], $query);

        try {
            $response = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($ep, $params);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal("menghitung {$ep}", $e->getMessage());
        }

        if (! $response->successful()) {
            throw SimakException::fromResponse($response, "menghitung {$ep}");
        }

        $total = $response->json('meta.pagination.total');
        if ($total !== null) {
            return (int) $total;
        }

        $data = $response->json('data');

        return is_array($data) ? count($data) : 0;
    }

    /**
     * Hitung jumlah Dosen Aktif Mengajar (DISTINCT DosenID) dari GET /jadwal?tahun=...
     * Menggunakan Http::pool (batch 10 halaman paralel) dan mengecualikan akun placeholder "Dosen Team".
     *
     * @return array{total_dosen_aktif: int, total_jadwal: int}
     */
    public function countDosenAktifMengajar(string $tahunKode): array
    {
        $cleanTahun = trim($tahunKode);
        if ($cleanTahun === '') {
            return ['total_dosen_aktif' => 0, 'total_jadwal' => 0];
        }

        try {
            $first = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get('/jadwal', ['tahun' => $cleanTahun, 'page' => 1]);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal("menghitung dosen aktif {$cleanTahun}", $e->getMessage());
        }

        if (! $first->successful()) {
            throw SimakException::fromResponse($first, "menghitung dosen aktif {$cleanTahun}");
        }

        $totalJadwal = (int) ($first->json('meta.pagination.total') ?? 0);
        $lastPage = (int) ($first->json('meta.pagination.last_page') ?? 1);
        $uniqueDosen = [];

        $collect = static function (array $rows) use (&$uniqueDosen): void {
            foreach ($rows as $row) {
                $id = trim((string) ($row['DosenID'] ?? ''));
                $nama = strtolower(trim((string) ($row['DosenMengajar'] ?? '')));
                if ($id === '' || $id === '0' || str_contains($nama, 'dosen team') || str_contains($nama, 'tim dosen')) {
                    continue;
                }
                $uniqueDosen[$id] = true;
            }
        };

        $collect($first->json('data') ?? []);

        if ($lastPage > 1) {
            $baseUrl = $this->baseUrl();
            $token = $this->token();
            $verify = config('services.simak.verify_tls');
            $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);
            $timeout = (int) config('services.simak.timeout', 30);

            for ($start = 2; $start <= $lastPage; $start += 10) {
                $end = min($lastPage, $start + 9);
                $responses = Http::pool(function (Pool $pool) use ($start, $end, $baseUrl, $token, $verifyTls, $timeout, $cleanTahun) {
                    $reqs = [];
                    for ($p = $start; $p <= $end; $p++) {
                        $reqs[$p] = $pool->as((string) $p)
                            ->baseUrl($baseUrl)
                            ->withOptions(['verify' => $verifyTls])
                            ->withToken($token)
                            ->acceptJson()
                            ->connectTimeout(self::CONNECT_TIMEOUT)
                            ->timeout($timeout)
                            ->get('/jadwal', ['tahun' => $cleanTahun, 'page' => $p]);
                    }

                    return $reqs;
                });

                foreach ($responses as $resp) {
                    if ($resp instanceof \Illuminate\Http\Client\Response && $resp->successful()) {
                        $collect($resp->json('data') ?? []);
                    }
                }
            }
        }

        return [
            'total_dosen_aktif' => count($uniqueDosen),
            'total_jadwal' => $totalJadwal,
        ];
    }

    /**
     * Tarik daftar ringan (hanya NIM & Nama) per tahun secara paralel (10 halaman per batch)
     * menggunakan Http::pool, lalu memanggil callback $onBatch(array $rows, int $donePage, int $lastPage, int $total).
     *
     * @param  callable(list<array{nim: string, nama: string}>, int, int, int): void  $onBatch
     */
    public function fetchMahasiswaIndexBatch(string $tahunKode, callable $onBatch): void
    {
        $cleanTahun = trim($tahunKode);
        if ($cleanTahun === '') {
            return;
        }

        $apiTahun = (strlen($cleanTahun) === 5 && ctype_digit($cleanTahun) && str_ends_with($cleanTahun, '1'))
            ? substr($cleanTahun, 0, 4)
            : $cleanTahun;

        $endpoint = $this->endpoint('mahasiswa_endpoint', '/mahasiswa');

        try {
            $first = $this->request()
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get($endpoint, ['TahunID' => $apiTahun, 'page' => 1]);
        } catch (ConnectionException $e) {
            throw SimakException::koneksiGagal("menarik indeks mahasiswa {$cleanTahun}", $e->getMessage());
        }

        if (! $first->successful()) {
            throw SimakException::fromResponse($first, "menarik indeks mahasiswa {$cleanTahun}");
        }

        $total = (int) ($first->json('meta.pagination.total') ?? 0);
        $lastPage = (int) ($first->json('meta.pagination.last_page') ?? $first->json('meta.pagination.total_pages') ?? 1);

        $extract = static function (array $rawRows): array {
            $out = [];
            foreach ($rawRows as $r) {
                $nim = trim((string) ($r['Nim'] ?? $r['MhswID'] ?? $r['nim'] ?? ''));
                $nama = trim((string) ($r['Nama'] ?? $r['nama'] ?? ''));
                if ($nim === '' || $nama === '') {
                    continue;
                }
                $out[] = ['nim' => $nim, 'nama' => $nama];
            }

            return $out;
        };

        $firstRows = $extract($first->json('data') ?? []);
        $onBatch($firstRows, 1, max(1, $lastPage), $total);

        if ($lastPage <= 1) {
            return;
        }

        $baseUrl = $this->baseUrl();
        $token = $this->token();
        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);
        $timeout = (int) config('services.simak.timeout', 30);

        for ($start = 2; $start <= $lastPage; $start += 10) {
            $end = min($lastPage, $start + 9);
            $responses = Http::pool(function (Pool $pool) use ($start, $end, $baseUrl, $token, $verifyTls, $timeout, $endpoint, $apiTahun) {
                $reqs = [];
                for ($p = $start; $p <= $end; $p++) {
                    $reqs[$p] = $pool->as((string) $p)
                        ->baseUrl($baseUrl)
                        ->withOptions(['verify' => $verifyTls])
                        ->withToken($token)
                        ->acceptJson()
                        ->connectTimeout(self::CONNECT_TIMEOUT)
                        ->timeout($timeout)
                        ->get($endpoint, ['TahunID' => $apiTahun, 'page' => $p]);
                }

                return $reqs;
            });

            $batchRows = [];
            foreach ($responses as $resp) {
                if ($resp instanceof \Illuminate\Http\Client\Response && $resp->successful()) {
                    foreach ($extract($resp->json('data') ?? []) as $item) {
                        $batchRows[] = $item;
                    }
                }
            }

            $onBatch($batchRows, $end, $lastPage, $total);
        }
    }

    /**
     * GET /rekap-mahasiswa — Rekap lengkap dari SIMAK V2:
     * status_mahasiswa, jenis_kelamin, sebaran_wilayah, ukt, mahasiswa_asing, beasiswa, pendaftar, daya_tampung.
     * Di-cache 10 menit (selaras dengan cache & rate-limit 60 req/menit di SIMAK).
     *
     * @param  array{tahun_akademik?: string|null, angkatan?: string|null, fakultas?: string|null, prodi?: string|null, wilayah?: string|null}  $filters
     * @return array<string, mixed>|null
     */
    public function fetchRekapMahasiswa(array $filters = [], bool $fresh = false): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $query = [];
        foreach (['tahun_akademik', 'angkatan', 'fakultas', 'prodi', 'jenjang', 'status', 'wilayah'] as $key) {
            $val = trim((string) ($filters[$key] ?? ''));
            if ($val !== '') {
                $query[$key] = $val;
            }
        }
        ksort($query);

        $cacheKey = 'simak_rekap_mahasiswa_v3_' . md5(json_encode($query));
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
        }

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = $this->request(20)
                ->retry(self::RETRY_DELAYS_MS, 0, fn (Throwable $e) => $this->isRetryable($e), throw: false)
                ->get('/rekap-mahasiswa', $query);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json('data');
            if (! is_array($data)) {
                return null;
            }

            \Illuminate\Support\Facades\Cache::put($cacheKey, $data, 600);

            return $data;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Agregasi status_angkatan lintas beberapa angkatan (mis. 7 tahun / 14 semester terakhir: 2020 s.d. 2026)
     * secara paralel via Http::pool dan di-cache 10 menit.
     *
     * @param  list<string>  $angkatans
     * @return array{aktif: int, stop_out: int, drop_out: int, lulus: int, undur_diri: int, meninggal: int, lainnya: int, total: int}
     */
    public function fetchRekapStatusRentangAngkatan(array $angkatans): array
    {
        $clean = array_values(array_unique(array_filter(array_map('trim', $angkatans))));
        sort($clean);
        if (! $this->isConfigured() || empty($clean)) {
            return self::mapRekapStatusCounts([]);
        }

        $cacheKey = 'simak_rekap_status_rentang_v3_' . md5(implode(',', $clean));
        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['total'])) {
            return $cached;
        }

        $baseUrl = $this->baseUrl();
        $token = $this->token();
        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);

        $responses = Http::pool(function (Pool $pool) use ($clean, $baseUrl, $token, $verifyTls) {
            $reqs = [];
            foreach ($clean as $ang) {
                $reqs[$ang] = $pool->as($ang)
                    ->baseUrl($baseUrl)
                    ->withOptions(['verify' => $verifyTls])
                    ->withToken($token)
                    ->acceptJson()
                    ->connectTimeout(self::CONNECT_TIMEOUT)
                    ->timeout(20)
                    ->get('/rekap-mahasiswa', ['angkatan' => $ang]);
            }

            return $reqs;
        });

        $merged = self::mapRekapStatusCounts([]);
        $perTahun = [];
        foreach ($clean as $ang) {
            $resp = $responses[$ang] ?? null;
            if (! ($resp instanceof \Illuminate\Http\Client\Response) || ! $resp->successful()) {
                continue;
            }
            $rows = $resp->json('data.status_angkatan') ?? [];
            if (! is_array($rows) || empty($rows)) {
                continue;
            }
            $part = self::mapRekapStatusCounts($rows);
            $perTahun[$ang] = [
                'aktif' => (int) ($part['aktif'] ?? 0),
                'lulus' => (int) ($part['lulus'] ?? 0),
                'do' => (int) ($part['drop_out'] ?? 0),
            ];
            foreach ($merged as $k => $v) {
                $merged[$k] += (int) ($part[$k] ?? 0);
            }
        }
        $merged['per_tahun'] = $perTahun;

        // Jangan pernah cache hasil kosong/0 (mis. akibat timeout atau rate-limit 429 sesaat)
        if ($merged['total'] > 0) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $merged, 1800);
        }

        return $merged;
    }

    /**
     * Ambil jumlah mahasiswa (total_dihitung / total_aktif) per Fakultas secara paralel (Http::pool)
     * dari GET /rekap-mahasiswa?fakultas=... dengan dukungan filter tahun_akademik, jenjang, dan status.
     * Di-cache 30 menit. Mengembalikan map [nama_fakultas_normalisasi_lowercase => jumlah].
     *
     * @return array<string, int>
     */
    public function fetchRekapAktifPerFakultas(?string $tahunAkademik = null, ?string $jenjang = null, ?string $status = null): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $ta = trim((string) $tahunAkademik);
        $jen = trim((string) $jenjang);
        $st = trim((string) $status);
        $cacheKey = 'simak_rekap_aktif_fakultas_v2_' . md5("{$ta}|{$jen}|{$st}");

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $fakultasMap = \Illuminate\Support\Facades\Cache::remember('simak_kode_fakultas_map_v1', 3600, function (): array {
            try {
                $prodis = $this->fetchProdi();
            } catch (Throwable) {
                return [];
            }
            $map = [];
            foreach ($prodis as $p) {
                $kf = trim((string) ($p['KodeFakultas'] ?? ''));
                $nf = trim((string) ($p['NamaFakultas'] ?? ''));
                if ($kf !== '' && $nf !== '' && ! isset($map[$kf])) {
                    $map[$kf] = $nf;
                }
            }

            return $map;
        });

        if (empty($fakultasMap)) {
            return [];
        }

        $baseUrl = $this->baseUrl();
        $token = $this->token();
        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);

        $responses = Http::pool(function (Pool $pool) use ($fakultasMap, $baseUrl, $token, $verifyTls, $ta, $jen, $st) {
            $reqs = [];
            foreach ($fakultasMap as $kf => $nf) {
                $q = ['fakultas' => (string) $kf];
                if ($ta !== '') {
                    $q['tahun_akademik'] = $ta;
                }
                if ($jen !== '') {
                    $q['jenjang'] = $jen;
                }
                if ($st !== '') {
                    $q['status'] = $st;
                }
                $reqs[(string) $kf] = $pool->as((string) $kf)
                    ->baseUrl($baseUrl)
                    ->withOptions(['verify' => $verifyTls])
                    ->withToken($token)
                    ->acceptJson()
                    ->connectTimeout(self::CONNECT_TIMEOUT)
                    ->timeout(20)
                    ->get('/rekap-mahasiswa', $q);
            }

            return $reqs;
        });

        $result = [];
        foreach ($fakultasMap as $kf => $nf) {
            $resp = $responses[(string) $kf] ?? null;
            if (! ($resp instanceof \Illuminate\Http\Client\Response) || ! $resp->successful()) {
                continue;
            }
            $jumlah = (int) ($resp->json('data.total_dihitung') ?? $resp->json('data.total_aktif') ?? 0);
            $norm = strtolower(trim(preg_replace('/^fakultas\s+/i', '', $nf)));
            $result[$norm] = $jumlah;
        }

        if (! empty($result)) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $result, 1800);
        }

        return $result;
    }

    /**
     * Ambil sebaran UKT per Fakultas secara paralel (Http::pool) dari GET /rekap-mahasiswa?fakultas=...
     * Di-cache 10 menit agar cepat & hemat rate-limit (maks 11 request sekali per 10 menit).
     *
     * @return array{kelompoks: list<int>, rows: list<array{kode: string, fakultas: string, cols: array<int, int>, total: int}>}
     */
    public function fetchRekapUktPerFakultas(?string $tahunAkademik = null, ?string $angkatan = null): array
    {
        if (! $this->isConfigured()) {
            return ['kelompoks' => [], 'rows' => []];
        }

        $ta = trim((string) $tahunAkademik);
        $ang = trim((string) $angkatan);
        $cacheKey = 'simak_rekap_ukt_fakultas_v1_' . md5("{$ta}|{$ang}");

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['rows'])) {
            return $cached;
        }

        // Ambil daftar resmi KodeFakultas dari GET /prodi (di-cache 1 jam)
        $fakultasMap = \Illuminate\Support\Facades\Cache::remember('simak_kode_fakultas_map_v1', 3600, function (): array {
            try {
                $prodis = $this->fetchProdi();
            } catch (Throwable) {
                return [];
            }
            $map = [];
            foreach ($prodis as $p) {
                $kf = trim((string) ($p['KodeFakultas'] ?? ''));
                $nf = trim((string) ($p['NamaFakultas'] ?? ''));
                if ($kf !== '' && $nf !== '' && ! isset($map[$kf])) {
                    $map[$kf] = $nf;
                }
            }

            return $map;
        });

        if (empty($fakultasMap)) {
            return ['kelompoks' => [], 'rows' => []];
        }

        $baseUrl = $this->baseUrl();
        $token = $this->token();
        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);
        $timeout = 20;

        $responses = Http::pool(function (Pool $pool) use ($fakultasMap, $baseUrl, $token, $verifyTls, $timeout, $ta, $ang) {
            $reqs = [];
            foreach ($fakultasMap as $kf => $nf) {
                $q = ['fakultas' => $kf];
                if ($ta !== '') {
                    $q['tahun_akademik'] = $ta;
                }
                if ($ang !== '') {
                    $q['angkatan'] = $ang;
                }
                $reqs[$kf] = $pool->as((string) $kf)
                    ->baseUrl($baseUrl)
                    ->withOptions(['verify' => $verifyTls])
                    ->withToken($token)
                    ->acceptJson()
                    ->connectTimeout(self::CONNECT_TIMEOUT)
                    ->timeout($timeout)
                    ->get('/rekap-mahasiswa', $q);
            }

            return $reqs;
        });

        $kelompokSet = [];
        $rows = [];
        foreach ($fakultasMap as $kf => $nf) {
            $resp = $responses[$kf] ?? null;
            if (! ($resp instanceof \Illuminate\Http\Client\Response) || ! $resp->successful()) {
                continue;
            }
            $uktList = $resp->json('data.ukt') ?? [];
            if (! is_array($uktList) || empty($uktList)) {
                continue;
            }
            $cols = [];
            $total = 0;
            foreach ($uktList as $item) {
                $klp = (int) ($item['kelompok'] ?? 0);
                $cnt = (int) ($item['jumlah'] ?? 0);
                if ($cnt <= 0) {
                    continue;
                }
                $cols[$klp] = ($cols[$klp] ?? 0) + $cnt;
                $total += $cnt;
                $kelompokSet[$klp] = true;
            }
            if ($total > 0) {
                $rows[] = [
                    'kode' => (string) $kf,
                    'fakultas' => $nf,
                    'cols' => $cols,
                    'total' => $total,
                ];
            }
        }

        $kelompoks = array_keys($kelompokSet);
        sort($kelompoks, SORT_NUMERIC);
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        $result = ['kelompoks' => $kelompoks, 'rows' => $rows];
        if (! empty($rows)) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $result, 1800);
        }

        return $result;
    }

    /**
     * Ambil sebaran UKT per Prodi secara paralel (Http::pool) dari GET /rekap-mahasiswa?prodi=...
     * Dipakai saat Fakultas tertentu dipilih (maks ~11 prodi, hemat rate-limit 60 req/menit) dan di-cache 10 menit.
     *
     * @param  array<string, string>  $prodiMap  [kode_prodi => nama_prodi]
     * @return array{kelompoks: list<int>, rows: list<array{kode: string, prodi: string, cols: array<int, int>, total: int}>}
     */
    public function fetchRekapUktPerProdi(array $prodiMap, ?string $tahunAkademik = null, ?string $angkatan = null): array
    {
        if (! $this->isConfigured() || empty($prodiMap)) {
            return ['kelompoks' => [], 'rows' => []];
        }

        ksort($prodiMap);
        $ta = trim((string) $tahunAkademik);
        $ang = trim((string) $angkatan);
        $cacheKey = 'simak_rekap_ukt_prodi_v1_' . md5("{$ta}|{$ang}|" . implode(',', array_keys($prodiMap)));

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['rows'])) {
            return $cached;
        }

        $baseUrl = $this->baseUrl();
        $token = $this->token();
        $verify = config('services.simak.verify_tls');
        $verifyTls = $verify === null ? ! app()->isLocal() : filter_var($verify, FILTER_VALIDATE_BOOLEAN);

        $kelompokSet = [];
        $rows = [];
        foreach (array_chunk($prodiMap, 12, true) as $chunk) {
            $responses = Http::pool(function (Pool $pool) use ($chunk, $baseUrl, $token, $verifyTls, $ta, $ang) {
                $reqs = [];
                foreach ($chunk as $kp => $np) {
                    $q = ['prodi' => (string) $kp];
                    if ($ta !== '') {
                        $q['tahun_akademik'] = $ta;
                    }
                    if ($ang !== '') {
                        $q['angkatan'] = $ang;
                    }
                    $reqs[(string) $kp] = $pool->as((string) $kp)
                        ->baseUrl($baseUrl)
                        ->withOptions(['verify' => $verifyTls])
                        ->withToken($token)
                        ->acceptJson()
                        ->connectTimeout(self::CONNECT_TIMEOUT)
                        ->timeout(20)
                        ->get('/rekap-mahasiswa', $q);
                }

                return $reqs;
            });

            foreach ($chunk as $kp => $np) {
                $resp = $responses[(string) $kp] ?? null;
                if (! ($resp instanceof \Illuminate\Http\Client\Response) || ! $resp->successful()) {
                    continue;
                }
                $uktList = $resp->json('data.ukt') ?? [];
                if (! is_array($uktList) || empty($uktList)) {
                    continue;
                }
                $cols = [];
                $total = 0;
                foreach ($uktList as $item) {
                    $klp = (int) ($item['kelompok'] ?? 0);
                    $cnt = (int) ($item['jumlah'] ?? 0);
                    if ($cnt <= 0) {
                        continue;
                    }
                    $cols[$klp] = ($cols[$klp] ?? 0) + $cnt;
                    $total += $cnt;
                    $kelompokSet[$klp] = true;
                }
                if ($total > 0) {
                    $rows[] = [
                        'kode' => (string) $kp,
                        'prodi' => (string) $np,
                        'cols' => $cols,
                        'total' => $total,
                    ];
                }
            }
        }

        $kelompoks = array_keys($kelompokSet);
        sort($kelompoks, SORT_NUMERIC);
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        $result = ['kelompoks' => $kelompoks, 'rows' => $rows];
        if (! empty($result)) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $result, 1800);
        }

        return $result;
    }

    /**
     * Petakan array status_mahasiswa / status_angkatan dari GET /rekap-mahasiswa ke bucket standar aplikasi.
     * Catatan: record dengan kode kosong ("") dipisahkan ke 'kosong' dan tidak dimasukkan ke 'total'
     * agar Total Mahasiswa persis mencerminkan mahasiswa berstatus resmi (bukan calon yang batal registrasi).
     *
     * @param  list<array{kode?: string|null, status?: string|null, jumlah?: int|string|null}>  $statusRows
     * @return array{aktif: int, stop_out: int, drop_out: int, lulus: int, undur_diri: int, meninggal: int, lainnya: int, kosong: int, total: int}
     */
    public static function mapRekapStatusCounts(array $statusRows): array
    {
        $counts = [
            'aktif' => 0,
            'stop_out' => 0,
            'drop_out' => 0,
            'lulus' => 0,
            'undur_diri' => 0,
            'meninggal' => 0,
            'lainnya' => 0,
            'kosong' => 0,
            'total' => 0,
        ];

        foreach ($statusRows as $row) {
            $kode = strtoupper(trim((string) ($row['kode'] ?? '')));
            $label = strtolower(trim((string) ($row['status'] ?? '')));
            $jumlah = (int) ($row['jumlah'] ?? 0);
            if ($jumlah <= 0) {
                continue;
            }

            if ($kode === '' && $label === '') {
                $counts['kosong'] += $jumlah;
                continue;
            }

            if ($kode === 'A' || $label === 'aktif') {
                $counts['aktif'] += $jumlah;
            } elseif (in_array($kode, ['C', 'N', 'SO'], true) || str_contains($label, 'cuti') || str_contains($label, 'stop') || str_contains($label, 'non-aktif')) {
                $counts['stop_out'] += $jumlah;
            } elseif (in_array($kode, ['D', 'DO'], true) || str_contains($label, 'drop')) {
                $counts['drop_out'] += $jumlah;
            } elseif ($kode === 'L' || str_contains($label, 'lulus') || str_contains($label, 'alumni')) {
                $counts['lulus'] += $jumlah;
            } elseif (in_array($kode, ['K', 'MN'], true) || str_contains($label, 'undur')) {
                $counts['undur_diri'] += $jumlah;
            } elseif (in_array($kode, ['M', 'W'], true) || str_contains($label, 'meninggal') || str_contains($label, 'wafat')) {
                $counts['meninggal'] += $jumlah;
            } else {
                $counts['lainnya'] += $jumlah;
            }

            $counts['total'] += $jumlah;
        }

        return $counts;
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
