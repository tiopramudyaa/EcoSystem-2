<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Exports\TimesheetApprovalExport;
use App\Exports\TimesheetSupportExport;
use App\Exports\TimesheetProjectExport;
use App\Exports\TimesheetOfficeExport;
use App\Exports\TimesheetNonProjectExport;
use App\Models\Timesheet;
use App\Support\ExportColumns;
use App\Support\SessionUser;
use App\Support\TimesheetApproval;
use App\Support\TimesheetTicketScope;
use App\Models\ConsultantMandaysDetail;
use App\Models\MandaysClaim;
use App\Models\DeliveryProject;
use App\Models\DeliveryProjectActivity;
use App\Models\DeliverySupportActivity;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\ReportingPeriod;
use App\Models\Ticket;
use App\Services\HolidayService;
use App\Services\MandaysClaimService;
use App\Services\PeriodService;
use App\Services\TimesheetBackdateService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class TimesheetController extends Controller
{
    use \App\Http\Controllers\Concerns\ChecksMenuAccess;

    public function __construct(private MandaysClaimService $claims) {}

    /**
     * Get submitted timesheets for approval (for Head of Project/Head of Support)
     */
    public function submittedForApproval(Request $request)
    {
        try {
            // Approval is granted per timesheet type in Menu Access (timesheet.approve.*);
            // the list only contains the types this user may approve or reject.
            $approvable = TimesheetApproval::approvableTypes();
            if (empty($approvable)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access'
                ], 403);
            }

            $query = Timesheet::with(['employee.basicData', 'activity.delivery_project', 'delivery_project', 'approver.basicData', 'rejector.basicData', 'ticket.customer.basicData', 'ticket'])
                ->whereIn('status', ['draft', 'submitted', 'approved', 'rejected']);
            TimesheetApproval::constrain($query, $approvable);

            // Filter by date range if provided
            if ($request->has('start_date') && $request->has('end_date')) {
                $query->dateRange($request->start_date, $request->end_date);
            }

            // Filter by status if provided
            if ($request->has('status')) {
                $query->byStatus($request->status);
            }

            // Filter by timesheet type if provided
            if ($request->has('type_filter')) {
                $type = $request->type_filter;
                if ($type === 'support') {
                    $query->whereNotNull('ticket_id');
                } elseif ($type === 'project') {
                    $query->whereNotNull('delivery_projects_id');
                } elseif ($type === 'non_project') {
                    $query->where('is_non_project', true);
                } elseif ($type === 'office') {
                    $query->whereNull('ticket_id')->whereNull('delivery_projects_id')->where('is_non_project', false);
                }
            }

            $rows = $query->orderBy('date', 'desc')
                          ->orderBy('created_at', 'desc')
                          ->get();

            // Support entries are approved through their Mandays claim: point to it.
            $claimIds = $this->liveClaimIds($rows);

            $timesheets = $rows->map(function ($timesheet) use ($claimIds) {
                                    return [
                                        'id' => $timesheet->id,
                                        'employee_id' => $timesheet->employee_id,
                                        'employee_name' => trim($timesheet->employee?->basicData?->first_name . ' ' . $timesheet->employee?->basicData?->last_name),
                                        'date' => $timesheet->date?->format('Y-m-d'),
                                        'activity_date' => $timesheet->activity_date?->format('Y-m-d'),
                                        'start_time' => $timesheet->start_time,
                                        'end_time' => $timesheet->end_time,
                                        'duration_minutes' => $timesheet->duration_minutes,
                                        'duration_hours' => round($timesheet->duration_minutes / 60, 2),
                                        'description' => $timesheet->description,
                                        'notes' => $timesheet->notes,
                                        'activity_type' => $timesheet->activity_type,
                                        'ticket_id' => $timesheet->ticket_id,
                                        'ticket_number' => $timesheet->ticket?->ticket_number,
                                        'ticket_description' => $timesheet->ticket?->description,
                                        'customer_name' => $timesheet->ticket?->customer?->basicData?->name_1,
                                        'ticket_type' => $timesheet->ticket?->ticket_type,
                                        'claim_id' => $claimIds[$timesheet->id] ?? null,
                                        'md_consumed' => $timesheet->md_consumed,
                                        'presence' => $timesheet->presence,
                                        'location' => $timesheet->location,
                                        'gps_latitude' => $timesheet->gps_latitude,
                                        'gps_longitude' => $timesheet->gps_longitude,
                                        'gps_accuracy' => $timesheet->gps_accuracy,
                                        'gps_address' => $timesheet->gps_address,
                                        'is_without_activity' => (bool) $timesheet->is_without_activity,
                                        'is_non_project' => (bool) $timesheet->is_non_project,
                                        'delivery_projects_id' => $timesheet->delivery_projects_id,
                                        'activity_id' => $timesheet->activity_id,
                                        'activity_name' => $timesheet->activity?->name,
                                        'project_name' => $timesheet->activity?->delivery_project?->name ?? $timesheet->delivery_project?->name,
                                        'project_latitude' => $timesheet->delivery_project?->location_latitude,
                                        'project_longitude' => $timesheet->delivery_project?->location_longitude,
                                        'status' => $timesheet->status,
                                        'is_billable' => $timesheet->is_billable,
                                        'rejection_reason' => $timesheet->rejection_reason,
                                        'approved_by' => $timesheet->approved_by,
                                        'approver_name' => trim($timesheet->approver?->basicData?->first_name . ' ' . $timesheet->approver?->basicData?->last_name),
                                        'approved_at' => $timesheet->approved_at?->format('Y-m-d H:i:s'),
                                        'rejector_name' => trim($timesheet->rejector?->basicData?->first_name . ' ' . $timesheet->rejector?->basicData?->last_name),
                                        'rejected_at' => $timesheet->rejected_at?->format('Y-m-d H:i:s'),
                                        'created_at' => $timesheet->created_at?->format('Y-m-d H:i:s'),
                                        'period_year'  => $timesheet->period_year,
                                        'period_month' => $timesheet->period_month,
                                    ];
                                });

            return response()->json([
                'success' => true,
                'data' => $timesheets,
                'message' => 'Submitted timesheets retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving submitted timesheets: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve submitted timesheets'
            ], 500);
        }
    }

    /**
     * Export timesheets to Excel (Head & above).
     *
     * Exports exactly the rows the caller currently has on screen - the frontend
     * sends the ids of its already-filtered/sorted table (`filteredTimesheets`),
     * so there is no separate filtering logic to keep in sync with the table's
     * column filters, stat-card status, date range, sort, etc. `type_filter`
     * only decides which column layout to use (it mirrors whichever type tab is
     * active), not which rows to include - that's already been decided by `ids`.
     *
     * POST /api/timesheets/export  { ids: number[], type_filter: '' | 'support' | 'project' | 'office' }
     */
    public function exportToExcel(Request $request)
    {
        // Menu Access: Timesheets > Export Timesheet decides who may export at all.
        abort_unless($this->menuAllowed('timesheet.export'), 403);

        // Same permission as the approval list: only types the user may approve are exported.
        $approvable = TimesheetApproval::approvableTypes();
        if (empty($approvable)) {
            abort(403);
        }

        $ids = array_map('intval', (array) $request->input('ids', []));
        // The table is paged, so the screen sends its filters instead of every id: resolve them here,
        // in the order the screen shows (the export below still keeps only what this user may approve).
        if (empty($ids) && is_array($list = $request->input('list'))) {
            $ids = $this->orderList($this->applyListFilters($this->visibleTimesheets($list), $list), $list)
                ->limit(20000)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        // A date range sent by the caller picks its own rows, independent of what the table shows.
        if ($request->has('range')) {
            $ids = $this->rangeExportIds($request, $approvable);
        }
        if (empty($ids)) {
            abort(422, 'No timesheets to export.');
        }

        $type = $request->input('type_filter', '');

        // Ribuan baris + relasinya dimuat sebelum file dibuat: longgarkan batas
        // memori/waktu sejak awal, bukan baru di ExportColumns::download().
        ExportColumns::allowLargeExport();

        $rowsQuery = Timesheet::with(['employee.basicData', 'ticket.customer.basicData', 'activity.delivery_project', 'delivery_project', 'approver.basicData'])
            ->whereIn('id', $ids)
            ->whereNull('deleted_at');
        $rows = TimesheetApproval::constrain($rowsQuery, $approvable)->get();

        // whereIn() doesn't preserve order - reorder to match the on-screen
        // sort/order the frontend sent.
        $order = array_flip($ids);
        $rows  = $rows->sortBy(fn ($r) => $order[$r->id] ?? PHP_INT_MAX)->values();
        $this->attachReimbursementNumbers($rows);

        $filename = 'TIMESHEET_' . now()->timezone('Asia/Jakarta')->format('dmY') . '.xlsx';

        if ($type === 'support') {
            $ticketIds = $rows->pluck('ticket_id')->filter()->unique()->values();

            // Per-employee quota MD - same batch lookup used by index()/submittedForApproval().
            $jatahMap = [];
            if ($ticketIds->isNotEmpty()) {
                $jatahMap = ConsultantMandaysDetail::approvedQuotas($ticketIds);
            }

            $deliveryMap = DeliverySupportActivity::with(['deliverySupport.client.basicData'])
                ->whereIn('ticket_id', $ticketIds)
                ->whereNotNull('ticket_id')
                ->get()
                ->keyBy('ticket_id')
                ->map(function ($activity) {
                    $ds = $activity->deliverySupport;
                    if (!$ds) {
                        return null;
                    }
                    $clientName = $ds->client?->basicData?->name_1;
                    return trim($ds->name . ($clientName ? " ({$clientName})" : '') . ($ds->type ? ", {$ds->type}" : ''));
                });

            return ExportColumns::download($request, 'timesheet_support', new TimesheetSupportExport($rows, $jatahMap, $deliveryMap, $this->claims->claimShares($rows->pluck('id'))), $filename);
        }

        if ($type === 'project') {
            return ExportColumns::download($request, 'timesheet_project', new TimesheetProjectExport($rows), $filename);
        }

        if ($type === 'non_project') {
            return ExportColumns::download($request, 'timesheet_non_project', new TimesheetNonProjectExport($rows), $filename);
        }

        if ($type === 'office') {
            return ExportColumns::download($request, 'timesheet_office', new TimesheetOfficeExport($rows), $filename);
        }

        return ExportColumns::download($request, 'timesheet_all', new TimesheetApprovalExport($rows, $this->claims->claimShares($rows->pluck('id'))), $filename);
    }

    /**
     * Print / PDF of the timesheets on screen, for everyone who holds Menu Access > Timesheets >
     * Export Timesheet. The rows are always limited to what the user may see in the list (their own,
     * plus the types they may approve), so the PDF can never show more than the table does.
     *
     * POST /api/timesheets/print  { list: {...screen filters} } | { ids: number[] }
     */
    public function printPdf(Request $request)
    {
        abort_unless($this->menuAllowed('timesheet.export'), 403);

        $ids = array_map('intval', (array) $request->input('ids', []));
        if (empty($ids) && is_array($list = $request->input('list'))) {
            $ids = $this->orderList($this->applyListFilters($this->visibleTimesheets($list), $list), $list)
                ->limit(self::PRINT_MAX)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $ids = array_slice($ids, 0, self::PRINT_MAX);
        if (empty($ids)) {
            abort(422, 'No timesheets to print.');
        }

        $rows = $this->visibleTimesheets([])
            ->with(['delivery_project:id,name,io_number'])
            ->whereIn('id', $ids)
            ->whereNull('deleted_at')
            ->get();
        $order = array_flip($ids);
        $rows  = $rows->sortBy(fn ($r) => $order[$r->id] ?? PHP_INT_MAX)->values();
        if ($rows->isEmpty()) {
            abort(422, 'No timesheets to print.');
        }

        // One person per printout: the screen only offers Print / PDF for a single employee's list.
        if ($rows->pluck('employee_id')->unique()->count() > 1) {
            abort(422, 'Print / PDF is for one employee at a time. Filter the list by Employee first.');
        }

        $sessionUser = SessionUser::fromSession(session('user'));
        $me          = $sessionUser ? Employee::with('basicData')->find($sessionUser->id) : null;
        $dates       = $rows->map(fn ($r) => ($r->activity_date ?? $r->date)?->format('Y-m-d'))->filter()->sort()->values();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('calendar.timesheets-pdf', [
            'rows'       => $rows,
            'multi'      => $rows->pluck('employee_id')->unique()->count() > 1,
            'totalMins'  => (int) $rows->sum(fn ($r) => (int) $r->duration_minutes),
            'from'       => $dates->first(),
            'to'         => $dates->last(),
            'printedBy'  => trim(($me?->basicData?->first_name ?? '') . ' ' . ($me?->basicData?->last_name ?? '')),
            'printedAt'  => now()->timezone('Asia/Jakarta'),
            'truncated'  => count($ids) >= self::PRINT_MAX,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('TIMESHEET_' . now()->timezone('Asia/Jakarta')->format('dmY') . '.pdf');
    }

    private const PRINT_MAX = 2000;

    /**
     * Check-in / check-out of the signed-in employee on one date, to prefill the timesheet form's
     * Start and End time. Both stay editable on the form; this only suggests them.
     *
     * GET /api/timesheets/attendance-hint?date=YYYY-MM-DD
     * state: found | incomplete (no check-out yet) | missing | future
     */
    public function attendanceHint(Request $request)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        $sessionUser = SessionUser::fromSession(session('user'));
        $date        = Carbon::parse($data['date'])->startOfDay();

        if (!$sessionUser) {
            return response()->json(['success' => false, 'message' => 'Not signed in.'], 401);
        }
        if ($date->greaterThan(now()->startOfDay())) {
            return response()->json(['success' => true, 'data' => ['state' => 'future']]);
        }

        $record = \App\Models\Attendance\AttendanceRecord::where('employee_id', $sessionUser->id)
            ->whereDate('attendance_date', $date->toDateString())
            ->first();

        $in  = $record?->check_in_at?->format('H:i');
        $out = $record?->check_out_at?->format('H:i');

        // A check-out that is not after the check-in (for example a shift across midnight) cannot fill
        // a same-day Start/End pair, so it counts as incomplete.
        $state = !$record || !$in ? 'missing' : (($out && $out > $in) ? 'found' : 'incomplete');

        return response()->json(['success' => true, 'data' => [
            'state'     => $state,
            'check_in'  => $in,
            'check_out' => $out,
        ]]);
    }

    /**
     * Rows for a date range (Submit Date), limited to what the user may approve.
     *
     * @param  string[]  $approvable
     * @return int[]
     */
    private function rangeExportIds(Request $request, array $approvable): array
    {
        $range = $request->validate([
            'range.from'        => ['required', 'date'],
            'range.to'          => ['required', 'date', 'after_or_equal:range.from'],
            'range.status'      => ['nullable', 'in:draft,submitted,approved,rejected'],
            'range.project_id'  => ['nullable', 'integer'],
            'range.employee_id' => ['nullable', 'integer'],
            'type_filter'       => ['nullable', 'in:project,non_project,support,office'],
        ])['range'];

        $from = Carbon::parse($range['from'])->startOfDay();
        $to   = Carbon::parse($range['to'])->startOfDay();
        abort_if($from->diffInDays($to) > 366, 422, 'Choose a range of at most one year.');

        $query = TimesheetApproval::constrain(Timesheet::query(), $approvable)
            // Tanpa fungsi DATE() pada kolom, supaya indeks tanggal terpakai.
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<', $to->copy()->addDay()->toDateString());
        $this->applyListFilters($query, ['f_type' => (string) $request->input('type_filter'), 'f_status' => $range['status'] ?? '']);

        if (!empty($range['project_id'])) {
            $query->where('delivery_projects_id', (int) $range['project_id']);
        }
        if (!empty($range['employee_id'])) {
            $query->where('employee_id', (int) $range['employee_id']);
        }

        $ids = $query->orderBy('date')->orderBy('employee_id')->orderBy('start_time')->orderBy('id')
            ->limit(20001)->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_if(count($ids) > 20000, 422, 'Too many rows. Choose a shorter range or add a filter.');

        return $ids;
    }

    /** "Reimbursement No." column: the document that currently holds each entry, if any. */
    private function attachReimbursementNumbers(\Illuminate\Support\Collection $rows): void
    {
        if ($rows->isEmpty() || !\Illuminate\Support\Facades\Schema::hasTable('reimbursement_timesheet_links')) {
            return;
        }

        $numbers = $rows->pluck('id')->chunk(1000)->flatMap(fn ($chunk) => DB::table('reimbursement_timesheet_links as l')
            ->join('reimbursement_requests as r', 'r.id', '=', 'l.reimbursement_request_id')
            ->whereIn('l.active_timesheet_id', $chunk->all())
            ->get(['l.active_timesheet_id as id', 'r.request_no']))
            ->pluck('request_no', 'id');

        foreach ($rows as $row) {
            $row->reimbursement_no = $numbers->get($row->id);
        }
    }

    /**
     * Get remaining MD quota for a ticket for the current user.
     * GET /api/timesheets/remaining-md?ticket_id=X
     */
    public function remainingMd(Request $request)
    {
        $data       = $request->validate(['ticket_id' => 'required|integer']);
        $ticketId   = (int) $data['ticket_id'];
        $sessionUser = session('user');
        $employeeId  = $sessionUser['id'] ?? null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        // Quota = this employee's approved_mandays + approved_additional on the ticket
        // (a proposal sent back to draft keeps what Head already approved). Consumed = MD of
        // Mandays claims that are waiting or approved; a rejected claim returns its MD.
        $quota     = $this->claims->quota($ticketId, (int) $employeeId);
        $consumed  = $this->claims->consumed($ticketId, (int) $employeeId);
        $remaining = $quota !== null ? round($quota - $consumed, 2) : null;

        return response()->json([
            'success' => true,
            'data'    => [
                'ticket_id'  => $ticketId,
                'quota'      => $quota,
                'consumed'   => round($consumed, 2),
                'remaining'  => $remaining,
                'employee_id' => $employeeId,
            ],
        ]);
    }

    /**
     * Get the current user's approved (not expired) late exception requests.
     * GET /api/timesheets/my-late-exceptions
     */
    public function myLateExceptions()
    {
        $sessionUser = session('user');
        $employeeId  = $sessionUser['id'] ?? null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $requests = \App\Models\PeriodLateExceptionRequest::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('expires_at', '>', now())
            ->with('period')
            ->get()
            ->map(fn($r) => [
                'id'           => $r->id,
                'domain'       => $r->domain,
                'period_id'    => $r->period_id,
                'period_year'  => $r->period?->year,
                'period_month' => $r->period?->month,
                'period_label' => $r->period?->getLabel(),
                'period_start' => $r->period?->start_date?->format('Y-m-d'),
                'period_end'   => $r->period?->end_date?->format('Y-m-d'),
                'expires_at'   => $r->expires_at?->format('d M Y, H:i'),
            ]);

        return response()->json(['success' => true, 'data' => $requests]);
    }

    /**
     * Return all periods valid for timesheet input for the current user:
     *   - Current period (if open for the user's domain)
     *   - Previous period (if open for the user's domain)
     *   - Approved late exception periods (access not expired)
     * GET /api/timesheets/valid-periods
     */
    public function validPeriods()
    {
        $sessionUser = session('user');
        $employeeId  = $sessionUser['id'] ?? null;
        $roleId      = isset($sessionUser['role']['id']) ? (int) $sessionUser['role']['id'] : null;

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        /** @var PeriodService $svc */
        $svc    = app(PeriodService::class);
        $domain = $svc->getDomainForEmployee((int) $employeeId);

        // Roles without a domain (Admin, RPMO, etc.) - return just the current active period
        if ($domain === null) {
            $active = ReportingPeriod::getActive();
            return response()->json([
                'success' => true,
                'data'    => [
                    'active_window'      => $active ? [[
                        'id'           => $active->id,
                        'label'        => $active->getLabel(),
                        'start_date'   => $active->start_date?->format('Y-m-d'),
                        'end_date'     => $active->end_date?->format('Y-m-d'),
                        'global_status'=> $active->global_status,
                        'type'         => 'current',
                    ]] : [],
                    'late_exceptions'    => [],
                ],
            ]);
        }

        // Active window periods
        $windowPeriods = $svc->getActiveWindowPeriods();
        $now           = now();
        $curCoords     = ReportingPeriod::periodFor($now);

        $activeWindow = collect($windowPeriods)->map(function ($p) use ($curCoords, $domain) {
            $isCurrent = $p->year == $curCoords['year'] && $p->month == $curCoords['month'];
            return [
                'id'            => $p->id,
                'label'         => $p->getLabel(),
                'start_date'    => $p->start_date?->format('Y-m-d'),
                'end_date'      => $p->end_date?->format('Y-m-d'),
                'global_status' => $p->global_status,
                'domain_status' => $p->domainStatus($domain),
                'type'          => $isCurrent ? 'current' : 'previous',
            ];
        })->values();

        // Approved unexpired late exception requests
        $lateExceptions = \App\Models\PeriodLateExceptionRequest::where('employee_id', $employeeId)
            ->where('domain', $domain)
            ->where('status', 'approved')
            ->where('expires_at', '>', $now)
            ->with('period')
            ->get()
            ->map(fn($r) => [
                'id'           => $r->id,
                'period_id'    => $r->period_id,
                'label'        => $r->period?->getLabel(),
                'start_date'   => $r->period?->start_date?->format('Y-m-d'),
                'end_date'     => $r->period?->end_date?->format('Y-m-d'),
                'expires_at'     => $r->expires_at?->setTimezone(config('app.timezone'))->format('d M Y, H:i'),
                'expires_at_iso' => $r->expires_at?->setTimezone(config('app.timezone'))->toIso8601String(),
                'type'         => 'late_exception',
            ]);

        return response()->json([
            'success' => true,
            'data'    => [
                'active_window'   => $activeWindow,
                'late_exceptions' => $lateExceptions,
            ],
        ]);
    }

    /**
     * Get all timesheets (API)
     *
     * Without `page` the whole visible list comes back (the original contract). With `page` the
     * list is served one page at a time and every filter the Timesheet table offers is applied
     * here (see pagedIndex), so the cost of a request no longer grows with the table.
     */
    public function index(Request $request)
    {
        try {
            $query = $this->visibleTimesheets($request->all());

            if ($request->has('page')) {
                return $this->pagedIndex($query, $request->all());
            }

            $rows = $query->orderBy('date', 'desc')
                          ->orderBy('created_at', 'desc')
                          ->get();

            // Support entries are claimed through Claim Mandays: point to the live claim.
            $claimIds = $this->liveClaimIds($rows);
            $returned = $this->returnedClaims($rows);

            $timesheets = $rows->map(fn ($t) => $this->listRow($t, $claimIds, $returned));

            return response()->json([
                'success' => true,
                'data' => $timesheets,
                'message' => 'Timesheets retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving timesheets: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve timesheets'
            ], 500);
        }
    }

    /**
     * The timesheets the current user may see, narrowed by the request filters that always applied
     * (employee_id, start_date + end_date, status, delivery_projects_id). Not ordered.
     */
    private function visibleTimesheets(array $in): \Illuminate\Database\Eloquent\Builder
    {
        $sessionUser       = SessionUser::fromSession(session('user'));
        $currentEmployeeId = $sessionUser->id;
        $roleIds           = $sessionUser->role_ids;

        // Load employee, activity, and ticket (with customer) relationships
        $query = Timesheet::with(['employee.basicData', 'activity', 'delivery_project:id,name,location_latitude,location_longitude', 'ticket.customer.basicData']);

        // ── Visibility filter ─────────────────────────────────────────────
        // Admin sees everything. Others see own timesheets + additional scope per role:
        //   Head of Support  → also sees all support timesheets (ticket_id IS NOT NULL)
        //   Head of Project  → also sees all project timesheets (delivery_projects_id IS NOT NULL)
        //   RPMO             → also sees all office timesheets (both NULL)
        // Multi-role: scopes are additive (union of all roles' access).
        if (!$sessionUser->hasRole(RoleId::EC_ADMINISTRATOR->value)) {
            $query->where(function ($q) use ($currentEmployeeId, $roleIds) {
                $q->where('employee_id', $currentEmployeeId);

                // Also every row of the types this user may approve (Menu Access: timesheet.approve.*)
                $approvable = TimesheetApproval::approvableTypes();
                if (!empty($approvable)) {
                    $q->orWhere(fn ($inner) => TimesheetApproval::constrain($inner, $approvable));
                }
            });
        }

        // Filter by employee if provided (override, for admin use)
        if (array_key_exists('employee_id', $in)) {
            $query->forEmployee($in['employee_id']);
        }

        // Filter by date range if provided
        if (array_key_exists('start_date', $in) && array_key_exists('end_date', $in)) {
            $query->dateRange($in['start_date'], $in['end_date']);
        }

        // Filter by status if provided
        if (array_key_exists('status', $in)) {
            $query->byStatus($in['status']);
        }

        // Filter by project if provided (column still exists in DB)
        if (array_key_exists('delivery_projects_id', $in)) {
            $query->forProject($in['delivery_projects_id']);
        }

        return $query;
    }

    private const PAGE_MAX = 500;
    private const STATUSES = ['draft', 'submitted', 'approved', 'rejected'];

    /**
     * One page of the Timesheet table. `$base` is the visible list (visibleTimesheets). The screen's
     * own filters arrive as `f_*` fields and are applied here exactly as the screen used to apply
     * them to the full list:
     *   f_type (project|non_project|support|office), f_card_status, f_status, f_employee,
     *   f_activity, f_ticket, f_project, f_customer, f_period (YYYY-M), f_ticket_type
     *   (internal|non_internal), f_date_from, f_date_to, sort (date|employee), dir (asc|desc).
     * Stat-card counts and the Period options are over `$base` (not over the page or the filters),
     * the same set the screen counted before.
     */
    private function pagedIndex($base, array $in)
    {
        $perPage = min(max((int) ($in['per_page'] ?? 200), 1), self::PAGE_MAX);
        $page    = max((int) $in['page'], 1);

        $counts = fn ($q) => $q->reorder()->toBase()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $shape  = function ($byStatus) {
            $out = ['total' => (int) collect($byStatus)->sum()];
            foreach (self::STATUSES as $s) {
                $out[$s] = (int) ($byStatus[$s] ?? 0);
            }
            return $out;
        };
        $stats = [
            'all'     => $shape($counts(clone $base)),
            'support' => $shape($counts($this->whereSupportEntry(clone $base))),
        ];

        $periods = $this->whereLiveClaim(clone $base)->reorder()->toBase()
            ->whereNotNull('period_year')->whereNotNull('period_month')
            ->select('period_year', 'period_month')->distinct()
            ->orderByDesc('period_year')->orderByDesc('period_month')->get()
            ->map(fn ($r) => ['year' => (int) $r->period_year, 'month' => (int) $r->period_month])->all();

        $query = $this->applyListFilters(clone $base, $in);
        $total = (clone $query)->reorder()->toBase()->count();
        $last  = max((int) ceil($total / $perPage), 1);
        $page  = min($page, $last);

        $rows = $this->orderList($query, $in)->forPage($page, $perPage)->get();

        $claimIds = $this->liveClaimIds($rows);
        $returned = $this->returnedClaims($rows);

        return response()->json([
            'success' => true,
            'data'    => $rows->map(fn ($t) => $this->listRow($t, $claimIds, $returned))->values(),
            'meta'    => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $last],
            'stats'   => $stats,
            'periods' => $periods,
            'message' => 'Timesheets retrieved successfully',
        ]);
    }

    /** The screen's sort: by date or employee name, newest entry first within a tie. */
    private function orderList($query, array $in)
    {
        $dir = ($in['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $table = (new Timesheet)->getTable();
        // Only these keys are accepted, so a typed value never reaches the SQL.
        switch ($in['sort'] ?? 'date') {
            case 'employee':
                $query->orderByRaw('(select ' . $this->nameSql() . ' from employee_basic_data where employee_basic_data.employee_id = ' . $table . '.employee_id limit 1) ' . $dir);
                break;
            case 'kind':
                $query->orderByRaw("CASE WHEN {$table}.is_non_project = 1 THEN 'non_project' WHEN {$table}.delivery_projects_id IS NOT NULL THEN 'project' WHEN {$table}.ticket_id IS NOT NULL THEN 'support' ELSE 'office' END {$dir}");
                break;
            case 'time':
                $query->orderBy('start_time', $dir);
                break;
            case 'duration':
                $query->orderBy('duration_minutes', $dir);
                break;
            case 'project':
                $query->orderByRaw("LOWER(COALESCE((select name from delivery_projects where delivery_projects.id = {$table}.delivery_projects_id), (select ticket_number from ticket where ticket.ticket_id = {$table}.ticket_id), '')) {$dir}");
                break;
            case 'activity':
                $query->orderByRaw("LOWER(COALESCE({$table}.presence, '')) {$dir}")->orderByRaw("LOWER(COALESCE({$table}.location, '')) {$dir}");
                break;
            case 'description':
                $query->orderByRaw("LOWER(COALESCE({$table}.description, '')) {$dir}");
                break;
            case 'status':
                $query->orderBy('status', $dir);
                break;
            default:
                $query->orderBy('date', $dir);
        }

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }

    /** Employee name as the screen shows it (first + last name, trimmed), as a SQL expression. */
    private function nameSql(): string
    {
        $join = DB::getDriverName() === 'sqlite'
            ? "COALESCE(first_name, '') || ' ' || COALESCE(last_name, '')"
            : "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))";

        return 'LOWER(TRIM(' . $join . '))';
    }

    /** "contains, ignoring case" pattern for a typed filter, with LIKE wildcards escaped (escape char !). */
    private function likeTerm(mixed $value): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim((string) $value))) . '%';
    }

    /** A Support entry as the stat cards count it: a ticket entry that is neither Project nor Non Project. */
    private function whereSupportEntry($q)
    {
        return $q->whereNotNull('ticket_id')->whereNull('delivery_projects_id')
            ->where(fn ($n) => $n->whereNull('is_non_project')->orWhere('is_non_project', false));
    }

    /** Ticket entries that already sit in a submitted or approved claim (what liveClaimIds() finds). */
    private function whereLiveClaim($q)
    {
        $table = (new Timesheet)->getTable();

        return $q->whereNotNull('ticket_id')->where('status', '!=', 'draft')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('mandays_claim_timesheets as mct')
                ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
                ->whereColumn('mct.timesheet_id', $table . '.id')
                ->whereIn('mc.status', ['submitted', 'approved'])
                ->whereNull('mc.deleted_at'));
    }

    private function applyListFilters($q, array $in)
    {
        $filled = fn (string $key) => isset($in[$key]) && trim((string) $in[$key]) !== '';

        // Type tab
        match ($in['f_type'] ?? '') {
            'project'     => $q->whereNotNull('delivery_projects_id'),
            'non_project' => $q->where('is_non_project', true),
            'support'     => $q->whereNull('delivery_projects_id')->whereNotNull('ticket_id'),
            'office'      => $q->whereNull('delivery_projects_id')->whereNull('ticket_id')
                                ->where(fn ($n) => $n->whereNull('is_non_project')->orWhere('is_non_project', false)),
            default       => null,
        };

        // Stat card, and the Status column (both may be set; both must hold)
        foreach (['f_card_status', 'f_status'] as $key) {
            if ($filled($key)) {
                $q->where('status', (string) $in[$key]);
            }
        }

        if ($filled('f_employee')) {
            $term = $this->likeTerm($in['f_employee']);
            $q->whereHas('employee.basicData', fn ($b) => $b->whereRaw($this->nameSql() . " LIKE ? ESCAPE '!'", [$term]));
        }
        if ($filled('f_activity')) {
            $term = $this->likeTerm($in['f_activity']);
            // "on site" is stored as onsite, so the spaces are dropped for the presence column.
            $compact = $this->likeTerm(str_replace(' ', '', (string) $in['f_activity']));
            $claimNo = preg_match('/^\s*clm-?(\d+)\s*$/i', (string) $in['f_activity'], $cm) ? (int) $cm[1] : null;
            $table   = (new Timesheet)->getTable();
            $q->where(function ($n) use ($term, $compact, $claimNo, $table) {
                $n->whereRaw("LOWER(COALESCE(activity_type, '')) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(COALESCE(presence, '')) LIKE ? ESCAPE '!'", [$compact])
                    ->orWhereRaw("LOWER(COALESCE(location, '')) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("LOWER(COALESCE(gps_address, '')) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('activity', fn ($a) => $a->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$term]));
                if ($claimNo !== null) {
                    $n->orWhereExists(fn ($s) => $s->selectRaw('1')->from('mandays_claim_timesheets as mct')
                        ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
                        ->whereColumn('mct.timesheet_id', $table . '.id')
                        ->where('mc.id', $claimNo)->whereIn('mc.status', ['submitted', 'approved'])->whereNull('mc.deleted_at'));
                }
            });
        }
        if ($filled('f_ticket')) {
            $term = $this->likeTerm($in['f_ticket']);
            // The Project/Ticket column shows the ticket number and its customer, or the project name.
            $q->where(fn ($n) => $n->whereHas('ticket', fn ($t) => $t->whereRaw("LOWER(COALESCE(ticket_number, '')) LIKE ? ESCAPE '!'", [$term]))
                ->orWhereHas('delivery_project', fn ($p) => $p->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$term]))
                ->orWhereHas('ticket.customer.basicData', fn ($c) => $c->whereRaw("LOWER(COALESCE(name_1, '')) LIKE ? ESCAPE '!'", [$term])));
        }
        if ($filled('f_project')) {
            $term = $this->likeTerm($in['f_project']);
            $q->whereHas('delivery_project', fn ($p) => $p->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$term]));
        }
        if ($filled('f_customer')) {
            $term = $this->likeTerm($in['f_customer']);
            $q->whereHas('ticket.customer.basicData', fn ($c) => $c->whereRaw("LOWER(COALESCE(name_1, '')) LIKE ? ESCAPE '!'", [$term]));
        }
        // Header filters: Type, Time, Duration (hours) and Description.
        match ($in['f_kind'] ?? '') {
            'project'     => $q->whereNotNull('delivery_projects_id'),
            'non_project' => $q->where('is_non_project', true),
            'support'     => $q->whereNull('delivery_projects_id')->whereNotNull('ticket_id'),
            'office'      => $q->whereNull('delivery_projects_id')->whereNull('ticket_id')
                                ->where(fn ($n) => $n->whereNull('is_non_project')->orWhere('is_non_project', false)),
            default       => null,
        };
        if ($filled('f_time')) {
            // "09:00" matches a start or an end time; "09:00 - 10:00" matches both sides.
            $parts = array_values(array_filter(array_map('trim', preg_split('/\s*-\s*/', (string) $in['f_time']))));
            if (count($parts) >= 2) {
                $q->whereRaw("COALESCE(start_time, '') LIKE ? ESCAPE '!'", [$this->likeTerm($parts[0])])
                  ->whereRaw("COALESCE(end_time, '') LIKE ? ESCAPE '!'", [$this->likeTerm($parts[1])]);
            } elseif ($parts) {
                $term = $this->likeTerm($parts[0]);
                $q->where(fn ($n) => $n->whereRaw("COALESCE(start_time, '') LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("COALESCE(end_time, '') LIKE ? ESCAPE '!'", [$term]));
            }
        }
        foreach (['f_dur_min' => '>=', 'f_dur_max' => '<='] as $key => $op) {
            if ($filled($key) && is_numeric($in[$key])) {
                $q->where('duration_minutes', $op, (int) round((float) $in[$key] * 60));
            }
        }
        if ($filled('f_desc')) {
            $q->whereRaw("LOWER(COALESCE(description, '')) LIKE ? ESCAPE '!'", [$this->likeTerm($in['f_desc'])]);
        }

        if ($filled('f_period') && preg_match('/^(\d{4})-(\d{1,2})$/', (string) $in['f_period'], $m)) {
            $this->whereLiveClaim($q)->where('period_year', (int) $m[1])->where('period_month', (int) $m[2]);
        } elseif ($filled('f_period')) {
            $q->whereRaw('1 = 0');
        }
        if ($filled('f_ticket_type')) {
            $q->whereNotNull('ticket_id');
            $internal = fn ($t) => $t->where('ticket_type', 'Internal');
            $in['f_ticket_type'] === 'internal' ? $q->whereHas('ticket', $internal) : $q->whereDoesntHave('ticket', $internal);
        }
        if ($filled('f_date_from')) {
            $q->whereDate('date', '>=', (string) $in['f_date_from']);
        }
        if ($filled('f_date_to')) {
            $q->whereDate('date', '<=', (string) $in['f_date_to']);
        }

        return $q;
    }

    /** One timesheet as the list returns it. */
    private function listRow($t, array $claimIds, array $returned): array
    {
        return [
            'id'                   => $t->id,
            'employee_id'          => $t->employee_id,
            'employee_name'        => trim(($t->employee?->basicData?->first_name ?? '') . ' ' . ($t->employee?->basicData?->last_name ?? '')),
            'delivery_projects_id' => $t->delivery_projects_id,
            'ticket_id'            => $t->ticket_id,
            'ticket_number'        => $t->ticket?->ticket_number,
            'ticket_description'   => $t->ticket?->description,
            'customer_name'        => $t->ticket?->customer?->basicData?->name_1,
            'ticket_type'          => $t->ticket?->ticket_type,
            'claim_id'             => $claimIds[$t->id] ?? null,
            'returned_claim_id'    => $returned[$t->id]['id'] ?? null,
            'returned_reason'      => $returned[$t->id]['reason'] ?? null,
            'activity_id'          => $t->activity_id,
            'activity'             => $t->activity ? ['id' => $t->activity->id, 'name' => $t->activity->name] : null,
            'date'                 => $t->date?->format('Y-m-d'),
            'activity_date'        => $t->activity_date?->format('Y-m-d'),
            'start_time'           => $t->start_time,
            'end_time'             => $t->end_time,
            'duration_minutes'     => $t->duration_minutes,
            'description'          => $t->description,
            'notes'                => $t->notes,
            'activity_type'        => $t->activity_type,
            'status'               => $t->status,
            'rejection_reason'     => $t->rejection_reason,
            'is_billable'          => $t->is_billable,
            'presence'             => $t->presence,
            'location'             => $t->location,
            'gps_latitude'         => $t->gps_latitude,
            'gps_longitude'        => $t->gps_longitude,
            'gps_accuracy'         => $t->gps_accuracy,
            'gps_address'          => $t->gps_address,
            'is_without_activity'  => (bool) $t->is_without_activity,
            'is_non_project'       => (bool) $t->is_non_project,
            'project_name'         => $t->delivery_project?->name,
            'project_latitude'     => $t->delivery_project?->location_latitude,
            'project_longitude'    => $t->delivery_project?->location_longitude,
            'md_consumed'          => $t->md_consumed,
            'approved_by'          => $t->approved_by,
            'approved_at'          => $t->approved_at?->format('Y-m-d H:i:s'),
            'created_at'           => $t->created_at?->format('Y-m-d H:i:s'),
            'period_year'          => $t->period_year,
            'period_month'         => $t->period_month,
            'is_backdated'         => $t->backdate_request_id !== null,
        ];
    }

    /**
     * Get single timesheet (API)
     */
    public function show($id)
    {
        try {
            $timesheet = Timesheet::with(['employee', 'activity'])->findOrFail($id);

            // Same rule as the list (Menu Access): your own entries, plus the types you may approve.
            if (!$this->visibleTimesheets([])->whereKey($timesheet->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorised to view this timesheet.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'data'    => $timesheet,
                'message' => 'Timesheet retrieved successfully',
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving timesheet: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Timesheet not found',
            ], 404);
        }
    }

    /**
     * The type a create or edit request is for: project | support | non_project | office.
     * A project id wins over a ticket id, and a ticket id over the Non Project flag.
     */
    private function requestedType(Request $request): string
    {
        if (!empty($request->input('delivery_projects_id'))) {
            return 'project';
        }
        if (!empty($request->input('ticket_id'))) {
            return 'support';
        }

        return $request->boolean('is_non_project') ? 'non_project' : 'office';
    }

    private function ticketNotAllowedResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'You can only log Support time on a ticket you work on (as Lead, Member or Co PM) or have approved mandays on.',
        ], 422);
    }

    /**
     * Saves an edit under the employee lock, after reading the status again: a submit or a claim
     * made since the first check must not be overwritten. $guard returns why the edit is refused.
     *
     * @return array{0:string,1:int}|null message and HTTP status when nothing was saved
     */
    private function writeWhileEditable(Timesheet $timesheet, array $data, ?\Closure $guard): ?array
    {
        return DB::transaction(function () use ($timesheet, $data, $guard): ?array {
            Employee::where('employee_id', $timesheet->employee_id)->lockForUpdate()->first();
            $status = Timesheet::whereKey($timesheet->id)->lockForUpdate()->value('status');

            if ($status === null) {
                return ['This timesheet no longer exists. Refresh the list.', 404];
            }
            if (in_array($status, ['approved', 'submitted'], true)) {
                return ['Cannot update an approved or submitted timesheet.', 403];
            }
            if ($guard && ($error = $guard())) {
                return [$error, 422];
            }

            $timesheet->update($data);

            return null;
        });
    }

    /**
     * Store new timesheet (API)
     */
    /** 403 when the logged-in employee may not log this timesheet type, otherwise null. */
    private function typeNotAllowedResponse(string $type)
    {
        if (TimesheetApproval::canLog($type)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to log ' . (TimesheetApproval::LABELS[$type] ?? $type) . ' timesheets.',
        ], 403);
    }

    public function store(Request $request)
    {
        // Izin murni dari Role Access (slug timesheet.create), sama dengan tombol di UI.
        if (!$this->menuAllowed('timesheet.create')) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to create timesheets.',
            ], 403);
        }

        try {
            Log::info('Creating timesheet', $request->only(['employee_id', 'date', 'delivery_projects_id', 'ticket_id']));
            
            // The type is decided once, so the rules below and the saved row always agree.
            $type = $this->requestedType($request);

            // Base validation
            $rules = [
                'employee_id' => 'required|exists:employee,employee_id',
                'date' => 'required|date|before_or_equal:today',
                'activity_date' => 'nullable|date',
                'start_time' => 'required',
                'end_time' => 'required|after:start_time',
                'description' => 'required|string',
                'notes' => 'nullable|string',
                // Project timesheets no longer ask for an activity type (stored null)
                'activity_type' => (in_array($type, ['project', 'non_project'], true) ? 'nullable' : 'required')
                    . '|in:development,meeting,documentation,testing,support,training,other',
                'is_billable' => 'sometimes|boolean',
                'presence' => 'nullable|string',
                'location' => 'nullable|string',
            ];

            // Conditional validation based on what's provided
            if ($type === 'project') {
                $rules['delivery_projects_id'] = 'nullable|integer';
                $rules['activity_id'] = 'nullable|exists:delivery_project_activities,id'; // Activity validation
                $rules['ticket_id'] = 'nullable';
                $rules['presence'] = 'required|in:onsite,remote';
                $rules['location'] = 'required|string';
                $rules['is_without_activity'] = 'sometimes|boolean';
                // Device GPS is mandatory for project timesheets (the UI blocks submit without it)
                $rules['gps_latitude']  = 'required|numeric|between:-90,90';
                $rules['gps_longitude'] = 'required|numeric|between:-180,180';
                $rules['gps_accuracy']  = 'nullable|numeric|min:0';
            } elseif ($type === 'non_project') {
                // Non Project: same inputs as Project, without project / activity.
                $rules['ticket_id'] = 'nullable';
                $rules['delivery_projects_id'] = 'nullable';
                $rules['presence'] = 'required|in:onsite,remote';
                $rules['location'] = 'required|string';
                // Device GPS is mandatory, like for project timesheets.
                $rules['gps_latitude']  = 'required|numeric|between:-90,90';
                $rules['gps_longitude'] = 'required|numeric|between:-180,180';
                $rules['gps_accuracy']  = 'nullable|numeric|min:0';
            } elseif ($type === 'support') {
                // Support: a plain work log. The Activity Date is when the work happened and also
                // becomes the entry's date; there is no period window here (the period gate applies
                // when the entries are claimed, see MandaysClaimService) and no MD on the entry.
                $rules['ticket_id'] = 'required|integer|exists:ticket,ticket_id';
                $rules['delivery_projects_id'] = 'nullable';
                $rules['date'] = 'nullable|date';
                $rules['activity_date'] = 'required|date|before_or_equal:today';
                // On Site / Remote, the place and the device GPS are mandatory, like for Project.
                $rules['presence'] = 'required|string|in:onsite,remote';
                $rules['location'] = 'required|string|max:255';
                $rules['gps_latitude']  = 'required|numeric|between:-90,90';
                $rules['gps_longitude'] = 'required|numeric|between:-180,180';
                $rules['gps_accuracy']  = 'nullable|numeric|min:0';
            }

            $validated = $request->validate($rules);
            $isProject = $type === 'project';
            $isNonProject = $type === 'non_project';
            $isProjectLike = $isProject || $isNonProject;
            $isSupport = $type === 'support';
            $validated['is_non_project'] = $isNonProject;
            if ($isSupport) {
                $validated['date'] = $validated['activity_date'];
            } else {
                // Only a Support entry has an activity date; the time-slot and 16 hour checks date entries by it.
                $validated['activity_date'] = null;
            }

            // Only the owner may create an entry for themselves; privileged roles
            // (same set that may edit others' entries) may create on someone's behalf.
            $sessionUser = SessionUser::fromSession(session('user'));
            $privilegedRoles = array_merge([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value], RoleId::HEAD_GROUP);
            if (!$sessionUser
                || (!$sessionUser->hasAnyRole($privilegedRoles) && (int) $validated['employee_id'] !== (int) $sessionUser->id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: you can only create timesheets for yourself',
                ], 403);
            }

            // Type permission (Menu Access: timesheet.log.*). Applies when logging for yourself.
            if ($sessionUser && (int) $validated['employee_id'] === (int) $sessionUser->id) {
                if ($denied = $this->typeNotAllowedResponse($type)) {
                    return $denied;
                }
            }

            // Only the tickets the ticket picker would offer this employee can be logged.
            if ($isSupport && !TimesheetTicketScope::mayLog((int) $validated['employee_id'], (int) $validated['ticket_id'])) {
                return $this->ticketNotAllowedResponse();
            }

            $validated['status'] = 'draft';

            // Ensure is_billable has default value
            if (!isset($validated['is_billable'])) {
                $validated['is_billable'] = true;
            }

            // Add presence, location, md_consumed from request
            $validated['presence'] = $request->input('presence');
            $validated['location'] = $request->input('location');
            // MD is never typed on an entry: Support days are claimed later through Claim Mandays,
            // and the other types are counted from their duration.
            $validated['md_consumed'] = null;

            // Ensure only one of project_id or ticket_id is set
            if (!empty($validated['delivery_projects_id'])) {
                $validated['ticket_id'] = null;
                // Keep activity_id if provided
                $validated['activity_id'] = $request->input('activity_id') ?: null;
            } elseif (!empty($validated['ticket_id'])) {
                $validated['delivery_projects_id'] = null;
                $validated['activity_id'] = null; // No activity for support tickets
            } else {
                $validated['delivery_projects_id'] = null;
                $validated['ticket_id'] = null;
                $validated['activity_id'] = null;
            }

            // ── Project rules: date = today, project/activity eligibility, GPS ─
            if ($isProject) {
                // Tanggal lampau hanya lewat is_backdate + request Back Date yang disetujui;
                // tanpa penanda itu perilaku lama berlaku (tanggal = hari ini).
                $requested = Carbon::parse($validated['date']);
                if ($request->boolean('is_backdate') && $requested->lt(today())) {
                    $access = app(TimesheetBackdateService::class)->activeAccess(
                        (int) $validated['employee_id'], (int) $validated['delivery_projects_id'], $requested
                    );
                    if (!$access) {
                        return $this->backdateDeniedResponse((int) $validated['employee_id'], $requested);
                    }
                    $validated['date'] = $requested->toDateString();
                    $validated['backdate_request_id'] = $access->id;
                } else {
                    $validated['date'] = today()->toDateString();
                }
                $validated['gps_captured_at'] = now();

                [$locationError, $fixedLocation] = \App\Services\TimesheetFormService::applyLocationRule($validated);
                if ($locationError) {
                    return response()->json(['success' => false, 'message' => $locationError], 422);
                }
                if ($limitError = \App\Services\TimesheetFormService::inputLimitError($fixedLocation ? \Illuminate\Support\Arr::except($validated, 'location') : $validated)) {
                    return response()->json(['success' => false, 'message' => $limitError], 422);
                }
                $projectError = $this->prepareProjectTimesheet($request, $validated, (int) $validated['employee_id'], true);
                if ($projectError) {
                    return response()->json(['success' => false, 'message' => $projectError], 422);
                }
            }

            // ── Non Project rules: same as Project (date = today, GPS) minus project / activity ─
            if ($isNonProject) {
                $this->applyNonProjectDefaults($validated);
                $validated['date'] = today()->toDateString();
                $validated['gps_captured_at'] = now();
            }

            // Support keeps the day it was worked (Activity Date); the GPS fix is still taken when it is logged.
            if ($isSupport) {
                $validated['gps_captured_at'] = now();
            }
            // ─────────────────────────────────────────────────────────────────

            // ── Period access gate ────────────────────────────────────────────
            // Bypass for Admin and RPMO (they can always submit). Support entries are not gated
            // here: the period applies to the claim (Submit Date), not to the work log.
            $bypass = $this->bypassesPeriodGate() || $isSupport;

            if (!$bypass) {
                /** @var PeriodService $periodSvc */
                $periodSvc = app(PeriodService::class);
                $check = $periodSvc->canSubmitTimesheet(
                    (int) $validated['employee_id'],
                    Carbon::parse($validated['date']),
                    $isProject ? PeriodService::DOMAIN_PROJECT : (!empty($validated['ticket_id']) ? PeriodService::DOMAIN_SUPPORT : null)
                );
                if (!$check['allowed']) {
                    if (!empty($validated['backdate_request_id'])) {
                        return $this->backdateDeniedResponse((int) $validated['employee_id'], Carbon::parse($validated['date']));
                    }
                    return response()->json([
                        'success' => false,
                        'message' => $check['reason'],
                    ], 422);
                }
            }
            // ─────────────────────────────────────────────────────────────────

            // Assign period year/month
            $this->assignPeriod($validated);

            if ($isProjectLike) {
                // Overlap check + insert under a per-employee lock so two parallel
                // saves (e.g. two tabs) can't both claim the same time slot.
                $overlapError = null;
                $timesheet = DB::transaction(function () use ($validated, &$overlapError) {
                    Employee::where('employee_id', $validated['employee_id'])->lockForUpdate()->first();

                    $overlapError = $this->checkTimeOverlap(
                        (int) $validated['employee_id'], $validated['date'],
                        $validated['start_time'], $validated['end_time']
                    );

                    return $overlapError ? null : Timesheet::create($validated);
                });

                if (!$timesheet) {
                    return response()->json(['success' => false, 'message' => $overlapError], 422);
                }


            } elseif ($isSupport) {
                // Daily cap check + insert under the same per-employee lock, so two parallel
                // saves cannot both squeeze under the 16 hour limit.
                $capError = null;
                $timesheet = DB::transaction(function () use ($validated, &$capError) {
                    Employee::where('employee_id', $validated['employee_id'])->lockForUpdate()->first();

                    // The same hours cannot be logged twice (any of Project, Non Project, Support), then the 16 hour total.
                    $capError = $this->checkTimeOverlap(
                        (int) $validated['employee_id'], $validated['date'],
                        $validated['start_time'], $validated['end_time']
                    ) ?? $this->checkDailyHoursCap(
                        (int) $validated['employee_id'], $validated['date'],
                        $validated['start_time'], $validated['end_time']
                    );

                    return $capError ? null : Timesheet::create($validated);
                });

                if (!$timesheet) {
                    return response()->json(['success' => false, 'message' => $capError], 422);
                }
            } else {
                $timesheet = Timesheet::create($validated);
            }

            Log::info('Timesheet created successfully:', ['id' => $timesheet->id]);

            return response()->json([
                'success' => true,
                'data' => $timesheet->load(['employee']),
                'message' => 'Timesheet created successfully'
            ], 201);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error:', $e->errors());
            
            return response()->json([
                'success' => false,
                'message' => 'Timesheet data is invalid.',
                'errors' => $e->errors()
            ], 422);
            
        } catch (\Exception $e) {
            Log::error('Error creating timesheet', [
                'error'    => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to create timesheet'
            ], 500);
        }
    }

    /**
     * Update timesheet (API)
     */
    public function update(Request $request, $id)
    {
        try {
            $timesheet = Timesheet::findOrFail($id);

            // Ownership check: only the owner can update (heads/admin can approve/reject via dedicated endpoints)
            $sessionUser       = SessionUser::fromSession(session('user'));
            $currentEmployeeId = $sessionUser->id;
            $privilegedRoles   = array_merge([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value], RoleId::HEAD_GROUP);

            if (!$sessionUser->hasAnyRole($privilegedRoles) && (int) $timesheet->employee_id !== (int) $currentEmployeeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: you can only edit your own timesheets'
                ], 403);
            }

            if (in_array($timesheet->status, ['approved', 'submitted'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update an approved or submitted timesheet.',
                ], 403);
            }

            $type = $this->requestedType($request);

            $rules = [
                'date' => 'required|date|before_or_equal:today',
                'activity_date' => 'nullable|date',
                'start_time' => 'required',
                'end_time' => 'required|after:start_time',
                'description' => 'required|string',
                'notes' => 'nullable|string',
                'activity_type' => (in_array($type, ['project', 'non_project'], true) ? 'nullable' : 'required')
                    . '|in:development,meeting,documentation,testing,support,training,other',
                'is_billable' => 'sometimes|boolean',
                'presence' => 'nullable|string',
                'location' => 'nullable|string',
            ];

            if ($type === 'project') {
                $rules['delivery_projects_id'] = 'nullable|integer';
                $rules['activity_id'] = 'nullable|exists:delivery_project_activities,id';
                $rules['ticket_id'] = 'nullable';
                $rules['presence'] = 'required|in:onsite,remote';
                $rules['location'] = 'required|string';
                $rules['is_without_activity'] = 'sometimes|boolean';
            } elseif ($type === 'non_project') {
                $rules['ticket_id'] = 'nullable';
                $rules['delivery_projects_id'] = 'nullable';
                $rules['presence'] = 'required|in:onsite,remote';
                $rules['location'] = 'required|string';
            } elseif ($type === 'support') {
                // Support: see store(). Activity Date is the entry's date; no MD, no period window.
                $rules['ticket_id'] = 'required|integer|exists:ticket,ticket_id';
                $rules['delivery_projects_id'] = 'nullable';
                $rules['date'] = 'nullable|date';
                $rules['activity_date'] = 'required|date|before_or_equal:today';
                $rules['presence'] = 'required|string|in:onsite,remote';
                $rules['location'] = 'required|string|max:255';
                // An entry keeps the GPS fix it already has. One without a fix (an older Support entry,
                // or one converted from Office) must get one now.
                if ($timesheet->gps_latitude === null || $timesheet->gps_longitude === null) {
                    $rules['gps_latitude']  = 'required|numeric|between:-90,90';
                    $rules['gps_longitude'] = 'required|numeric|between:-180,180';
                    $rules['gps_accuracy']  = 'nullable|numeric|min:0';
                }
            }

            $validated = $request->validate($rules);

            $isSupport = $type === 'support';

            // Moving an entry to another ticket follows the same rule as logging on it. The ticket it
            // already has stays allowed, even after the employee left its team.
            if ($isSupport
                && (int) $validated['ticket_id'] !== (int) $timesheet->ticket_id
                && !TimesheetTicketScope::mayLog((int) $timesheet->employee_id, (int) $validated['ticket_id'])) {
                return $this->ticketNotAllowedResponse();
            }

            if ($isSupport) {
                $validated['date'] = $validated['activity_date'];
                if (isset($validated['gps_latitude'])) {
                    $validated['gps_captured_at'] = now();
                    $validated['gps_address']     = null;
                }
            } else {
                // Only a Support entry has an activity date. An entry converted from Support must not
                // keep the old one: the time-slot and 16 hour checks date entries by it.
                $validated['activity_date'] = null;
            }

            // Add presence, location, md_consumed from request
            $validated['presence'] = $request->input('presence');
            $validated['location'] = $request->input('location');
            // See store(): MD is never typed on an entry. A Support entry carries none (its days come from a
            // claim); any other type keeps the MD it already has, so editing the text does not wipe it.
            if ($isSupport) {
                $validated['md_consumed'] = null;
            }

            if (!empty($validated['delivery_projects_id'])) {
                $validated['ticket_id'] = null;
                $validated['activity_id'] = $request->input('activity_id') ?: null;
            } elseif (!empty($validated['ticket_id'])) {
                $validated['delivery_projects_id'] = null;
                $validated['activity_id'] = null;
            } else {
                $validated['delivery_projects_id'] = null;
                $validated['ticket_id'] = null;
                $validated['activity_id'] = null;
            }

            // ── Project rules on edit ─────────────────────────────────────────
            // The date and the GPS location stay as captured at creation; only a
            // timesheet converted from another type starts fresh on today's date
            // (it then has no GPS fix yet, so the device location is required).
            $isProject = $type === 'project';
            $isNonProject = $type === 'non_project';
            $validated['is_non_project'] = $isNonProject;

            // Entri Back Date: tetap Project, dan hanya bisa diubah selama aksesnya aktif
            // untuk project yang dipilih (Admin/RPMO Head bypass selama project tidak diganti).
            if ($timesheet->backdate_request_id) {
                if (!$isProject) {
                    return response()->json(['success' => false, 'message' => 'A back dated timesheet must stay a Project timesheet.'], 422);
                }
                $projectChanged = (int) $timesheet->delivery_projects_id !== (int) $validated['delivery_projects_id'];
                if ($projectChanged || !$this->bypassesPeriodGate()) {
                    $access = app(TimesheetBackdateService::class)->activeAccess(
                        (int) $timesheet->employee_id, (int) $validated['delivery_projects_id'], $timesheet->date
                    );
                    if (!$access) {
                        return $this->backdateDeniedResponse((int) $timesheet->employee_id, $timesheet->date);
                    }
                    $validated['backdate_request_id'] = $access->id;
                }
            }

            // Type permission (Menu Access: timesheet.log.*). Applies to your own entries,
            // including when you convert one to another type.
            if ((int) $timesheet->employee_id === (int) $currentEmployeeId) {
                if ($denied = $this->typeNotAllowedResponse($type)) {
                    return $denied;
                }
            }

            // An entry that already has a captured GPS fix / date (Project or Non Project) keeps them.
            $wasProjectLike = !empty($timesheet->delivery_projects_id) || (bool) $timesheet->is_non_project;
            if ($isProject) {
                $wasProject = $wasProjectLike;
                if ($wasProject) {
                    $validated['date'] = $timesheet->date->toDateString();
                } else {
                    $gps = $request->validate([
                        'gps_latitude'  => 'required|numeric|between:-90,90',
                        'gps_longitude' => 'required|numeric|between:-180,180',
                        'gps_accuracy'  => 'nullable|numeric|min:0',
                    ]);
                    $validated = array_merge($validated, $gps, ['gps_captured_at' => now(), 'gps_address' => null, 'gps_original' => null]);
                    $validated['date'] = today()->toDateString();
                }

                [$locationError, $fixedLocation] = \App\Services\TimesheetFormService::applyLocationRule($validated, $wasProject ? $timesheet : null);
                if ($locationError) {
                    return response()->json(['success' => false, 'message' => $locationError], 422);
                }
                if ($limitError = \App\Services\TimesheetFormService::inputLimitError($fixedLocation ? \Illuminate\Support\Arr::except($validated, 'location') : $validated, $timesheet)) {
                    return response()->json(['success' => false, 'message' => $limitError], 422);
                }

                $projectError = $this->prepareProjectTimesheet(
                    $request, $validated, (int) $timesheet->employee_id,
                    (int) $timesheet->delivery_projects_id !== (int) $validated['delivery_projects_id']
                );
                if ($projectError) {
                    return response()->json(['success' => false, 'message' => $projectError], 422);
                }
            }

            if ($isNonProject) {
                $this->applyNonProjectDefaults($validated);
                if ($wasProjectLike) {
                    $validated['date'] = $timesheet->date->toDateString();
                } else {
                    $gps = $request->validate([
                        'gps_latitude'  => 'required|numeric|between:-90,90',
                        'gps_longitude' => 'required|numeric|between:-180,180',
                        'gps_accuracy'  => 'nullable|numeric|min:0',
                    ]);
                    $validated = array_merge($validated, $gps, ['gps_captured_at' => now(), 'gps_address' => null, 'gps_original' => null]);
                    $validated['date'] = today()->toDateString();
                }
            }
            // ─────────────────────────────────────────────────────────────────

            // Period gate: same rule as create, applied when the entry moves to another
            // date (editing an existing entry in place must not be blocked by a later close).
            // Support entries are not gated here; the period applies to the claim.
            if (!$isSupport
                && !$this->bypassesPeriodGate()
                && Carbon::parse($validated['date'])->toDateString() !== $timesheet->date->toDateString()) {
                $check = app(PeriodService::class)->canSubmitTimesheet(
                    (int) $timesheet->employee_id,
                    Carbon::parse($validated['date']),
                    $request->filled('delivery_projects_id') ? PeriodService::DOMAIN_PROJECT : ($timesheet->ticket_id ? PeriodService::DOMAIN_SUPPORT : null)
                );
                if (!$check['allowed']) {
                    return response()->json(['success' => false, 'message' => $check['reason']], 422);
                }
            }

            // Auto-assign period if date changed or period not yet set
            $this->assignPeriod($validated);

            // A rejected entry that the owner corrects goes back to draft so it can be
            // submitted again (submit() only accepts drafts); the old reason is cleared.
            if ($timesheet->status === 'rejected') {
                $validated['status'] = 'draft';
                $validated['rejection_reason'] = null;
                if (Timesheet::tracksRejecter()) {
                    $validated['rejected_by'] = null;
                    $validated['rejected_at'] = null;
                }
            }

            // Project, Non Project and Support entries share the time slots; Support also has the 16 hour cap.
            $guard = null;
            if ($isProject || $isNonProject || $isSupport) {
                $guard = function () use ($timesheet, $validated, $isSupport): ?string {
                    $owner = (int) $timesheet->employee_id;
                    $slot  = [$owner, $validated['date'], $validated['start_time'], $validated['end_time'], (int) $timesheet->id];

                    return $this->checkTimeOverlap(...$slot)
                        ?? ($isSupport ? $this->checkDailyHoursCap(...$slot) : null);
                };
            }

            if ($refused = $this->writeWhileEditable($timesheet, $validated, $guard)) {
                return response()->json(['success' => false, 'message' => $refused[0]], $refused[1]);
            }


            return response()->json([
                'success' => true,
                'data' => $timesheet->load(['employee']),
                'message' => 'Timesheet updated successfully'
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error:', $e->errors());
            
            return response()->json([
                'success' => false,
                'message' => 'Timesheet data is invalid.',
                'errors' => $e->errors()
            ], 422);
            
        } catch (\Exception $e) {
            Log::error('Error updating timesheet: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update timesheet'
            ], 500);
        }
    }

    /**
     * Delete timesheet (API)
     */
    public function destroy($id)
    {
        try {
            $timesheet = Timesheet::findOrFail($id);

            // Ownership check: only the owner can delete
            $sessionUser       = SessionUser::fromSession(session('user'));
            $currentEmployeeId = $sessionUser->id;
            $privilegedRoles   = array_merge([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value], RoleId::HEAD_GROUP);

            // Only a Draft can be deleted, whoever deletes it (the list offers no delete for other statuses).
            if (!$sessionUser->hasAnyRole($privilegedRoles)
                && (int) $timesheet->employee_id !== (int) $currentEmployeeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: you can only delete your own timesheets'
                ], 403);
            }

            // Checked and deleted under the employee lock (the one claims take), on a fresh read of the
            // row, so a claim made a moment ago is seen.
            $refusal = DB::transaction(function () use ($timesheet): ?string {
                Employee::where('employee_id', $timesheet->employee_id)->lockForUpdate()->first();
                $current = Timesheet::whereKey($timesheet->id)->lockForUpdate()->first();

                if (!$current) {
                    return 'This timesheet was already deleted. Refresh the list.';
                }
                if ($current->status !== 'draft') {
                    return 'Only draft timesheets can be deleted';
                }

                // An entry that sits in a live claim (waiting or approved) backs that claim's days:
                // nobody may remove it. A rejected claim releases it.
                $inLiveClaim = MandaysClaim::countsAgainstQuota()
                    ->whereHas('timesheets', fn ($q) => $q->where('timesheets.id', $current->id))
                    ->exists();
                if ($inLiveClaim) {
                    return 'This timesheet is part of a Mandays claim and cannot be deleted. Ask the approver to reject the claim first.';
                }

                $current->delete();

                return null;
            });

            if ($refusal !== null) {
                return response()->json(['success' => false, 'message' => $refusal], 403);
            }

            return response()->json([
                'success' => true,
                'message' => 'Timesheet deleted successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting timesheet: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete timesheet'
            ], 500);
        }
    }

    /**
     * Submit timesheet for approval (API)
     */
    public function submit($id)
    {
        try {
            $timesheet = Timesheet::findOrFail($id);

            // Ownership check: only the owner can submit their own timesheet
            $sessionUser       = SessionUser::fromSession(session('user'));
            $currentEmployeeId = $sessionUser->id;
            $privilegedRoles   = array_merge([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value], RoleId::HEAD_GROUP);

            if (!$sessionUser->hasAnyRole($privilegedRoles) && (int) $timesheet->employee_id !== (int) $currentEmployeeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: you can only submit your own timesheets'
                ], 403);
            }

            // Support entries are not submitted one by one: select them in Claim Mandays.
            if (TimesheetApproval::typeOf($timesheet) === 'support') {
                return $this->supportUsesClaimsResponse('submitted');
            }

            if ($timesheet->status !== 'draft') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only draft timesheets can be submitted'
                ], 400);
            }

            // Type permission (Menu Access: timesheet.log.*) for your own entries.
            if ((int) $timesheet->employee_id === (int) $currentEmployeeId
                && ($denied = $this->typeNotAllowedResponse(TimesheetApproval::typeOf($timesheet)))) {
                return $denied;
            }

            // Period gate: a draft saved while its period was open must not be submitted
            // after that period closes (same rule as create/edit). Checked against the
            // owner of the timesheet; Admin and RPMO bypass as on create.
            if (!$this->bypassesPeriodGate()) {
                $check = app(PeriodService::class)->canSubmitTimesheet(
                    (int) $timesheet->employee_id,
                    Carbon::parse($timesheet->date),
                    $timesheet->delivery_projects_id ? PeriodService::DOMAIN_PROJECT : ($timesheet->ticket_id ? PeriodService::DOMAIN_SUPPORT : null)
                );
                if (!$check['allowed']) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot submit: ' . $check['reason'],
                    ], 422);
                }

                if ($timesheet->backdate_request_id && !app(TimesheetBackdateService::class)->activeAccess(
                    (int) $timesheet->employee_id, (int) $timesheet->delivery_projects_id, $timesheet->date
                )) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cannot submit: Back Date access for ' . $timesheet->date->format('D, j M Y')
                            . ' has expired. Submit a new Back Date request.',
                    ], 422);
                }
            }

            $timesheet->update(['status' => 'submitted']);

            $this->notifyHeadsOnSubmit($timesheet);

            return response()->json([
                'success' => true,
                'data' => $timesheet,
                'message' => 'Timesheet submitted for approval'
            ]);
        } catch (\Exception $e) {
            Log::error('Error submitting timesheet: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit timesheet'
            ], 500);
        }
    }

    /**
     * Send bell notifications to relevant Head when a timesheet is submitted.
     * - Support timesheet  → notify all Head of Support (role 5)
     * - Project timesheet  → notify all Head of Project (role 4)
     * - Office timesheet   → notify all RPMO (role 7)
     */
    private function notifyHeadsOnSubmit(Timesheet $timesheet): void
    {
        try {
            $isSupport = !$timesheet->delivery_projects_id && $timesheet->ticket_id;
            $isNonProject = (bool) $timesheet->is_non_project;
            $isProject = (bool) $timesheet->delivery_projects_id;

            $type = TimesheetApproval::typeOf($timesheet);

            // Submitter name - use session if available, else query
            $submitter = Employee::where('employee_id', $timesheet->employee_id)->first();
            $fromName  = $submitter?->name ?? $submitter?->eci ?? "Employee #{$timesheet->employee_id}";

            // Ticket number for support
            $ticketNumber = null;
            if ($isSupport && $timesheet->ticket_id) {
                $ticket = Ticket::find($timesheet->ticket_id);
                $ticketNumber = $ticket?->ticket_number ?? $timesheet->ticket_id;
            }

            // Build notification message
            if ($isSupport) {
                $preview = "Ticket #{$ticketNumber}: {$fromName} submitted a timesheet for validation";
            } elseif ($isProject) {
                $preview = "{$fromName} submitted a project timesheet for approval";
            } elseif ($isNonProject) {
                $preview = "{$fromName} submitted a non project timesheet for approval";
            } else {
                $preview = "{$fromName} submitted an office timesheet for approval";
            }

            // Create notification for every active Head with the target role
            // Everyone whose role may approve this type (Menu Access: timesheet.approve.*)
            $heads = TimesheetApproval::approversFor($type);

            foreach ($heads as $head) {
                Notification::create([
                    'employee_id'      => $head->employee_id,
                    'type'             => 'timesheet_submitted',
                    'ticket_id'        => $timesheet->ticket_id,
                    'from_employee_id' => $timesheet->employee_id,
                    'from_name'        => $fromName,
                    'preview'          => $preview,
                    'is_read'          => false,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('notifyHeadsOnSubmit failed: ' . $e->getMessage());
        }
    }

    /**
     * Approve timesheet (API)
     */
    public function approve(Request $request, $id)
    {
        try {
            $user = session('user');
            $timesheet = Timesheet::findOrFail($id);

            // One permission per timesheet type in Menu Access (timesheet.approve.*)
            $type = TimesheetApproval::typeOf($timesheet);
            if (!TimesheetApproval::canApprove($type)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: you are not allowed to approve ' . TimesheetApproval::LABELS[$type] . ' timesheets'
                ], 403);
            }

            // Support entries are approved through their Mandays claim, not one by one.
            if ($type === 'support') {
                return $this->supportUsesClaimsResponse('approved');
            }

            // Jam yang disetujui menjadi dasar pembayaran, jadi pemiliknya tidak boleh menyetujui sendiri.
            if ((int) $timesheet->employee_id === (int) ($user['id'] ?? 0)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot approve your own timesheet. Ask another approver.'
                ], 403);
            }

            if ($timesheet->status !== 'submitted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only submitted timesheets can be approved'
                ], 400);
            }

            $timesheet->update([
                'status' => 'approved',
                'approved_by' => $user['id'] ?? null,
                'approved_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'data' => $timesheet->load(['approver']),
                'message' => 'Timesheet approved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error approving timesheet: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve timesheet'
            ], 500);
        }
    }

    /**
     * Reject timesheet (API)
     */
    public function reject(Request $request, $id)
    {
        try {
            // One permission per timesheet type in Menu Access (timesheet.approve.*);
            // the same permission covers approve and reject.
            $user      = session('user');
            $timesheet = Timesheet::findOrFail($id);
            $type = TimesheetApproval::typeOf($timesheet);
            if (!TimesheetApproval::canApprove($type)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: you are not allowed to reject ' . TimesheetApproval::LABELS[$type] . ' timesheets'
                ], 403);
            }

            // Support entries are rejected through their Mandays claim, not one by one.
            if ($type === 'support') {
                return $this->supportUsesClaimsResponse('rejected');
            }

            if ($timesheet->status !== 'submitted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only submitted timesheets can be rejected'
                ], 400);
            }

            $validated = $request->validate([
                'rejection_reason' => 'required|string',
            ]);

            $timesheet->update([
                'status' => 'rejected',
                'rejection_reason' => $validated['rejection_reason'],
            ] + (Timesheet::tracksRejecter() ? [
                'rejected_by' => $user['id'] ?? null,
                'rejected_at' => now(),
            ] : []));

            return response()->json([
                'success' => true,
                'data' => $timesheet,
                'message' => 'Timesheet rejected'
            ]);
        } catch (\Exception $e) {
            Log::error('Error rejecting timesheet: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject timesheet'
            ], 500);
        }
    }

    /**
     * Get timesheet statistics (API)
     */
    public function statistics(Request $request)
    {
        try {
            $employeeId = $request->input('employee_id');
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
            $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->format('Y-m-d'));

            // Totals only cover what the user may see (same rule as the list), never everybody's entries.
            $filters = ['start_date' => $startDate, 'end_date' => $endDate];
            if ($employeeId) {
                $filters['employee_id'] = $employeeId;
            }
            $base = $this->visibleTimesheets($filters)->setEagerLoads([]);
            $sum  = fn ($query) => $query->sum('duration_minutes') ?? 0;

            $stats = [
                'total_hours' => round($sum(clone $base) / 60, 2),
                'total_entries' => (clone $base)->count(),
                'billable_hours' => round($sum((clone $base)->billable()) / 60, 2),
                'by_status' => (clone $base)
                    ->selectRaw('status, COUNT(*) as count, SUM(duration_minutes) as total_minutes')
                    ->groupBy('status')
                    ->get()
                    ->mapWithKeys(fn($item) => [
                        $item->status => [
                            'count' => $item->count,
                            'hours' => round(($item->total_minutes ?? 0) / 60, 2)
                        ]
                    ])
                    ->toArray(),
                'by_activity_type' => (clone $base)
                    ->selectRaw('activity_type, SUM(duration_minutes) as total_minutes')
                    ->groupBy('activity_type')
                    ->get()
                    ->mapWithKeys(fn($item) => [
                        $item->activity_type => round(($item->total_minutes ?? 0) / 60, 2)
                    ])
                    ->toArray(),
                'by_type' => [
                    'project' => $sum((clone $base)->whereNotNull('delivery_projects_id')) / 60,
                    'support' => $sum((clone $base)->whereNotNull('ticket_id')) / 60,
                    'non_project' => $sum((clone $base)->where('is_non_project', true)) / 60,
                    'office' => $sum((clone $base)->whereNull('delivery_projects_id')->whereNull('ticket_id')->where('is_non_project', false)) / 60,
                ]
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
                'message' => 'Statistics retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving statistics', [
                'error'    => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine(),
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve statistics'
            ], 500);
        }
    }

    /**
     * Get projects where the logged-in employee is a team member
     */
    public function myProjects(Request $request)
    {
        try {
            $user = session('user');
            // Session stores employee_id as 'id', fallback to 'employee_id' for compatibility
            $employeeId = $user['id'] ?? $user['employee_id'] ?? null;

            if (!$employeeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not authenticated'
                ], 401);
            }

            // Active projects the user is a team member of. `include_project_id` keeps
            // an edited timesheet's project selectable even if it has since closed.
            $includeId = $request->integer('include_project_id') ?: null;

            $projects = DeliveryProject::whereHas('teamMembers', function ($query) use ($employeeId) {
                $query->where('employee.employee_id', $employeeId);
            })
            ->where(function ($q) use ($includeId) {
                $q->where(function ($active) {
                    $active->where(fn ($c) => $c->where('is_closed', false)->orWhereNull('is_closed'))
                           ->where(fn ($c) => $c->where('category', '!=', 'Closed')->orWhereNull('category'));
                });
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->with(['client.basicData'])
            ->select('id', 'name', 'client_id', 'status', 'phase',
                     'location_name', 'location_street', 'location_city')
            ->orderBy('name')
            ->get();

            return response()->json([
                'success' => true,
                'data' => $projects,
                'message' => 'Projects retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving my projects: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve projects'
            ], 500);
        }
    }

    /**
     * Get activities assigned to the logged-in employee for a specific project
     */
    public function myActivities(Request $request, $projectId)
    {
        try {
            $user = session('user');
            // Session stores employee_id as 'id', fallback to 'employee_id' for compatibility
            $employeeId = $user['id'] ?? $user['employee_id'] ?? null;

            if (!$employeeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not authenticated'
                ], 401);
            }

            // Optional `date`: only activities running on that date. Weekends / public
            // holidays have no running activity by design, so they return an empty list
            // (the form then offers "log without activity" instead).
            $date = $request->filled('date') ? Carbon::parse($request->input('date')) : null;
            if ($date && app(HolidayService::class)->isNonWorkingDay($date)) {
                return response()->json(['success' => true, 'data' => [], 'message' => 'Non-working day']);
            }

            // Query activities that have this employee in the pivot table
            $activities = $this->eligibleActivitiesQuery((int) $projectId, (int) $employeeId, $date)
                ->with(['phase', 'stage'])
                ->select('id', 'name', 'delivery_project_phase_id', 'stage_id', 'status', 'start_date', 'end_date')
                ->orderBy('name')
                ->get();

            // Whether the employee is assigned to any activity of this project at all
            // (any date). When not, the form offers "log without activity".
            $hasAssignment = $activities->isNotEmpty()
                || $this->eligibleActivitiesQuery((int) $projectId, (int) $employeeId)->exists();

            return response()->json([
                'success' => true,
                'data' => $activities,
                'has_assignment' => $hasAssignment,
                'message' => 'Activities retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error retrieving my activities: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve activities'
            ], 500);
        }
    }

    /**
     * Context for the Project timesheet form on a given date (default today):
     * whether it is a weekend/public holiday, and the time ranges already taken by
     * the user's other project timesheets that day (rejected ones are free again),
     * so the time picker can disable them.
     * GET /api/timesheets/project-form-context?date=YYYY-MM-DD&exclude_id=
     */
    public function projectFormContext(Request $request)
    {
        $user       = session('user');
        $employeeId = $user['id'] ?? $user['employee_id'] ?? null;
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Employee not authenticated'], 401);
        }

        $date      = $request->filled('date') ? Carbon::parse($request->input('date')) : today();
        $excludeId = $request->integer('exclude_id') ?: null;

        $booked = $this->bookedTimesQuery((int) $employeeId, $date->toDateString(), $excludeId)
            ->with(['delivery_project:id,name', 'activity:id,name', 'ticket:ticket_id,ticket_number'])
            ->orderBy('start_time')
            ->get()
            ->map(fn ($t) => [
                'id'            => $t->id,
                'start'         => substr((string) $t->start_time, 0, 5),
                'end'           => substr((string) $t->end_time, 0, 5),
                'project_name'  => $this->slotLabel($t),
                'activity_name' => $t->activity?->name,
            ]);

        return response()->json([
            'success' => true,
            'data'    => array_merge(
                ['date' => $date->toDateString(), 'booked' => $booked],
                $this->nonWorkingDayInfo($date)
            ),
        ]);
    }

    /**
     * timesheet id => id of the claim (waiting or approved) it belongs to, for the Support
     * entries among $rows. One query for the whole list.
     *
     * @return array<int,int>
     */
    private function liveClaimIds($rows): array
    {
        $ids = $rows->filter(fn ($t) => $t->ticket_id && $t->status !== 'draft')->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('mandays_claim_timesheets as mct')
            ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
            ->whereIn('mct.timesheet_id', $ids)
            ->whereIn('mc.status', ['submitted', 'approved'])
            ->whereNull('mc.deleted_at')
            ->pluck('mc.id', 'mct.timesheet_id')
            ->all();
    }

    /**
     * For Support entries that are back to draft because their claim was rejected: the latest
     * rejected claim (id and reason), so the list can say why the entry is not claimed.
     * Entries that sit in a live claim again are not returned.
     *
     * @return array<int, array{id:int, reason:?string}> keyed by timesheet id
     */
    private function returnedClaims($rows): array
    {
        $ids = $rows->filter(fn ($t) => $t->ticket_id && $t->status === 'draft')->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        $latest = DB::table('mandays_claim_timesheets as mct')
            ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
            ->whereIn('mct.timesheet_id', $ids)
            ->where('mc.status', 'rejected')
            ->whereNull('mc.deleted_at')
            ->orderBy('mc.id')
            ->get(['mct.timesheet_id', 'mc.id', 'mc.rejection_reason']);

        $out = [];
        foreach ($latest as $r) {
            $out[$r->timesheet_id] = ['id' => (int) $r->id, 'reason' => $r->rejection_reason];
        }
        return $out;
    }

    // ── Support entries: daily cap and claim hand-off ───────────────────────

    /** Max minutes of work one employee may log on one activity date (2 MD = 16 hours). */
    public const MAX_DAILY_MINUTES = 960;

    /**
     * Returns an error message when logging [start, end) on $date would push the employee's
     * total for that day past 16 hours, or null when it fits. Counts every entry of the
     * employee on that date, whatever its type (rejected and deleted entries do not count).
     * The date of an entry is its activity date, falling back to its date.
     */
    public function checkDailyHoursCap(int $employeeId, string $date, string $start, string $end, ?int $excludeId = null): ?string
    {
        $newMinutes = Carbon::parse(substr($start, 0, 5))->diffInMinutes(Carbon::parse(substr($end, 0, 5)));

        $dayDate = Carbon::parse($date)->toDateString();
        $logged  = (int) Timesheet::where('employee_id', $employeeId)
            ->whereRaw('DATE(COALESCE(activity_date, date)) = ?', [$dayDate])
            ->where('status', '!=', 'rejected')
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->sum('duration_minutes');

        if ($logged + $newMinutes <= self::MAX_DAILY_MINUTES) {
            return null;
        }

        $left = max(0, self::MAX_DAILY_MINUTES - $logged);
        $fmt  = fn (int $m) => intdiv($m, 60) . 'h ' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . 'm';

        return 'Total working hours on ' . Carbon::parse($dayDate)->format('D, j M Y') . ' cannot exceed 16 hours (2 MD). '
            . 'You already have ' . $fmt($logged) . ' logged that day, so at most ' . $fmt($left) . ' more can be added.';
    }

    /**
     * GET /api/timesheets/daily-hours?date=YYYY-MM-DD&exclude_id=
     * Minutes the signed-in employee already logged on that activity date (all types, same rule
     * as the 16 hour cap), so the Support form can show Total Working Hours before saving.
     */
    public function dailyHours(Request $request)
    {
        $employeeId = session('user')['id'] ?? null;
        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'date'       => 'required|date',
            'exclude_id' => 'nullable|integer',
        ]);

        $day    = Carbon::parse($validated['date'])->toDateString();
        $logged = (int) Timesheet::where('employee_id', $employeeId)
            ->whereRaw('DATE(COALESCE(activity_date, date)) = ?', [$day])
            ->where('status', '!=', 'rejected')
            ->when($validated['exclude_id'] ?? null, fn ($q, $id) => $q->where('id', '!=', $id))
            ->sum('duration_minutes');

        // Time ranges the employee's other Project, Non Project and Support entries already use
        // that day, so the form can show them and refuse an overlapping range before saving.
        $booked = $this->bookedTimesQuery((int) $employeeId, $day, $validated['exclude_id'] ?? null)
            ->with(['delivery_project:id,name', 'ticket:ticket_id,ticket_number'])
            ->orderBy('start_time')
            ->get()
            ->map(fn ($t) => [
                'id'    => $t->id,
                'start' => substr((string) $t->start_time, 0, 5),
                'end'   => substr((string) $t->end_time, 0, 5),
                'label' => $this->slotLabel($t),
            ])
            ->values();

        return response()->json(['success' => true, 'data' => [
            'date'          => $day,
            'logged_minutes' => $logged,
            'max_minutes'   => self::MAX_DAILY_MINUTES,
            'booked'        => $booked,
        ]]);
    }

    /** 422 for submit/approve/reject on a Support entry: those actions belong to the claim. */
    private function supportUsesClaimsResponse(string $action)
    {
        $by = match ($action) {
            'submitted' => 'Support timesheets are not submitted one by one. Select them in Claim Mandays to claim your days.',
            'approved'  => 'Support timesheets are approved through their Mandays claim. Open Claim Mandays to approve it.',
            default     => 'Support timesheets are rejected through their Mandays claim. Open Claim Mandays to reject it.',
        };

        return response()->json(['success' => false, 'message' => $by], 422);
    }

    // ── Period helper ─────────────────────────────────────────────────────

    /**
     * Admin and RPMO Head skip the period gate. Checked against ALL assigned
     * roles, not just the primary one.
     */
    private function bypassesPeriodGate(): bool
    {
        $user = SessionUser::fromSession(session('user'));

        return $user !== null
            && $user->hasAnyRole([RoleId::EC_ADMINISTRATOR->value, RoleId::DELIVERY_RPMO_HEAD->value]);
    }

    /**
     * Compute the period for the timesheet date.
     * If that period is already closed, advance to the next period.
     * Sets period_year and period_month on $data.
     */
    private function assignPeriod(array &$data): void
    {
        if (empty($data['date'])) return;

        // Use the natural period for the date (21-20 rule).
        // Period access is already validated by canSubmitTimesheet() before this is called.
        $p = ReportingPeriod::periodFor(Carbon::parse($data['date']));

        $data['period_year']  = $p['year'];
        $data['period_month'] = $p['month'];
    }

    /** Penolakan Back Date: bila periodenya sudah lewat, arahkan ke Closed Period dulu. */
    private function backdateDeniedResponse(int $employeeId, Carbon $date)
    {
        $periods = app(PeriodService::class);
        $domain  = $periods->getDomainForEmployee($employeeId);

        $check = $domain
            ? app(TimesheetBackdateService::class)->checkDate($employeeId, $domain, $date)
            : null;

        $message = ($check && $check['code'] === 'needs_closed_period')
            ? $check['message']
            : 'You do not have active Back Date access for this project on ' . $date->format('D, j M Y')
                . '. Submit a Back Date request through Request Late Access.';

        return response()->json(['success' => false, 'message' => $message], 422);
    }

    // ── Project timesheet helpers ─────────────────────────────────────────

    /**
     * Activities of a project assigned to the employee, optionally only those
     * running on $date (start_date ≤ date ≤ end_date).
     */
    private function eligibleActivitiesQuery(int $projectId, int $employeeId, ?Carbon $date = null)
    {
        return DeliveryProjectActivity::where('delivery_projects_id', $projectId)
            ->whereExists(function ($query) use ($employeeId) {
                $query->select(DB::raw(1))
                    ->from('activity_employee')
                    ->whereColumn('activity_employee.delivery_project_activity_id', 'delivery_project_activities.id')
                    ->where('activity_employee.employee_id', $employeeId);
            })
            ->when($date, fn ($q) => $q
                ->whereDate('start_date', '<=', $date->toDateString())
                ->whereDate('end_date', '>=', $date->toDateString()));
    }

    /**
     * The employee's Project, Non Project and Support timesheets on a date that occupy time:
     * every status except rejected (a rejected entry frees its slot again).
     */
    private function bookedTimesQuery(int $employeeId, string $date, ?int $excludeId = null)
    {
        return Timesheet::where('employee_id', $employeeId)
            // A Support entry is dated by its activity date, the other types by their date.
            ->whereRaw('DATE(COALESCE(activity_date, date)) = ?', [Carbon::parse($date)->toDateString()])
            // Project, Non Project and Support entries share one pool of time slots: nobody works
            // on two of them at once. Office entries are not part of it.
            ->where(fn ($q) => $q->whereNotNull('delivery_projects_id')->orWhere('is_non_project', true)->orWhereNotNull('ticket_id'))
            ->where('status', '!=', 'rejected')
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId));
    }

    /**
     * Fields a Non Project entry never has: project, activity, ticket, activity type.
     * Billable is always true, like for Project entries.
     */
    private function applyNonProjectDefaults(array &$validated): void
    {
        $validated['delivery_projects_id'] = null;
        $validated['ticket_id']            = null;
        $validated['activity_id']          = null;
        $validated['activity_type']        = null;
        $validated['is_billable']          = true;
        $validated['is_without_activity']  = false;
    }

    /**
     * Returns an error message when [start, end) overlaps another Project, Non Project or
     * Support timesheet of the employee on that date, or null when the slot is free. Ranges
     * that only touch (08:00-12:00 then 12:00-15:00) do not overlap. Call it under the
     * employee row lock, for every one of those types.
     */
    public function checkTimeOverlap(int $employeeId, string $date, string $start, string $end, ?int $excludeId = null): ?string
    {
        // HH:MM on both sides, so a range that only touches another one never counts as an overlap.
        $start = substr($start, 0, 5);
        $end   = substr($end, 0, 5);

        $clash = $this->bookedTimesQuery($employeeId, $date, $excludeId)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->with(['delivery_project:id,name', 'ticket:ticket_id,ticket_number'])
            ->orderBy('start_time')
            ->first();

        if (!$clash) {
            return null;
        }

        return sprintf(
            'Time %s-%s overlaps your other timesheet (%s, %s-%s). Please choose a free time slot.',
            $start, $end, $this->slotLabel($clash),
            substr((string) $clash->start_time, 0, 5), substr((string) $clash->end_time, 0, 5)
        );
    }

    /** What an entry is called when it blocks a time slot: its project, Non Project or its ticket. */
    private function slotLabel(Timesheet $t): string
    {
        if ($t->delivery_projects_id) {
            return $t->delivery_project?->name ?? ('Project #' . $t->delivery_projects_id);
        }

        return $t->is_non_project ? 'Non Project' : 'Support ticket ' . ($t->ticket?->ticket_number ?? ('#' . $t->ticket_id));
    }

    /**
     * ['is_non_working_day' => bool, 'non_working_reason' => 'Weekend' | holiday name | null]
     */
    private function nonWorkingDayInfo(Carbon $date): array
    {
        $holidays = app(HolidayService::class);
        if (!$holidays->isNonWorkingDay($date)) {
            return ['is_non_working_day' => false, 'non_working_reason' => null];
        }

        $holiday = collect($holidays->getHolidays($date->year, $date->year))
            ->firstWhere('date', $date->toDateString());

        return [
            'is_non_working_day' => true,
            'non_working_reason' => $holiday['name'] ?? 'Weekend',
        ];
    }

    /**
     * Validate & normalise a project timesheet payload in place:
     *  - the project must be one the employee is a team member of (and active,
     *    when it is newly chosen);
     *  - working day → an activity is required, assigned to the employee and
     *    running on the timesheet date;
     *  - weekend / public holiday → no activity runs, so the user must confirm
     *    "log without activity" (activity_id = null, detail in description);
     *  - working day, but the employee is not assigned to any activity of the
     *    project → same "log without activity" confirmation;
     *  - billable is always true and activity type is no longer used.
     * Returns an error message, or null when valid.
     */
    private function prepareProjectTimesheet(Request $request, array &$validated, int $employeeId, bool $projectIsNew): ?string
    {
        $project = DeliveryProject::whereKey($validated['delivery_projects_id'])
            ->whereHas('teamMembers', fn ($q) => $q->where('employee.employee_id', $employeeId))
            ->first();

        if (!$project) {
            return 'You are not a team member of the selected project.';
        }
        if ($projectIsNew && ($project->is_closed || $project->category === 'Closed')) {
            return 'The selected project is closed.';
        }

        $date          = Carbon::parse($validated['date']);
        $nonWorkingDay = $this->nonWorkingDayInfo($date)['is_non_working_day'];
        $notAssigned   = !$nonWorkingDay
            && !$this->eligibleActivitiesQuery((int) $project->id, $employeeId)->exists();

        if ($nonWorkingDay || $notAssigned) {
            if (!$request->boolean('is_without_activity')) {
                return $nonWorkingDay
                    ? 'No activity runs on a weekend or public holiday. Tick "Log without activity" and describe the work in Activity Detail.'
                    : 'You are not assigned to any activity in this project. Tick "Log without activity" and describe the work in Activity Detail.';
            }
            $validated['activity_id']         = null;
            $validated['is_without_activity'] = true;
        } else {
            $activityId = $request->input('activity_id');
            if (!$activityId) {
                return 'Please select an activity.';
            }
            $eligible = $this->eligibleActivitiesQuery((int) $project->id, $employeeId, $date)
                ->whereKey($activityId)
                ->exists();
            if (!$eligible) {
                return 'The selected activity is not assigned to you or is not running on ' . $date->format('d M Y') . '.';
            }
            $validated['activity_id']         = (int) $activityId;
            $validated['is_without_activity'] = false;
        }

        $validated['is_billable']   = true;
        $validated['activity_type'] = null;

        return null;
    }
}