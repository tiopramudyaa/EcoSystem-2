<?php

namespace App\Models;

use App\Services\WebPushService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'employee_id',
        'customer_id',
        'type',
        'ticket_id',
        'message_id',
        'from_employee_id',
        'from_name',
        'preview',
        'link',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function ticket()
    {
        return $this->belongsTo(\App\Models\Ticket::class, 'ticket_id', 'ticket_id');
    }

    protected static function booted(): void
    {
        static::created(function (self $notification) {
            // Customer notifications (Jarvies bell) don't use Web Push
            if (!$notification->employee_id) return;

            // Send Web Push after the HTTP response so it doesn't add latency
            app()->terminating(function () use ($notification) {
                try {
                    $metaParts = [];
                    if ($notification->ticket_id) {
                        $ticket = \App\Models\Ticket::select('ticket_id', 'ticket_number', 'customer_id')
                            ->with('customer:customer_id,customer_code')
                            ->find($notification->ticket_id);
                        if ($ticket?->ticket_number) $metaParts[] = $ticket->ticket_number;
                        if ($ticket?->customer?->customer_code) $metaParts[] = $ticket->customer->customer_code;
                    }
                    $meta  = $metaParts ? implode(' · ', $metaParts) . "\n" : '';
                    $payload = [
                        'title' => self::buildTitle($notification),
                        'body'  => $meta . ($notification->preview ?? ''),
                        'url'   => $notification->link ?? '/',
                        'tag'   => 'ecosystem-' . $notification->type . '-' . $notification->id,
                        'type'  => $notification->type,
                    ];
                    app(WebPushService::class)->sendToEmployee((int) $notification->employee_id, $payload);
                } catch (\Throwable $e) {
                    Log::warning('WebPush dispatch failed', ['error' => $e->getMessage()]);
                }
            });
        });
    }

    /** Ganti em/en dash (termasuk data lama di DB) saat ditampilkan. */
    public static function stripDashes(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = preg_replace('/\s+[—–]\s+/u', ': ', $text);
        return str_replace(['—', '–'], '-', $text);
    }

    public function getPreviewAttribute($value): ?string
    {
        return self::stripDashes($value);
    }

    private static function buildTitle(self $n): string
    {
        $from = $n->from_name ?: 'Someone';
        return match ($n->type) {
            'timesheet_submitted'          => $from . ' submitted a timesheet',
            'mandays_claim_submitted'      => $from . ' submitted a Mandays claim',
            'mandays_claim_approved'       => 'Mandays claim approved',
            'mandays_claim_rejected'       => 'Mandays claim rejected',
            'accommodation_submitted'      => $from . ' requested accommodation',
            'accommodation_approved'       => 'Accommodation request approved',
            'accommodation_message'        => 'New message on accommodation request',
            'accommodation_info'           => 'Accommodation request shared with you',
            'accommodation_rejected'       => 'Accommodation request rejected',
            'accommodation_cancelled'      => 'Accommodation request cancelled',
            'late_exception_submitted'     => 'Late Access Request from ' . $from,
            'late_exception_pending_rpmo'  => 'Late Access Request needs your review',
            'late_exception_reminder'      => 'Reminder: Late Access Request waiting for you',
            'late_exception_head_approved' => 'Late Access approved by Head',
            'late_exception_head_rejected' => 'Late Access rejected by Head',
            'late_exception_approved'      => 'Late Access Request approved',
            'late_exception_rejected'      => 'Late Access Request rejected',
            'customer_mandays_canceled'    => 'Mandays Proposal canceled',
            'customer_mandays_proposed'    => 'Mandays Proposal: needs review',
            'customer_mandays_pending_approval' => 'Mandays Proposal waiting for your approval',
            'customer_mandays_rejected'    => 'Mandays Proposal rejected',
            'resolution_days_proposed'     => 'Resolution Days: needs review',
            'ticket_member_added'          => $from . ' added you to a ticket',
            'ticket_member_removed'        => $from . ' removed a member from ticket',
            'ticket_member_reactivated'    => $from . ' re-added you to a ticket',
            'ticket_internal_note'         => $from . ' added an internal note',
            'ticket_reply'                 => $from . ' replied to a ticket',
            'mention'                      => $from . ' mentioned you',
            'note_reply'                   => $from . ' replied to your message',
            'timesheet_reminder'           => 'Timesheet reminder',
            'security_alert'               => 'Security alert',
            'schedule_alert'               => 'Scheduled task alert',
            'whatsapp_alert'               => 'WhatsApp alert',
            default                        => $from . ' sent you a notification',
        };
    }
}
