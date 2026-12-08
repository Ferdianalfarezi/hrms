<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PortalController;
use App\Modules\Hrms\Controllers\KendaraanAndonController;
use App\Modules\Hrms\Controllers\VerifikasiPenilaianController;
use Illuminate\Support\Facades\Route;

// Ganti bahasa tampilan (ID / JP); bisa dipakai sebelum maupun sesudah login.
Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');

// Verifikasi tanda tangan elektronik penilaian (isi QR di form cetak); publik supaya bisa dipindai dari HP mana pun.
Route::get('/verifikasi/penilaian/{kode}', VerifikasiPenilaianController::class)
    ->middleware('throttle:60,1')
    ->name('verifikasi.penilaian');

// Gerbang kendaraan (HRMS) tanpa login: andon untuk TV monitor dan halaman scan untuk perangkat Security di pos.
Route::prefix('gerbang/kendaraan')->name('kendaraan.')->group(function () {
    Route::get('/', [KendaraanAndonController::class, 'index'])->name('andon');
    Route::get('rows', [KendaraanAndonController::class, 'rows'])->middleware('throttle:120,1')->name('andon.rows');
    Route::get('scan', [KendaraanAndonController::class, 'scanPage'])->name('scan');
    Route::post('scan', [KendaraanAndonController::class, 'scan'])->middleware('throttle:60,1')->name('scan.store');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/', PortalController::class)->name('portal');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/notifications/toasts', [NotificationController::class, 'toasts'])->name('notifications.toasts');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    Route::middleware('superadmin')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except('show');
    });

    // Setiap modul punya prefix, nama route, dan pengecekan akses sendiri.
    foreach (['hrms', 'sms', 'iso'] as $module) {
        Route::middleware("module:{$module}")
            ->prefix($module)
            ->name("{$module}.")
            ->group(app_path('Modules/'.ucfirst($module).'/routes.php'));
    }
});
