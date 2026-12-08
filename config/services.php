<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Dipakai untuk membuat thumbnail halaman pertama PDF di menu ISO. Kosong = otomatis (gswin64c di Windows, gs di Linux).
    'ghostscript' => [
        'path' => env('GHOSTSCRIPT_PATH'),
    ],

    // Estimasi jarak peminjaman kendaraan (HRMS) lewat OpenStreetMap: Nominatim untuk cari alamat, OSRM untuk rute jalan.
    // Titik asal = lokasi pabrik; isi koordinatnya di .env (klik kanan lokasi di Google Maps untuk menyalin lat, lng).
    'kendaraan' => [
        'asal_lat' => env('KENDARAAN_ASAL_LAT'),
        'asal_lng' => env('KENDARAAN_ASAL_LNG'),
        'nominatim_url' => env('KENDARAAN_NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'osrm_url' => env('KENDARAAN_OSRM_URL', 'https://router.project-osrm.org'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
