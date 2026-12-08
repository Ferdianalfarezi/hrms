@extends('layouts.app')

@section('title', $isHistory ? __('History Kendaraan') : __('Peminjaman Kendaraan'))

@section('styles')
    .status-chips { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
    .chip { display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; border-radius: 999px; background: var(--glass); border: 1px solid #fff; font-size: 13px; color: var(--muted); }
    .chip b { color: var(--text); font-weight: 600; }
    .chip.active { background: var(--navy); color: rgba(255,255,255,.8); border-color: var(--navy); }
    .chip.active b { color: #fff; }
    .filters { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
    .filters input[type=search] { width: 280px; border-radius: 999px; }
    td.nowrap, th.nowrap { white-space: nowrap; }
    td { font-size: 13px; }
    td.tujuan { max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
    .detail-sec { padding: 12px 14px; border-radius: 14px; background: var(--soft-2); }
    .detail-sec h3 { font-size: 13px; color: var(--navy); margin-bottom: 8px; }
    .detail-sec dl { display: grid; grid-template-columns: 110px 1fr; gap: 6px 10px; margin: 0; font-size: 13px; }
    .detail-sec dt { color: var(--muted); }
    .detail-sec dd { margin: 0; overflow-wrap: anywhere; }
    .detail-log { margin-top: 14px; font-size: 12px; color: var(--muted); display: grid; gap: 2px; }
    .ap-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .ap-amber { background: #fef3c7; color: #92400e; }
    .ap-blue { background: #dbeafe; color: #1e40af; }
    .ap-green { background: #dcfce7; color: #15803d; }
    .ap-red { background: #fee2e2; color: #b91c1c; }
    .ap-gray { background: #eef0f4; color: var(--muted); }
    .actions { display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap; }
    .actions form { margin: 0; }
    .btn-success { background: var(--success); }
    .kode { font-family: ui-monospace, Consolas, monospace; font-weight: 600; font-size: 12px; }
    dialog.modal.wide { width: min(680px, calc(100% - 32px)); }
    .modal-body .field { margin-bottom: 14px; }
    .modal-body input[type=tel], .modal-body input[type=number], .modal-body input[type=datetime-local] {
        width: 100%; padding: 11px 14px; font: inherit; font-size: 14px; color: var(--text);
        background: var(--glass-strong); border: 1px solid var(--line-strong); border-radius: 12px;
    }
    .estimasi { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-bottom: 14px; }
    .estimasi div { padding: 10px 14px; border-radius: 12px; background: var(--soft-2); }
    .estimasi b { display: block; font-size: 20px; color: var(--navy); }
    .estimasi small { color: var(--muted); font-size: 12px; }
    .lokasi-cari { display: flex; gap: 8px; }
    .lokasi-cari input { flex: 1; min-width: 0; }
    .lokasi-list { margin-top: 4px; max-height: 220px; overflow-y: auto; border: 1px solid var(--line-strong); border-radius: 12px; background: #fff; box-shadow: 0 12px 28px rgba(15, 35, 80, .12); }
    .lokasi-list button { display: block; width: 100%; text-align: left; padding: 8px 12px; border: 0; background: transparent; font: inherit; font-size: 13px; cursor: pointer; color: var(--text); }
    .lokasi-list button:hover { background: var(--soft-2); }
    .lokasi-list .kosong { padding: 10px 12px; font-size: 13px; color: var(--muted); }
    .link-btn { border: 0; background: none; padding: 0; margin-top: 4px; font: inherit; font-size: 12px; color: var(--primary); cursor: pointer; }
    .mobil-dipakai { margin-top: 8px; font-size: 12px; color: var(--danger); }
    @include('sms.partials.karyawan-picker-styles')
    .ks { position: relative; }
    .ks-box { padding-right: 34px; cursor: pointer; }
    .ks-caret { position: absolute; right: 12px; top: 15px; color: var(--muted); pointer-events: none; transition: transform .15s; }
    .ks.open .ks-caret { transform: rotate(180deg); }
    .ks .kp-chip.ks-single { background: transparent; color: var(--text); padding-left: 4px; font-size: 14px; font-weight: 500; }
@endsection

@section('content')
@php
    $chips = collect($statuses)->mapWithKeys(fn ($value) => [$value => __(\App\Modules\Hrms\Models\PeminjamanKendaraan::STATUS[$value]['label'])])->put('', __('Semua'));
    $Peminjaman = \App\Modules\Hrms\Models\PeminjamanKendaraan::class;
@endphp

<div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
    <div>
        <h1 style="font-size: clamp(24px, 3.5vw, 36px); font-weight: 500; letter-spacing: -.03em;">{{ $isHistory ? __('History Kendaraan') : __('Peminjaman Kendaraan') }}</h1>
        <p class="muted" style="margin: 2px 0 0;">
            {{ $isHistory ? __('Peminjaman yang sudah selesai, ditolak, atau dibatalkan.') : __('Pengajuan departemen → approval HRD → penyerahan mobil → scan gerbang Security.') }}
        </p>
    </div>
    @if ($canAjukan && ! $isHistory)
        <button type="button" class="btn" data-open="pengajuan-modal">{{ __('+ Ajukan Kendaraan') }}</button>
    @endif
</div>

@if ($errors->assign->any())
    <div class="alert">{{ $errors->assign->first() }}</div>
@endif

<div class="status-chips">
    @foreach ($chips as $value => $label)
        <a href="{{ route($routeName, array_filter(['status' => $value, 'q' => $search])) }}" @class(['chip', 'active' => $status === $value])>
            {{ $label }} <b>{{ $value === '' ? $statusCounts->sum() : ($statusCounts[$value] ?? 0) }}</b>
        </a>
    @endforeach
</div>

<form method="GET" class="filters">
    @if ($status !== '')
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Cari kode / peminjam / tujuan...') }}">
    <button type="submit" class="btn btn-ghost">{{ __('Cari') }}</button>
    @if ($search !== '')
        <a href="{{ route($routeName, array_filter(['status' => $status])) }}" class="muted small">{{ __('Reset') }}</a>
    @endif
</form>

<div class="card" style="padding: 8px 12px;">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>{{ __('No') }}</th>
                    <th class="nowrap">{{ __('Kode') }}</th>
                    <th>{{ __('Peminjam') }}</th>
                    <th>{{ __('Tujuan') }}</th>
                    <th class="nowrap">{{ __('Keluar') }}</th>
                    <th class="nowrap">{{ __('Kembali') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th style="text-align: right;">{{ __('Aksi') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($peminjamans as $peminjaman)
                    <tr>
                        <td class="muted">{{ $peminjamans->firstItem() + $loop->index }}</td>
                        <td class="nowrap kode">{{ $peminjaman->kode }}</td>
                        <td>
                            <div style="font-weight: 600;">{{ $peminjaman->peminjam?->nama ?? '-' }}</div>
                            <div class="small muted">{{ $peminjaman->department?->name ?? '-' }}</div>
                        </td>
                        <td class="tujuan" title="{{ $peminjaman->tujuan }}">{{ $peminjaman->tujuan }}</td>
                        <td class="nowrap">{{ ($peminjaman->jam_keluar_aktual ?? $peminjaman->jam_keluar_rencana)->format('d/m/y H:i') }}</td>
                        <td class="nowrap">{{ ($peminjaman->jam_kembali_aktual ?? $peminjaman->jam_kembali_rencana)->format('d/m/y H:i') }}</td>
                        <td><span class="ap-badge ap-{{ $peminjaman->statusTone() }}">{{ $peminjaman->statusLabel() }}</span></td>
                        <td>
                            <div class="actions">
                                <button type="button" class="btn btn-sm btn-ghost" data-detail="{{ $peminjaman->id }}" data-kode="{{ $peminjaman->kode }}">{{ __('Detail') }}</button>
                                @if ($peminjaman->status === $Peminjaman::STATUS_MENUNGGU_HRD)
                                    @if ($canApprove)
                                        <form method="POST" action="{{ route('hrms.kendaraan.approve', $peminjaman) }}" data-confirm="{{ __('Setujui peminjaman kendaraan :kode?', ['kode' => $peminjaman->kode]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success">{{ __('Setuju') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('hrms.kendaraan.reject', $peminjaman) }}" data-confirm="{{ __('Tolak peminjaman kendaraan :kode?', ['kode' => $peminjaman->kode]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-danger">{{ __('Tolak') }}</button>
                                        </form>
                                    @elseif ($canAjukan)
                                        <form method="POST" action="{{ route('hrms.kendaraan.cancel', $peminjaman) }}" data-confirm="{{ __('Batalkan pengajuan :kode?', ['kode' => $peminjaman->kode]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-danger">{{ __('Batalkan') }}</button>
                                        </form>
                                    @endif
                                @elseif ($peminjaman->status === $Peminjaman::STATUS_MENUNGGU_KENDARAAN && $canArmada)
                                    <button type="button" class="btn btn-sm" data-assign="{{ $peminjaman->id }}"
                                            data-kode="{{ $peminjaman->kode }}" data-url="{{ route('hrms.kendaraan.assign', $peminjaman) }}">{{ __('Pilih Mobil') }}</button>
                                @elseif ($peminjaman->status === $Peminjaman::STATUS_DIPAKAI)
                                    @if ($canArmada)
                                        <form method="POST" action="{{ route('hrms.kendaraan.close', $peminjaman) }}"
                                              data-confirm="{{ __('Close peminjaman :kode? Waktu keluar / kembali aktual yang belum di-scan Security diisi dengan waktu plan.', ['kode' => $peminjaman->kode]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-danger">{{ __('Close') }}</button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                            <template id="detail-{{ $peminjaman->id }}">@include('hrms.kendaraan.partials.detail')</template>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="muted" style="text-align: center; padding: 24px;">
                            {{ $isHistory ? __('Belum ada history peminjaman kendaraan.') : __('Tidak ada pengajuan kendaraan yang berjalan.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<dialog class="modal wide" id="detail-modal">
    <div class="modal-head">
        <h2>{{ __('Detail Peminjaman') }} · <span class="kode" id="detail-kode"></span></h2>
        <button type="button" class="modal-close" data-close aria-label="{{ __('Tutup') }}">&times;</button>
    </div>
    <div class="modal-body" id="detail-body"></div>
</dialog>

{{ $peminjamans->links() }}

@if ($canAjukan && ! $isHistory)
    @php($err = $errors->pengajuan)
    <dialog class="modal wide" id="pengajuan-modal" data-lock>
        <form method="POST" action="{{ route('hrms.kendaraan.store') }}">
            @csrf
            <div class="modal-head">
                <h2>{{ __('Ajukan Peminjaman Kendaraan') }}</h2>
                <button type="button" class="modal-close" data-close aria-label="{{ __('Tutup') }}">&times;</button>
            </div>
            <div class="modal-body">
                @if ($err->any())
                    <div class="alert">{{ $err->first() }}</div>
                @endif

                <div class="grid-2">
                    <div class="field">
                        @include('hrms.kendaraan.partials.karyawan-select', ['name' => 'peminjam_id', 'label' => 'Peminjam', 'required' => true,
                            'url' => route('hrms.kendaraan.karyawan-options', ['untuk' => 'peminjam']), 'selected' => $oldPeminjam])
                    </div>
                    <div class="field">
                        <label for="f-telp">{{ __('No. Telp Peminjam') }}</label>
                        <input id="f-telp" type="tel" name="no_telp" value="{{ old('no_telp') }}" maxlength="30" placeholder="08xxxxxxxxxx" required>
                    </div>
                </div>

                <div class="field">
                    @include('hrms.kendaraan.partials.karyawan-select', ['name' => 'penumpang_ids', 'label' => 'Penumpang (boleh lebih dari 1)', 'multiple' => true,
                        'url' => route('hrms.kendaraan.karyawan-options'), 'selected' => $oldPenumpang, 'placeholder' => '- Pilih / cari penumpang -'])
                </div>

                <div class="field">
                    <label for="f-tujuan">{{ __('Tujuan') }}</label>
                    <div class="lokasi-cari">
                        <input id="f-tujuan" type="text" name="tujuan" value="{{ old('tujuan') }}" maxlength="255" required autocomplete="off"
                               placeholder="{{ __('Ketik nama tempat / alamat, lalu Enter atau klik Cari') }}">
                        <button type="button" class="btn btn-ghost" id="btn-cari-lokasi">{{ __('Cari') }}</button>
                    </div>
                    <input type="hidden" name="tujuan_lat" id="f-lat" value="{{ old('tujuan_lat') }}">
                    <input type="hidden" name="tujuan_lng" id="f-lng" value="{{ old('tujuan_lng') }}">
                    <div class="lokasi-list" id="lokasi-list" hidden></div>
                    <div class="small muted" id="lokasi-info" style="margin-top: 6px;">
                        @unless ($asalTersedia)
                            {{ __('Lokasi pabrik belum diatur, jarak diisi manual.') }}
                        @endunless
                    </div>
                    <button type="button" class="link-btn" id="btn-manual">{{ __('Lokasi tidak ketemu? Isi jarak manual') }}</button>
                </div>

                <div class="field" id="manual-box" hidden>
                    <label for="f-jarak-manual">{{ __('Perkiraan Jarak Sekali Jalan (km)') }}</label>
                    <input id="f-jarak-manual" type="number" name="jarak_manual" value="{{ old('jarak_manual') }}" min="0.1" max="5000" step="0.1">
                </div>

                <div class="estimasi">
                    <div><small>{{ __('Estimasi jarak (pulang-pergi)') }}</small><b id="est-jarak">-</b></div>
                    <div><small>{{ __('Estimasi konsumsi BBM (:rasio km/L)', ['rasio' => $Peminjaman::KM_PER_LITER]) }}</small><b id="est-bbm">-</b></div>
                </div>
                <div class="small muted" id="est-sumber" style="margin: -6px 0 14px;"></div>

                <div class="grid-2">
                    <div class="field">
                        <label for="f-keluar">{{ __('Jam Keluar') }}</label>
                        <input id="f-keluar" type="datetime-local" name="jam_keluar_rencana" value="{{ old('jam_keluar_rencana') }}" required>
                    </div>
                    <div class="field">
                        <label for="f-kembali">{{ __('Jam Kembali') }}</label>
                        <input id="f-kembali" type="datetime-local" name="jam_kembali_rencana" value="{{ old('jam_kembali_rencana') }}" required>
                    </div>
                </div>

                <div class="field" style="margin-bottom: 0;">
                    <label for="f-keperluan">{{ __('Keperluan (opsional)') }}</label>
                    <input id="f-keperluan" type="text" name="keperluan" value="{{ old('keperluan') }}" maxlength="255">
                </div>
            </div>
            <div class="modal-foot">
                <button type="submit" class="btn">{{ __('Kirim Pengajuan') }}</button>
            </div>
        </form>
    </dialog>
@endif

@if ($canArmada && ! $isHistory)
    <dialog class="modal wide" id="assign-modal">
        <form method="POST" id="assign-form">
            @csrf
            <input type="hidden" name="_assign" value="{{ old('_assign') }}">
            <div class="modal-head">
                <h2>{{ __('Pilih Mobil') }} · <span class="kode" id="assign-kode"></span></h2>
                <button type="button" class="modal-close" data-close aria-label="{{ __('Tutup') }}">&times;</button>
            </div>
            <div class="modal-body">
                @if ($errors->assign->any())
                    <div class="alert">{{ $errors->assign->first() }}</div>
                @endif
                <div class="field" style="margin-bottom: 0;">
                    <label for="f-mobil">{{ __('Mobil') }}</label>
                    <select id="f-mobil" name="mobil_id" required>
                        <option value="">{{ __('- Pilih mobil -') }}</option>
                        @foreach ($mobils as $mobil)
                            @php($dipakai = $mobil->peminjamanAktif)
                            <option value="{{ $mobil->id }}" @disabled($dipakai) @selected(! $dipakai && (string) old('mobil_id') === (string) $mobil->id)>
                                {{ $mobil->no_polisi }} — {{ $mobil->merek }} · {{ $mobil->pemilik?->nama ?? '-' }}{{ $dipakai ? ' — '.__('SEDANG DIPINJAM (:kode, :peminjam s/d :jam)', ['kode' => $dipakai->kode, 'peminjam' => $dipakai->peminjam?->nama ?? '-', 'jam' => $dipakai->jam_kembali_rencana->format('d/m H:i')]) : '' }}
                            </option>
                        @endforeach
                    </select>
                    @php($jumlahDipakai = $mobils->filter(fn ($mobil) => $mobil->peminjamanAktif)->count())
                    @if ($jumlahDipakai > 0)
                        <div class="mobil-dipakai">{{ __(':jumlah mobil sedang dipinjam dan tidak bisa dipilih.', ['jumlah' => $jumlahDipakai]) }}</div>
                    @endif
                    @if ($mobils->isEmpty())
                        <div class="mobil-dipakai">{{ __('Belum ada mobil. Tambahkan dulu di menu Kendaraan → Master Mobil.') }}</div>
                    @endif
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-close>{{ __('Batal') }}</button>
                <button type="submit" class="btn">{{ __('Serahkan Mobil') }}</button>
            </div>
        </form>
    </dialog>
@endif
@endsection

@push('scripts')
@if ($canAjukan && ! $isHistory)
    @include('hrms.kendaraan.partials.karyawan-select-script')
@endif
<script>
    (function () {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.dataset.confirm)) event.preventDefault();
            });
        });

        // Modal ber-data-lock (form pengajuan) hanya tertutup lewat tombol ×: tidak lewat klik di luar modal maupun tombol Esc,
        // supaya isian tidak hilang karena tidak sengaja.
        document.querySelectorAll('dialog.modal').forEach(function (dialog) {
            var locked = dialog.hasAttribute('data-lock');
            dialog.querySelectorAll('[data-close]').forEach(function (button) {
                button.addEventListener('click', function () { dialog.close(); });
            });
            if (locked) {
                dialog.addEventListener('cancel', function (event) { event.preventDefault(); });
                dialog.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') event.preventDefault();
                });
                return;
            }
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) dialog.close();
            });
        });

        document.querySelectorAll('[data-open]').forEach(function (button) {
            button.addEventListener('click', function () { document.getElementById(button.dataset.open).showModal(); });
        });

        // Tujuan: cari lokasi di OpenStreetMap (Enter / tombol Cari), pilih hasilnya, lalu estimasi jarak & BBM langsung muncul.
        // Lokasi tidak ketemu / layanan peta gagal: isi jarak sekali jalan secara manual.
        var tujuan = document.getElementById('f-tujuan');
        if (tujuan) {
            var kmPerLiter = {{ Js::from($Peminjaman::KM_PER_LITER) }};
            var asalTersedia = {{ Js::from($asalTersedia) }};
            var lokasiUrl = {{ Js::from(route('hrms.kendaraan.lokasi')) }};
            var estimasiUrl = {{ Js::from(route('hrms.kendaraan.estimasi')) }};
            var teks = {{ Js::from([
                'mencari' => __('Mencari lokasi...'),
                'kosong' => __('Lokasi tidak ditemukan. Coba kata kunci lain (mis. nama kota / kecamatan), atau isi jarak manual.'),
                'gagal' => __('Layanan peta sedang tidak bisa dihubungi. Isi jarak secara manual.'),
                'minimal' => __('Ketik minimal 3 huruf.'),
                'menghitung' => __('Menghitung rute...'),
                'dipilih' => __('Lokasi dipilih.'),
                'rute' => __('Jarak rute jalan dari pabrik (OpenStreetMap).'),
                'garis_lurus' => __('Server rute tidak bisa dihubungi: perkiraan dari jarak garis lurus × 1,3.'),
                'manual' => __('Jarak diisi manual.'),
            ]) }};
            var lat = document.getElementById('f-lat');
            var lng = document.getElementById('f-lng');
            var list = document.getElementById('lokasi-list');
            var info = document.getElementById('lokasi-info');
            var manualBox = document.getElementById('manual-box');
            var jarakManual = document.getElementById('f-jarak-manual');
            var format = function (angka) { return Number(angka).toLocaleString('id-ID', { maximumFractionDigits: 1 }); };

            var tampilkan = function (jarakPp, bbm, sumber) {
                document.getElementById('est-jarak').textContent = jarakPp > 0 ? format(jarakPp) + ' km' : '-';
                document.getElementById('est-bbm').textContent = jarakPp > 0 ? '± ' + format(bbm) + ' L' : '-';
                document.getElementById('est-sumber').textContent = jarakPp > 0 && sumber ? teks[sumber] : '';
            };

            var setManual = function (aktif) {
                manualBox.hidden = !aktif;
                jarakManual.required = aktif && !lat.value;
                if (aktif) hitungManual();
            };

            var hitungManual = function () {
                if (lat.value) return;
                var sekaliJalan = parseFloat(jarakManual.value);
                if (!(sekaliJalan > 0)) return tampilkan(0);
                var pp = Math.round(sekaliJalan * 20) / 10;
                tampilkan(pp, Math.round(pp / kmPerLiter * 10) / 10, 'manual');
            };

            var hitungRute = function () {
                info.textContent = teks.menghitung;
                fetch(estimasiUrl + '?' + new URLSearchParams({ lat: lat.value, lng: lng.value }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (response) { return response.json().then(function (body) { return { ok: response.ok, body: body }; }); })
                    .then(function (hasil) {
                        if (!hasil.ok) throw new Error(hasil.body.pesan || teks.gagal);
                        info.textContent = teks.dipilih;
                        tampilkan(hasil.body.jarak_km, hasil.body.estimasi_bbm_liter, hasil.body.sumber);
                    })
                    .catch(function (error) {
                        info.textContent = error.message || teks.gagal;
                        lat.value = lng.value = '';
                        setManual(true);
                    });
            };

            var pilih = function (lokasi) {
                // Nama dari OSM sangat panjang; ambil 3 bagian pertama supaya rapi di tabel.
                tujuan.value = lokasi.nama.split(',').slice(0, 3).map(function (bagian) { return bagian.trim(); }).join(', ');
                lat.value = lokasi.lat;
                lng.value = lokasi.lng;
                list.hidden = true;
                setManual(false);
                hitungRute();
            };

            var pesanList = function (pesan) {
                list.innerHTML = '';
                var div = document.createElement('div');
                div.className = 'kosong';
                div.textContent = pesan;
                list.appendChild(div);
                list.hidden = false;
            };

            var cari = function () {
                var query = tujuan.value.trim();
                if (query.length < 3) return pesanList(teks.minimal);
                pesanList(teks.mencari);
                fetch(lokasiUrl + '?' + new URLSearchParams({ q: query }), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (response) { if (!response.ok) throw new Error(); return response.json(); })
                    .then(function (hasil) {
                        if (!hasil.length) return pesanList(teks.kosong);
                        list.innerHTML = '';
                        hasil.forEach(function (lokasi) {
                            var button = document.createElement('button');
                            button.type = 'button';
                            button.textContent = lokasi.nama;
                            button.addEventListener('click', function () { pilih(lokasi); });
                            list.appendChild(button);
                        });
                        list.hidden = false;
                    })
                    .catch(function () { pesanList(teks.gagal); setManual(true); });
            };

            document.getElementById('btn-cari-lokasi').addEventListener('click', cari);
            document.getElementById('btn-manual').addEventListener('click', function () { setManual(true); jarakManual.focus(); });
            tujuan.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') { event.preventDefault(); cari(); }
            });
            // Nama tujuan diubah setelah memilih lokasi: koordinat lama tidak berlaku lagi.
            tujuan.addEventListener('input', function () {
                if (!lat.value) return;
                lat.value = lng.value = '';
                info.textContent = '';
                tampilkan(0);
                setManual(!manualBox.hidden);
            });
            jarakManual.addEventListener('input', hitungManual);

            // Isian awal (validasi gagal) / lokasi pabrik belum diatur.
            if (lat.value && lng.value && asalTersedia) {
                hitungRute();
            } else {
                lat.value = lng.value = '';
                setManual(!asalTersedia || jarakManual.value !== '');
            }

            @if ($errors->pengajuan->any())
                document.getElementById('pengajuan-modal').showModal();
            @endif
        }

        // Detail: isi modal diambil dari <template> baris yang diklik.
        var detailModal = document.getElementById('detail-modal');
        document.querySelectorAll('[data-detail]').forEach(function (button) {
            button.addEventListener('click', function () {
                var template = document.getElementById('detail-' + button.dataset.detail);
                var body = document.getElementById('detail-body');
                body.innerHTML = '';
                body.appendChild(template.content.cloneNode(true));
                document.getElementById('detail-kode').textContent = button.dataset.kode;
                detailModal.showModal();
            });
        });

        // Pilih mobil: mobil yang sedang dipinjam tampil tapi tidak bisa dipilih.
        var assignModal = document.getElementById('assign-modal');
        if (assignModal) {
            var assignForm = document.getElementById('assign-form');
            var openAssign = function (button) {
                assignForm.action = button.dataset.url;
                assignForm.elements._assign.value = button.dataset.assign;
                document.getElementById('assign-kode').textContent = button.dataset.kode;
                assignModal.showModal();
            };

            document.querySelectorAll('[data-assign]').forEach(function (button) {
                button.addEventListener('click', function () { openAssign(button); });
            });

            var reopen = {{ Js::from($errors->assign->any() ? old('_assign') : null) }};
            var reopenButton = reopen && document.querySelector('[data-assign="' + reopen + '"]');
            if (reopenButton) openAssign(reopenButton);
        }
    })();
</script>
@endpush
