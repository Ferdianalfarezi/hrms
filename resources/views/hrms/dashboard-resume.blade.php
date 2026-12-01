{{--
    Kartu grafik batang resume man-hour & keterlambatan (dipakai dashboard HRMS untuk per hari kerja dan per bulan).
    Hanya :window batang terbaru yang tampil; panah / slider untuk melihat sebelumnya. Tinggi batang diskalakan oleh script
    terhadap batang yang sedang tampil.

    @var list<array<string, mixed>> $rows dari ResumeProduktivitas
    @var string $title
    @var string $area kelas grid-area kartu
    @var int $urutan urutan animasi kartu (--i)
    @var int $window jumlah batang yang tampil
--}}
@php
    $angka = fn (float|int $value, int $desimal = 0) => number_format($value, $desimal, ',', '.');
    $jam = fn (float|int $value) => $angka($value, $value == floor($value) ? 0 : 1);
    $kodeTelat = \App\Modules\Hrms\Models\Absensi::kodeTampil();
    $toneTelat = ['DT<' => 'warning', 'DT>' => 'danger', 'PC<' => 'primary-soft', 'PC>' => 'navy'];
@endphp
<div class="card {{ $area }} resume-card" style="--i: {{ $urutan }};" data-resume data-aktif="manhour" data-window="{{ $window }}">
    <div class="card-head top">
        <div style="min-width: 0;">
            <h2 class="card-title">{{ $title }}</h2>
            <div class="card-sub" data-resume-range>&nbsp;</div>
        </div>
        <div class="tren-tabs" role="tablist">
            @foreach (['manhour' => 'Man-hour', 'telat' => 'Terlambat'] as $view => $label)
                <button type="button" role="tab" data-view="{{ $view }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ __($label) }}</button>
            @endforeach
        </div>
    </div>

    <div class="rs-chart" role="img" aria-label="{{ __(':judul: total jam hilang, atau jumlah datang terlambat & pulang cepat.', ['judul' => $title]) }}">
        @foreach ($rows as $row)
            @php($jamHilang = array_sum(array_column($row['hilang'], 'jam')))
            <div @class(['rs-col', 'current' => $row['current']]) data-short="{{ $row['label'] }} {{ $row['sub'] }}"
                 title="{{ $row['title'] }}&#10;{{ __('Man-hour') }}: {{ $jam($row['efektif']) }} / {{ $angka($row['tersedia']) }} {{ __('jam') }}{{ $row['persen'] !== null ? ' ('.$jam($row['persen']).'%)' : '' }}&#10;{{ collect($row['hilang'])->map(fn ($item) => __('Hilang karena :alasan', ['alasan' => mb_strtolower(__($item['label']))]).': '.$jam($item['jam']).' '.__('jam'))->join("\n") }}&#10;{{ collect($row['telat'])->map(fn ($jumlah, $kode) => $kodeTelat[$kode]['label'].': '.$jumlah)->join("\n") }}">
                <div class="rs-bar" data-isi="manhour">
                    <em>{{ $jam($jamHilang) }}</em>
                    <div class="stack" data-value="{{ $jamHilang }}">
                        @foreach ($row['hilang'] as $item)
                            @if ($item['jam'] > 0)
                                <span class="tone-{{ $item['tone'] }}" style="flex: {{ $item['jam'] }};"></span>
                            @endif
                        @endforeach
                    </div>
                </div>
                <div class="rs-bar" data-isi="telat">
                    <em>{{ $angka($row['orangTelat']) }}</em>
                    <div class="stack" data-value="{{ $row['orangTelat'] }}">
                        @foreach ($row['telat'] as $kode => $jumlah)
                            @if ($jumlah > 0)
                                <span class="tone-{{ $toneTelat[$kode] }}" style="flex: {{ $jumlah }};"></span>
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

    <div class="tren-legend" data-isi="manhour">
        @foreach ($rows[0]['hilang'] ?? [] as $item)
            <span><i class="dot tone-{{ $item['tone'] }}"></i>{{ __($item['label']) }}</span>
        @endforeach
    </div>
    <div class="tren-legend" data-isi="telat">
        @foreach ($toneTelat as $kode => $tone)
            <span title="{{ $kodeTelat[$kode]['label'] }}"><i class="dot tone-{{ $tone }}"></i>{{ $kode }}</span>
        @endforeach
    </div>
    <div class="card-foot" data-isi="manhour">{{ __('Total jam hilang (tidak hadir, terlambat, pulang cepat).') }} {{ __(':jam jam per karyawan. WFH dihitung bekerja.', ['jam' => \App\Modules\Hrms\Support\ResumeProduktivitas::JAM_KERJA]) }}</div>
    <div class="card-foot" data-isi="telat">{{ __('Jumlah datang terlambat & pulang cepat.') }}</div>
</div>
