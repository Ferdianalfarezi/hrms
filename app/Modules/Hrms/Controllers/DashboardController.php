<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Support\HrmsDashboard;
use App\Modules\Hrms\Support\ResumeTidakHadir;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        // Admin Driver & Security hanya memakai menu Kendaraan; Security langsung ke halaman scan gerbang.
        if (Gate::allows('kendaraan-saja')) {
            return Gate::allows('kendaraan-armada')
                ? redirect()->route('hrms.kendaraan.index')
                : redirect()->route('kendaraan.scan');
        }

        return view('hrms.dashboard', HrmsDashboard::build($request->user(), $this->tahunResume($request)));
    }

    /**
     * Satu kartu resume tidak hadir (harian / bulanan) untuk filter yang dipilih, dimuat ulang tanpa halaman dashboard.
     */
    public function resume(Request $request, string $jenis): View
    {
        $user = $request->user();

        return view('hrms.dashboard-resume', [
            'jenis' => $jenis,
            'resume' => ResumeTidakHadir::build(fn () => Karyawan::query()->visibleTo($user), $this->tahunResume($request), [$jenis]),
        ]);
    }

    /**
     * Filter grafik resume bulanan: ?tahun=Y (nilai tidak valid = tahun ini).
     */
    private function tahunResume(Request $request): ?string
    {
        $tahun = $request->query('tahun');

        return is_string($tahun) ? $tahun : null;
    }
}
