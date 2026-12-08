@extends('hrms.kendaraan.gerbang-layout')

@section('title', __('Monitoring Kendaraan'))
@section('heading', __('MONITORING KENDARAAN'))

@section('styles')
    /* Selalu satu baris: kalau layar sempit, nama yang panjang dipotong "…" (bukan turun baris). */
    .recent-box { display: flex; align-items: center; justify-content: center; gap: 18px; flex-wrap: nowrap; overflow: hidden; margin: 14px 16px 12px; padding: 8px 20px; outline: 2px solid #fff; font-size: 17px; }
    .recent-item { display: flex; align-items: center; gap: 8px; white-space: nowrap; min-width: 0; flex: 0 1 auto; }
    .recent-item b { overflow: hidden; text-overflow: ellipsis; }
    .recent-item:first-child, .recent-item:last-child, .vr { flex: none; }
    .recent-item b { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; }
    .recent-item svg { width: 18px; height: 18px; flex: none; }
    .recent-title { font-size: 13px; font-weight: 700; letter-spacing: .03em; }
    .vr { width: 1px; height: 30px; background: rgba(255, 255, 255, .2); }
    .arah { padding: 3px 10px; font-weight: 800; font-size: 15px; }
    .arah-keluar { background: #15803d; } .arah-masuk { background: #1d4ed8; }

    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; border: 2px solid #fff; }
    th, td { border: 1px solid #fff; padding: 6px 8px; text-align: center; vertical-align: middle; }
    th { background: #1a1a1a; font-size: 18px; letter-spacing: .04em; white-space: nowrap; }
    td { background: #0a0a0a; font-size: 20px; font-weight: 500; }
    tbody tr:nth-child(even) td { background: #0f0f0f; }
    td.kiri { text-align: left; }
    td small { display: block; font-size: 14px; color: #cbd5e1; }
    td .dept { color: #cbd5e1; }
    .st { display: inline-block; padding: 6px 12px; font-weight: 800; font-size: 16px; white-space: nowrap; }
    .st-belum { background: #d97706; } .st-menunggu { background: #1d4ed8; } .st-luar { background: #15803d; } .st-delay { background: #dc2626; }
    .empty { padding: 40px; color: #9ca3af; font-size: 20px; }

    .pager { padding: 14px 16px 24px; }
    .pagination { display: flex; gap: 6px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
    .pagination li > * { display: block; padding: 6px 12px; border: 1px solid #fff; font-size: 15px; text-decoration: none; }
    .pagination li.active > * { background: #fff; color: #000; }
    .pagination li.disabled > * { color: #6b7280; border-color: #444; }
@endsection

@section('content')
<div id="andon-recent">
    @include('hrms.kendaraan.partials.andon-recent')
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>{{ __('MOBIL') }}</th>
                <th>{{ __('PEMINJAM') }}</th>
                <th>{{ __('NO TELP') }}</th>
                <th>{{ __('TUJUAN') }}</th>
                <th>{{ __('KELUAR') }}</th>
                <th>{{ __('KEMBALI') }}</th>
                <th>{{ __('STATUS') }}</th>
            </tr>
        </thead>
        <tbody id="andon-rows">
            @include('hrms.kendaraan.partials.andon-rows')
        </tbody>
    </table>
</div>

<div class="pager" id="andon-pager">{{ $dipakai->links() }}</div>
@endsection

@push('scripts')
<script>
    (function () {
        // Ikut filter pencarian / halaman yang sedang dibuka.
        var rowsUrl = {{ Js::from(route('kendaraan.andon.rows')) }} + window.location.search;

        // Tabel, scan terakhir, dan halaman dimuat ulang tiap 5 detik tanpa me-refresh halaman.
        function refresh() {
            fetch(rowsUrl, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
                .then(function (response) { if (!response.ok) throw new Error(response.status); return response.text(); })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    ['rows', 'recent', 'pager'].forEach(function (id) {
                        document.getElementById('andon-' + id).innerHTML = doc.getElementById(id).innerHTML;
                    });
                })
                .catch(function () { /* coba lagi di putaran berikutnya */ });
        }
        setInterval(function () { if (!document.hidden) refresh(); }, 5000);
    })();
</script>
@endpush
