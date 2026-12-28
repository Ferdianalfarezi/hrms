<?php

namespace App\Modules\Hrms\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hrms\Models\Absensi;
use App\Modules\Hrms\Models\LaporanShiftGrup;
use App\Modules\Hrms\Models\ShiftRotasi;
use App\Modules\Hrms\Support\LaporanAbsensiShift;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Laporan detail ketidakhadiran per shift (format Excel "summary harian"). Hanya Admin HRMS.
 */
class AbsensiDetailController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-module', 'hrms');

        $tanggal = $this->parseDate((string) $request->query('tanggal')) ?? Carbon::today();

        return view('hrms.absensi.detail', [
            'tanggal' => $tanggal,
            'kategoris' => array_keys(Absensi::KATEGORI),
            'kodes' => Absensi::kodeTampil(),
            'grupOptions' => ShiftRotasi::GRUP,
            'hitungCuti' => $request->boolean('cuti', true),
            ...LaporanAbsensiShift::build($tanggal, $request->boolean('cuti', true)),
        ]);
    }

    /**
     * Halaman cetak A4 portrait (tabel per shift + grafik); dialog print langsung terbuka untuk disimpan sebagai PDF.
     */
    public function pdf(Request $request): View
    {
        Gate::authorize('manage-module', 'hrms');

        $tanggal = $this->parseDate((string) $request->query('tanggal')) ?? Carbon::today();

        return view('hrms.absensi.detail-pdf', [
            'tanggal' => $tanggal,
            'kategoris' => array_keys(Absensi::KATEGORI),
            'kodes' => Absensi::kodeTampil(),
            'hitungCuti' => $request->boolean('cuti', true),
            ...LaporanAbsensiShift::build($tanggal, $request->boolean('cuti', true)),
        ]);
    }

    /**
     * Export laporan detail tanggal ini ke Excel: sheet "Detail" (shift malam + shift pagi) dan sheet "Grafik" (data grafik bulanan).
     */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('manage-module', 'hrms');

        $tanggal = $this->parseDate((string) $request->query('tanggal')) ?? Carbon::today();
        $laporan = LaporanAbsensiShift::build($tanggal, $request->boolean('cuti', true));
        $kategoris = array_keys(Absensi::KATEGORI);

        return response()->streamDownload(function () use ($tanggal, $laporan, $kategoris) {
            $border = new Border(...array_map(fn (BorderName $name) => new BorderPart($name), BorderName::cases()));
            $bold = (new Style)->withFontBold(true);
            $title = (new Style)->withFontBold(true)->withFontSize(14);
            $header = (new Style)->withFontBold(true)->withBackgroundColor('DCE6F1')->withBorder($border);
            $cell = (new Style)->withBorder($border);
            $total = (new Style)->withFontBold(true)->withBackgroundColor('F2F2F2')->withBorder($border);
            $statusMp = fn (string $status) => str_starts_with($status, 'PKWT') ? 'Kontrak' : $status;
            $kodes = Absensi::KODE;

            $writer = new Writer;
            $writer->openToFile('php://output');
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Detail');
            $sheet->setColumnWidth(6, 1);
            $sheet->setColumnWidth(10, 2);
            $sheet->setColumnWidth(30, 3);
            $sheet->setColumnWidth(24, 4);
            $sheet->setColumnWidth(40, 6 + count($kategoris));
            $sheet->setColumnWidth(13, 7 + count($kategoris));

            $writer->addRow(Row::fromValuesWithStyle(['Laporan Absensi Harian '.$tanggal->translatedFormat('l, d F Y')], $title));
            $writer->addRow(Row::fromValues([$laporan['grupLaporan']['pagi'] || $laporan['grupLaporan']['malam']
                ? 'Rotasi: grup '.($laporan['grupLaporan']['pagi'] ?? '-').' pagi, grup '.($laporan['grupLaporan']['malam'] ?? '-').' malam, NS 07.00 - 16.00'
                : 'Jadwal rotasi grup A/B belum diatur']));

            foreach ($laporan['sections'] as $section) {
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValuesWithStyle([
                    $section['tanggal']->translatedFormat('l').' : '.$section['tanggal']->translatedFormat('d F Y')." ({$section['judul']})",
                ], $bold));
                $writer->addRow(Row::fromValues([
                    $section['keterangan'].' · grup '.($section['grups'] ? implode(', ', $section['grups']) : '-')
                    ." · MP {$section['headcount']} · Tidak hadir {$section['rows']->count()}"
                    .($section['persen'] !== null ? ' · '.number_format($section['persen'], 1, ',', '.').'%' : ''),
                ]));
                $writer->addRow(Row::fromValuesWithStyle(
                    ['No', 'NIK', 'Nama', 'Group', 'Shift', ...$kategoris, 'Keterangan', 'Durasi Libur', 'Status MP'], $header));

                foreach ($section['rows'] as $i => $row) {
                    $karyawan = $row['karyawan'];
                    $writer->addRow(Row::fromValuesWithStyle([
                        $i + 1,
                        $karyawan->nik,
                        $karyawan->nama,
                        trim(($karyawan->department?->name ?? '').' '.($karyawan->jabatan ?? '')) ?: '-',
                        $karyawan->group,
                        ...array_map(fn ($kategori) => $row['kategori'] === $kategori ? 1 : null, $kategoris),
                        $row['keterangan'] ?: ($kodes[$row['kode']]['label'] ?? $row['kode']),
                        $row['durasi'].' Hari',
                        $statusMp($karyawan->status),
                    ], $cell));
                }

                if ($section['rows']->isEmpty()) {
                    $writer->addRow(Row::fromValuesWithStyle([$section['grups'] ? 'Semua karyawan hadir.' : 'Grup shift belum diketahui.'], $cell));
                }

                $writer->addRow(Row::fromValuesWithStyle(
                    ['Total', null, null, null, null, ...array_values($section['totals']), null, null, null], $total));
            }

            // Grafik tidak bisa ikut diexport, jadi datanya ditaruh di sheet terpisah.
            $writer->addNewSheetAndMakeItCurrent()->setName('Grafik');
            foreach ($laporan['sections'] as $section) {
                $points = $section['grafik']['points'];
                $writer->addRow(Row::fromValuesWithStyle([
                    "Ketidakhadiran {$section['judul']} (%) · ".$section['grafik']['bulan']->translatedFormat('F Y'),
                ], $bold));
                $writer->addRow(Row::fromValuesWithStyle(['Tgl', ...array_column($points, 'day')], $header));
                $writer->addRow(Row::fromValuesWithStyle(['Target', ...array_fill(0, count($points), $section['grafik']['target'])], $cell));
                $writer->addRow(Row::fromValuesWithStyle(['Actual', ...array_column($points, 'actual')], $cell));
                $writer->addRow(Row::fromValues([]));
            }

            $writer->close();
        }, 'detail-absensi-'.$tanggal->toDateString().'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Simpan titik acuan rotasi: mulai tanggal ini grup_pagi masuk pagi, lalu bertukar tiap minggu.
     */
    public function storeRotasi(Request $request): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        $data = $request->validate([
            'tanggal_mulai' => ['required', 'date_format:Y-m-d'],
            'grup_pagi' => ['required', Rule::in(ShiftRotasi::GRUP)],
        ], [
            'tanggal_mulai.required' => __('Tanggal mulai wajib diisi.'),
            'grup_pagi.in' => __('Grup pagi harus A atau B.'),
        ]);

        ShiftRotasi::updateOrCreate(
            ['tanggal_mulai' => $data['tanggal_mulai']],
            ['grup_pagi' => $data['grup_pagi'], 'created_by' => $request->user()->id],
        );

        return redirect()
            ->route('hrms.absensi.detail', ['tanggal' => $request->input('tanggal')])
            ->with('status', __('Jadwal rotasi shift disimpan.'));
    }

    /**
     * Atur grup shift malam dan pagi untuk laporan satu tanggal saja. Keduanya boleh sama; NS selalu ikut pagi.
     */
    public function storeGrupLaporan(Request $request): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'grup_malam' => ['required', Rule::in(ShiftRotasi::GRUP)],
            'grup_pagi' => ['required', Rule::in(ShiftRotasi::GRUP)],
        ], [
            'grup_malam.required' => __('Grup shift malam wajib dipilih.'),
            'grup_malam.in' => __('Grup shift malam harus A atau B.'),
            'grup_pagi.required' => __('Grup shift pagi wajib dipilih.'),
            'grup_pagi.in' => __('Grup pagi harus A atau B.'),
        ]);

        $pengaturan = LaporanShiftGrup::whereDate('tanggal', $data['tanggal'])->first() ?? new LaporanShiftGrup(['tanggal' => $data['tanggal']]);
        $pengaturan->fill([
            'grup_malam' => $data['grup_malam'],
            'grup_pagi' => $data['grup_pagi'],
            'updated_by' => $request->user()->id,
        ])->save();

        return redirect()
            ->route('hrms.absensi.detail', ['tanggal' => $data['tanggal']])
            ->with('status', __('Grup shift laporan disimpan.'));
    }

    /**
     * Hapus pengaturan grup laporan satu tanggal, sehingga laporan kembali mengikuti jadwal rotasi.
     * Pilihan Shift 2 dari Minggu malam tetap disimpan.
     */
    public function destroyGrupLaporan(Request $request): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        $data = $request->validate(['tanggal' => ['required', 'date_format:Y-m-d']]);

        $pengaturan = LaporanShiftGrup::whereDate('tanggal', $data['tanggal'])->first();
        if ($pengaturan?->malam_minggu) {
            $pengaturan->update(['grup_malam' => null, 'grup_pagi' => null, 'updated_by' => $request->user()->id]);
        } else {
            $pengaturan?->delete();
        }

        return redirect()
            ->route('hrms.absensi.detail', ['tanggal' => $data['tanggal']])
            ->with('status', __('Grup shift laporan kembali mengikuti rotasi.'));
    }

    /**
     * Laporan hari Senin: Shift 2 diambil dari Jumat malam (bawaan) atau Minggu malam. Berlaku juga untuk dashboard,
     * komparasi mesin, dan input absensi (grup shift malam bisa diisi di hari Minggu itu).
     */
    public function updateMalamMinggu(Request $request): RedirectResponse
    {
        Gate::authorize('manage-module', 'hrms');

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail) {
                if (! $this->parseDate((string) $value)?->isMonday()) {
                    $fail(__('Pilihan Shift 2 Jumat / Minggu malam hanya untuk laporan hari Senin.'));
                }
            }],
            'malam_minggu' => ['required', 'boolean'],
        ]);
        $malamMinggu = (bool) $data['malam_minggu'];

        $pengaturan = LaporanShiftGrup::whereDate('tanggal', $data['tanggal'])->first() ?? new LaporanShiftGrup(['tanggal' => $data['tanggal']]);
        if (! $malamMinggu && ! $pengaturan->aturGrup()) {
            $pengaturan->delete();
        } else {
            $pengaturan->fill(['malam_minggu' => $malamMinggu, 'updated_by' => $request->user()->id])->save();
        }

        $tanggal = Carbon::createFromFormat('!Y-m-d', $data['tanggal']);

        return redirect()
            ->route('hrms.absensi.detail', ['tanggal' => $data['tanggal'], ...($request->boolean('cuti', true) ? [] : ['cuti' => 0])])
            ->with('status', __('Shift 2 laporan :tanggal memakai :malam.', [
                'tanggal' => $tanggal->translatedFormat('d M Y'),
                'malam' => $malamMinggu ? __('Minggu malam :tanggal', ['tanggal' => $tanggal->copy()->subDay()->translatedFormat('d M')])
                    : __('Jumat malam :tanggal', ['tanggal' => $tanggal->copy()->subDays(3)->translatedFormat('d M')]),
            ]));
    }

    private function parseDate(string $value): ?Carbon
    {
        try {
            return $value !== '' ? Carbon::createFromFormat('!Y-m-d', $value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
