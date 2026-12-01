<?php

namespace App\Modules\Hrms\Support;

use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\AbsensiMesin;
use App\Modules\Hrms\Models\Karyawan;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resume karyawan tidak hadir per kategori (Sakit, Izin, Cuti, WFH, Alpa) per hari kerja (Senin - Jumat) dalam satu bulan dan per bulan dalam satu tahun,
 * untuk grafik batang di dashboard HRMS. Tidak hadir = kode tidak hadir dari admin, atau tidak absen di mesin dan
 * belum ada keterangan (Alpa). Hanya karyawan yang sudah masuk pada tanggal itu yang dihitung.
 */
class ResumeTidakHadir
{
    /** Jumlah batang yang tampil sekaligus di grafik harian. */
    public const BATANG_HARIAN = 10;

    /** Jumlah batang yang tampil sekaligus di grafik bulanan. */
    public const BATANG_BULANAN = 6;

    /**
     * Grafik harian untuk bulan $bulan (Y-m) dan grafik bulanan untuk tahun $tahun, sampai hari ini.
     * Nilai yang tidak valid, sebelum data pertama, atau di masa depan diganti bulan / tahun ini.
     * $jenis membatasi grafik yang dihitung (mis. hanya 'harian' saat kartunya diperbarui lewat filter); yang tidak dihitung berisi [].
     *
     * @param  list<'harian'|'bulanan'>  $jenis
     * @return array{harian: list<array<string, mixed>>, bulanan: list<array<string, mixed>>, bulan: string, tahun: int,
     *     pilihanBulan: array<int, array<string, string>>, pilihanTahun: list<int>}
     */
    public static function build(Closure $visible, ?string $bulan = null, ?string $tahun = null, array $jenis = ['harian', 'bulanan']): array
    {
        $today = Carbon::today();
        $tahunPertama = self::tahunPertama();

        $awalBulan = $bulan !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) === 1
            ? Carbon::createFromFormat('!Y-m', $bulan)
            : null;
        if ($awalBulan === null || $awalBulan->year < $tahunPertama || $awalBulan->gt($today)) {
            $awalBulan = $today->copy()->startOfMonth();
        }
        $tahun = $tahun !== null && ctype_digit($tahun) && (int) $tahun >= $tahunPertama && (int) $tahun <= $today->year
            ? (int) $tahun
            : $today->year;

        $harian = in_array('harian', $jenis, true) ? self::harian($visible, $awalBulan, $today) : collect();
        $awalTahun = Carbon::create($tahun);
        $bulanan = ! in_array('bulanan', $jenis, true) ? collect() : self::perHari($visible, $awalTahun, min($awalTahun->copy()->endOfYear()->startOfDay(), $today))
            ->groupBy(fn (array $hari) => substr($hari['key'], 0, 7))
            ->map(function (Collection $hari, string $bulan) use ($today) {
                $tanggal = Carbon::parse($bulan.'-01');

                return self::baris(
                    $bulan,
                    $tanggal->translatedFormat('M'),
                    $tanggal->translatedFormat('Y'),
                    $tanggal->translatedFormat('F Y'),
                    $tanggal->translatedFormat('M Y'),
                    $tanggal->isSameMonth($today),
                    $hari->sum('total'),
                    collect(array_keys(HrmsDashboard::KATEGORI_TIDAK_HADIR))
                        ->mapWithKeys(fn (string $kategori) => [$kategori => $hari->sum(fn (array $row) => $row['perKategori'][$kategori])])->all(),
                );
            })->values();

        $pilihanTahun = range($today->year, $tahunPertama);
        $pilihanBulan = [];
        foreach ($pilihanTahun as $tahunPilihan) {
            for ($nomor = $tahunPilihan === $today->year ? $today->month : 12; $nomor >= 1; $nomor--) {
                $tanggal = Carbon::create($tahunPilihan, $nomor);
                $pilihanBulan[$tahunPilihan][$tanggal->format('Y-m')] = $tanggal->translatedFormat('F Y');
            }
        }

