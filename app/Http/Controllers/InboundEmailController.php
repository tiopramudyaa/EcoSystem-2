<?php

namespace App\Http\Controllers;

use App\Models\StagingTicket;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\AccommodationService;
use App\Services\StagingTicketService;
use App\Support\EmailCustomerResolver;
use App\Support\InboundEmailAttachments;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Relay email dari mailbox selain support@ ke Ticket Validation.
 *
 * Kasus utama: customer yang hanya bisa mengirim email ke domainnya sendiri,
 * sehingga permintaannya masuk ke mailbox konsultan di tenant customer
 * (mis. nama@sinergilestari.id), bukan ke support@eclectic.co.id. Power
 * Automate membaca mailbox itu lalu POST subject + body ke endpoint ini.
 *
 * Aturan yang sama dengan inbox support@:
 *   - pengirim harus dikenali sebagai customer (EmailCustomerResolver),
 *   - dedup via internet_message_id / conversation_id,
 *   - SLA mulai dari waktu kirim email (sent_at),
 *   - lampiran dan gambar inline ikut tersimpan (dikirim di field attachments,
 *     lihat InboundEmailAttachments).
 *
 * Anti-duplikat: internet_message_id wajib. Email dengan ID yang sudah pernah
 * masuk (staging apa pun statusnya, atau pesan tiket) dijawab `duplicate`.
 * Dua request dengan ID sama yang datang bersamaan (retry Power Automate)
 * diserialkan dengan cache lock, sehingga hanya satu yang membuat staging.
 *
 * Beda dengan inbox support@:
 *   - greeting otomatis dilewati (email tidak ada di mailbox support@),
 *   - balasan untuk tiket yang sudah ada TIDAK disimpan, hanya dilaporkan
 *     (status existing_ticket) supaya tidak menjadi staging ganda.
 *
 * Semua hasil yang bukan error validasi dijawab HTTP 200 dengan `status`, agar
 * Power Automate tidak mengulang (retry) email yang memang sengaja dilewati.
 */
class InboundEmailController extends Controller
{
    /** Batas isi email lewat GET: query string ikut tercatat di log dan panjang URL terbatas. */
    private const GET_BODY_MAX = 4000;

