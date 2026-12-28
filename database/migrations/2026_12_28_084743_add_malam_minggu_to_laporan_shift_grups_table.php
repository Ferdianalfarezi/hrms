<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Laporan hari Senin: Shift 2 diambil dari Minggu malam (bukan Jumat malam). Grup boleh kosong = ikut rotasi.
        Schema::table('laporan_shift_grups', function (Blueprint $table) {
            $table->boolean('malam_minggu')->default(false)->after('grup_pagi');
            $table->string('grup_malam', 5)->nullable()->change();
            $table->string('grup_pagi', 5)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('laporan_shift_grups')->whereNull('grup_malam')->orWhereNull('grup_pagi')->delete();

        Schema::table('laporan_shift_grups', function (Blueprint $table) {
            $table->dropColumn('malam_minggu');
            $table->string('grup_malam', 5)->nullable(false)->change();
            $table->string('grup_pagi', 5)->nullable(false)->change();
        });
    }
};
