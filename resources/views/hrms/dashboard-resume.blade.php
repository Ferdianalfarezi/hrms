{{--
    Kartu grafik batang resume tidak hadir per kategori (dipakai dashboard HRMS untuk per hari kerja dan per bulan).
    Hanya :window batang terbaru yang tampil; panah / slider untuk melihat sebelumnya. Tinggi batang diskalakan oleh script
    terhadap batang yang sedang tampil.

    Dropdown periode memperbarui kartu ini saja lewat route hrms.dashboard.resume (script di dashboard); tanpa script, form
    biasa memuat ulang dashboard.

    @var array<string, mixed> $resume dari ResumeTidakHadir::build()
    @var 'harian'|'bulanan' $jenis
--}}
@php
    $angka = fn (float|int $value) => number_format($value, 0, ',', '.');
    $kategori = \App\Modules\Hrms\Support\HrmsDashboard::KATEGORI_TIDAK_HADIR;
    $harian = $jenis === 'harian';
    $rows = $resume[$jenis];
    $window = $harian ? \App\Modules\Hrms\Support\ResumeTidakHadir::BATANG_HARIAN : \App\Modules\Hrms\Support\ResumeTidakHadir::BATANG_BULANAN;
    $title = $harian ? __('Resume Harian') : __('Resume Bulanan');
    $catatan = $harian ? __('Jumlah karyawan tidak hadir per hari kerja (Senin - Jumat).') : __('Total hari-orang tidak hadir per bulan.');
    // Dropdown: bulan (dikelompokkan per tahun) untuk harian, tahun untuk bulanan; filter kartu lain ikut dikirim supaya tetap terbawa.
    $filter = $harian
        ? ['name' => 'bulan', 'value' => $resume['bulan'], 'label' => __('Pilih bulan'), 'options' => $resume['pilihanBulan'], 'hidden' => ['tahun' => $resume['tahun']]]
        : ['name' => 'tahun', 'value' => $resume['tahun'], 'label' => __('Pilih tahun'),
            'options' => collect($resume['pilihanTahun'])->mapWithKeys(fn (int $tahun) => [$tahun => (string) $tahun])->all(), 'hidden' => ['bulan' => $resume['bulan']]];
@endphp
<div class="card {{ $harian ? 'a-manhour' : 'a-telat' }} resume-card" style="--i: {{ $harian ? 2 : 5 }};" data-resume="{{ $jenis }}" data-window="{{ $window }}">
    <div class="card-head top">
        <div style="min-width: 0;">
            <h2 class="card-title">{{ $title }}</h2>
            <div class="card-sub" data-resume-range>&nbsp;</div>
        </div>
        <form method="GET" action="{{ route('hrms.dashboard') }}" class="rs-filter" data-resume-filter="{{ route('hrms.dashboard.resume', ['jenis' => $jenis]) }}">
            @foreach ($filter['hidden'] as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <select name="{{ $filter['name'] }}" aria-label="{{ $filter['label'] }}">
                @foreach ($filter['options'] as $group => $option)
                    @if (is_array($option))
                        <optgroup label="{{ $group }}">
                            @foreach ($option as $value => $label)
                                <option value="{{ $value }}" @selected((string) $value === (string) $filter['value'])>{{ $label }}</option>
                            @endforeach
                        </optgroup>
                    @else
                        <option value="{{ $group }}" @selected((string) $group === (string) $filter['value'])>{{ $option }}</option>
                    @endif
                @endforeach
            </select>
            <noscript><button type="submit" class="mini-btn">{{ __('Tampilkan') }}</button></noscript>
        </form>
    </div>

    <div class="rs-chart" role="img" aria-label="{{ __(':judul: jumlah tidak hadir per kategori.', ['judul' => $title]) }}">
        @foreach ($rows as $row)
            <div @class(['rs-col', 'current' => $row['current'], 'luar' => $row['luarBulan'] ?? false]) data-short="{{ $row['pendek'] }}"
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
