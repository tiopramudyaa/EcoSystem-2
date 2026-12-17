<?php

namespace App\Services\ObjectFund;

use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\ObjectFund\ObjectFlowSetting;
use App\Models\ObjectFund\OfficeSetting;
use App\Models\Reimbursement\ReimbursementApprovalStep;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

/**
 * Menentukan penyetuju per Object saat dokumen dikirim.
 *
 *  Project : Project Admin dan Project Manager (urutan dan keikutsertaan diatur).
 *  Support : Ticket Lead, lalu Support Manager bila diaktifkan.
 *  Office  : penanggung jawab cabang dari pengaturan (role lalu orang).
 *
 * Aturan bersama: orang yang sama hanya diminta sekali; penyetuju nonaktif
 * menolak pengiriman; peran yang kosong ATAU dipegang pemohon sendiri dialihkan
 * ke pengganti dari pengaturan (orang lalu role). Tanpa pengganti, langkah yang
 * dipegang pemohon dilewati dan dicatat - kecuali Project Manager: persetujuannya
 * wajib (dana project dipakai), sehingga pengiriman ditolak. Project Admin dan
 * Project Manager punya pengganti masing-masing. Hasil dibekukan ke dokumen oleh
 * ReimbursementService::snapshotObjectSteps().
 */
class ObjectApproverResolver
{
    /** @var array<int, true> */
    private array $seen = [];

    /** @var array<int, string> */
    private array $skipped = [];

    private int $requesterId = 0;

    /** @var array<int, true> orang yang di salah satu perannya harus menandatangani */
    private array $mustSign = [];

    /** @var array<int, true> orang yang di salah satu perannya harus menyetujui (tanpa tanda tangan) */
    private array $mustApprove = [];

    private string $action = ReimbursementApprovalStep::ACTION_SIGN;

    /**
     * @param  array<int, array<string, mixed>>  $items  baris item yang sudah dinormalisasi
     * @return array{steps: array<int, array<string, mixed>>, error: ?string, skipped: array<int, string>}
     */
    public function resolve(array $items, int $requesterId, ObjectFlowSetting $settings): array
    {
        $this->seen        = [];
        $this->skipped     = [];
        $this->mustSign    = [];
        $this->mustApprove = [];
        $this->requesterId = $requesterId;

        $projects = $this->distinct($items, 'project', 'delivery_project_id');
        $tickets  = $this->distinct($items, 'support', 'ticket_id');
        $branches = $this->distinct($items, 'branch', 'branch_id');

        $steps = [];

        try {
            foreach ($projects as $id) {
                array_push($steps, ...$this->projectSteps($id, $settings));
            }
            foreach ($tickets as $id) {
                array_push($steps, ...$this->supportSteps($id, $settings));
            }
            foreach ($branches as $id) {
                array_push($steps, ...$this->officeSteps($id, $settings));
            }
        } catch (\DomainException $e) {
            return ['steps' => [], 'error' => $e->getMessage(), 'skipped' => $this->skipped];
        }

        // Orang yang sama hanya diminta sekali. Bila salah satu perannya menandatangani,
        // satu-satunya langkahnya ikut menandatangani walau peran pertamanya hanya meninjau.
        foreach ($steps as $i => $step) {
            $ids = $step['approver_employee_ids'] ?? [];
            if (count((array) $ids) === 1 && isset($this->mustSign[(int) $ids[0]])) {
                $steps[$i]['action'] = ReimbursementApprovalStep::ACTION_SIGN;
            } elseif (count((array) $ids) === 1 && isset($this->mustApprove[(int) $ids[0]])) {
                $steps[$i]['action'] = ReimbursementApprovalStep::ACTION_APPROVE;
            }
        }

        return ['steps' => $steps, 'error' => null, 'skipped' => $this->skipped];
    }

    /** Sign atau Review only untuk satu peran otomatis, dari Settings > Approval Workflow. */
    private function actionFor(ObjectFlowSetting $s, string $key): string
    {
        $actions = $s->step_actions;
        $actions = is_string($actions) ? json_decode($actions, true) : $actions;

        $value = $actions[$key] ?? null;

        return in_array($value, [ReimbursementApprovalStep::ACTION_APPROVE, ReimbursementApprovalStep::ACTION_REVIEW], true)
            ? $value
            : ReimbursementApprovalStep::ACTION_SIGN;
    }

