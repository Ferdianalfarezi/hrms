<?php

namespace App\Modules\Hrms\Support;

use App\Models\Application;
use App\Models\User;
use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\AbsensiMesin;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\LaporanShiftGrup;
use App\Modules\Hrms\Models\ShiftRotasi;
use App\Modules\Hrms\Notifications\AbsensiBelumAdaKeterangan;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Karyawan yang tidak absen di mesin tapi belum diberi keterangan oleh Admin Departemen.
 *
 * Hari kerja tanggal X = shift malam tanggal X-1 (Senin: hari Jumat) + shift pagi tanggal X (sama seperti laporan Detail).
 * Jadi untuk grup yang shift malam pada tanggal itu, keterangan admin dicari di tanggal tersebut; karyawan lain di tanggal X.
 */
class KomparasiAbsensi
{
    /**
     * @return Collection<int, array{karyawan: Karyawan, tanggalLaporan: Carbon}>
     */
    public static function belumAdaKeterangan(Carbon $tanggal): Collection
    {
        $rotasis = ShiftRotasi::orderBy('tanggal_mulai')->get();
        $pengaturan = ShiftRotasi::pengaturanLaporan();

        // NIK di mesin yang tidak ada di data karyawan diabaikan.
        $karyawans = Karyawan::with('department')
            ->whereIn('nik', AbsensiMesin::whereDate('tanggal', $tanggal->toDateString())->select('nik'))
            ->orderByRaw('LENGTH(nik)')->orderBy('nik')
            ->get();

        $sudahDiisi = self::sudahDiisi($karyawans->pluck('id')->all(), ShiftRotasi::tanggalShiftMalam($tanggal, $pengaturan), $tanggal);

        return $karyawans
            ->map(fn (Karyawan $karyawan) => [
                'karyawan' => $karyawan,
                'tanggalLaporan' => self::tanggalLaporan($tanggal, $karyawan->group, $rotasis, $pengaturan),
            ])
            ->reject(fn (array $item) => isset($sudahDiisi[$item['karyawan']->id][$item['tanggalLaporan']->toDateString()]))
            ->values();
    }

    /**
     * Kirim notifikasi ke Admin Departemen yang karyawannya belum ada keterangan pada tanggal data mesin ini.
     * Notifikasi lama untuk tanggal yang sama yang belum ditutup diganti (upload ulang = data terbaru).
     *
     * @return int Jumlah Admin Departemen yang diberi notifikasi.
     */
    public static function beritahuAdminDepartemen(Carbon $tanggal): int
    {
        $type = (new AbsensiBelumAdaKeterangan($tanggal, []))->databaseType(new User);
        DatabaseNotification::where('type', $type)->whereNull('read_at')->where('data->tanggal', $tanggal->toDateString())->delete();

        $application = Application::where('code', 'hrms')->first();
        $role = $application?->roles()->where('code', 'dept_admin')->first();
        if (! $role) {
            return 0;
        }

        // Karyawan bebas absen mesin dianggap masuk, jadi Admin Departemen tidak perlu diminta mengisi keterangannya.
        $perDepartemen = self::belumAdaKeterangan($tanggal)
            ->filter(fn (array $item) => $item['karyawan']->department_id !== null && ! $item['karyawan']->isBebasAbsenMesin())
            ->groupBy(fn (array $item) => $item['karyawan']->department_id);

        // Admin yang memegang beberapa departemen mendapat satu notifikasi berisi gabungan karyawannya.
        $perAdmin = [];
        foreach ($perDepartemen as $departmentId => $items) {
            $admins = User::where('is_active', true)
                ->whereHas('applications', fn ($query) => $query->whereKey($application->id)->where('user_app_roles.role_id', $role->id))
                ->whereHas('managedDepartments', fn ($query) => $query->whereKey($departmentId)
                    ->where('user_managed_departments.application_id', $application->id))
                ->get();

            foreach ($admins as $admin) {
                $perAdmin[$admin->id]['user'] = $admin;
                $perAdmin[$admin->id]['items'] = [...($perAdmin[$admin->id]['items'] ?? []), ...$items->all()];
            }
        }

        foreach ($perAdmin as ['user' => $admin, 'items' => $items]) {
            $admin->notify(new AbsensiBelumAdaKeterangan($tanggal, collect($items)->map(fn (array $item) => [
                'nik' => $item['karyawan']->nik,
                'nama' => $item['karyawan']->nama,
                'tanggal' => $item['tanggalLaporan']->toDateString(),
            ])->values()->all()));
        }

        return count($perAdmin);
    }

