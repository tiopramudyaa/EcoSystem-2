<?php

namespace App\Services\Whatsapp;

/**
 * Membaca nomor tiket customer dari email: judul (mis. "[#35640] TEST" atau
 * "Tiket Berhasil Dibuat | Ref: 36904 - ...") lebih
 * dulu, lalu isi email (mis. baris "35640:2955722", nomor sebelum titik dua).
 * Dipakai untuk placeholder {ticket_number} pada pesan WhatsApp.
 */
class TicketNumberReader
{
    public static function read(?string $subject, ?string $body = null): ?string
    {
        if (preg_match('/\[\s*#\s*(\d{3,12})\s*\]/u', (string) $subject, $m)) {
            return $m[1];
        }
        if (preg_match('/(?<![\w#])#(\d{4,12})\b/u', (string) $subject, $m)) {
            return $m[1];
        }

        // Balasan otomatis Freshdesk: "Tiket Berhasil Dibuat | Ref: 36904 - #PTBA ..."
        if (preg_match('/(?<![\w#])Ref\.?\s*:\s*#?(\d{4,12})\b/iu', (string) $subject, $m)) {
            return $m[1];
        }

        $text = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/tr)[^>]*>#i', "\n", (string) $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        // "35640:2955722": minimal 4 digit di kedua sisi supaya jam (17:51) tidak ikut terbaca.
        if (preg_match('/(?<![\d:.,])(\d{4,12}):\d{4,}(?![\d:])/u', $text, $m)) {
            return $m[1];
        }

        return null;
    }
}
