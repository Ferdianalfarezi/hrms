{{-- Isi modal Detail satu peminjaman kendaraan (dirender di <template> per baris tabel). --}}
@php($jam = fn ($waktu) => $waktu?->format('d/m/Y H:i') ?? '-')
<div class="detail-grid">
    <div class="detail-sec">
        <h3>{{ __('Peminjam') }}</h3>
        <dl>
            <dt>{{ __('Nama') }}</dt><dd><b>{{ $peminjaman->peminjam?->nama ?? '-' }}</b> ({{ $peminjaman->peminjam?->nik ?? '-' }})</dd>
            <dt>{{ __('Departemen') }}</dt><dd>{{ $peminjaman->department?->name ?? '-' }}</dd>
            <dt>{{ __('No. Telp') }}</dt><dd>{{ $peminjaman->no_telp }}</dd>
            <dt>{{ __('Penumpang') }}</dt>
            <dd>
                @forelse ($peminjaman->penumpang as $penumpang)
                    <div>{{ $penumpang->nama }}</div>
                @empty
                    -
                @endforelse
            </dd>
        </dl>
    </div>

    <div class="detail-sec">
        <h3>{{ __('Tujuan') }}</h3>
        <dl>
            <dt>{{ __('Tujuan') }}</dt>
            <dd>
                {{ $peminjaman->tujuan }}
                @if ($peminjaman->tujuan_lat !== null)
                    · <a href="https://www.openstreetmap.org/?mlat={{ $peminjaman->tujuan_lat }}&mlon={{ $peminjaman->tujuan_lng }}#map=15/{{ $peminjaman->tujuan_lat }}/{{ $peminjaman->tujuan_lng }}" target="_blank" rel="noopener" style="color: var(--primary);">{{ __('lihat peta') }}</a>
                @endif
            </dd>
            <dt>{{ __('Estimasi') }}</dt>
            <dd>
                {{ __(':km km PP · ±:liter L BBM', ['km' => $peminjaman->jarak_km, 'liter' => $peminjaman->estimasi_bbm_liter]) }}
                @if ($peminjaman->sumber_jarak !== 'rute')
                    <span class="muted">({{ $peminjaman->sumber_jarak === 'manual' ? __('jarak manual') : __('perkiraan garis lurus') }})</span>
                @endif
            </dd>
            <dt>{{ __('Keperluan') }}</dt><dd>{{ $peminjaman->keperluan ?: '-' }}</dd>
        </dl>
    </div>

    <div class="detail-sec">
        <h3>{{ __('Waktu') }}</h3>
        <dl>
            <dt>{{ __('Keluar plan') }}</dt><dd>{{ $jam($peminjaman->jam_keluar_rencana) }}</dd>
            <dt>{{ __('Keluar aktual') }}</dt><dd>{{ $jam($peminjaman->jam_keluar_aktual) }}</dd>
            <dt>{{ __('Kembali plan') }}</dt><dd>{{ $jam($peminjaman->jam_kembali_rencana) }}</dd>
            <dt>{{ __('Kembali aktual') }}</dt><dd>{{ $jam($peminjaman->jam_kembali_aktual) }}</dd>
        </dl>
    </div>

    <div class="detail-sec">
        <h3>{{ __('Mobil & Status') }}</h3>
        <dl>
            <dt>{{ __('Status') }}</dt>
            <dd>
                <span class="ap-badge ap-{{ $peminjaman->statusTone() }}">{{ $peminjaman->statusLabel() }}</span>
                @if ($peminjaman->sedangDiLuar())
                    <div class="small" style="margin-top: 4px; color: var(--success);">{{ __('Sudah keluar gerbang') }}</div>
                @endif
            </dd>
            <dt>{{ __('Mobil') }}</dt>
            <dd>
                @if ($peminjaman->mobil)
                    <b>{{ $peminjaman->mobil->no_polisi }}</b> · {{ $peminjaman->mobil->merek }}
                    <div class="muted">{{ __('Pemilik: :nama', ['nama' => $peminjaman->mobil->pemilik?->nama ?? '-']) }}</div>
                @else
                    -
                @endif
            </dd>
        </dl>
    </div>
</div>

<div class="detail-log">
    <div>{{ __('Diajukan :nama · :waktu', ['nama' => $peminjaman->creator?->name ?? '-', 'waktu' => $jam($peminjaman->created_at)]) }}</div>
    @if ($peminjaman->approved_at)
        <div>
            {{ $peminjaman->status === \App\Modules\Hrms\Models\PeminjamanKendaraan::STATUS_DITOLAK ? __('Ditolak HRD') : __('Disetujui HRD') }}
            {{ __(':nama · :waktu', ['nama' => $peminjaman->approver?->name ?? '-', 'waktu' => $jam($peminjaman->approved_at)]) }}
            @if ($peminjaman->catatan_review)
                — {{ $peminjaman->catatan_review }}
            @endif
        </div>
    @endif
    @if ($peminjaman->assigned_at)
        <div>{{ __('Mobil diserahkan :nama · :waktu', ['nama' => $peminjaman->assigner?->name ?? '-', 'waktu' => $jam($peminjaman->assigned_at)]) }}</div>
    @endif
    @if ($peminjaman->closed_at)
        <div>
            @if ($peminjaman->status === \App\Modules\Hrms\Models\PeminjamanKendaraan::STATUS_DIBATALKAN)
                {{ __('Dibatalkan :nama · :waktu', ['nama' => $peminjaman->closer?->name ?? '-', 'waktu' => $jam($peminjaman->closed_at)]) }}
            @else
                {{ $peminjaman->close_via === 'scan' ? __('Close via scan Security') : __('Close manual') }}
                {{ __(':nama · :waktu', ['nama' => $peminjaman->closer?->name ?? '-', 'waktu' => $jam($peminjaman->closed_at)]) }}
            @endif
        </div>
    @endif
</div>
