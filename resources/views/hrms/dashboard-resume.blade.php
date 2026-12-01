{{--
    Kartu grafik batang resume tidak hadir per kategori (dipakai dashboard HRMS untuk per hari kerja dan per bulan).
    Hanya :window batang terbaru yang tampil; panah / slider untuk melihat sebelumnya. Tinggi batang diskalakan oleh script
    terhadap batang yang sedang tampil.

    @var list<array<string, mixed>> $rows dari ResumeTidakHadir
    @var string $title
    @var string $area kelas grid-area kartu
    @var int $urutan urutan animasi kartu (--i)
    @var int $window jumlah batang yang tampil
    @var string $catatan keterangan di bawah grafik
--}}
@php
    $angka = fn (float|int $value) => number_format($value, 0, ',', '.');
    $kategori = \App\Modules\Hrms\Support\HrmsDashboard::KATEGORI_TIDAK_HADIR;
@endphp
<div class="card {{ $area }} resume-card" style="--i: {{ $urutan }};" data-resume data-window="{{ $window }}">
    <div class="card-head top">
        <div style="min-width: 0;">
            <h2 class="card-title">{{ $title }}</h2>
            <div class="card-sub" data-resume-range>&nbsp;</div>
        </div>
    </div>

    <div class="rs-chart" role="img" aria-label="{{ __(':judul: jumlah tidak hadir per kategori.', ['judul' => $title]) }}">
        @foreach ($rows as $row)
            <div @class(['rs-col', 'current' => $row['current']]) data-short="{{ $row['label'] }} {{ $row['sub'] }}"
                 title="{{ $row['title'] }}&#10;{{ __('Tidak hadir') }}: {{ $angka($row['tidakHadir']) }}&#10;{{ collect($row['perKategori'])->map(fn ($jumlah, $kode) => __($kategori[$kode]['label']).': '.$angka($jumlah))->join("\n") }}">
                <div class="rs-bar">
                    <em>{{ $angka($row['tidakHadir']) }}</em>
                    <div class="stack" data-value="{{ $row['tidakHadir'] }}">
                        @foreach ($row['perKategori'] as $kode => $jumlah)
                            @if ($jumlah > 0)
                                <span class="tone-{{ $kategori[$kode]['tone'] }}" style="flex: {{ $jumlah }};"></span>
                            @endif
                        @endforeach
                    </div>
                </div>
                <small><b>{{ $row['label'] }}</b>{{ $row['sub'] }}</small>
            </div>
        @endforeach
    </div>

    <div class="rs-nav" data-resume-nav>
        <button type="button" class="mini-btn" data-geser="-1" aria-label="{{ __('Sebelumnya') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <input type="range" min="0" max="0" value="0" step="1" aria-label="{{ __('Geser periode') }}" data-resume-slider>
        <button type="button" class="mini-btn" data-geser="1" aria-label="{{ __('Berikutnya') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
        </button>
    </div>

    <div class="tren-legend">
        @foreach ($kategori as $info)
            <span><i class="dot tone-{{ $info['tone'] }}"></i>{{ __($info['label']) }}</span>
        @endforeach
    </div>
    <div class="card-foot">{{ $catatan }}</div>
</div>
