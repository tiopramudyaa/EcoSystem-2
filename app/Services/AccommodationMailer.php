<?php

namespace App\Services;

use App\Exceptions\EmailSendException;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\PasswordSetupController;
use App\Models\AccommodationRequest;
use App\Models\TicketMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mengirim email Accommodation lewat Microsoft Graph (mailbox pengirim yang sama dengan email
 * set password dan notifikasi keamanan). Tidak pernah melempar: hasilnya dikembalikan supaya
 * pemanggil bisa mencatat sent atau failed tanpa membatalkan keputusan approval.
 */
class AccommodationMailer
{
    /**
     * Class of the wrapper around every email sent. EcoSystem and the customer portal both treat an element with this
     * class as quoted text and drop it when they read a mail, so neither copies our own email into a ticket chat.
     */
    public const NOT_FOR_COPYING = 'OutlookMessageHeader';

    /**
     * Each address in To gets its own email with its own Approve and Reject link, so the system knows who
     * replied. CC, BCC and the maker get one copy without the buttons (a link in a copy could be used by the wrong
     * person). With no links and no $only the request goes out as one plain email to everybody.
     *
     * $onSent is called with each address (or 'copy') as soon as Graph accepted its email. $reminder, when given, is a
     * line shown above the details and the email is sent as a "Re:" of the first one.
     *
     * @param  array<string,string>  $links  To address => that person's reply page
     * @param  array<int,string>|null  $only  send only to these To addresses (and 'copy' for the CC and BCC copy); null = everybody
     * @return array{ok: bool, error: ?string, sent: array<int,string>, thread: ?array}  sent = the addresses (or 'copy' / 'all') that Graph accepted;
     *         thread = what the last email left in the ticket's email conversation (see post()), null when it was not sent there
     */
    public static function send(AccommodationRequest $request, array $links = [], ?string $signedBy = null, ?array $only = null, ?callable $onSent = null, ?string $maker = null, ?string $reminder = null): array
    {
        $request->loadMissing(['items.employee.basicData', 'requester.basicData', 'decider.basicData', 'ticket', 'project', 'attachments']);

        try {
            $attachments = [];
            foreach ($request->attachments as $file) {
                if (!Storage::disk('local')->exists($file->path)) {
                    return ['ok' => false, 'error' => "Attachment \"{$file->original_name}\" is missing on the server.", 'sent' => []];
                }
                $attachments[] = [
                    '@odata.type'  => '#microsoft.graph.fileAttachment',
                    'name'         => $file->original_name,
                    'contentType'  => $file->mime ?: 'application/octet-stream',
                    'contentBytes' => base64_encode(Storage::disk('local')->get($file->path)),
                ];
            }

            $people = fn (array $addresses) => collect($addresses)
                ->map(fn ($address) => ['emailAddress' => ['address' => $address]])
                ->values()
                ->all();
            $to  = (array) ($request->to_emails ?? []);
            $cc  = (array) ($request->cc_emails ?? []);
            $bcc = (array) ($request->bcc_emails ?? []);

            // The maker gets the copy too (without buttons), so they see what the approvers received.
            $self    = (string) config('services.microsoft_graph.sender_email');
            $listed  = array_map('strtolower', array_merge($to, $cc, $bcc));
            $copyCc  = $maker && !in_array(strtolower($maker), $listed, true) ? array_merge($cc, [$maker]) : $cc;

            $mails = [];
            if ($links || $only !== null) {
                foreach ($to as $address) {
                    if (!isset($links[$address]) || ($only !== null && !in_array($address, $only, true))) {
                        continue;
                    }
                    $mails[$address] = [
                        'body'         => self::body($request, $links[$address], $address, null, false, $signedBy, null, $reminder),
                        'toRecipients' => $people([$address]),
                    ];
                }
                if (($copyCc || $bcc) && ($only === null || in_array('copy', $only, true))) {
                    // With only BCC addresses, the copy is addressed to the sender mailbox and everybody else is in BCC,
                    // so BCC recipients never see each other.
                    $copyTo = $copyCc ?: ($self !== '' ? [$self] : $bcc);
                    $copy   = ['body' => self::body($request, null, null, $to, false, $signedBy), 'toRecipients' => $people($copyTo)];
                    if ($bcc && $copyTo !== $bcc) {
                        $copy['bccRecipients'] = $people($bcc);
                    }
                    $mails['copy'] = $copy;
                }
            } else {
                $one = ['body' => self::body($request, null, null, null, false, $signedBy), 'toRecipients' => $people($to)];
                if ($cc) {
                    $one['ccRecipients'] = $people($cc);
                }
                if ($bcc) {
                    $one['bccRecipients'] = $people($bcc);
                }
                $mails['all'] = $one;
            }

            $failed = [];
            $sent   = [];
            $reason = '';
            $thread = null;
            $icons  = self::iconAttachments($request);
            foreach ($mails as $label => $mail) {
                $message = [
                    // A reminder is a "Re:" of the first email, so mail clients keep the two together.
                    'subject'      => ($reminder !== null ? 'Re: ' : '') . self::subject($request),
                    'body'         => ['contentType' => 'HTML', 'content' => $mail['body']],
                    'toRecipients' => $mail['toRecipients'],
                ] + array_intersect_key($mail, array_flip(['ccRecipients', 'bccRecipients']));
                if ($attachments || $icons) {
                    $message['attachments'] = array_merge($attachments, $icons);
                }

                $inThread = null;
                $error    = self::post($request, $message, $inThread, $reminder !== null ? 'reminder' : 'request');
                $thread   = $inThread ? $inThread + ['html' => self::body($request, null, null, null, true, $signedBy)] : $thread;
                if ($error !== null) {
                    $failed[] = $label === 'copy' ? 'the CC and BCC copy' : ($label === 'all' ? 'everybody' : $label);
                    $reason   = $reason ?: $error;
                } else {
                    $sent[] = (string) $label;
                    if ($onSent !== null) {
                        $onSent((string) $label); // progress is saved email by email
                    }
                }
            }

            if ($failed) {
                return ['ok' => false, 'error' => Str::limit('Not sent to ' . implode(', ', $failed) . '. ' . $reason, 300), 'sent' => $sent, 'thread' => $thread];
            }

            return ['ok' => true, 'error' => null, 'sent' => $sent, 'thread' => $thread];
        } catch (Throwable $e) {
            Log::error('AccommodationMailer: gagal kirim email', [
                'accommodation_request_id' => $request->id,
                'error'                    => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 300), 'sent' => []];
        }
    }

