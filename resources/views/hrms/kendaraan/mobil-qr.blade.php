<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Stiker QR Mobil') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px; font-family: "Segoe UI", system-ui, sans-serif; color: #111; background: #fff; }
        .grid { display: flex; flex-wrap: wrap; gap: 12px; }
        .stiker { width: 7cm; border: 2px solid #111; border-radius: 10px; padding: 10px; text-align: center; page-break-inside: avoid; }
        .stiker svg { width: 5cm; height: 5cm; display: block; margin: 4px auto; }
        .judul { font-size: 11px; font-weight: 700; letter-spacing: .08em; }
        .plat { font-size: 22px; font-weight: 800; letter-spacing: .04em; }
        .info { font-size: 12px; }
        .kode { font-family: Consolas, monospace; font-size: 11px; color: #555; }
        .print { margin-bottom: 16px; padding: 10px 20px; border: 0; border-radius: 999px; background: #2563eb; color: #fff; font-weight: 600; cursor: pointer; }
        @media print { body { padding: 0; } .print { display: none; } }
    </style>
</head>
<body>
<button type="button" class="print" onclick="window.print()">{{ __('Cetak') }}</button>
<div class="grid">
    @forelse ($mobils as $mobil)
        <div class="stiker">
            <div class="judul">{{ __('SCAN DI GERBANG') }}</div>
            {!! $qrs[$mobil->id] !!}
            <div class="plat">{{ $mobil->no_polisi }}</div>
            <div class="info">{{ $mobil->merek }} · {{ $mobil->pemilik?->nama }}</div>
            <div class="kode">{{ $mobil->kode }}</div>
        </div>
    @empty
        <p>{{ __('Belum ada mobil.') }}</p>
    @endforelse
</div>
</body>
</html>