        return [
            'harian' => $harian->all(),
            'bulanan' => $bulanan->all(),
            'bulan' => $awalBulan->format('Y-m'),
            'tahun' => $tahun,
            'pilihanBulan' => $pilihanBulan,
            'pilihanTahun' => $pilihanTahun,
        ];
    }

    /**
     * Hari kerja bulan $awalBulan sampai hari ini. Kalau kurang dari BATANG_HARIAN (mis. awal bulan), ditambah hari kerja
     * terakhir bulan sebelumnya ('luarBulan' => true, tampil samar) supaya grafiknya tetap penuh.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function harian(Closure $visible, Carbon $awalBulan, Carbon $today): Collection
    {
        $sampai = min($awalBulan->copy()->endOfMonth()->startOfDay(), $today);
        $mulai = $awalBulan->copy();
        $jumlah = 0;
        for ($day = $awalBulan->copy(); $day->lte($sampai); $day->addDay()) {
            $jumlah += $day->isWeekday() ? 1 : 0;
        }
        for (; $jumlah < self::BATANG_HARIAN; $jumlah++) {
            $mulai->subWeekday();
        }

        $awal = $awalBulan->toDateString();

        return self::perHari($visible, $mulai, $sampai)
            ->map(fn (array $hari) => [...$hari, 'luarBulan' => $hari['key'] < $awal]);
    }

    /**
     * Tahun data absensi paling awal (kode dari admin atau data mesin absen); tanpa data = tahun ini.
     */
    private static function tahunPertama(): int
    {
        $pertama = collect([Absensi::min('tanggal'), AbsensiMesin::min('tanggal')])->filter()->min();

        return $pertama !== null ? min(Carbon::parse($pertama)->year, Carbon::today()->year) : Carbon::today()->year;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function perHari(Closure $visible, Carbon $mulai, Carbon $sampai): Collection
    {
        $karyawans = $visible()->get(['id', 'nik', 'group', 'tanggal_masuk'])->keyBy('id');
        // karyawan_id => tanggal masuk (Y-m-d, '' = tidak diisi), supaya perbandingan per hari cukup string.
        $masuk = $karyawans->map(fn (Karyawan $karyawan) => $karyawan->tanggal_masuk?->toDateString() ?? '')->all();

        // [karyawan_id][Y-m-d] => kategori tidak hadir
        $tidakHadir = [];
        Absensi::whereIn('karyawan_id', $karyawans->keys())
            ->where('tanggal', '>=', $mulai->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDay()->toDateString())
            ->whereIn('kode', Absensi::kodeTidakHadir())
            ->get(['karyawan_id', 'tanggal', 'kode'])
            ->each(function (Absensi $absensi) use (&$tidakHadir) {
                $tidakHadir[$absensi->karyawan_id][$absensi->tanggal->toDateString()] = Absensi::kategori($absensi->kode);
            });
        foreach (KomparasiAbsensi::selBelumAdaKeterangan($karyawans->values(), $mulai, $sampai) as $karyawanId => $tanggals) {
            foreach (array_keys($tanggals) as $tanggal) {
                $tidakHadir[$karyawanId][$tanggal] ??= 'Alpa';
            }
        }

        // [Y-m-d][kategori] => jumlah karyawan
        $jumlah = [];
        foreach ($tidakHadir as $karyawanId => $tanggals) {
            foreach ($tanggals as $tanggal => $kategori) {
                if ($masuk[$karyawanId] <= $tanggal) {
                    $jumlah[$tanggal][$kategori] = ($jumlah[$tanggal][$kategori] ?? 0) + 1;
                }
            }
        }

        $hari = collect();
        for ($day = $mulai->copy(); $day->lte($sampai); $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            $tanggal = $day->toDateString();

            $hari->push(self::baris(
                $tanggal,
                $day->translatedFormat('d'),
                $day->translatedFormat('D'),
                $day->translatedFormat('D, d M Y'),
                $day->translatedFormat('d M'),
                $day->isToday(),
                count(array_filter($masuk, fn (string $tanggalMasuk) => $tanggalMasuk <= $tanggal)),
                collect(array_keys(HrmsDashboard::KATEGORI_TIDAK_HADIR))
                    ->mapWithKeys(fn (string $kategori) => [$kategori => (int) ($jumlah[$tanggal][$kategori] ?? 0)])->all(),
            ));
        }

        return $hari;
    }

    /**
     * Satu batang grafik (satu hari atau satu bulan).
     *
     * @param  int  $total  jumlah karyawan (per bulan: hari-orang)
     * @param  array<string, int>  $perKategori  kategori KATEGORI_TIDAK_HADIR => jumlah
     * @return array{key: string, label: string, sub: string, title: string, pendek: string, current: bool, total: int, perKategori: array<string, int>, tidakHadir: int}
     */
    private static function baris(string $key, string $label, string $sub, string $title, string $pendek, bool $current, int $total, array $perKategori): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'sub' => $sub,
            'title' => $title,
            'pendek' => $pendek,
            'current' => $current,
            'total' => $total,
            'perKategori' => $perKategori,
            'tidakHadir' => array_sum($perKategori),
        ];
    }
}