    /**
     * A message written in the conversation, sent as one plain email to To, CC and BCC (no Approve and Reject
     * buttons). $html is already cleaned. Never throws: the answer says whether Graph accepted it.
     *
     * @param  array<int,string>  $to
     * @param  array<int,string>  $cc
     * @param  array<int,string>  $bcc
     * @param  array{name:string,text:string}|null  $quoted  the message this one replies to
     * @return array{ok: bool, error: ?string}
     */
    public static function sendMessage(AccommodationRequest $request, string $senderName, string $html, array $to, array $cc, array $bcc, ?array $quoted = null): array
    {
        try {
            $e      = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            $people = fn (array $addresses) => collect($addresses)
                ->map(fn ($address) => ['emailAddress' => ['address' => $address]])
                ->values()
                ->all();

            $quote = $quoted
                ? '<div style="margin:0 0 12px;padding:6px 12px;border-left:3px solid #d1d5db;color:#6b7280;font-size:13px;">'
                    . '<strong>' . $e($quoted['name']) . '</strong><br>' . $e($quoted['text']) . '</div>'
                : '';

            $body = '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;color:#111827;">'
                . '<p style="margin:0 0 12px;color:#6b7280;font-size:12px;">Message from ' . $e($senderName)
                . ' about accommodation request ' . $e($request->number()) . ': ' . $e($request->description) . '</p>'
                . $quote
                . '<div>' . $html . '</div>'
                . '<p style="margin-top:24px;color:#6b7280;font-size:12px;">Sent from EcoSystem. Reference: ' . self::reference($request) . '</p>'
                . '</div>';

            $message = [
                'subject'      => 'Re: ' . self::subject($request),
                'body'         => ['contentType' => 'HTML', 'content' => $body],
                'toRecipients' => $people($to),
            ];
            if ($cc) {
                $message['ccRecipients'] = $people($cc);
            }
            if ($bcc) {
                $message['bccRecipients'] = $people($bcc);
            }

            $thread = null;
            $error  = self::post($request, $message, $thread, 'chat');
            $thread = $thread ? $thread + ['html' => $body] : null;

            return $error === null ? ['ok' => true, 'error' => null, 'thread' => $thread] : ['ok' => false, 'error' => $error, 'thread' => null];
        } catch (Throwable $e) {
            Log::error('AccommodationMailer: gagal kirim pesan', [
                'accommodation_request_id' => $request->id,
                'error'                    => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 300)];
        }
    }

