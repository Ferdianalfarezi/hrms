<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Halaman gerbang (andon & scan) publik tanpa layout aplikasi: kalau dibuka lewat Turbo harus dimuat penuh. --}}
    <meta name="turbo-visit-control" content="reload">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/HRms.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: Montserrat, "Segoe UI", system-ui, sans-serif; background: #000; color: #fff; overflow-x: hidden; }
        a { color: inherit; }

        .andon-head { display: grid; grid-template-columns: 170px 1fr 220px; border: 3px solid #fff; }
        .andon-head > div { display: flex; align-items: center; justify-content: center; padding: 10px; }
        .andon-head > div:not(:last-child) { border-right: 3px solid #fff; }
        .andon-head img { width: 130px; height: auto; display: block; }
        .andon-title { font-size: clamp(24px, 4vw, 52px); font-weight: 800; letter-spacing: .02em; text-align: center; }
        .clock { text-align: center; font-weight: 700; font-size: 24px; line-height: 1.25; }

        .badges { display: flex; gap: 10px; flex-wrap: wrap; }
        .badge-box { min-width: 150px; padding: 8px 14px; font-weight: 700; }
        .badge-box small { display: block; font-size: 12px; opacity: .9; }
        .badge-box b { font-size: 30px; line-height: 1.1; }
        .bg-amber { background: #d97706; } .bg-green { background: #15803d; } .bg-blue { background: #1d4ed8; }
        .blink { animation: blink 1s steps(1) infinite; }
        @keyframes blink { 50% { opacity: .25; } }

        @media (max-width: 720px) {
            .andon-head { grid-template-columns: 1fr; }
            .andon-head > div:not(:last-child) { border-right: 0; border-bottom: 3px solid #fff; }
            .andon-head img { width: 90px; }
            .clock { font-size: 18px; }
        }
        /* Header ringkas satu baris (halaman scan di HP / tablet pos Security). */
        .compact .andon-head { grid-template-columns: 64px 1fr auto; border-width: 2px; }
        .compact .andon-head > div { padding: 6px 10px; }
        .compact .andon-head > div:not(:last-child) { border-right: 2px solid #fff; border-bottom: 0; }
        .compact .andon-head img { width: 52px; }
        .compact .andon-title { font-size: 16px; letter-spacing: .04em; }
        .compact .clock { font-size: 12px; line-height: 1.3; }
        @yield('styles')
    </style>
</head>
<body class="@yield('body-class')">
<div class="andon-head">
    <div><img src="{{ asset('images/step-logo.png') }}" alt="Logo"></div>
    <div class="andon-title">@yield('heading')</div>
    <div class="clock" id="clock">--/--/----<br>--:--:--</div>
</div>

@yield('content')

<script>
    (function () {
        function pad(n) { return String(n).padStart(2, '0'); }
        function tick() {
            var now = new Date();
            document.getElementById('clock').innerHTML = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear()
                + '<br>' + pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
        }
        tick();
        setInterval(tick, 1000);
    })();
</script>
@stack('scripts')
</body>
</html>
