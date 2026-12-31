<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simak_mahasiswa_cache', function (Blueprint $table) {
            $table->id();
            $table->string('nim', 50)->unique();
            $table->string('nama')->index();
            $table->string('tahun_id', 15)->nullable()->index();
            $table->string('prodi_kode', 30)->nullable();
            $table->string('prodi_nama', 150)->nullable();
            $table->string('fakultas_nama', 150)->nullable();
            $table->string('program_id', 30)->nullable();
            $table->string('status_mhsw_id', 15)->nullable();
            $table->string('status_mhsw', 60)->nullable();
            $table->string('kelamin', 15)->nullable();
            $table->string('penasehat_akademik', 120)->nullable();
            $table->json('detail_payload')->nullable();
            $table->timestamp('detail_fetched_at')->nullable()->index();
            $table->unsignedInteger('searched_count')->default(0);
            $table->timestamp('last_searched_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simak_mahasiswa_cache');
    }
};
