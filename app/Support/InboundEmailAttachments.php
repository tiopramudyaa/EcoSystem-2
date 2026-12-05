<?php

namespace App\Support;

use App\Models\StagingAttachment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lampiran dan gambar inline untuk endpoint relay email (/api/inbound/email).
 *
 * Endpoint relay tidak bisa membaca mailbox asal lewat Graph (mailbox ada di
 * tenant customer), jadi isi berkasnya harus ikut dikirim di payload, dalam
 * bentuk yang sama dengan output trigger Outlook Power Automate:
 *   [{name, contentType, contentBytes (base64), isInline, contentId, size}, ...]
 *
 * Penyimpanan mengikuti pola yang sudah ada:
 *   - gambar inline: disk public, referensi cid: di body diganti /storage/...
 *     (sama dengan EmailController::storeEmailAttachments untuk inbox support@);
 *   - lampiran biasa: staging_attachments (sama dengan upload JARVIES), yang saat
 *     approve dipindah ke ticket_attachment oleh StagingTicketService::approve.
 *
 * Nama berkas di disk selalu acak dan ekstensinya dibatasi ke daftar aman, karena
 * disk public dilayani langsung oleh web server (berkas .php/.html/.svg dari luar
 * tidak boleh pernah tersimpan dengan ekstensi aslinya).
 */
final class InboundEmailAttachments
{
    public const MAX_FILES = 50;
    public const MAX_BYTES = 25 * 1024 * 1024; // sama dengan batas upload lampiran tiket

    private const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp'];

    private const SAFE_EXT = [
        'png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'tif', 'tiff',
        'pdf', 'txt', 'csv', 'log',
        'doc', 'docx', 'xls', 'xlsx', 'xlsm', 'ppt', 'pptx', 'rtf', 'odt', 'ods',
        'zip', 'rar', '7z', 'gz',
        'eml', 'msg',
        'mp4', 'mov', 'mp3', 'wav',
    ];

