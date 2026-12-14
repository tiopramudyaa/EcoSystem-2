<?php

namespace App\Services\LeavePermit;

use App\Models\Employee;
use App\Models\LeavePermitApplication;
use App\Models\LeavePermitApplicationApproval as Approval;
use App\Models\LeavePermitApprovalStep;
use App\Models\LeavePermitLog;
use App\Models\LeavePermitSetting;
use App\Models\LeavePermitType;
use App\Models\Notification;
use App\Services\Approval\ApproverResolver;
use App\Support\ApprovalRecipients;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The rules around a Leave & Permit request that go beyond the quota:
 *
 *  1. ADVANCE NOTICE. Counted in calendar days from today to the first day of leave, for the types that ask for notice:
 *       standard  >= standard_notice_days (30)       goes through as is
 *       short     min_notice_days (14) .. standard-1 allowed, but the requester must say why; HR sees the flag
 *       urgent    < min_notice_days                  an exception: allowed only when "Allow urgent exceptions" is on, needs a
 *                                                    written justification, and is flagged so HR validates it on purpose
 *     HR logging on behalf of an employee is never blocked (HR is the one who knows the circumstances); the tier is still recorded.
 *  2. BACKUP. The types that need one must name a colleague who is active, is not the requester and is not on leave (pending or
 *     approved) on those days. The requester also writes handover notes.
 *  3. APPROVAL. The steps configured in Leave & Permit Settings (default: HR Review, then the direct supervisor) are copied onto the
 *     request when it is submitted. Each step needs one approver. When the last step approves, the employee, the supervisor and
 *     the backup are told.
 */
class LeavePermitWorkflow
{
    public const TIER_STANDARD = 'standard';
    public const TIER_SHORT = 'short';
    public const TIER_URGENT = 'urgent';

    // ── Notice ──────────────────────────────────────────────────────────────

    /**
     * @return array{tier:?string,days:?int,applies:bool,blocked:bool,needs_justification:bool,message:?string}
     */
    public function noticeFor(string $startDate, ?LeavePermitType $type, bool $byHr = false): array
    {
        $none = ['tier' => null, 'days' => null, 'applies' => false, 'blocked' => false, 'needs_justification' => false, 'message' => null];
        if (!$type || !$type->requires_notice) {
            return $none;
        }

        $s = LeavePermitSetting::current();
        $days = (int) Carbon::today()->diffInDays(Carbon::parse($startDate)->startOfDay(), false);

        if ($days >= $s->standard_notice_days) {
            return ['tier' => self::TIER_STANDARD, 'days' => $days, 'applies' => true, 'blocked' => false, 'needs_justification' => false, 'message' => null];
        }

        if ($days >= $s->min_notice_days) {
            return ['tier' => self::TIER_SHORT, 'days' => $days, 'applies' => true, 'blocked' => false, 'needs_justification' => !$byHr,
                'message' => "Short notice: {$type->name} should be requested at least {$s->standard_notice_days} days ahead, and this starts in {$days} day(s). It can still be sent, but say why. HR will see the reason."];
        }

        $blocked = !$s->allow_urgent_exception && !$byHr;

        return ['tier' => self::TIER_URGENT, 'days' => $days, 'applies' => true, 'blocked' => $blocked, 'needs_justification' => !$byHr,
            'message' => $blocked
                ? "{$type->name} needs at least {$s->min_notice_days} days of notice, and this starts in {$days} day(s). Urgent exceptions are switched off, so ask HR to log it for you."
                : "Urgent exception: {$type->name} needs at least {$s->min_notice_days} days of notice, and this starts in {$days} day(s). Explain the urgency; HR will check it before the request goes to your supervisor."];
    }

    // ── Backup ──────────────────────────────────────────────────────────────

    /** The reason a backup cannot be used, or null when the choice is fine. */
    public function backupProblem(int $backupId, int $applicantId, string $start, string $end, ?int $ignoreApplicationId = null): ?string
    {
        if ($backupId === $applicantId) {
            return 'You cannot be your own backup.';
        }

        $backup = Employee::with('basicData')->where('is_active', 1)->find($backupId);
        if (!$backup) {
            return 'The chosen backup is not an active employee.';
        }

        $name = $backup->basicData?->full_name ?: $backup->eci;
        $clash = LeavePermitApplication::where('employee_id', $backupId)->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->when($ignoreApplicationId, fn ($q) => $q->where('id', '!=', $ignoreApplicationId))->exists();

        return $clash ? "{$name} is on leave (or has a leave request) during these dates. Choose another backup." : null;
    }

