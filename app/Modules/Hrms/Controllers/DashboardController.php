<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Support\HrmsDashboard;
use App\Modules\Hrms\Support\ResumeTidakHadir;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        [$bulan, $tahun] = $this->filterResume($request);

        return view('hrms.dashboard', HrmsDashboard::build($request->user(), $bulan, $tahun));
    }

    /**
     * Satu kartu resume tidak hadir (harian / bulanan) untuk filter yang dipilih, dimuat ulang tanpa halaman dashboard.
     */
    public function resume(Request $request, string $jenis): View
    {
        [$bulan, $tahun] = $this->filterResume($request);
        $user = $request->user();

        return view('hrms.dashboard-resume', [
            'jenis' => $jenis,
            'resume' => ResumeTidakHadir::build(fn () => Karyawan::query()->visibleTo($user), $bulan, $tahun, [$jenis]),
        ]);
    }

    /**
     * Filter grafik resume: ?bulan=Y-m untuk resume harian, ?tahun=Y untuk resume bulanan (nilai tidak valid = bulan / tahun ini).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function filterResume(Request $request): array
    {
        $bulan = $request->query('bulan');
        $tahun = $request->query('tahun');

        return [is_string($bulan) ? $bulan : null, is_string($tahun) ? $tahun : null];
    }
}