    /** @return array<int, int> */
    private function distinct(array $items, string $costCenter, string $column): array
    {
        $ids = [];

        foreach ($items as $item) {
            if (($item['cost_center_type'] ?? null) === $costCenter && !empty($item[$column])) {
                $ids[(int) $item[$column]] = (int) $item[$column];
            }
        }

        return array_values($ids);
    }

    // ── Project ─────────────────────────────────────────────────────────────

    private function projectSteps(int $projectId, ObjectFlowSetting $s): array
    {
        $project = DeliveryProject::find($projectId);

        if (!$project) {
            throw new \DomainException('The selected project no longer exists. Choose another project.');
        }

        if ($project->is_closed) {
            throw new \DomainException('Project "' . $project->name . '" is closed. Choose a project that is still running.');
        }

        $slots = [
            'admin'   => [
                'enabled' => $s->project_admin_enabled, 'label' => 'Project Admin', 'mandatory' => false,
                'id' => $project->project_admin_id ?: $this->pivotEmployee($projectId, ['Project Admin']),
                'fallback_employee' => $s->project_fallback_employee_id, 'fallback_role' => $s->project_fallback_role_id,
            ],
            'manager' => [
                'enabled' => $s->project_manager_enabled, 'label' => 'Project Manager', 'mandatory' => true,
                'id' => $project->project_manager_id ?: $this->pivotEmployee($projectId, ['Project Manager', 'Lead']),
                'fallback_employee' => $s->project_manager_fallback_employee_id, 'fallback_role' => $s->project_manager_fallback_role_id,
            ],
        ];

        $order = $s->project_order === ObjectFlowSetting::ORDER_MANAGER_FIRST ? ['manager', 'admin'] : ['admin', 'manager'];
        $out   = [];

        foreach ($order as $key) {
            if (!$slots[$key]['enabled']) {
                continue;
            }

            $this->action = $this->actionFor($s, 'project_' . $key);
            $step = $this->slot(
                $slots[$key]['id'] ? (int) $slots[$key]['id'] : null,
                $slots[$key]['label'] . ': ' . $project->name,
                'Project "' . $project->name . '" has no ' . $slots[$key]['label'],
                $slots[$key]['fallback_employee'],
                $slots[$key]['fallback_role'],
                'Ask Finance to set a ' . $slots[$key]['label'] . ' replacement in Reimbursement Settings, Objects and Funds.',
                $slots[$key]['mandatory']
            );

            if ($step) {
                $out[] = $step;
            }
        }

        return $out;
    }

    /** @param array<int, string> $roles */
    private function pivotEmployee(int $projectId, array $roles): ?int
    {
        $today = now()->toDateString();

        // Urutan $roles adalah urutan prioritas, dan hanya penugasan yang berlaku hari ini yang dipakai.
        foreach ($roles as $role) {
            $id = DB::table('delivery_project_employee')
                ->where('delivery_projects_id', $projectId)
                ->where('role', $role)
                ->whereNotNull('employee_id')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
                ->orderBy('id')
                ->value('employee_id');

            if ($id) {
                return (int) $id;
            }
        }

        return null;
    }

    // ── Support ─────────────────────────────────────────────────────────────

    private function supportSteps(int $ticketId, ObjectFlowSetting $s): array
    {
        $ticket = Ticket::find($ticketId);

        if (!$ticket) {
            throw new \DomainException('The selected ticket no longer exists. Choose another ticket.');
        }

        $out = [];

        if ($s->support_lead_enabled) {
            $this->action = $this->actionFor($s, 'support_lead');
            $step = $this->slot(
                $ticket->ticket_lead_id ? (int) $ticket->ticket_lead_id : null,
                'Ticket Lead: ' . $ticket->ticket_number,
                'Ticket ' . $ticket->ticket_number . ' has no Ticket Lead',
                $s->support_fallback_employee_id,
                $s->support_fallback_role_id,
                'Ask the ticket owner to assign a lead, or set a fallback approver in Reimbursement Settings.'
            );

            if ($step) {
                $out[] = $step;
            }
        }

        if ($s->support_manager_enabled) {
            $managerId = DB::table('delivery_support_activities as a')
                ->join('delivery_support as d', 'd.id', '=', 'a.delivery_support_id')
                ->where('a.ticket_id', $ticketId)
                ->whereNotNull('d.support_manager_id')
                ->value('d.support_manager_id');

            // Support Manager bersifat opsional: tiket tanpa kontrak Support
            // tidak punya manajer, dan itu bukan alasan menolak pengiriman.
            if ($managerId) {
                $this->action = $this->actionFor($s, 'support_manager');
                $step = $this->slot((int) $managerId, 'Support Manager: ' . $ticket->ticket_number, '', null, null, '');
                if ($step) {
                    $out[] = $step;
                }
            }
        }

        return $out;
    }

