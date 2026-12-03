<?php

namespace App\Modules\Hrms\Support;

use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\LaporanShiftGrup;
use App\Modules\Hrms\Models\ShiftRotasi;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Kehadiran hari ini per shift di dashboard HRMS (dipakai kartu Absensi hari ini), untuk karyawan yang boleh dilihat user:
 * tidak hadir = kode tidak hadir dari admin, atau tidak absen di mesin dan belum ada keterangan.
 */
class ProduktivitasHariIni
{
    /** @var Collection<int, Karyawan> */
    private Collection $karyawans;

    /** @var array<int, string> karyawan_id => kategori Absensi::KATEGORI (belum ada keterangan dihitung Alpa) */
    private array $tidakHadir = [];

    private function __construct(Closure $visible, private Carbon $today)
    {
        $this->karyawans = $visible()->get(['id', 'nik', 'group'])->keyBy('id');
        $this->tidakHadir = self::tidakHadirPada($today, $this->karyawans);
    }

    /**
     * Karyawan yang tidak hadir pada tanggal itu saja: kode tidak hadir dari admin, atau tidak absen di mesin dan belum ada keterangan (Alpa).
     * Dipakai juga chip Laporan Absensi Harian dan grafik Resume Harian per departemen supaya angkanya sama.
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @return array<int, string> karyawan_id => kategori
     */
    public static function tidakHadirPada(Carbon $tanggal, Collection $karyawans): array
    {
        $absensis = Absensi::whereIn('karyawan_id', $karyawans->keys())
            ->whereDate('tanggal', $tanggal->toDateString())
            ->get(['karyawan_id', 'kode']);

        $tidakHadir = [];
        foreach ($absensis as $absensi) {
            if (in_array($absensi->kode, Absensi::kodeTidakHadir(), true)) {
                $tidakHadir[$absensi->karyawan_id] = Absensi::kategori($absensi->kode);
            }
        }
        foreach (array_keys(KomparasiAbsensi::selBelumAdaKeterangan($karyawans->values(), $tanggal, $tanggal)) as $karyawanId) {
            $tidakHadir[$karyawanId] ??= 'Alpa';
        }

        return $tidakHadir;
    }

    /**
     * Ringkasan hadir / tidak hadir pada tanggal itu saja (seperti Japan Resume): semua karyawan, tanpa shift malam tanggal sebelumnya.
     *
     * @return array{total: int, tidakHadir: int}
     */
    public static function ringkasanTanggal(Closure $visible, Carbon $tanggal): array
    {
        $hari = new self($visible, $tanggal);

        return ['total' => $hari->karyawans->count(), 'tidakHadir' => count($hari->tidakHadir)];
    }

    /**
     * Rekap satu hari kerja (gabungan Shift 1 + Shift 2) lengkap dengan rincian kategori tidak hadir.
     *
     * @return array{total: int, hadir: int, perKategori: array<string, int>}
     */
    public static function rekapHariKerja(Closure $visible, Carbon $tanggal): array
    {
        return self::jumlahkanShift((new self($visible, $tanggal))->perShift());
    }

    /**
     * Gabungan beberapa rekap shift jadi satu angka hari kerja.
     *
     * @param  list<array{total: int, hadir: int, perKategori: array<string, int>}>  $perShift
     * @return array{total: int, hadir: int, perKategori: array<string, int>}
     */
    public static function jumlahkanShift(array $perShift): array
    {
        $perKategori = [];
        foreach ($perShift as $shift) {
            foreach ($shift['perKategori'] as $kategori => $jumlah) {
                $perKategori[$kategori] = ($perKategori[$kategori] ?? 0) + $jumlah;
            }
        }

        return [
            'total' => array_sum(array_column($perShift, 'total')),
            'hadir' => array_sum(array_column($perShift, 'hadir')),
            'perKategori' => $perKategori,
        ];
    }

    /**
     * Grup & tanggal yang dihitung untuk satu hari kerja: grup pagi (+ NS) di tanggal itu, grup malam di tanggal shift malamnya.
     * Grupnya sama seperti Laporan Detail: pengaturan grup tanggal laporan itu kalau ada, selain itu jadwal rotasi.
     * pagi & malam null = rotasi belum diatur (semua karyawan dihitung di tanggal itu).
     *
     * @param  Collection<int, ShiftRotasi>|null  $rotasis  jadwal rotasi yang sudah dimuat, supaya tidak query per hari
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari ShiftRotasi::pengaturanLaporan()
     * @return array{tanggal: string, pagi: ?string, malam: ?string, tanggalMalam: string}
     */
    public static function jadwalHariKerja(Carbon $tanggal, ?Collection $rotasis = null, ?Collection $pengaturan = null): array
    {
        $rotasis ??= ShiftRotasi::orderBy('tanggal_mulai')->get();
        $pengaturan ??= ShiftRotasi::pengaturanLaporan();

        return [
            'tanggal' => $tanggal->toDateString(),
            'pagi' => ShiftRotasi::grupPagiHariKerja($tanggal, $rotasis, $pengaturan),
            'malam' => ShiftRotasi::grupMalamHariKerja($tanggal, $rotasis, $pengaturan),
            'tanggalMalam' => ShiftRotasi::tanggalShiftMalam($tanggal)->toDateString(),
        ];
    }

