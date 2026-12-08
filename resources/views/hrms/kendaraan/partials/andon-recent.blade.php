{{-- Strip scan gerbang terakhir (keluar / masuk) di atas tabel andon. --}}
@if ($scanTerakhir)
    @php($peminjaman = $scanTerakhir['peminjaman'])
    @php($pemindai = $scanTerakhir['arah'] === 'keluar' ? $peminjaman->scannerKeluar : $peminjaman->closer)
    <div class="recent-box">
        <div class="recent-item">
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm.7 5.3 4 4a1 1 0 0 1 0 1.4l-4 4-1.4-1.4 2.3-2.3H7v-2h6.6l-2.3-2.3z"/></svg>
            <span class="recent-title">{{ __('RECENT SCAN') }}</span>
        </div>
        <span class="vr"></span>
        <div class="recent-item">
            <span @class(['arah', 'arah-keluar' => $scanTerakhir['arah'] === 'keluar', 'arah-masuk' => $scanTerakhir['arah'] === 'masuk'])>
                {{ $scanTerakhir['arah'] === 'keluar' ? __('KELUAR') : __('MASUK') }}
            </span>
        </div>
        <span class="vr"></span>
        <div class="recent-item"><span>{{ __('Plat:') }}</span><b>{{ $peminjaman->mobil?->no_polisi ?? '-' }}</b></div>
        <span class="vr"></span>
        <div class="recent-item"><span>{{ __('Mobil:') }}</span><b>{{ $peminjaman->mobil?->merek ?? '-' }}</b></div>
        <span class="vr"></span>
        <div class="recent-item"><span>{{ __('Peminjam:') }}</span><b>{{ $peminjaman->peminjam?->nama ?? '-' }}</b></div>
        <span class="vr"></span>
        <div class="recent-item">
            <span>{{ __('Scan by:') }}</span>
            <b>
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0z"/></svg>
                {{ $pemindai?->name ?? __('Security') }}
            </b>
        </div>
        <div class="recent-item">
            <b>
                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 5v4.6l3.2 1.9-1 1.7L11 12.7V7z"/></svg>
                {{ $scanTerakhir['waktu']->format('H:i:s') }} {{ $scanTerakhir['waktu']->format('d/m/Y') }}
            </b>
        </div>
    </div>
@endif