    /** Employees a requester may pick as backup, narrowed by a search text and the dates. */
    public function backupCandidates(int $applicantId, ?string $search, ?string $start, ?string $end, int $limit = 25): array
    {
        $unavailable = ($start && $end)
            ? LeavePermitApplication::whereIn('status', ['pending', 'approved'])->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->pluck('employee_id')->map(fn ($i) => (int) $i)->all()
            : [];

        return Employee::with('basicData:basic_data_id,employee_id,nick_name,first_name,last_name,department,position')
            ->where('is_active', 1)->where('employee_id', '!=', $applicantId)
            // Typing narrows by the START of a name: "n" lists those whose first name, last name, nickname, full name or ECI begins with n.
            ->when($search, function ($q) use ($search) {
                $like = addcslashes($search, '\\%_') . '%';
                $q->where(fn ($w) => $w->where('eci', 'like', $like)
                    ->orWhereHas('basicData', fn ($b) => $b->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                        ->orWhere('nick_name', 'like', $like)->orWhereRaw("CONCAT(first_name, ' ', IFNULL(last_name, '')) like ?", [$like])));
            })
            ->orderByRaw('(select b.first_name from employee_basic_data b where b.employee_id = employee.employee_id limit 1)')
            ->limit($limit)->get(['employee_id', 'eci'])
            ->map(fn ($e) => [
                'id' => (int) $e->employee_id, 'eci' => $e->eci, 'name' => $e->fullNameLabel(),
                'detail' => trim(($e->basicData?->position ?? '') . ($e->basicData?->department ? ' · ' . $e->basicData->department : ''), ' ·'),
                'unavailable' => in_array((int) $e->employee_id, $unavailable, true),
            ])->sortBy('name')->values()->all();
    }

    // ── Steps ───────────────────────────────────────────────────────────────

