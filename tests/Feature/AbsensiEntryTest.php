<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\Department;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\LaporanShiftGrup;
use App\Modules\Hrms\Models\ShiftRotasi;
use Database\Seeders\ApplicationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AbsensiEntryTest extends TestCase
{
    use RefreshDatabase;

    private Department $psd;

    private Karyawan $andi;

    private Karyawan $budi;

    private User $deptAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-15 09:00:00');
        $this->seed(ApplicationSeeder::class);
        $this->psd = Department::create(['name' => 'PSD']);
        $pwd = Department::create(['name' => 'PWD']);
        $this->andi = Karyawan::create(['nik' => '0001', 'nama' => 'Andi PSD', 'department_id' => $this->psd->id, 'jenis_kelamin' => 'Laki-laki', 'status' => 'Tetap', 'group' => 'A']);
        $this->budi = Karyawan::create(['nik' => '0002', 'nama' => 'Budi PWD', 'department_id' => $pwd->id, 'jenis_kelamin' => 'Laki-laki', 'status' => 'Tetap', 'group' => 'NS']);
        $this->deptAdmin = User::factory()->create();
        $this->deptAdmin->assignRole('hrms', 'dept_admin', $this->psd->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_department_admin_gets_crud_table_instead_of_matrix(): void
    {
        Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-15', 'kode' => 'S', 'keterangan' => 'Demam']);

        $this->actingAs($this->deptAdmin)->get('/hrms/absensi')
            ->assertOk()
            ->assertSee('+ Tambah Absensi')
            ->assertSee('Demam')
            ->assertDontSee('id="abs-table"', false);
    }

    public function test_store_range_skips_weekend_and_dates_that_already_have_data(): void
    {
        Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-16', 'kode' => 'S']);

        // 16 Okt (Jumat) s/d 19 Okt (Senin): 17 Okt (Sabtu) & 18 Okt (Minggu) dilewati,
        // 16 Okt sudah ada datanya jadi tidak ditimpa (mengubah data lama perlu approval HRD).
        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), [
            'karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-16', 'sampai' => '2026-10-19', 'kode' => 'CT', 'keterangan' => 'Cuti pulang kampung',
        ])->assertRedirect(route('hrms.absensi.index', ['tanggal' => '2026-10-16']));

        $this->assertSame(['2026-10-16' => 'S', '2026-10-19' => 'CT'],
            Absensi::orderBy('tanggal')->get()->mapWithKeys(fn ($a) => [$a->tanggal->toDateString() => $a->kode])->all());
    }

    public function test_hrms_admin_store_range_overwrites_existing(): void
    {
        Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-16', 'kode' => 'S']);
        $admin = User::factory()->create();
        $admin->assignRole('hrms', 'admin');

        $this->actingAs($admin)->post(route('hrms.absensi.entries.store'), [
            'karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-16', 'sampai' => '2026-10-19', 'kode' => 'CT',
        ])->assertRedirect();

        $this->assertSame(2, Absensi::where('kode', 'CT')->count());
    }

    public function test_weekend_date_is_rejected(): void
    {
        $absensi = Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-16', 'kode' => 'S']);

        // 17 Okt 2026 = Sabtu, 18 Okt 2026 = Minggu.
        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), ['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-17', 'kode' => 'I'])
            ->assertSessionHasErrors('tanggal');
        $this->actingAs($this->deptAdmin)->put(route('hrms.absensi.entries.update', $absensi), ['tanggal' => '2026-10-18', 'kode' => 'I'])
            ->assertSessionHasErrors('tanggal');

        $this->assertSame(1, Absensi::count());
        $this->assertSame('2026-10-16', $absensi->fresh()->tanggal->toDateString());
    }

    public function test_minggu_malam_yang_masuk_bisa_diisi_untuk_grup_shift_malam_saja(): void
    {
        // Senin 19 Okt memakai Minggu malam 18 Okt; grup malamnya B (pergantian mulai Jumat malam).
        ShiftRotasi::create(['tanggal_mulai' => '2026-10-12', 'grup_pagi' => 'B']);
        LaporanShiftGrup::create(['tanggal' => '2026-10-19', 'malam_minggu' => true]);
        $this->andi->update(['group' => 'B']);
        $citra = Karyawan::create(['nik' => '0003', 'nama' => 'Citra PSD', 'department_id' => $this->psd->id, 'jenis_kelamin' => 'Perempuan', 'status' => 'Tetap', 'group' => 'A']);

        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), ['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-18', 'kode' => 'S'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), ['karyawan_id' => $citra->id, 'tanggal' => '2026-10-18', 'kode' => 'S'])
            ->assertSessionHasErrors('tanggal');
        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), ['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-17', 'kode' => 'S'])
            ->assertSessionHasErrors('tanggal');

        $this->assertSame([[$this->andi->id, '2026-10-18']],
            Absensi::get()->map(fn (Absensi $absensi) => [$absensi->karyawan_id, $absensi->tanggal->toDateString()])->all());
    }

    public function test_alasan_lain_lain_requires_keterangan(): void
    {
        $payload = ['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-15', 'kode' => 'I', 'pilihan_alasan' => 'Lain-lain'];

        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), $payload)
            ->assertSessionHasErrors(['keterangan' => 'Keterangan wajib diisi kalau alasan "Lain-lain".']);
        $this->assertSame(0, Absensi::count());

        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), [...$payload, 'keterangan' => 'Antar anak ke rumah sakit'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Antar anak ke rumah sakit', Absensi::sole()->keterangan);
    }

    public function test_hrms_admin_updates_and_deletes_directly(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('hrms', 'admin');
        $absensi = Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-15', 'kode' => 'S']);
        Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-14', 'kode' => 'I']);

        $this->actingAs($admin)->put(route('hrms.absensi.entries.update', $absensi), ['tanggal' => '2026-10-15', 'kode' => 'SD', 'keterangan' => 'Surat dokter'])
            ->assertRedirect();
        $this->assertSame('SD', $absensi->fresh()->kode);

        // Pindah ke tanggal yang sudah terisi ditolak.
        $this->actingAs($admin)->put(route('hrms.absensi.entries.update', $absensi), ['tanggal' => '2026-10-14', 'kode' => 'SD'])
            ->assertSessionHasErrors('tanggal');

        $this->actingAs($admin)->delete(route('hrms.absensi.entries.destroy', $absensi))->assertRedirect();
        $this->assertModelMissing($absensi);
    }

    public function test_department_admin_cannot_touch_other_department(): void
    {
        $lain = Absensi::create(['karyawan_id' => $this->budi->id, 'tanggal' => '2026-10-15', 'kode' => 'S']);

        $this->actingAs($this->deptAdmin)->post(route('hrms.absensi.entries.store'), ['karyawan_id' => $this->budi->id, 'tanggal' => '2026-10-15', 'kode' => 'I'])->assertForbidden();
        $this->actingAs($this->deptAdmin)->put(route('hrms.absensi.entries.update', $lain), ['tanggal' => '2026-10-15', 'kode' => 'I'])->assertForbidden();
        $this->actingAs($this->deptAdmin)->delete(route('hrms.absensi.entries.destroy', $lain))->assertForbidden();
        $this->assertSame('S', $lain->fresh()->kode);
    }

    public function test_hrms_admin_matrix_marks_present_days_green(): void
    {
        Absensi::create(['karyawan_id' => $this->andi->id, 'tanggal' => '2026-10-14', 'kode' => 'S']);
        $admin = User::factory()->create();
        $admin->assignRole('hrms', 'admin');

        $html = $this->actingAs($admin)->get('/hrms/absensi')->assertOk()->getContent();

        // Hari kerja s/d hari ini yang kosong = hijau; tanggal yang ada kodenya, Sabtu/Minggu, dan hari depan tidak.
        $this->assertMatchesRegularExpression('/class="cell editable present"\s+data-day="15"/', $html);
        $this->assertDoesNotMatchRegularExpression('/present"\s+data-day="14"[^>]*data-kode="S"/', $html);
        $this->assertDoesNotMatchRegularExpression('/present"\s+data-day="10"/', $html); // Sabtu
        $this->assertDoesNotMatchRegularExpression('/present"\s+data-day="11"/', $html); // Minggu
        $this->assertDoesNotMatchRegularExpression('/present"\s+data-day="16"/', $html); // besok
    }
}