    // ── Office ──────────────────────────────────────────────────────────────

    private function officeSteps(int $branchId, ObjectFlowSetting $s): array
    {
        $this->action = $this->actionFor($s, 'office');
        $setting = OfficeSetting::with('branch')->where('branch_id', $branchId)->first();
        $name    = $setting?->branch?->name
            ?? \App\Models\Attendance\Branch::withTrashed()->find($branchId)?->name
            ?? ('#' . $branchId);

        if (!$setting || (!$setting->approver_employee_id && !$setting->approver_role_id)) {
            throw new \DomainException('Branch "' . $name . '" has no responsible person yet. Ask Finance to set one in Reimbursement Settings, then submit again.');
        }

        $step = $this->slot(
            $setting->approver_employee_id ? (int) $setting->approver_employee_id : null,
            'Office Approver: ' . $name,
            'Branch "' . $name . '" has no responsible person',
            null,
            $setting->approver_role_id,
            'Ask Finance to set one in Reimbursement Settings.'
        );

        return $step ? [$step] : [];
    }

    // ── Penyelesaian satu peran ─────────────────────────────────────────────

    /**
     * Satu peran menjadi satu langkah, atau null bila dilewati.
     *
     * @return array<string, mixed>|null
     */
    private function slot(?int $employeeId, string $name, string $missingMessage, ?int $fallbackEmployee, ?int $fallbackRole, string $hint, bool $mandatory = false): ?array
    {
        $isRequester = $employeeId !== null && $employeeId === $this->requesterId;

        if ($employeeId !== null && !$isRequester) {
            return $this->employeeStep($employeeId, $name);
        }

        if ($fallbackEmployee && (int) $fallbackEmployee !== $this->requesterId) {
            if ($isRequester) {
                $this->skipped[] = $name . ' goes to the replacement approver because the requester holds this role.';
            }

            return $this->employeeStep((int) $fallbackEmployee, $name);
        }

        if ($fallbackRole) {
            return [
                'name'                  => $name,
                'approver_type'         => ReimbursementApprovalStep::TYPE_ROLE,
                'approver_role_id'      => (int) $fallbackRole,
                'approver_employee_ids' => null,
                'signs_as'              => null,
                'action'                => $this->action,
            ];
        }

        // Tidak ada orang lain yang bisa mengisi peran ini, dan satu-satunya yang ditunjuk adalah pemohon.
        $onlyTheRequester = $isRequester || ($fallbackEmployee && (int) $fallbackEmployee === $this->requesterId);

        if ($onlyTheRequester) {
            if ($mandatory) {
                throw new \DomainException($name . ': the requester cannot approve their own expense and no other replacement approver is set. ' . $hint);
            }

            $this->skipped[] = $name . ' skipped because the approver is the requester.';

            return null;
        }

        if ($missingMessage === '') {
            return null;
        }

        throw new \DomainException($missingMessage . ' and no fallback approver is set. ' . $hint);
    }

    /** @return array<string, mixed>|null */
    private function employeeStep(int $employeeId, string $name): ?array
    {
        $employee = Employee::with('basicData')->find($employeeId);

        if (!$employee || !$employee->is_active) {
            $who = $employee ? $employee->fullNameLabel() : 'Employee #' . $employeeId;

            throw new \DomainException($name . ' is assigned to ' . $who . ', who is no longer active. Ask an administrator to replace them, then submit again.');
        }

        if ($employeeId === $this->requesterId) {
            $this->skipped[] = $name . ' skipped because the approver is the requester.';

            return null;
        }

        if ($this->action === ReimbursementApprovalStep::ACTION_SIGN) {
            $this->mustSign[$employeeId] = true;
        } elseif ($this->action === ReimbursementApprovalStep::ACTION_APPROVE) {
            $this->mustApprove[$employeeId] = true;
        }

        if (isset($this->seen[$employeeId])) {
            return null;
        }

        $this->seen[$employeeId] = true;

        return [
            'name'                  => $name,
            'approver_type'         => ReimbursementApprovalStep::TYPE_EMPLOYEE,
            'approver_role_id'      => null,
            'approver_employee_ids' => [$employeeId],
            'signs_as'              => null,
            'action'                => $this->action,
        ];
    }
}
