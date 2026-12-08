<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Mobil;
use App\Modules\Hrms\Models\PeminjamanKendaraan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman gerbang kendaraan, publik tanpa login (dibuka di TV andon & perangkat scan Security):
 * - Andon: monitor mobil yang sedang dipakai, dimuat ulang berkala.
 * - Scan: Security scan QR statis yang ditempel di mobil (atau ketik platnya); dicari peminjaman mobil itu
 *   yang sedang dipakai. Scan pertama = waktu keluar aktual, scan kedua = waktu kembali aktual sekaligus close.
 */
class KendaraanAndonController extends Controller
{
    /** Jumlah scan terbaru yang tampil di halaman scan. */
    private const JUMLAH_SCAN_TERBARU = 5;

    /** Pilihan jumlah baris per halaman andon (?per_page=, default 50). */
    private const PER_PAGE = [10, 25, 50, 100];

    public function index(Request $request): View
    {
        return view('hrms.kendaraan.andon', $this->data($request));
    }

    /**
     * Isi tabel, badge, dan scan terakhir saja, dimuat ulang berkala tanpa me-refresh halaman andon.
     */
    public function rows(Request $request): View
    {
        return view('hrms.kendaraan.partials.andon-rows', $this->data($request));
    }

    public function scanPage(): View
    {
        return view('hrms.kendaraan.scan', ['scanTerbaru' => $this->scanTerbaru(self::JUMLAH_SCAN_TERBARU)]);
    }

    /**
     * Proses scan. Kalau perangkat scan sedang login, user-nya dicatat sebagai pen-scan; tanpa login tercatat kosong.
     */
    public function scan(Request $request): JsonResponse
    {
        $input = trim((string) $request->validate(['kode' => ['required', 'string', 'max:100']])['kode']);
        $user = $request->user();

        $mobil = Mobil::dariScan($input);
        if (! $mobil) {
            return $this->gagal(__('QR / plat :kode tidak terdaftar di master mobil.', ['kode' => mb_strtoupper($input)]));
        }

        return DB::transaction(function () use ($mobil, $user) {
            $peminjaman = PeminjamanKendaraan::where('mobil_id', $mobil->id)
                ->where('status', PeminjamanKendaraan::STATUS_DIPAKAI)
                ->lockForUpdate()
                ->first();

            if (! $peminjaman) {
                return $this->gagal(__('Mobil :mobil tidak ada di andon: tidak sedang dipinjam / belum diserahkan Admin Driver.', ['mobil' => $mobil->label()]), mobil: $mobil);
            }

            if ($peminjaman->jam_keluar_aktual === null) {
                $peminjaman->update(['jam_keluar_aktual' => now(), 'scan_keluar_by' => $user?->id]);

                return $this->berhasil('keluar', __('Scan KELUAR tercatat.'), $peminjaman);
            }

            if ($peminjaman->jam_keluar_aktual->diffInMinutes(now()) < PeminjamanKendaraan::MENIT_MINIMAL_SCAN_MASUK) {
                return $this->gagal(__('Kendaraan baru saja di-scan keluar. Scan masuk saat kendaraan kembali.'), $peminjaman);
            }

            $peminjaman->update([
                'jam_kembali_aktual' => now(),
                'status' => PeminjamanKendaraan::STATUS_SELESAI,
                'closed_by' => $user?->id,
                'closed_at' => now(),
                'close_via' => 'scan',
            ]);

            return $this->berhasil('masuk', __('Scan MASUK tercatat, peminjaman selesai.'), $peminjaman);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request): array
    {
        $search = trim((string) $request->query('q'));
        $like = addcslashes($search, '%_\\');
        $perPage = in_array($request->integer('per_page'), self::PER_PAGE, true) ? $request->integer('per_page') : 50;

        // Yang sudah di-approve HRD (menunggu mobil) ikut tampil, selain yang sedang dipakai.
        $dipakai = PeminjamanKendaraan::whereIn('status', [PeminjamanKendaraan::STATUS_MENUNGGU_KENDARAAN, PeminjamanKendaraan::STATUS_DIPAKAI])
            ->with(['peminjam', 'mobil.pemilik', 'department'])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('tujuan', 'like', "%{$like}%")
                ->orWhere('kode', 'like', "%{$like}%")
                ->orWhereHas('peminjam', fn ($query) => $query->where('nama', 'like', "%{$like}%"))
                ->orWhereHas('department', fn ($query) => $query->where('name', 'like', "%{$like}%"))
                ->orWhereHas('mobil', fn ($query) => $query->where('no_polisi', 'like', "%{$like}%")->orWhere('merek', 'like', "%{$like}%"))))
            ->orderBy('jam_keluar_rencana')
            ->paginate($perPage)
            ->withPath(route('kendaraan.andon'))
            ->withQueryString();

        return [
            'dipakai' => $dipakai,
            'search' => $search,
            'scanTerakhir' => $this->scanTerbaru(1)[0] ?? null,
        ];
    }

