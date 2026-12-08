{{-- Isi tumpukan toast pojok kanan bawah: menu yang menunggu tindakan, lalu notifikasi. --}}
@include('partials.action-toasts', ['actions' => $actions])
@include('partials.toasts', ['toasts' => $toasts])
