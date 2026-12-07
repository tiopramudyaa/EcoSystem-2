<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Permintaan akomodasi: header (tujuan email, catatan, lampiran) dan daftar baris per karyawan.
 * Aturan ada di App\Services\AccommodationService.
 */
class AccommodationRequest extends Model
{
    use SoftDeletes, Auditable;

    protected static ?string $auditModule = 'Management';

    protected $fillable = [
        'request_number',
        'requester_id',
        'type',
        'ticket_id',
        'delivery_project_id',
        'description',
        'notes',
        'to_email',
        'cc_emails',
        'bcc_emails',
        'status',
        'rejection_reason',
        'decided_by',
        'decided_at',
        'email_status',
        'email_error',
        'email_sent_at',
        'email_attempts',
    ];

    protected $casts = [
        'request_number'      => 'integer',
        'requester_id'        => 'integer',
        'ticket_id'           => 'integer',
        'delivery_project_id' => 'integer',
        'cc_emails'           => 'array',
        'bcc_emails'          => 'array',
        'decided_at'          => 'datetime',
        'email_sent_at'       => 'datetime',
        'email_attempts'      => 'integer',
    ];

    public function requester()
    {
        return $this->belongsTo(Employee::class, 'requester_id', 'employee_id');
    }

    public function items()
    {
        return $this->hasMany(AccommodationItem::class, 'accommodation_request_id')->orderBy('id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class, 'ticket_id', 'ticket_id');
    }

    public function project()
    {
        return $this->belongsTo(DeliveryProject::class, 'delivery_project_id');
    }

    public function decider()
    {
        return $this->belongsTo(Employee::class, 'decided_by', 'employee_id');
    }

    public function attachments()
    {
        return $this->hasMany(AccommodationAttachment::class, 'accommodation_request_id');
    }

    public function messages()
    {
        return $this->hasMany(AccommodationMessage::class, 'accommodation_request_id');
    }

    /** Isi kolom "Request For": nomor ticket (support) atau nama project (project). */
    public function requestFor(): string
    {
        if ($this->type === 'support') {
            return $this->ticket?->ticket_number ? '#' . $this->ticket->ticket_number : ('#' . $this->ticket_id);
        }

        return $this->project?->name ?? ('#' . $this->delivery_project_id);
    }
}
