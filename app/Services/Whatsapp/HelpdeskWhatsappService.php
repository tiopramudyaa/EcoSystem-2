<?php

namespace App\Services\Whatsapp;

use App\Models\Customer;
use App\Models\WhatsappOutbox;
use App\Support\FonnteSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi WhatsApp ke grup helpdesk. Tiap grup punya aturan customer sendiri.
 *
 * Dua kejadian: (1) permintaan baru menunggu di Ticket Validation, (2) balasan
 * email customer pada tiket. Keduanya dipindai dari DATABASE, bukan dipicu dari
 * controller: JARVIES menulis langsung ke database bersama, jadi pemicu di kode
 * EcoSystem akan melewatkan sebagian kejadian.
 */
class HelpdeskWhatsappService
{
    private const MAX_ATTEMPTS = 15;

    /**
     * Jeda (menit) sebelum percobaan ke-2 s.d. ke-5; sesudahnya tiap 2 jam. Gangguan
     * hampir sehari masih pulih sendiri, dan setelah gateway sehat pesan menunggu
     * paling lama 2 jam.
     */
    private const BACKOFF_MINUTES = [1, 5, 15, 60];
    private const LATER_BACKOFF_MINUTES = 120;

    /** Catatan baris yang mungkin sudah terkirim: tidak ikut "Retry all failed". */
    public const INTERRUPTED = 'Interrupted while sending; check the group before retrying.';

    /**
     * Kejadian yang lebih tua dari ini tidak pernah diantrekan. Tanpa batas ini,
     * impor tiket, perubahan parent customer, atau scheduler yang lama mati akan
     * mengirim balasan lama sebagai pesan baru.
     */
    public const MAX_AGE_HOURS = 24;

    private const INSERT_CHUNK = 500;

    private const BATCH = 20;

    /** Sesudah sekian percobaan gagal, gambar ditinggalkan agar teksnya tetap sampai. */
    private const IMAGE_ATTEMPTS = 2;

    public function __construct(
        private readonly FonnteClient $fonnte,
        private readonly EmailCard $cards,
        private readonly CardRenderer $renderer,
        private readonly AdminAlert $alert,
    ) {}

    /** Antrekan kejadian baru. Mengembalikan jumlah baris yang ditambahkan. */
    public function collect(): int
    {
        $settings = FonnteSettings::all();
        if (!FonnteSettings::isReady($settings)) {
            return 0;
        }

        $now = now();
        $oldest = $now->copy()->subHours(self::MAX_AGE_HOURS);
        $rows = [];

        foreach ($settings['routes'] as $route) {
            $group = $route['group_id'];
            $scope = $this->customerScope($route['customer_ids'] ?? []);
            $mode = $route['mode'] ?? FonnteSettings::MODE_ONLY;

            // Jenis pesan yang tidak dipilih untuk grup ini tidak dipindai sama sekali.
            $staging = !FonnteSettings::routeSends($route, WhatsappOutbox::EVENT_VALIDATION) ? collect() : DB::table('staging_tickets as s')
                ->where('s.id', '>', (int) $settings['baseline_staging_id'])
                ->where('s.created_at', '>=', $oldest)
                ->where('s.status', 'unvalidated')
                ->where(fn (Builder $q) => $this->matchCustomers($q, 's', $mode, $scope))
                ->whereNotExists(fn (Builder $q) => $this->alreadyQueued($q, WhatsappOutbox::EVENT_VALIDATION, 's.id', $group))
                ->orderBy('s.id')
                ->pluck('s.id');

            $replies = !FonnteSettings::routeSends($route, WhatsappOutbox::EVENT_EMAIL_REPLY) ? collect() : DB::table('ticket_message as m')
                ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
                ->where('m.id', '>', (int) $settings['baseline_message_id'])
                ->where('m.created_at', '>=', $oldest)
                ->where('m.sender_type', 'customer')
                ->where('m.channel', 'email')
                ->where('m.is_internal_note', false)
                ->whereNull('t.deleted_at')
                ->where(fn (Builder $q) => $this->matchCustomers($q, 't', $mode, $scope))
                ->whereNotExists(fn (Builder $q) => $this->originEmail($q))
                ->whereNotExists(fn (Builder $q) => $this->alreadyQueued($q, WhatsappOutbox::EVENT_EMAIL_REPLY, 'm.id', $group))
                ->orderBy('m.id')
                ->pluck('m.id');

            $events = collect()
                ->concat($staging->map(fn ($id) => [WhatsappOutbox::EVENT_VALIDATION, $id]))
                ->concat($replies->map(fn ($id) => [WhatsappOutbox::EVENT_EMAIL_REPLY, $id]));

            foreach ($events as [$eventType, $sourceId]) {
                $rows[] = [
                    'event_type' => $eventType,
                    'source_id'  => $sourceId,
                    'target'     => $group,
                    'group_name' => $route['group_name'] ?? '',
                    'status'     => WhatsappOutbox::PENDING,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        // Dipotong-potong: satu INSERT raksasa melewati batas placeholder database.
        $queued = 0;
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            $queued += DB::table('whatsapp_outbox')->insertOrIgnore($chunk);
        }

        return $queued;
    }

    /**
     * Cocok lewat customer ATAU end customer. "Semua kecuali" adalah kebalikannya:
     * tidak satu pun dari keduanya boleh ada di daftar (kolom kosong tidak dihitung).
     */
    private function matchCustomers(Builder $query, string $alias, string $mode, array $scope): void
    {
        if ($mode !== FonnteSettings::MODE_EXCEPT) {
            $query->whereIn("{$alias}.customer_id", $scope)->orWhereIn("{$alias}.end_customer_id", $scope);

            return;
        }

        foreach (["{$alias}.customer_id", "{$alias}.end_customer_id"] as $column) {
            $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, $scope));
        }
    }

