<?php

namespace App\Modules\Hrms\Support;

use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\Karyawan;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resume karyawan tidak hadir per kategori (Sakit, Izin, Cuti, WFH, Alpa) per hari kerja (Senin - Jumat) dan per bulan,
 * untuk grafik batang di dashboard HRMS. Tidak hadir = kode tidak hadir dari admin, atau tidak absen di mesin dan
 * belum ada keterangan (Alpa). Hanya karyawan yang sudah masuk pada tanggal itu yang dihitung.
 */
class ResumeTidakHadir
{
    /** Jumlah bulan yang dihitung, termasuk bulan ini. */
    public const JUMLAH_BULAN = 12;

    /**
     * @return array{harian: list<array<string, mixed>>, bulanan: list<array<string, mixed>>}
     */
    public static function build(Closure $visible, ?Carbon $sampai = null): array
    {
        $sampai = ($sampai ?? Carbon::today())->copy()->startOfDay();
        $mulai = $sampai->copy()->startOfMonth()->subMonthsNoOverflow(self::JUMLAH_BULAN - 1);
        $harian = self::perHari($visible, $mulai, $sampai);

        $bulanan = $harian->groupBy(fn (array $hari) => substr($hari['key'], 0, 7))
            ->map(function (Collection $hari, string $bulan) use ($sampai) {
                $tanggal = Carbon::parse($bulan.'-01');

                return self::baris(
                    $bulan,
                    $tanggal->translatedFormat('M'),
                    $tanggal->translatedFormat('Y'),
                    $tanggal->translatedFormat('F Y'),
                    $tanggal->isSameMonth($sampai),
                    $hari->sum('total'),
                    collect(array_keys(HrmsDashboard::KATEGORI_TIDAK_HADIR))
                        ->mapWithKeys(fn (string $kategori) => [$kategori => $hari->sum(fn (array $row) => $row['perKategori'][$kategori])])->all(),
                );
            })->values();

        return ['harian' => $harian->all(), 'bulanan' => $bulanan->all()];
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
                $day->isSameDay($sampai),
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
     * @return array{key: string, label: string, sub: string, title: string, current: bool, total: int, perKategori: array<string, int>, tidakHadir: int}
     */
    private static function baris(string $key, string $label, string $sub, string $title, bool $current, int $total, array $perKategori): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'sub' => $sub,
            'title' => $title,
            'current' => $current,
            'total' => $total,
            'perKategori' => $perKategori,
            'tidakHadir' => array_sum($perKategori),
        ];
    }
}