    /**
     * Sel matriks absensi yang belum ada keterangan dalam rentang tanggal: [karyawan_id][Y-m-d] => true.
     * Karyawan bebas absen mesin (Manager ke atas / lahir di Jepang) tidak pernah masuk di sini, jadi di Harian dan
     * laporan lain tetap dianggap masuk sampai admin mengisi absensinya secara manual.
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @return array<int, array<string, true>>
     */
    public static function selBelumAdaKeterangan(Collection $karyawans, Carbon $mulai, Carbon $sampai): array
    {
        $rotasis = ShiftRotasi::orderBy('tanggal_mulai')->get();
        $pengaturan = ShiftRotasi::pengaturanLaporan();
        $bebas = array_flip(Karyawan::whereIn('id', $karyawans->pluck('id'))->bebasAbsenMesin()->pluck('id')->all());
        $byNik = $karyawans->reject(fn (Karyawan $karyawan) => isset($bebas[$karyawan->id]))->keyBy('nik');
        $sudahDiisi = self::sudahDiisi($karyawans->pluck('id')->all(), $mulai, $sampai);
        $sel = [];

        // Hari kerja sesudah tanggal terakhir ikut dibaca (sampai Senin berikutnya): shift malamnya jatuh di tanggal terakhir.
        AbsensiMesin::whereIn('nik', $byNik->keys())
            ->where('tanggal', '>=', $mulai->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDays(4)->toDateString())
            ->get(['tanggal', 'nik'])
            ->each(function (AbsensiMesin $row) use ($byNik, $rotasis, $pengaturan, $sudahDiisi, $mulai, $sampai, &$sel) {
                $karyawan = $byNik[$row->nik];
                $tanggal = self::tanggalLaporan($row->tanggal, $karyawan->group, $rotasis, $pengaturan);
                $key = $tanggal->toDateString();

                if ($tanggal->between($mulai, $sampai) && ! isset($sudahDiisi[$karyawan->id][$key])) {
                    $sel[$karyawan->id][$key] = true;
                }
            });

        return $sel;
    }

    /**
     * Karyawan tanpa keterangan menurut jadwal grup laporan, bukan jadwal rotasi: [karyawan_id][Y-m-d tanggal shift] => true.
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @param  array<string, array{hariKerja: string, grups: list<string>}>  $jadwal  [Y-m-d tanggal shift] => hari kerja dan grupnya
     * @return array<int, array<string, true>>
     */
    public static function selBelumAdaKeteranganJadwal(Collection $karyawans, array $jadwal): array
    {
        if ($jadwal === []) {
            return [];
        }

        $bebas = array_flip(Karyawan::whereIn('id', $karyawans->pluck('id'))->bebasAbsenMesin()->pluck('id')->all());
        $byNik = $karyawans->reject(fn (Karyawan $karyawan) => isset($bebas[$karyawan->id]))->keyBy('nik');
        $tanggalShift = array_keys($jadwal);
        $sudahDiisi = self::sudahDiisi($karyawans->pluck('id')->all(), Carbon::parse(min($tanggalShift)), Carbon::parse(max($tanggalShift)));
        $hariKerja = array_column($jadwal, 'hariKerja');

        // [Y-m-d hari kerja] => daftar NIK yang tidak absen di mesin
        $tidakAbsen = [];
        AbsensiMesin::whereIn('nik', $byNik->keys())
            ->where('tanggal', '>=', min($hariKerja))
            ->where('tanggal', '<', Carbon::parse(max($hariKerja))->addDay()->toDateString())
            ->get(['tanggal', 'nik'])
            ->each(function (AbsensiMesin $row) use (&$tidakAbsen) {
                $tidakAbsen[$row->tanggal->toDateString()][] = $row->nik;
            });

        $sel = [];
        foreach ($jadwal as $tanggal => $shift) {
            foreach ($tidakAbsen[$shift['hariKerja']] ?? [] as $nik) {
                $karyawan = $byNik[$nik];

                if (in_array($karyawan->group, $shift['grups'], true) && ! isset($sudahDiisi[$karyawan->id][$tanggal])) {
                    $sel[$karyawan->id][$tanggal] = true;
                }
            }
        }

        return $sel;
    }

