<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeavePermit\RejectApplicationRequest;
use App\Http\Requests\LeavePermit\RequestRevisionRequest;
use App\Models\Employee;
use App\Models\LeavePermitApplication;
use App\Models\LeavePermitLog;
use App\Models\LeavePermitType;
use App\Models\Notification;
use App\Services\LeavePermit\LeavePermitWorkflow;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LeavePermitController extends Controller
{
    /**
     * Helper to normalize employee gender string into 'P' or 'L'
     */
    private function normalizeGender(?string $gender): string
    {
        if (!$gender) return 'all';
        $g = strtolower(trim($gender));
        if (str_starts_with($g, 'p') || str_starts_with($g, 'f') || str_contains($g, 'perempuan') || str_contains($g, 'female')) {
            return 'P';
        }
        if (str_starts_with($g, 'l') || str_starts_with($g, 'm') || str_contains($g, 'laki') || str_contains($g, 'male')) {
            return 'L';
        }
        return 'all';
    }

    /**
     * Display standalone ESS page for Employee Self-Service: "My Leave & Permit"
     */
    public function myLeavePermitIndex(Request $request)
    {
        $user       = session('user');
        $employeeId = $user['id'] ?? null;
        $employeeModel = $employeeId ? Employee::with('basicData')->find($employeeId) : null;

        $empGender = $employeeModel && $employeeModel->basicData ? $this->normalizeGender($employeeModel->basicData->gender) : 'all';

        $activeTypes = LeavePermitType::where('is_active', true)
            ->where(function ($q) use ($empGender) {
                $q->where('gender_target', 'all')
                  ->orWhere('gender_target', $empGender);
            })
            ->get();

        $currentYear = (int) date('Y');

        return view('hr-general.leave-permit.my-leave-permit', [
            'user'          => $user,
            'employeeId'    => $employeeId,
            'employeeModel' => $employeeModel,
            'activeTypes'   => $activeTypes,
            'isHR'          => false,
            'currentYear'   => $currentYear,
        ]);
    }

    /**
     * Display HR Leave & Permit Management Page
     */
    /**
     * Rights come from Management → Roles → Menu Access (page `hr_general.leave_permit` and its tabs), not from a
     * hard-coded role list: Create = log a request on behalf of an employee (and backdate), Edit = edit a logged one.
     */
    private function menuCan(string $flag, string $slug = 'hr_general.leave_permit'): bool
    {
        $id = session('user')['id'] ?? null;
        $employee = $id ? Employee::find($id) : null;

        return $employee ? $employee->hasMenuPermission($slug, $flag) : false;
    }

    public function index(Request $request)
    {
        $user       = session('user');
        $employeeId = $user['id'] ?? null;

        // The HR page itself is gated by `menu:hr_general.leave_permit`; $isHR only switches on the HR action buttons.
        $isHR = $this->menuCan('can_create') || $this->menuCan('can_edit') || $this->menuCan('can_edit', 'hr_general.leave_permit.tab-inbox');

        $allTypes    = LeavePermitType::orderBy('id', 'asc')->get();
        $activeTypes = LeavePermitType::where('is_active', true)->get();
        $currentYear = (int) date('Y');

        $pendingCount = LeavePermitApplication::where('status', 'pending')->count();

        // The Settings tab (notice rules + approval workflow) is rendered only for who may edit it.
        $settingsData = $this->menuCan('can_edit', 'hr_general.leave_permit.tab-types')
            ? app(\App\Http\Controllers\HR\LeavePermitSettingController::class)->panelData() : [];

        return view('hr-general.leave-permit.index', $settingsData + [
            'user'         => $user,
            'employeeId'   => $employeeId,
            'isHR'         => $isHR,
            'activeTypes'  => $activeTypes,
            'allTypes'     => $allTypes,
            'currentYear'  => $currentYear,
            'pendingCount' => $pendingCount,
        ]);
    }

    /**
     * Everything calculateUserQuotaSummary() would otherwise query per employee, loaded once for a whole list:
     * active types, genders, and the approved/pending day sums per employee and type (for the year, and for the month
     * on the monthly-reset type). Pass the result as the 4th argument. $employeeIds limits the sums to those employees (a single
     * person's summary, or the applicants of one list); null means everyone.
     */
    public function quotaSummaryContext(int $year, ?int $month = null, ?array $employeeIds = null): array
    {
        $currentMonth = $month ?: (int) date('n');
        $types        = LeavePermitType::where('is_active', true)->get();

        $collect = function ($query) use ($employeeIds) {
            if ($employeeIds !== null) {
                $query->whereIn('employee_id', $employeeIds);
            }
            $sums = [];
            foreach ($query->selectRaw('employee_id, leave_permit_type_id, status, SUM(total_days) as days')
                ->groupBy('employee_id', 'leave_permit_type_id', 'status')->get() as $row) {
                $sums[$row->employee_id][$row->leave_permit_type_id][$row->status] = $row->days;
            }

            return $sums;
        };

        $yearly = $collect(LeavePermitApplication::whereIn('status', ['approved', 'pending'])->whereYear('start_date', $year));

        $monthlyTypeIds = $types->where('code', 'CHD')->pluck('id')->all();
        $monthly = $monthlyTypeIds === [] ? [] : $collect(
            LeavePermitApplication::whereIn('status', ['approved', 'pending'])
                ->whereIn('leave_permit_type_id', $monthlyTypeIds)
                ->whereYear('start_date', $year)
                ->whereMonth('start_date', $currentMonth)
        );

        return [
            'types'   => $types,
            'genders' => DB::table('employee_basic_data')
                ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', $employeeIds))
                ->pluck('gender', 'employee_id')->all(),
            'yearly'  => $yearly,
            'monthly' => $monthly,
            'month'   => $currentMonth,
        ];
    }

    /**
     * Helper to compute quota breakdown for an employee considering gender, monthly resets, and event-based types
     */
    public function calculateUserQuotaSummary(int $employeeId, int $year, ?int $month = null, ?array $context = null): array
    {
        // One person on their own: the same batch code as the lists, limited to this employee (4 queries, not ~2 per type).
        // $context comes from quotaSummaryContext() when many employees are summed in one go (all-employees list, export, inbox).
        $context ??= $this->quotaSummaryContext($year, $month, [$employeeId]);

        $empGender    = $this->normalizeGender($context['genders'][$employeeId] ?? null);
        $types        = $context['types']->filter(
            fn ($type) => strcasecmp((string) $type->gender_target, 'all') === 0
                || strcasecmp((string) $type->gender_target, $empGender) === 0
        );

        // approved / pending days of one type, from the preloaded sums.
        $days = fn (object $type, string $status, bool $monthly) => $context[$monthly ? 'monthly' : 'yearly'][$employeeId][$type->id][$status] ?? 0;

        $summary = [];

        foreach ($types as $type) {
            $isMonthlyReset = ($type->code === 'CHD');
            $isEventBased   = in_array($type->code, ['CML', 'CGK', 'CSK', 'CTU']);

            if ($isMonthlyReset) {
                // Menstrual Leave (CHD) resets monthly - 1 day per month
                $allocated = $type->default_quota > 0 ? (float) $type->default_quota : 1.0;

                $usedDays    = $days($type, 'approved', true);
                $pendingDays = $days($type, 'pending', true);

                $remaining = max(0.0, $allocated - $usedDays - $pendingDays);
            } else if ($isEventBased) {
                // Event-based leaves (childbirth, miscarriage, sick, unpaid) are uncapped per incident with doctor note
                $allocated = 0.0;

                $usedDays    = $days($type, 'approved', false);
                $pendingDays = $days($type, 'pending', false);

                $remaining = 999.0; // Uncapped event-based
            } else {
                // Standard annual quota types (CTH, CMN, CMA, CKA, CKM, CIM, CAS)
                $allocated = (float) $type->default_quota;

                $usedDays    = $days($type, 'approved', false);
                $pendingDays = $days($type, 'pending', false);

                $remaining = max(0.0, $allocated - $usedDays - $pendingDays);
            }

            $summary[] = [
                'type_id'             => $type->id,
                'type_code'           => $type->code,
                'type_name'           => $type->name,
                'category'            => $type->category,
                'default_quota'       => $type->default_quota,
                'min_service_period'  => $type->min_service_period,
                'is_paid'             => $type->is_paid,
                'gender_target'       => $type->gender_target,
                'requires_attachment' => $type->requires_attachment,
                'requires_backup'     => (bool) $type->requires_backup,
                'requires_notice'     => (bool) $type->requires_notice,
                'is_monthly_reset'    => $isMonthlyReset,
                'is_event_based'      => $isEventBased,
                'description'         => $type->description,
                'allocated_quota'     => (float) $allocated,
                'used_quota'          => (float) $usedDays,
                'pending_quota'       => (float) $pendingDays,
                'remaining_quota'     => (float) $remaining,
            ];
        }

        return $summary;
    }

    /**
     * API: Get a lightweight list of all active employees (name + ECI only, no quota calc)
     * Used by the HR apply modal dropdown for fast loading.
     */
    public function getEmployeesList(Request $request)
    {
        $search = $request->input('search', '');

        $query = Employee::with('basicData')->where('is_active', true);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('eci', 'like', "%{$search}%")
                  ->orWhereHas('basicData', function ($bq) use ($search) {
                      $bq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name',  'like', "%{$search}%");
                  });
            });
        }

        $employees = $query->orderBy('eci')->get()->map(function ($emp) {
            $fullName    = $emp->basicData ? $emp->basicData->full_name : null;
            $displayName = $fullName ? "{$fullName}" : $emp->eci;

            return [
                'employee_id'  => $emp->employee_id,
                'eci'          => $emp->eci,
                'display_name' => $displayName,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $employees,
        ]);
    }

    /**
     * API: Get quota breakdown for logged-in user
     */
    public function getUserQuotas(Request $request)
    {
        $user       = session('user');
        $employeeId = $request->input('employee_id', $user['id'] ?? null);
        // Kuota ORANG LAIN hanya untuk pemegang izin lihat halaman HR; selain itu dipaksa ke diri sendiri.
        if ($employeeId && (int) $employeeId !== (int) ($user['id'] ?? 0) && !$this->menuCan('can_view')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }
        $year       = (int) $request->input('year', date('Y'));
        $month      = $request->filled('month') ? (int) $request->month : (int) date('n');

        if (!$employeeId) {
            return response()->json(['success' => false, 'message' => 'Employee session not found.'], 401);
        }

        $summary = $this->calculateUserQuotaSummary($employeeId, $year, $month);

        return response()->json([
            'success' => true,
            'year'    => $year,
            'month'   => $month,
            'data'    => $summary,
        ]);
    }

    /**
     * API: Get Quota Summary for ALL active employees (Requirement 8)
     */
    public function getAllEmployeesQuotas(Request $request)
    {
        $year   = (int) $request->input('year', date('Y'));
        $search = $request->input('search', '');

        $query = Employee::with('basicData')->where('is_active', true);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('eci', 'like', "%{$search}%")
                  ->orWhereHas('basicData', function ($bq) use ($search) {
                      $bq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%");
                  });
            });
        }

        $employees = $query->get();
        $result    = [];
        $context   = $this->quotaSummaryContext($year);

        foreach ($employees as $emp) {
            $fullName = $emp->basicData ? $emp->basicData->full_name : null;
            $displayName = $fullName ? "{$fullName} ({$emp->eci})" : $emp->eci;

            $quotasSummary = $this->calculateUserQuotaSummary($emp->employee_id, $year, null, $context);

            $totalAllocated = 0.0;
            $totalUsed      = 0.0;
            $totalPending   = 0.0;
            $totalRemaining = 0.0;

            foreach ($quotasSummary as $q) {
                if (!$q['is_event_based']) {
                    $totalAllocated += $q['allocated_quota'];
                    $totalUsed      += $q['used_quota'];
                    $totalPending   += $q['pending_quota'];
                    $totalRemaining += $q['remaining_quota'];
                }
            }

            $result[] = [
                'employee_id'     => $emp->employee_id,
                'eci'             => $emp->eci,
                'display_name'    => $displayName,
                'total_allocated' => $totalAllocated,
                'total_used'      => $totalUsed,
                'total_pending'   => $totalPending,
                'total_remaining' => $totalRemaining,
            ];
        }

        return response()->json([
            'success' => true,
            'year'    => $year,
            'data'    => $result,
        ]);
    }

    /**
     * API: Get specific employee quota detailed breakdown (Requirement 8)
     */
    public function getEmployeeQuotaDetail($employee_id, Request $request)
    {
        $year  = (int) $request->input('year', date('Y'));
        $month = $request->filled('month') ? (int) $request->month : (int) date('n');

        $emp = Employee::with('basicData')->findOrFail($employee_id);
        $fullName = $emp->basicData ? $emp->basicData->full_name : null;
        $displayName = $fullName ? "{$fullName} ({$emp->eci})" : $emp->eci;

        $summary = $this->calculateUserQuotaSummary($emp->employee_id, $year, $month);

        return response()->json([
            'success'      => true,
            'employee'     => [
                'employee_id'  => $emp->employee_id,
                'display_name' => $displayName,
                'gender'       => $emp->basicData ? $emp->basicData->gender : '-',
            ],
            'year'         => $year,
            'data'         => $summary,
        ]);
    }

    /**
     * API: Get Master Leave & Permit Types
     */
    public function getMasterTypes()
    {
        $types = LeavePermitType::orderBy('id', 'asc')->get();

        return response()->json([
            'success' => true,
            'data'    => $types,
        ]);
    }

    /**
     * API: Store new Master Leave/Permit Type (HR CRUD)
     */
    public function storeType(Request $request)
    {
        $validated = $request->validate([
            'code'                => 'required|string|max:50|unique:leave_permit_types,code',
            'name'                => 'required|string|max:150',
            'category'            => 'required|in:leave,permit',
            'default_quota'       => 'required|numeric|min:0',
            'min_service_period'  => 'nullable|string|max:50',
            'is_paid'             => 'required|boolean',
            'gender_target'       => 'required|in:all,P,L',
            'requires_attachment' => 'boolean',
            'requires_backup'     => 'boolean',
            'requires_notice'     => 'boolean',
            'description'         => 'nullable|string|max:1000',
        ]);

        $type = LeavePermitType::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Master leave/permit type created successfully.',
            'data'    => $type,
        ]);
    }

    /**
     * API: Update Master Leave/Permit Type with Deactivation Protection (Requirement 2)
     */
    public function updateType(Request $request, $id)
    {
        $type = LeavePermitType::findOrFail($id);

        $validated = $request->validate([
            'code'                => 'required|string|max:50|unique:leave_permit_types,code,' . $type->id,
            'name'                => 'required|string|max:150',
            'category'            => 'required|in:leave,permit',
            'default_quota'       => 'required|numeric|min:0',
            'min_service_period'  => 'nullable|string|max:50',
            'is_paid'             => 'required|boolean',
            'gender_target'       => 'required|in:all,P,L',
            'requires_attachment' => 'boolean',
            'requires_backup'     => 'boolean',
            'requires_notice'     => 'boolean',
            'description'         => 'nullable|string|max:1000',
            'is_active'           => 'boolean',
        ]);

        // Requirement 2: Check if attempting to deactivate when pending applications exist
        if (isset($validated['is_active']) && !$validated['is_active'] && $type->is_active) {
            $pendingCount = LeavePermitApplication::where('leave_permit_type_id', $type->id)
                ->where('status', 'pending')
                ->count();

            if ($pendingCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate '{$type->name}' because there are {$pendingCount} pending application(s) awaiting approval or rejection. Please review and approve/reject pending requests before deactivating.",
                ], 422);
            }
        }

        $type->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Master leave/permit type updated successfully.',
            'data'    => $type,
        ]);
    }

    /**
     * API: Toggle Active / Nonactive for Master Type with Deactivation Protection (Requirement 2)
     */
    public function toggleTypeActive(Request $request, $id)
    {
        $type = LeavePermitType::findOrFail($id);
        $newStatus = !$type->is_active;

        if (!$newStatus) {
            $pendingCount = LeavePermitApplication::where('leave_permit_type_id', $type->id)
                ->where('status', 'pending')
                ->count();

            if ($pendingCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot set '{$type->name}' to Nonactive because there are {$pendingCount} pending application(s) awaiting approval or rejection.",
                ], 422);
            }
        }

        $type->is_active = $newStatus;
        $type->save();

        return response()->json([
            'success' => true,
            'message' => "Leave/permit type status updated to " . ($newStatus ? 'Active' : 'Nonactive') . ".",
            'data'    => $type,
        ]);
    }

    /**
     * API: Get Leave & Permit Applications
     */
    public function getApplications(Request $request)
    {
        $user       = session('user');
        $employeeId = $user['id'] ?? null;

        
        $isHR = $this->menuCan('can_view', 'hr_general.leave_permit.tab-inbox')
            || $this->menuCan('can_view');

        $query = LeavePermitApplication::with(['employee.basicData', 'leavePermitType', 'reviewer.basicData', 'logs.performer.basicData', 'backup.basicData', 'approvals.actor.basicData']);

        if (!$isHR || $request->has('my_only')) {
            $query->where('employee_id', $employeeId);
        } else if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->employee_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('year')) {
            // include_open: requests still waiting on a decision are listed whatever year they start in, so the
            // "N request" pending counter in the page header always matches what the inbox shows.
            if ($request->boolean('include_open')) {
                $query->where(function ($q) use ($request) {
                    $q->whereYear('start_date', $request->year)->orWhereIn('status', ['pending', 'revision']);
                });
            } else {
                $query->whereYear('start_date', $request->year);
            }
        }

        if ($request->filled('month')) {
            $query->whereMonth('start_date', $request->month);
        }

        if ($request->filled('type_id')) {
            $query->where('leave_permit_type_id', $request->type_id);
        }

        $loaded = $query->orderBy('created_at', 'desc')->get();

        // Quota context per (year, month) of the listed applications, loaded once for all their applicants - not once per row.
        $quotaContexts = [];
        foreach ($loaded->groupBy(fn ($a) => Carbon::parse($a->start_date)->format('Y-n')) as $key => $group) {
            [$ctxYear, $ctxMonth] = array_map('intval', explode('-', $key));
            $quotaContexts[$key] = $this->quotaSummaryContext($ctxYear, $ctxMonth, $group->pluck('employee_id')->unique()->values()->all());
        }

        // One workflow object for the whole list: it remembers the signed-in person's positions instead of reading them per row.
        $workflow = app(LeavePermitWorkflow::class);

        $applications = $loaded->map(function ($app) use ($quotaContexts, $workflow) {
            if ($app->employee) {
                $fullName = $app->employee->basicData ? $app->employee->basicData->full_name : null;
                $app->employee_display_name = $fullName ? "{$fullName} ({$app->employee->eci})" : $app->employee->eci;
            } else {
                $app->employee_display_name = "Emp #{$app->employee_id}";
            }

            // Preservation of type name in history log even if master type details changed or deactivated (Requirement 2)
            $app->type_name = $app->leavePermitType ? $app->leavePermitType->name : 'Unknown Type';

            $app->backup_display_name = $app->backup ? ($app->backup->basicData?->full_name ?: $app->backup->eci) : null;
            $app->steps = $app->approvals->map(fn ($a) => [
                'order' => $a->order_seq, 'name' => $a->step_name, 'status' => $a->status, 'notes' => $a->notes,
                'actor' => $a->actor ? ($a->actor->basicData?->full_name ?: $a->actor->eci) : null,
                'acted_at' => $a->acted_at?->format('d M Y H:i'),
            ])->values();
            $app->current_step_name = $app->currentApproval()?->step_name;
            // Can the signed-in person decide it now? (the page shows the buttons only then)
            $app->can_decide = $this->canDecide($app, $workflow);

            $year = (int) Carbon::parse($app->start_date)->format('Y');
            $month = (int) Carbon::parse($app->start_date)->format('n');
            $quotas = $this->calculateUserQuotaSummary($app->employee_id, $year, $month, $quotaContexts["$year-$month"]);

            $typeQuota = collect($quotas)->firstWhere('type_id', $app->leave_permit_type_id);

            if ($typeQuota) {
                $app->remaining_quota = $typeQuota['remaining_quota'];
                $app->is_event_based  = $typeQuota['is_event_based'];
                $app->is_within_quota = $typeQuota['is_event_based'] || ($typeQuota['remaining_quota'] >= $app->total_days);
            } else {
                $app->remaining_quota = 0.0;
                $app->is_event_based  = false;
                $app->is_within_quota = false;
            }

            return $app;
        });

        return response()->json([
            'success' => true,
            'data'    => $applications,
        ]);
    }

    /**
     * API: Store Application (Submit Leave / Permit)
     */
    public function storeApplication(Request $request)
    {
        $user = session('user');
        $currentEmpId = $user['id'] ?? null;

        $isHR = $this->menuCan('can_create');   // "Log Leave / Permit" box of hr_general.leave_permit

        $validated = $request->validate([
            'employee_id'          => 'nullable|exists:employee,employee_id',
            'leave_permit_type_id' => 'required|exists:leave_permit_types,id',
            'start_date'           => 'required|date',
            'end_date'             => 'required|date|after_or_equal:start_date',
            'reason'               => 'required|string|max:1000',
            'backup_employee_id'   => 'nullable|integer|exists:employee,employee_id',
            'no_backup'            => 'nullable|boolean',
            'handover_notes'       => 'nullable|string|max:2000',
            'notice_justification' => 'nullable|string|max:1000',
            'attachment'           => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:1024',
        ]);

        $applicantEmpId = ($isHR && !empty($validated['employee_id'])) ? (int) $validated['employee_id'] : $currentEmpId;

        if (!$applicantEmpId) {
            return response()->json(['success' => false, 'message' => 'Applicant employee ID is required.'], 422);
        }

        $startDate = Carbon::parse($validated['start_date']);
        $endDate   = Carbon::parse($validated['end_date']);
        $today     = Carbon::today();
        $year      = (int) $startDate->format('Y');
        $month     = (int) $startDate->format('n');

        if (!$isHR && $startDate->lt($today)) {
            return response()->json([
                'success' => false,
                'message' => 'Regular employees cannot submit leave or permit requests for past dates.',
            ], 422);
        }

        if ($request->input('day_type') === 'half' || $request->input('is_half_day') || $request->input('total_days') == 0.5) {
            $totalDays = 0.5;
        } else {
            $totalDays = $startDate->diffInDaysFiltered(function (Carbon $date) {
                return !$date->isWeekend();
            }, $endDate->copy()->addDay());

            if ($totalDays <= 0) $totalDays = 1.0;
        }

        $type = LeavePermitType::findOrFail($validated['leave_permit_type_id']);

        // Requirement 2: Inactive types cannot be chosen for new applications
        if (!$type->is_active) {
            return response()->json([
                'success' => false,
                'message' => "The leave/permit type '{$type->name}' is currently Nonactive and cannot be selected.",
            ], 422);
        }

        // Gender Check
        $applicantModel = Employee::with('basicData')->find($applicantEmpId);
        $empGender = $applicantModel && $applicantModel->basicData ? $this->normalizeGender($applicantModel->basicData->gender) : 'all';

        if ($type->gender_target !== 'all' && $type->gender_target !== $empGender) {
            return response()->json([
                'success' => false,
                'message' => "The leave/permit type '{$type->name}' is not applicable for your gender.",
            ], 422);
        }

        if ($type->requires_attachment && !$request->hasFile('attachment')) {
            return response()->json([
                'success' => false,
                'message' => "Attachment file (doctor's note / supporting document) is required for {$type->name}.",
            ], 422);
        }

        // Quota Limit Check
        $quotas = $this->calculateUserQuotaSummary($applicantEmpId, $year, $month);
        $typeQuota = collect($quotas)->firstWhere('type_id', $type->id);

        if ($typeQuota && !$typeQuota['is_event_based']) {
            if ($totalDays > $typeQuota['remaining_quota']) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot apply: Maximum quota for '{$type->name}' has already been reached. Requested: {$totalDays} day(s), Remaining: {$typeQuota['remaining_quota']} day(s).",
                ], 422);
            }
        }

        // Advance notice, backup and approval steps (see LeavePermitWorkflow). HR logging for someone else is never blocked.
        $workflow = app(LeavePermitWorkflow::class);
        $byHr = $isHR && $applicantEmpId !== (int) $currentEmpId;

        if ($problem = $this->planningProblem($workflow, $type, $applicantEmpId, $validated, $byHr, null)) {
            return response()->json(['success' => false, 'message' => $problem['message'], 'field' => $problem['field']], 422);
        }
        $notice = $workflow->noticeFor($validated['start_date'], $type, $byHr);

        $steps = $workflow->resolveSteps($applicantEmpId);
        if (is_string($steps)) {
            return response()->json(['success' => false, 'message' => $steps], 422);
        }

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('leave-permits', 'public');
        }

        $appNo = 'LP-' . date('Ym') . '-' . Str::padLeft(mt_rand(1, 9999), 4, '0');

        $application = LeavePermitApplication::create([
            'application_no'       => $appNo,
            'employee_id'          => $applicantEmpId,
            'leave_permit_type_id' => $type->id,
            'start_date'           => $startDate->format('Y-m-d'),
            'end_date'             => $endDate->format('Y-m-d'),
            'total_days'           => $totalDays,
            'reason'               => $validated['reason'],
            'backup_employee_id'   => $validated['backup_employee_id'] ?? null,
            'no_backup'            => !empty($validated['no_backup']) && empty($validated['backup_employee_id']),
            'handover_notes'       => trim((string) ($validated['handover_notes'] ?? '')) ?: null,
            'notice_days'          => $notice['days'],
            'notice_tier'          => $notice['tier'],
            'notice_justification' => trim((string) ($validated['notice_justification'] ?? '')) ?: null,
            'attachment_path'      => $attachmentPath,
            'status'               => 'pending',
        ]);

        LeavePermitLog::create([
            'application_id' => $application->id,
            'action'         => 'submitted',
            'performed_by'   => $currentEmpId,
            'notes'          => $isHR && $applicantEmpId !== $currentEmpId ? 'Submitted by HR on behalf of employee.' : 'Application submitted.',
        ]);

        if (in_array($notice['tier'], [LeavePermitWorkflow::TIER_URGENT, LeavePermitWorkflow::TIER_SHORT], true)) {
            LeavePermitLog::create([
                'application_id' => $application->id, 'action' => 'notice_flag', 'performed_by' => $currentEmpId,
                'notes' => ucfirst($notice['tier']) . " notice ({$notice['days']} day(s) ahead)." . ($application->notice_justification ? ' Reason: ' . $application->notice_justification : ''),
            ]);
        }

        $workflow->start($application, $steps);

        return response()->json([
            'success' => true,
            'message' => 'Leave/Permit application submitted successfully.',
            'data'    => $application->load(['leavePermitType', 'employee.basicData']),
        ]);
    }

    /**
     * The planning rules of one request: advance notice (with its justification) and the backup with handover notes.
     * Returns the first problem as ['field' => ..., 'message' => ...], or null when the request is fine.
     */
    private function planningProblem(LeavePermitWorkflow $workflow, LeavePermitType $type, int $applicantId, array $data, bool $byHr, ?int $ignoreId): ?array
    {
        $notice = $workflow->noticeFor($data['start_date'], $type, $byHr);
        $min = \App\Models\LeavePermitSetting::current()->justification_min_chars;

        if ($notice['blocked']) {
            return ['field' => 'start_date', 'message' => $notice['message']];
        }
        if ($notice['needs_justification'] && mb_strlen(trim((string) ($data['notice_justification'] ?? ''))) < $min) {
            return ['field' => 'notice_justification', 'message' => ($notice['message'] ?? 'A justification is required.') . " Write at least {$min} characters in the justification."];
        }

        $noBackup = !empty($data['no_backup']) && empty($data['backup_employee_id']);

        if ($type->requires_backup && !$byHr) {
            if (empty($data['backup_employee_id']) && !$noBackup) {
                return ['field' => 'backup_employee_id', 'message' => "{$type->name} needs a backup. Agree on one with a colleague first and choose their name, or choose \"No backup needed\" if you agreed that with your supervisor."];
            }
            if (!$noBackup && mb_strlen(trim((string) ($data['handover_notes'] ?? ''))) < 10) {
                return ['field' => 'handover_notes', 'message' => 'Write the handover notes: what your backup will take over while you are away (at least 10 characters).'];
            }
        }

        if (!empty($data['backup_employee_id'])) {
            if ($error = $workflow->backupProblem((int) $data['backup_employee_id'], $applicantId, $data['start_date'], $data['end_date'], $ignoreId)) {
                return ['field' => 'backup_employee_id', 'message' => $error];
            }
        }

        return null;
    }

    /** API: colleagues the requester can name as backup (search by name or ECI; marks those on leave in the dates). */
    public function backupCandidates(Request $request)
    {
        $id = (int) (session('user')['id'] ?? 0);
        // HR logging for someone else: the candidates are that employee's colleagues.
        if ($this->menuCan('can_create') && $request->filled('employee_id')) {
            $id = (int) $request->query('employee_id');
        }

        return response()->json(['success' => true, 'data' => app(LeavePermitWorkflow::class)->backupCandidates(
            $id, trim((string) $request->query('q', '')) ?: null, $request->query('start'), $request->query('end'),
        )]);
    }

    /** API: how much notice a start date gives for a type, so the form can warn before submit (the server decides again). */
    public function noticePreview(Request $request)
    {
        $request->validate(['type_id' => 'required|exists:leave_permit_types,id', 'start_date' => 'required|date']);
        $type = LeavePermitType::findOrFail($request->query('type_id'));
        $forId = (int) $request->query('employee_id', 0);
        $byHr = $this->menuCan('can_create') && $forId > 0 && $forId !== (int) (session('user')['id'] ?? 0);

        return response()->json(['success' => true, 'data' => app(LeavePermitWorkflow::class)->noticeFor($request->query('start_date'), $type, $byHr)
            + ['min_chars' => \App\Models\LeavePermitSetting::current()->justification_min_chars]]);
    }

    /**
     * Notify the applicant about a decision (approved / rejected / revision requested) on their application.
     */
    private function notifyEmployeeOfDecision(LeavePermitApplication $application, string $outcome, ?int $performedBy, ?string $notes = null): void
    {
        try {
            $type = match ($outcome) {
                'approved' => 'leave_permit_approved',
                'rejected' => 'leave_permit_rejected',
                'revision' => 'leave_permit_revision',
                default    => null,
            };
            if (!$type) return;

            $reviewer     = $performedBy ? Employee::with('basicData')->find($performedBy) : null;
            $reviewerName = $reviewer && $reviewer->basicData ? $reviewer->basicData->full_name : ($reviewer->eci ?? 'HR');

            $preview = match ($outcome) {
                'approved' => "Your application {$application->application_no} was approved by {$reviewerName}.",
                'rejected' => "Your application {$application->application_no} was rejected by {$reviewerName}." . ($notes ? " Reason: {$notes}" : ''),
                'revision' => "Revision requested for your application {$application->application_no} by {$reviewerName}." . ($notes ? " Note: {$notes}" : ''),
            };

            Notification::create([
                'employee_id'      => $application->employee_id,
                'type'             => $type,
                'from_employee_id' => $performedBy,
                'from_name'        => $reviewerName,
                'preview'          => $preview,
                'link'             => '/my-leave-permit',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to notify employee of leave/permit decision.', [
                'application_id' => $application->id,
                'outcome'        => $outcome,
                'message'        => $e->getMessage(),
            ]);
        }
    }

    /**
     * API: Update application details (HR or Employee)
     */
    public function updateApplication(Request $request, $id)
    {
        $user = session('user');
        $currentEmpId = $user['id'] ?? null;

        $isHR = $this->menuCan('can_edit');     // "Edit" box of hr_general.leave_permit

        $application = LeavePermitApplication::findOrFail($id);

        // Pengajuan orang lain hanya boleh diubah HR.
        if (!$isHR && (int) $application->employee_id !== (int) $currentEmpId) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        if ($application->status === 'cancelled') {
            return response()->json(['success' => false, 'message' => 'Cancelled applications cannot be edited.'], 422);
        }

        if (!$isHR && !in_array($application->status, ['pending', 'revision'])) {
            return response()->json(['success' => false, 'message' => 'Only applications in Pending or Revision status can be updated by employees.'], 422);
        }

        $validated = $request->validate([
            'leave_permit_type_id' => 'required|exists:leave_permit_types,id',
            'start_date'           => 'required|date',
            'end_date'             => 'required|date|after_or_equal:start_date',
            'reason'               => 'required|string|max:1000',
            'backup_employee_id'   => 'nullable|integer|exists:employee,employee_id',
            'no_backup'            => 'nullable|boolean',
            'handover_notes'       => 'nullable|string|max:2000',
            'notice_justification' => 'nullable|string|max:1000',
            'status'               => 'nullable|in:pending,approved,rejected,revision',
            'attachment'           => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:1024',
        ]);

        $startDate = Carbon::parse($validated['start_date']);
        $endDate   = Carbon::parse($validated['end_date']);

        if ($request->input('day_type') === 'half' || $request->input('is_half_day') || $request->input('total_days') == 0.5) {
            $totalDays = 0.5;
        } else {
            $totalDays = $startDate->diffInDaysFiltered(function (Carbon $date) {
                return !$date->isWeekend();
            }, $endDate->copy()->addDay());

            if ($totalDays <= 0) $totalDays = 1.0;
        }

        $type = LeavePermitType::findOrFail($validated['leave_permit_type_id']);

        // An employee's edit goes through the same planning rules as a new request, and the approval starts again from step 1.
        $workflow = app(LeavePermitWorkflow::class);
        $steps = null;
        $notice = $workflow->noticeFor($validated['start_date'], $type, false);
        if (!$isHR) {
            if ($startDate->lt(Carbon::today())) {
                return response()->json(['success' => false, 'message' => 'Regular employees cannot move a request to a past date.'], 422);
            }
            if ($problem = $this->planningProblem($workflow, $type, (int) $application->employee_id, $validated, false, (int) $application->id)) {
                return response()->json(['success' => false, 'message' => $problem['message'], 'field' => $problem['field']], 422);
            }
            $steps = $workflow->resolveSteps((int) $application->employee_id);
            if (is_string($steps)) {
                return response()->json(['success' => false, 'message' => $steps], 422);
            }
        }

        if ($request->hasFile('attachment')) {
            $application->attachment_path = $request->file('attachment')->store('leave_permits', 'public');
        }

        $application->backup_employee_id   = $validated['backup_employee_id'] ?? null;
        $application->no_backup            = !empty($validated['no_backup']) && empty($validated['backup_employee_id']);
        $application->handover_notes       = trim((string) ($validated['handover_notes'] ?? '')) ?: null;
        $application->notice_days          = $notice['days'];
        $application->notice_tier          = $notice['tier'];
        $application->notice_justification = trim((string) ($validated['notice_justification'] ?? '')) ?: null;

        $application->leave_permit_type_id = $type->id;
        $application->start_date           = $startDate->format('Y-m-d');
        $application->end_date             = $endDate->format('Y-m-d');
        $application->total_days           = $totalDays;
        $application->reason               = $validated['reason'];

        if ($isHR && !empty($validated['status'])) {
            $application->status = $validated['status'];
        }

        $application->save();

        LeavePermitLog::create([
            'application_id' => $application->id,
            'action'         => 'updated',
            'performed_by'   => $currentEmpId,
            'notes'          => $steps ? 'Application details updated. The approval starts again from the first step.' : 'Application details updated.',
        ]);

        if ($steps) {
            $workflow->start($application, $steps);
        }

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully.',
            'data'    => $application->load(['leavePermitType', 'employee.basicData']),
        ]);
    }

    /**
     * Shared decision step for approve / reject / revision.
     *
     * The status change and its audit log row are written in ONE transaction, on a row that is
     * locked first. Two reviewers clicking at the same moment can therefore never both pass the
     * "still pending" check, and a failure half way never leaves a decided application without its log.
     * Notifications are sent after commit; they swallow their own errors.
     *
     * @return array{0:?LeavePermitApplication,1:?\Illuminate\Http\JsonResponse} [application, error response]
     */
    private function decide($id, string $status, string $logAction, ?int $currentEmp, ?string $notes): array
    {
        $application = DB::transaction(function () use ($id, $status, $logAction, $currentEmp, $notes) {
            $application = LeavePermitApplication::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($application->status !== 'pending') {
                return $application->status; // string = refused, nothing written
            }

            $application->status      = $status;
            $application->reviewed_by = $currentEmp;
            $application->reviewed_at = now();
            $application->save();

            LeavePermitLog::create([
                'application_id' => $application->id,
                'action'         => $logAction,
                'performed_by'   => $currentEmp,
                'notes'          => $notes,
            ]);

            return $application;
        });

        if (is_string($application)) {
            return [null, response()->json([
                'success' => false,
                'message' => 'This application is already ' . $application . ' and can no longer be decided. Only pending applications can be approved, rejected or sent back for revision.',
            ], 422)];
        }

        return [$application, null];
    }

    /**
     * Applications that carry approval steps are decided step by step by the people the workflow names (LeavePermitWorkflow).
     * Older applications, submitted before the workflow existed, have no steps and keep the previous rule: a holder of the
     * Edit box of the Approval Inbox tab decides them.
     */
    private function usesSteps(LeavePermitApplication $application): bool
    {
        return $application->approvals()->exists();
    }

    /** Whether the signed-in person may decide this application right now (for the buttons). */
    private function canDecide(LeavePermitApplication $application, ?LeavePermitWorkflow $workflow = null): bool
    {
        $id = (int) (session('user')['id'] ?? 0);
        if (!$application->isOpen()) {
            return false;
        }

        return $application->approvals->isNotEmpty()
            ? ($workflow ?? app(LeavePermitWorkflow::class))->canAct($application, $id)['allowed']
            : $this->menuCan('can_edit', 'hr_general.leave_permit.tab-inbox');
    }

    /** API: Approve the step that waits (or, for an old application without steps, approve it as HR). */
    public function approveApplication(Request $request, $id)
    {
        $currentEmp = (int) (session('user')['id'] ?? 0);
        $application = LeavePermitApplication::findOrFail($id);

        if ($this->usesSteps($application)) {
            $result = app(LeavePermitWorkflow::class)->approve($application, $currentEmp, $request->input('notes'));
            if (!$result['allowed']) {
                return response()->json(['success' => false, 'message' => $result['reason']], 422);
            }

            return response()->json([
                'success' => true,
                'message' => $result['completed'] ? 'Leave/permit application approved. The employee, their supervisor and the backup were notified.' : 'Step approved. The application now waits for the next approver.',
                'data'    => $application->fresh(),
            ]);
        }

        if (!$this->menuCan('can_edit', 'hr_general.leave_permit.tab-inbox')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        [$application, $error] = $this->decide($id, 'approved', 'approved', $currentEmp, $request->input('notes', 'Application approved by HR.'));
        if ($error) return $error;

        $this->notifyEmployeeOfDecision($application, 'approved', $currentEmp, $request->input('notes'));

        return response()->json([
            'success' => true,
            'message' => 'Leave/permit application approved successfully.',
            'data'    => $application,
        ]);
    }

    /** API: Reject the application. */
    public function rejectApplication(RejectApplicationRequest $request, $id)
    {
        $currentEmp = (int) (session('user')['id'] ?? 0);
        $validated = $request->validated();
        $application = LeavePermitApplication::findOrFail($id);

        if ($this->usesSteps($application)) {
            $result = app(LeavePermitWorkflow::class)->close($application, $currentEmp, 'rejected', $validated['rejection_reason']);
            if (!$result['allowed']) {
                return response()->json(['success' => false, 'message' => $result['reason']], 422);
            }

            return response()->json(['success' => true, 'message' => 'Leave/permit application rejected.', 'data' => $application->fresh()]);
        }

        if (!$this->menuCan('can_edit', 'hr_general.leave_permit.tab-inbox')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        [$application, $error] = $this->decide($id, 'rejected', 'rejected', $currentEmp, $validated['rejection_reason']);
        if ($error) return $error;

        $this->notifyEmployeeOfDecision($application, 'rejected', $currentEmp, $validated['rejection_reason']);

        return response()->json([
            'success' => true,
            'message' => 'Leave/permit application rejected.',
            'data'    => $application,
        ]);
    }

    /** API: Send the application back to the employee for edit. */
    public function requestRevision(RequestRevisionRequest $request, $id)
    {
        $currentEmp = (int) (session('user')['id'] ?? 0);
        $validated = $request->validated();
        $application = LeavePermitApplication::findOrFail($id);

        if ($this->usesSteps($application)) {
            $result = app(LeavePermitWorkflow::class)->close($application, $currentEmp, 'revision', $validated['revision_notes']);
            if (!$result['allowed']) {
                return response()->json(['success' => false, 'message' => $result['reason']], 422);
            }

            return response()->json(['success' => true, 'message' => 'Revision request sent to employee.', 'data' => $application->fresh()]);
        }

        if (!$this->menuCan('can_edit', 'hr_general.leave_permit.tab-inbox')) {
            return response()->json(['success' => false, 'message' => 'Access denied.'], 403);
        }

        [$application, $error] = $this->decide($id, 'revision', 'revision_requested', $currentEmp, $validated['revision_notes']);
        if ($error) return $error;

        $this->notifyEmployeeOfDecision($application, 'revision', $currentEmp, $validated['revision_notes']);

        return response()->json([
            'success' => true,
            'message' => 'Revision request sent to employee.',
            'data'    => $application,
        ]);
    }

    /**
     * API: HR Monthly & Yearly Reports
     */
    public function getReport(Request $request)
    {
        $year  = (int) $request->input('year', date('Y'));
        $month = $request->filled('month') ? (int) $request->month : null;

        $query = LeavePermitApplication::with(['employee.basicData', 'leavePermitType'])
            ->whereYear('start_date', $year);

        if ($month) {
            $query->whereMonth('start_date', $month);
        }

        $applications = $query->get();

        $stats = [
            'total_applications'         => $applications->count(),
            'approved_count'             => $applications->where('status', 'approved')->count(),
            'pending_count'              => $applications->where('status', 'pending')->count(),
            'rejected_count'             => $applications->where('status', 'rejected')->count(),
            'revision_count'             => $applications->where('status', 'revision')->count(),
            'approved_days'              => (float) $applications->where('status', 'approved')->sum('total_days'),
            'total_requesting_employees' => $applications->pluck('employee_id')->unique()->count(),
            'approved_employees'         => $applications->where('status', 'approved')->pluck('employee_id')->unique()->count(),
        ];

        $byType = $applications->groupBy('leave_permit_type_id')->map(function ($items) {
            $first = $items->first();
            return [
                'type_id'        => $first->leave_permit_type_id,
                'type_code'      => $first->leavePermitType->code ?? 'UNK',
                'type_name'      => $first->leavePermitType->name ?? 'Unknown',
                'category'       => $first->leavePermitType->category ?? 'leave',
                'total_count'    => $items->count(),
                'approved_count' => $items->where('status', 'approved')->count(),
                'approved_days'  => (float) $items->where('status', 'approved')->sum('total_days'),
                'pending_count'  => $items->where('status', 'pending')->count(),
            ];
        })->values();

        $byEmployee = $applications->groupBy('employee_id')->map(function ($items) {
            $first = $items->first();
            $empName = $first->employee && $first->employee->basicData
                ? $first->employee->basicData->full_name
                : ($first->employee ? $first->employee->eci : 'Emp #' . $first->employee_id);
            $eci = $first->employee ? $first->employee->eci : '-';
            return [
                'employee_id'    => $first->employee_id,
                'eci'            => $eci,
                'employee_name'  => $empName,
                'total_apps'     => $items->count(),
                'approved_days'  => (float) $items->where('status', 'approved')->sum('total_days'),
                'pending_days'   => (float) $items->where('status', 'pending')->sum('total_days'),
                'rejected_apps'  => $items->where('status', 'rejected')->count(),
            ];
        })->values();

        $monthNames = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];
        $byMonth = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthApps = $applications->filter(function ($app) use ($m) {
                return (int) Carbon::parse($app->start_date)->format('n') === $m;
            });
            $byMonth[] = [
                'month_num'        => $m,
                'month_name'       => $monthNames[$m],
                'total_apps'       => $monthApps->count(),
                'approved_days'    => (float) $monthApps->where('status', 'approved')->sum('total_days'),
                'unique_employees' => $monthApps->pluck('employee_id')->unique()->count(),
            ];
        }

        return response()->json([
            'success'      => true,
            'year'         => $year,
            'month'        => $month,
            'stats'        => $stats,
            'by_type'      => $byType,
            'by_employee'  => $byEmployee,
            'by_month'     => $byMonth,
            'applications' => $applications,
        ]);
    }
}
