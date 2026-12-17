<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Exceptions\BackdateNotAllowedException;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\TimesheetBackdateRequest;
use App\Services\PeriodService;
use App\Services\TimesheetBackdateService;
use App\Support\LateAccessApproval;
use App\Support\LateAccessSettings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Request Late Access tipe Back Date. Izin approver sama dengan Closed Period
 * (lihat PeriodManagementController): rpmo.periods.manage-project / -support untuk
 * tahap Head, rpmo.periods.manage-global untuk tahap RPMO.
 */
class TimesheetBackdateController extends Controller
{
    use ChecksMenuAccess;

    private const PERM_GLOBAL = 'rpmo.periods.manage-global';
    private const PERM_DOMAIN = [
        PeriodService::DOMAIN_PROJECT => 'rpmo.periods.manage-project',
        PeriodService::DOMAIN_SUPPORT => 'rpmo.periods.manage-support',
    ];

    public function __construct(private TimesheetBackdateService $backdates, private PeriodService $periods) {}

    // ── Requester ─────────────────────────────────────────────────────────────

    /** Pilihan project dan batas untuk form Back Date. */
    public function options(): JsonResponse
    {
        if ($denied = $this->requesterDenied()) {
            return $denied;
        }

        $employeeId = $this->actorId();
        $projects = DeliveryProject::whereHas('teamMembers', fn ($q) => $q->where('employee.employee_id', $employeeId))
            ->orderBy('name')
            ->get()
            ->filter(fn ($p) => !$p->is_closed && $p->category !== 'Closed')
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])
            ->values();

        return response()->json(['success' => true, 'data' => [
            'projects'    => $projects,
            'max_dates'   => TimesheetBackdateService::MAX_DATES,
            'valid_hours' => (int) round(now()->diffInHours(LateAccessSettings::expiry())),
            'max_date'    => today()->subDay()->toDateString(),
        ]]);
    }

    /** Cek satu tanggal, dipakai untuk notifikasi langsung di form. */
    public function check(Request $request): JsonResponse
    {
        if ($denied = $this->requesterDenied()) {
            return $denied;
        }

        $data = $request->validate(['date' => 'required|date_format:Y-m-d'], [
            'date.required'    => 'Please choose a date.',
            'date.date_format' => 'The date is not valid. Please select it from the calendar.',
        ]);
        $date = Carbon::parse($data['date']);

        $check = $this->backdates->checkDate($this->actorId(), $this->actorDomain(), $date);

        return response()->json(['success' => true, 'data' => $check + [
            'date'       => $data['date'],
            'date_label' => $date->format('D, j M Y'),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->requesterDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'dates'                => 'required|array|min:1|max:' . TimesheetBackdateService::MAX_DATES,
            'dates.*'              => 'required|date_format:Y-m-d',
            'delivery_projects_id' => 'required|integer',
            'notes'                => LateAccessSettings::reasonRule(),
        ], [
            'dates.required'                => 'Please choose at least one date.',
            'dates.min'                     => 'Please choose at least one date.',
            'dates.max'                     => 'A request can hold at most ' . TimesheetBackdateService::MAX_DATES . ' dates.',
            'dates.*.date_format'           => 'One of the dates is not valid. Please select it from the calendar.',
            'delivery_projects_id.required' => 'Please select a project.',
            'notes.required'                => 'Please provide a reason for your request.',
            'notes.max'                     => 'The reason may not exceed 1000 characters.',
        ]);

        try {
            $created = $this->backdates->createRequest(
                $this->actorId(), $this->actorDomain(), (int) $data['delivery_projects_id'], $data['dates'], $data['notes'] ?? ''
            );
        } catch (BackdateNotAllowedException $e) {
            return $this->rejected($e);
        }

        $senderName = $this->actorName();
        $this->notifyRoles(
            $this->roleIdsHolding(self::PERM_DOMAIN[$created->domain]),
            'late_exception_submitted',
            $senderName,
            "{$senderName} submitted a Back Date request for {$this->describe($created)}." . (!empty($data['notes']) ? " Notes: {$data['notes']}" : ''),
            fn (Employee $head) => LateAccessApproval::headLink($head, $created->domain)
        );

        return response()->json([
            'success' => true,
            'message' => 'Back Date request submitted. Waiting for Head approval.',
            'data'    => $this->format($created),
        ]);
    }

    public function mine(): JsonResponse
    {
        if (!$this->actorId()) {
            return $this->forbidden();
        }

        $rows = $this->baseQuery()
            ->where('employee_id', $this->actorId())
            ->orderByDesc('id')
            ->get()
            ->map(fn ($r) => $this->format($r));

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /** Tanggal back date yang sekarang bisa dipilih di form Log Working Hours. */
    public function available(): JsonResponse
    {
        if (!$this->actorId()) {
            return $this->forbidden();
        }

        return response()->json(['success' => true, 'data' => $this->backdates->availableDates($this->actorId())]);
    }

    // ── Approver ──────────────────────────────────────────────────────────────

    public function queue(): JsonResponse
    {
        $isGlobal    = $this->menuAllowed(self::PERM_GLOBAL);
        $domains     = $this->managedDomains();
        $viewProject = $this->menuAllowed(LateAccessApproval::VIEW_PROJECT);
        // Head Project memutuskan langsung, jadi tidak diberi tombol pengingat walau juga memegang izin lihat saja.
        $canRemind   = $viewProject && !in_array(PeriodService::DOMAIN_PROJECT, $domains, true);

        if (!$isGlobal && !$domains && !$viewProject) {
            return $this->forbidden();
        }

        $query = $this->baseQuery();

        if (!($isGlobal && count($domains) === count(self::PERM_DOMAIN))) {
            $query->where(function ($w) use ($isGlobal, $domains, $viewProject) {
                if ($isGlobal) {
                    $w->orWhereIn('status', ['pending_rpmo', 'approved', 'rejected']);
                }
                if ($domains) {
                    $w->orWhere(fn ($h) => $h->whereIn('domain', $domains)->whereIn('status', ['pending_head', 'approved', 'rejected']));
                }
                if ($viewProject) {
                    // Lihat saja: semua tahap domain Project.
                    $w->orWhere('domain', PeriodService::DOMAIN_PROJECT);
                }
            });
        }

        return response()->json(['success' => true, 'data' => $query->orderByDesc('id')->get()->map(fn ($r) => $this->format($r) + [
            'can_decide' => (int) $r->employee_id !== $this->actorId()
                && LateAccessApproval::canDecide($r->status, $r->domain, $domains, $isGlobal),
        ] + LateAccessApproval::reminder('back_date', (int) $r->id, $r->status, $r->domain, $canRemind))]);
    }

    public function headDecide(Request $request, TimesheetBackdateRequest $backdate): JsonResponse
    {
        if (!in_array($backdate->domain, $this->managedDomains(), true)) {
            return $this->forbidden('You are not allowed to decide this request because it belongs to a domain you do not manage.');
        }

        $data = $this->decision($request);

        try {
            $updated = $this->backdates->headDecide($backdate, $this->actorId(), $data['decision'] === 'approve', $data['notes'] ?? null);
        } catch (BackdateNotAllowedException $e) {
            return $this->rejected($e);
        }

        $actor = $this->actorName();
        $what  = $this->describe($updated);

        if ($updated->status === 'pending_rpmo') {
            $this->notify($updated->employee_id, 'late_exception_head_approved', $actor,
                "Your Back Date request for {$what} was approved by {$actor}. Waiting for RPMO approval.", '/calendar/timesheets');
            $this->notifyRoles($this->roleIdsHolding(self::PERM_GLOBAL), 'late_exception_pending_rpmo', $actor,
                "{$this->nameOf($updated->employee_id)}'s Back Date request for {$what} was approved by Head {$actor}. Your review is needed.");
            $message = 'Request approved. Waiting for RPMO approval.';
        } else {
            $this->notify($updated->employee_id, 'late_exception_head_rejected', $actor,
                "Your Back Date request for {$what} was rejected by {$actor}. Reason: {$data['notes']}", '/calendar/timesheets');
            $message = 'Request rejected.';
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $this->format($updated)]);
    }

    public function rpmoDecide(Request $request, TimesheetBackdateRequest $backdate): JsonResponse
    {
        if (!$this->menuAllowed(self::PERM_GLOBAL)) {
            return $this->forbidden('You do not have permission to approve or reject requests at the RPMO level.');
        }

        $data = $this->decision($request);

        try {
            $updated = $this->backdates->rpmoDecide($backdate, $this->actorId(), $data['decision'] === 'approve', $data['notes'] ?? null);
        } catch (BackdateNotAllowedException $e) {
            return $this->rejected($e);
        }

        $actor = $this->actorName();
        $what  = $this->describe($updated);

        if ($updated->status === 'approved') {
            $until = $updated->expires_at->format('d M Y, H:i');
            $this->notify($updated->employee_id, 'late_exception_approved', $actor,
                "Your Back Date request for {$what} has been approved! Access is active until {$until}.", '/calendar/timesheets');
            $message = "Back Date approved. Access is active until {$until}.";
        } else {
            $this->notify($updated->employee_id, 'late_exception_rejected', $actor,
                "Your Back Date request for {$what} was rejected by RPMO {$actor}. Reason: {$data['notes']}", '/calendar/timesheets');
            $message = 'Request rejected.';
        }

        return response()->json(['success' => true, 'message' => $message, 'data' => $this->format($updated)]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function decision(Request $request): array
    {
        return $request->validate([
            'decision' => 'required|in:approve,reject',
            'notes'    => LateAccessApproval::notesRule($request),
        ], [
            'decision.required' => 'Please choose Approve or Reject.',
            'decision.in'       => 'Please choose Approve or Reject.',
            'notes.required'    => 'Please enter your notes before submitting the decision.',
            'notes.max'         => 'The notes may not exceed 1000 characters.',
        ]);
    }

    private function requesterDenied(): ?JsonResponse
    {
        if (!$this->actorId()) {
            return $this->forbidden();
        }
        // Cukup izin mencatat timesheet Project. Role utama tidak menentukan boleh tidaknya:
        // Back Date selalu diputuskan Head Project (lihat TimesheetBackdateService).
        if (!$this->menuAllowed('timesheet.create') || !$this->menuAllowed('timesheet.log.project')) {
            return $this->forbidden('You do not have permission to request Back Date, because you are not allowed to log Project timesheets.');
        }

        return null;
    }

    private function actorId(): int
    {
        return (int) (session('user')['id'] ?? 0);
    }

    /** Domain periode pemohon (role utama di sesi); null = tidak terikat periode. */
    private function actorDomain(): ?string
    {
        return $this->periods->getDomainForRole((int) (session('user')['role']['id'] ?? 0));
    }

    /** @return string[] */
    private function managedDomains(): array
    {
        return array_values(array_filter(array_keys(self::PERM_DOMAIN), fn (string $d) => $this->menuAllowed(self::PERM_DOMAIN[$d])));
    }

    private function forbidden(string $message = 'You do not have permission to access this information.'): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 403);
    }

    private function rejected(BackdateNotAllowedException $e): JsonResponse
    {
        return response()->json([
            'success'   => false,
            'message'   => $e->getMessage(),
            'code'      => $e->reason,
            'period_id' => $e->periodId,
        ], 422);
    }

    private function baseQuery()
    {
        return TimesheetBackdateRequest::with(['dates', 'project', 'employee.basicData', 'head.basicData', 'rpmo.basicData', 'rejectedBy.basicData']);
    }

    private function describe(TimesheetBackdateRequest $r): string
    {
        return ($r->project?->name ?? "Project #{$r->delivery_projects_id}")
            . ' (' . $r->dates->map(fn ($d) => $d->date->format('j M Y'))->implode(', ') . ')';
    }

    private function format(TimesheetBackdateRequest $r): array
    {
        $stamp = fn ($at) => $at?->format('d M Y, H:i');

        return [
            'id'               => $r->id,
            'type'             => 'back_date',
            'employee_id'      => $r->employee_id,
            'employee_name'    => $r->employee?->basicData?->full_name ?? "EMP#{$r->employee_id}",
            'domain'           => $r->domain,
            'project_id'       => $r->delivery_projects_id,
            'project_name'     => $r->project?->name ?? "Project #{$r->delivery_projects_id}",
            'dates'            => $r->dates->map(fn ($d) => $d->date->toDateString())->values(),
            'dates_label'      => $r->dates->map(fn ($d) => $d->date->format('D, j M Y'))->implode('; '),
            'notes'            => $r->notes,
            'status'           => $r->status,
            'status_label'     => $r->getStatusLabel(),
            'status_color'     => $r->getStatusColor(),
            'is_access_active' => $r->isAccessActive(),
            'is_expired'       => $r->isExpired(),
            'expires_at'       => $stamp($r->expires_at),
            'expires_at_iso'   => $r->expires_at?->toIso8601String(),
            'head_name'        => $r->head?->basicData?->full_name,
            'head_approved_at' => $stamp($r->head_approved_at),
            'head_notes'       => $r->head_notes,
            'rpmo_name'        => $r->rpmo?->basicData?->full_name,
            'rpmo_approved_at' => $stamp($r->rpmo_approved_at),
            'rpmo_notes'       => $r->rpmo_notes,
            'rejected_by'      => $r->rejectedBy?->basicData?->full_name,
            'rejected_at'      => $stamp($r->rejected_at),
            'rejection_notes'  => $r->rejection_notes,
            'created_at'       => $stamp($r->created_at),
            'sort_at'          => $r->created_at?->toIso8601String(),
        ];
    }

    private function nameOf(int $employeeId): string
    {
        return Employee::with('basicData')->where('employee_id', $employeeId)->first()?->basicData?->full_name ?? "EMP#{$employeeId}";
    }

    private function actorName(): string
    {
        return $this->nameOf($this->actorId());
    }

    /** Role pemegang izin menu; Administrator tidak diberi tahu (sama dengan alur Closed Period). */
    private function roleIdsHolding(string $slug): array
    {
        return DB::table('role_menu as rm')
            ->join('menu as m', 'm.id', '=', 'rm.menu_id')
            ->where('m.slug', $slug)
            ->where('m.is_active', 1)
            ->where('rm.can_view', 1)
            ->where('rm.role_id', '!=', RoleId::EC_ADMINISTRATOR->value)
            ->pluck('rm.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function notify(int $toId, string $type, string $fromName, string $preview, string $link): void
    {
        Notification::create([
            'employee_id'      => $toId,
            'type'             => $type,
            'from_employee_id' => $this->actorId(),
            'from_name'        => $fromName,
            'preview'          => $preview,
            'link'             => $link,
            'is_read'          => false,
        ]);
    }

    private function notifyRoles(array $roleIds, string $type, string $fromName, string $preview, ?\Closure $linkFor = null): void
    {
        Employee::withAnyRole($roleIds)->get()->each(fn (Employee $to) => $this->notify(
            (int) $to->employee_id, $type, $fromName, $preview, $linkFor ? $linkFor($to) : LateAccessApproval::PERIOD_LINK
        ));
    }
}