    /**
     * Sel matriks yang menurut mesin karyawannya hadir: hari kerjanya sudah diupload dan NIK-nya tidak ada di data mesin.
     * Dipakai untuk menandai kode tidak hadir dari admin yang kemungkinan salah input. [karyawan_id][Y-m-d] => true.
     *
     * @param  Collection<int, Karyawan>  $karyawans
     * @return array<int, array<string, true>>
     */
    public static function selHadirDiMesin(Collection $karyawans, Carbon $mulai, Carbon $sampai): array
    {
        $rotasis = ShiftRotasi::orderBy('tanggal_mulai')->get();
        $pengaturan = ShiftRotasi::pengaturanLaporan();

        // [Y-m-d hari kerja][nik] => true
        $tidakAbsen = [];
        AbsensiMesin::where('tanggal', '>=', $mulai->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDays(4)->toDateString())
            ->get(['tanggal', 'nik'])
            ->each(function (AbsensiMesin $row) use (&$tidakAbsen) {
                $tidakAbsen[$row->tanggal->toDateString()][$row->nik] = true;
            });

        if ($tidakAbsen === []) {
            return [];
        }

        $sel = [];
        for ($day = $mulai->copy(); $day->lte($sampai); $day->addDay()) {
            // Grup yang shift malam pada tanggal ini melapor untuk hari kerja berikutnya (Jumat / Minggu ke Senin), hanya kalau
            // malam itu dipakai laporan (Senin memakai Jumat malam atau Minggu malam, sesuai pilihan di Laporan Detail).
            // Grupnya mengikuti pengaturan Laporan Detail untuk hari kerja itu kalau ada.
            $hariKerjaMalamTanggal = ShiftRotasi::hariKerjaShiftMalam($day);
            $grupMalam = ShiftRotasi::malamDilaporkan($day, $pengaturan) ? ShiftRotasi::grupMalamHariKerja($hariKerjaMalamTanggal, $rotasis, $pengaturan) : null;
            $key = $day->toDateString();
            $hariKerjaMalam = $hariKerjaMalamTanggal->toDateString();

            foreach ($karyawans as $karyawan) {
                $hariKerja = $grupMalam !== null && $karyawan->group === $grupMalam ? $hariKerjaMalam : $key;

                if (isset($tidakAbsen[$hariKerja]) && ! isset($tidakAbsen[$hariKerja][$karyawan->nik])) {
                    $sel[$karyawan->id][$key] = true;
                }
            }
        }

        return $sel;
    }

    /**
     * Tanggal yang diisi Admin Departemen untuk hari kerja ini: grup shift malam = sehari sebelumnya (Senin: Jumat).
     * Grup malamnya sama seperti Laporan Detail: pengaturan grup tanggal laporan itu kalau ada, selain itu rotasi.
     *
     * @param  Collection<string, LaporanShiftGrup>|null  $pengaturan  dari ShiftRotasi::pengaturanLaporan()
     */
    public static function tanggalLaporan(Carbon $hariKerja, ?string $group, Collection $rotasis, ?Collection $pengaturan = null): Carbon
    {
        $grupMalam = ShiftRotasi::grupMalamHariKerja($hariKerja, $rotasis, $pengaturan);

        return $grupMalam !== null && $group === $grupMalam ? ShiftRotasi::tanggalShiftMalam($hariKerja, $pengaturan) : $hariKerja->copy();
    }

    /**
     * @param  list<int>  $karyawanIds
     * @return array<int, array<string, true>> [karyawan_id][Y-m-d] => true
     */
    private static function sudahDiisi(array $karyawanIds, Carbon $mulai, Carbon $sampai): array
    {
        $sudahDiisi = [];

        Absensi::whereIn('karyawan_id', $karyawanIds)
            ->where('tanggal', '>=', $mulai->toDateString())
            ->where('tanggal', '<', $sampai->copy()->addDay()->toDateString())
            ->get(['karyawan_id', 'tanggal'])
            ->each(function (Absensi $absensi) use (&$sudahDiisi) {
                $sudahDiisi[$absensi->karyawan_id][$absensi->tanggal->toDateString()] = true;
            });

        return $sudahDiisi;
    }
}
