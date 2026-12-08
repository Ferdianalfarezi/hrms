<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Hrms\Models\Department;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\Mobil;
use App\Modules\Hrms\Models\PeminjamanKendaraan;
use Database\Seeders\ApplicationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PeminjamanKendaraanTest extends TestCase
{
    use RefreshDatabase;

    private Department $psd;

    private Karyawan $andi;

    private Karyawan $budi;

    private Karyawan $manager;

    private Mobil $mobil;

    private User $deptAdmin;

    private User $hrmsAdmin;

    private User $driverAdmin;

    private User $security;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->travelTo('2026-12-04 08:00:00');
        $this->seed(ApplicationSeeder::class);
        $this->psd = Department::create(['name' => 'PSD']);
        $pwd = Department::create(['name' => 'PWD']);
        $this->andi = $this->karyawan('0001', 'Andi PSD', $this->psd);
        $this->budi = $this->karyawan('0002', 'Budi PWD', $pwd);
        $this->manager = $this->karyawan('0003', 'Maman Manager', $pwd, 'Manager');
        $this->mobil = Mobil::create(['kode' => 'MBL-INNOVA', 'no_polisi' => 'B 1234 XYZ', 'merek' => 'Toyota Innova', 'pemilik_id' => $this->manager->id]);

        $this->deptAdmin = User::factory()->create();
        $this->deptAdmin->assignRole('hrms', 'dept_admin', $this->psd->id);
        $this->hrmsAdmin = User::factory()->create();
        $this->hrmsAdmin->assignRole('hrms', 'admin');
        $this->driverAdmin = User::factory()->create();
        $this->driverAdmin->assignRole('hrms', 'driver_admin');
        $this->security = User::factory()->create();
        $this->security->assignRole('hrms', 'security');

        config([
            'services.kendaraan.asal_lat' => -6.3,
            'services.kendaraan.asal_lng' => 107.1,
            'services.kendaraan.nominatim_url' => 'https://nominatim.test',
            'services.kendaraan.osrm_url' => 'https://osrm.test',
        ]);
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function pengajuan(array $overrides = []): array
    {
        return [
            'peminjam_id' => $this->andi->id,
            'no_telp' => '08123',
            'tujuan' => 'Bandung',
            'jarak_manual' => '150',
            'jam_keluar_rencana' => '2026-12-04T09:00',
            'jam_kembali_rencana' => '2026-12-04T18:00',
            ...$overrides,
        ];
    }

    private function karyawan(string $nik, string $nama, Department $department, string $jabatan = 'Karyawan'): Karyawan
    {
        return Karyawan::create(['nik' => $nik, 'nama' => $nama, 'department_id' => $department->id, 'jenis_kelamin' => 'Laki-laki', 'status' => 'Tetap', 'jabatan' => $jabatan]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function peminjaman(string $status, array $attributes = []): PeminjamanKendaraan
    {
        return PeminjamanKendaraan::create([
            'kode' => PeminjamanKendaraan::kodeBaru(),
            'department_id' => $this->psd->id,
            'peminjam_id' => $this->andi->id,
            'no_telp' => '08123',
            'tujuan' => 'Cikarang',
            'jarak_km' => 30,
            'estimasi_bbm_liter' => 3,
            'sumber_jarak' => 'manual',
            'jam_keluar_rencana' => '2026-12-04 09:00:00',
            'jam_kembali_rencana' => '2026-12-04 15:00:00',
            'status' => $status,
            ...$attributes,
        ]);
    }

    public function test_department_admin_submits_request_with_road_distance_from_factory(): void
    {
        Http::fake(['https://osrm.test/route/v1/driving/107.1,-6.3;107.2,-6.25*' => Http::response(['code' => 'Ok', 'routes' => [['distance' => 25000]]])]);

        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.store'), $this->pengajuan([
            'tujuan' => 'Cikarang',
            'tujuan_lat' => '-6.25',
            'tujuan_lng' => '107.2',
            'jarak_manual' => null,
            'jam_kembali_rencana' => '2026-12-04T15:00',
            'penumpang_ids' => [$this->budi->id, $this->andi->id],
        ]))->assertRedirect(route('hrms.kendaraan.index'));

        $peminjaman = PeminjamanKendaraan::sole();
        $this->assertSame(PeminjamanKendaraan::STATUS_MENUNGGU_HRD, $peminjaman->status);
        $this->assertSame($this->psd->id, $peminjaman->department_id);
        $this->assertSame('Cikarang', $peminjaman->tujuan);
        $this->assertSame(50.0, $peminjaman->jarak_km);
        $this->assertSame(5.0, $peminjaman->estimasi_bbm_liter);
        $this->assertSame('rute', $peminjaman->sumber_jarak);
        // Peminjam tidak ikut dihitung sebagai penumpang.
        $this->assertSame([$this->budi->id], $peminjaman->penumpang->pluck('id')->all());
    }

    public function test_distance_falls_back_to_straight_line_when_routing_is_down(): void
    {
        Http::fake(['https://osrm.test/*' => Http::response(null, 500)]);

        $this->actingAs($this->deptAdmin)->getJson(route('hrms.kendaraan.estimasi', ['lat' => -6.3, 'lng' => 107.2]))
            ->assertOk()
            // 0,1° bujur ≈ 11,06 km garis lurus × 1,3 ≈ 14,4 km sekali jalan.
            ->assertJson(['jarak_km' => 28.8, 'estimasi_bbm_liter' => 2.9, 'sumber' => 'garis_lurus']);
    }

    public function test_request_without_location_uses_manual_distance(): void
    {
        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.store'), $this->pengajuan())->assertRedirect();

        $peminjaman = PeminjamanKendaraan::sole();
        $this->assertNull($peminjaman->tujuan_lat);
        $this->assertSame(300.0, $peminjaman->jarak_km);
        $this->assertSame(30.0, $peminjaman->estimasi_bbm_liter);
        $this->assertSame('manual', $peminjaman->sumber_jarak);
    }

    public function test_request_needs_location_or_manual_distance(): void
    {
        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.store'), $this->pengajuan(['jarak_manual' => null]))
            ->assertSessionHasErrorsIn('pengajuan', ['jarak_manual' => 'Pilih lokasi dari hasil pencarian, atau isi perkiraan jarak secara manual.']);

        $this->assertDatabaseCount('peminjaman_kendaraans', 0);
    }

    public function test_location_search_returns_openstreetmap_results(): void
    {
        Http::fake(['https://nominatim.test/search*' => Http::response([
            ['display_name' => 'Cikarang, Bekasi, Jawa Barat, Indonesia', 'lat' => '-6.2615', 'lon' => '107.1528'],
        ])]);

        $this->actingAs($this->deptAdmin)->getJson(route('hrms.kendaraan.lokasi', ['q' => 'Cikarang']))
            ->assertOk()
            ->assertExactJson([['nama' => 'Cikarang, Bekasi, Jawa Barat, Indonesia', 'lat' => -6.2615, 'lng' => 107.1528]]);

        Http::assertSent(fn ($request) => $request['countrycodes'] === 'id' && $request->hasHeader('User-Agent', 'HRMS-Kendaraan/1.0'));
    }

    public function test_location_search_reports_unavailable_service(): void
    {
        Http::fake(['https://nominatim.test/*' => Http::response(null, 503)]);

        $this->actingAs($this->deptAdmin)->getJson(route('hrms.kendaraan.lokasi', ['q' => 'Cikarang']))
            ->assertStatus(503)
            ->assertJson(['pesan' => 'Layanan peta sedang tidak bisa dihubungi. Isi jarak secara manual.']);
    }

    public function test_borrower_options_only_list_own_department_but_passengers_list_everyone(): void
    {
        $this->actingAs($this->deptAdmin)->getJson(route('hrms.kendaraan.karyawan-options', ['untuk' => 'peminjam']))
            ->assertOk()
            ->assertExactJson([['id' => $this->andi->id, 'nama' => 'Andi PSD', 'info' => '0001 · PSD']]);

        $this->actingAs($this->deptAdmin)->getJson(route('hrms.kendaraan.karyawan-options'))
            ->assertOk()
            ->assertJsonCount(3);
    }

    public function test_department_admin_cannot_borrow_for_other_department_employee(): void
    {
        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.store'), $this->pengajuan(['peminjam_id' => $this->budi->id]))
            ->assertSessionHasErrorsIn('pengajuan', ['peminjam_id' => 'Peminjam harus karyawan departemen Anda.']);

        $this->assertDatabaseCount('peminjaman_kendaraans', 0);
    }

    public function test_return_time_must_be_after_departure(): void
    {
        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.store'), $this->pengajuan([
            'jam_keluar_rencana' => '2026-12-04T15:00',
            'jam_kembali_rencana' => '2026-12-04T09:00',
        ]))->assertSessionHasErrorsIn('pengajuan', ['jam_kembali_rencana' => 'Jam kembali harus setelah jam keluar.']);
    }

    public function test_department_admin_only_sees_own_department_requests(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_HRD, ['kode' => 'KDR-PSD']);
        $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_HRD, ['kode' => 'KDR-PWD', 'department_id' => $this->budi->department_id, 'peminjam_id' => $this->budi->id]);

        $this->actingAs($this->deptAdmin)->get(route('hrms.kendaraan.index'))
            ->assertOk()
            ->assertSee('KDR-PSD')
            ->assertDontSee('KDR-PWD');
    }

    public function test_only_hrms_admin_approves_and_status_moves_to_waiting_vehicle(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_HRD);

        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.approve', $peminjaman))->assertForbidden();

        $this->actingAs($this->hrmsAdmin)->post(route('hrms.kendaraan.approve', $peminjaman))->assertRedirect();

        $peminjaman->refresh();
        $this->assertSame(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, $peminjaman->status);
        $this->assertSame($this->hrmsAdmin->id, $peminjaman->approved_by);
    }

    public function test_driver_admin_assigns_car_and_status_becomes_in_use(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN);

        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.assign', $peminjaman), ['mobil_id' => $this->mobil->id])->assertRedirect();

        $peminjaman->refresh();
        $this->assertSame(PeminjamanKendaraan::STATUS_DIPAKAI, $peminjaman->status);
        $this->assertSame($this->mobil->id, $peminjaman->mobil_id);
        $this->assertSame($this->driverAdmin->id, $peminjaman->assigned_by);
    }

    public function test_inactive_car_cannot_be_assigned(): void
    {
        $this->mobil->update(['is_active' => false]);
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN);

        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.assign', $peminjaman), ['mobil_id' => $this->mobil->id])
            ->assertSessionHasErrorsIn('assign', ['mobil_id' => 'Mobil tidak ditemukan atau sudah tidak aktif.']);

        $this->assertSame(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, $peminjaman->fresh()->status);
    }

    public function test_car_in_use_cannot_be_assigned_again(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['kode' => 'KDR-LAMA', 'mobil_id' => $this->mobil->id]);
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN);

        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.assign', $peminjaman), ['mobil_id' => $this->mobil->id])
            ->assertSessionHasErrorsIn('assign', ['mobil_id' => 'Mobil ini sedang dipinjam (KDR-LAMA). Pilih mobil lain.']);

        $this->assertSame(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, $peminjaman->fresh()->status);
    }

    public function test_car_picker_marks_car_in_use_as_disabled(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['kode' => 'KDR-LAMA', 'mobil_id' => $this->mobil->id]);
        $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN);

        $this->actingAs($this->driverAdmin)->get(route('hrms.kendaraan.index'))
            ->assertOk()
            ->assertSee('<option value="'.$this->mobil->id.'" disabled', false)
            ->assertSee('SEDANG DIPINJAM (KDR-LAMA');
    }

    public function test_scanning_car_qr_records_actual_departure_then_return_closes(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['mobil_id' => $this->mobil->id]);

        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-INNOVA'])
            ->assertOk()
            ->assertJson(['ok' => true, 'arah' => 'keluar', 'detail' => ['kode' => $peminjaman->kode, 'mobil' => 'Toyota Innova · B 1234 XYZ', 'pemilik' => 'Maman Manager']]);

        $peminjaman->refresh();
        $this->assertEquals(now(), $peminjaman->jam_keluar_aktual);
        $this->assertSame(PeminjamanKendaraan::STATUS_DIPAKAI, $peminjaman->status);

        $this->travel(5)->hours();

        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-INNOVA'])
            ->assertOk()
            ->assertJson(['ok' => true, 'arah' => 'masuk']);

        $peminjaman->refresh();
        $this->assertSame(PeminjamanKendaraan::STATUS_SELESAI, $peminjaman->status);
        $this->assertEquals(now(), $peminjaman->jam_kembali_aktual);
        $this->assertSame('scan', $peminjaman->close_via);
        $this->assertSame($this->security->id, $peminjaman->closed_by);
    }

    public function test_typed_plate_number_works_like_qr(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['mobil_id' => $this->mobil->id]);

        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'b1234xyz'])
            ->assertOk()
            ->assertJson(['ok' => true, 'arah' => 'keluar']);

        $this->assertNotNull($peminjaman->fresh()->jam_keluar_aktual);
    }

    public function test_double_scan_right_after_departure_does_not_close(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['mobil_id' => $this->mobil->id, 'jam_keluar_aktual' => now()]);

        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-INNOVA'])
            ->assertUnprocessable()
            ->assertJson(['ok' => false]);

        $this->assertSame(PeminjamanKendaraan::STATUS_DIPAKAI, $peminjaman->fresh()->status);
    }

    public function test_scanning_car_that_is_not_borrowed_says_it_is_not_on_andon(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_SELESAI, ['mobil_id' => $this->mobil->id]);

        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-INNOVA'])
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'pesan' => 'Mobil Toyota Innova · B 1234 XYZ tidak ada di andon: tidak sedang dipinjam / belum diserahkan Admin Driver.']);
    }

    public function test_scanning_unknown_qr_is_rejected(): void
    {
        $this->actingAs($this->security)->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-NGASAL'])
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'pesan' => 'QR / plat MBL-NGASAL tidak terdaftar di master mobil.']);
    }

    public function test_gate_scan_works_without_login(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['mobil_id' => $this->mobil->id]);

        $this->get(route('kendaraan.scan'))->assertOk()->assertSee('SCAN GERBANG');
        $this->postJson(route('kendaraan.scan.store'), ['kode' => 'MBL-INNOVA'])
            ->assertOk()
            ->assertJson(['ok' => true, 'arah' => 'keluar']);

        $peminjaman->refresh();
        $this->assertNotNull($peminjaman->jam_keluar_aktual);
        $this->assertNull($peminjaman->scan_keluar_by);

        // Scan tadi langsung muncul di "Data scan terakhir".
        $this->get(route('kendaraan.scan'))->assertOk()->assertSeeInOrder(['Data scan terakhir', 'B 1234 XYZ', 'KELUAR']);
    }

    public function test_andon_is_public_and_shows_cars_in_use_with_last_scan(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['mobil_id' => $this->mobil->id, 'jam_keluar_aktual' => now()]);

        $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, ['tujuan' => 'Sudah Approve HRD']);
        $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_HRD, ['tujuan' => 'Belum Approve HRD']);

        $this->get(route('kendaraan.andon'))->assertOk()->assertSee('MONITORING KENDARAAN')->assertSee('B 1234 XYZ')->assertSee('RECENT SCAN')
            ->assertSee(['Sudah Approve HRD', 'MENUNGGU MOBIL'])
            ->assertDontSee('Belum Approve HRD');
        $this->get(route('kendaraan.andon.rows'))->assertOk()->assertSee('B 1234 XYZ')->assertSee('id="recent"', false);
    }

    public function test_driver_admin_registers_car_with_qr_code_and_tidy_plate(): void
    {
        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.mobil.store'), [
            'no_polisi' => ' b  9999   abc ',
            'merek' => 'Honda CR-V',
            'pemilik_id' => $this->manager->id,
        ])->assertRedirect();

        $mobil = Mobil::where('merek', 'Honda CR-V')->sole();
        $this->assertSame('B 9999 ABC', $mobil->no_polisi);
        $this->assertStringStartsWith('MBL-', $mobil->kode);
        $this->assertTrue($mobil->is_active);
    }

    public function test_car_owner_must_be_manager_or_above(): void
    {
        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.mobil.store'), [
            'no_polisi' => 'B 9999 ABC',
            'merek' => 'Honda CR-V',
            'pemilik_id' => $this->budi->id,
        ])->assertSessionHasErrorsIn('mobil', ['pemilik_id' => 'Pemilik harus karyawan jabatan Asst. Manager ke atas.']);
    }

    public function test_deleting_car_with_history_only_deactivates_it(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_SELESAI, ['mobil_id' => $this->mobil->id]);

        $this->actingAs($this->driverAdmin)->delete(route('hrms.kendaraan.mobil.destroy', $this->mobil))->assertRedirect();

        $this->assertFalse($this->mobil->fresh()->is_active);
    }

    public function test_department_admin_cannot_manage_cars(): void
    {
        $this->actingAs($this->deptAdmin)->get(route('hrms.kendaraan.mobil.index'))->assertForbidden();
    }

    public function test_qr_sticker_page_shows_car(): void
    {
        $this->actingAs($this->driverAdmin)->get(route('hrms.kendaraan.mobil.qr', ['mobil' => $this->mobil->id]))
            ->assertOk()
            ->assertSee('B 1234 XYZ')
            ->assertSee('<svg', false);
    }

    public function test_manual_close_uses_planned_times_for_missing_actuals(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI);

        $this->actingAs($this->driverAdmin)->post(route('hrms.kendaraan.close', $peminjaman))->assertRedirect();

        $peminjaman->refresh();
        $this->assertSame(PeminjamanKendaraan::STATUS_SELESAI, $peminjaman->status);
        $this->assertSame('2026-12-04 09:00:00', $peminjaman->jam_keluar_aktual->toDateTimeString());
        $this->assertSame('2026-12-04 15:00:00', $peminjaman->jam_kembali_aktual->toDateTimeString());
        $this->assertSame('manual', $peminjaman->close_via);
    }

    public function test_manual_close_keeps_scanned_departure(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI, ['jam_keluar_aktual' => '2026-12-04 09:20:00']);

        $this->actingAs($this->hrmsAdmin)->post(route('hrms.kendaraan.close', $peminjaman))->assertRedirect();

        $this->assertSame('2026-12-04 09:20:00', $peminjaman->fresh()->jam_keluar_aktual->toDateTimeString());
    }

    public function test_security_cannot_close_manually(): void
    {
        $peminjaman = $this->peminjaman(PeminjamanKendaraan::STATUS_DIPAKAI);

        $this->actingAs($this->security)->post(route('hrms.kendaraan.close', $peminjaman))->assertForbidden();
    }

    public function test_closed_request_moves_to_history(): void
    {
        $this->peminjaman(PeminjamanKendaraan::STATUS_SELESAI, ['kode' => 'KDR-SELESAI']);

        $this->actingAs($this->hrmsAdmin)->get(route('hrms.kendaraan.index'))->assertDontSee('KDR-SELESAI');
        $this->actingAs($this->hrmsAdmin)->get(route('hrms.kendaraan.history'))->assertSee('KDR-SELESAI');
    }

    public function test_security_lands_on_scan_page(): void
    {
        $this->actingAs($this->security)->get(route('hrms.dashboard'))->assertRedirect(route('kendaraan.scan'));
    }

    public function test_department_admin_cancels_only_while_waiting_for_hrd(): void
    {
        $menunggu = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_HRD);
        $disetujui = $this->peminjaman(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN);

        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.cancel', $menunggu))->assertRedirect();
        $this->actingAs($this->deptAdmin)->post(route('hrms.kendaraan.cancel', $disetujui))->assertSessionHas('error');

        $this->assertSame(PeminjamanKendaraan::STATUS_DIBATALKAN, $menunggu->fresh()->status);
        $this->assertSame(PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, $disetujui->fresh()->status);
    }
}
