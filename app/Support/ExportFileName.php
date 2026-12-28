<?php

namespace App\Support;

/** Nama berkas export (tanpa ekstensi): default Nama_Kode_Periode, boleh diganti pengguna. */
class ExportFileName
{
    private const MAX = 150;

    /** Gabungkan bagian dengan "_"; spasi di dalam bagian juga menjadi "_", bagian kosong dilewati. */
    public static function make(string ...$parts): string
    {
        $parts = array_map(fn ($p) => trim(preg_replace('/\s+/u', '_', self::clean($p)) ?? '', '_-'), $parts);

        return mb_substr(implode('_', array_filter($parts, 'strlen')), 0, self::MAX);
    }

    /** Nama dari pengguna bila masih bermakna setelah dibersihkan, selain itu default. */
    public static function resolve(mixed $requested, string $default): string
    {
        $name = is_string($requested) ? preg_replace('/\.(pdf|xlsx)$/i', '', trim($requested)) : '';
        $name = trim(mb_substr(self::clean($name), 0, self::MAX), " .");

        return $name !== '' ? $name : $default;
    }

    /** Buang karakter yang dilarang untuk nama berkas. */
    private static function clean(string $value): string
    {
        return trim(preg_replace('/[\\\\\/:*?"<>|%\x00-\x1F\x7F]+/u', '-', $value) ?? '', " .");
    }
}
