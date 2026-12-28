<?php

namespace App\Modules\Hrms\Models;

use Database\Factories\HariLiburFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tanggal yang ditandai libur di Laporan Absensi Harian (klik kanan header tanggal). Hanya penanda tampilan:
 * header tanggalnya merah, karyawan tetap dianggap masuk dan hitungan absensi tidak berubah.
 */
#[Fillable(['tanggal', 'created_by'])]
#[UseFactory(HariLiburFactory::class)]
class HariLibur extends Model
{
    /** @use HasFactory<HariLiburFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }
}
