<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\Mobil;
use App\Modules\Hrms\Models\PeminjamanKendaraan;
use App\Modules\Hrms\Support\EstimasiRute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Menu Kendaraan: pengajuan peminjaman oleh Admin Departemen, approval Admin HRMS,
 * penyerahan mobil & close oleh Admin HRMS / Admin Driver. Scan gerbang Security ada di KendaraanAndonController.
 */
class PeminjamanKendaraanController extends Controller
{
    /** Batas daftar karyawan per buka / ketikan di pilihan Peminjam & Penumpang. */
    private const SEARCH_LIMIT = 50;

    /**
     * Daftar pengajuan yang masih berjalan (menunggu HRD, menunggu kendaraan, sedang dipakai).
     */
    public function index(Request $request): View
    {
        Gate::authorize('kendaraan');

        return $this->daftar($request, PeminjamanKendaraan::STATUS_AKTIF, 'hrms.kendaraan.index', false);
    }

    /**
     * History: peminjaman selesai, ditolak, dan dibatalkan.
     */
    public function history(Request $request): View
    {
        Gate::authorize('kendaraan');

        return $this->daftar($request, [PeminjamanKendaraan::STATUS_SELESAI, PeminjamanKendaraan::STATUS_DITOLAK, PeminjamanKendaraan::STATUS_DIBATALKAN], 'hrms.kendaraan.history', true);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('kendaraan-ajukan');
        $user = $request->user();

        $data = $request->validateWithBag('pengajuan', [
            'peminjam_id' => ['required', 'integer', Rule::exists('karyawans', 'id')],
            'no_telp' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'penumpang_ids' => ['nullable', 'array'],
            'penumpang_ids.*' => ['integer', 'distinct', Rule::exists('karyawans', 'id')],
            'tujuan' => ['required', 'string', 'max:255'],
            'tujuan_lat' => ['nullable', 'required_with:tujuan_lng', 'numeric', 'between:-90,90'],
            'tujuan_lng' => ['nullable', 'required_with:tujuan_lat', 'numeric', 'between:-180,180'],
            'jarak_manual' => ['nullable', 'required_without:tujuan_lat', 'numeric', 'min:0.1', 'max:5000'],
            'keperluan' => ['nullable', 'string', 'max:255'],
            'jam_keluar_rencana' => ['required', 'date'],
            'jam_kembali_rencana' => ['required', 'date', 'after:jam_keluar_rencana'],
        ], [
            'no_telp.regex' => __('No. telp hanya boleh berisi angka, spasi, +, -, dan tanda kurung.'),
            'jam_kembali_rencana.after' => __('Jam kembali harus setelah jam keluar.'),
            'jarak_manual.required_without' => __('Pilih lokasi dari hasil pencarian, atau isi perkiraan jarak secara manual.'),
        ], [
            'peminjam_id' => __('peminjam'),
            'no_telp' => __('no. telp peminjam'),
            'penumpang_ids' => __('penumpang'),
            'tujuan' => __('tujuan'),
            'jarak_manual' => __('jarak'),
            'jam_keluar_rencana' => __('jam keluar'),
            'jam_kembali_rencana' => __('jam kembali'),
        ]);

        $peminjam = Karyawan::query()->visibleTo($user)->find($data['peminjam_id']);
        if (! $peminjam) {
            return back()->withInput()->withErrors(['peminjam_id' => __('Peminjam harus karyawan departemen Anda.')], 'pengajuan');
        }

        // Jarak dihitung ulang di server dari koordinat (tidak percaya angka dari browser); tanpa koordinat = jarak manual.
        $punyaKoordinat = isset($data['tujuan_lat'], $data['tujuan_lng']) && EstimasiRute::asalTersedia();
        if (! $punyaKoordinat && ! isset($data['jarak_manual'])) {
            return back()->withInput()->withErrors(['jarak_manual' => __('Lokasi pabrik belum diatur, isi perkiraan jarak secara manual.')], 'pengajuan');
        }
        $jarak = $punyaKoordinat
            ? EstimasiRute::jarakDariPabrik((float) $data['tujuan_lat'], (float) $data['tujuan_lng'])
            : ['jarak_km' => (float) $data['jarak_manual'], 'sumber' => EstimasiRute::SUMBER_MANUAL];

        $penumpangIds = collect($data['penumpang_ids'] ?? [])->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === $peminjam->id)->unique()->values();

