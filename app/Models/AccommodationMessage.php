<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris percakapan pada permintaan Accommodation: tulisan orang atau catatan sistem. */
class AccommodationMessage extends Model
{
    protected $table = 'accommodation_messages';

    protected $fillable = ['accommodation_request_id', 'sender_id', 'sender_name', 'sender_email', 'email_message_id', 'reply_to_id', 'kind', 'body', 'body_html', 'edited_at', 'is_deleted', 'recipients', 'ticket_message_id'];

    protected $casts = [
        'accommodation_request_id' => 'integer',
        'sender_id'                => 'integer',
        'reply_to_id'              => 'integer',
        'ticket_message_id'        => 'integer',
        'edited_at'                => 'datetime',
        'is_deleted'               => 'boolean',
        'recipients'               => 'array',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(AccommodationRequest::class, 'accommodation_request_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sender_id', 'employee_id');
    }
}