    /**
     * The decision email, sent as a reply on the same subject (it threads with the original email in most mail
     * clients; the original is not quoted because it holds a personal decision link). It tells the maker and everyone involved that a request was approved, rejected or cancelled.
     * No buttons and no link. Sent to the maker and the people on the rows; the original To and CC addresses
     * are copied and BCC stays BCC.
     *
     * @param  array{label:string,tone:string,by:string,at:string,reason:?string}  $outcome
     * @param  array<int,string>  $to
     * @param  array<int,string>  $cc
     * @param  array<int,string>  $bcc
     * @return array{ok: bool, error: ?string}
     */
    public static function sendOutcome(AccommodationRequest $request, array $outcome, string $signedBy, array $to, array $cc, array $bcc): array
    {
        try {
            $people = fn (array $addresses) => collect($addresses)
                ->map(fn ($address) => ['emailAddress' => ['address' => $address]])
                ->values()
                ->all();

            $message = [
                // Same subject with "Re: " in front, so mail clients keep it in the thread of the original email.
                'subject'      => 'Re: ' . self::subject($request),
                'body'         => ['contentType' => 'HTML', 'content' => self::body($request, null, null, null, false, $signedBy, $outcome)],
                'toRecipients' => $people($to),
            ];
            if ($icons = self::iconAttachments($request)) {
                $message['attachments'] = $icons;
            }
            if ($cc) {
                $message['ccRecipients'] = $people($cc);
            }
            if ($bcc) {
                $message['bccRecipients'] = $people($bcc);
            }

            $thread = null;
            $error  = self::post($request, $message, $thread, 'decision');
            $thread = $thread ? $thread + ['html' => self::body($request, null, null, null, true, $signedBy, $outcome)] : null;

            return $error === null ? ['ok' => true, 'error' => null, 'thread' => $thread] : ['ok' => false, 'error' => $error, 'thread' => null];
        } catch (Throwable $e) {
            Log::error('AccommodationMailer: gagal kirim email keputusan', [
                'accommodation_request_id' => $request->id,
                'error'                    => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 300)];
        }
    }

    /** One Graph sendMail call. Returns null on success or the reason it was refused. */
    /**
     * One call to Graph. A rejected token (401) drops the cached token and tries once more with a new one; a throttled
     * or busy Graph (429 or 503) is tried once more after the wait it asks for (at most 3 seconds).
     */
    private static function graphPost(string $url, array $payload): \Illuminate\Http\Client\Response
    {
        $send     = fn () => Http::withToken(PasswordSetupController::getGraphToken())->timeout(30)->post($url, $payload);
        $response = $send();

        if ($response->status() === 401) {
            Cache::forget('password_setup.ms_graph_token');
            $response = $send();
        } elseif (in_array($response->status(), [429, 503], true)) {
            sleep(min(3, max(1, (int) $response->header('Retry-After'))));
            $response = $send();
        }

        return $response;
    }

