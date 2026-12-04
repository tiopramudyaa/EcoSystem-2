<?php

namespace App\Http\Controllers;

use App\Models\StagingTicket;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\StagingTicketService;
use App\Support\EmailCustomerResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
 *   - SLA mulai dari waktu kirim email (sent_at).
 *
 * Beda dengan inbox support@ (fase 1):
 *   - greeting otomatis dilewati (email tidak ada di mailbox support@),
 *   - lampiran belum diteruskan,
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
            'internet_message_id' => [$isGet ? 'required' : 'nullable', 'string', 'max:500'],
            'conversation_id'     => ['nullable', 'string', 'max:255'],
            'in_reply_to'         => ['nullable', 'string', 'max:500'],
        ], [
            'body_html.prohibited'         => 'body_html is not accepted over GET. Use POST for HTML email bodies, or send body_text.',
            'internet_message_id.required' => 'internet_message_id is required over GET to prevent duplicate requests.',
        ]);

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

        $context = ['mailbox' => $mailbox, 'from' => $fromEmail, 'subject' => $subject];

        // NDR / auto-reply sistem tidak pernah menjadi permintaan customer.
        if (preg_match('/^(mailer-daemon|postmaster|microsoftexchange[^@]*)@/i', $fromEmail)) {
            Log::info('InboundEmail: NDR/system sender dilewati', $context);
            return $this->result('ignored_system_sender');
        }

        // Dedup: email yang sama sudah pernah masuk (retry flow, kirim ulang manual).
        if ($msgId) {
            $existing = StagingTicket::where('email_message_id', $msgId)->first();
            if ($existing) {
                return $this->result('duplicate', ['staging_id' => (int) $existing->id]);
            }
            $existingMsg = TicketMessage::where('email_message_id', $msgId)->first();
            if ($existingMsg) {
                return $this->result('duplicate', ['ticket_id' => (int) $existingMsg->ticket_id]);
            }
        }

        // Balasan untuk tiket yang sudah ada: belum disambungkan di fase 1.
        $ticketId = $this->findExistingTicketId($threadId, $inReplyTo);
        if ($ticketId) {
            Log::info('InboundEmail: email adalah balasan tiket yang sudah ada, tidak dibuat staging', $context + ['ticket_id' => $ticketId]);
            return $this->result('existing_ticket', ['ticket_id' => $ticketId]);
        }

        $customer = EmailCustomerResolver::resolve($fromEmail, 'InboundEmail');
        if (!$customer) {
            Log::info('InboundEmail: pengirim tidak terdaftar sebagai customer, email dilewati', $context);
            return $this->result('ignored_unknown_sender');
        }

        $rawHtml = isset($data['body_html']) && trim($data['body_html']) !== ''
            ? $data['body_html']
            : nl2br(e((string) ($data['body_text'] ?? '')), false);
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
            'has_attachments'     => false,
            'cc_emails'           => $this->parseCc($data['cc'] ?? null),
            'received_at'         => $sentAt,
            'skip_greeting'       => true,
        ]);

        $status = $record->wasRecentlyCreated ? 'created' : 'merged';
        Log::info('InboundEmail: email relay masuk ke staging', $context + [
            'status'      => $status,
            'staging_id'  => $record->id,
            'customer_id' => $customer->customer_id,
        ]);

        return $this->result($status, [
            'staging_id'  => (int) $record->id,
            'customer_id' => (int) $customer->customer_id,
            'customer'    => \DB::table('customer_basic_data')
                ->where('customer_id', $customer->customer_id)
                ->value('name_1') ?? $customer->customer_code,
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