    /** @return array{sent:int, failed:int, skipped:int} */
    public function flush(): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        $settings = FonnteSettings::all();
        if (!FonnteSettings::isReady($settings)) {
            if ($settings['enabled'] && $settings['token'] && FonnteSettings::token($settings) === null) {
                $this->alert->cannotSend('The stored Fonnte token cannot be read (was APP_KEY changed?). Paste the token again.');
            }

            return $result;
        }
        // Proses yang mati di tengah kirim: jangan kirim ulang otomatis (bisa dobel).
        $stuck = fn () => WhatsappOutbox::where('status', WhatsappOutbox::SENDING)
            ->where('updated_at', '<', now()->subMinutes(15));
        $interrupted = ['status' => WhatsappOutbox::FAILED, 'last_error' => self::INTERRUPTED];
        $stuck()->where('event_type', WhatsappOutbox::EVENT_ADMIN_ALERT)->update($interrupted);
        $gaveUp = $stuck()->update($interrupted);

        $due = WhatsappOutbox::where('status', WhatsappOutbox::PENDING)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            // Peringatan admin didahulukan dari antrean pesan biasa.
            ->orderByRaw('CASE WHEN event_type = ? THEN 0 ELSE 1 END', [WhatsappOutbox::EVENT_ADMIN_ALERT])
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        foreach ($due as $row) {
            // Dibaca ulang tiap pesan: mematikan integrasi atau mengubah aturan
            // berlaku saat itu juga, bukan baru pada run berikutnya.
            $settings = FonnteSettings::all();
            if (!FonnteSettings::isReady($settings)) {
                break;
            }
            $token = FonnteSettings::token($settings);
            $routes = collect($settings['routes'])->keyBy('group_id');

            // Klaim atomik: run lain yang sudah mengambil baris ini membuat update = 0.
            $claimed = WhatsappOutbox::whereKey($row->id)
                ->where('status', WhatsappOutbox::PENDING)
                ->update(['status' => WhatsappOutbox::SENDING, 'updated_at' => now()]);
            if (!$claimed) {
                continue;
            }
            // Samakan model dengan database; tanpa ini update ke 'pending' dianggap
            // tidak berubah dan baris tertinggal di 'sending'.
            $row->status = WhatsappOutbox::SENDING;
            $row->syncOriginalAttribute('status');

            $prepared = $this->prepare($row, $settings, $routes);
            if (is_string($prepared)) {
                $row->update(['status' => WhatsappOutbox::SKIPPED, 'last_error' => $prepared]);
                $result['skipped']++;
                continue;
            }
            [$message, $png, $note] = $prepared;

            $response = $this->fonnte->send($token, $row->target, $message, $png);
            $attempts = $row->attempts + 1;

            if ($response['ok']) {
                $id = $response['data']['id'] ?? null;
                $row->update([
                    'status'              => WhatsappOutbox::SENT,
                    'attempts'            => $attempts,
                    'message'             => $message,
                    'provider_message_id' => is_array($id) ? (string) ($id[0] ?? '') : (string) $id,
                    // Terkirim, tetapi catat bila gambarnya tidak ikut.
                    'last_error'          => $note,
                    'sent_at'             => now(),
                ]);
                $result['sent']++;
                continue;
            }

            $final = $attempts >= self::MAX_ATTEMPTS;
            $row->update([
                'status'          => $final ? WhatsappOutbox::FAILED : WhatsappOutbox::PENDING,
                'attempts'        => $attempts,
                'message'         => $message,
                'last_error'      => mb_substr((string) $response['error'], 0, 500),
                'next_attempt_at' => $final ? null : now()->addMinutes(self::BACKOFF_MINUTES[$attempts - 1] ?? self::LATER_BACKOFF_MINUTES),
            ]);
            $result['failed']++;
            $gaveUp += $final && $row->event_type !== WhatsappOutbox::EVENT_ADMIN_ALERT ? 1 : 0;
            Log::warning('HelpdeskWhatsappService: send failed', ['outbox_id' => $row->id, 'attempt' => $attempts, 'error' => $response['error']]);
        }

