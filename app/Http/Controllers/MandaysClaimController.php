<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Exceptions\MandaysClaimException;
use App\Exports\MandaysClaimExport;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\ConsultantMandaysDetail;
use App\Models\Employee;
use App\Models\MandaysClaim;
use App\Models\Notification;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Services\MandaysClaimService;
use App\Support\ExportColumns;
use App\Support\SessionUser;
use App\Support\TimesheetApproval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Claim Mandays: menguangkan timesheet Support.
 *
 * Membuat klaim: fungsi menu claim-mandays.create DAN hak mencatat timesheet Support
 * (timesheet.log.support). Approve dan reject: timesheet.approve.support, sama dengan
 * approver timesheet Support sebelumnya. Aturan kuota ada di MandaysClaimService.
 */
class MandaysClaimController extends Controller
{
    use ChecksMenuAccess;

    public function __construct(private MandaysClaimService $claims) {}

    /**
     * Daftar klaim. Approver (timesheet.approve.support) melihat semua klaim; yang lain
     * hanya klaim miliknya.
     */
    public function index(): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $isApprover = TimesheetApproval::canApprove('support');

        $rows = $this->baseQuery()
            ->when(!$isApprover, fn ($q) => $q->where('employee_id', $actorId))
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => $this->formatMany($rows, $actorId),
            'meta'    => [
                'is_approver' => $isApprover,
                'can_create'  => $this->canCreate(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $claim = $this->baseQuery()->find($id);
        if (!$claim) {
            return response()->json(['success' => false, 'message' => 'Claim not found.'], 404);
        }

        if ((int) $claim->employee_id !== $actorId && !TimesheetApproval::canApprove('support')) {
            return $this->forbidden('You are not authorised to view this claim.');
        }

        return response()->json(['success' => true, 'data' => $this->formatMany(collect([$claim]), $actorId)[0]]);
    }

    /**
     * Bahan form New Claim: per tiket, timesheet Support milik karyawan yang belum diklaim
     * beserta Quota MD dan Remaining.
     */
    public function claimable(): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $employeeId = $this->actorId();

        $timesheets = Timesheet::where('employee_id', $employeeId)
            ->whereNotNull('ticket_id')
            ->whereNull('delivery_projects_id')
            ->where('is_non_project', false)
            ->where('status', 'draft')
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->get()
            ->groupBy('ticket_id');

        $ticketIds = $timesheets->keys()->map(fn ($id) => (int) $id)->all();

        $tickets  = Ticket::whereIn('ticket_id', $ticketIds)->with('customer.basicData')->get()->keyBy('ticket_id');
        $quotas   = ConsultantMandaysDetail::approvedQuotas($ticketIds, $employeeId);
        $consumed = $this->claims->consumedMap($ticketIds, [$employeeId]);

        $data = [];
        foreach ($timesheets as $ticketId => $group) {
            $ticket = $tickets->get((int) $ticketId);
            $key    = $ticketId . '_' . $employeeId;
            $quota  = $quotas[$key] ?? null;

            $data[] = [
                'ticket_id'     => (int) $ticketId,
                'ticket_number' => $ticket?->ticket_number ?? ('#' . $ticketId),
                'description'   => $ticket?->description,
                'customer_name' => $ticket?->customer?->basicData?->name_1,
                'quota'         => $quota,
                'consumed'      => round($consumed[$key] ?? 0, 2),
                'remaining'     => $quota === null ? null : round($quota - ($consumed[$key] ?? 0), 2),
                'timesheets'    => $group->map(fn (Timesheet $t) => $this->formatTimesheet($t))->values(),
            ];
        }

        usort($data, fn ($a, $b) => $b['ticket_id'] <=> $a['ticket_id']);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $data = $request->validate([
            'ticket_id'      => 'required|integer',
            'timesheet_ids'  => 'required|array|min:1',
            'timesheet_ids.*' => 'required|integer',
            'md_consumed'    => 'required|numeric|min:0.01|max:9999',
            'notes'          => 'nullable|string|max:1000',
        ]);

        $user = SessionUser::fromSession(session('user'));
        $bypassPeriodGate = $user !== null
            && $user->hasAnyRole([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value]);

        try {
            $claim = $this->claims->create(
                $this->actorId(),
                (int) $data['ticket_id'],
                $data['timesheet_ids'],
                (float) $data['md_consumed'],
                $data['notes'] ?? null,
                $bypassPeriodGate,
            );
        } catch (MandaysClaimException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $this->notifyApprovers($claim);

        $claim = $this->baseQuery()->find($claim->id);

        return response()->json([
            'success' => true,
            'message' => 'Claim submitted. Waiting for approval.',
            'data'    => $this->formatMany(collect([$claim]), $this->actorId())[0],
        ], 201);
    }

    public function approve(int $id): JsonResponse
    {
        if (!TimesheetApproval::canApprove('support')) {
            return $this->forbidden('Unauthorized: you are not allowed to approve claims.');
        }

        $claim = MandaysClaim::find($id);
        if (!$claim) {
            return response()->json(['success' => false, 'message' => 'Claim not found.'], 404);
        }

        try {
            $updated = $this->claims->approve($claim, $this->actorId());
        } catch (MandaysClaimException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $this->notifyOwner($updated, 'mandays_claim_approved');

        return response()->json([
            'success' => true,
            'message' => 'Claim approved.',
            'data'    => $this->formatMany(collect([$this->baseQuery()->find($updated->id)]), $this->actorId())[0],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        if (!TimesheetApproval::canApprove('support')) {
            return $this->forbidden('Unauthorized: you are not allowed to reject claims.');
        }

        $claim = MandaysClaim::find($id);
        if (!$claim) {
            return response()->json(['success' => false, 'message' => 'Claim not found.'], 404);
        }

        $data = $request->validate(['rejection_reason' => 'required|string|max:1000']);

        try {
            $updated = $this->claims->reject($claim, $data['rejection_reason']);
        } catch (MandaysClaimException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $this->notifyOwner($updated, 'mandays_claim_rejected', $data['rejection_reason']);

        return response()->json([
            'success' => true,
            'message' => 'Claim rejected.',
            'data'    => $this->formatMany(collect([$this->baseQuery()->find($updated->id)]), $this->actorId())[0],
        ]);
    }

    /**
     * Export the claims the screen has in view, one row per claim.
     *
     * The screen sends the ids of its filtered (or ticked) rows, so there is no second set of
     * filters to keep in step. Only claims this user may see are written: an approver sees every
     * claim, anyone else only their own, exactly like index().
     *
     * POST /api/mandays-claims/export  { ids: number[], cols?: string[] }
     */
    public function export(Request $request)
    {
        $actorId = $this->actorId();
        if (!$actorId) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:20000',
            'ids.*' => 'integer',
        ]);
        $ids = array_map('intval', $data['ids']);

        $isApprover = TimesheetApproval::canApprove('support');

        $rows = $this->baseQuery()
            ->whereIn('id', $ids)
            ->when(!$isApprover, fn ($q) => $q->where('employee_id', $actorId))
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No claims to export.'], 422);
        }

        // Keep the order the screen showed.
        $order = array_flip($ids);
        $rows  = $rows->sortBy(fn ($c) => $order[$c->id] ?? PHP_INT_MAX)->values();

        $ticketIds = $rows->pluck('ticket_id')->unique()->values()->all();
        $export    = new MandaysClaimExport(
            $rows,
            ConsultantMandaysDetail::approvedQuotas($ticketIds),
            $this->claims->consumedMap($ticketIds)
        );

        return ExportColumns::download(
            $request,
            'mandays_claim',
            $export,
            'CLAIM_MANDAYS_' . now()->timezone('Asia/Jakarta')->format('dmY') . '.xlsx'
        );
    }

    // ── Izin ──────────────────────────────────────────────────────────────────

    private function canCreate(): bool
    {
        return $this->menuAllowed('claim-mandays.create') && TimesheetApproval::canLog('support');
    }

    private function creatorDenied(): ?JsonResponse
    {
        if (!$this->actorId()) {
            return $this->forbidden();
        }
        if (!$this->menuAllowed('claim-mandays.create')) {
            return $this->forbidden('You do not have permission to create claims.');
        }
        if (!TimesheetApproval::canLog('support')) {
            return $this->forbidden('You do not have permission to log Support timesheets.');
        }

        return null;
    }

    private function actorId(): int
    {
        return (int) (session('user')['id'] ?? 0);
    }

    private function forbidden(string $message = 'Unauthorized.'): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 403);
    }

