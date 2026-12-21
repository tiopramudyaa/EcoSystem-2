<?php

namespace App\Services\Teams;

/**
 * Mention dan reply untuk pesan yang DIKIRIM dari EcoSystem ke Teams (fase 4
 * dan 5 rencana mention/reply dua arah), tanpa database dan tanpa Graph.
 *
 * Keduanya dirakit sebagai badan `chatMessage` Graph dan dikirim lewat cabang
 * "Send a Microsoft Graph HTTP request" flow 7 (cabang yang sama dengan kartu
 * berkas), bukan lewat aksi "Get an @mention token" di designer. Alasannya:
 * mention dan reply native hanya bisa lewat badan Graph, dan logikanya jadi
 * hidup di kode yang bisa diuji, bukan di ekspresi designer.
 *
 * Bentuk mention:
 *
 *   body.content: "... <at id=\"0\">Tio Pramudya</at> ..."
 *   mentions:     [{id:0, mentionText:"Tio Pramudya",
 *                   mentioned:{user:{id:"<aad>", displayName:"…", userIdentityType:"aadUser"}}}]
 *
 * Bentuk reply (cerminan yang dibaca {@see TeamsReplyParser}):
 *
 *   body.content: "<attachment id=\"1797845656571\"></attachment>..."
 *   attachments:  [{id:"1797845656571", contentType:"messageReference",
 *                   content:"{\"messageId\":…,\"messagePreview\":…,\"messageSender\":{…}}"}]
 */
class TeamsOutboundReferences
{
    /** Batas orang per mention role, supaya satu @role tidak menandai puluhan orang. */
    public const MAX_ROLE_MEMBERS = 20;

    /**
     * Ganti "@Nama" di HTML dengan tag <at> untuk orang yang ADA di chat.
     *
     * Spec yang tidak punya satu pun anggota chat, atau yang "@Nama"-nya tidak
     * ditemukan di teks, dibiarkan sebagai teks biasa: lebih baik nama tanpa
     * notifikasi daripada pesan yang ditolak Graph.
     *
     * Nama terpanjang diproses dulu, sehingga "@Rizqi Akbar" tidak dipotong oleh
     * spec "@Rizqi". Tag <at> yang sudah dipasang tidak mengandung "@", jadi
     * tidak bisa dicocokkan ulang oleh spec berikutnya.
     *
     * @param  list<array{label:string, emails:list<string>, role?:bool}>  $specs
     * @param  array<string,array{email:?string,display_name:?string}>  $roster  dikunci AAD object id
     * @param  array<string,string>  $guestIds  email (huruf kecil) => AAD object id guest
     * @return array{html:string, mentions:list<array>}
     */
    public static function applyMentions(string $html, array $specs, array $roster, array $guestIds = []): array
    {
        $byEmail = [];

        foreach ($roster as $aadId => $member) {
            $email = mb_strtolower(trim((string) ($member['email'] ?? '')));

            if ($email !== '') {
                $byEmail[$email] = (string) $aadId;
            }
        }

        usort($specs, static fn ($a, $b) => mb_strlen((string) $b['label']) <=> mb_strlen((string) $a['label']));

        $mentions = [];

        foreach ($specs as $spec) {
            $label = trim((string) ($spec['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $people = [];

            foreach ($spec['emails'] ?? [] as $email) {
                $key   = mb_strtolower(trim((string) $email));
                $aadId = $byEmail[$key] ?? null;

                // Guest: roster bisa tidak membawa email, tetapi object id-nya
                // sudah tercatat saat ia diundang.
                if ($aadId === null && isset($guestIds[$key]) && isset($roster[$guestIds[$key]])) {
                    $aadId = $guestIds[$key];
                }

                if ($aadId !== null && !isset($people[$aadId])) {
                    $people[$aadId] = (string) ($roster[$aadId]['display_name'] ?? '');
                }
            }

            if ($people === []) {
                continue;
            }

            $isRole = !empty($spec['role']);

            if ($isRole) {
                $people = array_slice($people, 0, self::MAX_ROLE_MEMBERS, true);
            }

            $pattern = '/@' . preg_quote(e($label), '/') . '(?![\p{L}\p{N}_])/iu';

            $html = preg_replace_callback($pattern, function (array $m) use ($people, $isRole, &$mentions) {
                $text = mb_substr($m[0], 1);

                if (!$isRole) {
                    $aadId = (string) array_key_first($people);

                    return self::tag($mentions, $aadId, html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $people[$aadId]);
                }

                // @role: nama role tetap tampil, anggotanya ditandai satu per satu.
                $tags = [];

                foreach ($people as $aadId => $displayName) {
                    $name   = $displayName !== '' ? $displayName : $text;
                    $tags[] = self::tag($mentions, (string) $aadId, $name, $displayName);
                }

                return '@' . $text . ' (' . implode(', ', $tags) . ')';
            }, $html) ?? $html;
        }

        return ['html' => $html, 'mentions' => $mentions];
    }

    /**
     * Satu tag <at> dan entri mentions-nya. Teks di dalam tag harus sama persis
     * dengan mentionText, kalau tidak Graph menolak pesannya.
     */
    private static function tag(array &$mentions, string $aadId, string $text, string $displayName): string
    {
        $id = count($mentions);

        $mentions[] = [
            'id'          => $id,
            'mentionText' => $text,
            'mentioned'   => [
                'user' => [
                    'id'               => $aadId,
                    'displayName'      => $displayName !== '' ? $displayName : $text,
                    'userIdentityType' => 'aadUser',
                ],
            ],
        ];

        return '<at id="' . $id . '">' . e($text) . '</at>';
    }

    /**
     * Lampiran `messageReference` untuk reply native, dari pesan Teams yang
     * dibaca lewat GET /chats/{id}/messages/{id}. Null kalau pengirim pesan
     * asalnya tidak bisa dikenali (mis. pesan sistem).
     */
    public static function referenceAttachment(array $original): ?array
    {
        $id   = (string) ($original['id'] ?? '');
        $user = $original['from']['user'] ?? null;

        if (!preg_match('/^\d{1,64}$/', $id) || !is_array($user) || empty($user['id'])) {
            return null;
        }

        $preview = trim(html_entity_decode(
            strip_tags((string) preg_replace('#<attachment\b[^>]*>(?:\s*</attachment>)?#i', '', (string) ($original['body']['content'] ?? ''))),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        ));
        // Pesan dari EcoSystem diawali "Nama · EcoSystem" + garis pemisah; di
        // kutipan garisnya jadi ": " supaya penulis aslinya tetap terbaca.
        $preview = (string) preg_replace('/\s*-{5,}\s*/u', ': ', $preview);
        $preview = trim((string) preg_replace('/\s+/u', ' ', $preview));

        if (mb_strlen($preview) > 200) {
            $preview = mb_substr($preview, 0, 200) . '...';
        }

        return [
            'id'          => $id,
            'contentType' => 'messageReference',
            'content'     => json_encode([
                'messageId'      => $id,
                'messagePreview' => $preview,
                'messageSender'  => [
                    'application' => null,
                    'device'      => null,
                    'user'        => [
                        'userIdentityType' => 'aadUser',
                        'id'               => (string) $user['id'],
                        'displayName'      => (string) ($user['displayName'] ?? ''),
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /** Penanda posisi kutipan di badan pesan, pasangan referenceAttachment(). */
    public static function referenceTag(array $attachment): string
    {
        return '<attachment id="' . e((string) $attachment['id']) . '"></attachment>';
    }
}
