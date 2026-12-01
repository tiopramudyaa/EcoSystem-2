<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeavePermitApplication extends Model
{
    protected $table = 'leave_permit_applications';

    protected $fillable = [
        'application_no',
        'employee_id',
        'backup_employee_id',
        'no_backup',
        'leave_permit_type_id',
        'start_date',
        'end_date',
        'total_days',
        'reason',
        'handover_notes',
        'notice_days',
        'notice_tier',
        'notice_justification',
        'attachment_path',
        'status',
        'current_step_order',
        'completed_at',
        'revision_notes',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'total_days' => 'float',
        'reviewed_at' => 'datetime',
        'completed_at' => 'datetime',
        'notice_days' => 'integer',
        'no_backup' => 'boolean',
        'current_step_order' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(Employee::class, 'reviewed_by', 'employee_id');
    }

    public function leavePermitType()
    {
        return $this->belongsTo(LeavePermitType::class, 'leave_permit_type_id');
    }

    public function logs()
    {
        return $this->hasMany(LeavePermitLog::class, 'application_id')->orderBy('created_at', 'desc');
    }

    public function backup()
    {
        return $this->belongsTo(Employee::class, 'backup_employee_id', 'employee_id');
    }

    public function approvals()
    {
        return $this->hasMany(LeavePermitApplicationApproval::class, 'application_id')->orderBy('order_seq');
    }

    /** Still moving through the approval steps. */
    public function isOpen(): bool
    {
        return $this->status === 'pending';
    }

    /** The step waiting for a decision now; null for old applications that have no steps (they keep the HR-only rule). */
    public function currentApproval(): ?LeavePermitApplicationApproval
    {
        if (!$this->isOpen() || $this->current_step_order === null) {
            return null;
        }

        return $this->approvals->firstWhere('order_seq', $this->current_step_order);
    }
}