    /**
     * Sends one email. $inThread is filled once the email was accepted: ['message_id' => its Message-ID,
     * 'conversation_id' => the conversation it belongs to, 'in_thread' => whether it joined the ticket's email
     * conversation]. A standalone email has no ids (Graph sendMail returns none). Null while it failed.
     * Returns null on success or the reason it was refused.
     */
    private static function post(AccommodationRequest $request, array $message, ?array &$inThread = null, string $kind = 'request'): ?string
    {
        $inThread = null;
        // The customer portal reads the same mailbox and copies the emails of a ticket's conversation into the chat the
        // customer sees. It drops whatever is marked as quoted text, so the whole email is marked as such: nothing is
        // left for it to copy, above all not a personal Approve and Reject link. Mail programs show the email as usual.
        $message['body']['content'] = '<div class="' . self::NOT_FOR_COPYING . '">' . $message['body']['content'] . '</div>';

        $thread = self::ticketThread($request);
        if ($thread !== null) {
            $error = self::postInThread($request, $message, $thread, $inThread);
            self::rememberMessageId($request, $inThread['message_id'] ?? null, $kind);

            return $error;
        }

        $sender   = config('services.microsoft_graph.sender_email');
        $response = self::graphPost(
            rtrim(config('services.microsoft_graph.base_url', 'https://graph.microsoft.com/v1.0'), '/') . "/users/{$sender}/sendMail",
            ['message' => $message, 'saveToSentItems' => true]
        );

        // Graph answers 202 when it accepted the email for sending.
        if ($response->successful()) {
            $inThread = ['message_id' => null, 'conversation_id' => null, 'in_thread' => false];

            return null;
        }

        $reason = Str::limit(
            trim((string) $response->json('error.code') . ': ' . (string) $response->json('error.message'), ': '),
            300
        );
        Log::error('AccommodationMailer: Graph menolak email', [
            'accommodation_request_id' => $request->id,
            'status'                   => $response->status(),
            'graph_error'              => $reason,
        ]);

        return $reason !== '' ? $reason : 'Graph returned HTTP ' . $response->status();
    }

