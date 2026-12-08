<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Peminjaman kendaraan (menu Kendaraan HRMS): diajukan Admin Departemen, di-approve Admin HRMS,
     * diberi mobil oleh Admin HRMS / Admin Driver, lalu di-scan Security saat keluar & kembali.
     */
    public function up(): void
    {
        Schema::create('peminjaman_kendaraans', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('peminjam_id')->constrained('karyawans')->restrictOnDelete();
            $table->string('no_telp', 30);
            // Tujuan dicari lewat OpenStreetMap; koordinat kosong kalau jarak diisi manual.
            $table->string('tujuan');
            $table->decimal('tujuan_lat', 10, 7)->nullable();
            $table->decimal('tujuan_lng', 10, 7)->nullable();
            $table->string('keperluan')->nullable();
            // Jarak pulang-pergi & estimasi BBM disimpan saat diajukan (tidak dihitung ulang).
            $table->decimal('jarak_km', 8, 1);
            $table->decimal('estimasi_bbm_liter', 8, 1);
            // rute = rute jalan OSRM, garis_lurus = cadangan saat OSRM tidak bisa dihubungi, manual = diisi pengaju.
            $table->string('sumber_jarak', 15);
            $table->dateTime('jam_keluar_rencana');
            $table->dateTime('jam_kembali_rencana');
            $table->dateTime('jam_keluar_aktual')->nullable();
            $table->dateTime('jam_kembali_aktual')->nullable();
            $table->string('status', 30)->index();
            // Mobil = milik karyawan jabatan Asst. Manager ke atas.
            $table->foreignId('kendaraan_karyawan_id')->nullable()->constrained('karyawans')->nullOnDelete();
            $table->string('no_polisi', 20)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('catatan_review')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('scan_keluar_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            // scan = ditutup Security lewat scan masuk, manual = ditutup Admin HRMS / Admin Driver.
            $table->string('close_via', 10)->nullable();
            $table->timestamps();
        });

        Schema::create('peminjaman_kendaraan_penumpang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('peminjaman_kendaraan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('karyawan_id')->constrained()->cascadeOnDelete();

            $table->unique(['peminjaman_kendaraan_id', 'karyawan_id'], 'peminjaman_penumpang_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peminjaman_kendaraan_penumpang');
        Schema::dropIfExists('peminjaman_kendaraans');
    }
};