        DB::transaction(function () use ($data, $user, $peminjam, $punyaKoordinat, $jarak, $penumpangIds) {
            $peminjaman = PeminjamanKendaraan::create([
                'kode' => PeminjamanKendaraan::kodeBaru(),
                'department_id' => $peminjam->department_id,
                'peminjam_id' => $peminjam->id,
                'no_telp' => trim($data['no_telp']),
                'tujuan' => trim($data['tujuan']),
                'tujuan_lat' => $punyaKoordinat ? $data['tujuan_lat'] : null,
                'tujuan_lng' => $punyaKoordinat ? $data['tujuan_lng'] : null,
                'keperluan' => $data['keperluan'] ?? null,
                ...PeminjamanKendaraan::estimasi($jarak['jarak_km']),
                'sumber_jarak' => $jarak['sumber'],
                'jam_keluar_rencana' => $data['jam_keluar_rencana'],
                'jam_kembali_rencana' => $data['jam_kembali_rencana'],
                'status' => PeminjamanKendaraan::STATUS_MENUNGGU_HRD,
                'created_by' => $user->id,
            ]);
            $peminjaman->penumpang()->sync($penumpangIds->all());
        });

        return redirect()->route('hrms.kendaraan.index')->with('status', __('Pengajuan kendaraan :nama dikirim ke Admin HRMS.', ['nama' => $peminjam->nama]));
    }

    /**
     * Admin Departemen membatalkan pengajuan yang belum di-approve HRD.
     */
    public function cancel(Request $request, PeminjamanKendaraan $peminjaman): RedirectResponse
    {
        Gate::authorize('kendaraan-ajukan');
        $this->ensureVisible($request, $peminjaman);

        if ($peminjaman->status !== PeminjamanKendaraan::STATUS_MENUNGGU_HRD) {
            return back()->with('error', __('Pengajuan hanya bisa dibatalkan selama menunggu approval HRD.'));
        }

        $peminjaman->update(['status' => PeminjamanKendaraan::STATUS_DIBATALKAN, 'closed_by' => $request->user()->id, 'closed_at' => now()]);

        return back()->with('status', __('Pengajuan :kode dibatalkan.', ['kode' => $peminjaman->kode]));
    }

    public function approve(Request $request, PeminjamanKendaraan $peminjaman): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        return $this->decide($request, $peminjaman, PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, 'Pengajuan :kode disetujui, menunggu ketersediaan kendaraan.');
    }

    public function reject(Request $request, PeminjamanKendaraan $peminjaman): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        return $this->decide($request, $peminjaman, PeminjamanKendaraan::STATUS_DITOLAK, 'Pengajuan :kode ditolak.');
    }

    /**
     * Admin HRMS / Admin Driver memilih mobil (dari master mobil) yang dipinjamkan.
     * Mobil yang sedang dipakai peminjaman lain tidak bisa dipilih.
     */
    public function assign(Request $request, PeminjamanKendaraan $peminjaman): RedirectResponse
    {
        Gate::authorize('kendaraan-armada');

        $data = $request->validateWithBag('assign', [
            'mobil_id' => ['required', 'integer', Rule::exists('mobils', 'id')->where('is_active', true)],
        ], [
            'mobil_id.exists' => __('Mobil tidak ditemukan atau sudah tidak aktif.'),
        ], [
            'mobil_id' => __('mobil'),
        ]);

        $hasil = DB::transaction(function () use ($peminjaman, $data, $request) {
            $peminjaman = PeminjamanKendaraan::whereKey($peminjaman->id)->lockForUpdate()->first();

            if ($peminjaman->status !== PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN) {
                return __('Peminjaman ini tidak sedang menunggu kendaraan.');
            }

            $dipakai = PeminjamanKendaraan::where('status', PeminjamanKendaraan::STATUS_DIPAKAI)
                ->where('mobil_id', $data['mobil_id'])
                ->lockForUpdate()
                ->first();
            if ($dipakai) {
                return __('Mobil ini sedang dipinjam (:kode). Pilih mobil lain.', ['kode' => $dipakai->kode]);
            }

            $peminjaman->update([
                'mobil_id' => $data['mobil_id'],
                'status' => PeminjamanKendaraan::STATUS_DIPAKAI,
                'assigned_by' => $request->user()->id,
                'assigned_at' => now(),
            ]);

            return null;
        });

        if ($hasil !== null) {
            return back()->withErrors(['mobil_id' => $hasil], 'assign');
        }

        return back()->with('status', __('Mobil diserahkan untuk :kode, status menjadi sedang dipakai.', ['kode' => $peminjaman->kode]));
    }

    /**
     * Close manual oleh Admin HRMS / Admin Driver. Waktu aktual yang belum ter-scan diisi waktu rencana.
     */
    public function close(Request $request, PeminjamanKendaraan $peminjaman): RedirectResponse
    {
        Gate::authorize('kendaraan-armada');

        if ($peminjaman->status !== PeminjamanKendaraan::STATUS_DIPAKAI) {
            return back()->with('error', __('Hanya peminjaman yang sedang dipakai yang bisa di-close.'));
        }

        $peminjaman->update([
            'jam_keluar_aktual' => $peminjaman->jam_keluar_aktual ?? $peminjaman->jam_keluar_rencana,
            'jam_kembali_aktual' => $peminjaman->jam_kembali_aktual ?? $peminjaman->jam_kembali_rencana,
            'status' => PeminjamanKendaraan::STATUS_SELESAI,
            'closed_by' => $request->user()->id,
            'closed_at' => now(),
            'close_via' => 'manual',
        ]);

        return back()->with('status', __('Peminjaman :kode di-close dan masuk History.', ['kode' => $peminjaman->kode]));
    }

    /**
     * Cari lokasi tujuan (OpenStreetMap) dari form pengajuan.
     */
    public function lokasi(Request $request): JsonResponse
    {
        Gate::authorize('kendaraan-ajukan');

        $query = $request->validate(['q' => ['required', 'string', 'min:3', 'max:150']])['q'];
        $hasil = EstimasiRute::cari($query);

        if ($hasil === null) {
            return response()->json(['pesan' => __('Layanan peta sedang tidak bisa dihubungi. Isi jarak secara manual.')], 503);
        }

        return response()->json($hasil);
    }

    /**
     * Estimasi jarak pulang-pergi & BBM dari pabrik ke titik tujuan yang dipilih.
     */
    public function estimasi(Request $request): JsonResponse
    {
        Gate::authorize('kendaraan-ajukan');

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if (! EstimasiRute::asalTersedia()) {
            return response()->json(['pesan' => __('Lokasi pabrik belum diatur (KENDARAAN_ASAL_LAT / KENDARAAN_ASAL_LNG). Isi jarak secara manual.')], 503);
        }

        $jarak = EstimasiRute::jarakDariPabrik((float) $data['lat'], (float) $data['lng']);

        return response()->json([...PeminjamanKendaraan::estimasi($jarak['jarak_km']), 'sumber' => $jarak['sumber']]);
    }

    /**
     * Daftar / pencarian karyawan untuk pilihan Peminjam (?untuk=peminjam: hanya departemen user) dan Penumpang (semua departemen).
     */
    public function karyawanOptions(Request $request): JsonResponse
    {
        Gate::authorize('kendaraan-ajukan');

        $search = trim((string) $request->query('q'));
        $like = addcslashes($search, '%_\\');
        $exclude = collect(explode(',', (string) $request->query('exclude')))->filter(fn ($id) => ctype_digit($id))->all();

        $karyawans = Karyawan::query()
            ->with('department:id,name')
            ->when($request->query('untuk') === 'peminjam', fn ($query) => $query->visibleTo($request->user()))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('nama', 'like', "%{$like}%")
                ->orWhere('nik', 'like', "{$like}%")))
            ->whereNotIn('id', $exclude)
            ->orderBy('nama')
            ->limit(self::SEARCH_LIMIT)
            ->get(['id', 'nik', 'nama', 'department_id']);

        return response()->json($karyawans->map(fn (Karyawan $karyawan) => [
            'id' => $karyawan->id,
            'nama' => $karyawan->nama,
            'info' => $karyawan->nik.' · '.($karyawan->department?->name ?? '-'),
        ]));
    }

    /**
     * @param  list<string>  $statuses
     */
    private function daftar(Request $request, array $statuses, string $routeName, bool $isHistory): View
    {
        $user = $request->user();
        $status = (string) $request->query('status', '');
        $status = in_array($status, $statuses, true) ? $status : '';
        $search = trim((string) $request->query('q'));
        $like = addcslashes($search, '%_\\');

        $base = PeminjamanKendaraan::query()->visibleTo($user)->whereIn('status', $statuses);

        $peminjamans = (clone $base)
            ->with(['peminjam', 'penumpang', 'department', 'mobil.pemilik', 'creator', 'approver', 'assigner', 'closer'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('kode', 'like', "%{$like}%")
                ->orWhere('tujuan', 'like', "%{$like}%")
                ->orWhereHas('peminjam', fn ($query) => $query->where('nama', 'like', "%{$like}%")->orWhere('nik', 'like', "{$like}%"))))
            ->when($isHistory, fn ($query) => $query->latest('updated_at'), fn ($query) => $query->orderBy('jam_keluar_rencana'))
            ->paginate(25)
            ->withQueryString();

        $canAjukan = Gate::allows('kendaraan-ajukan');
        $canArmada = Gate::allows('kendaraan-armada');

        return view('hrms.kendaraan.index', [
            'peminjamans' => $peminjamans,
            'statuses' => $statuses,
            'status' => $status,
            'search' => $search,
            'routeName' => $routeName,
            'isHistory' => $isHistory,
            'statusCounts' => (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'canAjukan' => $canAjukan,
            'canApprove' => Gate::allows('manage-module', 'hrms'),
            'canArmada' => $canArmada,
            'oldPeminjam' => $this->pilihanLama([$request->old('peminjam_id')]),
            'oldPenumpang' => $this->pilihanLama((array) $request->old('penumpang_ids', [])),
            'asalTersedia' => EstimasiRute::asalTersedia(),
            'mobils' => $canArmada && ! $isHistory ? $this->mobilOptions() : collect(),
        ]);
    }

    /**
     * Karyawan yang tadi dipilih (validasi gagal), untuk mengisi ulang pilihan Peminjam / Penumpang.
     *
     * @param  array<int, mixed>  $ids
     * @return list<array{id: int, nama: string, info: string}>
     */
    private function pilihanLama(array $ids): array
    {
        $ids = array_values(array_filter($ids, fn ($id) => is_numeric($id)));

        return $ids === [] ? [] : Karyawan::with('department:id,name')->whereKey($ids)->orderBy('nama')->get()
            ->map(fn (Karyawan $karyawan) => ['id' => $karyawan->id, 'nama' => $karyawan->nama, 'info' => $karyawan->nik.' · '.($karyawan->department?->name ?? '-')])
            ->all();
    }

    /**
     * Mobil aktif yang bisa dipinjamkan beserta peminjaman yang sedang memakainya.
     *
     * @return Collection<int, Mobil>
     */
    private function mobilOptions(): Collection
    {
        return Mobil::active()->with(['pemilik:id,nama,jabatan', 'peminjamanAktif.peminjam:id,nama'])->orderBy('merek')->orderBy('no_polisi')->get();
    }

    private function decide(Request $request, PeminjamanKendaraan $peminjaman, string $status, string $pesan): RedirectResponse
    {
        $catatan = $request->validate([
            'catatan_review' => ['nullable', 'string', 'max:255'],
        ])['catatan_review'] ?? null;

        if ($peminjaman->status !== PeminjamanKendaraan::STATUS_MENUNGGU_HRD) {
            return back()->with('error', __('Pengajuan ini sudah diputuskan sebelumnya.'));
        }

        $peminjaman->update([
            'status' => $status,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'catatan_review' => $catatan,
        ]);

        return back()->with('status', __($pesan, ['kode' => $peminjaman->kode]));
    }

    private function ensureVisible(Request $request, PeminjamanKendaraan $peminjaman): void
    {
        abort_unless(PeminjamanKendaraan::query()->visibleTo($request->user())->whereKey($peminjaman->id)->exists(), 403);
    }
}