    private const MIME_EXT = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/jpg'  => 'jpg',
        'image/gif'  => 'gif',
        'image/bmp'  => 'bmp',
        'image/webp' => 'webp',
    ];

    /**
     * Baca dan periksa field `attachments`. Bentuk yang salah (bukan array,
     * terlalu banyak berkas) menghasilkan 422 supaya kesalahan konfigurasi flow
     * terlihat. Berkas tunggal yang bermasalah (base64 rusak, terlalu besar,
     * tanpa isi seperti email terlampir) dilewati dan dilaporkan, supaya email
     * tetap menjadi tiket.
     *
     * @return array{files: list<array{name:string, mime:string, bytes:string, is_inline:bool, content_id:?string}>,
     *               skipped: list<array{name:string, reason:string}>}
     */
    public static function parse(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return ['files' => [], 'skipped' => []];
        }

        // Power Automate mengirim array apa adanya bila ditulis sebagai ekspresi
        // (@triggerOutputs()...), tetapi menjadi string JSON bila dibungkus @{...}.
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw ValidationException::withMessages([
                    'attachments' => 'attachments must be a JSON array of attachment objects.',
                ]);
            }
            $raw = $decoded;
        }

        if (!is_array($raw) || !array_is_list($raw)) {
            throw ValidationException::withMessages([
                'attachments' => 'attachments must be a JSON array of attachment objects.',
            ]);
        }

        if (count($raw) > self::MAX_FILES) {
            throw ValidationException::withMessages([
                'attachments' => 'attachments may not contain more than ' . self::MAX_FILES . ' items.',
            ]);
        }

        $files   = [];
        $skipped = [];

        foreach ($raw as $i => $item) {
            if (!is_array($item)) {
                throw ValidationException::withMessages([
                    "attachments.$i" => 'Each attachment must be an object.',
                ]);
            }

            $item = self::normalizeKeys($item);
            $name = self::cleanName((string) ($item['name'] ?? $item['filename'] ?? '')) ?: 'attachment-' . ($i + 1);

            $content = $item['contentbytes'] ?? null;
            if (!is_string($content) || trim($content) === '') {
                $skipped[] = ['name' => $name, 'reason' => 'no_content'];
                continue;
            }

            $bytes = base64_decode(preg_replace('/\s+/', '', $content), true);
            if ($bytes === false || $bytes === '') {
                $skipped[] = ['name' => $name, 'reason' => 'invalid_base64'];
                continue;
            }

            if (strlen($bytes) > self::MAX_BYTES) {
                $skipped[] = ['name' => $name, 'reason' => 'too_large'];
                continue;
            }

            $mime      = strtolower(trim((string) ($item['contenttype'] ?? ''))) ?: 'application/octet-stream';
            $contentId = trim((string) ($item['contentid'] ?? ''), " \t\n\r\0\x0B<>") ?: null;

            $files[] = [
                'name'       => $name,
                'mime'       => substr($mime, 0, 100),
                'bytes'      => $bytes,
                'is_inline'  => filter_var($item['isinline'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'content_id' => $contentId,
            ];
        }

        return ['files' => $files, 'skipped' => $skipped];
    }

    /**
     * Simpan berkas untuk satu staging dan ganti referensi cid: di body.
     *
     * Gambar dianggap inline hanya kalau contentId-nya memang dirujuk body
     * (cid:...). Berkas bertanda inline yang tidak dirujuk diperlakukan sebagai
     * lampiran biasa supaya tidak hilang dari pandangan validator.
     *
     * @param  list<array{name:string, mime:string, bytes:string, is_inline:bool, content_id:?string}> $files
     * @return array{html:string, attachments:int, inline_images:int}
     */
    public static function store(array $files, string $html, int $stagingId): array
    {
        $disk     = Storage::disk('public');
        $attached = 0;
        $inline   = 0;

        foreach ($files as $file) {
            try {
                $cid = $file['content_id'];

                if ($cid && self::isReferenced($html, $cid) && ($ext = self::imageExt($file))) {
                    $path = "staging-inline-images/{$stagingId}/" . Str::uuid() . '.' . $ext;
                    $disk->put($path, $file['bytes']);
                    $html = self::replaceCid($html, $cid, '/storage/' . $path);
                    $inline++;
                    continue;
                }

                $path = "staging-attachments/{$stagingId}/" . Str::uuid() . '.' . self::safeExt($file['name']);
                $disk->put($path, $file['bytes']);

                StagingAttachment::create([
                    'staging_id'    => $stagingId,
                    'file_name'     => $file['name'],
                    'file_path'     => $path,
                    'file_size'     => strlen($file['bytes']),
                    'mime_type'     => $file['mime'],
                    'original_name' => $file['name'],
                ]);
                $attached++;
            } catch (\Throwable $e) {
                Log::warning('InboundEmailAttachments: gagal menyimpan berkas', [
                    'staging_id' => $stagingId,
                    'name'       => $file['name'],
                    'error'      => $e->getMessage(),
                ]);
            }
        }

        return ['html' => $html, 'attachments' => $attached, 'inline_images' => $inline];
    }

    public static function isReferenced(string $html, string $cid): bool
    {
        return stripos($html, 'cid:' . $cid) !== false || stripos($html, 'cid:<' . $cid . '>') !== false;
    }

    private static function replaceCid(string $html, string $cid, string $url): string
    {
        return str_ireplace(['cid:<' . $cid . '>', 'cid:' . $cid], $url, $html);
    }

    /** Ekstensi gambar untuk inline, atau null bila bukan gambar yang bisa ditampilkan. */
    public static function imageExt(array $file): ?string
    {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (in_array($ext, self::IMAGE_EXT, true)) {
            return $ext;
        }
        return self::MIME_EXT[$file['mime']] ?? null;
    }

    /** Ekstensi untuk nama berkas di disk: hanya dari daftar aman, selain itu "bin". */
    public static function safeExt(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return in_array($ext, self::SAFE_EXT, true) ? $ext : 'bin';
    }

    /** Nama tampilan: tanpa path, tanpa karakter kontrol, maksimal 255 karakter. */
    public static function cleanName(string $name): string
    {
        $name = str_replace(['\\', '/'], '_', $name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        return mb_substr(trim($name), 0, 255);
    }

    /** contentBytes / content_bytes / ContentBytes → contentbytes. */
    private static function normalizeKeys(array $item): array
    {
        $out = [];
        foreach ($item as $key => $value) {
            $out[str_replace(['_', '-'], '', strtolower((string) $key))] = $value;
        }
        return $out;
    }
}
