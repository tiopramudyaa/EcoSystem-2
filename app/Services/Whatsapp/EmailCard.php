<?php

namespace App\Services\Whatsapp;

use App\Models\Customer;
use App\Models\WhatsappOutbox;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Isi kartu ringkasan: data email yang akan digambar CardRenderer.
 *
 * Hanya teks. Gambar di dalam email (tanda tangan, tangkapan layar) tidak ikut,
 * kutipan balasan lama dibuang, dan nilai di dekat kata seperti "password" atau
 * "OTP" disamarkan. Penyamaran ini usaha terbaik, bukan jaminan.
 */
class EmailCard
{
    private const BODY_LIMIT = 4000;

    /** Kata yang menandai nilai rahasia di sekitarnya. */
    private const SECRET = '(?:pass[ ]?word|passwd|passcode|pass|pwd|pw|kata[ _]*sandi|sandi|pin|otp|token|secret|api[ _-]?key)(?:[ _]?(?:nya|ku|mu))?';

    /** @return array<string, mixed>|null null bila sumbernya sudah tidak ada */
    public function forOutbox(WhatsappOutbox $row): ?array
    {
        return $row->event_type === WhatsappOutbox::EVENT_VALIDATION
            ? $this->forValidation($row->source_id)
            : $this->forReply($row->source_id);
    }

    /** Data karangan untuk pratinjau di halaman dan pesan tes. */
    public function sample(string $eventType = WhatsappOutbox::EVENT_VALIDATION): array
    {
        $reply = $eventType === WhatsappOutbox::EVENT_EMAIL_REPLY ? [
            'label'  => 'CUSTOMER REPLY (SAMPLE)  ·  26000001',
            'action' => 'replied via email',
            'body'   => "Dear Tim Helpdesk,\n\nBerikut kami sampaikan bahwa kendala tersebut masih terjadi pagi ini. Mohon informasi perkembangan dan perkiraan penyelesaiannya.\n\nSalam,\nNama Pengirim",
        ] : [];

        return $reply + [
            'label'    => 'VALIDATION REQUEST (SAMPLE)',
            'subject'  => '#CONTOH #FM #Error pada modul Funds Management',
            'name'     => 'Nama Pengirim',
            'action'   => 'reported via email',
            'date'     => $this->formatDate(now()),
            'email'    => 'pengirim@contoh.co.id',
            'cc'       => ['atasan@contoh.co.id', 'tim.finance@contoh.co.id', 'budget@contoh.co.id'],
            'customer' => 'Customer Contoh',
            'body'     => "Dear Tim Helpdesk,\n\nSehubungan dengan proses transfer budget pada system SAP, mohon bantuannya untuk melakukan pengecekan atas nomor dokumen 1234567890.\n\nSebagai informasi, pengajuan transfer budget tersebut sudah diproses oleh tim budgeting, tetapi belum berhasil tertransfer di system.\n\nMohon bantuan pengecekan serta langkah selanjutnya.\n\nSalam,\nNama Pengirim",
        ];
    }

    /**
     * Judul untuk placeholder {subject}: satu baris, nilai rahasia disamarkan,
     * paling banyak 300 karakter. Null bila sumbernya hilang atau tanpa judul.
     */
    public function subjectFor(WhatsappOutbox $row): ?string
    {
        if ($row->event_type === WhatsappOutbox::EVENT_VALIDATION) {
            $title = DB::table('staging_tickets')->where('id', $row->source_id)->value('description');
        } else {
            $t = DB::table('ticket_message as m')
                ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
                ->where('m.id', $row->source_id)
                ->first(['t.description', 't.subject']);
            // Judul ticket ada di `description`; kolom `subject` umumnya kosong.
            $title = trim((string) ($t->description ?? '')) !== '' ? $t->description : ($t->subject ?? '');
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $this->mask($this->clean((string) $title))));

