<?php

namespace App\Services;

use App\Http\Controllers\PasswordSetupController;
use App\Models\AccommodationRequest;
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
     * Each address in To gets its own email with its own Approve and Reject link, so the system knows who
     * replied. CC and BCC get one copy without the buttons (a link in a copy could be used by the wrong
     * person). With no links the request goes out as one plain email to everybody.
     *
     * @param  array<string,string>  $links  To address => that person's reply page
     * @return array{ok: bool, error: ?string}
     */
    public static function send(AccommodationRequest $request, array $links = [], ?string $signedBy = null): array
    {
        $request->loadMissing(['items.employee.basicData', 'requester.basicData', 'decider.basicData', 'ticket', 'project', 'attachments']);

        try {
            $attachments = [];
            foreach ($request->attachments as $file) {
                if (!Storage::disk('local')->exists($file->path)) {
                    return ['ok' => false, 'error' => "Attachment \"{$file->original_name}\" is missing on the server."];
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

            $mails = [];
            if ($links) {
                foreach ($to as $address) {
                    $mails[$address] = [
                        'body'         => self::body($request, $links[$address] ?? null, $address, null, false, $signedBy),
                        'toRecipients' => $people([$address]),
                    ];
                }
                if ($cc || $bcc) {
                    $copy = ['body' => self::body($request, null, null, $to, false, $signedBy), 'toRecipients' => $people($cc ?: $bcc)];
                    if ($cc && $bcc) {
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
            $reason = '';
            foreach ($mails as $label => $mail) {
                $message = [
                    'subject'      => self::subject($request),
                    'body'         => ['contentType' => 'HTML', 'content' => $mail['body']],
                    'toRecipients' => $mail['toRecipients'],
                ] + array_intersect_key($mail, array_flip(['ccRecipients', 'bccRecipients']));
                if ($attachments) {
                    $message['attachments'] = $attachments;
                }

                $error = self::post($request, $message);
                if ($error !== null) {
                    $failed[] = $label === 'copy' ? 'the CC and BCC copy' : ($label === 'all' ? 'everybody' : $label);
                    $reason   = $reason ?: $error;
                }
            }

            if ($failed) {
                return ['ok' => false, 'error' => Str::limit('Not sent to ' . implode(', ', $failed) . '. ' . $reason, 300)];
            }

            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            Log::error('AccommodationMailer: gagal kirim email', [
                'accommodation_request_id' => $request->id,
                'error'                    => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 300)];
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
                . ' about accommodation request #' . $e($request->request_number) . ': ' . $e($request->description) . '</p>'
                . $quote
                . '<div>' . $html . '</div>'
                . '<p style="margin-top:24px;color:#6b7280;font-size:12px;">Sent from EcoSystem.</p>'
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

            $error = self::post($request, $message);

            return $error === null ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => $error];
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
            if ($cc) {
                $message['ccRecipients'] = $people($cc);
            }
            if ($bcc) {
                $message['bccRecipients'] = $people($bcc);
            }

            $error = self::post($request, $message);

            return $error === null ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => $error];
        } catch (Throwable $e) {
            Log::error('AccommodationMailer: gagal kirim email keputusan', [
                'accommodation_request_id' => $request->id,
                'error'                    => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 300)];
        }
    }

    /** One Graph sendMail call. Returns null on success or the reason it was refused. */
    private static function post(AccommodationRequest $request, array $message): ?string
    {
        $sender   = config('services.microsoft_graph.sender_email');
        $response = Http::withToken(PasswordSetupController::getGraphToken())
            ->timeout(30)
            ->post(
                rtrim(config('services.microsoft_graph.base_url', 'https://graph.microsoft.com/v1.0'), '/') . "/users/{$sender}/sendMail",
                ['message' => $message, 'saveToSentItems' => true]
            );

        // Graph answers 202 when it accepted the email for sending.
        if ($response->successful()) {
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

    public static function subject(AccommodationRequest $request): string
    {
        return sprintf('[Accommodation Request] #%s %s', $request->request_number, $request->description);
    }

    /**
     * @param  string|null  $recipient  the To address this copy is for (shown next to the buttons)
     * @param  array<int,string>|null  $repliers  set for the CC/BCC copy: who was asked to reply
     * @param  bool  $preview  the copy shown inside the app: same content, but no decision box and no link
     * @param  string|null  $signedBy  who sends it, for the closing line (the maker when not given)
     * @param  array{label:string,tone:string,by:string,at:string,reason:?string}|null  $outcome  set for the decision email: shows the result instead of asking for one
     */
    public static function body(AccommodationRequest $request, ?string $decisionUrl = null, ?string $recipient = null, ?array $repliers = null, bool $preview = false, ?string $signedBy = null, ?array $outcome = null): string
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
            'Request number' => (string) $request->request_number,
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

        $cell = 'padding:9px 10px;border-bottom:1px solid #e5e7eb;vertical-align:top;font-size:13px;color:#111827;';
        $head = '';
        foreach (['Employee', 'Type', 'Leave from', 'Destination', 'Start date', 'Finish date', 'Notes'] as $label) {
            $head .= '<th align="left" style="white-space:nowrap;padding:9px 10px;background:#f9fafb;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;' . $muted . '">' . $e($label) . '</th>';
        }
        $lines = '';
        foreach ($request->items as $item) {
            $name   = $item->employee?->basicData?->full_name ?? ('EMP#' . $item->employee_id);
            $lines .= '<tr>'
                . '<td style="' . $cell . 'font-weight:600;">' . $e($name) . '</td>'
                . '<td style="' . $cell . 'white-space:nowrap;">' . $e($item->typeLabel()) . '</td>'
                . '<td style="' . $cell . '">' . $e($item->leave_from ?: '-') . '</td>'
                . '<td style="' . $cell . '">' . $e($item->destination) . '</td>'
                . '<td style="' . $cell . 'white-space:nowrap;">' . $e($item->start_date->format('d M Y')) . '</td>'
                . '<td style="' . $cell . 'white-space:nowrap;">' . $e($item->finish_date->format('d M Y')) . '</td>'
                . '<td style="' . $cell . '">' . $br($item->notes ?: '-') . '</td>'
                . '</tr>';
        }
        $items = $heading('Employees and travel')
            . '<table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;"><tr>' . $head . '</tr>' . $lines . '</table>';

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
            . '<p style="margin:4px 0 0;font-size:20px;font-weight:700;color:#ffffff;">#' . $e($request->request_number) . '</p>'
            . '</td></tr>'
            . '<tr><td style="padding:28px;color:#111827;">'
            . '<p style="margin:0 0 6px;font-size:15px;">Hello,</p>'
            . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;">' . $intro . '</p>'
            . $result
            . '<table width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #e5e7eb;">' . $summary . '</table>'
            . $items
            . $notes
            . $attachmentNote
            . $reply
            . '<p style="margin:32px 0 0;font-size:14px;line-height:1.6;">Regards,<br><strong>' . $e($signedBy ?: $by) . '</strong></p>'
            . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f9fafb;border-top:1px solid #e5e7eb;font-size:12px;' . $muted . '">'
            . 'This is an automated message from EcoSystem. Requested by ' . $e($by) . '.'
            . '</td></tr>'
            . '</table></div>';
    }
}
