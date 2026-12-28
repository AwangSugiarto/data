<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simak_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 40)->index(); // master, mahasiswa, pembayaran, kirim_maba, all
            $table->string('trigger', 20)->default('manual')->index(); // manual, scheduler
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('running')->index(); // running, success, partial, failed
            $table->string('filter_tahun', 20)->nullable();
            $table->string('filter_prodi', 50)->nullable();
            $table->unsignedInteger('total_diproses')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->text('ringkasan')->nullable();
            $table->json('detail_errors')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::table('mahasiswas', function (Blueprint $table) {
            if (! Schema::hasColumn('mahasiswas', 'simak_synced_at')) {
                $table->timestamp('simak_synced_at')->nullable()->after('tanggal_lulus');
            }
            if (! Schema::hasColumn('mahasiswas', 'simak_pushed_at')) {
                $table->timestamp('simak_pushed_at')->nullable()->after('simak_synced_at');
            }
            if (! Schema::hasColumn('mahasiswas', 'simak_last_error')) {
                $table->text('simak_last_error')->nullable()->after('simak_pushed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            $cols = array_filter(
                ['simak_synced_at', 'simak_pushed_at', 'simak_last_error'],
                fn (string $c) => Schema::hasColumn('mahasiswas', $c)
            );
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('simak_sync_logs');
    }
};
