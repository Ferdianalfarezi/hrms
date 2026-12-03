<?php

namespace App\Modules\Hrms\Support;

use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\AbsensiMesin;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\ShiftRotasi;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resume karyawan tidak hadir per kategori (Sakit, Izin, Cuti, WFH, Alpa) untuk grafik batang di dashboard HRMS:
 * - Harian: hari ini per departemen, sama dengan Shift 1 Detail Absensi Harian (grup pagi + NS, hanya kode tidak hadir di tabel absensi).
 * - Bulanan: per bulan dalam satu tahun (hari kerja Senin - Jumat); tidak hadir = kode tidak hadir dari admin, atau tidak
 *   absen di mesin dan belum ada keterangan (Alpa). Hanya karyawan yang sudah masuk pada tanggal itu yang dihitung.
 */
class ResumeTidakHadir
{
    /** Jumlah batang (departemen) yang tampil sekaligus di grafik harian. */
    public const BATANG_HARIAN = 10;

    /** Jumlah batang yang tampil sekaligus di grafik bulanan. */
    public const BATANG_BULANAN = 6;

    /**
     * Grafik harian (hari ini per departemen) dan grafik bulanan untuk tahun $tahun, sampai hari ini.
     * Tahun yang tidak valid, sebelum data pertama, atau di masa depan diganti tahun ini.
     * $jenis membatasi grafik yang dihitung (mis. hanya 'bulanan' saat kartunya diperbarui lewat filter); yang tidak dihitung berisi [].
     *
     * @param  list<'harian'|'bulanan'>  $jenis
     * @return array{harian: list<array<string, mixed>>, bulanan: list<array<string, mixed>>, tanggal: string, tahun: int, pilihanTahun: list<int>}
     */
    public static function build(Closure $visible, ?string $tahun = null, array $jenis = ['harian', 'bulanan']): array
    {
        $today = Carbon::today();
        $tahunPertama = self::tahunPertama();

        $tahun = $tahun !== null && ctype_digit($tahun) && (int) $tahun >= $tahunPertama && (int) $tahun <= $today->year
            ? (int) $tahun
            : $today->year;

        $harian = in_array('harian', $jenis, true) ? self::perDepartemen($visible, $today) : collect();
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

        return [
            'harian' => $harian->all(),
            'bulanan' => $bulanan->all(),
            'tanggal' => $today->translatedFormat('l, d M Y'),
            'tahun' => $tahun,
            'pilihanTahun' => range($today->year, $tahunPertama),
        ];
    }

    /**
     * Satu batang per departemen untuk tanggal $tanggal (Shift 1: grup pagi + NS, kode tidak hadir dari tabel absensi saja), urut tidak hadir terbanyak di kiri (sama banyak: urut nama);
     * karyawan tanpa departemen dikumpulkan di batang "Lainnya" (paling akhir kalau sama banyak).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function perDepartemen(Closure $visible, Carbon $tanggal): Collection
    {
        // Sama seperti Shift 1 di Detail Absensi Harian: grup pagi tanggal itu (pengaturan laporan / rotasi) + NS. Grup yang
        // shift malam tidak ikut, walaupun kodenya bertanggal sama (masuk Shift 2 laporan besok).
        // Seperti Japan Resume: hanya kode tidak hadir di tabel absensi (data mesin absen / Alpa otomatis tidak ikut).
        $grupShift1 = array_values(array_filter([ShiftRotasi::grupPagiHariKerja($tanggal), 'NS']));
        $karyawans = $visible()->with('department:id,name')->get(['id', 'department_id', 'group']);
        $tidakHadir = Absensi::whereIn('karyawan_id', $karyawans->whereIn('group', $grupShift1)->pluck('id'))
            ->whereDate('tanggal', $tanggal->toDateString())
            ->whereIn('kode', Absensi::kodeTidakHadir())
            ->get(['karyawan_id', 'kode'])
            ->mapWithKeys(fn (Absensi $absensi) => [$absensi->karyawan_id => Absensi::kategori($absensi->kode)])
            ->all();

        return $karyawans
            ->groupBy(fn (Karyawan $karyawan) => $karyawan->department?->name ?? '')
            ->sortKeys()
            ->sortBy(fn (Collection $anggota, string $nama) => $nama === '' ? 1 : 0)
            ->map(function (Collection $anggota, string $nama) use ($tidakHadir, $tanggal, $grupShift1) {
                $label = $nama !== '' ? $nama : __('Lainnya');
                $perKategori = array_fill_keys(array_keys(HrmsDashboard::KATEGORI_TIDAK_HADIR), 0);
                foreach ($anggota as $karyawan) {
                    if (isset($tidakHadir[$karyawan->id])) {
                        $perKategori[$tidakHadir[$karyawan->id]]++;
                    }
                }

                return self::baris(
                    $nama,
                    $label,
                    '',
                    $label.' · '.$tanggal->translatedFormat('D, d M Y'),
                    $label,
                    false,
                    $anggota->whereIn('group', $grupShift1)->count(),
                    $perKategori,
                );
            })
            ->sortByDesc('tidakHadir')
            ->values();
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

        $tidakHadir = self::tidakHadir($karyawans->values(), $mulai, $sampai);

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
     * Kategori tidak hadir tiap karyawan per tanggal (kode tidak hadir dari admin, atau Alpa kalau tidak absen di mesin dan belum ada keterangan).
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @return array<int, array<string, string>> [karyawan_id][Y-m-d] => kategori
     */
    private static function tidakHadir(Collection $karyawans, Carbon $mulai, Carbon $sampai): array
    {
        $tidakHadir = [];
        Absensi::whereIn('karyawan_id', $karyawans->pluck('id'))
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

        return $tidakHadir;
    }

    /**
     * Satu batang grafik (satu departemen, satu hari, atau satu bulan).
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
