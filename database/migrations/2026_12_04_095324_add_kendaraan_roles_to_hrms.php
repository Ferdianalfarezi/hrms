<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Role HRMS baru untuk menu Kendaraan (sama dengan ApplicationSeeder). */
    private const ROLES = ['driver_admin' => 'Admin Driver', 'security' => 'Security'];

    /**
     * Admin Driver menyerahkan mobil & menutup peminjaman, Security scan keluar / masuk gerbang.
     */
    public function up(): void
    {
        $hrmsId = DB::table('applications')->where('code', 'hrms')->value('id');

        if (! $hrmsId) {
            return;
        }

        foreach (self::ROLES as $code => $name) {
            $exists = DB::table('roles')->where('application_id', $hrmsId)->where('code', $code)->exists();

            if (! $exists) {
                DB::table('roles')->insert([
                    'application_id' => $hrmsId,
                    'code' => $code,
                    'name' => $name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $hrmsId = DB::table('applications')->where('code', 'hrms')->value('id');

        if ($hrmsId) {
            DB::table('roles')->where('application_id', $hrmsId)->whereIn('code', array_keys(self::ROLES))->delete();
        }
    }
};
