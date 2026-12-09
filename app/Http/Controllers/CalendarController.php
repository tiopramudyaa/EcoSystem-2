<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Models\Employee;
use App\Models\Event;
use App\Support\TimesheetApproval;
use App\Support\LateAccessApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CalendarController extends Controller
{
    use \App\Http\Controllers\Concerns\ChecksMenuAccess;

    /**
     * Display calendar index view
     */
    public function index()
    {
        return view('calendar.index');
    }

    /**
     * Display events view
     */
    public function events()
    {
        return view('calendar.events');
    }

    /**
     * Display timesheets view
     */
    public function timesheets()
    {
        $user       = session('user');
        $roleId     = isset($user['role']['id']) ? (int) $user['role']['id'] : null;
        $employeeId = $user['id'] ?? null;

        // ── Collect ALL role IDs (primary + pivot assignments) ────────────────
        // "Primary" role in session is just whichever pivot row the DB returns
        // first (no ORDER BY at login) - an employee holding both Delivery
        // Support Head and a lower-id role can end up with the wrong role as
        // "primary". So every check below must look at the full role set, not
        // just $roleId.
        $allRoleIds = collect([$roleId])->filter();
        if ($employeeId) {
            $pivotRoles = DB::table('employee_role_assignment')
                ->where('employee_id', $employeeId)
                ->pluck('role_id');
            $allRoleIds = $allRoleIds->merge($pivotRoles)->unique()->map(fn($id) => (int) $id);
        }

        // ── Approval: one permission per timesheet type (Menu Access: timesheet.approve.*) ──
        // Whoever holds at least one of them gets the approval page, limited to those types.
        $employee   = $employeeId ? Employee::find($employeeId) : null;
        $approvable = TimesheetApproval::approvableTypes($employee);

        $isHead  = !empty($approvable);
        $isAdmin = $allRoleIds->contains(RoleId::EC_ADMINISTRATOR->value);
        // Approval of the Support type only = the support spreadsheet layout (the former "Head of Support" view).
        $isHoS   = $approvable === ['support'];

        if ($isHead) {
            // Approvers see exactly the types they may approve or reject.
            $allowedTypes = $approvable;
            $lockedType   = count($allowedTypes) === 1 ? $allowedTypes[0] : null;
        } else {
            // Everyone else logs their own timesheets. The allowed types come only from the
            // Menu Access functions timesheet.log.* (all assigned roles combined). There is no
            // fallback: a role without any of them gets no type and cannot log time.
            $allowedTypes = TimesheetApproval::loggableTypes($employee);

            // Lock only when exactly one type is allowed
            $lockedType = count($allowedTypes) === 1 ? $allowedTypes[0] : null;
        }

        return view('calendar.timesheets', [
            'user'         => $user,
            'isHead'       => $isHead,
            'isAdmin'      => $isAdmin,
            'isHoS'        => $isHoS,
            'roleId'       => $roleId,
            'lockedType'   => $lockedType,
            'allowedTypes' => $allowedTypes,
            'lateApproval' => LateAccessApproval::projectHeadUsesTimesheets($employee),
            'lateView'     => LateAccessApproval::viewerUsesTimesheets($employee),
        ]);
    }

    /**
     * Claim Mandays page: menguangkan timesheet Support. Data dimuat lewat /api/mandays-claims.
     * Approver (timesheet.approve.support) melihat semua klaim dan tombol Approve / Reject;
     * yang lain melihat klaim miliknya dan tombol New Claim bila punya izinnya.
     */
    public function claimMandays()
    {
        $employeeId = session('user')['id'] ?? null;
        $employee   = $employeeId ? Employee::find($employeeId) : null;

        return view('calendar.claim-mandays', [
            'isApprover' => TimesheetApproval::canApprove('support', $employee),
            'canCreate'  => $employee !== null
                && $employee->canAccessMenu('claim-mandays.create')
                && TimesheetApproval::canLog('support', $employee),
        ]);
    }

    /**
     * Get all events (API)
     */
    public function getEvents(Request $request)
    {
        try {
            $query = Event::with(['creator', 'employee', 'customer']);

            // Filter by date range if provided
            if ($request->has('start_date') && $request->has('end_date')) {
                $query->dateRange($request->start_date, $request->end_date);
            }

            // Filter by type if provided
            if ($request->has('type')) {
                $query->ofType($request->type);
            }

            // Filter by employee if provided
            if ($request->has('employee_id')) {
                $query->forEmployee($request->employee_id);
            }

            // Filter by customer if provided
            if ($request->has('customer_id')) {
                $query->forCustomer($request->customer_id);
            }

            $events = $query->orderBy('start_date', 'asc')
                           ->orderBy('start_time', 'asc')
                           ->get();

            return response()->json([
                'success' => true,
                'data' => $events,
                'message' => 'Events retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve events'
            ], 500);
        }
    }

    /**
     * Get single event (API)
     */
    public function show($id)
    {
        try {
            $event = Event::with(['creator', 'employee', 'customer'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $event,
                'message' => 'Event retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Event not found'
            ], 404);
        }
    }

    /**
     * Store new event (API)
     */
    public function store(Request $request)
    {
        // Izin murni dari Role Access (slug calendar.events.create), sama dengan tombol di UI.
        if (!$this->menuAllowed('calendar.events.create')) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to create events.',
            ], 403);
        }

        try {
            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'start_date' => 'required|date',
                'start_time' => 'required',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'end_time' => 'nullable',
                'location' => 'nullable|string|max:255',
                'type' => 'required|in:meeting,task,deadline,urgent,reminder',
                'all_day' => 'boolean',
                'color' => 'nullable|string|max:7',
                'employee_id' => 'nullable|exists:employee,employee_id',
                'customer_id' => 'nullable|exists:customer,id',
            ]);

            // Set created_by from session
            $user = session('user');
            // Key session employee adalah 'id' (bukan 'employee_id'), jadi dulu created_by selalu NULL.
            if ($user && isset($user['id'])) {
                $validated['created_by'] = $user['id'];
            }

            $event = Event::create($validated);

            return response()->json([
                'success' => true,
                'data' => $event->load(['creator', 'employee', 'customer']),
                'message' => 'Event created successfully'
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Calendar event data is invalid.',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create event'
            ], 500);
        }
    }

    /**
     * Update event (API)
     */
    public function update(Request $request, $id)
    {
        try {
            $event = Event::findOrFail($id);

            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'start_date' => 'required|date',
                'start_time' => 'required',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'end_time' => 'nullable',
                'location' => 'nullable|string|max:255',
                'type' => 'required|in:meeting,task,deadline,urgent,reminder',
                'all_day' => 'boolean',
                'color' => 'nullable|string|max:7',
                'employee_id' => 'nullable|exists:employee,employee_id',
                'customer_id' => 'nullable|exists:customer,id',
            ]);

            $event->update($validated);

            return response()->json([
                'success' => true,
                'data' => $event->load(['creator', 'employee', 'customer']),
                'message' => 'Event updated successfully'
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Calendar event update data is invalid.',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update event'
            ], 500);
        }
    }

    /**
     * Delete event (API)
     */
    public function destroy($id)
    {
        try {
            $event = Event::findOrFail($id);
            $event->delete();

            return response()->json([
                'success' => true,
                'message' => 'Event deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete event'
            ], 500);
        }
    }

    /**
     * Get events statistics (API)
     */
    public function statistics(Request $request)
    {
        try {
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth());
            $endDate = $request->input('end_date', Carbon::now()->endOfMonth());

            $stats = [
                'total_events' => Event::dateRange($startDate, $endDate)->count(),
                'by_type' => Event::dateRange($startDate, $endDate)
                    ->selectRaw('type, COUNT(*) as count')
                    ->groupBy('type')
                    ->pluck('count', 'type'),
                'upcoming_events' => Event::where('start_date', '>=', Carbon::now())
                    ->orderBy('start_date', 'asc')
                    ->limit(5)
                    ->get(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
                'message' => 'Statistics retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve statistics'
            ], 500);
        }
    }
}