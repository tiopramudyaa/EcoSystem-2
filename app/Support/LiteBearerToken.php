<?php

namespace App\Support;

/**
 * Bearer token untuk Lite API.
 *
 * Format: base64(ECI|timestamp|employee|signature)
 * signature = HMAC-SHA256("ECI|timestamp|employee", APP_KEY).
 *
 * Tanpa tanda tangan, siapa pun yang tahu ECI karyawan (ECI sama dengan
 * username login dan tampil di daftar karyawan) bisa membuat token sendiri.
 * Dengan tanda tangan, hanya server yang bisa menerbitkan token yang sah.
 * Token lama tanpa tanda tangan (3 bagian) sengaja ditolak.
 */
class LiteBearerToken
{
    public const TYPE = 'employee';

    /** Masa berlaku token dalam detik (24 jam). */
    public const TTL = 86400;

    public static function issue(string $eci, ?int $now = null): string
    {
        $payload = $eci . '|' . ($now ?? time()) . '|' . self::TYPE;

        return base64_encode($payload . '|' . self::sign($payload));
    }

    /**
     * Kembalikan ECI jika token asli dan belum kedaluwarsa, selain itu null.
     */
    public static function verify(string $rawToken, ?int $now = null): ?string
    {
        $decoded = base64_decode($rawToken, true);
        if ($decoded === false) {
            return null;
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 4) {
            return null;
        }

        [$eci, $timestamp, $type, $signature] = $parts;

        if ($eci === '' || $type !== self::TYPE || !ctype_digit($timestamp)) {
            return null;
        }

        $expected = self::sign($eci . '|' . $timestamp . '|' . $type);
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $age = ($now ?? time()) - (int) $timestamp;
        if ($age > self::TTL || $age < -60) {
            return null;
        }

        return $eci;
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }
}
