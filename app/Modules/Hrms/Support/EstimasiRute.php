<?php

namespace App\Modules\Hrms\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cari lokasi tujuan & hitung jarak dari pabrik memakai layanan gratis OpenStreetMap:
 * Nominatim (cari alamat) dan OSRM (jarak rute jalan). Hasil di-cache supaya tidak membebani server publiknya.
 * Kalau OSRM tidak bisa dihubungi, jarak dihitung dari garis lurus × faktor jalan.
 */
class EstimasiRute
{
    /** Jalan raya rata-rata ±30% lebih panjang dari garis lurus. */
    public const FAKTOR_GARIS_LURUS = 1.3;

    public const SUMBER_RUTE = 'rute';

    public const SUMBER_GARIS_LURUS = 'garis_lurus';

    public const SUMBER_MANUAL = 'manual';

    /** Nama aplikasi generik untuk User-Agent (wajib menurut kebijakan pemakaian Nominatim). */
    private const USER_AGENT = 'HRMS-Kendaraan/1.0';

    private const BATAS_HASIL = 8;

    public static function asalTersedia(): bool
    {
        return is_numeric(config('services.kendaraan.asal_lat')) && is_numeric(config('services.kendaraan.asal_lng'));
    }

    /**
     * Cari lokasi di Indonesia. Kosong kalau tidak ketemu; null kalau layanan tidak bisa dihubungi.
     *
     * @return list<array{nama: string, lat: float, lng: float}>|null
     */
    public static function cari(string $query): ?array
    {
        $query = trim($query);

        try {
            return Cache::remember('kendaraan:cari:'.md5(mb_strtolower($query)), now()->addDay(), function () use ($query) {
                $hasil = Http::timeout(8)
                    ->withUserAgent(self::USER_AGENT)
                    ->acceptJson()
                    ->get(rtrim(config('services.kendaraan.nominatim_url'), '/').'/search', [
                        'q' => $query,
                        'format' => 'jsonv2',
                        'countrycodes' => 'id',
                        'limit' => self::BATAS_HASIL,
                        'accept-language' => 'id',
                    ])
                    ->throw()
                    ->json();

                return collect(is_array($hasil) ? $hasil : [])
                    ->filter(fn ($item) => isset($item['lat'], $item['lon'], $item['display_name']))
                    ->map(fn (array $item) => [
                        'nama' => (string) $item['display_name'],
                        'lat' => round((float) $item['lat'], 7),
                        'lng' => round((float) $item['lon'], 7),
                    ])
                    ->values()
                    ->all();
            });
        } catch (ConnectionException|RequestException) {
            return null;
        }
    }

    /**
     * Jarak sekali jalan (km) dari pabrik ke titik tujuan beserta sumbernya.
     *
     * @return array{jarak_km: float, sumber: string}
     */
    public static function jarakDariPabrik(float $lat, float $lng): array
    {
        $asalLat = (float) config('services.kendaraan.asal_lat');
        $asalLng = (float) config('services.kendaraan.asal_lng');
        $kunci = sprintf('kendaraan:rute:%.5f,%.5f:%.5f,%.5f', $asalLat, $asalLng, $lat, $lng);

        $jarakRute = Cache::get($kunci);
        if ($jarakRute === null) {
            $jarakRute = self::jarakOsrm($asalLat, $asalLng, $lat, $lng);
            if ($jarakRute !== null) {
                Cache::put($kunci, $jarakRute, now()->addWeek());
            }
        }

        if ($jarakRute !== null) {
            return ['jarak_km' => round($jarakRute, 1), 'sumber' => self::SUMBER_RUTE];
        }

        return [
            'jarak_km' => round(self::garisLurusKm($asalLat, $asalLng, $lat, $lng) * self::FAKTOR_GARIS_LURUS, 1),
            'sumber' => self::SUMBER_GARIS_LURUS,
        ];
    }

    private static function jarakOsrm(float $asalLat, float $asalLng, float $lat, float $lng): ?float
    {
        try {
            $hasil = Http::timeout(8)
                ->withUserAgent(self::USER_AGENT)
                ->acceptJson()
                ->get(rtrim(config('services.kendaraan.osrm_url'), '/')."/route/v1/driving/{$asalLng},{$asalLat};{$lng},{$lat}", ['overview' => 'false'])
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException) {
            return null;
        }

        $meter = $hasil['routes'][0]['distance'] ?? null;

        return ($hasil['code'] ?? null) === 'Ok' && is_numeric($meter) ? $meter / 1000 : null;
    }

    /**
     * Jarak garis lurus (haversine) dalam km.
     */
    private static function garisLurusKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
