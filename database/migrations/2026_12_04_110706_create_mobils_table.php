<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master mobil (plat, merek, pemilik) dengan QR statis yang ditempel di mobil.
     * Security scan QR mobil di gerbang; peminjaman sekarang menunjuk ke mobil, bukan ke pemiliknya langsung.
     */
    public function up(): void
    {
        Schema::create('mobils', function (Blueprint $table) {
            $table->id();
            // Isi QR yang ditempel di mobil.
            $table->string('kode', 30)->unique();
            $table->string('no_polisi', 20)->unique();
            $table->string('merek', 100);
            // Pemilik = karyawan jabatan Asst. Manager ke atas.
            $table->foreignId('pemilik_id')->constrained('karyawans')->restrictOnDelete();
            $table->string('keterangan')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('peminjaman_kendaraans', function (Blueprint $table) {
            $table->foreignId('mobil_id')->nullable()->after('status')->constrained('mobils')->nullOnDelete();
        });

        Schema::table('peminjaman_kendaraans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kendaraan_karyawan_id');
            $table->dropColumn('no_polisi');
        });
    }

    public function down(): void
    {
        Schema::table('peminjaman_kendaraans', function (Blueprint $table) {
            $table->foreignId('kendaraan_karyawan_id')->nullable()->after('status')->constrained('karyawans')->nullOnDelete();
            $table->string('no_polisi', 20)->nullable()->after('kendaraan_karyawan_id');
        });

        Schema::table('peminjaman_kendaraans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mobil_id');
        });

        Schema::dropIfExists('mobils');
    }
};
