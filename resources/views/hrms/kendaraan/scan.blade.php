@extends('hrms.kendaraan.gerbang-layout')

@section('title', __('Scan Gerbang Kendaraan'))
@section('heading', __('SCAN GERBANG'))
@section('body-class', 'compact')

@section('styles')
    body { background: #1a1a1a; }
    .wrap { padding: 16px; max-width: 640px; margin: 0 auto; }
    .card { background: #fff; color: #111827; border-radius: 12px; box-shadow: 0 2px 8px rgba(0, 0, 0, .25); overflow: hidden; margin-bottom: 16px; }
    .card-body { padding: 24px 20px; }

    .scan-head { text-align: center; margin-bottom: 18px; }
    .scan-head svg { width: 56px; height: 56px; color: #111827; }
    .scan-head h1 { margin: 8px 0 4px; font-size: 24px; font-weight: 700; }
    .scan-head p { margin: 0; color: #6b7280; font-size: 14px; }
    .scan-input { display: flex; border: 2px solid #dee2e6; border-radius: 10px; overflow: hidden; transition: border-color .2s, box-shadow .2s; }
    .scan-input:focus-within { border-color: #0d6efd; box-shadow: 0 0 0 4px rgba(13, 110, 253, .15); }
    .scan-input span { display: flex; align-items: center; justify-content: center; width: 60px; background: #212529; color: #fff; flex: none; }
    .scan-input span svg { width: 26px; height: 26px; }
    .scan-input input { flex: 1; min-width: 0; height: 60px; border: 0; outline: none; padding: 0 14px; font: inherit; font-size: 22px; font-weight: 700; letter-spacing: 1px; text-align: center; text-transform: uppercase; color: #111827; }
    .scan-input input::placeholder { color: #9ca3af; text-transform: none; letter-spacing: 0; }
    .scan-status { text-align: center; color: #6b7280; font-size: 14px; margin-top: 12px; min-height: 20px; }

    .result { display: none; border-radius: 12px; padding: 16px 18px; margin-bottom: 16px; color: #fff; }
    .result.show { display: block; animation: pulse .3s ease; }
    .result.keluar { background: #15803d; }
    .result.masuk { background: #1d4ed8; }
    .result.gagal { background: #b91c1c; }
    .result-arah { font-size: 30px; font-weight: 800; line-height: 1.15; }
    .result-pesan { font-size: 15px; font-weight: 600; margin-top: 4px; opacity: .95; }
    .result-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 16px; margin-top: 12px; font-size: 15px; }
    .result-grid span { display: block; font-size: 11px; opacity: .8; }
    @keyframes pulse { 0% { transform: scale(1); } 50% { transform: scale(1.03); } 100% { transform: scale(1); } }

    .recent-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; background: #212529; color: #fff; }
    .recent-head b { display: flex; align-items: center; gap: 8px; font-size: 16px; }
    .recent-head svg { width: 20px; height: 20px; }
    .recent-head .count { background: #f8f9fa; color: #111827; font-size: 12px; font-weight: 700; padding: 3px 8px; border-radius: 6px; }
    .recent-item { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding: 14px 18px; border-bottom: 1px solid #e5e7eb; }
    .recent-item:first-child { background: #f8f9fa; border-left: 4px solid #000; }
    .recent-item:last-child { border-bottom: 0; }
    .recent-item h3 { margin: 0 0 2px; font-size: 18px; font-weight: 700; }
    .recent-item .meta { color: #6b7280; font-size: 13px; }
    .recent-item .waktu { text-align: right; flex: none; }
    .recent-item .waktu b { display: block; font-size: 16px; }
    .tag { display: inline-block; padding: 1px 8px; border-radius: 4px; color: #fff; font-size: 11px; font-weight: 800; margin-top: 4px; }
    .tag-keluar { background: #15803d; } .tag-masuk { background: #1d4ed8; }
    .recent-empty { text-align: center; padding: 36px 16px; color: #6b7280; }
    @media (max-width: 420px) { .result-grid { grid-template-columns: 1fr; } }
@endsection

@section('content')
<div class="wrap">
    <div class="card">
        <div class="card-body">
            <div class="scan-head">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/>
                    <rect x="7" y="7" width="4" height="4" rx=".5"/><rect x="13" y="7" width="4" height="4" rx=".5"/><rect x="7" y="13" width="4" height="4" rx=".5"/>
                    <path d="M13 13h2v2M17 15v2h-2M15 17h-2"/>
                </svg>
                <h1>{{ __('Scan QR Mobil') }}</h1>
                <p>{{ __('Scan QR di mobil atau ketik plat nomor. Scan pertama = keluar, scan berikutnya = kembali.') }}</p>
            </div>

            <form id="scan-form" autocomplete="off">
                <label class="scan-input" for="scan-input">
                    <span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 5v14M7 5v14M11 5v14M15 5v14M19 5v14M3 3h4M17 3h4M3 21h4M17 21h4" stroke-width="1.6"/></svg>
                    </span>
                    <input id="scan-input" name="kode" placeholder="{{ __('Scan QR disini..') }}" autofocus>
                </label>
            </form>
            <div class="scan-status" id="scan-status"></div>
        </div>
    </div>

    <div class="result" id="scan-result" role="status" aria-live="polite"></div>

    <div class="card" id="recent-card">
        <div class="recent-head">
            <b>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                {{ __('Data scan terakhir') }}
            </b>
            <span class="count">{{ __(':jumlah terakhir', ['jumlah' => count($scanTerbaru)]) }}</span>
        </div>
        @forelse ($scanTerbaru as $scan)
            @php($peminjaman = $scan['peminjaman'])
            <div class="recent-item">
                <div>
                    <h3>{{ $peminjaman->mobil?->no_polisi ?? '-' }}</h3>
                    <div class="meta">{{ $peminjaman->mobil?->merek }} · {{ $peminjaman->peminjam?->nama }} ({{ $peminjaman->department?->name ?? '-' }})</div>
                    <div class="meta">{{ \Illuminate\Support\Str::limit($peminjaman->tujuan, 60) }}</div>
                </div>
                <div class="waktu">
                    <b>{{ $scan['waktu']->format('H:i') }}</b>
                    <span class="tag tag-{{ $scan['arah'] }}">{{ $scan['arah'] === 'keluar' ? __('KELUAR') : __('MASUK') }}</span>
                </div>
            </div>
        @empty
            <div class="recent-empty">{{ __('Belum ada scan hari ini') }}</div>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var input = document.getElementById('scan-input');
        var form = document.getElementById('scan-form');
        var result = document.getElementById('scan-result');
        var status = document.getElementById('scan-status');
        var scanUrl = {{ Js::from(route('kendaraan.scan.store')) }};
        var pageUrl = {{ Js::from(route('kendaraan.scan')) }};
        var labels = {{ Js::from([
            'keluar' => __('KELUAR'),
            'masuk' => __('MASUK'),
            'gagal' => __('GAGAL'),
            'pemilik' => __('Pemilik Mobil'),
            'peminjam' => __('Peminjam'),
            'department' => __('Departemen'),
            'no_telp' => __('No. Telp'),
            'penumpang' => __('Penumpang'),
            'tujuan' => __('Tujuan'),
            'keluar_rencana' => __('Keluar Plan'),
            'keluar_aktual' => __('Keluar Aktual'),
            'kembali_rencana' => __('Kembali Plan'),
            'kembali_aktual' => __('Kembali Aktual'),
            'error' => __('Gagal terhubung ke server. Coba scan lagi.'),
            'memproses' => __('Memproses...'),
        ]) }};
        var busy = false;
        var hideTimer = null;

        function el(tag, className, text) {
            var node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function show(kind, payload) {
            result.className = 'result';
            void result.offsetWidth;
            result.className = 'result show ' + kind;
            result.innerHTML = '';
            result.appendChild(el('div', 'result-arah', labels[kind] + (payload.detail && payload.detail.mobil ? ' · ' + payload.detail.mobil : '')));
            result.appendChild(el('div', 'result-pesan', payload.pesan || ''));
            if (payload.detail) {
                var grid = el('div', 'result-grid');
                ['pemilik', 'peminjam', 'department', 'no_telp', 'penumpang', 'tujuan', 'keluar_rencana', 'keluar_aktual', 'kembali_rencana', 'kembali_aktual'].forEach(function (key) {
                    if (!(key in payload.detail)) return;
                    var cell = el('div');
                    cell.appendChild(el('span', '', labels[key]));
                    cell.appendChild(document.createTextNode(payload.detail[key] || '-'));
                    grid.appendChild(cell);
                });
                result.appendChild(grid);
            }
            clearTimeout(hideTimer);
            hideTimer = setTimeout(function () { result.className = 'result'; }, 30000);
        }

        // Muat ulang daftar "Data scan terakhir" dari server setelah scan.
        function refreshRecent() {
            fetch(pageUrl, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
                .then(function (response) { return response.text(); })
                .then(function (html) {
                    var baru = new DOMParser().parseFromString(html, 'text/html').getElementById('recent-card');
                    if (baru) document.getElementById('recent-card').innerHTML = baru.innerHTML;
                })
                .catch(function () {});
        }

        // Scanner barcode mengetik kode lalu menekan Enter.
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var kode = input.value.trim();
            if (!kode || busy) return;
            busy = true;
            input.value = '';
            status.textContent = labels.memproses;

            fetch(scanUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ kode: kode }),
            })
                .then(function (response) { return response.json().catch(function () { return { ok: false, pesan: labels.error }; }); })
                .then(function (payload) {
                    show(payload.ok ? payload.arah : 'gagal', payload);
                    if (payload.ok) refreshRecent();
                })
                .catch(function () { show('gagal', { pesan: labels.error }); })
                .finally(function () { busy = false; status.textContent = ''; input.focus(); });
        });

        // Layar kiosk: kolom scan selalu siap menerima scan berikutnya.
        document.addEventListener('click', function (event) {
            if (event.target.closest('form')) return;
            setTimeout(function () { input.focus(); }, 0);
        });
        input.focus();
    })();
</script>
@endpush
