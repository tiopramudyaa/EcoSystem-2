<?php

namespace App\Services\Teams;

use App\Models\Employee;
use App\Models\TeamsGuestUser;
use App\Models\TeamsOutboxItem;
use App\Models\TicketMessage;
use App\Models\TicketMessageTeams;
use App\Models\TicketTeamsChat;
use App\Services\PowerAutomateService;
use App\Support\TeamsEligibility;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Internal note EcoSystem -> group chat Teams, lewat antrean + flow 7.
 *
 * Kenapa antrean dan bukan kirim langsung (design §5): user tidak ikut menunggu
 * Power Automate, kegagalan bisa di-retry, dan kegagalan TERLIHAT SEBAGAI DATA
 * (`status='failed'` + `last_error`) alih-alih menghilang jadi satu baris log -
 * pelajaran langsung dari kasus email jadi draft diam-diam.
 *
 * Kenapa lewat Power Automate dan bukan Graph seperti arah masuknya:
 * `POST /chats/{id}/messages` TIDAK tersedia untuk izin aplikasi (hanya
 * `Teamwork.Migrate.All`, untuk migrasi). Asimetri itu bukan pilihan gaya.
 *
 * Lihat docs/teams-chat-sync-design.md §8.
 */
class TeamsOutboxService
{
    /** Garis pemisah antara header pengirim dan isi pesan di Teams. */
    private const DIVIDER = '-----------------------------------------';

    public function __construct(
        private readonly PowerAutomateService $powerAutomate,
        private readonly TeamsFileService $files,
        private readonly TeamsChatService $chats,
        private readonly TeamsGraphClient $graph,
    ) {
    }

    /** Mention dan reply native ke Teams (fase 4 dan 5), lihat config teams_sync.outbound_refs. */
    public function refsEnabled(): bool
    {
        return (bool) config('services.teams_sync.outbound_refs');
    }

    public function isEnabled(): bool
    {
        return (bool) config('services.teams_sync.enabled')
            && (bool) config('services.teams_sync.outbound');
    }

    // ─── Mengantre ───────────────────────────────────────────────────────────

    /**
     * Masukkan satu internal note ke antrean kirim.
     *
     * Mengembalikan null untuk semua kondisi "tidak perlu dikirim" - itu jalur
     * normal, bukan kegagalan.
     */
    public function queue(TicketMessage $message): ?TeamsOutboxItem
    {
        if (!$this->isEnabled()) {
            return null;
        }

        if (!$this->shouldSend($message)) {
            return null;
        }

        $chat = TicketTeamsChat::where('ticket_id', $message->ticket_id)->first();

        if (!$chat || !$chat->sync_enabled) {
            return null;
        }

        // unique(ticket_message_id) di DB adalah penjaga sesungguhnya; cek ini
        // hanya supaya jalur normal tidak melempar exception.
        if (TeamsOutboxItem::where('ticket_message_id', $message->id)->exists()) {
            return null;
        }

        return TeamsOutboxItem::create([
            'ticket_id'         => $message->ticket_id,
            'chat_id'           => $chat->chat_id,
            'ticket_message_id' => $message->id,
            'payload'           => $this->buildPayload(
                $message,
                $chat,
                ($message->sender_name ?: 'EcoSystem') . ' · EcoSystem'
            ),
        ]);
    }

    /**
     * Masukkan pesan customer yang masuk ke tiket (email, atau balasan lewat
     * Jarvies) ke antrean kirim.
     *
     * Jalur masuk KETIGA ke outbox, dan seperti queueMeeting() sengaja tidak
     * menumpang shouldSend(): pesan customer bukan internal note, dan aturan
     * "hanya internal note" itu tetap benar untuk jalur note. Pesan customer
     * diteruskan supaya tim di group chat ikut melihat balasan customer tanpa
     * membuka tiket (permintaan 19 Okt 2026).
     *
     * Tidak ada risiko gema: flow 7 memposting atas nama akun koneksi, dan pesan
     * dari akun itu diabaikan TeamsInboundService - jadi salinan ini tidak akan
     * kembali ke tiket sebagai internal note.
     */
    public function queueCustomerMessage(TicketMessage $message): ?TeamsOutboxItem
    {
        if (!$this->isEnabled()) {
            return null;
        }

        if ($message->is_internal_note || $message->sender_type === 'employee' || $message->is_deleted) {
            return null;
        }

        $chat = TicketTeamsChat::where('ticket_id', $message->ticket_id)->first();

        if (!$chat || !$chat->sync_enabled) {
            return null;
        }

        if (TeamsOutboxItem::where('ticket_message_id', $message->id)->exists()) {
            return null;
        }

        $from = trim((string) $message->sender_email) ?: trim((string) $message->sender_name);

        if ($this->plainBody($message) === '') {
            return null;
        }

        return TeamsOutboxItem::create([
            'ticket_id'         => $message->ticket_id,
            'chat_id'           => $chat->chat_id,
            'ticket_message_id' => $message->id,
            'payload'           => $this->buildPayload(
                $message,
                $chat,
                'From Customer' . ($from !== '' ? ' (' . $from . ')' : '')
            ),
        ]);
    }

    /**
     * Masukkan balasan karyawan ke customer ke antrean kirim.
     *
     * Jalur masuk KEEMPAT ke outbox, pasangan queueCustomerMessage(): dengan
     * keduanya, tim di group chat melihat percakapan dengan customer dari dua
     * arah tanpa membuka tiket (permintaan 28 Okt 2026). Seperti jalur customer,
     * sengaja tidak menumpang shouldSend() - aturan "hanya internal note" tetap
     * benar untuk jalur note.
     *
     * Balasan yang emailnya GAGAL tidak diteruskan: customer tidak menerimanya,
     * jadi menampilkannya di grup sebagai "balasan ke customer" menyesatkan.
     * Balasan tanpa penerima email (status null, channel web) tetap diteruskan -
     * customer masih melihatnya di portal Jarvies.
     *
     * Tidak ada risiko gema, alasannya sama dengan queueCustomerMessage().
     */
    public function queueAgentReply(TicketMessage $message): ?TeamsOutboxItem
    {
        if (!$this->isEnabled()) {
            return null;
        }

        if ($message->is_internal_note || $message->sender_type !== 'employee' || $message->is_deleted) {
            return null;
        }

        if ($message->email_status === 'failed') {
            return null;
        }

        $chat = TicketTeamsChat::where('ticket_id', $message->ticket_id)->first();

        if (!$chat || !$chat->sync_enabled) {
            return null;
        }

        if (TeamsOutboxItem::where('ticket_message_id', $message->id)->exists()) {
            return null;
        }

        if ($this->plainBody($message) === '') {
            return null;
        }

        return TeamsOutboxItem::create([
            'ticket_id'         => $message->ticket_id,
            'chat_id'           => $chat->chat_id,
            'ticket_message_id' => $message->id,
            'payload'           => $this->buildPayload(
                $message,
                $chat,
                ($message->sender_name ?: 'EcoSystem') . ' · Reply to Customer'
            ),
        ]);
    }