    /** @return array<int,array<string,mixed>>|string  concrete step rows, or the reason the request cannot be created */
    public function resolveSteps(int $employeeId): array|string
    {
        $steps = LeavePermitApprovalStep::forLeavePermit()->active()->orderBy('order_seq')->get();
        if ($steps->isEmpty()) {
            return 'No approval step is configured for Leave & Permit. Ask HR to set up the workflow in Leave & Permit Settings.';
        }

        $resolver = app(ApproverResolver::class);
        $rows = [];

        foreach ($steps as $i => $step) {
            $row = ['order_seq' => $i + 1, 'step_name' => $step->name, 'approver_type' => $step->approver_type,
                'approver_role_id' => $step->approver_role_id, 'approver_employee_ids' => $step->approver_employee_ids];

            if ($step->approver_type === LeavePermitApprovalStep::TYPE_DIRECT_MANAGER) {
                $supervisor = $resolver->supervisorOf($employeeId);
                if ($supervisor) {
                    $row['approver_type'] = 'employee';
                    $row['approver_employee_ids'] = [$supervisor];
                    $row['approver_role_id'] = null;
                } elseif ($step->approver_role_id) {
                    $row['approver_type'] = 'role';                       // fallback position
                    $row['approver_employee_ids'] = null;
                } else {
                    return 'Step "' . $step->name . '" needs your direct supervisor, and none is set for you. Ask HR to fill in Direct Supervision in your employee data.';
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** Copy the steps onto the application and notify the first approver. Used on submit and on re-submit after a revision. */
    public function start(LeavePermitApplication $app, array $rows): void
    {
        $app->approvals()->delete();
        foreach ($rows as $row) {
            Approval::create($row + ['application_id' => $app->id, 'status' => Approval::STATUS_WAITING]);
        }

        $app->status = 'pending';
        $app->current_step_order = $rows[0]['order_seq'] ?? null;
        $app->save();
        $app->unsetRelation('approvals');

        if ($first = $app->load('approvals')->currentApproval()) {
            $this->notifyApprovers($app, $first);
        }
    }

    // ── Deciding ────────────────────────────────────────────────────────────

    /** @return array{allowed:bool,reason:string,approval:?Approval} */
    public function canAct(LeavePermitApplication $app, int $actorId): array
    {
        $deny = fn (string $reason) => ['allowed' => false, 'reason' => $reason, 'approval' => null];

        if (!$app->isOpen()) {
            return $deny('This application is already ' . $app->status . ' and can no longer be decided.');
        }

        $approval = $app->currentApproval();
        if (!$approval || !$approval->isWaiting()) {
            return $deny('This application has no step waiting for a decision.');
        }

        if ((int) $app->employee_id === $actorId) {
            return $deny('You cannot decide your own leave request. Another approver will review it.');
        }

        if (!$approval->allows($actorId, $this->roleIdsOf($actorId))) {
            return $deny('You are not an approver for the step "' . $approval->step_name . '".');
        }

        return ['allowed' => true, 'reason' => '', 'approval' => $approval];
    }

    /** @return array{allowed:bool,reason:string,completed:bool} */
    public function approve(LeavePermitApplication $app, int $actorId, ?string $notes = null): array
    {
        $gate = $this->canAct($app, $actorId);
        if (!$gate['allowed']) {
            return ['allowed' => false, 'reason' => $gate['reason'], 'completed' => false];
        }

        $completed = false;
        $stale = false;

        DB::transaction(function () use ($app, $gate, $actorId, $notes, &$completed, &$stale) {
            $fresh = Approval::whereKey($gate['approval']->id)->lockForUpdate()->first();
            if (!$fresh || !$fresh->isWaiting()) {
                $stale = true;

                return;
            }

            $fresh->update(['status' => Approval::STATUS_APPROVED, 'acted_by' => $actorId, 'acted_at' => now(), 'notes' => $notes]);

            $next = Approval::where('application_id', $app->id)->where('status', Approval::STATUS_WAITING)->where('order_seq', '>', $fresh->order_seq)->orderBy('order_seq')->first();

            if ($next) {
                $app->current_step_order = $next->order_seq;
            } else {
                $app->status = 'approved';
                $app->current_step_order = null;
                $app->completed_at = now();
                $app->reviewed_by = $actorId;
                $app->reviewed_at = now();
                $completed = true;
            }
            $app->save();

            LeavePermitLog::create(['application_id' => $app->id, 'action' => $completed ? 'approved' : 'step_approved', 'performed_by' => $actorId,
                'notes' => '[' . $fresh->step_name . '] ' . ($notes ?: ($completed ? 'Application approved.' : 'Step approved.'))]);
        });

        if ($stale) {
            return ['allowed' => false, 'reason' => 'This step has already been decided. Reload the page to see the latest status.', 'completed' => false];
        }

        $app->unsetRelation('approvals');
        if ($completed) {
            $this->notifyApproved($app, $actorId, $notes);
        } else {
            $this->notifyEmployee($app, 'leave_permit_progressed', "Your application {$app->application_no} passed {$gate['approval']->step_name} and now waits for the next approver.", $actorId);
            if ($next = $app->load('approvals')->currentApproval()) {
                $this->notifyApprovers($app, $next);
            }
        }

        return ['allowed' => true, 'reason' => '', 'completed' => $completed];
    }

    /** Reject ($outcome = 'rejected') or send back for edit ($outcome = 'revision'). A note is required by the caller. */
    public function close(LeavePermitApplication $app, int $actorId, string $outcome, string $notes): array
    {
        $gate = $this->canAct($app, $actorId);
        if (!$gate['allowed']) {
            return ['allowed' => false, 'reason' => $gate['reason']];
        }

        $stale = false;

        DB::transaction(function () use ($app, $gate, $actorId, $outcome, $notes, &$stale) {
            $fresh = Approval::whereKey($gate['approval']->id)->lockForUpdate()->first();
            if (!$fresh || !$fresh->isWaiting()) {
                $stale = true;

                return;
            }

            $fresh->update(['status' => $outcome === 'rejected' ? Approval::STATUS_REJECTED : Approval::STATUS_SKIPPED, 'acted_by' => $actorId, 'acted_at' => now(), 'notes' => $notes]);
            Approval::where('application_id', $app->id)->where('status', Approval::STATUS_WAITING)->update(['status' => Approval::STATUS_SKIPPED]);

            $app->status = $outcome;
            $app->current_step_order = null;
            $app->reviewed_by = $actorId;
            $app->reviewed_at = now();
            if ($outcome === 'rejected') {
                $app->completed_at = now();
            }
            $app->save();

            LeavePermitLog::create(['application_id' => $app->id, 'action' => $outcome === 'rejected' ? 'rejected' : 'revision_requested', 'performed_by' => $actorId,
                'notes' => '[' . $fresh->step_name . '] ' . $notes]);
        });

        if ($stale) {
            return ['allowed' => false, 'reason' => 'This step has already been decided. Reload the page to see the latest status.'];
        }

        $name = $this->nameOf($actorId) ?: 'An approver';
        $this->notifyEmployee(
            $app,
            $outcome === 'rejected' ? 'leave_permit_rejected' : 'leave_permit_revision',
            $outcome === 'rejected'
                ? "Your application {$app->application_no} was rejected by {$name}. Reason: {$notes}"
                : "Revision requested for your application {$app->application_no} by {$name}. Note: {$notes}",
            $actorId,
        );

        return ['allowed' => true, 'reason' => ''];
    }

    /** Whether the person is named on the configured workflow: opens My Approvals. */
    public function isDesignatedApprover(int $employeeId): bool
    {
        $roleIds = $this->roleIdsOf($employeeId);
        $resolver = app(ApproverResolver::class);

        return LeavePermitApprovalStep::forLeavePermit()->active()->get()->contains(fn ($s) => match ($s->approver_type) {
            'role'           => $s->approver_role_id !== null && in_array((int) $s->approver_role_id, $roleIds, true),
            'employee'       => in_array($employeeId, array_map('intval', $s->approver_employee_ids ?? []), true),
            'direct_manager' => $resolver->supervisesAnyone($employeeId),
            default          => false,
        });
    }

    // ── Notifications (never allowed to undo a saved decision) ─────────────

    private function notifyApprovers(LeavePermitApplication $app, Approval $step): void
    {
        try {
            $who = $this->nameOf((int) $app->employee_id) ?: 'An employee';
            $flag = match ($app->notice_tier) {
                self::TIER_URGENT => ' (urgent exception)',
                self::TIER_SHORT  => ' (short notice)',
                default           => '',
            };

            foreach (ApprovalRecipients::forStep($step) as $id) {
                if ($id === (int) $app->employee_id) {
                    continue;
                }
                Notification::create(['employee_id' => $id, 'type' => 'leave_permit_pending_approval', 'from_employee_id' => $app->employee_id, 'from_name' => $who,
                    'preview' => "{$who}'s application {$app->application_no} ({$app->total_days} day(s)){$flag} needs your approval at {$step->step_name}.", 'link' => '/general/approvals']);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify leave/permit approvers.', ['application_id' => $app->id, 'message' => $e->getMessage()]);
        }
    }

    /** Final approval: tell the employee, their supervisor and the backup. */
    private function notifyApproved(LeavePermitApplication $app, int $actorId, ?string $notes): void
    {
        $when = $app->start_date->format('d M Y') . ($app->start_date->ne($app->end_date) ? ' to ' . $app->end_date->format('d M Y') : '');
        $who = $this->nameOf((int) $app->employee_id) ?: 'An employee';

        $this->notifyEmployee($app, 'leave_permit_approved', "Your application {$app->application_no} ({$when}) was approved." . ($notes ? " Note: {$notes}" : '')
            . ($app->backup_employee_id ? ' Hand your work over to your backup before the leave begins.' : ''), $actorId);

        try {
            $supervisor = app(ApproverResolver::class)->supervisorOf((int) $app->employee_id);
            if ($supervisor && $supervisor !== (int) $app->employee_id) {
                Notification::create(['employee_id' => $supervisor, 'type' => 'leave_permit_info', 'from_employee_id' => $actorId,
                    'preview' => "{$who}'s leave {$app->application_no} ({$when}) was approved.", 'link' => '/general/approvals']);
            }
            if ($app->backup_employee_id) {
                Notification::create(['employee_id' => $app->backup_employee_id, 'type' => 'leave_permit_backup', 'from_employee_id' => $app->employee_id, 'from_name' => $who,
                    'preview' => "You are the backup for {$who} while they are on leave ({$when}). They will hand their work over to you before it begins.", 'link' => '/my-leave-permit']);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify leave/permit supervisor or backup.', ['application_id' => $app->id, 'message' => $e->getMessage()]);
        }
    }

    private function notifyEmployee(LeavePermitApplication $app, string $type, string $text, ?int $actorId): void
    {
        try {
            Notification::create(['employee_id' => $app->employee_id, 'type' => $type, 'from_employee_id' => $actorId,
                'from_name' => $actorId ? $this->nameOf($actorId) : null, 'preview' => mb_substr($text, 0, 250), 'link' => '/my-leave-permit']);
        } catch (\Throwable $e) {
            Log::error('Failed to notify leave/permit employee.', ['application_id' => $app->id, 'message' => $e->getMessage()]);
        }
    }

    private function nameOf(int $employeeId): ?string
    {
        $e = Employee::with('basicData')->find($employeeId);

        return $e ? ($e->basicData?->full_name ?: $e->eci) : null;
    }

    /** @var array<int,int[]> positions per person, read once per workflow instance (one list of rows asks for the same person many times) */
    private array $roleIdsMemo = [];

    /** @return int[] */
    private function roleIdsOf(int $employeeId): array
    {
        return $this->roleIdsMemo[$employeeId] ??= DB::table('employee_role_assignment')->where('employee_id', $employeeId)->pluck('role_id')->map(fn ($i) => (int) $i)->all();
    }
}
