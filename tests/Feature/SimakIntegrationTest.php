<?php

namespace Tests\Feature;

use App\Models\CalonMahasiswa;
use App\Models\DimFakultas;
use App\Models\DimProgramStudi;
use App\Models\DimTahunAkademik;
use App\Models\Mahasiswa;
use App\Models\SimakSyncLog;
use App\Services\Simak\SimakClient;
use App\Services\Simak\SimakSyncService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimakIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.simak.base_url' => 'https://adminsimak.radenfatah.ac.id/api/v1',
            'services.simak.token' => 'test-simak-token',
            'services.simak.bill_code_ukt' => '98',
        ]);
    }

    public function test_simak_connection_and_test_command(): void
    {
        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa*' => Http::response([
                'data' => [],
                'meta' => ['pagination' => ['total' => 1234]],
            ], 200),
        ]);

        $res = app(SimakClient::class)->testConnection();
        $this->assertTrue($res['ok']);
        $this->assertStringContainsString('1234', $res['message']);

        $this->artisan('simak:test')->assertExitCode(0);
    }

    public function test_sync_master_and_mahasiswa_creates_and_updates_records(): void
    {
        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa*' => Http::response([
                'data' => [
                    [
                        'MhswID' => '2501010099',
                        'Nama' => 'Budi Santoso SIMAK',
                        'ProdiID' => 'SMKTI',
                        'Prodi' => 'Sistem Informasi SIMAK Test',
                        'Fakultas' => 'Fakultas Sains SIMAK Test',
                        'TahunID' => '20251',
                        'StatusMhswID' => 'A',
                        'StatusMhsw' => 'Aktif',
                        'Kelamin' => 'L',
                    ],
                ],
                'meta' => ['pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => 1]],
            ], 200),
            'adminsimak.radenfatah.ac.id/api/v1/prodi*' => Http::response([
                'data' => [
                    [
                        'KodeProdi' => 'SMKTI',
                        'NamaProdi' => 'S1 Sistem Informasi SIMAK Test',
                        'KodeFakultas' => '8',
                        'NamaFakultas' => 'Fakultas Sains SIMAK Test',
                    ],
                ],
            ], 200),
            'adminsimak.radenfatah.ac.id/api/v1/kurikulum*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $sync = app(SimakSyncService::class);

        $masterLog = $sync->syncMaster('20251', null, 5, 'manual');
        $this->assertEquals('success', $masterLog->status);
        $this->assertDatabaseHas('dim_fakultas', ['nama_fakultas' => 'Sains SIMAK Test']);
        $this->assertDatabaseHas('dim_program_studi', [
            'kode_prodi' => 'SMKTI',
            'status_terkini' => false,
        ]);

        $mhsLog = $sync->syncMahasiswa('20251', null, 5, 'manual');
        $this->assertEquals('success', $mhsLog->status);
        $this->assertEquals(1, $mhsLog->created_count);
        $this->assertDatabaseHas('mahasiswas', ['nim' => '2501010099', 'status_akademik' => 'Aktif']);

        // Second sync should update, not duplicate
        $mhsLog2 = $sync->syncMahasiswa('20251', null, 5, 'scheduler');
        $this->assertEquals('success', $mhsLog2->status);
        $this->assertEquals(1, $mhsLog2->updated_count);
        $this->assertEquals('scheduler', $mhsLog2->trigger);
    }

    public function test_sync_mahasiswa_infers_tahun_from_nim_when_tahun_id_missing(): void
    {
        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa*' => Http::response([
                'data' => [
                    [
                        'Nim' => '0617001',
                        'Nama' => 'ACHMAD SYUKRI TEST',
                        'Prodi' => 'S1 Hukum Ekonomi Syariah',
                        'Fakultas' => 'Fakultas Syariah dan Hukum',
                    ],
                ],
                'meta' => ['pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => 1]],
            ], 200),
        ]);

        $log = app(SimakSyncService::class)->syncMahasiswa(null, null, 1, 'manual');
        $this->assertEquals('success', $log->status);
        $this->assertEquals(0, $log->failed_count);
        $this->assertEquals(1, $log->created_count);
        $this->assertDatabaseHas('dim_tahun_akademik', ['tahun' => 20061]);
        $this->assertDatabaseHas('mahasiswas', ['nim' => '0617001']);
        $this->assertNotNull(Mahasiswa::where('nim', '0617001')->first()->simak_pushed_at);
    }

    public function test_sync_pembayaran_pmb_registers_paid_calon_mahasiswa(): void
    {
        $tahun = DimTahunAkademik::firstOrCreate(['tahun' => 20291], ['keterangan' => '2029 Ganjil']);
        $fak = DimFakultas::create([
            'nama_fakultas' => 'Fakultas Test Bayar',
            'kode_fakultas' => 'FTBYR',
            'status_terkini' => true,
        ]);
        $prodi = DimProgramStudi::create([
            'fakultas_id' => $fak->id,
            'nama_prodi' => 'Prodi Test Bayar',
            'kode_prodi' => 'PTBYR',
            'jenjang' => 'S1',
            'status_terkini' => true,
        ]);

        $cama = CalonMahasiswa::create([
            'nomor_pendaftaran' => 'PMB-TEST-9901',
            'nama' => 'Siti Aminah Test',
            'tahun_akademik_id' => $tahun->id,
            'program_studi_id' => $prodi->id,
            'is_lulus' => true,
        ]);

        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/payment-status*' => Http::response([
                'data' => [
                    'paid_flag' => 1,
                    'status' => 'PAID',
                    'amount' => 3500000,
                ],
            ], 200),
        ]);

        $log = app(SimakSyncService::class)->syncPembayaranPmb('20291', 'PTBYR', '98', 50, 'manual');

        $this->assertEquals('success', $log->status);
        $this->assertEquals(1, $log->created_count);
        $this->assertDatabaseHas('mahasiswas', [
            'calon_mahasiswa_id' => $cama->id,
            'status_akademik' => 'Aktif',
        ]);
    }

    public function test_sync_pembayaran_pmb_treats_404_as_skipped(): void
    {
        $tahun = DimTahunAkademik::firstOrCreate(['tahun' => 20291], ['keterangan' => '2029 Ganjil']);
        $fak = DimFakultas::create([
            'nama_fakultas' => 'Fakultas Test 404',
            'kode_fakultas' => 'FT404',
            'status_terkini' => true,
        ]);
        $prodi = DimProgramStudi::create([
            'fakultas_id' => $fak->id,
            'nama_prodi' => 'Prodi Test 404',
            'kode_prodi' => 'PT404',
            'jenjang' => 'S1',
            'status_terkini' => true,
        ]);

        CalonMahasiswa::create([
            'nomor_pendaftaran' => 'PMB-TEST-9904',
            'nama' => 'Belum Ada Tagihan Test',
            'tahun_akademik_id' => $tahun->id,
            'program_studi_id' => $prodi->id,
            'is_lulus' => true,
        ]);

        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/payment-status*' => Http::response([
                'meta' => ['code' => 404, 'status' => 'error', 'message' => 'Tagihan tidak ditemukan'],
                'data' => null,
            ], 404),
        ]);

        $log404 = app(SimakSyncService::class)->syncPembayaranPmb('20291', 'PT404', '98', 50, 'manual');
        $this->assertEquals('success', $log404->status);
        $this->assertEquals(0, $log404->failed_count);
        $this->assertEquals(1, $log404->skipped_count);
    }

    public function test_kirim_mahasiswa_baru_posts_payload_and_marks_pushed(): void
    {
        $tahun = DimTahunAkademik::firstOrCreate(['tahun' => 20291], ['keterangan' => '2029 Ganjil']);
        $fak = DimFakultas::create([
            'nama_fakultas' => 'Fakultas Test Push',
            'kode_fakultas' => 'FTPSH',
            'status_terkini' => true,
        ]);
        $prodi = DimProgramStudi::create([
            'fakultas_id' => $fak->id,
            'nama_prodi' => 'Prodi Test Push',
            'kode_prodi' => 'PTPSH',
            'jenjang' => 'S1',
            'status_terkini' => true,
        ]);

        $cama = CalonMahasiswa::create([
            'nomor_pendaftaran' => 'PMB-PUSH-9902',
            'nama' => 'Ahmad Fauzi Test',
            'tahun_akademik_id' => $tahun->id,
            'program_studi_id' => $prodi->id,
            'jenis_kelamin' => 'L',
            'is_lulus' => true,
        ]);

        $mhs = Mahasiswa::create([
            'calon_mahasiswa_id' => $cama->id,
            'nim' => '2901010099',
            'tahun_masuk_id' => $tahun->id,
            'status_akademik' => 'Aktif',
        ]);

        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa-baru*' => Http::response(['status' => 'ok'], 200),
        ]);

        $log = app(SimakSyncService::class)->kirimMahasiswaBaru('20291', 'PTPSH', 50, 'manual');

        $this->assertEquals('success', $log->status);
        $this->assertEquals(1, $log->created_count);
        $this->assertNotNull($mhs->fresh()->simak_pushed_at);
        $this->assertInstanceOf(SimakSyncLog::class, $log);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/mahasiswa-baru')
            && $req['nim'] === '2901010099'
            && $req['nama_lengkap'] === 'Ahmad Fauzi Test');
    }

    public function test_landing_page_renders_with_real_statistics(): void
    {
        // Public welcome page is restored
        $this->get('/')->assertStatus(200)->assertSee('Pusat Informasi');

        // /beranda requires authentication
        $this->get('/beranda')->assertRedirect('/login');

        // Authenticated user gets the JDIH-style portal (both cold and cached hit)
        $user = \App\Models\User::first() ?? \App\Models\User::factory()->create();
        $this->actingAs($user)->get('/beranda')->assertStatus(200)->assertSee('Transparansi Data Akademik');
        $response = $this->actingAs($user)->get('/beranda');

        $response->assertStatus(200);
        $response->assertSee('Transparansi Data Akademik');
        $response->assertSee('Infografis');
        $response->assertSee('Sebaran');

        // Filtered /beranda by tahun, jenjang, status
        $this->actingAs($user)
            ->get('/beranda?tahun=20251&jenjang=S1&status=Aktif')
            ->assertStatus(200)
            ->assertSee('Filter Periode');
    }

    public function test_sync_rekap_stores_prodi_and_campus_totals_fast(): void
    {
        $fak = DimFakultas::create([
            'nama_fakultas' => 'Fakultas Rekap Test',
            'kode_fakultas' => 'FRKP',
            'status_terkini' => true,
        ]);
        $prodi = DimProgramStudi::create([
            'fakultas_id' => $fak->id,
            'nama_prodi' => 'Prodi Rekap Test',
            'kode_prodi' => 'RKP01',
            'jenjang' => 'S1',
            'status_terkini' => true,
        ]);

        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/ruangan*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 782]]], 200),
            'adminsimak.radenfatah.ac.id/api/v1/kelas*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 140]]], 200),
            'adminsimak.radenfatah.ac.id/api/v1/jadwal*' => Http::response([
                'data' => [
                    ['DosenID' => '19810101', 'DosenMengajar' => 'Dr. Ahmad'],
                    ['DosenID' => '19810101', 'DosenMengajar' => 'Dr. Ahmad'],
                    ['DosenID' => '19820202', 'DosenMengajar' => 'Dr. Budi'],
                    ['DosenID' => '76131', 'DosenMengajar' => 'Dosen Team S2 IAT'],
                ],
                'meta' => ['pagination' => ['total' => 5200, 'last_page' => 1]],
            ], 200),
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 95]]], 200),
        ]);

        $log = app(SimakSyncService::class)->syncRekap('20291', 'RKP01', 'manual');

        $this->assertEquals('success', $log->status);
        $this->assertDatabaseHas('simak_rekap_kampus', [
            'tahun_kode' => 'global',
            'total_dosen' => 2,
            'total_ruangan' => 782,
        ]);
        $this->assertDatabaseHas('simak_rekap_mahasiswa', [
            'program_studi_id' => $prodi->id,
            'jumlah_mahasiswa' => 95,
        ]);
    }

    public function test_live_simak_search_by_nim_caches_only_searched_detail(): void
    {
        Http::fake([
            'adminsimak.radenfatah.ac.id/api/v1/mahasiswa/261021010001*' => Http::response([
                'data' => [
                    'MhswID' => '261021010001',
                    'Nama' => 'SYARIFUL AHYAR TEST',
                    'ProdiID' => '74230',
                    'Prodi' => 'S1 Hukum Keluarga Islam',
                    'Fakultas' => 'Fakultas Syariah dan Hukum',
                    'ProgramID' => 'REG',
                    'TahunID' => '2026',
                    'StatusMhswID' => 'A',
                    'StatusMhsw' => 'Aktif',
                    'Kelamin' => 'L',
                    'PenasehatAkademik' => '197011261997032002',
                ],
            ], 200),
        ]);

        $user = \App\Models\User::first() ?? \App\Models\User::factory()->create();
        $this->actingAs($user)->get('/pencarian')->assertStatus(200);

        $detail = app(SimakClient::class)->fetchMahasiswaByNim('261021010001');
        $saved = \App\Models\SimakMahasiswaCache::saveFromSimakDetail($detail, true);

        $this->assertEquals('261021010001', $saved->nim);
        $this->assertEquals(1, $saved->searched_count);
        $this->assertNotNull($saved->detail_fetched_at);
        $this->assertDatabaseHas('simak_mahasiswa_cache', [
            'nim' => '261021010001',
            'nama' => 'SYARIFUL AHYAR TEST',
            'kelamin' => 'L',
            'status_mhsw' => 'Aktif',
        ]);
    }
}