    /**
     * Antre pesan customer yang belum masuk outbox - jaring pengaman untuk
     * pesan yang tidak melewati hook queueCustomerMessage().
     *
     * Kasus utamanya JARVIES: balasan customer dari portal ditulis LANGSUNG ke
     * tabel `ticket_message` bersama (TicketController::addComment di JARVIES),
     * bukan lewat API EcoSystem. Terbukti 19 Okt 2026.
     *
     * Batasannya disengaja:
     *  - hanya pesan yang dibuat SETELAH group chatnya ada (pesan pertama
     *    tiket diantre saat approve, lihat StagingTicketController);
     *  - hanya dalam jendela customer_sweep_minutes, supaya menyalakan fitur ini
     *    tidak membanjiri grup dengan pesan lama;
     *  - pesan berumur < 30 detik ditunda ke sapuan berikutnya: lampirannya
     *    ditulis JARVIES sesaat SETELAH barisnya, dan pesan yang tersapu di
     *    antaranya akan terkirim tanpa berkas.
     *
     * @return int jumlah pesan yang diantre
     */
    public function sweepCustomerMessages(): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }

        $minutes = max(1, (int) config('services.teams_sync.customer_sweep_minutes', 120));
        $helpdesk = mb_strtolower(trim((string) config('services.microsoft_graph.sender_email')));
        $outbox   = (new TeamsOutboxItem())->getTable();

        $ids = DB::table('ticket_message as m')
            ->join('ticket_teams_chat as c', 'c.ticket_id', '=', 'm.ticket_id')
            ->where('c.sync_enabled', true)
            ->where('m.is_internal_note', false)
            ->where(fn ($q) => $q->where('m.is_deleted', false)->orWhereNull('m.is_deleted'))
            // Customer, atau pengirim email yang tidak cocok dengan data
            // customer (processInbox menyimpannya sebagai 'system'). Pesan
            // sistem EcoSystem sendiri tidak punya sender_email eksternal.
            ->where(fn ($q) => $q->where('m.sender_type', 'customer')
                ->orWhere(fn ($q) => $q->where('m.sender_type', 'system')
                    ->where('m.channel', 'email')
                    ->whereNotNull('m.sender_email')
                    ->whereRaw('LOWER(m.sender_email) <> ?', [$helpdesk])))
            ->whereColumn('m.created_at', '>=', 'c.created_at')
            ->where('m.created_at', '>=', now()->subMinutes($minutes))
            ->where('m.created_at', '<=', now()->subSeconds(30))
            ->whereNotExists(fn ($q) => $q->from($outbox . ' as o')->whereColumn('o.ticket_message_id', 'm.id'))
            ->orderBy('m.id')
            ->limit(50)
            ->pluck('m.id');

        $queued = 0;

        foreach (TicketMessage::whereIn('id', $ids)->orderBy('id')->get() as $message) {
            if ($this->queueCustomerMessage($message)) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Masukkan pengumuman jadwal meeting ke antrean kirim.
     *
     * Jalur masuk KEDUA ke outbox, terpisah dari queue(). Sengaja tidak menumpang
     * shouldSend(): pesan meeting berjenis `sender_type='system'` atau balasan ke
     * customer, dan keduanya ada di daftar §8 "TIDAK dikirim ke Teams". Aturan itu
     * tetap benar untuk jalur note - meeting adalah pengecualian yang diminta
     * secara sadar, jadi ia lewat pintu sendiri, bukan dengan melonggarkan pintu
     * yang lain.
     *
     * Yang dikirim adalah pengumuman untuk TIM di group chat tiket - bukan
     * salinan undangan email ke customer. Isinya yang dibutuhkan orang yang mau
     * ikut: kapan, tautannya mana, dan konteks tiketnya.
     *
     * @param  array{notes:?string, link:?string, start:?\DateTimeInterface, end:?\DateTimeInterface}  $meeting
     */
    public function queueMeeting(TicketMessage $message, array $meeting): ?TeamsOutboxItem
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $chat = TicketTeamsChat::where('ticket_id', $message->ticket_id)->first();

        if (!$chat || !$chat->sync_enabled) {
            return null;
        }

        if (TeamsOutboxItem::where('ticket_message_id', $message->id)->exists()) {
            return null;
        }

        return TeamsOutboxItem::create([
            'ticket_id'         => $message->ticket_id,
            'chat_id'           => $chat->chat_id,
            'ticket_message_id' => $message->id,
            // Blok `card` membuat flow 7 mengambil cabang "Post card"; jalur note
            // yang tidak membawanya tetap lewat "Post message" (keputusan meeting
            // 18 Sep 2026 - jadwal meeting perlu tampil menonjol dan punya tombol
            // gabung, sementara note justru hidup dari quote-reply).
            //
            // `message_html` hasil wrap() tetap ikut: cadangan kalau kartunya
            // ditolak konektor, dan membuat payload meeting tetap sebentuk dengan
            // payload note.
            'payload'           => $this->wrap($this->meetingText($message, $meeting), $message, $chat)
                + ['card' => $this->meetingCard($message, $meeting)],
        ]);
    }

    /**
     * Adaptive Card pengumuman meeting, sudah dalam bentuk JSON string.
     *
     * String, bukan array: field *Adaptive Card* pada aksi Teams menerima teks
     * JSON, jadi designer cukup menempelkan satu ekspresi
     * `triggerBody()?['card']` tanpa perlu `string()` atau `json()`.
     *
     * Tautan meeting jadi TOMBOL, bukan baris teks - itu inti permintaannya:
     * URL mentah di badan pesan panjang dan tidak terbaca.
     */
    private function meetingCard(TicketMessage $message, array $meeting): string
    {
        $facts = [];

        if ($when = $this->meetingWhen($meeting)) {
            $facts[] = ['title' => 'Waktu', 'value' => $when . ' WIB'];
        }

        if ($message->sender_name) {
            $facts[] = ['title' => 'Oleh', 'value' => (string) $message->sender_name];
        }

        $body = [
            [
                'type'   => 'TextBlock',
                'text'   => 'Meeting dijadwalkan',
                'weight' => 'Bolder',
                'size'   => 'Medium',
            ],
        ];

        if ($facts !== []) {
            $body[] = ['type' => 'FactSet', 'facts' => $facts];
        }

        if (!empty($meeting['notes'])) {
            $body[] = [
                'type' => 'TextBlock',
                'text' => trim((string) $meeting['notes']),
                'wrap' => true,
            ];
        }

        $card = [
            'type'    => 'AdaptiveCard',
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'version' => '1.4',
            'body'    => $body,
        ];

        if (!empty($meeting['link'])) {
            $card['actions'] = [[
                'type'  => 'Action.OpenUrl',
                'title' => 'Gabung Meeting',
                'url'   => (string) $meeting['link'],
            ]];
        }

        return json_encode($card, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Rentang waktu meeting dalam zona waktu aplikasi, atau null kalau jadwalnya
     * tidak diketahui. Dipakai kartu maupun teks cadangannya.
     */
    private function meetingWhen(array $meeting): ?string
    {
        $start = $meeting['start'] ?? null;

        if (!$start) {
            return null;
        }

        $tz = config('app.timezone');
        $s  = Carbon::parse($start)->setTimezone($tz);
        $when = $s->format('D, d M Y H:i');

        if ($end = ($meeting['end'] ?? null)) {
            $e = Carbon::parse($end)->setTimezone($tz);
            // Tanggal tidak diulang kalau meetingnya selesai di hari yang sama.
            $when .= '-' . $e->format($e->isSameDay($s) ? 'H:i' : 'D, d M Y H:i');
        }

        return $when;
    }

    /**
     * Teks pengumuman meeting - sejak 18 Sep 2026 hanya CADANGAN: yang tampil di
     * grup adalah {@see meetingCard()}. Tetap dikirim di `message_html` supaya
     * payload meeting sebentuk dengan payload note, dan supaya ada yang bisa
     * diposting kalau kartunya suatu saat ditolak konektor.
     *
     * Jam ditampilkan dalam zona waktu aplikasi, bukan UTC: yang membacanya orang
     * di grup, dan "14:00" yang ternyata UTC adalah jenis kesalahan yang baru
     * ketahuan saat ada yang telat meeting.
     */
    private function meetingText(TicketMessage $message, array $meeting): string
    {
        $when = $this->meetingWhen($meeting);

        $lines = array_filter([
            'Meeting dijadwalkan · EcoSystem',
            $message->sender_name ? 'Oleh: ' . $message->sender_name : null,
            '',
            $when ? 'Waktu: ' . $when . ' WIB' : null,
            !empty($meeting['link']) ? 'Link: ' . $meeting['link'] : null,
            !empty($meeting['notes']) ? 'Catatan: ' . trim((string) $meeting['notes']) : null,
        ], static fn ($l) => $l !== null);

        return implode("\n", $lines);
    }

    /**
     * Note ini layak dikirim ke Teams?
     *
     * Daftar penolakannya mengikuti §8 "Yang TIDAK dikirim ke Teams", dan yang
     * pertama adalah pagar anti-loop: note yang ASALNYA dari Teams tidak boleh
     * dikirim balik ke Teams.
     */
    private function shouldSend(TicketMessage $message): bool
    {
        // Balasan ke customer, pesan masuk dari customer, pesan sistem/SLA.
        if (!$message->is_internal_note) {
            return false;
        }

        if ($message->sender_type !== 'employee') {
            return false;
        }

        if ($message->is_deleted) {
            return false;
        }

        // Berasal dari Teams -> jangan dikirim balik. Ini pagar anti-loop yang
        // tidak bergantung pada siapa pemanggilnya.
        $bridge = TicketMessageTeams::where('ticket_message_id', $message->id)->first();

        if ($bridge && $bridge->direction === TicketMessageTeams::DIRECTION_IN) {
            return false;
        }

        return trim((string) ($message->message ?: strip_tags((string) $message->message_html))) !== '';
    }

    /**
     * Bentuk pesan di Teams - teks, bukan Adaptive Card.
     *
     * Kartu tampil buruk di HP dan tidak bisa di-quote-reply; diskusi tiket di
     * group chat justru hidup dari balas-membalas. Teksnya dirakit SEKARANG dan
     * disimpan, bukan dirakit ulang saat flush, supaya yang terkirim persis isi
     * note saat ditulis walau note-nya kemudian diedit.
     */
    private function buildPayload(TicketMessage $message, TicketTeamsChat $chat, string $header): array
    {
        // Header, garis pemisah, lalu isi (format 19 Okt 2026):
        //
        //   Putra Palampang Tarung · EcoSystem        From Customer (a@b.co.id)
        //   -----------------------------------       -------------------------
        //   Oke baik Pak                              Oke baik Pak
        //
        // Balasan ke customer memakai header "Nama · Reply to Customer".
        //
        // Mention dan reply (fase 4 dan 5) TIDAK dirakit di sini: id AAD anggota
        // chat dan pengirim pesan yang dikutip baru dibaca dari Graph saat flush
        // ({@see withGraphMessage()}), supaya user tidak ikut menunggu Graph saat
        // menyimpan note. Di sini hanya bahannya (`teams_refs`) yang disimpan.
        $text = $header . "\n" . self::DIVIDER . "\n" . $this->plainBody($message);

        $links = $this->attachmentLinks($message);

        $payload = $this->wrap(
            $text,
            $message,
            $chat,
            $this->attachmentHtml($links),
            $this->attachmentText($links)
        );

        if ($block = $this->nativeFileBlock($text, $links)) {
            $payload['teams_files'] = $block;
        }

        if ($this->refsEnabled() && ($refs = $this->referenceBlock($message, $payload['message_html']))) {
            $payload['teams_refs'] = $refs;

            // Cadangan kalau pesan Graph tidak terpakai (flow lama, atau Graph
            // menolak): konteks reply tetap terlihat sebagai kutipan biasa.
            if (!empty($refs['reply'])) {
                $payload['message_html'] = TeamsReplyParser::quoteHtml($refs['reply']) . $payload['message_html'];
            }
        }

        return $payload;
    }

    /**
     * Bahan mention dan reply untuk pesan Graph, atau null kalau note ini tidak
     * menyebut siapa pun dan tidak membalas pesan lain.
     *
     * `html` adalah badan pesan tanpa kutipan, yang dipakai bila tidak ada
     * berkas (bila ada, badan dari {@see nativeFileBlock()} yang dipakai).
     *
     * @return array{html:string, mentions:list<array>, reply:?array}|null
     */
    private function referenceBlock(TicketMessage $message, string $html): ?array
    {
        $mentions = $this->mentionSpecs($message);
        $reply    = $this->replyTarget($message);

        if ($mentions === [] && $reply === null) {
            return null;
        }

        return ['html' => $html, 'mentions' => $mentions, 'reply' => $reply];
    }

    /**
     * Orang yang di-@mention di note ini, sebagai label teks + email-emailnya.
     *
     * Sumbernya kolom mentioned_employee_ids / mentioned_role_ids yang sudah
     * disaring MentionTextGuard saat note disimpan, jadi setiap label memang
     * tertulis "@Label" di teks. Mention role diperluas ke anggota aktif role
     * itu, tanpa penulis note sendiri (aturan yang sama dengan notifikasi).
     *
     * @return list<array{label:string, emails:list<string>, role?:bool}>
     */
    private function mentionSpecs(TicketMessage $message): array
    {
        $employeeIds = array_values(array_unique(array_map('intval', (array) ($message->mentioned_employee_ids ?? []))));
        $roleIds     = array_values(array_unique(array_map('intval', (array) ($message->mentioned_role_ids ?? []))));

        if ($employeeIds === [] && $roleIds === []) {
            return [];
        }

        // Employee nonaktif, di-block, atau kena deletion flag tidak di-tag di
        // Teams; "@Nama"-nya tetap tampil sebagai teks biasa.
        $employeeIds = TeamsEligibility::eligibleEmployeeIds($employeeIds);

        $specs = [];

        if ($employeeIds !== []) {
            $names  = $this->employeeNames($employeeIds);
            $emails = $this->employeeEmails($employeeIds);

            foreach ($employeeIds as $id) {
                if (isset($names[$id]) && !empty($emails[$id])) {
                    $specs[] = ['label' => $names[$id], 'emails' => $emails[$id]];
                }
            }
        }

        if ($roleIds !== []) {
            $roles = DB::table('employee_role')->whereIn('id', $roleIds)->pluck('name', 'id');

            foreach ($roles as $roleId => $roleName) {
                $memberIds = Employee::withAnyRole([(int) $roleId])
                    ->eligibleForTicketTeam()
                    ->pluck('employee_id')
                    ->map(fn ($id) => (int) $id)
                    ->reject(fn ($id) => $message->sender_type === 'employee' && $id === (int) $message->sender_id)
                    ->values()
                    ->all();

                $emails = collect($this->employeeEmails($memberIds))->flatten()->unique()->values()->all();

                if (trim((string) $roleName) !== '' && $emails !== []) {
                    $specs[] = ['label' => (string) $roleName, 'emails' => $emails, 'role' => true];
                }
            }
        }

        return $specs;
    }

    /**
     * Pesan yang dibalas note ini, di tiket yang sama, atau null.
     *
     * Id pesan Teams-nya TIDAK dicari di sini: pesan asal bisa saja masih di
     * antrean dan baru dapat id beberapa detik lagi. Yang disimpan id note-nya;
     * id Teams dicari saat flush.
     *
     * @return array{ticket_message_id:int, sender_name:string, preview:string}|null
     */
    private function replyTarget(TicketMessage $message): ?array
    {
        if (!$message->reply_to_id) {
            return null;
        }

        $target = TicketMessage::find($message->reply_to_id);

        if (!$target || (int) $target->ticket_id !== (int) $message->ticket_id || $target->is_deleted) {
            return null;
        }

        $preview = (string) preg_replace('/\s+/u', ' ', $this->plainBody($target));

        return [
            'ticket_message_id' => (int) $target->id,
            'sender_name'       => trim((string) $target->sender_name),
            'preview'           => mb_strlen($preview) > 200 ? mb_substr($preview, 0, 200) . '...' : $preview,
        ];
    }

    /** @return array<int,string> employee_id => nama lengkap (sama dengan MentionTextGuard) */
    private function employeeNames(array $employeeIds): array
    {
        return DB::table('employee_basic_data')
            ->whereIn('employee_id', $employeeIds)
            ->selectRaw("employee_id as id, TRIM(CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))) as name")
            ->pluck('name', 'id')
            ->filter(fn ($n) => trim((string) $n) !== '')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => trim((string) $n)])
            ->all();
    }

    /**
     * Semua email yang dikenal untuk tiap employee: email kerja dan email login.
     * Anggota chat dicocokkan lewat email, dan konsultan guest bisa tercatat
     * dengan Gmail di salah satunya saja.
     *
     * @return array<int,list<string>>
     */
    private function employeeEmails(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }

        $rows = DB::table('employee_address')
            ->whereIn('employee_id', $employeeIds)
            ->whereNotNull('email_work')
            ->get(['employee_id', 'email_work as email'])
            ->concat(DB::table('auth_users')
                ->whereIn('employee_id', $employeeIds)
                ->whereNotNull('email')
                ->get(['employee_id', 'email']));

        $out = [];

        foreach ($rows as $row) {
            $email = mb_strtolower(trim((string) $row->email));

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[(int) $row->employee_id][$email] = $email;
            }
        }

        return array_map('array_values', $out);
    }

    /**
     * Isi pesan sebagai teks polos dengan baris yang tetap terjaga.
     *
     * Dibaca dari `message_html` lebih dulu, bukan kolom `message`: kolom itu
     * hasil strip_tags mentah, jadi "<p>a</p><p>b</p>" tersimpan sebagai "ab"
     * dan paragrafnya hilang. Untuk email customer bedanya lebih parah - HTML
     * Outlook membawa blok <style> yang isinya ikut lolos lewat strip_tags.
     *
     * html_entity_decode WAJIB: tanpa itu, e() di wrap() meng-escape "&" dari
     * entitas yang tersisa dan yang sampai di Teams jadi "-&amp;gt;" (terbukti
     * 23 Sep 2026).
     */
    private function plainBody(TicketMessage $message): string
    {
        $html = (string) $message->message_html;

        if (trim(strip_tags($html)) === '') {
            $text = (string) $message->message;
        } else {
            $html = preg_replace('#<(style|script|head|title)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
            $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
            $html = preg_replace('#</(p|div|li|tr|h[1-6]|blockquote)>#i', "\n", $html) ?? $html;
            $text = strip_tags($html);
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // NBSP dari Quill/Outlook -> spasi biasa, lalu rapikan spasi per baris.
        $text = str_replace(["\u{00A0}", "\r\n", "\r"], [' ', "\n", "\n"], $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;
        // Paragraf kosong beruntun (umum di email) diringkas jadi satu baris kosong.
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Bahan untuk mengirim berkas sebagai kartu asli Teams, atau null kalau note
     * ini tidak punya berkas yang bisa dikirim begitu.
     *
     * Hanya BAHAN: penyalinan ke OneDrive terjadi saat flush
     * ({@see withGraphMessage()}), bukan di sini. queue() dipanggil di dalam
     * request penyimpanan note, dan mengunggah berkas di sana membuat user ikut
     * menunggu OneDrive.
     *
     * `message_html` hasil wrap() TIDAK diubah - ia tetap versi tautan yang
     * lengkap, dan menjadi cadangan kalau penyalinan atau cabang Graph di flow 7
     * gagal. Lihat docs/teams-sync-parity-design.md §6c.
     *
     * @param  list<array{id:int,name:string,url:string,is_image:bool,copyable:bool}>  $links
     * @return array{html:string,items:list<array{attachment_id:int,name:string,url:string,copyable:bool}>}|null
     */
    private function nativeFileBlock(string $text, array $links): ?array
    {
        if (!$this->files->isEnabled()) {
            return null;
        }

        $images = array_values(array_filter($links, static fn ($l) => $l['is_image']));
        $others = array_values(array_filter($links, static fn ($l) => !$l['is_image']));

        if (!array_filter($others, static fn ($l) => $l['copyable'])) {
            return null;
        }

        $html = self::bodyHtml($text);

        if ($images !== []) {
            $html .= '<br><br>' . $this->attachmentHtml($images);
        }

        return [
            // Badan note + gambar, TANPA baris berkas: baris itu digantikan
            // kartunya. Berkas yang ternyata gagal disalin ditambahkan lagi
            // sebagai tautan oleh graphMessage().
            'html'  => $html,
            'items' => array_map(static fn ($l) => [
                'attachment_id' => $l['id'],
                'name'          => $l['name'],
                'url'           => $l['url'],
                'copyable'      => $l['copyable'],
            ], $others),
        ];
    }

    /**
     * Badan pesan untuk `POST /chats/{id}/messages`, atau null kalau tidak ada
     * yang membutuhkan Graph: tidak ada berkas yang berhasil disalin, tidak ada
     * mention, dan tidak ada reply native (pemanggil lalu memakai
     * `message_html` versi tautan).
     *
     * Tiap lampiran `reference` dan `messageReference` WAJIB punya tag
     * `<attachment id="…">` yang sepadan di badan pesan - tanpa itu Graph
     * menolak pesannya. Tag kutipan ditaruh paling depan, seperti reply yang
     * dibuat langsung di Teams.
     *
     * @param  list<array{attachment_id:int,name:string,url:string}>  $items
     * @param  array<int,array{id:string,contentType:string,contentUrl:string,name:string}>  $published
     *         dikunci id lampiran
     * @param  list<array>  $mentions  dari TeamsOutboundReferences::applyMentions(); $html sudah memuat tag <at>-nya
     * @param  array|null  $reference  dari TeamsOutboundReferences::referenceAttachment()
     * @return array{body:array{contentType:string,content:string},attachments?:list<array>,mentions?:list<array>}|null
     */
    public static function graphMessage(
        string $html,
        array $items,
        array $published,
        array $mentions = [],
        ?array $reference = null
    ): ?array {
        $attachments = [];
        $tags        = '';
        $asLinks     = [];

        foreach ($items as $item) {
            $file = $published[$item['attachment_id']] ?? null;

            if ($file) {
                $attachments[] = $file;
                $tags .= '<attachment id="' . e($file['id']) . '"></attachment>';

                continue;
            }

            $asLinks[] = '<a href="' . e($item['url']) . '">' . e($item['name']) . '</a>';
        }

        if ($attachments === [] && $mentions === [] && $reference === null) {
            return null;
        }

        if ($asLinks !== []) {
            $html .= '<br><br>' . implode('<br>', $asLinks);
        }

        if ($reference !== null) {
            $html = TeamsOutboundReferences::referenceTag($reference) . $html;
            array_unshift($attachments, $reference);
        }

        $out = ['body' => ['contentType' => 'html', 'content' => $html . $tags]];

        if ($attachments !== []) {
            $out['attachments'] = $attachments;
        }

        if ($mentions !== []) {
            $out['mentions'] = $mentions;
        }

        return $out;
    }

    /** Badan note sebagai HTML: di-escape, baris baru jadi `<br>`. */
    private static function bodyHtml(string $text): string
    {
        return nl2br(e(rtrim($text)), false);
    }

    /**
     * Lampiran satu note, lengkap dengan tautan bertanda tangan yang bisa dibuka
     * dari Teams TANPA login EcoSystem.
     *
     * Sebelum 23 Sep 2026 yang dikirim hanya penanda "(2 lampiran - lihat
     * tiket)"; sejak itu lampirannya benar-benar ikut. Byte-nya tetap TIDAK
     * dikirim ke Teams - yang dikirim tautan ke proxy EcoSystem, cerminan dari
     * arah masuk yang juga menyimpan berkas Teams sebagai tautan, bukan salinan.
     *
     * Gambar inline ikut (keputusan 23 Sep 2026). Konsekuensinya note dengan
     * banyak tangkapan layar jadi banyak gambar di grup - itu memang yang
     * diinginkan: yang dilihat orang di grup sama dengan yang dilihat di tiket.
     *
     * Lampiran yang tidak bisa dilayani proxy (mis. tautan luar) dilewati
     * daripada mengirim tautan yang pasti gagal dibuka.
     *
     * @return list<array{id:int,name:string,url:string,is_image:bool,copyable:bool}>
     */
    private function attachmentLinks(TicketMessage $message): array
    {
        $rows = DB::table('ticket_attachment')
            ->where('message_id', $message->id)
            ->orderBy('id')
            ->get(['id', 'file_name', 'link_title', 'file_path', 'file_size', 'mime_type',
                   'attachment_type', 'graph_message_id', 'graph_attachment_id', 'is_inline']);

        $days = max(0, (int) config('services.teams_sync.attachment_link_days', 0));
        $html = (string) $message->message_html;
        $out  = [];

        foreach ($rows as $row) {
            // Gambar inline yang tidak dirujuk badan pesan dilewati. Email
            // balasan membawa ulang gambar inline dari email yang dikutipnya;
            // kutipannya dipotong extractReplyBody(), tapi lampirannya tetap
            // tersimpan - tanpa saringan ini gambar lama ikut terkirim lagi ke
            // Teams (terbukti 19 Okt 2026). Gambar inline yang ditampilkan
            // selalu dirujuk sebagai /storage/{file_path} (InlineImageService,
            // replaceCidReferences).
            if ($row->is_inline && $row->file_path && $html !== ''
                && !str_contains($html, (string) $row->file_path)) {
                continue;
            }

            // Hanya yang benar-benar bisa dilayani AttachmentController.
            $servable = $row->file_path
                || ($row->graph_message_id && $row->graph_attachment_id);

            if (!$servable) {
                continue;
            }

            $out[] = [
                'id'       => (int) $row->id,
                'name'     => (string) ($row->file_name ?: $row->link_title ?: 'Lampiran'),
                'url'      => self::teamsAttachmentUrl((int) $row->id, $days),
                'is_image' => $row->attachment_type === 'image'
                    || str_starts_with((string) $row->mime_type, 'image/'),
                // Bisa disalin ke OneDrive untuk jadi kartu berkas asli Teams.
                'copyable' => $this->files->canCopy($row),
            ];
        }

        return $out;
    }

    /**
     * Tautan proxy lampiran untuk Teams, bertanda tangan atas PATH saja.
     *
     * Tanda tangan absolut (default Laravel) ikut menghitung skema + host. URL
     * dibuat dengan https:// (forceScheme di AppServiceProvider), tetapi di
     * produksi reverse proxy tidak meneruskan X-Forwarded-Proto, sehingga
     * middleware `signed` memvalidasi terhadap http://… → HMAC tidak cocok →
     * 403, dan Teams menampilkan ikon gambar rusak (terbukti 11 Nov 2026,
     * tiket 26110370). Di lokal semuanya http:// jadi tidak pernah terlihat.
     *
     * Path-only membuat tautannya kebal terhadap perbedaan skema/host di
     * belakang proxy. Pasangannya: route memakai middleware `signed:relative`.
     */
    public static function teamsAttachmentUrl(int $attachmentId, int $days = 0): string
    {
        $path = $days > 0
            ? URL::temporarySignedRoute('attachments.teams', now()->addDays($days), ['id' => $attachmentId], false)
            : URL::signedRoute('attachments.teams', ['id' => $attachmentId], null, false);

        return rtrim((string) config('app.url'), '/') . $path;
    }

    /**
     * Blok HTML lampiran: gambar ditampilkan langsung, sisanya jadi tautan.
     *
     * Gambar dibungkus `<a>` supaya diklik membuka versi penuhnya - di grup ia
     * tampil kecil, dan tangkapan layar error justru perlu dizoom.
     *
     * **Apakah Teams merender `<img>` ber-URL eksternal di pesan chat belum
     * terbukti** (23 Sep 2026): konektor kadang membuangnya. Kalau ternyata
     * dibuang, tautan berkasnya tetap ada di `message`, dan jalur penggantinya
     * adalah mengirim note bergambar sebagai Adaptive Card lewat cabang yang
     * sudah ada di flow 7 - lihat docs/teams-sync-parity-design.md §6.
     *
     * @param  list<array{name:string,url:string,is_image:bool}>  $links
     */
    private function attachmentHtml(array $links): string
    {
        $parts = [];

        foreach ($links as $link) {
            // Gambar tampil langsung di badan pesan. TERBUKTI DIRENDER Teams
            // (uji 23 Sep 2026), dengan satu syarat yang mahal dipelajari:
            // JANGAN dibungkus <a href>. Percobaan pertama memakai
            // <a href><img></a> dan Teams membuang SELURUH bloknya - bukan
            // menampilkan gambar rusak, hilang sama sekali. Tanpa anchor, <img>
            // lolos.
            //
            // Tanpa baris URL di bawahnya (13 Okt 2026): URL bertanda tangan
            // yang panjang membuat pesan berantakan. Membuka ukuran penuh
            // kini bergantung pada penampil gambar bawaan Teams.
            if ($link['is_image']) {
                $parts[] = '<img src="' . e($link['url']) . '" alt="' . e($link['name'])
                    . '" width="400" style="max-width:400px">';

                continue;
            }

            // Berkas non-gambar: nama berkasnya yang jadi tautan, URL-nya
            // disembunyikan di href. Anchor di sini membungkus TEKS, bukan
            // <img> - kasus yang dibuang Teams di atas adalah <a><img></a>.
            $parts[] = '<a href="' . e($link['url']) . '">' . e($link['name']) . '</a>';
        }

        return implode('<br>', $parts);
    }

    /**
     * Versi teks polos daftar lampiran - cadangan kalau field Message suatu saat
     * berhenti diperlakukan sebagai HTML, dan isi kolom `note.text` di payload.
     *
     * @param  list<array{name:string,url:string,is_image:bool}>  $links
     */
    private function attachmentText(array $links): string
    {
        return implode("\n", array_map(
            static fn ($l) => $l['name'] . ' → ' . $l['url'],
            $links
        ));
    }

    /**
     * Bungkus teks jadi payload flow 7.
     *
     * Dipakai KEDUA jalur (internal note dan pengumuman meeting) supaya bentuk
     * payloadnya tidak pernah menyimpang satu sama lain - flow 7 hanya tahu satu
     * bentuk, dan bentuk itu didefinisikan di sini saja.
     *
     * **Tidak ada baris "nomor tiket → tautan" di badan pesan** (keputusan
     * meeting 18 Sep 2026). Pesan ini diposting di dalam group chat tiket yang
     * bersangkutan, jadi nomornya hanya mengulang nama grup, dan tautannya
     * tampil sebagai URL mentah yang panjang. Blok `ticket` di payload TETAP
     * membawa `number` dan `url` - keduanya dipakai pagar staging dan berguna
     * kalau suatu saat flow ingin menampilkannya sendiri.
     */
    private function wrap(
        string $text,
        TicketMessage $message,
        TicketTeamsChat $chat,
        string $htmlExtra = '',
        string $textExtra = ''
    ): array {
        $ticket = DB::table('ticket')
            ->where('ticket_id', $message->ticket_id)
            ->first(['ticket_number', 'description', 'submitted_by_email', 'submitted_by_name']);

        $number = $ticket->ticket_number ?? (string) $message->ticket_id;
        $url    = rtrim((string) config('app.url'), '/') . '/tickets/' . $message->ticket_id;

        // Dua tambahan terpisah, bukan satu: badan note DI-ESCAPE (teks ketikan
        // manusia), sedangkan blok lampiran adalah HTML yang memang harus lolos
        // apa adanya. Menggabungkannya lebih dulu akan membuat <img> ikut
        // ter-escape dan tampil sebagai teks mentah.
        $body = rtrim($text);
        $html = self::bodyHtml($text);

        if ($htmlExtra !== '') {
            $html .= '<br><br>' . $htmlExtra;
        }

        if ($textExtra !== '') {
            $body = rtrim($body . "\n\n" . $textExtra);
        }

        return [
            'chat'    => ['id' => $chat->chat_id],
            // Field "Message" pada aksi Teams "Post message in a chat or channel"
            // adalah HTML: "\n" di dalamnya diabaikan dan pesan tiga baris jadi
            // gepeng satu baris. Versi HTML dirakit di sini supaya flow tidak
            // perlu ekspresi replace() yang rapuh di designer.
            //
            // Nama penulis dan isi note di-escape: keduanya teks yang diketik
            // manusia, dan tanda < atau & di dalamnya akan merusak HTML-nya.
            'message_html' => $html,
            'ticket'  => [
                'id'      => (int) $message->ticket_id,
                'number'  => $number,
                'subject' => $ticket->description ?? null,
                'url'     => $url,
                // WAJIB ikut. Pagar staging
                // (POWER_AUTOMATE_ALLOWED_SUBMITTERS) membaca email pelapor dari
                // sini, dan ia fail-closed: payload yang pelapornya tidak
                // teridentifikasi ikut dihadang. Tanpa blok ini, SELURUH note
                // keluar akan diblokir diam-diam di server staging.
                'submitted_by' => [
                    'name'  => $ticket->submitted_by_name ?? null,
                    'email' => $ticket->submitted_by_email ?? null,
                ],
            ],
            'note'    => [
                'id'     => (int) $message->id,
                'author' => $message->sender_name,
                'text'   => $body,
            ],
            'message' => $body,
        ];
    }

    // ─── Mengirim ────────────────────────────────────────────────────────────

    /**
     * Payload yang benar-benar dikirim ke flow 7: bahan internal `teams_files`
     * dan `teams_refs` dibuang, dan - kalau ada berkas yang berhasil disalin ke
     * OneDrive, mention yang orangnya ada di chat, atau reply ke pesan yang id
     * Teams-nya diketahui - ditambah `graph_message`, yang membuat flow
     * mengambil cabang Graph.
     *
     * Hasilnya DISIMPAN ke baris antrean, jadi percobaan ulang (flow sedang
     * tidak bisa dihubungi) memakai `graph_message` yang sama, bukan menyalin
     * berkasnya lagi.
     *
     * Semua kegagalan berakhir di payload tanpa bagian yang gagal: berkas jadi
     * tautan, mention jadi teks, reply jadi kutipan biasa. Note tidak boleh
     * gagal terkirim hanya karena OneDrive atau Graph.
     *
     * @return array<string,mixed>
     */
    private function withGraphMessage(TeamsOutboxItem $item): array
    {
        $payload = $item->payload;
        $block   = $payload['teams_files'] ?? null;
        $refs    = $payload['teams_refs'] ?? null;

        unset($payload['teams_files'], $payload['teams_refs']);

        if (isset($payload['graph_message'])) {
            return $payload;
        }

        $useFiles = is_array($block) && $this->files->isEnabled();
        $useRefs  = is_array($refs) && $this->refsEnabled();

        if (!$useFiles && !$useRefs) {
            return $payload;
        }

        $chat = TicketTeamsChat::where('chat_id', $item->chat_id)->first();

        if (!$chat) {
            return $payload;
        }

        // Dengan berkas, badannya versi tanpa baris berkas (digantikan kartunya);
        // tanpa berkas, badannya sama dengan message_html tanpa kutipan.
        $html      = $useFiles ? (string) ($block['html'] ?? '') : (string) ($refs['html'] ?? '');
        $items     = $useFiles ? ($block['items'] ?? []) : [];
        $published = [];
        $mentions  = [];
        $reference = null;

        if ($useFiles) {
            try {
                $ids = array_column(
                    array_filter($items, static fn ($i) => !empty($i['copyable'])),
                    'attachment_id'
                );

                $published = $this->files->publish($chat, $ids);
            } catch (\Throwable $e) {
                Log::warning('TeamsOutbox: berkas gagal disiapkan sebagai kartu Teams, dikirim sebagai tautan', [
                    'outbox_id' => $item->id,
                    'ticket_id' => $item->ticket_id,
                    'error'     => mb_substr($e->getMessage(), 0, 500),
                ]);
            }
        }

        if ($useRefs) {
            try {
                if (!empty($refs['mentions'])) {
                    $applied  = TeamsOutboundReferences::applyMentions(
                        $html,
                        $refs['mentions'],
                        $this->chats->roster($chat->chat_id),
                        $this->guestIds($refs['mentions'])
                    );
                    $html     = $applied['html'];
                    $mentions = $applied['mentions'];
                }

                if (!empty($refs['reply'])) {
                    $reference = $this->replyReference($chat->chat_id, $refs['reply']);

                    if ($reference === null) {
                        $html = TeamsReplyParser::quoteHtml($refs['reply']) . $html;
                    }
                }
            } catch (\Throwable $e) {
                // Badan yang setengah jadi tidak dipakai: kembali ke awal, dan
                // reply tetap terlihat sebagai kutipan kalau pesannya tetap
                // lewat Graph karena berkas.
                $html      = $useFiles ? (string) ($block['html'] ?? '') : (string) ($refs['html'] ?? '');
                $mentions  = [];
                $reference = null;

                if (!empty($refs['reply'])) {
                    $html = TeamsReplyParser::quoteHtml($refs['reply']) . $html;
                }

                Log::warning('TeamsOutbox: mention/reply gagal disiapkan, dikirim sebagai teks', [
                    'outbox_id' => $item->id,
                    'ticket_id' => $item->ticket_id,
                    'error'     => mb_substr($e->getMessage(), 0, 500),
                ]);
            }
        }

        $graph = self::graphMessage($html, $items, $published, $mentions, $reference);

        if ($graph) {
            $payload['graph_message'] = $graph;

            $item->payload = $payload;
            $item->save();
        }

        return $payload;
    }

    /**
     * Lampiran reply native untuk pesan yang dibalas, atau null kalau pesan itu
     * belum punya id Teams di chat ini (mis. note lama dari sebelum fase 3, atau
     * pesan customer yang tidak diteruskan) atau tidak bisa dibaca dari Graph.
     *
     * Pengirim dan isi pesan asal dibaca dari Graph, bukan dari tiket: yang
     * dikutip Teams adalah pesan di chat, dan pengirimnya di sana bisa akun
     * koneksi, bukan penulis note-nya.
     */
    private function replyReference(string $chatId, array $reply): ?array
    {
        $teamsId = TicketMessageTeams::where('ticket_message_id', (int) ($reply['ticket_message_id'] ?? 0))
            ->where('chat_id', $chatId)
            ->value('teams_message_id');

        if (!is_string($teamsId) || $teamsId === '') {
            return null;
        }

        try {
            $original = $this->graph->get(TeamsGraphClient::chatPath($chatId, 'messages/' . $teamsId));
        } catch (TeamsGraphException $e) {
            Log::info('TeamsOutbox: pesan yang dibalas tidak bisa dibaca dari Graph, reply dikirim sebagai kutipan', [
                'chat_id'          => $chatId,
                'teams_message_id' => $teamsId,
                'status'           => $e->status,
            ]);

            return null;
        }

        return TeamsOutboundReferences::referenceAttachment($original);
    }

    /**
     * AAD object id guest yang sudah tercatat, dikunci email huruf kecil.
     *
     * @param  list<array{emails:list<string>}>  $specs
     * @return array<string,string>
     */
    private function guestIds(array $specs): array
    {
        $emails = collect($specs)->pluck('emails')->flatten()->map(fn ($e) => mb_strtolower((string) $e))->unique()->values()->all();

        if ($emails === []) {
            return [];
        }

        return TeamsGuestUser::query()
            ->whereNotNull('aad_object_id')
            ->get(['email', 'aad_object_id'])
            ->filter(fn ($g) => in_array(mb_strtolower((string) $g->email), $emails, true))
            ->mapWithKeys(fn ($g) => [mb_strtolower((string) $g->email) => (string) $g->aad_object_id])
            ->all();
    }

    /** @return iterable<TeamsOutboxItem> */
    public function due(): iterable
    {
        return TeamsOutboxItem::query()
            ->pending()
            ->orderBy('created_at')
            ->limit(max(1, (int) config('services.teams_sync.outbox_batch', 25)))
            ->get();
    }

    /**
     * Kirim satu item ke flow 7.
     *
     * Baris `ticket_message_teams` arah `out` ditulis HANYA setelah flow
     * menerima. Ditulis lebih awal, note yang gagal terkirim akan terlihat
     * seolah sudah ada di Teams.
     */
    public function send(TeamsOutboxItem $item): bool
    {
        $maxAttempts = max(1, (int) config('services.teams_sync.outbox_max_attempts', 5));

        if (!$this->powerAutomate->isFlowReady(PowerAutomateService::FLOW_TEAMS_POST_MESSAGE)) {
            $item->markAttemptFailed('Flow 7 (teams_post_message) belum dikonfigurasi.', $maxAttempts);

            return false;
        }

        // SEBELUM status 'sending': menyalin berkas bisa makan beberapa detik,
        // dan baris yang tertinggal di 'sending' karena proses mati di tengah
        // unggahan tidak akan pernah dicoba lagi.
        $payload = $this->withGraphMessage($item);

        $item->status = TeamsOutboxItem::STATUS_SENDING;
        $item->save();

        $response = $this->powerAutomate->dispatchForResponse(
            PowerAutomateService::FLOW_TEAMS_POST_MESSAGE,
            $payload,
            max(5, (int) config('services.teams_sync.outbox_timeout', 30))
        );

        if (!$response || !$response->successful()) {
            // dispatch() sudah mencatat status + body errornya ke log; di sini
            // yang penting kegagalannya tersimpan sebagai DATA supaya terlihat
            // tanpa membaca log.
            $item->markAttemptFailed('Power Automate menolak atau tidak dapat dihubungi.', $maxAttempts);

            Log::warning('TeamsOutbox: gagal mengirim note ke Teams', [
                'outbox_id'  => $item->id,
                'ticket_id'  => $item->ticket_id,
                'attempts'   => $item->attempts,
                'status'     => $item->status,
            ]);

            return false;
        }

        $teamsMessageId = self::messageIdFromResponse($response->status(), $response->json());

        // Id yang sudah dipakai baris lain di chat ini tidak disimpan: unique
        // (chat_id, teams_message_id) akan menggagalkan transaksi di bawah dan
        // meninggalkan item di status 'sending' selamanya, padahal pesannya
        // sudah terposting.
        if ($teamsMessageId !== null && TicketMessageTeams::where('chat_id', $item->chat_id)
            ->where('teams_message_id', $teamsMessageId)->exists()) {
            Log::warning('TeamsOutbox: id pesan dari flow 7 sudah dipakai, disimpan tanpa id', [
                'outbox_id'        => $item->id,
                'teams_message_id' => $teamsMessageId,
            ]);

            $teamsMessageId = null;
        }

        if ($teamsMessageId === null && $response->status() === 200) {
            // Flow sudah punya aksi Response tetapi id-nya kosong: biasanya
            // Set variable di salah satu cabang belum dipasang. Pesannya tetap
            // terkirim; hanya reply ke pesan ini yang tidak akan tertaut.
            Log::info('TeamsOutbox: flow 7 membalas tanpa id pesan', [
                'outbox_id' => $item->id,
                'ticket_id' => $item->ticket_id,
            ]);
        }

        DB::transaction(function () use ($item, $teamsMessageId) {
            $item->markSent();

            // teams_message_id diisi kalau flow 7 membalas id pesannya (aksi
            // Response, fase 3 mention/reply), dan NULL untuk flow lama yang
            // hanya membalas 202. Dengan id, reply di Teams ke note ini bisa
            // tertaut ke note aslinya (TeamsInboundService::replyTargetId).
            //
            // Yang menahan gema pesan ini saat terbaca balik tetap aturan
            // "abaikan pesan dari akun koneksi" di TeamsInboundService; id di
            // sini menambah pagar kedua lewat existingIds(), bukan menggantikan.
            TicketMessageTeams::firstOrCreate(
                ['ticket_message_id' => $item->ticket_message_id],
                [
                    'chat_id'          => $item->chat_id,
                    'teams_message_id' => $teamsMessageId,
                    'direction'        => TicketMessageTeams::DIRECTION_OUT,
                ]
            );
        });

        return true;
    }

    /**
     * Id pesan Teams dari balasan flow 7, atau null.
     *
     * Flow 7 versi lama membalas 202 tanpa isi; versi fase 3 membalas 200 dengan
     * `{"message_id": "1789614743752"}`. Id pesan chat Teams adalah epoch
     * milidetik (lihat migrasi ticket_message_teams), jadi yang diterima hanya
     * deretan angka: isian lain, misalnya teks ekspresi yang salah ketik di
     * designer, lebih baik dibuang daripada disimpan sebagai id palsu.
     */
    public static function messageIdFromResponse(int $status, mixed $json): ?string
    {
        if ($status !== 200 || !is_array($json)) {
            return null;
        }

        $id = $json['message_id'] ?? null;

        if (is_int($id)) {
            $id = (string) $id;
        }

        if (!is_string($id)) {
            return null;
        }

        $id = trim($id);

        return preg_match('/^\d{1,64}$/', $id) ? $id : null;
    }
}
