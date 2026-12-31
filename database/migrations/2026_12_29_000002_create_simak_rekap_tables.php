<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simak_rekap_mahasiswa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tahun_akademik_id')->constrained('dim_tahun_akademik')->cascadeOnDelete();
            $table->foreignId('program_studi_id')->constrained('dim_program_studi')->cascadeOnDelete();
            $table->unsignedInteger('jumlah_mahasiswa')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['tahun_akademik_id', 'program_studi_id'], 'simak_rekap_mhs_tahun_prodi_unique');
        });

        Schema::create('simak_rekap_kampus', function (Blueprint $table) {
            $table->id();
            $table->string('tahun_kode', 20)->unique(); // 'global' atau kode tahun seperti '20261', '20251'
            $table->unsignedInteger('total_mahasiswa')->default(0);
            $table->unsignedInteger('total_dosen')->default(0);
            $table->unsignedInteger('total_ruangan')->default(0);
            $table->unsignedInteger('total_kelas')->default(0);
            $table->unsignedInteger('total_jadwal')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simak_rekap_kampus');
        Schema::dropIfExists('simak_rekap_mahasiswa');
    }
};
