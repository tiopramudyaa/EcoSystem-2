<?php

namespace App\Services\Teams;

/**
 * Membaca quote-reply dari pesan Graph chatMessage, tanpa database.
 *
 * Balasan yang mengutip pesan lain di Teams datang dengan lampiran:
 *
 *   attachments: [{
 *     id:          "1732680000000",          <- id pesan yang dikutip
 *     contentType: "messageReference",
 *     content:     "{\"messageId\":\"1732680000000\",
 *                    \"messagePreview\":\"Sudah dicek?\",
 *                    \"messageSender\":{\"user\":{\"displayName\":\"Rani\"}}}"
 *   }]
 *
 * dan penanda `<attachment id="1732680000000"></attachment>` di body, di
 * posisi kutipan tampil di Teams. `forwardedMessageReference` (pesan
 * diteruskan) sengaja tidak dianggap reply.
 */
class TeamsReplyParser
{
    /**
     * Pesan yang dikutip, atau null bila pesan ini bukan quote-reply.
     *
     * @return array{message_id:string, sender_name:string, preview:string}|null
     */
    public static function reference(array $message): ?array
    {
        foreach ($message['attachments'] ?? [] as $attachment) {
            if (($attachment['contentType'] ?? null) !== 'messageReference') {
                continue;
            }

            $content = $attachment['content'] ?? null;
            $data = is_string($content) ? json_decode($content, true) : (is_array($content) ? $content : null);
            $data = is_array($data) ? $data : [];

            $id = $data['messageId'] ?? $attachment['id'] ?? null;

            if (!is_scalar($id) || (string) $id === '') {
                continue;
            }

            $sender = $data['messageSender']['user']['displayName']
                ?? $data['messageSender']['application']['displayName']
                ?? '';

            return [
                'message_id'  => (string) $id,
                'sender_name' => trim((string) $sender),
                'preview'     => trim(html_entity_decode(strip_tags((string) ($data['messagePreview'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            ];
        }

        return null;
    }

    /**
     * Ganti penanda <attachment> milik kutipan.
     *
     * Bila pesan asalnya tertaut ($linked), penandanya dibuang: UI tiket sudah
     * menggambar kutipan dari reply_to_id. Bila tidak, penandanya diganti
     * blockquote berisi pengirim dan potongan pesan asal, supaya konteks
     * balasannya tidak hilang.
     */
    public static function rewriteHtml(string $html, array $reference, bool $linked): string
    {
        $quote = $linked ? '' : self::quoteHtml($reference);
        $id    = preg_quote($reference['message_id'], '/');

        $count = 0;
        $out = preg_replace(
            '/<attachment\b[^>]*\bid\s*=\s*["\']?' . $id . '["\']?[^>]*>(?:\s*<\/attachment>)?/i',
            $quote,
            $html,
            1,
            $count
        ) ?? $html;

        // Penanda tidak ditemukan (bentuk body yang lain): kutipan tetap
        // ditaruh di depan supaya konteksnya tidak hilang.
        if ($count === 0 && $quote !== '') {
            $out = $quote . $out;
        }

        return $out;
    }

    /**
     * Blockquote pengirim + potongan pesan asal. Dipakai juga arah keluar
     * (TeamsOutboxService) saat reply native tidak bisa dipasang.
     *
     * @param  array{sender_name:string, preview:string}  $reference
     */
    public static function quoteHtml(array $reference): string
    {
        if ($reference['sender_name'] === '' && $reference['preview'] === '') {
            return '';
        }

        $preview = mb_strlen($reference['preview']) > 200
            ? mb_substr($reference['preview'], 0, 200) . '...'
            : $reference['preview'];

        $who = $reference['sender_name'] !== '' ? '<strong>' . e($reference['sender_name']) . '</strong><br>' : '';

        return '<blockquote>' . $who . e($preview) . '</blockquote>';
    }
}
