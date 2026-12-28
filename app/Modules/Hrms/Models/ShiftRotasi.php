<?php

namespace App\Modules\Hrms\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable(['tanggal_mulai', 'grup_pagi', 'created_by'])]
class ShiftRotasi extends Model
{
    /** Grup yang bergantian pagi/malam. Grup NS selalu non-shift 07.00 - 16.00. */
    public const GRUP = ['A', 'B'];

    /** Lama satu putaran sebelum grup A dan B bertukar shift. */
    public const PERIODE_HARI = 7;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
        ];
    }

    /**
     * Grup yang masuk shift pagi pada tanggal tersebut, null kalau belum ada titik acuan sebelum tanggal itu.
     *
     * @param  Collection<int, self>|null  $rotasis  daftar acuan yang sudah dimuat (urut tanggal_mulai), supaya tidak query per hari
     */
    public static function grupPagi(Carbon $tanggal, $rotasis = null): ?string
    {
        $rotasis ??= static::orderBy('tanggal_mulai')->get();
        $acuan = $rotasis->filter(fn (self $rotasi) => $rotasi->tanggal_mulai->lte($tanggal))->last();

        if (! $acuan) {
            return null;
        }

        $putaran = intdiv((int) $acuan->tanggal_mulai->diffInDays($tanggal), self::PERIODE_HARI);

        return $putaran % 2 === 0 ? $acuan->grup_pagi : static::lawan($acuan->grup_pagi);
    }

    /**
     * Grup yang masuk shift malam pada tanggal tersebut. Pergantian shift dimulai Jumat malam,
     * jadi malam Jumat (dan Minggu malam kalau masuk) sudah diisi grup yang shift malam pada minggu berikutnya.
     *
     * @param  Collection<int, self>|null  $rotasis  daftar acuan yang sudah dimuat (urut tanggal_mulai), supaya tidak query per hari
     */
    public static function grupMalam(Carbon $tanggal, $rotasis = null): ?string
    {
        $rotasis ??= static::orderBy('tanggal_mulai')->get();
        $grupPagi = static::grupPagi($tanggal, $rotasis);

        if ($grupPagi === null) {
            return null;
        }

        $akhirPekan = $tanggal->isFriday() || $tanggal->isWeekend();

        return static::lawan($akhirPekan ? static::grupPagi($tanggal->copy()->next(Carbon::MONDAY), $rotasis) : $grupPagi);
    }

    /**
     * Pengaturan grup shift per tanggal laporan dari halaman Laporan Detail: [Y-m-d] => LaporanShiftGrup.
     *
     * @return Collection<string, LaporanShiftGrup>
     */
    public static function pengaturanLaporan(): Collection
    {
        return LaporanShiftGrup::all()->keyBy(fn (LaporanShiftGrup $grup) => $grup->tanggal->toDateString());
    }

    /**
     * Grup shift pagi untuk hari kerja ini, sama seperti Laporan Detail: pengaturan tanggal laporan itu kalau ada, selain itu rotasi.
     *
     * @param  Collection<int, self>|null  $rotasis
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari pengaturanLaporan()
     */
    public static function grupPagiHariKerja(Carbon $hariKerja, $rotasis = null, ?Collection $pengaturan = null): ?string
    {
        $pengaturan ??= static::pengaturanLaporan();

        return $pengaturan->get($hariKerja->toDateString())?->grup_pagi ?? static::grupPagi($hariKerja, $rotasis);
    }

    /**
     * Grup shift malam yang dilaporkan di hari kerja ini (malam sebelumnya, Senin: Jumat malam), sama seperti Laporan Detail:
     * pengaturan tanggal laporan itu kalau ada, selain itu rotasi.
     *
     * @param  Collection<int, self>|null  $rotasis
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari pengaturanLaporan()
     */
    public static function grupMalamHariKerja(Carbon $hariKerja, $rotasis = null, ?Collection $pengaturan = null): ?string
    {
        $pengaturan ??= static::pengaturanLaporan();

        return $pengaturan->get($hariKerja->toDateString())?->grup_malam
            ?? static::grupMalam(static::tanggalShiftMalam($hariKerja, $pengaturan), $rotasis);
    }

    /**
     * Tanggal shift malam yang masuk ke hari kerja ini: sehari sebelumnya. Senin mengambil Jumat malam,
     * kecuali di Laporan Detail Senin itu dipilih Minggu malam (LaporanShiftGrup::malam_minggu).
     *
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari pengaturanLaporan(); dimuat sendiri kalau null (hanya untuk Senin)
     */
    public static function tanggalShiftMalam(Carbon $hariKerja, ?Collection $pengaturan = null): Carbon
    {
        if (! $hariKerja->isMonday()) {
            return $hariKerja->copy()->subDay();
        }

        $pengaturan ??= static::pengaturanLaporan();

        return $hariKerja->copy()->subDays($pengaturan->get($hariKerja->toDateString())?->malam_minggu ? 1 : 3);
    }

    /**
     * Hari kerja yang memuat shift malam tanggal ini: besoknya, kecuali Jumat - Minggu masuk ke Senin berikutnya.
     * Shift malam ini belum tentu dipakai laporan, lihat malamDilaporkan().
     */
    public static function hariKerjaShiftMalam(Carbon $tanggalMalam): Carbon
    {
        return $tanggalMalam->isFriday() || $tanggalMalam->isWeekend()
            ? $tanggalMalam->copy()->next(Carbon::MONDAY)
            : $tanggalMalam->copy()->addDay();
    }

    /**
     * Shift malam tanggal ini dilaporkan di hari kerja berikutnya: Senin - Kamis selalu; Jumat kalau Senin berikutnya
     * tetap memakai Jumat malam; Minggu kalau Senin berikutnya dipilih Minggu malam; Sabtu tidak pernah.
     *
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari pengaturanLaporan()
     */
    public static function malamDilaporkan(Carbon $tanggalMalam, ?Collection $pengaturan = null): bool
    {
        return static::tanggalShiftMalam(static::hariKerjaShiftMalam($tanggalMalam), $pengaturan)->isSameDay($tanggalMalam);
    }

    /**
     * Absensi karyawan grup ini boleh diisi di tanggal ini: Senin - Jumat selalu; Sabtu / Minggu hanya grup shift malam
     * di Minggu malam yang dipakai laporan Senin (dipilih di Laporan Detail).
     */
    public static function bisaDiisi(Carbon $tanggal, ?string $grup): bool
    {
        if (! $tanggal->isWeekend()) {
            return true;
        }

        $pengaturan = static::pengaturanLaporan();

        return $grup !== null
            && static::malamDilaporkan($tanggal, $pengaturan)
            && $grup === static::grupMalamHariKerja(static::hariKerjaShiftMalam($tanggal), null, $pengaturan);
    }

    public static function lawan(string $grup): string
    {
        return $grup === 'A' ? 'B' : 'A';
    }
}