    /** Keeps the Message-ID of an email sent, so a reply or a bounce report is matched to the request. Never stops a send. */
    private static function rememberMessageId(AccommodationRequest $request, ?string $messageId, string $kind): void
    {
        if (!$messageId) {
            return;
        }
        try {
            DB::table('accommodation_mail_ids')->insert([
                'accommodation_request_id' => $request->id,
                'message_id'               => Str::limit($messageId, 255, ''),
                'kind'                     => $kind,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('AccommodationMailer: Message-ID tidak tersimpan', ['accommodation_request_id' => $request->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * A Support request belongs to a ticket. When that ticket already has an email conversation, every email of
     * the request joins it instead of starting a new one. Same two keys the ticket's own replies use: the
     * Message-ID of the last email on the ticket and the Exchange conversation id. Null when the request is
     * a Project one, or the ticket has no email conversation (created in the app): it is then sent on its own.
     *
     * @return array{in_reply_to: ?string, thread_id: ?string}|null
     */
    private static function ticketThread(AccommodationRequest $request): ?array
    {
        if ($request->type !== 'support' || !$request->ticket) {
            return null;
        }

        $lastEmail = TicketMessage::where('ticket_id', $request->ticket->ticket_id)
            ->where('channel', 'email')
            ->whereNotNull('email_message_id')
            ->orderBy('created_at', 'desc')
            ->first();
        $inReplyTo = $lastEmail?->email_message_id;
        $threadId  = $request->ticket->email_thread_id ?: null;

        return ($inReplyTo || $threadId) ? ['in_reply_to' => $inReplyTo, 'thread_id' => $threadId] : null;
    }

    /**
     * Sends the same message as a reply inside the ticket's email conversation. The reply keeps the ticket's own
     * subject (changing it would split the conversation in Outlook) and its body is only ours: the earlier
     * emails of the ticket are not quoted, so the people on this request never read the customer's messages.
     *
     * @param  array{in_reply_to: ?string, thread_id: ?string}  $thread
     */
    private static function postInThread(AccommodationRequest $request, array $message, array $thread, ?array &$inThread = null): ?string
    {
        $addresses = fn (?array $people) => collect($people ?? [])
            ->map(fn ($person) => $person['emailAddress']['address'] ?? null)
            ->filter()
            ->values()
            ->all();

        try {
            $to  = $addresses($message['toRecipients'] ?? []);
            $raw = collect($message['attachments'] ?? [])
                ->map(fn ($file) => [
                    'name'  => $file['name'],
                    'mime'  => $file['contentType'] ?? 'application/octet-stream',
                    'bytes' => base64_decode((string) ($file['contentBytes'] ?? '')),
                    'cid'   => !empty($file['isInline']) ? ($file['contentId'] ?? null) : null,
                ])
                ->all();

            $sent = app(EmailController::class)->sendTicketReply(
                (string) array_shift($to),
                $message['subject'],
                $message['body']['content'],
                $thread['in_reply_to'],
                [],
                $addresses($message['ccRecipients'] ?? []),
                true,
                $thread['thread_id'],
                false,
                $raw,
                $to,
                $addresses($message['bccRecipients'] ?? []),
                true
            );

            $inThread = [
                'message_id'      => $sent['internet_message_id'] ?? null,
                'conversation_id' => $sent['conversation_id'] ?? null,
                'in_thread'       => true,
            ];

            return null;
        } catch (Throwable $e) {
            $reason = $e instanceof EmailSendException ? $e->getMessage() : Str::limit($e->getMessage(), 300);
            Log::error('AccommodationMailer: gagal kirim email dalam thread ticket', [
                'accommodation_request_id' => $request->id,
                'ticket_id'                => $request->ticket_id ?? null,
                'error'                    => $e->getMessage(),
            ]);

            return $reason !== '' ? $reason : 'The email could not be sent in the ticket conversation.';
        }
    }

    /** What the icon of a kind looks like on screen: the same coloured square and glyph as the Accommodation list. */
    private const ICON_KINDS = ['plane', 'train', 'hotel'];

    /**
     * Where an itinerary icon comes from. In the app (preview) it is the picture served by the site itself (a plain
     * address, so the ticket chat does not turn it into a stored file); in a sent email it is an inline attachment the
     * email points to by its content id, because mail apps do not load pictures from the web by themselves and do
     * not run fonts.
     */
    private static function iconSource(string $kind, bool $inApp): string
    {
        return $inApp ? '/images/accommodation/' . $kind . '.png' : 'cid:acc-' . $kind;
    }

    /**
     * The icons an email of this request needs, as inline Graph attachments (only the kinds it uses).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function iconAttachments(AccommodationRequest $request): array
    {
        $request->loadMissing('items');
        $files = [];
        foreach ($request->items->pluck('accommodation_type')->unique() as $kind) {
            $path = public_path("images/accommodation/{$kind}.png");
            if (in_array($kind, self::ICON_KINDS, true) && is_file($path)) {
                $files[] = [
                    '@odata.type'  => '#microsoft.graph.fileAttachment',
                    'name'         => "{$kind}.png",
                    'contentType'  => 'image/png',
                    'contentBytes' => base64_encode((string) file_get_contents($path)),
                    'contentId'    => 'acc-' . $kind,
                    'isInline'     => true,
                ];
            }
        }

        return $files;
    }

    /**
     * The reference every accommodation email carries in its text. When someone replies, the quoted email still
     * holds it, and that is how the reply is matched to its request. A visible text survives every mail client.
     */
    public static function reference(AccommodationRequest $request): string
    {
        return $request->number();
    }

    /**
     * A Support request is named after its ticket: "Accommodation Ticket - {ticket number} - {ticket description} - RA-number".
     * (An email sent inside the ticket's own conversation keeps the ticket's subject instead.) A Project request
     * keeps "[Accommodation Request] RA-number description".
     */
    public static function subject(AccommodationRequest $request): string
    {
        $ticket = $request->type === 'support' ? $request->ticket : null;
        if ($ticket) {
            $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) ($ticket->description ?: $ticket->subject)))));

            // The request number closes the subject: a reply or a bounce report that quotes nothing still names the request.
            return trim(sprintf('Accommodation Ticket - %s - %s', $ticket->ticket_number ?? $ticket->ticket_id, Str::limit($text, 120)), ' -') . ' - ' . $request->number();
        }

        return sprintf('[Accommodation Request] %s %s', $request->number(), trim((string) preg_replace('/\s+/u', ' ', (string) $request->description)));
    }

    /**
     * @param  string|null  $recipient  the To address this copy is for (shown next to the buttons)
     * @param  array<int,string>|null  $repliers  set for the CC/BCC copy: who was asked to reply
     * @param  bool  $preview  the copy shown inside the app: same content, but no decision box and no link
     * @param  string|null  $signedBy  who sends it, for the closing line (the maker when not given)
     * @param  array{label:string,tone:string,by:string,at:string,reason:?string,note?:?string}|null  $outcome  set for the decision email: shows the result instead of asking for one
     */
    public static function body(AccommodationRequest $request, ?string $decisionUrl = null, ?string $recipient = null, ?array $repliers = null, bool $preview = false, ?string $signedBy = null, ?array $outcome = null, ?string $reminder = null): string
    {
        $request->loadMissing(['items.employee.basicData', 'requester.basicData', 'decider.basicData', 'ticket', 'project', 'attachments']);

        $e  = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        // Line breaks as <br>, not CSS pre-line: mail systems reflow the HTML source, and pre-line would
        // then turn those source breaks into blank lines above the text.
        $br = fn ($value) => nl2br($e(trim(str_replace("\r\n", "\n", (string) $value))), false);
        $by = $request->requester?->basicData?->full_name ?? ('EMP#' . $request->requester_id);

        $font   = "font-family:'Segoe UI',Helvetica,Arial,sans-serif;";
        $muted  = 'color:#6b7280;';
        $rows   = [
            'Request number' => $request->number(),
            'Request date'   => $request->created_at?->format('d M Y') ?? '',
            'Type'           => $request->type === 'support' ? 'Support' : 'Project',
            ($request->type === 'support' ? 'Ticket' : 'Project') => $request->requestFor(),
            'Description'    => $request->description,
        ];

        $summary = '';
        foreach ($rows as $label => $value) {
            $summary .= '<tr><td style="padding:8px 16px 8px 0;width:130px;vertical-align:top;font-size:13px;' . $muted . '">' . $e($label) . '</td>'
                . '<td style="padding:8px 0;vertical-align:top;font-size:14px;font-weight:600;color:#111827;">' . $e($value) . '</td></tr>';
        }

        $heading = fn (string $text) => '<p style="margin:28px 0 10px;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#7f1d1d;">' . $e($text) . '</p>';

        // One card per person, with one short line per trip or hotel stay (not a card per row and not a seven column
        // table): a long list of travellers stays short, and it reads the same on a desktop and on a phone. The kind
        // is a coloured pill with an icon (plane blue, train amber, hotel purple), as in the Accommodation list.
        $kinds = [
            'plane' => ['fg' => '#0369a1'],
            'train' => ['fg' => '#b45309'],
            'hotel' => ['fg' => '#6d28d9'],
        ];
        $when = function ($item): string {
            $start  = $item->start_date;
            $finish = $item->finish_date;
            if ($start->isSameDay($finish)) {
                return $start->format('d M Y');
            }

            return $start->format($start->year === $finish->year ? 'd M' : 'd M Y') . ' to ' . $finish->format('d M Y');
        };
        $items = $heading('Employees and travel');
        foreach ($request->items->groupBy('employee_id') as $employeeId => $trips) {
            $name   = $trips->first()->employee?->basicData?->full_name ?? ('EMP#' . $employeeId);
            $items .= '<table width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 10px;border:1px solid #e5e7eb;border-radius:8px;border-collapse:separate;">'
                . '<tr><td colspan="2" style="padding:10px 14px 6px;font-size:14px;font-weight:700;color:#111827;">' . $e($name) . '</td></tr>';
            foreach ($trips as $item) {
                $kind    = $kinds[$item->accommodation_type] ?? ['fg' => '#374151'];
                $icon    = isset($kinds[$item->accommodation_type])
                    ? '<img src="' . self::iconSource($item->accommodation_type, $preview) . '" width="26" height="26" alt="" style="display:inline-block;width:26px;height:26px;border:0;vertical-align:middle;margin-right:6px;">'
                    : '';
                $where   = $item->accommodation_type === 'hotel'
                    ? $e($item->destination)
                    : ($item->leave_from ? $e($item->leave_from) . ' &rarr; ' : '') . $e($item->destination);
                $nights  = $item->accommodation_type === 'hotel' && $item->nights() > 0
                    ? ' &middot; ' . $item->nights() . ' night' . ($item->nights() === 1 ? '' : 's')
                    : '';
                $note    = trim((string) $item->notes) !== ''
                    ? '<div style="margin-top:2px;font-size:12px;' . $muted . '">' . $br($item->notes) . '</div>'
                    : '';
                $items .= '<tr>'
                    . '<td style="padding:6px 8px 6px 14px;width:104px;vertical-align:top;border-top:1px solid #f3f4f6;white-space:nowrap;">'
                    . $icon . '<span style="color:' . $kind['fg'] . ';font-size:12px;font-weight:600;vertical-align:middle;">' . $e($item->typeLabel()) . '</span></td>'
                    . '<td style="padding:7px 14px 7px 0;vertical-align:top;border-top:1px solid #f3f4f6;word-break:break-word;">'
                    . '<div style="font-size:13px;font-weight:600;color:#111827;">' . $where . '</div>'
                    . '<div style="margin-top:1px;font-size:12px;' . $muted . '">' . $e($when($item)) . $nights . '</div>'
                    . $note . '</td></tr>';
            }
            $items .= '<tr><td colspan="2" style="padding:0;height:4px;line-height:4px;font-size:0;">&nbsp;</td></tr></table>';
        }

        $notes = trim((string) $request->notes) !== ''
            ? $heading('Notes') . '<p style="margin:0;font-size:14px;line-height:1.6;color:#111827;">' . $br($request->notes) . '</p>'
            : '';

        $count          = $outcome ? 0 : $request->attachments->count();
        $attachmentNote = $count > 0
            ? '<p style="margin:20px 0 0;font-size:13px;' . $muted . '">'
                . ($count === 1 ? '1 file is attached to this email.' : $count . ' files are attached to this email.') . '</p>'
            : '';

        // Approve and Reject open a page that asks for confirmation: opening the link changes nothing,
        // so mail scanners that fetch links cannot decide by accident.
        $reply = '';
        if ($decisionUrl) {
            $btn   = 'display:inline-block;padding:11px 26px;border-radius:6px;font-weight:600;text-decoration:none;font-size:14px;';
            $until = $request->decision_expires_at?->format('d M Y');
            $reply = '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:28px;border:1px solid #e5e7eb;border-radius:8px;background:#f9fafb;"><tr><td style="padding:20px 22px;">'
                . '<p style="margin:0 0 4px;font-size:15px;font-weight:700;color:#111827;">Your decision is needed</p>'
                . '<p style="margin:0 0 16px;font-size:13px;' . $muted . '">Choose one option. You will be asked to confirm on the next page, and no login is required.</p>'
                . '<a href="' . $e($decisionUrl . '?choice=approve') . '" style="' . $btn . 'background:#15803d;color:#ffffff;">Approve</a>'
                . '&nbsp;&nbsp;'
                . '<a href="' . $e($decisionUrl . '?choice=reject') . '" style="' . $btn . 'background:#ffffff;color:#b91c1c;border:1px solid #b91c1c;">Reject</a>'
                . '<p style="margin:16px 0 0;font-size:12px;line-height:1.6;' . $muted . '">This link is only for ' . $e($recipient ?? 'you') . ', so please do not forward it. The first reply is final'
                . ($until ? ' and the link works until ' . $e($until) : '') . '. If the buttons do not open, copy this address into your browser: '
                . '<span style="word-break:break-all;">' . $e($decisionUrl) . '</span></p>'
                . '</td></tr></table>';
        } elseif ($repliers) {
            $reply = '<table width="100%" cellpadding="0" cellspacing="0" style="margin-top:28px;border:1px solid #e5e7eb;border-radius:8px;background:#f9fafb;"><tr><td style="padding:16px 22px;font-size:13px;line-height:1.6;' . $muted . '">'
                . 'This is a copy for your information. '
                . $e(implode(', ', $repliers)) . ' will reply to this request.'
                . '</td></tr></table>';
        }

        $result = '';
        if ($outcome) {
            $ok     = $outcome['tone'] === 'ok';
            $result = '<table width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;border:1px solid ' . ($ok ? '#bbf7d0' : '#fecaca') . ';border-radius:8px;background:' . ($ok ? '#f0fdf4' : '#fef2f2') . ';"><tr><td style="padding:16px 20px;">'
                . '<p style="margin:0;font-size:16px;font-weight:700;color:' . ($ok ? '#166534' : '#991b1b') . ';">' . $e($outcome['label']) . '</p>'
                . '<p style="margin:4px 0 0;font-size:13px;color:#374151;">By ' . $e($outcome['by']) . ', ' . $e($outcome['at']) . '</p>'
                . (!empty($outcome['reason']) ? '<p style="margin:10px 0 0;font-size:14px;line-height:1.6;color:#111827;"><strong>Reason:</strong> ' . $br($outcome['reason']) . '</p>' : '')
                . (!empty($outcome['note']) ? '<p style="margin:10px 0 0;font-size:14px;line-height:1.6;color:#111827;"><strong>Note:</strong> ' . $br($outcome['note']) . '</p>' : '')
                . '</td></tr></table>';
        }

        $intro = $outcome
            ? 'The accommodation request below was ' . $e(strtolower($outcome['label'])) . '. The details are kept here for your records.'
            : (($decisionUrl || $preview)
            ? '<strong>' . $e($by) . '</strong> has submitted an accommodation request that needs your decision. The details are below.'
            : '<strong>' . $e($by) . '</strong> has submitted the accommodation request below.');

        return '<div style="' . ($preview ? 'background:#ffffff;' : 'background:#f3f4f6;padding:24px 12px;') . $font . '">'
            . '<table align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:680px;margin:0 auto;background:#ffffff;' . ($preview ? '' : 'border:1px solid #e5e7eb;border-radius:10px;') . 'border-collapse:separate;overflow:hidden;">'
            . '<tr><td style="background:#7f1d1d;padding:20px 28px;">'
            . '<p style="margin:0;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#fecaca;">Accommodation Request</p>'
            . '<p style="margin:4px 0 0;font-size:20px;font-weight:700;color:#ffffff;">' . $e($request->number()) . '</p>'
            . '</td></tr>'
            . '<tr><td style="padding:28px;color:#111827;">'
            . '<p style="margin:0 0 6px;font-size:15px;">Hello,</p>'
            . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;">' . $intro . '</p>'
            . ($reminder !== null
                ? '<p style="margin:0 0 20px;padding:12px 16px;border:1px solid #fde68a;border-radius:8px;background:#fffbeb;font-size:13px;line-height:1.6;color:#92400e;">' . $e($reminder) . '</p>'
                : '')
            . $result
            . '<table width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e5e7eb;">' . $summary . '</table>'
            . $items
            . $notes
            . $attachmentNote
            . $reply
            . '<p style="margin:32px 0 0;font-size:14px;line-height:1.6;">Regards,<br><strong>' . $e($signedBy ?: $by) . '</strong></p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f9fafb;border-top:1px solid #e5e7eb;font-size:12px;' . $muted . '">'
            . 'This is an automated message from EcoSystem. Requested by ' . $e($by) . '. Reference: ' . self::reference($request) . '.'
            . '</td></tr>'
            . '</table></div>';
    }
}
