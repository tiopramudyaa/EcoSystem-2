<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One CONFIGURED step of the Leave & Permit approval workflow (Leave & Permit Settings). Applications copy it when submitted. */
class LeavePermitApprovalStep extends Model
{
    protected $table = 'leave_permit_approval_steps';

    protected $fillable = ['module', 'order_seq', 'name', 'approver_type', 'approver_role_id', 'approver_employee_ids', 'is_active'];

    protected $casts = ['order_seq' => 'integer', 'approver_role_id' => 'integer', 'approver_employee_ids' => 'array', 'is_active' => 'boolean'];

    public const MODULE = 'leave_permit';

    public const TYPE_ROLE = 'role';
    public const TYPE_EMPLOYEE = 'employee';
    /** The requester's direct supervisor (Master Employee, Direct Supervision); the position is the fallback. */
    public const TYPE_DIRECT_MANAGER = 'direct_manager';

    public function role()
    {
        return $this->belongsTo(EmployeeRole::class, 'approver_role_id', 'id');
    }

    public function scopeForLeavePermit($query)
    {
        return $query->where('module', self::MODULE);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
