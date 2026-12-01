<?php

namespace App\Modules\Hrms\Support;

use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\Karyawan;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resume man-hour & keterlambatan per hari kerja (Senin - Jumat) dan per bulan untuk grafik batang di dashboard HRMS.
 * Rumusnya sama dengan man-hour hari ini: jam tersedia (karyawan yang sudah masuk x JAM_KERJA) dikurangi jam hilang karena
 * tidak hadir (kode tidak hadir dari admin, atau tidak absen di mesin dan belum ada keterangan; WFH tetap bekerja),
 * datang terlambat, dan pulang cepat.
 */
class ResumeProduktivitas
{
    /** Jam kerja normal per karyawan per hari (07.00 - 16.00 dikurangi 1 jam istirahat). */
    public const JAM_KERJA = 8;

    /** Kode keterlambatan; karyawannya tetap dihitung hadir. */
    public const KODE_TELAT = ['DT<', 'DT>', 'PC<', 'PC>'];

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
                    $hari->sum('tersedia'),
                    $hari->sum('jamTidakHadir'),
                    $hari->sum('menitTerlambat'),
                    $hari->sum('menitPulangCepat'),
                    collect(self::KODE_TELAT)->mapWithKeys(fn (string $kode) => [$kode => $hari->sum(fn (array $row) => $row['telat'][$kode])])->all(),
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

        // [karyawan_id][Y-m-d] => kategori tidak hadir; tidak absen di mesin dan belum ada keterangan = Alpa.
        $tidakHadir = [];
        // [Y-m-d] => absensi dengan kode keterlambatan
        $telat = [];
        Absensi::whereIn('karyawan_id', $karyawans->keys())
            ->where('tanggal', '>=', $mulai->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDay()->toDateString())
            ->whereIn('kode', [...Absensi::kodeTidakHadir(), ...self::KODE_TELAT])
            ->get(['karyawan_id', 'tanggal', 'kode', 'menit_terlambat'])
            ->each(function (Absensi $absensi) use (&$tidakHadir, &$telat) {
                $tanggal = $absensi->tanggal->toDateString();

                if (in_array($absensi->kode, self::KODE_TELAT, true)) {
                    $telat[$tanggal][] = $absensi;
                } else {
                    $tidakHadir[$absensi->karyawan_id][$tanggal] = Absensi::kategori($absensi->kode);
                }
            });
        foreach (KomparasiAbsensi::selBelumAdaKeterangan($karyawans->values(), $mulai, $sampai) as $karyawanId => $tanggals) {
            foreach (array_keys($tanggals) as $tanggal) {
                $tidakHadir[$karyawanId][$tanggal] ??= 'Alpa';
            }
        }

        // [Y-m-d] => jumlah karyawan tidak hadir (selain WFH)
        $jumlahTidakHadir = [];
        foreach ($tidakHadir as $karyawanId => $tanggals) {
            foreach ($tanggals as $tanggal => $kategori) {
                if ($kategori !== 'WFH' && $masuk[$karyawanId] <= $tanggal) {
                    $jumlahTidakHadir[$tanggal] = ($jumlahTidakHadir[$tanggal] ?? 0) + 1;
                }
            }
        }

        $menit = fn (array $absensis, Closure $filter) => (int) collect($absensis)
            ->filter(fn (Absensi $absensi) => $filter($absensi->kode))
            ->sum(fn (Absensi $absensi) => Absensi::menitUntuk($absensi->kode, $absensi->menit_terlambat) ?? 0);

        $hari = collect();
        for ($day = $mulai->copy(); $day->lte($sampai); $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            $tanggal = $day->toDateString();
            $absensiTelat = $telat[$tanggal] ?? [];
            $perKode = collect($absensiTelat)->countBy('kode');

            $hari->push(self::baris(
                $tanggal,
                $day->translatedFormat('d'),
                $day->translatedFormat('D'),
                $day->translatedFormat('D, d M Y'),
                $day->isSameDay($sampai),
                count(array_filter($masuk, fn (string $tanggalMasuk) => $tanggalMasuk <= $tanggal)) * self::JAM_KERJA,
                ($jumlahTidakHadir[$tanggal] ?? 0) * self::JAM_KERJA,
                $menit($absensiTelat, Absensi::isTerlambat(...)),
                $menit($absensiTelat, Absensi::isPulangCepat(...)),
                collect(self::KODE_TELAT)->mapWithKeys(fn (string $kode) => [$kode => (int) ($perKode[$kode] ?? 0)])->all(),
            ));
        }

        return $hari;
    }

    /**
     * Satu batang grafik (satu hari atau satu bulan).
     *
     * @param  array<string, int>  $telat  kode KODE_TELAT => jumlah
     * @return array{key: string, label: string, sub: string, title: string, current: bool, tersedia: int, efektif: float, persen: ?float,
     *     jamTidakHadir: int, menitTerlambat: int, menitPulangCepat: int, hilang: list<array{label: string, tone: string, jam: float}>,
     *     telat: array<string, int>, orangTelat: int}
     */
    private static function baris(string $key, string $label, string $sub, string $title, bool $current, int $tersedia,
        int $jamTidakHadir, int $menitTerlambat, int $menitPulangCepat, array $telat): array
    {
        $efektif = max($tersedia - $jamTidakHadir - $menitTerlambat / 60 - $menitPulangCepat / 60, 0);

        return [
            'key' => $key,
            'label' => $label,
            'sub' => $sub,
            'title' => $title,
            'current' => $current,
            'tersedia' => $tersedia,
            'efektif' => $efektif,
            'persen' => $tersedia > 0 ? floor($efektif / $tersedia * 1000) / 10 : null,
            'jamTidakHadir' => $jamTidakHadir,
            'menitTerlambat' => $menitTerlambat,
            'menitPulangCepat' => $menitPulangCepat,
            'hilang' => [
                ['label' => 'Tidak hadir', 'tone' => 'danger', 'jam' => (float) $jamTidakHadir],
                ['label' => 'Terlambat', 'tone' => 'warning', 'jam' => $menitTerlambat / 60],
                ['label' => 'Pulang cepat', 'tone' => 'primary-soft', 'jam' => $menitPulangCepat / 60],
            ],
            'telat' => $telat,
            'orangTelat' => array_sum($telat),
        ];
    }
}
