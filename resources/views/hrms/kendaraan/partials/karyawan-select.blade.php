{{--
    Pilih karyawan seperti dropdown: klik untuk melihat daftar, ketik untuk mencari (nama / NIK).
    Butuh: $name (nama input; multi otomatis jadi $name[]), $label, $url (sumber data JSON [{id, nama, info}]).
    Opsional: $multiple (bisa lebih dari 1), $required, $selected (list [{id, nama, info}]), $placeholder.
    Tampilan memakai CSS kp-* (sms.partials.karyawan-picker-styles); JS di hrms.kendaraan.partials.karyawan-select-script.
--}}
<div>
    <label for="ks-{{ $name }}">{{ __($label) }}</label>
    <div class="kp ks" data-karyawan-select data-name="{{ $name }}" data-url="{{ $url }}"
         @if ($multiple ?? false) data-multiple @endif @if ($required ?? false) data-required @endif
         data-selected="{{ json_encode($selected ?? []) }}">
        <div class="kp-box ks-box">
            <span class="kp-chips"></span>
            <input id="ks-{{ $name }}" type="text" class="kp-search" placeholder="{{ __($placeholder ?? '- Pilih / cari karyawan -') }}"
                   autocomplete="off" role="combobox" aria-expanded="false">
            <svg class="ks-caret" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </div>
        <div class="kp-list" role="listbox" hidden></div>
        <span class="ks-inputs"></span>
    </div>
</div>