    public function store(Request $request, StagingTicketService $staging, EmailController $email): JsonResponse
    {
        // Laravel otomatis menambahkan HEAD ke route GET. HEAD tidak boleh membuat data.
        if ($request->isMethod('HEAD')) {
            return response()->json(['success' => false, 'message' => 'Method not allowed.'], 405);
        }

        // GET hanya untuk alat yang tidak bisa POST. Aturan lebih ketat:
        //  - internet_message_id wajib, karena GET bisa diulang otomatis oleh
        //    proxy/alat lain dan tanpa ID itu tiket akan dobel;
        //  - hanya body_text (tanpa HTML), maksimal GET_BODY_MAX karakter: query
        //    string dipindai WAF dan nilai yang cocok pola dicatat ke log keamanan.
        $isGet = $request->isMethod('GET');

        // Saklar penghadang duplikat (INBOUND_EMAIL_DEDUP). Sementara mati supaya
        // email uji yang sama bisa dikirim berulang kali.
        $dedup = (bool) config('services.inbound_email.dedup', false);

        $data = $request->validate([
            'mailbox'             => ['nullable', 'email', 'max:255'],
            'from_email'          => ['required', 'email', 'max:255'],
            'from_name'           => ['nullable', 'string', 'max:255'],
            'subject'             => ['nullable', 'string', 'max:1000'],
            'body_html'           => $isGet
                ? ['prohibited']
                : ['nullable', 'string', 'max:2000000', 'required_without:body_text'],
            'body_text'           => $isGet
                ? ['required', 'string', 'max:' . self::GET_BODY_MAX]
                : ['nullable', 'string', 'max:2000000', 'required_without:body_html'],
            'cc'                  => ['nullable'],
            'sent_at'             => ['nullable', 'date'],
            // Wajib selama penghadang duplikat aktif: satu-satunya kuncinya.
            'internet_message_id' => [$dedup ? 'required' : 'nullable', 'string', 'max:500'],
            'conversation_id'     => ['nullable', 'string', 'max:255'],
            'in_reply_to'         => ['nullable', 'string', 'max:500'],
            'attachments'         => $isGet ? ['prohibited'] : ['nullable'],
        ], [
            'body_html.prohibited'         => 'body_html is not accepted over GET. Use POST for HTML email bodies, or send body_text.',
            'attachments.prohibited'       => 'attachments are not accepted over GET. Use POST.',
            'internet_message_id.required' => 'internet_message_id is required to prevent duplicate tickets.',
        ]);

        // Bentuk lampiran diperiksa sebelum menyentuh database (422 bila salah).
        $attachments = InboundEmailAttachments::parse($data['attachments'] ?? null);

        $mailbox   = isset($data['mailbox']) ? strtolower(trim($data['mailbox'])) : null;
        $fromEmail = strtolower(trim($data['from_email']));
        $subject   = trim((string) ($data['subject'] ?? '')) ?: '(no subject)';
        $msgId     = $this->normalizeMessageId($data['internet_message_id'] ?? null);
        $threadId  = $data['conversation_id'] ?? null;
        $inReplyTo = $this->normalizeMessageId($data['in_reply_to'] ?? null);

        $allowed = config('services.inbound_email.mailboxes', []);
        if (!empty($allowed) && (!$mailbox || !in_array($mailbox, $allowed, true))) {
            return response()->json([
                'success' => false,
                'message' => 'Mailbox is not registered for relay.',
            ], 403);
        }

        $context = ['mailbox' => $mailbox, 'from' => $fromEmail, 'subject' => $subject, 'message_id' => $msgId];

        // NDR / auto-reply sistem tidak pernah menjadi permintaan customer.
        if (preg_match('/^(mailer-daemon|postmaster|microsoftexchange[^@]*)@/i', $fromEmail)) {
            Log::info('InboundEmail: NDR/system sender dilewati', $context);
            return $this->result('ignored_system_sender');
        }

        if (!$dedup) {
            return $this->process($data, $attachments, $staging, $email, $msgId, $fromEmail, $subject, $threadId, $inReplyTo, $context, false);
        }

        // Request kembar yang datang bersamaan (retry Power Automate, trigger
        // terpanggil dua kali) sama-sama lolos cek dedup di bawah sebelum salah
        // satunya sempat menyimpan. Lock per Message-ID membuat yang kedua
        // menunggu, lalu melihat staging yang baru dibuat dan menjawab duplicate.
        $lock = Cache::lock('inbound-email:' . sha1((string) $msgId), 120);
        try {
            $lock->block(30);
        } catch (LockTimeoutException) {
            Log::info('InboundEmail: email yang sama sedang diproses request lain', $context);
            return $this->result('duplicate', ['in_progress' => true]);
        }

        try {
            return $this->process($data, $attachments, $staging, $email, $msgId, $fromEmail, $subject, $threadId, $inReplyTo, $context, true);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param bool $dedup false = setiap request menjadi staging baru: cek
     *        Message-ID, cek balasan tiket (existing_ticket), dan penggabungan
     *        thread (merged) semuanya dilewati, karena email uji yang dikirim
     *        ulang punya Message-ID dan conversation_id yang sama.
     */
    private function process(
        array $data,
        array $attachments,
        StagingTicketService $staging,
        EmailController $email,
        ?string $msgId,
        string $fromEmail,
        string $subject,
        ?string $threadId,
        ?string $inReplyTo,
        array $context,
        bool $dedup
    ): JsonResponse {
        $rawHtml = isset($data['body_html']) && trim($data['body_html']) !== ''
            ? $data['body_html']
            : nl2br(e((string) ($data['body_text'] ?? '')), false);

        // Balasan atas email Accommodation masuk ke chat permintaannya, sama seperti di inbox support@.
        // Diperiksa sebelum dedup tiket dan customer: pengirimnya orang di permintaan itu (biasanya karyawan),
        // dan balasan ini tidak boleh menjadi permintaan customer baru.
        try {
            $accommodation = app(AccommodationService::class)->recordEmailReply(
                $rawHtml,
                $fromEmail,
                $data['from_name'] ?? null,
                $email->extractReplyBodyPublic($rawHtml),
                $msgId,
                $subject,
                [$inReplyTo]
            );
        } catch (\Throwable $e) {
            $accommodation = null;
            Log::error('InboundEmail: balasan Accommodation gagal dicatat (non-fatal)', $context + ['error' => $e->getMessage()]);
        }
        if ($accommodation) {
            Log::info('InboundEmail: balasan Accommodation dicatat', $context + ['accommodation_request_id' => $accommodation->id]);
            return $this->result('accommodation_reply', [
                'accommodation_request_id' => (int) $accommodation->id,
                'request_number'           => $accommodation->number(),
            ]);
        }

        if ($dedup) {
            // Dedup: email yang sama sudah pernah masuk (retry flow, kirim ulang manual),
            // apa pun status staging-nya (unvalidated, approved, rejected).
            $existing = StagingTicket::where('email_message_id', $msgId)->first();
            if ($existing) {
                Log::info('InboundEmail: duplikat dilewati', $context + ['staging_id' => $existing->id]);
                return $this->result('duplicate', ['staging_id' => (int) $existing->id]);
            }
            $existingMsg = TicketMessage::where('email_message_id', $msgId)->first();
            if ($existingMsg) {
                Log::info('InboundEmail: duplikat dilewati', $context + ['ticket_id' => $existingMsg->ticket_id]);
                return $this->result('duplicate', ['ticket_id' => (int) $existingMsg->ticket_id]);
            }

            // Balasan untuk tiket yang sudah ada: belum disambungkan.
            $ticketId = $this->findExistingTicketId($threadId, $inReplyTo);
            if ($ticketId) {
                Log::info('InboundEmail: email adalah balasan tiket yang sudah ada, tidak dibuat staging', $context + ['ticket_id' => $ticketId]);
                return $this->result('existing_ticket', ['ticket_id' => $ticketId]);
            }
        }

        $customer = EmailCustomerResolver::resolve($fromEmail, 'InboundEmail');
        if (!$customer) {
            Log::info('InboundEmail: pengirim tidak terdaftar sebagai customer, email dilewati', $context);
            return $this->result('ignored_unknown_sender');
        }

        $bodyHtml = $email->extractReplyBodyPublic($rawHtml);

        $sentAt = isset($data['sent_at']) ? Carbon::parse($data['sent_at'])->utc() : Carbon::now('UTC');
        if ($sentAt->isFuture()) {
            $sentAt = Carbon::now('UTC'); // jam pengirim salah: jangan mundurkan SLA ke masa depan
        }

        $record = $staging->createFromEmail([
            'customer_id'         => $customer->customer_id,
            'from_email'          => $fromEmail,
            'from_name'           => $data['from_name'] ?? $fromEmail,
            'subject'             => $subject,
            'body_html'           => $bodyHtml,
            'conversation_id'     => $threadId,
            'internet_message_id' => $msgId,
            'graph_message_id'    => null,
            'has_attachments'     => !empty($attachments['files']),
            'cc_emails'           => $this->parseCc($data['cc'] ?? null),
            'received_at'         => $sentAt,
            'skip_greeting'       => true,
            'allow_duplicate'     => !$dedup,
        ]);

        $status = $record->wasRecentlyCreated ? 'created' : 'merged';

        // Berkas hanya disimpan untuk staging yang baru dibuat. Email yang
        // tergabung (merged) ke staging lain di thread yang sama juga tidak
        // menyimpan isinya, sama seperti body-nya.
        $stored = ['attachments' => 0, 'inline_images' => 0];
        if ($status === 'created' && !empty($attachments['files'])) {
            $stored = InboundEmailAttachments::store($attachments['files'], (string) $bodyHtml, (int) $record->id);
            if ($stored['html'] !== $bodyHtml) {
                $record->update(['email_body_html' => $stored['html']]);
            }
        }

        if (!empty($attachments['skipped'])) {
            Log::warning('InboundEmail: sebagian lampiran tidak disimpan', $context + [
                'staging_id' => $record->id,
                'skipped'    => $attachments['skipped'],
            ]);
        }

        Log::info('InboundEmail: email relay masuk ke staging', $context + [
            'status'        => $status,
            'staging_id'    => $record->id,
            'customer_id'   => $customer->customer_id,
            'attachments'   => $stored['attachments'],
            'inline_images' => $stored['inline_images'],
        ]);

        return $this->result($status, [
            'staging_id'          => (int) $record->id,
            'customer_id'         => (int) $customer->customer_id,
            'customer'            => \DB::table('customer_basic_data')
                ->where('customer_id', $customer->customer_id)
                ->value('name_1') ?? $customer->customer_code,
            'attachments'         => $stored['attachments'],
            'inline_images'       => $stored['inline_images'],
            'skipped_attachments' => $attachments['skipped'],
        ], $status === 'created' ? 201 : 200);
    }

    private function findExistingTicketId(?string $threadId, ?string $inReplyTo): ?int
    {
        if ($threadId) {
            $id = Ticket::where('email_thread_id', $threadId)->value('ticket_id')
                ?? StagingTicket::where('email_thread_id', $threadId)
                    ->where('status', 'approved')
                    ->whereNotNull('ticket_id')
                    ->value('ticket_id');
            if ($id) {
                return (int) $id;
            }
        }

        if ($inReplyTo) {
            $id = TicketMessage::where('email_message_id', $inReplyTo)->value('ticket_id');
            if ($id) {
                return (int) $id;
            }
        }

        return null;
    }

    /** Samakan bentuk Message-ID dengan yang disimpan inbox support@: "<id@domain>". */
    private function normalizeMessageId(?string $id): ?string
    {
        $id = trim((string) $id);
        if ($id === '') {
            return null;
        }
        return str_starts_with($id, '<') ? $id : '<' . trim($id, '<>') . '>';
    }

    /**
     * CC bisa datang sebagai string "a@x.com; b@y.com" (Power Automate) atau array
     * ["a@x.com"] / [{"address":"a@x.com","name":"A"}]. Bentuk simpanan sama
     * dengan inbox support@: [{name, address}].
     */
    private function parseCc(mixed $cc): ?array
    {
        if (is_string($cc)) {
            $cc = preg_split('/[;,]/', $cc) ?: [];
        }
        if (!is_array($cc)) {
            return null;
        }

        $out = [];
        foreach ($cc as $item) {
            $address = is_array($item) ? ($item['address'] ?? null) : $item;
            $address = strtolower(trim((string) $address));
            if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $out[$address] = [
                    'name'    => is_array($item) ? ($item['name'] ?? null) : null,
                    'address' => $address,
                ];
            }
        }

        return $out ? array_values($out) : null;
    }

    private function result(string $status, array $extra = [], int $code = 200): JsonResponse
    {
        return response()->json(['success' => true, 'status' => $status] + $extra, $code);
    }
}
