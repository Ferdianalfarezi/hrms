<?php

namespace App\Modules\Hrms\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Mobil yang bisa dipinjamkan. kode = isi QR statis yang ditempel di mobil dan di-scan Security di gerbang.
 */
#[Fillable(['kode', 'no_polisi', 'merek', 'pemilik_id', 'keterangan', 'is_active'])]
class Mobil extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public static function kodeBaru(): string
    {
        do {
            $kode = 'MBL-'.Str::upper(Str::random(6));
        } while (self::where('kode', $kode)->exists());

        return $kode;
    }

    /**
     * Plat dirapikan: huruf besar, spasi tunggal (mis. "b 1234  xyz" → "B 1234 XYZ").
     */
    public static function rapikanPlat(string $plat): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $plat)));
    }

    /**
     * Cari mobil dari hasil scan: kode QR, atau plat yang diketik manual (spasi diabaikan).
     */
    public static function dariScan(string $input): ?self
    {
        $input = self::rapikanPlat($input);

        return self::where('kode', $input)->first()
            ?? self::whereRaw("REPLACE(UPPER(no_polisi), ' ', '') = ?", [str_replace(' ', '', $input)])->first();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function label(): string
    {
        return $this->merek.' · '.$this->no_polisi;
    }

    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pemilik_id');
    }

    public function peminjamans(): HasMany
    {
        return $this->hasMany(PeminjamanKendaraan::class);
    }

    /** Peminjaman yang sedang memakai mobil ini (paling banyak satu). */
    public function peminjamanAktif(): HasOne
    {
        return $this->hasOne(PeminjamanKendaraan::class)->where('status', PeminjamanKendaraan::STATUS_DIPAKAI);
    }
}