    // ── Format ────────────────────────────────────────────────────────────────

    private function baseQuery()
    {
        return MandaysClaim::with([
            'employee.basicData', 'approver.basicData', 'ticket.customer.basicData', 'timesheets',
        ]);
    }

    private function formatTimesheet(Timesheet $t): array
    {
        return [
            'id'               => $t->id,
            'activity_date'    => ($t->activity_date ?? $t->date)?->format('Y-m-d'),
            'start_time'       => substr((string) $t->start_time, 0, 5),
            'end_time'         => substr((string) $t->end_time, 0, 5),
            'duration_minutes' => (int) $t->duration_minutes,
            'days'             => MandaysClaim::daysFor((int) $t->duration_minutes),
            'description'      => $t->description,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, MandaysClaim>  $claims
     * @return array<int, array<string, mixed>>
     */
    private function formatMany($claims, int $actorId): array
    {
        $ticketIds = $claims->pluck('ticket_id')->unique()->values()->all();
        $quotas    = ConsultantMandaysDetail::approvedQuotas($ticketIds);
        $consumed  = $this->claims->consumedMap($ticketIds);
        $stamp     = fn ($at) => $at?->format('d M Y, H:i');

        return $claims->map(function (MandaysClaim $c) use ($quotas, $consumed, $actorId, $stamp) {
            $key   = $c->ticket_id . '_' . $c->employee_id;
            $quota = $quotas[$key] ?? null;

            return [
                'id'               => $c->id,
                'employee_id'      => $c->employee_id,
                'employee_name'    => $c->employee?->basicData?->full_name ?? "EMP#{$c->employee_id}",
                'is_mine'          => (int) $c->employee_id === $actorId,
                'ticket_id'        => $c->ticket_id,
                'ticket_number'    => $c->ticket?->ticket_number ?? ('#' . $c->ticket_id),
                'ticket_description' => $c->ticket?->description,
                'customer_name'    => $c->ticket?->customer?->basicData?->name_1,
                'submit_date'      => $c->submit_date?->format('Y-m-d'),
                'quota'            => $quota,
                'remaining'        => $quota === null ? null : round($quota - ($consumed[$key] ?? 0), 2),
                'md_consumed'      => (float) $c->md_consumed,
                'total_days'       => MandaysClaimService::totalDays($c->timesheets),
                'notes'            => $c->notes,
                'status'           => $c->status,
                'rejection_reason' => $c->rejection_reason,
                'approver_name'    => $c->approver?->basicData?->full_name,
                'approved_at'      => $stamp($c->approved_at),
                'created_at'       => $stamp($c->created_at),
                'period_year'      => $c->period_year,
                'period_month'     => $c->period_month,
                'timesheets'       => $c->timesheets
                    ->sortBy(fn ($t) => ($t->activity_date ?? $t->date)?->format('Y-m-d') . ' ' . $t->start_time)
                    ->map(fn (Timesheet $t) => $this->formatTimesheet($t))
                    ->values(),
            ];
        })->values()->all();
    }

    // ── Notifikasi ────────────────────────────────────────────────────────────

    private function nameOf(int $employeeId): string
    {
        return Employee::with('basicData')->where('employee_id', $employeeId)->first()?->basicData?->full_name
            ?? "EMP#{$employeeId}";
    }

    /** Beri tahu approver Support bahwa ada klaim menunggu. Gagal kirim tidak boleh membatalkan klaim. */
    private function notifyApprovers(MandaysClaim $claim): void
    {
        try {
            $from   = $this->nameOf((int) $claim->employee_id);
            $ticket = Ticket::find($claim->ticket_id);
            $number = $ticket?->ticket_number ?? $claim->ticket_id;

            foreach (TimesheetApproval::approversFor('support') as $approver) {
                Notification::create([
                    'employee_id'      => $approver->employee_id,
                    'type'             => 'mandays_claim_submitted',
                    'ticket_id'        => $claim->ticket_id,
                    'from_employee_id' => $claim->employee_id,
                    'from_name'        => $from,
                    'preview'          => "Ticket #{$number}: {$from} submitted a Mandays claim of {$claim->md_consumed} MD for approval",
                    'link'             => '/calendar/claim-mandays',
                    'is_read'          => false,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Mandays claim notification to approvers failed: ' . $e->getMessage());
        }
    }

    /** Beri tahu pemilik klaim hasil keputusan. $reason hanya untuk penolakan. */
    private function notifyOwner(MandaysClaim $claim, string $type, ?string $reason = null): void
    {
        try {
            $number = Ticket::find($claim->ticket_id)?->ticket_number ?? $claim->ticket_id;
            $base   = "Your Mandays claim for ticket {$number} ({$claim->md_consumed} MD) was "
                . ($type === 'mandays_claim_approved' ? 'approved.' : 'rejected.');

            Notification::create([
                'employee_id'      => $claim->employee_id,
                'type'             => $type,
                'ticket_id'        => $claim->ticket_id,
                'from_employee_id' => $this->actorId(),
                'from_name'        => $this->nameOf($this->actorId()),
                'preview'          => $reason ? $base . ' Reason: ' . $reason : $base,
                'link'             => '/calendar/claim-mandays',
                'is_read'          => false,
            ]);
        } catch (\Throwable $e) {
            Log::error('Mandays claim notification to owner failed: ' . $e->getMessage());
        }
    }
}
