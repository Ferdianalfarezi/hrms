<?php

// Tab menu modul HRMS. "active" = pola nama route yang membuat tab ini menyala,
// "can" = gate yang harus lolos supaya tab tampil, "cannot" = tab hanya tampil kalau gate ini gagal, "children" = isi dropdown (tab memakai link anak pertama yang tampil),
// "target" = target link (mis. _blank untuk tab baru), "badge" = closure angka notifikasi (mis. jumlah yang menunggu approval); tab dropdown menampilkan total badge anaknya.

use App\Modules\Hrms\Models\AbsensiApproval;
use App\Modules\Hrms\Models\PeminjamanKendaraan;
use App\Modules\Hrms\Models\PenilaianTahunan;
use App\Modules\Hrms\Models\PenilaianTokenRequest;
use Illuminate\Support\Facades\Gate;

return [
    // Admin Driver & Security hanya memakai menu Kendaraan (gate kendaraan-saja).
    ['label' => 'Dashboard', 'route' => 'hrms.dashboard', 'active' => 'hrms.dashboard', 'cannot' => ['kendaraan-saja']],
    ['label' => 'Karyawan', 'route' => 'hrms.karyawans.index', 'active' => 'hrms.karyawans.*', 'cannot' => ['kendaraan-saja']],
    ['label' => 'Absensi', 'active' => 'hrms.absensi.*', 'cannot' => ['kendaraan-saja'], 'children' => [
        ['label' => 'Harian', 'route' => 'hrms.absensi.index', 'active' => 'hrms.absensi.index', 'can' => ['manage-module', 'hrms']],
        // Admin Departemen: tabel input (Daftar) + matriks bulanan departemennya (Timeline).
        ['label' => 'Daftar', 'route' => 'hrms.absensi.index', 'active' => 'hrms.absensi.index', 'cannot' => ['manage-module', 'hrms']],
        ['label' => 'Timeline', 'route' => 'hrms.absensi.timeline', 'active' => 'hrms.absensi.timeline', 'cannot' => ['manage-module', 'hrms']],
        ['label' => 'Detail', 'route' => 'hrms.absensi.detail', 'active' => 'hrms.absensi.detail', 'can' => ['manage-module', 'hrms']],
        ['label' => 'Resume', 'route' => 'hrms.absensi.resume', 'active' => 'hrms.absensi.resume', 'can' => ['manage-module', 'hrms']],
        ['label' => 'Japan Resume', 'route' => 'hrms.absensi.japan-resume', 'active' => 'hrms.absensi.japan-resume*', 'can' => ['manage-module', 'hrms']],
        ['label' => 'Presentase', 'route' => 'hrms.absensi.presentase', 'active' => 'hrms.absensi.presentase', 'can' => ['manage-module', 'hrms']],
        ['label' => 'Komparasi Mesin', 'route' => 'hrms.absensi.komparasi', 'active' => 'hrms.absensi.komparasi*', 'can' => ['manage-module', 'hrms']],
        ['label' => 'Potongan Absen', 'route' => 'hrms.absensi.potongan', 'active' => 'hrms.absensi.potongan'],
        ['label' => 'Approval', 'route' => 'hrms.absensi.approval', 'active' => 'hrms.absensi.approval*', 'can' => ['manage-module', 'hrms'],
            'badge' => fn (): int => AbsensiApproval::where('status', AbsensiApproval::STATUS_PENDING)->count()],
    ]],
    // Penilaian akhir tahun: badge = penilaian yang menunggu approval / revisi dari user ini.
    // Admin HRMS juga melihat "Approval Token" (pengajuan penambahan token penilaian) di dropdown-nya.
    ['label' => 'Penilaian', 'active' => 'hrms.penilaian.*', 'can' => ['penilaian-tahunan'], 'children' => [
        ['label' => 'Penilaian', 'route' => 'hrms.penilaian.index', 'active' => ['hrms.penilaian.index', 'hrms.penilaian.show', 'hrms.penilaian.print'],
            'badge' => fn (): int => PenilaianTahunan::perluTindakan(auth()->user())->count()],
        ['label' => 'Approval Token', 'route' => 'hrms.penilaian.token.approval', 'active' => 'hrms.penilaian.token.*', 'can' => ['manage-module', 'hrms'],
            'badge' => fn (): int => PenilaianTokenRequest::where('status', PenilaianTokenRequest::STATUS_PENDING)->count()],
    ]],
    // Kendaraan: badge Admin HRMS = menunggu approval HRD, Admin Driver = menunggu kendaraan.
    ['label' => 'Kendaraan', 'active' => 'hrms.kendaraan.*', 'can' => ['kendaraan'], 'children' => [
        ['label' => 'Pengajuan', 'route' => 'hrms.kendaraan.index', 'active' => 'hrms.kendaraan.index',
            'badge' => fn (): int => match (true) {
                Gate::allows('manage-module', 'hrms') => PeminjamanKendaraan::where('status', PeminjamanKendaraan::STATUS_MENUNGGU_HRD)->count(),
                Gate::allows('kendaraan-armada') => PeminjamanKendaraan::where('status', PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN)->count(),
                default => 0,
            }],
        ['label' => 'History', 'route' => 'hrms.kendaraan.history', 'active' => 'hrms.kendaraan.history'],
        // Halaman gerbang publik (tanpa login), dibuka di tab baru.
        ['label' => 'Monitoring Kendaraan', 'route' => 'kendaraan.andon', 'active' => 'kendaraan.andon', 'target' => '_blank', 'can' => ['kendaraan-scan']],
        ['label' => 'Scan Gerbang', 'route' => 'kendaraan.scan', 'active' => 'kendaraan.scan', 'target' => '_blank', 'can' => ['kendaraan-scan']],
        ['label' => 'Master Mobil', 'route' => 'hrms.kendaraan.mobil.index', 'active' => 'hrms.kendaraan.mobil.*', 'can' => ['kendaraan-armada']],
    ]],
    ['label' => 'Departemen', 'route' => 'hrms.departments.index', 'active' => 'hrms.departments.*', 'can' => ['manage-module', 'hrms']],
];
