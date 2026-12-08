<?php

namespace Database\Seeders;

use App\Models\Application;
use Illuminate\Database\Seeder;

class ApplicationSeeder extends Seeder
{
    /**
     * Daftar modul beserta role-nya. Tambah modul baru cukup di sini.
     */
    public function run(): void
    {
        $modules = [
            'hrms' => [
                'name' => 'HRD',
                'description' => 'Human Resource Management System',
                'sort_order' => 1,
                // dept_admin hanya melihat & mengelola karyawan di departemen yang dipilihkan untuknya.
                // driver_admin menyerahkan mobil & menutup peminjaman kendaraan, security scan keluar / masuk gerbang.
                'roles' => ['admin' => 'Admin HRMS', 'dept_admin' => 'Admin Departemen', 'driver_admin' => 'Admin Driver', 'security' => 'Security'],
            ],
            'sms' => [
                'name' => 'Safety',
                'description' => 'Modul SMS',
                'sort_order' => 2,
                // dept_admin mengisi Daily Patrol untuk departemen (area) yang dipilihkan untuknya.
                'roles' => ['admin' => 'Admin SMS', 'staff' => 'Staff SMS', 'dept_admin' => 'Admin Departemen'],
            ],
            'iso' => [
                'name' => 'ISO',
                'description' => 'Dokumen ISO: Procedures, Forms & SOP',
                'sort_order' => 3,
                // dept_admin mengelola dokumen departemennya sendiri dan bisa melihat dokumen umum.
                // guest hanya bisa melihat & membuka dokumen umum yang aktif (tanpa upload/edit/hapus).
                'roles' => ['admin' => 'Admin ISO', 'dept_admin' => 'Admin Departemen', 'guest' => 'Guest'],
            ],
        ];

        foreach ($modules as $code => $module) {
            $application = Application::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $module['name'],
                    'description' => $module['description'],
                    'sort_order' => $module['sort_order'],
                ],
            );

            foreach ($module['roles'] as $roleCode => $roleName) {
                $application->roles()->updateOrCreate(['code' => $roleCode], ['name' => $roleName]);
            }
        }
    }
}