    /**
     * @return array{perShift: list<array<string, mixed>>}
     */
    public static function build(Closure $visible): array
    {
        return ['perShift' => (new self($visible, Carbon::today()))->perShift()];
    }

    /**
     * Seperti Laporan Detail: Shift 1 = grup shift pagi + NS hari ini, Shift 2 = grup shift malam kemarin
     * (mis. hari ini 20 Nov: Shift 1 pagi 20 Nov, Shift 2 malam 19 Nov). Tanpa rotasi: per grup apa adanya.
     */
    private function perShift(): array
    {
        $jadwal = self::jadwalHariKerja($this->today);
        $grupPagi = $jadwal['pagi'];
        $kemarin = Carbon::parse($jadwal['tanggalMalam']);
        $grupMalamKemarin = $jadwal['malam'];

        if ($grupPagi === null && $grupMalamKemarin === null) {
            $grups = $this->karyawans->pluck('group')->map(fn (?string $grup) => $grup ?: '-')->unique()->sort()->values();

            return $grups->map(fn (string $grup) => $this->rekap($grup, $grup === '-' ? __('Tanpa grup') : __('Grup :grup', ['grup' => $grup]), null,
                $this->karyawans->filter(fn (Karyawan $karyawan) => ($karyawan->group ?: '-') === $grup)))
                ->filter(fn (array $row) => $row['total'] > 0)->values()->all();
        }

        $isMalam = fn (Karyawan $karyawan) => $grupMalamKemarin !== null && $karyawan->group === $grupMalamKemarin;
        // Shift 1: grup pagi hari ini dan NS. Karyawan tanpa grup tidak dihitung di shift mana pun.
        $isPagi = fn (Karyawan $karyawan) => $karyawan->group === 'NS' || ($grupPagi !== null && $karyawan->group === $grupPagi);
        $pagi = $this->karyawans->filter($isPagi);
        $malam = $this->karyawans->filter($isMalam);

        // Grup yang sama bisa malam kemarin dan pagi hari ini (hari pergantian rotasi), jadi tiap shift punya anggota sendiri.
        return [
            $this->rekap('pagi', __('Shift 1 · Pagi').' · '.$this->today->translatedFormat('d M'),
                __('Grup :grup + NS · 07.00 - 16.00', ['grup' => $grupPagi ?? '-']), $pagi),
            $this->rekap('malam', __('Shift 2 · Malam').' · '.$kemarin->translatedFormat('d M'),
                __('Grup :grup · 20.05 - 05.00', ['grup' => $grupMalamKemarin ?? '-']), $malam, self::tidakHadirPada($kemarin, $malam)),
        ];
    }

    /**
     * Kehadiran satu kelompok karyawan.
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @param  ?array<int, string>  $tidakHadir  karyawan_id => kategori; default absensi hari ini
     * @return array{kunci: string, label: string, sub: ?string, total: int, hadir: int, tidakHadir: int, perKategori: array<string, int>, persen: ?string, diAtasTarget: bool}
     */
    private function rekap(string $kunci, string $label, ?string $sub, Collection $karyawans, ?array $tidakHadir = null): array
    {
        $tidakHadir ??= $this->tidakHadir;
        $total = $karyawans->count();
        $perKategori = $karyawans->map(fn (Karyawan $karyawan) => $tidakHadir[$karyawan->id] ?? null)->filter()->countBy()->all();
        $jumlahTidakHadir = array_sum($perKategori);

        return [
            'kunci' => $kunci,
            'label' => $label,
            'sub' => $sub,
            'total' => $total,
            'hadir' => $total - $jumlahTidakHadir,
            'tidakHadir' => $jumlahTidakHadir,
            'perKategori' => $perKategori,
            'persen' => $total > 0 ? HrmsDashboard::persenHadir($total - $jumlahTidakHadir, $total) : null,
            'diAtasTarget' => $total > 0 && $jumlahTidakHadir / $total * 100 > LaporanAbsensiShift::TARGET_PERSEN,
        ];
    }
}
