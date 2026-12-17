<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Request akses Back Date untuk timesheet Project.
 *
 * Alur: karyawan mengajukan → Head menyetujui (L1) → RPMO menyetujui (L2) → akses aktif
 * sampai expires_at. Akses berlaku hanya untuk karyawan, project, dan tanggal pada request.
 */
class TimesheetBackdateRequest extends Model
{
    use Auditable;

    protected static ?string $auditModule = 'Reporting Period';

    protected $fillable = [
        'employee_id', 'domain', 'delivery_projects_id', 'notes', 'status',
        'head_id', 'head_approved_at', 'head_notes',
        'rpmo_id', 'rpmo_approved_at', 'rpmo_notes',
        'rejected_by', 'rejected_at', 'rejection_notes',
        'expires_at',
    ];

    protected $casts = [
        'employee_id'          => 'integer',
        'delivery_projects_id' => 'integer',
        'head_approved_at'     => 'datetime',
        'rpmo_approved_at'     => 'datetime',
        'rejected_at'          => 'datetime',
        'expires_at'           => 'datetime',
        'fill_reminded_at'     => 'datetime',
    ];

    public function dates()
    {
        return $this->hasMany(TimesheetBackdateRequestDate::class, 'backdate_request_id')->orderBy('date');
    }

    public function project()
    {
        return $this->belongsTo(DeliveryProject::class, 'delivery_projects_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function head()
    {
        return $this->belongsTo(Employee::class, 'head_id', 'employee_id');
    }

    public function rpmo()
    {
        return $this->belongsTo(Employee::class, 'rpmo_id', 'employee_id');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(Employee::class, 'rejected_by', 'employee_id');
    }

    public function isAccessActive(): bool
    {
        return $this->status === 'approved' && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->status === 'approved' && $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function getStatusLabel(): string
    {
        if ($this->isExpired()) return 'Expired';

        return match ($this->status) {
            'pending_head' => 'Waiting for Head Approval',
            'pending_rpmo' => 'Waiting for RPMO Approval',
            'approved'     => 'Active',
            'rejected'     => 'Rejected',
            default        => ucwords(str_replace('_', ' ', $this->status)),
        };
    }

    public function getStatusColor(): string
    {
        if ($this->isExpired()) return 'bg-gray-100 text-gray-500';

        return match ($this->status) {
            'pending_head' => 'bg-yellow-100 text-yellow-700',
            'pending_rpmo' => 'bg-blue-100 text-blue-700',
            'approved'     => 'bg-green-100 text-green-700',
            'rejected'     => 'bg-red-100 text-red-700',
            default        => 'bg-gray-100 text-gray-600',
        };
    }
}
