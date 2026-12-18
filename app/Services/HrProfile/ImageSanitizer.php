<?php

namespace App\Services\HrProfile;

use InvalidArgumentException;

/**
 * Pembersih gambar foto profil & tanda tangan (HC-D26).
 *
 * Gambar TIDAK pernah disimpan apa adanya. Berkas dibaca, tipe aslinya diperiksa dari ISI (bukan
 * nama/ekstensi/MIME kiriman klien), lalu DIBUAT ULANG lewat GD. Akibatnya:
 *   - metadata EXIF (lokasi GPS, perangkat, waktu) terbuang;
 *   - muatan tersembunyi (mis. skrip PHP yang ditempel di akhir PNG/JPEG - "polyglot") ikut hilang;
 *   - ukuran dibatasi, sehingga gambar raksasa tidak membebani halaman/dokumen cetak.
 * Kegagalan melempar InvalidArgumentException dengan pesan yang aman ditampilkan ke pengguna.
 *
 * Foto → JPEG (maks 800 px, latar putih bila ada transparansi).
 * Tanda tangan → PNG berlatar transparan (maks 600×300 px) agar bisa ditumpuk di dokumen; masukan
 * JPEG dipakai apa adanya tanpa transparansi, kecuali opsi `remove_background` dipilih.
 *
 * Penghapus latar (tanda tangan saja): warna latar = nilai tengah piksel tepi (atau warna pilihan
 * pengguna), tiap piksel dibuat transparan menurut jaraknya dari warna itu. Perhitungannya sama
 * dengan pratinjau di partials/signature-preview.blade.php; bila satu diubah, ubah keduanya.
 */
class ImageSanitizer
{
    public const PHOTO_MAX_BYTES     = 4 * 1024 * 1024; // sama dengan form konsultan ESH ("maks 4 MB")
    public const SIGNATURE_MAX_BYTES = 1 * 1024 * 1024;

    /** Batas piksel masukan (anti "decompression bomb": file kecil, gambar sangat besar). */
    private const MAX_INPUT_PIXELS = 25_000_000;

    private const PHOTO_MAX_SIDE = 800;
    private const SIG_MAX_W      = 600;
    private const SIG_MAX_H      = 300;

    public const DEFAULT_SENSITIVITY = 50;

    /** Di bawah porsi piksel tinta ini hasil penghapusan dianggap kosong. */
    private const MIN_INK_RATIO = 0.002;

    /**
     * @param  string  $kind  'photo' | 'signature'
     * @param  array{remove_background?: bool, sensitivity?: int, background?: array{0:int,1:int,2:int}|null}  $options  hanya untuk tanda tangan
     * @return array{bytes: string, extension: string, mime: string}
     */
    public static function sanitize(string $path, string $kind, array $options = []): array
    {
        if (!in_array($kind, ['photo', 'signature'], true)) {
            throw new InvalidArgumentException('Unknown image kind.');
        }
        if (!extension_loaded('gd')) {
            throw new InvalidArgumentException('Image processing is not available on this server.');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException('The uploaded file could not be read.');
        }

        $size = filesize($path);
        $max  = $kind === 'photo' ? self::PHOTO_MAX_BYTES : self::SIGNATURE_MAX_BYTES;
        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException('The uploaded file is empty.');
        }
        if ($size > $max) {
            throw new InvalidArgumentException('The image is too large. Maximum size is ' . ($max / 1024 / 1024) . ' MB.');
        }

        $info = @getimagesize($path);
        if ($info === false) {
            throw new InvalidArgumentException('The file is not a valid image.');
        }