        $this->alert->afterRun($gaveUp);

        return $result;
    }

    /**
     * Isi yang akan dikirim untuk satu baris, atau alasan (string) mengapa dilewati.
     *
     * @return string|array{0: string, 1: ?string, 2: ?string} [pesan, PNG, catatan]
     */
    private function prepare(WhatsappOutbox $row, array $settings, $routes): string|array
    {
        if ($row->event_type === WhatsappOutbox::EVENT_ADMIN_ALERT) {
            return (string) $row->target === $settings['admin_group_id']
                ? [(string) $row->message, null, null]
                : 'The admin group was changed or removed.';
        }

        if (!$routes->has((string) $row->target)) {
            return 'This group was removed from the settings.';
        }

        $link = $this->linkFor($row);
        if ($link === null) {
            return 'No longer needs follow up (already processed or deleted).';
        }

        // Aturan grup bisa berubah sejak diantrekan (atau sebelum Retry):
        // yang berlaku adalah aturan SEKARANG, bukan aturan saat diantrekan.
        if (!FonnteSettings::routeSends($routes[$row->target], $row->event_type)) {
            return 'This group no longer receives this kind of message.';
        }
        if (!$this->stillCovered($row, $routes[$row->target])) {
            return 'The customer rule of this group no longer covers this message.';
        }

        $template = FonnteSettings::templateFor($settings, $routes[$row->target], $row->event_type);
        [$png, $note] = empty($routes[$row->target]['attach_image']) ? [null, null] : $this->imageFor($row);

        $isSinergi = str_contains($template, FonnteSettings::SINERGI_LINK_PLACEHOLDER) && $this->isSinergi($row);

        $details = \App\Support\MessageDetails::for($row->event_type, (int) $row->source_id);
        // Caption Sinergi memakai judul utuh (300 karakter) dengan penyamaran rahasia yang lebih ketat.
        if (FonnteSettings::routeUsesCaption($routes[$row->target])) {
            $details['{subject}'] = (string) $this->cards->subjectFor($row);
        }

        return [FonnteSettings::render($template, $link, $this->ticketNumberFor($row), $details, $isSinergi), $png, $note];
    }

    /** Nomor tiket customer dari judul/isi email baris ini, atau null bila tidak ada. */
    private function ticketNumberFor(WhatsappOutbox $row): ?string
    {
        if ($row->event_type === WhatsappOutbox::EVENT_VALIDATION) {
            $s = DB::table('staging_tickets')->where('id', $row->source_id)->first(['description', 'body', 'email_body_html']);

            return $s ? TicketNumberReader::read($s->description, $s->body ?: $s->email_body_html) : null;
        }

        $m = DB::table('ticket_message as m')
            ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
            ->where('m.id', $row->source_id)
            ->first(['t.description', 't.subject', 'm.message', 'm.message_html']);

        return $m ? TicketNumberReader::read(trim($m->description . ' ' . $m->subject), $m->message ?: $m->message_html) : null;
    }

    private function stillCovered(WhatsappOutbox $row, array $route): bool
    {
        $scope = $this->customerScope($route['customer_ids'] ?? []);
        $mode = $route['mode'] ?? FonnteSettings::MODE_ONLY;

        return $this->eventMatches($row, $mode, $scope);
    }

    private function isSinergi(WhatsappOutbox $row): bool
    {
        $ids = Customer::where('customer_code', FonnteSettings::SINERGI_CUSTOMER_CODE)->pluck('customer_id')->all();

        return $this->eventMatches($row, FonnteSettings::MODE_ONLY, $this->customerScope($ids));
    }

    /** Apakah customer / end customer kejadian ini lolos aturan itu. */
    private function eventMatches(WhatsappOutbox $row, string $mode, array $scope): bool
    {
        [$query, $alias] = $row->event_type === WhatsappOutbox::EVENT_VALIDATION
            ? [DB::table('staging_tickets as s')->where('s.id', $row->source_id), 's']
            : [DB::table('ticket_message as m')->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')->where('m.id', $row->source_id), 't'];

        return $query->where(fn (Builder $q) => $this->matchCustomers($q, $alias, $mode, $scope))->exists();
    }

    /** @return array{0: ?string, 1: ?string} [isi PNG, catatan bila tanpa gambar] */
    private function imageFor(WhatsappOutbox $row): array
    {
        if ($row->attempts >= self::IMAGE_ATTEMPTS) {
            return [null, 'Sent without the image after ' . self::IMAGE_ATTEMPTS . ' failed attempts.'];
        }

        try {
            $card = $this->cards->forOutbox($row);

            return [$card ? $this->renderer->render($card) : null, $card ? null : 'Sent without the image: the email was not found.'];
        } catch (\Throwable $e) {
            Log::warning('HelpdeskWhatsappService: card image failed', ['outbox_id' => $row->id, 'error' => $e->getMessage()]);

            return [null, 'Sent without the image: it could not be created on this server.'];
        }
    }

    /** Customer terpilih beserta anaknya (end customer). */
    public function customerScope(array $customerIds): array
    {
        $ids = array_map('intval', $customerIds);

        $children = Customer::whereIn('parent_customer_id', $ids)->pluck('customer_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_merge($ids, $children)));
    }

    /** Link langsung ke EcoSystem, atau null bila kejadiannya sudah tidak perlu ditindaklanjuti. */
    private function linkFor(WhatsappOutbox $row): ?string
    {
        // Dari APP_URL: scheduler tidak punya request.
        $base = rtrim((string) config('app.url'), '/');

        if ($row->event_type === WhatsappOutbox::EVENT_VALIDATION) {
            $waiting = DB::table('staging_tickets')->where('id', $row->source_id)->where('status', 'unvalidated')->exists();

            return $waiting ? "{$base}/staging-tickets?open={$row->source_id}" : null;
        }

        $ticketId = DB::table('ticket_message as m')
            ->join('ticket as t', 't.ticket_id', '=', 'm.ticket_id')
            ->where('m.id', $row->source_id)
            ->whereNull('t.deleted_at')
            ->value('t.ticket_id');

        return $ticketId ? "{$base}/ticket/{$ticketId}" : null;
    }

    /**
     * Pesan pertama tiket hasil Ticket Validation adalah email asal, bukan balasan.
     * Dikenali lewat Message-ID. Email relay boleh tanpa Message-ID (NULL tidak
     * pernah sama dengan NULL), jadi untuk itu yang dikecualikan adalah pesan
     * paling awal di tiketnya, bukan semua pesan tanpa Message-ID.
     */
    private function originEmail(Builder $query): void
    {
        $query->select(DB::raw(1))
            ->from('staging_tickets as origin')
            ->whereColumn('origin.ticket_id', 'm.ticket_id')
            ->where(fn (Builder $q) => $q
                ->whereColumn('origin.email_message_id', 'm.email_message_id')
                ->orWhere(fn (Builder $q) => $q
                    ->whereNull('origin.email_message_id')
                    ->whereNotExists(fn (Builder $q) => $q->select(DB::raw(1))
                        ->from('ticket_message as earlier')
                        ->whereColumn('earlier.ticket_id', 'm.ticket_id')
                        ->whereColumn('earlier.id', '<', 'm.id'))));
    }

    private function alreadyQueued(Builder $query, string $eventType, string $sourceColumn, string $group): void
    {
        $query->select(DB::raw(1))
            ->from('whatsapp_outbox as o')
            ->where('o.event_type', $eventType)
            ->where('o.target', $group)
            ->whereColumn('o.source_id', $sourceColumn);
    }
}
