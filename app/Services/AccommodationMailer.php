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
    /** @return array{ok: bool, error: ?string} */
    public static function send(AccommodationRequest $request): array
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

            $message = [
                'subject'      => self::subject($request),
                'body'         => ['contentType' => 'HTML', 'content' => self::body($request)],
                'toRecipients' => [['emailAddress' => ['address' => $request->to_email]]],
            ];

            $cc = collect($request->cc_emails ?? [])
                ->map(fn ($address) => ['emailAddress' => ['address' => $address]])
                ->values()
                ->all();
            if ($cc) {
                $message['ccRecipients'] = $cc;
            }
            $bcc = collect($request->bcc_emails ?? [])
                ->map(fn ($address) => ['emailAddress' => ['address' => $address]])
                ->values()
                ->all();
            if ($bcc) {
                $message['bccRecipients'] = $bcc;
            }
            if ($attachments) {
                $message['attachments'] = $attachments;
            }

            $sender   = config('services.microsoft_graph.sender_email');
            $response = Http::withToken(PasswordSetupController::getGraphToken())
                ->timeout(30)
                ->post(
                    rtrim(config('services.microsoft_graph.base_url', 'https://graph.microsoft.com/v1.0'), '/') . "/users/{$sender}/sendMail",
                    ['message' => $message, 'saveToSentItems' => true]
                );

            // Graph membalas 202 bila email diterima untuk dikirim.
            if (!$response->successful()) {
                $reason = Str::limit(
                    trim((string) $response->json('error.code') . ': ' . (string) $response->json('error.message'), ': '),
                    300
                );
                Log::error('AccommodationMailer: Graph menolak email', [
                    'accommodation_request_id' => $request->id,
                    'status'                   => $response->status(),
                    'graph_error'              => $reason,
                ]);

                return ['ok' => false, 'error' => $reason !== '' ? $reason : 'Graph returned HTTP ' . $response->status()];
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

    public static function subject(AccommodationRequest $request): string
    {
        return sprintf('[Accommodation Request] #%s %s', $request->request_number, $request->description);
    }

    public static function body(AccommodationRequest $request): string
    {
        $request->loadMissing(['items.employee.basicData', 'requester.basicData', 'decider.basicData', 'ticket', 'project', 'attachments']);

        $e        = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $by       = $request->requester?->basicData?->full_name ?? ('EMP#' . $request->requester_id);
        $approver = $request->decider?->basicData?->full_name;

        $rows = [
            'Request number' => (string) $request->request_number,
            'Request date'   => $request->created_at?->format('d M Y') ?? '',
            'Type'           => $request->type === 'support' ? 'Support' : 'Project',
            ($request->type === 'support' ? 'Ticket' : 'Project') => $request->requestFor(),
            'Description'    => $request->description,
        ];

        $table = '';
        foreach ($rows as $label => $value) {
            $table .= '<tr><td style="padding:6px 16px 6px 0;color:#6b7280;">' . $e($label) . '</td>'
                . '<td style="padding:6px 0;font-weight:600;">' . $e($value) . '</td></tr>';
        }

        $cell = 'padding:6px 10px;border:1px solid #e5e7eb;vertical-align:top;';
        $head = '';
        foreach (['Employee', 'Type', 'Leave from', 'Destination', 'Start date', 'Finish date', 'Notes'] as $label) {
            $head .= '<th style="' . $cell . 'background:#f3f4f6;text-align:left;">' . $e($label) . '</th>';
        }
        $lines = '';
        foreach ($request->items as $item) {
            $name   = $item->employee?->basicData?->full_name ?? ('EMP#' . $item->employee_id);
            $lines .= '<tr>'
                . '<td style="' . $cell . '">' . $e($name) . '</td>'
                . '<td style="' . $cell . '">' . $e($item->typeLabel()) . '</td>'
                . '<td style="' . $cell . '">' . $e($item->leave_from ?: '-') . '</td>'
                . '<td style="' . $cell . '">' . $e($item->destination) . '</td>'
                . '<td style="' . $cell . '">' . $e($item->start_date->format('d M Y')) . '</td>'
                . '<td style="' . $cell . '">' . $e($item->finish_date->format('d M Y')) . '</td>'
                . '<td style="' . $cell . 'white-space:pre-line;">' . $e($item->notes ?: '-') . '</td>'
                . '</tr>';
        }
        $items = '<table style="border-collapse:collapse;font-size:13px;margin-top:16px;"><tr>' . $head . '</tr>' . $lines . '</table>';

        $notes = trim((string) $request->notes) !== ''
            ? '<p style="margin:16px 0 4px;color:#6b7280;">Notes</p><p style="margin:0;white-space:pre-line;">' . $e($request->notes) . '</p>'
            : '';

        $attachmentNote = $request->attachments->isNotEmpty()
            ? '<p style="margin-top:16px;">' . $request->attachments->count() . ' attachment(s) are included with this email.</p>'
            : '';

        $footer = 'Requested by ' . $e($by) . ($approver ? ', approved by ' . $e($approver) : '') . '.';

        return '<p>Hello,</p>'
            . '<p>Please arrange the following accommodation:</p>'
            . '<table style="border-collapse:collapse;font-size:14px;">' . $table . '</table>'
            . $items
            . $notes
            . $attachmentNote
            . '<p style="margin-top:24px;color:#6b7280;font-size:13px;">' . $footer . '</p>'
            . '<p>Regards,<br><strong>EcoSystem</strong></p>';
    }
}
