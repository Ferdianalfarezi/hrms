<?php

namespace App\Modules\Hrms\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Peminjaman kendaraan. Alur status:
 * menunggu_hrd (diajukan Admin Departemen) → menunggu_kendaraan (di-approve Admin HRMS)
 * → dipakai (mobil diberikan Admin HRMS / Admin Driver) → selesai (scan masuk Security atau close manual).
 * Selesai, ditolak, dan dibatalkan masuk History.
 */
#[Fillable([
    'kode', 'department_id', 'peminjam_id', 'no_telp', 'tujuan', 'tujuan_lat', 'tujuan_lng', 'keperluan', 'jarak_km', 'estimasi_bbm_liter', 'sumber_jarak',
    'jam_keluar_rencana', 'jam_kembali_rencana', 'jam_keluar_aktual', 'jam_kembali_aktual', 'status',
    'mobil_id', 'created_by', 'approved_by', 'approved_at', 'catatan_review',
    'assigned_by', 'assigned_at', 'scan_keluar_by', 'closed_by', 'closed_at', 'close_via',
])]
class PeminjamanKendaraan extends Model
{
    public const STATUS_MENUNGGU_HRD = 'menunggu_hrd';

    public const STATUS_MENUNGGU_KENDARAAN = 'menunggu_kendaraan';

    public const STATUS_DIPAKAI = 'dipakai';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DITOLAK = 'ditolak';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    /** @var array<string, array{label: string, tone: string}> */
    public const STATUS = [
        self::STATUS_MENUNGGU_HRD => ['label' => 'Menunggu approval HRD', 'tone' => 'amber'],
        self::STATUS_MENUNGGU_KENDARAAN => ['label' => 'Menunggu ketersediaan kendaraan', 'tone' => 'blue'],
        self::STATUS_DIPAKAI => ['label' => 'Sedang dipakai', 'tone' => 'green'],
        self::STATUS_SELESAI => ['label' => 'Selesai', 'tone' => 'gray'],
        self::STATUS_DITOLAK => ['label' => 'Ditolak HRD', 'tone' => 'red'],
        self::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'tone' => 'gray'],
    ];

    /** Status yang masih berjalan (tampil di daftar pengajuan); sisanya masuk History. */
    public const STATUS_AKTIF = [self::STATUS_MENUNGGU_HRD, self::STATUS_MENUNGGU_KENDARAAN, self::STATUS_DIPAKAI];

    /** Asumsi konsumsi BBM mobil operasional untuk estimasi (km per liter). */
    public const KM_PER_LITER = 10;

    /** Jeda minimal antara scan keluar dan scan masuk, supaya scan dobel di gerbang tidak langsung menutup peminjaman. */
    public const MENIT_MINIMAL_SCAN_MASUK = 1;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jarak_km' => 'float',
            'estimasi_bbm_liter' => 'float',
            'tujuan_lat' => 'float',
            'tujuan_lng' => 'float',
            'jam_keluar_rencana' => 'datetime',
            'jam_kembali_rencana' => 'datetime',
            'jam_keluar_aktual' => 'datetime',
            'jam_kembali_aktual' => 'datetime',
            'approved_at' => 'datetime',
            'assigned_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public static function kodeBaru(): string
    {
        do {
            $kode = 'KDR-'.now()->format('ymd').'-'.Str::upper(Str::random(5));
        } while (self::where('kode', $kode)->exists());

        return $kode;
    }

    /**
     * Estimasi jarak pulang-pergi (km) dan BBM (liter) dari jarak sekali jalan.
     *
     * @return array{jarak_km: float, estimasi_bbm_liter: float}
     */
    public static function estimasi(float $jarakSekaliJalan): array
    {
        $jarakPulangPergi = round($jarakSekaliJalan * 2, 1);

        return [
            'jarak_km' => $jarakPulangPergi,
            'estimasi_bbm_liter' => round($jarakPulangPergi / self::KM_PER_LITER, 1),
        ];
    }

    /**
     * Batasi sesuai hak user: Admin Departemen hanya departemennya; Admin HRMS, Admin Driver, dan Security melihat semua.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isModuleAdmin('hrms') || in_array($user->roleFor('hrms')?->code, ['driver_admin', 'security'], true)) {
            return;
        }

        $departmentIds = $user->managedDepartmentIds();

        $departmentIds === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn('department_id', $departmentIds);
    }

    public function statusLabel(): string
    {
        return __(self::STATUS[$this->status]['label'] ?? $this->status);
    }

    public function statusTone(): string
    {
        return self::STATUS[$this->status]['tone'] ?? 'gray';
    }

    /**
     * Mobil sudah lewat gerbang keluar (scan keluar Security) tapi belum kembali.
     */
    public function sedangDiLuar(): bool
    {
        return $this->status === self::STATUS_DIPAKAI && $this->jam_keluar_aktual !== null;
    }

    /**
     * Lewat jam plan: belum keluar padahal jam keluar plan sudah lewat (termasuk yang masih menunggu mobil),
     * atau sudah keluar tapi lewat jam kembali plan.
     */
    public function terlambat(): bool
    {
        return in_array($this->status, [self::STATUS_MENUNGGU_KENDARAAN, self::STATUS_DIPAKAI], true)
            && now()->greaterThan($this->jam_keluar_aktual === null ? $this->jam_keluar_rencana : $this->jam_kembali_rencana);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function peminjam(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'peminjam_id');
    }

    public function penumpang(): BelongsToMany
    {
        return $this->belongsToMany(Karyawan::class, 'peminjaman_kendaraan_penumpang')->orderBy('nama');
    }

    /** Mobil yang dipinjamkan (pemiliknya karyawan Asst. Manager ke atas). */
    public function mobil(): BelongsTo
    {
        return $this->belongsTo(Mobil::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** User yang scan keluar (kosong kalau perangkat scan tidak login). */
    public function scannerKeluar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scan_keluar_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
