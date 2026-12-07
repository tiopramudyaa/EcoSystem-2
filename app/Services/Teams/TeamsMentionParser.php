<?php

namespace App\Services\Teams;

/**
 * Membaca @mention dari pesan Graph chatMessage, tanpa database.
 *
 * Bentuk mentah dari Graph:
 *
 *   body.content : <p><at id="0">Rani</at>&nbsp;<at id="1">Kusuma</at> tolong cek</p>
 *   mentions     : [{id:0, mentionText:"Rani",   mentioned:{user:{id:"<aad>"}}},
 *                   {id:1, mentionText:"Kusuma", mentioned:{user:{id:"<aad>"}}}]
 *
 * **Satu orang bisa datang sebagai beberapa <at>.** Teams memecah mention nama
 * berspasi per kata, masing-masing dengan id mention sendiri tapi user yang
 * sama. Tanpa penggabungan, "@Rani Kusuma" tampil sebagai "@Rani @Kusuma".
 * Aturannya: <at> yang bersebelahan (hanya dipisah spasi) dan menunjuk target
 * yang sama digabung jadi satu mention.
 *
 * Target yang dikenali:
 *  - `user:<aad object id>` : mention orang.
 *  - `everyone`             : "@Everyone" di group chat (mentioned.conversation).
 *  - null                   : tag, aplikasi/bot, atau bentuk lain; tetap tampil
 *                             sebagai teks "@...", tidak memicu notifikasi.
 */
class TeamsMentionParser
{
    public const EVERYONE = 'everyone';

    /** Warna chip mention employee yang sama dengan composer Quill EcoSystem. */
    private const CHIP_STYLE = 'color: rgb(29, 78, 216);';

    /**
     * Peta id mention -> target.
     *
     * @return array<string,?string>  "0" => "user:<aad>" | "everyone" | null
     */
    public static function targets(array $message): array
    {
        $out = [];

        foreach ($message['mentions'] ?? [] as $mention) {
            if (!isset($mention['id']) || !is_scalar($mention['id'])) {
                continue;
            }

            $out[(string) $mention['id']] = self::targetOf($mention['mentioned'] ?? []);
        }

        return $out;
    }

    /**
     * Target unik yang disebut di pesan, urut kemunculan.
     *
     * @return list<string>
     */
    public static function uniqueTargets(array $message): array
    {
        return array_values(array_unique(array_filter(self::targets($message))));
    }

    /**
     * Ganti setiap kelompok <at> dengan chip "@Label".
     *
     * @param  callable(?string $target, string $mentionText): string  $label
     *         Mengembalikan nama tanpa "@" (mis. nama lengkap employee). Teks
     *         dari Teams dipakai bila callback mengembalikan string kosong.
     */
    public static function rewriteHtml(string $html, array $message, callable $label): string
    {
        if (stripos($html, '<at') === false) {
            return $html;
        }

        $targets = self::targets($message);

        // Satu "run" = deret <at> yang hanya dipisah spasi atau &nbsp;.
        $at  = '<at\b[^>]*>.*?<\/at>';
        $gap = '(?:\s|&nbsp;|&#160;|\x{00A0})*';

        return preg_replace_callback(
            "/{$at}(?:{$gap}{$at})*/isu",
            function (array $m) use ($targets, $label): string {
                preg_match_all('/<at\b([^>]*)>(.*?)<\/at>/isu', $m[0], $tags, PREG_SET_ORDER);

                // Pecah run menjadi segmen bertarget sama yang berurutan.
                $segments = [];
                foreach ($tags as $tag) {
                    $id     = preg_match('/\bid\s*=\s*["\']?([^"\'\s>]+)/i', $tag[1], $idm) ? $idm[1] : null;
                    $target = $id !== null ? ($targets[$id] ?? null) : null;
                    $text   = trim(html_entity_decode(strip_tags($tag[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                    $last = array_key_last($segments);
                    if ($last !== null && $target !== null && $segments[$last]['target'] === $target) {
                        $segments[$last]['text'] = trim($segments[$last]['text'] . ' ' . $text);
                        continue;
                    }

                    $segments[] = ['target' => $target, 'text' => $text];
                }

                $chips = array_map(function (array $s) use ($label): string {
                    $name = trim((string) $label($s['target'], $s['text']));
                    $name = ltrim($name !== '' ? $name : $s['text'], '@');

                    return '<strong style="' . self::CHIP_STYLE . '">@' . e($name) . '</strong>';
                }, $segments);

                return implode(' ', $chips);
            },
            $html
        ) ?? $html;
    }

    private static function targetOf(mixed $mentioned): ?string
    {
        if (!is_array($mentioned)) {
            return null;
        }

        $userId = $mentioned['user']['id'] ?? null;
        if (is_string($userId) && $userId !== '') {
            return 'user:' . $userId;
        }

        if (!empty($mentioned['conversation'])) {
            return self::EVERYONE;
        }

        return null;
    }
}
