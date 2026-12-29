<?php

namespace App\Support;

/**
 * Nama kota atau kabupaten dari alamat GPS (display_name OpenStreetMap), mis.
 * "..., Mampang Prapatan, Jakarta Selatan, Daerah Khusus Ibukota Jakarta, 12150, Indonesia"
 * menjadi "Jakarta Selatan". Alamat yang bentuknya tidak dikenali menghasilkan null,
 * supaya report tidak pernah memuat tebakan.
 * Awalan wilayah dibuang: "Kota Bekasi" dan "Kabupaten Bekasi" (juga "Kab Bekasi") sama-sama menjadi "Bekasi".
 */
class GpsCity
{
    private const PROVINCES = [
        'aceh', 'sumatera utara', 'sumatera barat', 'riau', 'kepulauan riau', 'jambi', 'sumatera selatan',
        'bengkulu', 'lampung', 'kepulauan bangka belitung', 'bangka belitung', 'daerah khusus ibukota jakarta',
        'daerah khusus jakarta', 'dki jakarta', 'jawa barat', 'jawa tengah', 'daerah istimewa yogyakarta',
        'di yogyakarta', 'jawa timur', 'banten', 'bali', 'nusa tenggara barat', 'nusa tenggara timur',
        'kalimantan barat', 'kalimantan tengah', 'kalimantan selatan', 'kalimantan timur', 'kalimantan utara',
        'sulawesi utara', 'sulawesi tengah', 'sulawesi selatan', 'sulawesi tenggara', 'sulawesi barat',
        'gorontalo', 'maluku', 'maluku utara', 'papua', 'papua barat', 'papua barat daya', 'papua selatan',
        'papua tengah', 'papua pegunungan',
    ];

    /** Nama pulau atau wilayah yang kadang disisipkan sesudah provinsi. */
    private const ISLANDS = ['jawa', 'sumatera', 'kalimantan', 'sulawesi', 'nusa tenggara', 'kepulauan maluku', 'papua'];

    /** Awalan jenis wilayah di depan nama kota atau kabupaten (yang terpanjang lebih dulu). */
    private const PREFIX = 'Kota Administrasi|Kabupaten Administrasi|Kotamadya|Kabupaten|Kota|Kab\\.?|Kodya';

    public static function from(?string $address): ?string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $address)), 'strlen'));
        if (count($parts) < 3 || mb_strtolower((string) array_pop($parts)) !== 'indonesia') {
            return null;
        }
        if ($parts && preg_match('/^\d{5}$/', end($parts))) {
            array_pop($parts);
        }
        // Pulau hanya dibuang bila berada sesudah provinsi ("Jawa Barat, Jawa").
        $last = count($parts) - 1;
        if ($last > 0 && in_array(mb_strtolower($parts[$last]), self::ISLANDS, true)
            && in_array(mb_strtolower($parts[$last - 1]), self::PROVINCES, true)) {
            array_pop($parts);
        }
        if (!$parts || !in_array(mb_strtolower((string) array_pop($parts)), self::PROVINCES, true)) {
            return null;
        }

        return $parts ? self::withoutPrefix((string) end($parts)) : null;
    }

    /** Alamat lengkap dengan awalan "Kota" atau "Kabupaten" pada nama kotanya dibuang. */
    public static function cleanAddress(?string $address): ?string
    {
        $city = self::from($address);

        return $city === null ? $address : preg_replace('/(^|, )(?:' . self::PREFIX . ')\\s+(' . preg_quote($city, '/') . ')(?=,)/iu', '$1$2', $address);
    }

    private static function withoutPrefix(string $name): string
    {
        return preg_replace('/^(?:' . self::PREFIX . ')\\s+/iu', '', $name);
    }
}