        return $text === '' ? null : mb_substr($text, 0, 300);
    }

    private function forValidation(int $id): ?array
    {
        $s = DB::table('staging_tickets')->where('id', $id)->first();
        if (!$s) {
            return null;
        }

        $web = ($s->channel ?? null) === 'web';

        return [
            'label'    => 'VALIDATION REQUEST',
            'subject'  => $this->mask($this->clean($s->description ?? '')) ?: '(no subject)',
            'name'     => $this->clean($s->sender_name ?? '') ?: ($this->clean($s->name ?? '') ?: (string) ($s->submitted_by_email ?? 'Customer')),
            'action'   => $web ? 'reported via portal' : 'reported via email',
            'date'     => $this->formatDate($s->created_at ?? null),
            'email'    => (string) ($s->submitted_by_email ?? ''),
            'cc'       => $this->addresses($s->cc_emails ?? null),
            'customer' => $this->customerName($s->end_customer_id ?? null, $s->customer_id ?? null),
            'body'     => $this->body($s->email_body_html ?? null, $s->body ?? null),
        ];
    }

    private function forReply(int $id): ?array
    {
        $m = DB::table('ticket_message as m')
            ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
            ->where('m.id', $id)
            ->first(['m.*', 't.subject', 't.description', 't.ticket_number', 't.customer_id', 't.end_customer_id']);
        if (!$m) {
            return null;
        }

        return [
            'label'    => trim('CUSTOMER REPLY  ·  ' . ($m->ticket_number ?? '')),
            // Judul ticket ada di `description`; kolom `subject` umumnya kosong.
            'subject'  => $this->mask($this->clean($m->description ?? '')) ?: ($this->mask($this->clean($m->subject ?? '')) ?: '(no subject)'),
            'name'     => $this->clean($m->sender_name ?? '') ?: (string) ($m->sender_email ?? 'Customer'),
            'action'   => 'replied via email',
            'date'     => $this->formatDate($m->created_at ?? null),
            'email'    => (string) ($m->sender_email ?? ''),
            'cc'       => $this->addresses($m->cc_emails ?? null),
            'customer' => $this->customerName($m->end_customer_id ?? null, $m->customer_id ?? null),
            'body'     => $this->body($m->message_html ?? null, $m->message ?? null),
        ];
    }

    private function customerName(mixed ...$ids): string
    {
        foreach ($ids as $id) {
            if ($id && ($customer = Customer::with('basicData')->find($id))) {
                return $this->clean($customer->display_name);
            }
        }

        return '';
    }

    private function formatDate(mixed $value): string
    {
        if (!$value) {
            return '';
        }

        $date = Carbon::parse($value);
        $zone = config('app.timezone') === 'Asia/Jakarta' ? ' WIB' : '';

        return $date->format('D, j M Y H:i') . $zone;
    }

    /** cc_emails: JSON berisi string atau objek ber-"email"/"address". */
    private function addresses(mixed $value): array
    {
        $list = is_string($value) ? json_decode($value, true) : $value;

        return collect(is_array($list) ? $list : [])
            ->map(fn ($item) => is_array($item) ? ($item['email'] ?? $item['address'] ?? '') : $item)
            ->filter(fn ($item) => is_string($item) && $item !== '')
            ->values()
            ->all();
    }

    private function body(?string $html, ?string $fallback): string
    {
        $source = trim((string) $html) !== '' ? (string) $html : (string) $fallback;
        // Hanya tag HTML sungguhan. "<nama@domain>" di email teks polos bukan tag: bila
        // dianggap HTML, barisnya menyatu dan kutipan lama tidak lagi terdeteksi.
        $isHtml = (bool) preg_match('/<(?:!doctype|!--|\/?(?:html|head|body|div|p|br|span|table|tbody|tr|td|th|a|b|i|u|s|strong|em|font|ul|ol|li|blockquote|img|h[1-6]|meta|style|hr|center|pre|o:p)(?=[\s\/>]))/i', $source);

        $text = $isHtml ? $this->withoutQuotedHtml($source) : $source;

        return $this->mask($this->clean(mb_substr($text, 0, self::BODY_LIMIT))) ?: '(no text in this email)';
    }

    private function withoutQuotedHtml(string $html): string
    {
        $html = (string) preg_replace('/<!--.*?-->|<(head|style|script|title)\b[^>]*>.*?<\/\1>/is', '', $html);

        // Gambar tidak ikut digambar, dan data-URI raksasa membuat pencarian penanda gagal.
        $html = (string) preg_replace('/<img\b[^>]*>/i', '', $html);

        // Potong di penanda kutipan klien email, kecuali bila di atasnya tidak ada teks
        // sama sekali (email terusan: seluruh isinya justru ada di bawah penanda).
        // Sependek apa pun teksnya ("ok"), yang di bawah penanda adalah riwayat lama.
        $marker = '/<[^>]+(?:id="(?:x_)?(?:appendonsend|divRplyFwdMsg)"|class="[^"]*(?:gmail_quote|yahoo_quoted|moz-cite-prefix|OutlookMessageHeader)[^"]*")[^>]*>|<blockquote\b/i';
        $found = preg_match($marker, $html, $match, PREG_OFFSET_CAPTURE);
        if ($found === false) {
            return ''; // tidak bisa memastikan mana kutipan lama: jangan gambar apa pun
        }
        if ($found) {
            $above = substr($html, 0, $match[0][1]);
            if ($this->hasText($this->htmlToText($above))) {
                $html = $above;
            }
        }

        return $this->htmlToText($html);
    }

    private function htmlToText(string $html): string
    {
        $html = (string) preg_replace('/\s+/u', ' ', mb_convert_encoding($html, 'UTF-8', 'UTF-8'));
        $html = (string) preg_replace('/<br\b[^>]*>|<\/(?:tr|li|h[1-6]|div)>/i', "\n", $html);
        $html = (string) preg_replace('/<\/(?:p|table|ul|ol)>/i', "\n\n", $html);
        $html = (string) preg_replace('/<\/t[dh]>/i', ' ', $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function hasText(string $text): bool
    {
        return preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text) !== '';
    }

    /**
     * Khusus isi email. Lebih agresif daripada clean(): lebih baik menyamarkan
     * terlalu banyak, karena teks lengkapnya tetap bisa dibaca lewat link.
     */
    private function mask(string $text): string
    {
        $secret = self::SECRET;

        // "Password SAP: x", "kata sandi adalah x", "User/Password | a / b": sisa baris.
        $text = (string) preg_replace('/\b(' . $secret . ')((?:[ _\/]+[\p{L}\p{N}]{1,20}){0,3}?)([ ]*(?:[:=|]|[ ]-[ ]|\b(?:adalah|is)\b)[ ]*)(?=\S)[^\n]+/iu', '$1$2$3******', $text);

        // Label sendirian di satu baris, nilainya di baris berikut.
        $text = (string) preg_replace('/^((?:' . $secret . ')(?:[ _]+\p{L}{1,12})?[ ]*:?)[ ]*(\n+)(?=\S)[^\n]+$/imu', '$1$2******', $text);

        // Tanpa tanda pemisah (mis. sel tabel): hanya nilai yang berisi angka atau simbol.
        $text = (string) preg_replace('/\b((?:' . $secret . ')(?:[ ]+\p{L}{1,12}){0,2}?[ ]+)(?=\S*[\d!@#$%^&*])\S+/iu', '$1******', $text);

        // Kredensial di dalam alamat: https://user:pass@host
        return (string) preg_replace('#(://)[^/\s:@]+:[^/\s@]+@#', '$1******@', $text);
    }

    private function clean(?string $text): string
    {
        $text = mb_convert_encoding((string) $text, 'UTF-8', 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        // Emoji dan karakter tak terlihat tidak bisa digambar dengan font kartu.
        $text = (string) preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200B}-\x{200F}\x{FEFF}]/u', '', $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', $text);
        $text = str_replace("\t", ' ', $text);

        // Kutipan gaya teks polos.
        $quote = '/^[ ]*(?:-{2,}\s*(?:Original Message|Forwarded message)|_{10,}|(?:On|Pada)\s.{5,200}(?:\n.{0,100})?\s(?:wrote|menulis):|(?:From|Dari)\s*:.+\n(?:.*\n){0,3}?\s*(?:Sent|Date|Dikirim|Tanggal)\s*:)/miu';
        if (preg_match($quote, $text, $match, PREG_OFFSET_CAPTURE)) {
            $above = substr($text, 0, $match[0][1]);
            if ($this->hasText($above)) {
                $text = $above;
            }
        }
        $text = (string) preg_replace('/^[ ]*>.*$/m', '', $text);

        // Usaha terbaik, bukan jaminan: hanya bentuk "label: nilai".
        $text = (string) preg_replace('/\b(password|passwd|passcode|pass|pwd|kata\s*sandi|sandi|pin|otp)\b([ ]*[:=][ ]*)(\S+)/iu', '$1$2******', $text);

        $text = (string) preg_replace('/[ ]{2,}/', ' ', $text);
        $text = (string) preg_replace('/^[ ]+|[ ]+$/m', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
