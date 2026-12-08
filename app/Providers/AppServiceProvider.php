<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Policies\KaryawanPolicy;
use App\Modules\Hrms\Support\JenjangPenilaian;
use App\Modules\Sms\Support\KaryawanPicker;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Layout tidak memuat Tailwind; CSS .pagination di layouts/base hanya cocok dengan markup Bootstrap 4.
        Paginator::useBootstrapFour();

        // Boleh mengelola data master modul: super admin, atau role "admin" di modul tersebut.
        Gate::define('manage-module', fn (User $user, string $module) => $user->isModuleAdmin($module));

        // Daily & Cross Patrol (SMS): Admin SMS (semua departemen) dan Admin Departemen SMS (departemennya saja).
        Gate::define('sms-patrol', fn (User $user) => $user->canAccessApplication('sms')
            && ($user->isModuleAdmin('sms') || $user->isDepartmentAdmin('sms')));

        // Dokumen ISO: Admin ISO (semua departemen), Admin Departemen ISO (departemennya + dokumen umum),
        // dan Guest (hanya melihat dokumen umum; tidak punya departemen sehingga tidak bisa mengelola apa pun).
        Gate::define('iso-documents', fn (User $user) => $user->canAccessApplication('iso')
            && ($user->isModuleAdmin('iso') || in_array($user->roleFor('iso')?->code, ['dept_admin', 'guest'], true)));

        // Dashboard ISO: semua yang punya akses dokumen kecuali Guest (Guest langsung ke Procedures).
        Gate::define('iso-dashboard', fn (User $user) => Gate::forUser($user)->allows('iso-documents')
            && ($user->isModuleAdmin('iso') || $user->roleFor('iso')?->code !== 'guest'));

        // Penilaian akhir tahun (HRMS): Admin HRMS (lihat semua) dan karyawan berjabatan Asst. Leader/Senior Staff ke atas.
        Gate::define('penilaian-tahunan', fn (User $user) => $user->isModuleAdmin('hrms')
            || JenjangPenilaian::rank(JenjangPenilaian::userLevel($user)) >= JenjangPenilaian::RANK['asst_leader']);

        // Kendaraan (HRMS): Admin Departemen mengajukan, Admin HRMS approve, Admin HRMS / Admin Driver menyerahkan mobil
        // & menutup, Security scan keluar / masuk gerbang di layar andon (scan masuk sekaligus menutup).
        Gate::define('kendaraan', fn (User $user) => $user->canAccessApplication('hrms')
            && ($user->isModuleAdmin('hrms') || in_array($user->roleFor('hrms')?->code, ['dept_admin', 'driver_admin', 'security'], true)));
        Gate::define('kendaraan-ajukan', fn (User $user) => $user->isModuleAdmin('hrms') || $user->managedDepartmentIds() !== []);
        Gate::define('kendaraan-armada', fn (User $user) => $user->isModuleAdmin('hrms')
            || ($user->canAccessApplication('hrms') && $user->roleFor('hrms')?->code === 'driver_admin'));
        Gate::define('kendaraan-scan', fn (User $user) => Gate::forUser($user)->allows('kendaraan-armada')
            || ($user->canAccessApplication('hrms') && $user->roleFor('hrms')?->code === 'security'));
        // Admin Driver & Security hanya memakai menu Kendaraan di HRMS (Dashboard, Karyawan, Absensi disembunyikan).
        Gate::define('kendaraan-saja', fn (User $user) => ! $user->isModuleAdmin('hrms')
            && in_array($user->roleFor('hrms')?->code, ['driver_admin', 'security'], true));

        Gate::policy(Karyawan::class, KaryawanPolicy::class);

        // Nama karyawan diubah: label PIC / Patroler di temuan SMS yang memilih karyawan itu ikut diperbarui.
        Karyawan::updated(function (Karyawan $karyawan) {
            if ($karyawan->wasChanged('nama')) {
                KaryawanPicker::refreshNamesOf($karyawan);
            }
        });

        View::composer('layouts.app', function ($view) {
            $view->with('navTabs', $this->mainTabs());
            $view->with('moduleTabs', $this->moduleTabs());
        });
    }

    /**
     * Tab utama di bagian atas, disusun dari hak akses user yang sedang login.
     */
    private function mainTabs(): array
    {
        $user = auth()->user();
        $applications = $user->accessibleApplications();
        $tabs = [];

        if ($user->is_superadmin || $applications->count() > 1) {
            $tabs[] = ['label' => __('Beranda'), 'url' => route('portal'), 'active' => request()->routeIs('portal')];
        }

        foreach ($applications as $application) {
            $tabs[] = [
                'label' => $application->name,
                'url' => $application->homeUrl(),
                'active' => request()->routeIs($application->code.'.*'),
            ];
        }

        if ($user->is_superadmin) {
            $tabs[] = ['label' => __('Kelola User'), 'url' => route('admin.users.index'), 'active' => request()->routeIs('admin.*')];
        }

        return $tabs;
    }

    /**
     * Tab menu modul yang sedang dibuka, dibaca dari app/Modules/{Modul}/menu.php.
     */
    private function moduleTabs(): array
    {
        $module = Str::before((string) request()->route()?->getName(), '.');
        $menuFile = app_path('Modules/'.ucfirst($module).'/menu.php');

        if ($module === '' || ! is_file($menuFile)) {
            return [];
        }

        return $this->menuItems(require $menuFile);
    }

    /**
     * Item dengan kunci "can" hanya tampil kalau user lolos gate tersebut, mis. ['manage-module', 'hrms'].
     * Item dengan "children" jadi dropdown; kalau anaknya tinggal satu, tampil sebagai tab biasa.
     * Item dengan "badge" (closure) menampilkan angka notifikasi; tab dropdown menjumlahkan badge anaknya.
     */
    private function menuItems(array $items): array
    {
        return collect($items)
            ->filter(fn (array $item) => (! isset($item['can']) || Gate::allows(...$item['can']))
                && (! isset($item['cannot']) || Gate::denies(...$item['cannot'])))
            ->map(function (array $item) {
                $children = isset($item['children']) ? $this->menuItems($item['children']) : [];

                if (isset($item['children']) && $children === []) {
                    return null;
                }

                $badge = isset($item['badge']) ? (int) ($item['badge'])() : 0;

                return [
                    'label' => __($item['label']),
                    'url' => $children[0]['url'] ?? route($item['route']),
                    'target' => $item['target'] ?? null,
                    'active' => request()->routeIs($item['active']),
                    'badge' => $badge + array_sum(array_column($children, 'badge')),
                    'children' => count($children) > 1 ? $children : [],
                ];
            })->filter()->values()->all();
    }
}
