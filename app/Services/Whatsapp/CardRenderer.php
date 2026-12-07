<?php

namespace App\Services\Whatsapp;

use RuntimeException;

/**
 * Menggambar kartu ringkasan email (PNG) dengan GD, tanpa browser.
 * Font DejaVu dipakai dari paket dompdf yang sudah terpasang.
 */
class CardRenderer
{
    private const WIDTH = 1000;

    private const MARGIN = 40;

    /** Kolom isi di kanan avatar. */
    private const INDENT = 112;

    private const MAX_BODY_LINES = 24;

    private const BODY_LINE = 30;

    public function isAvailable(): bool
    {
        return function_exists('imagettftext') && function_exists('imagepng') && is_file($this->font());
    }

    /** @return string isi berkas PNG */
    public function render(array $card): string
    {
        if (!$this->isAvailable()) {
            throw new RuntimeException('This server cannot create images (PHP GD with FreeType is missing).');
        }

        $full = self::WIDTH - 2 * self::MARGIN;
        $narrow = self::WIDTH - self::INDENT - self::MARGIN;

        $subject = $this->wrap($card['subject'], $this->font(true), 20, $full, 3);

        $meta = array_filter([
            $card['email'] !== '' ? "From: {$card['email']}" : '',
            $card['cc'] ? 'Cc: ' . implode(', ', array_slice($card['cc'], 0, 2)) . (count($card['cc']) > 2 ? '  +' . (count($card['cc']) - 2) . ' more' : '') : '',
            $card['customer'] !== '' ? "Customer: {$card['customer']}" : '',
        ]);
        $metaLines = [];
        foreach ($meta as $line) {
            array_push($metaLines, ...$this->wrap($line, $this->font(), 12.5, $narrow, 2));
        }

        $body = $this->wrap($card['body'], $this->font(), 14, $narrow, self::MAX_BODY_LINES);

        // Posisi vertikal dihitung dulu agar tinggi gambar pas dengan isinya.
        $labelY = 52;
        $subjectY = $labelY + 44;
        $dividerY = $subjectY + (count($subject) - 1) * 36 + 24;
        $nameY = $dividerY + 48;
        $metaY = $nameY + 32;
        $bodyY = $metaY + count($metaLines) * 26 + 28;
        $footerY = $bodyY + count($body) * self::BODY_LINE + 18;
        $height = $footerY + 34;

        $image = imagecreatetruecolor(self::WIDTH, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        $accent = imagecolorallocate($image, 153, 27, 27);
        $text = imagecolorallocate($image, 17, 24, 39);
        $soft = imagecolorallocate($image, 55, 65, 81);
        $muted = imagecolorallocate($image, 107, 114, 128);
        $line = imagecolorallocate($image, 229, 231, 235);

        imagefilledrectangle($image, 0, 0, self::WIDTH, $height, $white);
        imagefilledrectangle($image, 0, 0, self::WIDTH, 10, $accent);
        imagerectangle($image, 0, 0, self::WIDTH - 1, $height - 1, $line);

        $this->text($image, 12, self::MARGIN, $labelY, $accent, $card['label'], true);
        foreach ($subject as $i => $row) {
            $this->text($image, 20, self::MARGIN, $subjectY + $i * 36, $text, $row, true);
        }
        imageline($image, self::MARGIN, $dividerY, self::WIDTH - self::MARGIN, $dividerY, $line);

        // Avatar berisi huruf awal pengirim.
        $cx = self::MARGIN + 26;
        $cy = $nameY + 8;
        imagefilledellipse($image, $cx, $cy, 52, 52, $accent);
        $initial = mb_strtoupper(mb_substr($card['name'], 0, 1)) ?: '?';
        $box = imagettfbbox(18, 0, $this->font(true), $initial);
        $this->text($image, 18, $cx - (int) (($box[2] - $box[0]) / 2), $cy + 9, $white, $initial, true);

        $name = $this->wrap($card['name'], $this->font(true), 14, 420, 1)[0] ?? '';
        $this->text($image, 14, self::INDENT, $nameY, $text, $name, true);
        $nameBox = imagettfbbox(14, 0, $this->font(true), $name);
        $after = self::INDENT + ($nameBox[2] - $nameBox[0]) + 12;
        $this->text($image, 12.5, $after, $nameY, $muted, trim("{$card['action']}  ·  {$card['date']}", " ·"));

        foreach ($metaLines as $i => $row) {
            $this->text($image, 12.5, self::INDENT, $metaY + $i * 26, $muted, $row);
        }
        foreach ($body as $i => $row) {
            $this->text($image, 14, self::INDENT, $bodyY + $i * self::BODY_LINE, $soft, $row);
        }

        imageline($image, self::MARGIN, $footerY - 8, self::WIDTH - self::MARGIN, $footerY - 8, $line);
        $this->text($image, 11, self::MARGIN, $footerY + 18, $muted, 'EcoSystem  ·  Open the link in the message for the full content');

        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private function text($image, float $size, int $x, int $y, int $color, string $text, bool $bold = false): void
    {
        // GD menerjemahkan "&#65;" menjadi karakter; teks email harus tampil apa adanya.
        imagettftext($image, $size, 0, $x, $y, $color, $this->font($bold), str_replace('&#', '& #', $text));
    }

    /** @return list<string> dipotong sampai $maxLines, baris terakhir diberi "..." */
    private function wrap(string $text, string $font, float $size, int $width, int $maxLines): array
    {
        $fits = function (string $candidate) use ($font, $size, $width): bool {
            $box = imagettfbbox($size, 0, $font, str_replace('&#', '& #', $candidate));

            return $box[2] - $box[0] <= $width;
        };

        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $current = '';
            foreach (preg_split('/ +/', $paragraph) as $word) {
                $candidate = $current === '' ? $word : "{$current} {$word}";
                if ($fits($candidate)) {
                    $current = $candidate;
                    continue;
                }
                if ($current !== '') {
                    $lines[] = $current;
                }
                // Kata yang lebih lebar dari kolom (URL panjang) dipecah per huruf.
                $current = '';
                foreach (mb_str_split($word) as $char) {
                    if (!$fits($current . $char)) {
                        $lines[] = $current;
                        $current = '';
                        if (count($lines) > $maxLines) {
                            break;
                        }
                    }
                    $current .= $char;
                }
            }
            $lines[] = $current;
            if (count($lines) > $maxLines) {
                break;
            }
        }

        if (count($lines) <= $maxLines) {
            return $lines;
        }

        $lines = array_slice($lines, 0, $maxLines);
        $last = rtrim($lines[$maxLines - 1]);
        while ($last !== '' && !$fits("{$last} ...")) {
            $last = mb_substr($last, 0, -1);
        }
        $lines[$maxLines - 1] = trim("{$last} ...");

        return $lines;
    }

    private function font(bool $bold = false): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/' . ($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf'));
    }
}
