<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One step of ONE application, copied from LeavePermitApprovalStep when the application was submitted. */
class LeavePermitApplicationApproval extends Model
{
    protected $table = 'leave_permit_application_approvals';

    protected $fillable = [
        'application_id', 'order_seq', 'step_name', 'approver_type', 'approver_role_id', 'approver_employee_ids',
        'status', 'acted_by', 'acted_at', 'notes',
    ];

    protected $casts = ['order_seq' => 'integer', 'approver_role_id' => 'integer', 'approver_employee_ids' => 'array', 'acted_at' => 'datetime'];

    public const STATUS_WAITING = 'waiting';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SKIPPED = 'skipped';

    public function application()
    {
        return $this->belongsTo(LeavePermitApplication::class, 'application_id');
    }

    /** The shape ApprovalEngine expects from a step snapshot. */
    public function request()
    {
        return $this->application();
    }

    public function actor()
    {
        return $this->belongsTo(Employee::class, 'acted_by', 'employee_id');
    }

    public function isWaiting(): bool
    {
        return $this->status === self::STATUS_WAITING;
    }

    /** Whether the person is named by this step (position or name). Supervisors are already resolved to names at submission. */
    public function allows(int $employeeId, array $roleIds): bool
    {
        return match ($this->approver_type) {
            'role'     => $this->approver_role_id !== null && in_array((int) $this->approver_role_id, $roleIds, true),
            'employee' => in_array($employeeId, array_map('intval', $this->approver_employee_ids ?? []), true),
            default    => false,
        };
    }
}
