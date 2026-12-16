<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappOutbox extends Model
{
    public const EVENT_VALIDATION  = 'staging_validation';
    public const EVENT_EMAIL_REPLY = 'customer_email_reply';
    /** Peringatan ke grup admin; teksnya sudah jadi di kolom `message`. */
    public const EVENT_ADMIN_ALERT = 'admin_alert';

    public const PENDING = 'pending';
    public const SENDING = 'sending';
    public const SENT    = 'sent';
    public const FAILED  = 'failed';
    public const SKIPPED = 'skipped';

    protected $table = 'whatsapp_outbox';

    protected $fillable = [
        'event_type', 'source_id', 'status', 'attempts', 'next_attempt_at',
        'target', 'group_name', 'message','provider_message_id', 'last_error', 'sent_at',
    ];

    protected $casts = [
        'next_attempt_at' => 'datetime',
        'sent_at'         => 'datetime',
    ];
}
