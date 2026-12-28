<?php

use App\Modules\Hrms\Controllers\AbsensiApprovalController;
use App\Modules\Hrms\Controllers\AbsensiController;
use App\Modules\Hrms\Controllers\AbsensiDetailController;
use App\Modules\Hrms\Controllers\AbsensiJapanResumeController;
use App\Modules\Hrms\Controllers\AbsensiKomparasiController;
use App\Modules\Hrms\Controllers\AbsensiPotonganController;
use App\Modules\Hrms\Controllers\AbsensiPresentaseController;
use App\Modules\Hrms\Controllers\AbsensiResumeController;
use App\Modules\Hrms\Controllers\DashboardController;
use App\Modules\Hrms\Controllers\DepartmentController;
use App\Modules\Hrms\Controllers\KaryawanController;
use App\Modules\Hrms\Controllers\MobilController;
use App\Modules\Hrms\Controllers\PeminjamanKendaraanController;
use App\Modules\Hrms\Controllers\PenilaianTahunanController;
use App\Modules\Hrms\Controllers\PenilaianTokenController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
// Kartu resume tidak hadir (harian / bulanan) saja, untuk ganti filter bulan / tahun tanpa memuat ulang dashboard.
Route::get('dashboard/resume/{jenis}', [DashboardController::class, 'resume'])->whereIn('jenis', ['harian', 'bulanan'])->name('dashboard.resume');

// Tambah/edit/hapus lewat modal di halaman daftar, jadi tidak ada halaman create/edit terpisah.
Route::resource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy']);

Route::get('karyawans/template', [KaryawanController::class, 'template'])->name('karyawans.template');
Route::post('karyawans/import', [KaryawanController::class, 'import'])->name('karyawans.import');
Route::resource('karyawans', KaryawanController::class)->only(['index', 'store', 'update', 'destroy']);

// Absensi: lihat matriks bulanan, simpan per sel (karyawan + tanggal) lewat fetch JSON.
Route::get('absensi', [AbsensiController::class, 'index'])->name('absensi.index');
Route::post('absensi', [AbsensiController::class, 'store'])->name('absensi.store');
// Admin Departemen: timeline bulanan (matriks) khusus karyawan departemennya.
Route::get('absensi/timeline', [AbsensiController::class, 'timeline'])->name('absensi.timeline');
// Klik kanan header tanggal di Laporan Absensi Harian: tandai / batalkan libur (khusus Admin HRMS).
Route::post('absensi/libur', [AbsensiController::class, 'toggleLibur'])->name('absensi.libur');

// Admin Departemen: tambah/edit/hapus lewat tabel CRUD biasa (form + redirect).
Route::post('absensi/entries', [AbsensiController::class, 'storeEntry'])->name('absensi.entries.store');
Route::put('absensi/entries/{absensi}', [AbsensiController::class, 'updateEntry'])->name('absensi.entries.update');
Route::delete('absensi/entries/{absensi}', [AbsensiController::class, 'destroyEntry'])->name('absensi.entries.destroy');

// Laporan detail per shift (khusus Admin HRMS) + pengaturan rotasi grup A/B.
Route::get('absensi/detail', [AbsensiDetailController::class, 'index'])->name('absensi.detail');
Route::get('absensi/detail/export', [AbsensiDetailController::class, 'export'])->name('absensi.detail.export');
Route::get('absensi/detail/pdf', [AbsensiDetailController::class, 'pdf'])->name('absensi.detail.pdf');
Route::post('absensi/rotasi', [AbsensiDetailController::class, 'storeRotasi'])->name('absensi.rotasi');
Route::post('absensi/detail/grup', [AbsensiDetailController::class, 'storeGrupLaporan'])->name('absensi.detail.grup');
Route::delete('absensi/detail/grup', [AbsensiDetailController::class, 'destroyGrupLaporan'])->name('absensi.detail.grup.destroy');
Route::post('absensi/detail/malam-minggu', [AbsensiDetailController::class, 'updateMalamMinggu'])->name('absensi.detail.malam-minggu');

// Resume absensi harian per shift & plant (khusus Admin HRMS).
Route::get('absensi/resume', [AbsensiResumeController::class, 'index'])->name('absensi.resume');
Route::get('absensi/resume/pdf', [AbsensiResumeController::class, 'pdf'])->name('absensi.resume.pdf');

// Japan Resume: rekap kehadiran harian per bulan untuk laporan Jepang (khusus Admin HRMS).
Route::get('absensi/japan-resume', [AbsensiJapanResumeController::class, 'index'])->name('absensi.japan-resume');
Route::get('absensi/japan-resume/pdf', [AbsensiJapanResumeController::class, 'pdf'])->name('absensi.japan-resume.pdf');
Route::get('absensi/japan-resume/excel', [AbsensiJapanResumeController::class, 'excel'])->name('absensi.japan-resume.excel');
// Angka tiap tanggal bisa disesuaikan admin; hasil penyesuaian bisa dikembalikan ke hitungan otomatis.
Route::post('absensi/japan-resume', [AbsensiJapanResumeController::class, 'store'])->name('absensi.japan-resume.store');
Route::delete('absensi/japan-resume/{japanResume}', [AbsensiJapanResumeController::class, 'reset'])->name('absensi.japan-resume.reset');

