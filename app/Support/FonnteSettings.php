<?php

namespace App\Support;

use App\Models\AppConfig;
use App\Models\WhatsappOutbox;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Konfigurasi integrasi Fonnte (satu baris JSON di app_configs).
 *
 * Dibaca langsung dari database, tanpa cache 5 menit milik AppConfig::get():
 * mematikan integrasi harus berlaku pada run scheduler berikutnya.
 * Token disimpan terenkripsi (APP_KEY) dan tidak pernah dikirim ke browser.
 */
class FonnteSettings
{
    public const KEY = 'integration.fonnte';

    public const LINK_PLACEHOLDER = '{link}';

    /** Nomor tiket customer yang dibaca dari judul atau isi email; boleh dipakai di pesan. */
    public const TICKET_NUMBER_PLACEHOLDER = '{ticket_number}';

    /** Link ke tiket di Freshdesk Sinergi; hanya untuk kejadian dari customer Sinergi. */
    public const SINERGI_LINK_PLACEHOLDER = '{sinergi_link}';

    public const SINERGI_TICKET_URL = 'https://sinergilestari.freshdesk.com/a/tickets/';

    /** Customer Sinergi beserta end customer-nya. */
    public const SINERGI_CUSTOMER_CODE = 'SML';

    /** Judul tiket (subject email), satu baris. */
    public const SUBJECT_PLACEHOLDER = '{subject}';

    /** Pesan yang dipakai grup: dua pesan standar, atau satu "Caption Sinergi" untuk kedua jenis. */
    public const TEMPLATE_STANDARD = 'standard';

    public const TEMPLATE_CAPTION_SINERGI = 'caption_sinergi';

    /** Caption Sinergi: satu pesan untuk permintaan baru maupun balasan customer. */
    public const DEFAULT_CAPTION_SINERGI = "Dear Tim AMS,\n\nMohon dibantu cek dan follow up ticket berikut\n{subject}\n{sinergi_link}\n\nTerima kasih. 🙏";

    /** Pesan untuk permintaan baru di Ticket Validation. */
    public const DEFAULT_TEMPLATE = "Dear Tim Helpdesk,\n\nTerdapat *ticket baru* yang menunggu validasi.\nMohon bantuannya untuk melakukan pengecekan dan tindak lanjut melalui link berikut:\n\n{link}\n\nTerima kasih. 🙏";

    /** Pesan untuk balasan email customer pada ticket yang sudah ada. */
    public const DEFAULT_REPLY_TEMPLATE = "Dear Tim Helpdesk,\n\nCustomer telah mengirimkan *balasan* pada ticket berikut.\nMohon bantuannya untuk meninjau dan menindaklanjuti balasan tersebut melalui link berikut:\n\n{link}\n\nTerima kasih. 🙏";

    /** Grup hanya menerima customer yang dipilih. */
    public const MODE_ONLY = 'only';

    /** Grup menerima semua customer KECUALI yang dipilih. */
    public const MODE_EXCEPT = 'except';

    /**
     * Isi placeholder pesan. Kalau nomor tiket tidak ditemukan di email, baris yang
     * memuat {ticket_number} dihapus supaya pesan tidak berisi tanda kurung kosong.
     *
     * {sinergi_link} hanya menjadi link Freshdesk untuk kejadian Sinergi yang nomor
     * tiketnya terbaca. Selain itu diisi link EcoSystem, atau barisnya dihapus bila
     * pesan sudah memuat {link}: pesan tidak boleh kehilangan link atau berisi dobel.
     *
     * {subject} adalah judul tiket; tanpa judul, barisnya dihapus. Semua placeholder
     * diisi dalam satu putaran, jadi teks "{link}" di dalam judul tidak ikut diganti.
     */
    public static function render(string $template, string $link, ?string $ticketNumber, bool $isSinergi = false, ?string $subject = null): string
    {
        $hasNumber = $ticketNumber !== null && $ticketNumber !== '';

        if ($isSinergi && $hasNumber) {
            $template = str_replace(self::SINERGI_LINK_PLACEHOLDER, self::SINERGI_TICKET_URL . $ticketNumber, $template);
        } elseif (str_contains($template, self::LINK_PLACEHOLDER)) {
            $template = self::withoutLines($template, self::SINERGI_LINK_PLACEHOLDER);
        } else {
            $template = str_replace(self::SINERGI_LINK_PLACEHOLDER, self::LINK_PLACEHOLDER, $template);
        }

        if (!$hasNumber) {
            $template = self::withoutLines($template, self::TICKET_NUMBER_PLACEHOLDER);
        }
        if ($subject === null || $subject === '') {
            $template = self::withoutLines($template, self::SUBJECT_PLACEHOLDER);
        }

        return strtr($template, [
            self::LINK_PLACEHOLDER          => $link,
            self::TICKET_NUMBER_PLACEHOLDER => (string) $ticketNumber,
            self::SUBJECT_PLACEHOLDER       => (string) $subject,
        ]);
    }

