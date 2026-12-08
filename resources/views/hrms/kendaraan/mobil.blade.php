@extends('layouts.app')

@section('title', __('Master Mobil'))

@section('styles')
    .modal-body .field { margin-bottom: 14px; }
    .kode { font-family: ui-monospace, Consolas, monospace; font-weight: 600; font-size: 12px; }
    .ap-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .ap-green { background: #dcfce7; color: #15803d; }
    .ap-amber { background: #fef3c7; color: #92400e; }
    .ap-gray { background: #eef0f4; color: var(--muted); }
    .actions { display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap; }
    .actions form { margin: 0; }
@endsection

@section('content')
<div style="display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 20px;">
    <div>
        <h1 style="font-size: clamp(24px, 3.5vw, 36px); font-weight: 500; letter-spacing: -.03em;">{{ __('Master Mobil') }}</h1>
        <p class="muted" style="margin: 2px 0 0;">{{ __('Cetak QR tiap mobil lalu tempel di mobilnya. Security scan QR ini di gerbang saat keluar & kembali.') }}</p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <form method="GET" style="display: flex; gap: 8px;">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Cari plat / merek / pemilik...') }}" style="width: 240px; border-radius: 999px;">
            <button type="submit" class="btn btn-ghost">{{ __('Cari') }}</button>
        </form>
        <a href="{{ route('hrms.kendaraan.mobil.qr') }}" target="_blank" class="btn btn-ghost" data-turbo="false">{{ __('Cetak Semua QR') }}</a>
        <button type="button" class="btn" data-create>{{ __('+ Tambah Mobil') }}</button>
    </div>
</div>

@if ($errors->mobil->any())
    <div class="alert">{{ $errors->mobil->first() }}</div>
@endif

<div class="card" style="padding: 8px 12px;">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="width: 60px;">{{ __('No') }}</th>
                    <th>{{ __('Plat Nomor') }}</th>
                    <th>{{ __('Merek') }}</th>
                    <th>{{ __('Pemilik') }}</th>
                    <th>{{ __('Kode QR') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th style="text-align: right;">{{ __('Aksi') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($mobils as $mobil)
                    <tr>
                        <td class="muted">{{ $mobils->firstItem() + $loop->index }}</td>
                        <td style="font-weight: 600; white-space: nowrap;">{{ $mobil->no_polisi }}</td>
                        <td>
                            {{ $mobil->merek }}
                            @if ($mobil->keterangan)
                                <div class="small muted">{{ $mobil->keterangan }}</div>
                            @endif
                        </td>
                        <td>
                            <div>{{ $mobil->pemilik?->nama ?? '-' }}</div>
                            <div class="small muted">{{ $mobil->pemilik?->jabatan }} · {{ $mobil->pemilik?->department?->name ?? '-' }}</div>
                        </td>
                        <td class="kode">{{ $mobil->kode }}</td>
                        <td>
                            @if (! $mobil->is_active)
                                <span class="ap-badge ap-gray">{{ __('Nonaktif') }}</span>
                            @elseif ($mobil->peminjamanAktif)
                                <span class="ap-badge ap-amber">{{ __('Dipinjam · :kode', ['kode' => $mobil->peminjamanAktif->kode]) }}</span>
                            @else
                                <span class="ap-badge ap-green">{{ __('Tersedia') }}</span>
                            @endif
                        </td>
                        <td>
                            <div class="actions">
                                <a href="{{ route('hrms.kendaraan.mobil.qr', ['mobil' => $mobil->id]) }}" target="_blank" class="btn btn-ghost btn-sm" data-turbo="false">{{ __('QR') }}</a>
                                <button type="button" class="btn btn-ghost btn-sm" data-edit
                                        data-url="{{ route('hrms.kendaraan.mobil.update', $mobil) }}" data-no_polisi="{{ $mobil->no_polisi }}"
                                        data-merek="{{ $mobil->merek }}" data-pemilik_id="{{ $mobil->pemilik_id }}"
                                        data-keterangan="{{ $mobil->keterangan }}" data-is_active="{{ $mobil->is_active ? 1 : 0 }}">{{ __('Edit') }}</button>
                                <form method="POST" action="{{ route('hrms.kendaraan.mobil.destroy', $mobil) }}" data-confirm="{{ __('Hapus mobil :mobil?', ['mobil' => $mobil->label()]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">{{ __('Hapus') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="muted" style="text-align: center; padding: 32px;">{{ __('Belum ada mobil.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{ $mobils->links() }}

<dialog class="modal" id="mobil-modal">
    <form method="POST" action="{{ route('hrms.kendaraan.mobil.store') }}" id="mobil-form">
        @csrf
        <input type="hidden" name="_method" value="POST">
        <div class="modal-head">
            <h2 id="mobil-title">{{ __('Tambah Mobil') }}</h2>
            <button type="button" class="modal-close" data-close aria-label="{{ __('Tutup') }}">&times;</button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="m-plat">{{ __('Plat Nomor') }}</label>
                <input id="m-plat" type="text" name="no_polisi" maxlength="20" required placeholder="B 1234 XYZ" style="text-transform: uppercase;">
            </div>
            <div class="field">
                <label for="m-merek">{{ __('Merek / Tipe') }}</label>
                <input id="m-merek" type="text" name="merek" maxlength="100" required placeholder="{{ __('Contoh: Toyota Innova') }}">
            </div>
            <div class="field">
                <label for="m-pemilik">{{ __('Pemilik (Asst. Manager ke atas)') }}</label>
                <select id="m-pemilik" name="pemilik_id" required>
                    <option value="">{{ __('- Pilih pemilik -') }}</option>
                    @foreach ($pemilikOptions as $karyawan)
                        <option value="{{ $karyawan->id }}">{{ $karyawan->nama }} — {{ $karyawan->jabatan }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="m-keterangan">{{ __('Keterangan (opsional)') }}</label>
                <input id="m-keterangan" type="text" name="keterangan" maxlength="255" placeholder="{{ __('Contoh: warna hitam') }}">
            </div>
            <input type="hidden" name="is_active" value="0">
            <label class="check" style="margin: 0;"><input type="checkbox" name="is_active" value="1" checked> {{ __('Aktif (bisa dipinjamkan)') }}</label>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-ghost" data-close>{{ __('Batal') }}</button>
            <button type="submit" class="btn">{{ __('Simpan') }}</button>
        </div>
    </form>
</dialog>
@endsection

@push('scripts')
<script>
    (function () {
        var modal = document.getElementById('mobil-modal');
        var form = document.getElementById('mobil-form');
        var storeUrl = {{ Js::from(route('hrms.kendaraan.mobil.store')) }};

        function open(data) {
            form.action = data.url || storeUrl;
            form.elements._method.value = data.url ? 'PUT' : 'POST';
            document.getElementById('mobil-title').textContent = data.url ? __t('Edit Mobil') : __t('Tambah Mobil');
            ['no_polisi', 'merek', 'pemilik_id', 'keterangan'].forEach(function (field) { form.elements[field].value = data[field] || ''; });
            form.querySelector('input[type=checkbox][name=is_active]').checked = data.is_active !== '0';
            modal.showModal();
            form.elements.no_polisi.focus();
        }

        document.querySelector('[data-create]').addEventListener('click', function () { open({}); });
        document.querySelectorAll('[data-edit]').forEach(function (button) {
            button.addEventListener('click', function () { open(button.dataset); });
        });
        document.querySelectorAll('form[data-confirm]').forEach(function (confirmForm) {
            confirmForm.addEventListener('submit', function (event) {
                if (!window.confirm(confirmForm.dataset.confirm)) event.preventDefault();
            });
        });
        modal.querySelectorAll('[data-close]').forEach(function (button) {
            button.addEventListener('click', function () { modal.close(); });
        });
    })();
</script>
@endpush
