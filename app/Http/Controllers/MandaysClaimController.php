<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Exceptions\MandaysClaimException;
use App\Exports\MandaysClaimExport;
use App\Exports\MandaysClaimTimesheetSheet;
use App\Exports\MandaysClaimWorkbook;
use App\Exports\SelectedColumnsExport;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\ConsultantMandaysDetail;
use App\Models\Employee;
use App\Models\MandaysClaim;
use App\Models\Notification;
use App\Models\ReportingPeriod;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Services\MandaysClaimService;
use App\Support\ExportColumns;
use App\Support\SessionUser;
use App\Support\TimesheetApproval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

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

        $isApprover = TimesheetApproval::canApprove('support');
        if ((int) $claim->employee_id !== $actorId && !$isApprover) {
            return $this->forbidden('You are not authorised to view this claim.');
        }

        $data = $this->formatMany(collect([$claim]), $actorId)[0];
        // Extra facts for the review, only for the one claim that is open (the list stays light).
        $data['detail'] = $this->detailOf($claim, $isApprover);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * What an approver needs besides the claim itself: the ticket, how the quota is used up, the
     * other claims on the ticket and where each piece of work was done.
     *
     * The other claims of the ticket are those of every employee for an approver, and only the
     * claim owner's own for everyone else, the same rule as the list.
     */
    private function detailOf(MandaysClaim $claim, bool $isApprover): array
    {
        $others = MandaysClaim::with(['employee.basicData', 'timesheets'])
            ->where('ticket_id', $claim->ticket_id)
            ->where('id', '!=', $claim->id)
            ->orderByDesc('id')
            ->get();

        $own      = $others->where('employee_id', $claim->employee_id);
        $quota    = $this->claims->quota((int) $claim->ticket_id, (int) $claim->employee_id);
        $approved = round((float) $own->where('status', 'approved')->sum('md_consumed'), 2);
        $waiting  = round((float) $own->where('status', 'submitted')->sum('md_consumed'), 2);
        $counted  = in_array($claim->status, ['submitted', 'approved'], true);

        return [
            'ticket' => [
                'title'  => $claim->ticket?->description,
                'type'   => $claim->ticket?->ticket_type,
                'status' => $claim->ticket?->status_label,
            ],
            'quota' => [
                'quota'          => $quota,
                'approved_other' => $approved,
                'waiting_other'  => $waiting,
                'this_claim'     => (float) $claim->md_consumed,
                'counted'        => $counted,
                'after'          => $quota === null
                    ? null
                    : round($quota - $approved - $waiting - ($counted ? $claim->md_consumed : 0), 2),
            ],
            'history' => ($isApprover ? $others : $own)->map(fn (MandaysClaim $c) => [
                'id'            => $c->id,
                'employee_name' => $c->employee?->basicData?->full_name ?? "EMP#{$c->employee_id}",
                'submit_date'   => $c->submit_date?->format('Y-m-d'),
                'md_consumed'   => (float) $c->md_consumed,
                'total_days'    => MandaysClaimService::totalDays($c->timesheets),
                'status'        => $c->status,
            ])->values(),
            'timesheets' => $this->newestFirst($claim->timesheets)->map(fn (Timesheet $t) => $this->formatTimesheet($t) + [
                'presence'      => $t->presence,
                'location'      => $t->location,
                'gps_latitude'  => $t->gps_latitude,
                'gps_longitude' => $t->gps_longitude,
                'gps_address'   => $t->gps_address,
                'notes'         => $t->notes,
            ])->values(),
        ];
    }

    private function newestFirst($timesheets)
    {
        return $timesheets->sortByDesc(fn ($t) => ($t->activity_date ?? $t->date)?->format('Y-m-d') . ' ' . $t->start_time);
    }

    /**
     * Bahan form New Claim: per tiket, SEMUA timesheet Support milik karyawan (terbaru dulu)
     * beserta Quota MD dan Remaining. Entri yang tidak bisa diklaim lagi ikut dikirim dengan
     * `claimable` = false dan klaim yang memegangnya, supaya tampil terkunci di form.
     */
    public function claimable(): JsonResponse
    {
        if ($denied = $this->creatorDenied()) {
            return $denied;
        }

        $employeeId = $this->actorId();

        $entries = Timesheet::where('employee_id', $employeeId)
            ->whereNotNull('ticket_id')
            ->whereNull('delivery_projects_id')
            ->where('is_non_project', false)
            // Only what the form shows, newest first, sorted by the database: the whole Support history of an
            // employee is read here, so it must stay light however long it grows.
            ->orderByRaw('COALESCE(activity_date, date) DESC')
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->get(['id', 'ticket_id', 'status', 'date', 'activity_date', 'start_time', 'end_time', 'duration_minutes', 'description']);

        $liveClaims = $this->claims->liveClaimsByTimesheet($entries->pluck('id'));
        $timesheets = $entries->groupBy('ticket_id');

        $ticketIds = $timesheets->keys()->map(fn ($id) => (int) $id)->all();

        $tickets  = Ticket::whereIn('ticket_id', $ticketIds)->with('customer.basicData')->get()->keyBy('ticket_id');
        $quotas   = ConsultantMandaysDetail::approvedQuotas($ticketIds, $employeeId);
        $consumed = $this->claims->consumedMap($ticketIds, [$employeeId]);

        $data = [];
        foreach ($timesheets as $ticketId => $group) {
            $ticket = $tickets->get((int) $ticketId);
            $key    = $ticketId . '_' . $employeeId;
            $quota  = $quotas[$key] ?? null;

            $rows = $group->map(fn (Timesheet $t) => $this->formatTimesheet($t) + [
                'status'       => $t->status,
                'claimable'    => $t->status === 'draft' && !isset($liveClaims[$t->id]),
                'claim_id'     => $liveClaims[$t->id]['id'] ?? null,
                'claim_status' => $liveClaims[$t->id]['status'] ?? null,
            ])->values();
            $claimableCount = $rows->where('claimable', true)->count();

            // Tiket yang sudah dihapus hanya ditampilkan bila masih ada yang bisa diklaim.
            if (!$ticket && $claimableCount === 0) {
                continue;
            }

            $data[] = [
                'ticket_id'     => (int) $ticketId,
                'ticket_number' => $ticket?->ticket_number ?? ('#' . $ticketId),
                'description'   => $ticket?->description,
                'customer_name' => $ticket?->customer?->basicData?->name_1,
                'quota'         => $quota,
                'consumed'      => round($consumed[$key] ?? 0, 2),
                'remaining'     => $quota === null ? null : round($quota - ($consumed[$key] ?? 0), 2),
                'claimable_count' => $claimableCount,
                'timesheets'    => $rows,
            ];
        }

        usort($data, fn ($a, $b) => $b['ticket_id'] <=> $a['ticket_id']);

        return response()->json([
            'success' => true,
            'data'    => $data,
            // A claim made now goes into the period of today (see MandaysClaimService::create).
            'meta'    => ['period' => ReportingPeriod::periodFor(today())],
        ]);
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

        // The field picker narrows the "Claims" sheet; the "Timesheets" sheet is always complete.
        $columns = ExportColumns::fromRequest($request, 'mandays_claim');

        return Excel::download(
            new MandaysClaimWorkbook(
                $columns ? new SelectedColumnsExport($export, $columns) : $export,
                new MandaysClaimTimesheetSheet($rows)
            ),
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
                'timesheets'       => $this->newestFirst($c->timesheets)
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
