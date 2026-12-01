<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Support\HrmsDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        // Filter grafik resume: ?bulan=Y-m untuk resume harian, ?tahun=Y untuk resume bulanan (nilai tidak valid = bulan / tahun ini).
        $bulan = $request->query('bulan');
        $tahun = $request->query('tahun');

        return view('hrms.dashboard', HrmsDashboard::build($request->user(), is_string($bulan) ? $bulan : null, is_string($tahun) ? $tahun : null));
    }
}