// Persentase ketidakhadiran bulanan per kelompok karyawan (khusus Admin HRMS).
Route::get('absensi/presentase', [AbsensiPresentaseController::class, 'index'])->name('absensi.presentase');
Route::get('absensi/presentase/pdf', [AbsensiPresentaseController::class, 'pdf'])->name('absensi.presentase.pdf');

// Komparasi data mesin absen: upload data mesin + daftar yang belum ada keterangan (khusus Admin HRMS).
Route::get('absensi/komparasi', [AbsensiKomparasiController::class, 'index'])->name('absensi.komparasi');
Route::post('absensi/komparasi', [AbsensiKomparasiController::class, 'store'])->name('absensi.komparasi.store');

// Rekap potongan gaji karena datang terlambat per bulan (Admin HRMS: semua, Admin Departemen: departemennya).
Route::get('absensi/potongan', [AbsensiPotonganController::class, 'index'])->name('absensi.potongan');

// Approval HRD atas perubahan absensi dari Admin Departemen (khusus Admin HRMS), evidence bisa dibuka pengaju juga.
Route::get('absensi/approval', [AbsensiApprovalController::class, 'index'])->name('absensi.approval');
Route::post('absensi/approval/{approval}/approve', [AbsensiApprovalController::class, 'approve'])->name('absensi.approval.approve');
Route::post('absensi/approval/{approval}/reject', [AbsensiApprovalController::class, 'reject'])->name('absensi.approval.reject');
Route::get('absensi/approval/{approval}/evidence', [AbsensiApprovalController::class, 'evidence'])->name('absensi.approval.evidence');

// Penilaian akhir tahun: diisi jenjang di atas karyawan lalu di-approve bertingkat (lihat JenjangPenilaian).
Route::get('penilaian', [PenilaianTahunanController::class, 'index'])->name('penilaian.index');
Route::get('penilaian/karyawan/{karyawan}', [PenilaianTahunanController::class, 'show'])->name('penilaian.show');
Route::get('penilaian/karyawan/{karyawan}/print', [PenilaianTahunanController::class, 'print'])->name('penilaian.print');
Route::post('penilaian/karyawan/{karyawan}', [PenilaianTahunanController::class, 'save'])->name('penilaian.save');
// Preview form cetak dari isian yang belum disimpan (modal sebelum Kirim / Setujui).
Route::post('penilaian/karyawan/{karyawan}/preview', [PenilaianTahunanController::class, 'preview'])->name('penilaian.preview');

// Token penilaian: penilai mengajukan penambahan token (dari modal profil), Admin HRMS memutuskan.
Route::post('penilaian/token', [PenilaianTokenController::class, 'store'])->name('penilaian.token.store');
Route::get('penilaian/token/approval', [PenilaianTokenController::class, 'index'])->name('penilaian.token.approval');
Route::post('penilaian/token/{tokenRequest}/approve', [PenilaianTokenController::class, 'approve'])->name('penilaian.token.approve');
Route::post('penilaian/token/{tokenRequest}/reject', [PenilaianTokenController::class, 'reject'])->name('penilaian.token.reject');

// Kendaraan: Admin Departemen mengajukan, Admin HRMS approve, Admin HRMS / Admin Driver menyerahkan mobil & close,
// Security scan keluar / masuk di halaman gerbang publik (routes/web.php), scan masuk sekaligus close.
Route::get('kendaraan', [PeminjamanKendaraanController::class, 'index'])->name('kendaraan.index');
Route::get('kendaraan/history', [PeminjamanKendaraanController::class, 'history'])->name('kendaraan.history');
Route::get('kendaraan/karyawan-options', [PeminjamanKendaraanController::class, 'karyawanOptions'])->name('kendaraan.karyawan-options');
// Cari lokasi & estimasi jarak lewat OpenStreetMap (dibatasi supaya tidak membebani server publiknya).
Route::get('kendaraan/lokasi', [PeminjamanKendaraanController::class, 'lokasi'])->middleware('throttle:30,1')->name('kendaraan.lokasi');
Route::get('kendaraan/estimasi', [PeminjamanKendaraanController::class, 'estimasi'])->middleware('throttle:30,1')->name('kendaraan.estimasi');
Route::post('kendaraan', [PeminjamanKendaraanController::class, 'store'])->name('kendaraan.store');
Route::post('kendaraan/{peminjaman}/cancel', [PeminjamanKendaraanController::class, 'cancel'])->name('kendaraan.cancel');
Route::post('kendaraan/{peminjaman}/approve', [PeminjamanKendaraanController::class, 'approve'])->name('kendaraan.approve');
Route::post('kendaraan/{peminjaman}/reject', [PeminjamanKendaraanController::class, 'reject'])->name('kendaraan.reject');
Route::post('kendaraan/{peminjaman}/assign', [PeminjamanKendaraanController::class, 'assign'])->name('kendaraan.assign');
Route::post('kendaraan/{peminjaman}/close', [PeminjamanKendaraanController::class, 'close'])->name('kendaraan.close');
// Master mobil + cetak stiker QR statis yang ditempel di mobil (Admin HRMS / Admin Driver).
Route::get('kendaraan-mobil/qr', [MobilController::class, 'qr'])->name('kendaraan.mobil.qr');
Route::resource('kendaraan-mobil', MobilController::class)->only(['index', 'store', 'update', 'destroy'])
    ->parameters(['kendaraan-mobil' => 'mobil'])->names('kendaraan.mobil');
