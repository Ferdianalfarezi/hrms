<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Karyawan;
use App\Modules\Hrms\Models\Mobil;
use App\Modules\Hrms\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Master mobil (Admin HRMS / Admin Driver): plat, merek, pemilik, dan stiker QR statis yang ditempel di mobil.
 */
class MobilController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('kendaraan-armada');

        $search = trim((string) $request->query('q'));
        $like = addcslashes($search, '%_\\');

        return view('hrms.kendaraan.mobil', [
            'mobils' => Mobil::query()
                ->with(['pemilik.department', 'peminjamanAktif'])
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->where('no_polisi', 'like', "%{$like}%")
                    ->orWhere('merek', 'like', "%{$like}%")
                    ->orWhere('kode', 'like', "%{$like}%")
                    ->orWhereHas('pemilik', fn ($query) => $query->where('nama', 'like', "%{$like}%"))))
                ->orderByDesc('is_active')
                ->orderBy('merek')
                ->orderBy('no_polisi')
                ->paginate(50)
                ->withQueryString(),
            'search' => $search,
            'pemilikOptions' => Karyawan::whereIn('jabatan', Karyawan::jabatanBebasAbsenMesin())->orderBy('nama')->get(['id', 'nik', 'nama', 'jabatan']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('kendaraan-armada');

        $mobil = Mobil::create([...$this->validated($request), 'kode' => Mobil::kodeBaru()]);

        return back()->with('status', __('Mobil :mobil ditambahkan. Cetak QR-nya lalu tempel di mobil.', ['mobil' => $mobil->label()]));
    }

    public function update(Request $request, Mobil $mobil): RedirectResponse
    {
        Gate::authorize('kendaraan-armada');

        $mobil->update($this->validated($request, $mobil));

        return back()->with('status', __('Mobil :mobil diperbarui.', ['mobil' => $mobil->label()]));
    }

    /**
     * Mobil yang pernah dipinjam tidak dihapus (riwayat tetap utuh), cukup dinonaktifkan.
     */
    public function destroy(Mobil $mobil): RedirectResponse
    {
        Gate::authorize('kendaraan-armada');

        if ($mobil->peminjamanAktif()->exists()) {
            return back()->with('error', __('Mobil :mobil sedang dipinjam, tidak bisa dihapus.', ['mobil' => $mobil->label()]));
        }

        if ($mobil->peminjamans()->exists()) {
            $mobil->update(['is_active' => false]);

            return back()->with('status', __('Mobil :mobil punya riwayat peminjaman, jadi dinonaktifkan (tidak dihapus).', ['mobil' => $mobil->label()]));
        }

        $mobil->delete();

        return back()->with('status', __('Mobil :mobil dihapus.', ['mobil' => $mobil->label()]));
    }

    /**
     * Halaman cetak stiker QR: satu mobil (?mobil=id) atau semua mobil aktif.
     */
    public function qr(Request $request): View
    {
        Gate::authorize('kendaraan-armada');

        $mobils = Mobil::with('pemilik')
            ->when($request->filled('mobil'), fn ($query) => $query->whereKey($request->integer('mobil')), fn ($query) => $query->active())
            ->orderBy('merek')
            ->orderBy('no_polisi')
            ->get();

        return view('hrms.kendaraan.mobil-qr', [
            'mobils' => $mobils,
            'qrs' => $mobils->mapWithKeys(fn (Mobil $mobil) => [$mobil->id => QrCode::svg($mobil->kode, 200)]),
        ]);
    }

    /**
     * @return array{no_polisi: string, merek: string, pemilik_id: int, keterangan: ?string, is_active: bool}
     */
    private function validated(Request $request, ?Mobil $mobil = null): array
    {
        $request->merge(['no_polisi' => Mobil::rapikanPlat((string) $request->input('no_polisi'))]);

        $data = $request->validateWithBag('mobil', [
            'no_polisi' => ['required', 'string', 'max:20', Rule::unique('mobils', 'no_polisi')->ignore($mobil)],
            'merek' => ['required', 'string', 'max:100'],
            'pemilik_id' => ['required', 'integer', Rule::exists('karyawans', 'id')->whereIn('jabatan', Karyawan::jabatanBebasAbsenMesin())],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'pemilik_id.exists' => __('Pemilik harus karyawan jabatan Asst. Manager ke atas.'),
            'no_polisi.unique' => __('Plat nomor ini sudah terdaftar.'),
        ], [
            'no_polisi' => __('plat nomor'),
            'merek' => __('merek'),
            'pemilik_id' => __('pemilik'),
        ]);

        // Form mengirim is_active=0 lewat input hidden saat centang dilepas; tanpa isian = aktif.
        return [...$data, 'is_active' => $request->boolean('is_active', true)];
    }
}