        [$w, $h, $type] = $info;
        $allowed = $kind === 'photo'
            ? [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP]
            : [IMAGETYPE_PNG, IMAGETYPE_JPEG];
        if (!in_array($type, $allowed, true)) {
            throw new InvalidArgumentException(
                $kind === 'photo' ? 'Photo must be a JPG, PNG or WEBP image.' : 'Signature must be a PNG or JPG image.'
            );
        }
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_INPUT_PIXELS) {
            throw new InvalidArgumentException('The image dimensions are not supported.');
        }

        // Server yang GD-nya dibangun tanpa suatu format tidak punya fungsinya: tanpa penjagaan
        // ini permintaan berakhir "Server Error" tanpa keterangan.
        $reader = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$type];
        if (!function_exists($reader) || ($kind === 'photo' && !function_exists('imagejpeg'))) {
            throw new InvalidArgumentException('This server cannot process ' . strtoupper(image_type_to_extension($type, false)) . ' images yet. Upload a PNG file or contact your administrator.');
        }

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default        => false,
        };
        if (!$src) {
            throw new InvalidArgumentException('The image could not be processed. Please try another file.');
        }

        try {
            return $kind === 'photo' ? self::photo($src, $w, $h) : self::signature($src, $w, $h, $type === IMAGETYPE_PNG, $options);
        } finally {
            imagedestroy($src);
        }
    }

    private static function photo($src, int $w, int $h): array
    {
        [$nw, $nh] = self::fit($w, $h, self::PHOTO_MAX_SIDE, self::PHOTO_MAX_SIDE);
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // latar putih untuk PNG/WEBP transparan
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);

        return ['bytes' => $bytes, 'extension' => 'jpg', 'mime' => 'image/jpeg'];
    }

    private static function signature($src, int $w, int $h, bool $isPng, array $options): array
    {
        [$nw, $nh] = self::fit($w, $h, self::SIG_MAX_W, self::SIG_MAX_H);
        $dst = imagecreatetruecolor($nw, $nh);

        if ($isPng) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            imagealphablending($dst, true);
        } else {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        if (!empty($options['remove_background']) && !self::isTransparent($dst, $nw, $nh)) {
            self::removeBackground(
                $dst,
                $nw,
                $nh,
                (int) ($options['sensitivity'] ?? self::DEFAULT_SENSITIVITY),
                $options['background'] ?? null
            );
        }
        imagesavealpha($dst, true);

        ob_start();
        imagepng($dst, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);

        return ['bytes' => $bytes, 'extension' => 'png', 'mime' => 'image/png'];
    }

    /** Gambar yang sudah transparan (lebih dari 5% piksel) tidak diproses lagi. */
    private static function isTransparent($img, int $w, int $h): bool
    {
        $clear = 0;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) > 2) {
                    $clear++;
                }
            }
        }

        return $clear > $w * $h * 0.05;
    }

    private static function removeBackground($img, int $w, int $h, int $sensitivity, ?array $background): void
    {
        [$br, $bg, $bb] = $background ?? self::edgeColor($img, $w, $h);
        $hi  = 20 + max(0, min(100, $sensitivity)) * 2;
        $lo  = $hi * 0.35;
        $ink = 0;

        imagealphablending($img, false);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $t = (max(abs($r - $br), abs($g - $bg), abs($b - $bb)) - $lo) / ($hi - $lo);
                $t = $t < 0 ? 0 : ($t > 1 ? 1 : $t);
                $t = $t * $t * (3 - 2 * $t); // tepi halus
                if ($t <= 0.004) {
                    imagesetpixel($img, $x, $y, 0x7FFFFFFF);
                    continue;
                }
                // Pulihkan warna tinta dari campuran tinta dan latar supaya tepi tidak berpendar.
                $r = (int) max(0, min(255, round(($r - $br * (1 - $t)) / $t)));
                $g = (int) max(0, min(255, round(($g - $bg * (1 - $t)) / $t)));
                $b = (int) max(0, min(255, round(($b - $bb * (1 - $t)) / $t)));
                imagesetpixel($img, $x, $y, ((127 - (int) round($t * 127)) << 24) | ($r << 16) | ($g << 8) | $b);
                if ($t > 0.5) {
                    $ink++;
                }
            }
        }

        if ($ink < $w * $h * self::MIN_INK_RATIO) {
            throw new InvalidArgumentException('Background removal erased almost the whole image. Lower the sensitivity or turn off Remove background.');
        }
    }

    /** Nilai tengah piksel pada bingkai selebar 6 px. @return array{0:int,1:int,2:int} */
    private static function edgeColor($img, int $w, int $h): array
    {
        $r = $g = $b = [];
        $add = function (int $x, int $y) use ($img, $w, $h, &$r, &$g, &$b) {
            if ($x < 0 || $y < 0 || $x >= $w || $y >= $h) {
                return;
            }
            $c = imagecolorat($img, $x, $y);
            $r[] = ($c >> 16) & 0xFF;
            $g[] = ($c >> 8) & 0xFF;
            $b[] = $c & 0xFF;
        };
        for ($y = 0; $y < $h; $y += 3) {
            for ($x = 0; $x < 6; $x++) {
                $add($x, $y);
                $add($w - 1 - $x, $y);
            }
        }
        for ($x = 0; $x < $w; $x += 3) {
            for ($y = 0; $y < 6; $y++) {
                $add($x, $y);
                $add($x, $h - 1 - $y);
            }
        }
        sort($r);
        sort($g);
        sort($b);
        $mid = intdiv(count($r), 2);

        return [$r[$mid], $g[$mid], $b[$mid]];
    }

    /** Skala ke dalam kotak maxW×maxH tanpa memperbesar. @return array{0:int,1:int} */
    private static function fit(int $w, int $h, int $maxW, int $maxH): array
    {
        $ratio = min($maxW / $w, $maxH / $h, 1);

        return [max(1, (int) round($w * $ratio)), max(1, (int) round($h * $ratio))];
    }
}
