{{-- Toast menu yang menunggu tindakan (approval dll), dari badge menu modul; dipakai layout dan endpoint polling (notifications.toasts). --}}
{{-- Tetap tampil sampai ditutup; id-nya memuat jumlah, jadi kalau jumlahnya berubah toast muncul lagi. --}}
@foreach ($actions as $action)
    <div class="toast" role="alert" data-toast="action-{{ $action['key'] }}-{{ $action['count'] }}">
        <div class="toast-head">
            <div class="toast-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            </div>
            <div style="min-width: 0;">
                <div class="toast-title">{{ $action['title'] }}</div>
                <div class="toast-sub">{{ $action['module'] }}</div>
            </div>
            <button type="button" class="toast-close" data-toast-close aria-label="{{ __('Tutup notifikasi') }}">&times;</button>
        </div>
        <div class="toast-metric"><b>{{ $action['count'] }}</b><span>{{ __('menunggu untuk') }}<br>{{ __('ditindaklanjuti') }}</span></div>
        <div class="toast-foot"><a href="{{ $action['url'] }}" class="toast-btn">{{ __('Tindak lanjuti') }} <span aria-hidden="true">&rarr;</span></a></div>
    </div>
@endforeach