    /**
     * Scan gerbang terbaru hari ini (keluar & masuk lewat scan), terbaru di atas.
     *
     * @return list<array{arah: string, waktu: Carbon, peminjaman: PeminjamanKendaraan}>
     */
    private function scanTerbaru(int $limit): array
    {
        $relasi = ['mobil.pemilik', 'peminjam', 'department', 'scannerKeluar', 'closer'];
        // Waktu keluar aktual dari scan: peminjaman yang masih dipakai, atau yang ditutup lewat scan masuk
        // (close manual mengisi waktu keluar dari plan, jadi bukan hasil scan).
        $keluar = PeminjamanKendaraan::with($relasi)
            ->whereDate('jam_keluar_aktual', today())
            ->where(fn ($query) => $query->where('status', PeminjamanKendaraan::STATUS_DIPAKAI)->orWhere('close_via', 'scan'))
            ->latest('jam_keluar_aktual')
            ->limit($limit)
            ->get()
            ->map(fn (PeminjamanKendaraan $peminjaman) => ['arah' => 'keluar', 'waktu' => $peminjaman->jam_keluar_aktual, 'peminjaman' => $peminjaman]);
        $masuk = PeminjamanKendaraan::with($relasi)
            ->where('close_via', 'scan')
            ->whereDate('jam_kembali_aktual', today())
            ->latest('jam_kembali_aktual')
            ->limit($limit)
            ->get()
            ->map(fn (PeminjamanKendaraan $peminjaman) => ['arah' => 'masuk', 'waktu' => $peminjaman->jam_kembali_aktual, 'peminjaman' => $peminjaman]);

        return $keluar->concat($masuk)->sortByDesc(fn (array $scan) => $scan['waktu'])->take($limit)->values()->all();
    }

    private function berhasil(string $arah, string $pesan, PeminjamanKendaraan $peminjaman): JsonResponse
    {
        return response()->json(['ok' => true, 'arah' => $arah, 'pesan' => $pesan, 'detail' => $this->detail($peminjaman)]);
    }

    private function gagal(string $pesan, ?PeminjamanKendaraan $peminjaman = null, ?Mobil $mobil = null): JsonResponse
    {
        $detail = match (true) {
            $peminjaman !== null => $this->detail($peminjaman),
            $mobil !== null => ['mobil' => $mobil->label(), 'pemilik' => $mobil->pemilik?->nama],
            default => null,
        };

        return response()->json(['ok' => false, 'pesan' => $pesan, 'detail' => $detail], 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(PeminjamanKendaraan $peminjaman): array
    {
        $peminjaman->loadMissing(['peminjam', 'penumpang', 'mobil.pemilik', 'department']);
        $jam = fn ($waktu) => $waktu?->format('d/m/Y H:i') ?? '-';

        return [
            'kode' => $peminjaman->kode,
            'peminjam' => $peminjaman->peminjam?->nama,
            'department' => $peminjaman->department?->name,
            'no_telp' => $peminjaman->no_telp,
            'penumpang' => $peminjaman->penumpang->pluck('nama')->implode(', ') ?: '-',
            'tujuan' => $peminjaman->tujuan,
            'mobil' => $peminjaman->mobil?->label() ?? '-',
            'pemilik' => $peminjaman->mobil?->pemilik?->nama ?? '-',
            'keluar_rencana' => $jam($peminjaman->jam_keluar_rencana),
            'kembali_rencana' => $jam($peminjaman->jam_kembali_rencana),
            'keluar_aktual' => $jam($peminjaman->jam_keluar_aktual),
            'kembali_aktual' => $jam($peminjaman->jam_kembali_aktual),
        ];
    }
}
