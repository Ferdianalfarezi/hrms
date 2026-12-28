<?php

namespace App\Modules\Hrms\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan laporan satu tanggal (hari kerja), menggantikan jadwal rotasi hanya untuk laporan itu.
 * Grup malam dan pagi boleh sama, null = ikut rotasi. Grup NS selalu ikut shift pagi.
 * malam_minggu (khusus Senin): Shift 2 diambil dari Minggu malam, bukan Jumat malam.
 */
#[Fillable(['tanggal', 'grup_malam', 'grup_pagi', 'malam_minggu', 'updated_by'])]
class LaporanShiftGrup extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'malam_minggu' => 'boolean',
        ];
    }

    /**
     * Ada grup yang diatur manual (bukan hanya pilihan Minggu malam).
     */
    public function aturGrup(): bool
    {
        return $this->grup_malam !== null || $this->grup_pagi !== null;
    }
}