    private static function withoutLines(string $template, string $placeholder): string
    {
        return implode("\n", array_filter(
            explode("\n", $template),
            fn (string $line) => !str_contains($line, $placeholder)
        ));
    }

    public static function all(): array
    {
        $raw = AppConfig::where('key', self::KEY)->value('value');
        $saved = $raw ? (json_decode($raw, true) ?: []) : [];

        // Bentuk lama (satu grup) dibaca sebagai satu aturan "hanya customer ini".
        if (!isset($saved['routes']) && !empty($saved['group_id'])) {
            $saved['routes'] = [[
                'group_id'     => $saved['group_id'],
                'group_name'   => $saved['group_name'] ?? '',
                'mode'         => self::MODE_ONLY,
                'customer_ids' => $saved['customer_ids'] ?? [],
            ]];
        }
        unset($saved['group_id'], $saved['group_name'], $saved['customer_ids']);

        // Grup yang disimpan sebelum ada pilihan jenis pesan menerima keduanya, seperti dulu.
        $saved['routes'] = array_map(
            fn (array $route) => $route + ['send_validation' => true, 'send_reply' => true, 'message_template' => self::TEMPLATE_STANDARD],
            $saved['routes'] ?? []
        );

        return array_merge([
            'enabled'             => false,
            'token'               => null,
            // [['group_id', 'group_name', 'mode', 'customer_ids', 'attach_image', 'send_validation', 'send_reply', 'message_template'], ...]
            'routes'              => [],
            // Grup terpisah untuk peringatan gangguan dan masa aktif; boleh kosong.
            'admin_group_id'      => '',
            'admin_group_name'    => '',
            'template'            => self::DEFAULT_TEMPLATE,
            'reply_template'      => self::DEFAULT_REPLY_TEMPLATE,
            'caption_template'    => self::DEFAULT_CAPTION_SINERGI,
            // Hanya kejadian dengan id di ATAS batas ini yang dikirim.
            'baseline_staging_id' => 0,
            'baseline_message_id' => 0,
        ], $saved);
    }

    public static function save(array $settings): void
    {
        AppConfig::set(self::KEY, json_encode($settings, JSON_UNESCAPED_UNICODE), 'Fonnte (WhatsApp) integration');
    }

    public static function encryptToken(string $token): string
    {
        return Crypt::encryptString($token);
    }

    public static function token(?array $settings = null): ?string
    {
        $stored = ($settings ?? self::all())['token'];
        if (!$stored) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable $e) {
            Log::warning('FonnteSettings: stored token cannot be decrypted (APP_KEY changed?)');
            return null;
        }
    }

    /** Aktif DAN lengkap: baru boleh memindai dan mengirim. */
    public static function isReady(?array $settings = null): bool
    {
        $settings ??= self::all();

        return $settings['enabled']
            && self::token($settings) !== null
            && !empty($settings['routes'])
            && collect($settings['routes'])->every(fn (array $route) => self::routeIsComplete($route));
    }

    /** "Semua kecuali" boleh tanpa customer (artinya semua customer). Minimal satu jenis pesan harus dipilih. */
    public static function routeIsComplete(array $route): bool
    {
        return ($route['group_id'] ?? '') !== ''
            && (($route['mode'] ?? self::MODE_ONLY) === self::MODE_EXCEPT || !empty($route['customer_ids']))
            && (self::routeSends($route, WhatsappOutbox::EVENT_VALIDATION) || self::routeSends($route, WhatsappOutbox::EVENT_EMAIL_REPLY));
    }

    /** Grup ini memakai Caption Sinergi (satu pesan untuk semua jenis), bukan dua pesan standar. */
    public static function routeUsesCaption(array $route): bool
    {
        return ($route['message_template'] ?? self::TEMPLATE_STANDARD) === self::TEMPLATE_CAPTION_SINERGI;
    }

    /** Teks pesan untuk satu grup dan jenis kejadian. */
    public static function templateFor(array $settings, array $route, string $eventType): string
    {
        if (self::routeUsesCaption($route)) {
            return $settings['caption_template'];
        }

        return $eventType === WhatsappOutbox::EVENT_EMAIL_REPLY ? $settings['reply_template'] : $settings['template'];
    }

    /** Apakah grup ini menerima jenis pesan itu (permintaan baru atau balasan customer). Bawaan: ya. */
    public static function routeSends(array $route, string $eventType): bool
    {
        return $eventType === WhatsappOutbox::EVENT_EMAIL_REPLY
            ? (bool) ($route['send_reply'] ?? true)
            : (bool) ($route['send_validation'] ?? true);
    }
}
