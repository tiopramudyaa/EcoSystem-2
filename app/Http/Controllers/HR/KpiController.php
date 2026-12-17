<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeBasicData;
use App\Models\KpiEvaluation;
use App\Models\KpiEvaluationDetail;
use App\Models\KpiTemplate;
use App\Support\KpiAssignments;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HR KPI Controller
 *
 * Handles the HR-side of KPI management:
 *   - Dashboard with aggregated performance analytics
 *   - Evaluation list (create, review, approve, reject)
 *   - Excel export
 *
 * All data-mutation routes use POST (no PUT/DELETE per project convention).
 */
class KpiController extends Controller
{
    // ── Dashboard ────────────────────────────────────────────────────────────

    /**
     * KPI Evaluation Dashboard (HR view).
     * Period is selected via month/year picker; defaults to current month.
     */
    public function dashboard(Request $request)
    {
        $user = session('user');

        $periodMonth = $request->query('period', Carbon::now()->format('Y-m'));

        try {
            $period = Carbon::createFromFormat('Y-m', $periodMonth);
        } catch (\Exception $e) {
            $period = Carbon::now();
            $periodMonth = $period->format('Y-m');
        }

        $employeeId       = $user['id'] ?? null;
        $canCreate        = $this->can('general.kpi-evaluation.create');
        $canReview        = $this->can('general.kpi-evaluation.review');
        $canApprove       = $this->can('general.kpi-evaluation.approve');
        $isSupervisorOnly = !($canCreate || $canApprove);

        // Coverage follows template targeting: materialise / prune the period's
        // evaluations so the table only ever *shows* what the templates dictate.
        // It walks every active employee against every template, so it runs on a plain page open only - not on each
        // search / filter / page change (the Re-sync button is there to force it).
        $isRefine = $request->hasAny(['search', 'position', 'supervisor', 'supervisor_id', 'template_ids', 'template_id', 'types', 'status', 'page', 'per_page']);
        if ($canCreate && !$isRefine) {
            KpiAssignments::syncPeriod($periodMonth, $employeeId, true);
        }

        $filterType     = $request->query('filter_type', 'all');
        $search         = $request->query('search', '');
        $statusFilter   = $request->query('status', '');
        $projectId      = $request->query('project_id', '');
        $positionFilter = $request->query('position', '');
        $roleId         = $request->query('role_id', '');
        // Multi-select: template_ids[] (legacy single template_id still honoured)
        // and types[] (self | lead | upward | peer, matching the row badges).
        $templateIds    = array_values(array_filter(array_map('intval', (array) ($request->query('template_ids') ?? $request->query('template_id', [])))));
        $typeFilters    = array_values(array_intersect((array) $request->query('types', []), ['self', 'lead', 'upward', 'peer']));
        $supervisorId   = $request->query('supervisor', $request->query('supervisor_id', ''));

        // Scope determination (Supervisor defaults to 'my_team')
        if ($filterType === 'my_team' || $request->query('scope') === 'my_team') {
            $scope = 'my_team';
        } elseif ($isSupervisorOnly) {
            $scope = 'my_team';
        } else {
            $scope = $request->query('scope', 'all');
        }

        // ── Summary counts ───────────────────────────────────────────────────
        $totalEmployees = Employee::where('is_active', true)->count();

        $evaluations = KpiEvaluation::where('period_month', $periodMonth)->get();

        $countCreated     = $evaluations->count();
        $countNotCreated  = Employee::where('is_active', true)
            ->whereDoesntHave('kpiEvaluations', fn ($k) => $k->where('period_month', $periodMonth))->count();
        $countDraft       = $evaluations->where('status', KpiEvaluation::STATUS_DRAFT)->count();
        $countSelfAssessed = $evaluations->where('status', KpiEvaluation::STATUS_SELF_ASSESSED)->count();
        $countReviewed    = $evaluations->where('status', KpiEvaluation::STATUS_REVIEWED)->count();
        $countCompleted   = $evaluations->where('status', KpiEvaluation::STATUS_COMPLETED)->count();
        $countApproved    = $evaluations->where('status', KpiEvaluation::STATUS_HR_APPROVED)->count();
        $countRejected    = $evaluations->where('status', KpiEvaluation::STATUS_HR_REJECTED)->count();
        $countSubmitted   = $countCompleted + $countSelfAssessed + $countReviewed;

        // Average score of approved evaluations
        $avgScore = KpiEvaluation::where('period_month', $periodMonth)
            ->where('status', KpiEvaluation::STATUS_HR_APPROVED)
            ->whereNotNull('overall_score')
            ->avg('overall_score');

        // ── Score by department (for bar chart) ──────────────────────────────
        $scoreByDept = $this->getScoreByDepartment($periodMonth);

        // ── Monthly trend (last 6 months) ─────────────────────────────────────
        $monthlyTrend = $this->getMonthlyTrend(6);

        // ── Active templates ─────────────────────────────────────────────────
        $activeTemplates = KpiTemplate::where('is_active', true)->startedBy($periodMonth)->withCount('indicators')->get();

        // ── Active employees query for coverage table (with multi-filter support) ──
        $empQuery = Employee::with(['basicData', 'deliveryProjects', 'kpiEvaluations', 'roles'])
            ->where('is_active', true);

        // Scope filter
        if ($scope === 'my_team' && $employeeId) {
            $empQuery->where(function ($q) use ($employeeId, $periodMonth) {
                $q->whereHas('basicData', fn($b) => $b->where('direct_supervision', $employeeId))
                  ->orWhereHas('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth)->where('supervisor_id', $employeeId));
            });
        }

        // Filter by Employee Search (Name or ECI)
        if ($search) {
            $empQuery->where(function ($q) use ($search) {
                $q->where('eci', 'like', "%{$search}%")
                  ->orWhereHas('basicData', function ($b) use ($search) {
                      $b->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nick_name', 'like', "%{$search}%")
                        ->orWhere('position', 'like', "%{$search}%")
                        ->orWhere('department', 'like', "%{$search}%");
                  });
            });
        }

        // Filter by Position
        if ($positionFilter) {
            $empQuery->whereHas('basicData', fn($b) => $b->where('position', $positionFilter));
        }

        // Filter by Supervisor (text search by name, ECI, or employee_id)
        if ($supervisorId) {
            $matchedSupIds = Employee::where(function ($sq) use ($supervisorId) {
                $sq->where('eci', 'like', "%{$supervisorId}%")
                   ->orWhere('employee_id', $supervisorId)
                   ->orWhereHas('basicData', function ($b) use ($supervisorId) {
                       $b->where('first_name', 'like', "%{$supervisorId}%")
                         ->orWhere('last_name', 'like', "%{$supervisorId}%")
                         ->orWhere('nick_name', 'like', "%{$supervisorId}%");
                   });
            })->pluck('employee_id');

            $empQuery->where(function ($q) use ($matchedSupIds, $periodMonth) {
                $q->whereHas('basicData', fn($b) => $b->whereIn('direct_supervision', $matchedSupIds))
                  ->orWhereHas('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth)->whereIn('supervisor_id', $matchedSupIds))
                  // the Supervisor column shows the project manager first ("Project" badge), so filter on that too
                  ->orWhereHas('deliveryProjects', fn($p) => $p->whereIn('project_manager_id', $matchedSupIds));
            });
        }

        // Filter by Template (any of the picked templates)
        if ($templateIds) {
            $empQuery->whereHas('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth)->whereIn('template_id', $templateIds));
        }

        // Filter by assessment type badge (any of the picked types)
        if ($typeFilters) {
            $typeMap = ['self' => 'self', 'lead' => 'supervisor', 'upward' => 'upward', 'peer' => 'peer'];
            $targetTypes = array_map(fn($t) => $typeMap[$t], $typeFilters);
            $empQuery->whereHas('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth)
                ->whereHas('template', fn($t) => $t->whereIn('target_type', $targetTypes)));
        }

        // Filter by Role
        if ($roleId) {
            $empQuery->whereHas('roles', fn($rq) => $rq->where('employee_role.id', $roleId));
        }

        // Filter by Project
        if ($projectId) {
            $empQuery->whereHas('deliveryProjects', fn($pq) => $pq->where('delivery_projects.id', $projectId));
        }

        // Filter by Status
        if ($statusFilter) {
            if ($statusFilter === 'not_created') {
                $empQuery->whereDoesntHave('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth));
            } else {
                $empQuery->whereHas('kpiEvaluations', fn($k) => $k->where('period_month', $periodMonth)->where('status', $statusFilter));
            }
        }

        // Rows per page configuration (default 10 as per design)
        $perPage = (int) $request->query('per_page', 10);
        if (!in_array($perPage, [5, 10, 15, 20, 25, 50])) {
            $perPage = 10;
        }

        // Paginate active employees for coverage table (with sorting by basicData name)
        $activeEmployees = (clone $empQuery)
            ->leftJoin('employee_basic_data as bd', 'employee.employee_id', '=', 'bd.employee_id')
            ->select('employee.*')
            ->orderBy('bd.first_name', 'asc')
            ->orderBy('bd.last_name', 'asc')
            ->paginate($perPage)
            ->withQueryString();

        // ── Evaluations of the period for the employees on THIS page (the table only reads them per listed employee) ──
        $recentEvaluations = KpiEvaluation::with(['employee.basicData', 'supervisor.basicData', 'template', 'details'])
            ->where('period_month', $periodMonth)
            ->whereIn('employee_id', collect($activeEmployees->items())->pluck('employee_id'))
            ->get();

        // ── Resolve each employee's reporting-line leader to a name ──────────
        // Derived, display only: project manager → employee_basic_data
        // .direct_supervision → none. Changed only from master employee data.
        $reportsToMap = $this->resolveReportsTo(collect($activeEmployees->items()));

        $hasActiveFilters = $search !== '' || $positionFilter !== '' || $statusFilter !== ''
            || $supervisorId !== '' || !empty($templateIds) || !empty($typeFilters);

        // ── Employee Positions for position dropdown ──────────────────────────
        $positions = \App\Models\EmployeeBasicData::whereNotNull('position')
            ->where('position', '!=', '')
            ->whereIn('employee_id', Employee::where('is_active', true)->select('employee_id'))
            ->distinct()
            ->orderBy('position')
            ->pluck('position');

        return view('hr-general.kpi.dashboard', compact(
            'user',
            'periodMonth',
            'period',
            'totalEmployees',
            'countCreated',
            'countNotCreated',
            'countDraft',
            'countSelfAssessed',
            'countReviewed',
            'countCompleted',
            'countApproved',
            'countRejected',
            'countSubmitted',
            'avgScore',
            'scoreByDept',
            'monthlyTrend',
            'recentEvaluations',
            'activeTemplates',
            'reportsToMap',
            'hasActiveFilters',
            'activeEmployees',
            'scope',
            'filterType',
            'search',
            'statusFilter',
            'projectId',
            'positionFilter',
            'roleId',
            'templateIds',
            'supervisorId',
            'typeFilters',
            'perPage',
            'positions',
            'isSupervisorOnly',
            'canCreate',
            'canReview',
            'canApprove'
        ));
    }

    // ── Evaluation List (Redirected to Unified Dashboard) ────────────────────

    /**
     * Evaluation list is now unified inside dashboard. Redirect to main KPI Evaluation index.
     */
    public function evaluationList(Request $request)
    {
        return redirect()->route('general.kpi-evaluation.index', $request->query());
    }

    // ── Create Evaluation ─────────────────────────────────────────────────────

    /**
     * POST: Create a new KPI evaluation record for an employee.
     * HR selects employee, template, period, and assigns a supervisor.
     */
    public function storeEvaluation(Request $request)
    {
        $request->validate([
            'template_id'        => 'required|integer|exists:kpi_templates,id',
            'period_month'       => 'required|string|regex:/^\d{4}-\d{2}$/',
            'supervisor_id'      => 'nullable|integer',
            'self_deadline'      => 'nullable|date',
            'supervisor_deadline'=> 'nullable|date',
        ]);

        $user = session('user');

        // Resolve target employee IDs (single employee_id, array of employee_ids, or array of role_ids)
        $employeeIds = [];

        if ($request->filled('employee_ids') && is_array($request->employee_ids)) {
            $employeeIds = array_filter(array_map('intval', $request->employee_ids));
        } elseif ($request->filled('employee_id')) {
            $employeeIds = [(int) $request->employee_id];
        } elseif ($request->filled('role_ids') && is_array($request->role_ids)) {
            $roleIds = array_filter(array_map('intval', $request->role_ids));
            $employeeIds = Employee::where('is_active', true)
                ->whereHas('roles', fn($q) => $q->whereIn('employee_role.id', $roleIds))
                ->pluck('employee_id')
                ->toArray();
        }

        if (empty($employeeIds)) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Please select at least one employee or role.'], 422);
            }
            return redirect()->back()->with('error', 'Please select at least one employee or role.');
        }

        $template = KpiTemplate::with('indicators')->findOrFail($request->template_id);
        $createdCount = 0;
        $skippedCount = 0;

        // Who already holds this template for the period, and (when no supervisor was chosen) the people whose supervisor is
        // looked up: read once for the whole selection instead of once per employee.
        $holders = KpiEvaluation::whereIn('employee_id', $employeeIds)
            ->where('period_month', $request->period_month)
            ->where('template_id', $template->id)
            ->pluck('employee_id')->flip()->all();
        $people = $request->supervisor_id
            ? collect()
            : Employee::with('basicData')->whereIn('employee_id', $employeeIds)->get()->keyBy('employee_id');

        DB::beginTransaction();
        try {
            foreach ($employeeIds as $empId) {
                // Duplicate = same employee already holds THIS template for the period.
                // A different template (e.g. Self vs Lead) is a separate assignment
                // and is allowed alongside existing ones.
                if (isset($holders[$empId])) {
                    $skippedCount++;
                    continue;
                }
                $holders[$empId] = true;

                // Default supervisor_id if not explicitly passed
                $supId = $request->supervisor_id;
                if (!$supId) {
                    $empModel = $people->get($empId);
                    $supId = $empModel?->basicData?->supervisorEmployeeId() ?: ($user['id'] ?? 1);
                }

                $evaluation = KpiEvaluation::create([
                    'employee_id'        => $empId,
                    'template_id'        => $template->id,
                    'period_month'       => $request->period_month,
                    'supervisor_id'      => $supId,
                    'status'             => KpiEvaluation::STATUS_DRAFT,
                    'is_anonymous'       => $template->is_anonymous,
                    'self_deadline'      => $request->self_deadline ?: null,
                    'supervisor_deadline'=> $request->supervisor_deadline ?: null,
                    'created_by'         => $user['id'] ?? null,
                ]);

                if ($template->indicators->isNotEmpty()) {
                    KpiEvaluationDetail::insert($template->indicators->map(fn ($indicator) => [
                        'evaluation_id' => $evaluation->id,
                        'indicator_id'  => $indicator->id,
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ])->all());
                }
                $createdCount++;
            }

            DB::commit();

            $msg = "KPI evaluation created for {$createdCount} employee(s).";
            if ($skippedCount > 0) {
                $msg .= " ({$skippedCount} skipped as already existing for this period).";
            }

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }
            return redirect()->back()->with('success', $msg);

        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Failed to create evaluations: ' . $e->getMessage()], 500);
            }
return redirect()->back()->with('error', 'Failed to create evaluations.');
        }
    }

    /**
     * POST: Update self/supervisor deadline for an existing evaluation.
     * HR can call this to extend missed deadlines without re-assigning.
     */
    public function updateDeadline(Request $request, int $id)
    {
        $request->validate([
            'self_deadline'       => 'nullable|date',
            'supervisor_deadline' => 'nullable|date',
        ]);

        $evaluation = KpiEvaluation::findOrFail($id);

        if ($request->filled('self_deadline')) {
            $evaluation->self_deadline = $request->self_deadline;
        }
        if ($request->filled('supervisor_deadline')) {
            $evaluation->supervisor_deadline = $request->supervisor_deadline;
        }
        $evaluation->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Deadline updated.',
                'self_deadline'       => $evaluation->self_deadline?->format('d M Y'),
                'supervisor_deadline' => $evaluation->supervisor_deadline?->format('d M Y'),
            ]);
        }
        return redirect()->back()->with('success', 'Deadline updated successfully.');
    }

    /**
     * POST: Update evaluation template ID.
     */
    public function updateTemplate(Request $request, int $id)
    {
        $request->validate([
            'template_id' => 'required|integer|exists:kpi_templates,id',
        ]);

        $eval = KpiEvaluation::findOrFail($id);
        $eval->template_id = $request->template_id;
        $eval->save();

        // If draft/rejected and self-assessment not yet submitted, re-sync indicators from new template
        if (in_array($eval->status, [KpiEvaluation::STATUS_DRAFT, KpiEvaluation::STATUS_HR_REJECTED]) && !$eval->hasSelfAssessment()) {
            KpiEvaluationDetail::where('evaluation_id', $eval->id)->delete();
            $template = KpiTemplate::with('indicators')->find($request->template_id);
            if ($template) {
                foreach ($template->indicators as $indicator) {
                    KpiEvaluationDetail::create([
                        'evaluation_id' => $eval->id,
                        'indicator_id'  => $indicator->id,
                    ]);
                }
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'KPI Template updated successfully.',
            ]);
        }
        return redirect()->back()->with('success', 'KPI Template updated successfully.');
    }

    // ── Review / Supervisor Scoring ───────────────────────────────────────────

    /**
     * Show the supervisor scoring form.
     */
    public function reviewEvaluation(int $id)
    {
        $user = session('user');

        $evaluation = KpiEvaluation::with([
            'employee.basicData',
            'supervisor.basicData',
            'template.indicators',
            'template.scoringScales',
            'details.indicator',
        ])->findOrFail($id);

        $canApprove = $this->can('general.kpi-evaluation.approve');

        // The assigned lead (who is not HR / admin) works from My KPI, not from this
        // HR review-and-approve page.
        if (!$canApprove && empty($user['is_admin'])
            && (int) ($user['id'] ?? 0) === (int) $evaluation->supervisor_id
            && (int) $evaluation->employee_id !== (int) ($user['id'] ?? 0)
            && !$evaluation->isUpwardType()) {
            return redirect()->route(
                ($evaluation->template?->target_type ?? '') === 'peer' ? 'general.my-kpi.peer-review' : 'general.my-kpi.lead-review',
                $evaluation->id
            );
        }

        // Upward assessments are filled by the rater via the self-assessment
        // pathway (see KpiEvaluation::usesSelfFields). HR reviews the group of
        // sibling submissions here and publishes their average - the subject
        // (supervisor_id) never sees this list.
        $siblingUpwardEvaluations = collect();
        if ($evaluation->isUpwardType()) {
            $siblingUpwardEvaluations = KpiEvaluation::with('employee.basicData')
                ->where('template_id', $evaluation->template_id)
                ->where('supervisor_id', $evaluation->supervisor_id)
                ->where('period_month', $evaluation->period_month)
                ->get();
        }

        return view('hr-general.kpi.review', compact(
            'user',
            'evaluation',
            'canApprove',
            'siblingUpwardEvaluations'
        ));
    }

    /**
     * POST: Save supervisor scores for an evaluation.
     */
    public function submitReview(Request $request, int $id)
    {
        $user = session('user');
        $userId = (int) ($user['id'] ?? 0);

        $evaluation = KpiEvaluation::with(['details.indicator', 'template'])->findOrFail($id);

        // Upward evaluations are filled by the rater via the self-assessment
        // pathway (self_* fields), never here.
        if ($evaluation->isUpwardType()) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Upward evaluations are filled via the self-assessment form, not the supervisor review form.',
                ], 422);
            }
            return redirect()->back()->with('error', 'Upward evaluations are filled via the self-assessment form.');
        }

        // Security check: employees cannot evaluate themselves as supervisor
        if ($userId === (int) $evaluation->employee_id && empty($user['is_admin'])) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employees cannot evaluate their own KPI as a supervisor.',
                ], 403);
            }
            return redirect()->back()->with('error', 'Employees cannot evaluate their own KPI as a supervisor.');
        }

        // A lead (not HR / admin) can no longer change an assessment once it has
        // been submitted to HR; only a saved draft stays editable.
        $isHrOrAdmin = !empty($user['is_admin']) || $this->can('general.kpi-evaluation.approve');
        if (!$isHrOrAdmin && $userId === (int) $evaluation->supervisor_id && $evaluation->hasSupervisorReview()) {
            $msg = 'This assessment was already submitted to HR and can no longer be changed.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 403);
            }
            return redirect()->back()->with('error', $msg);
        }

        // 'draft' saves the scores privately (HR sees nothing yet); 'submit' sends to HR.
        $action = $request->input('action', 'submit') === 'draft' ? 'draft' : 'submit';

        // Validate scores array
        $request->validate([
            'scores'          => 'required|array',
            'scores.*.rating' => 'nullable|numeric|min:0|max:100',
            'scores.*.actual' => 'nullable|string|max:255',
            'scores.*.score'  => 'nullable|numeric|min:0|max:100',
            'scores.*.notes'  => 'nullable|string|max:500',
            'general_notes'   => 'nullable|string|max:2000',
        ]);

        $scaleMax = $evaluation->template?->scaleMax() ?: 5;

        DB::beginTransaction();
        try {
            $now = now();

            foreach ($request->scores as $detailId => $data) {
                $detail = $evaluation->details->where('id', (int) $detailId)->first();
                if (!$detail) continue;

                // Paragraph indicators: keep only the note.
                if ($detail->indicator && $detail->indicator->isParagraph()) {
                    $detail->supervisor_notes        = $data['notes'] ?? null;
                    $detail->supervisor_submitted_at = $now;
                    $detail->save();
                    continue;
                }

                $max = $scaleMax;

                if (isset($data['rating']) && (int) $data['rating'] > 0) {
                    $detail->star_rating      = min($max, (int) $data['rating']);
                    $detail->supervisor_score = round($detail->star_rating / $max * 100, 2);
                } elseif (isset($data['score']) && $data['score'] !== '') {
                    $detail->supervisor_score = (float) $data['score'];
                    $detail->star_rating      = min($max, max(1, (int) round($detail->supervisor_score / 100 * $max)));
                } else {
                    $detail->supervisor_score = null;
                }

                if (array_key_exists('actual', $data)) {
                    $detail->actual_achievement = ($data['actual'] !== null && trim($data['actual']) !== '')
                        ? trim($data['actual'])
                        : null;
                }

                $detail->supervisor_notes    = $data['notes'] ?? null;
                $detail->supervisor_submitted_at = $now;
                $detail->save();
                $detail->computeWeightedScore();
            }

            if ($request->has('general_notes')) {
                $evaluation->general_notes = $request->input('general_notes');
            }

            if ($action === 'draft') {
                // Private draft: keep reviewed_at / overall score / status untouched so
                // HR sees nothing and the lead can keep editing.
                $evaluation->save();
                DB::commit();

                if ($request->wantsJson()) {
                    return response()->json(['success' => true, 'message' => 'Draft saved. It has not been sent to HR yet.']);
                }
                return redirect()->back()->with('success', 'Draft saved. It has not been sent to HR yet.');
            }

            // Submit: every indicator must be complete before it goes to HR.
            $evaluation->load('details.indicator');
            foreach ($evaluation->details as $d) {
                $incomplete = ($d->indicator && $d->indicator->isParagraph())
                    ? trim((string) $d->supervisor_notes) === ''
                    : is_null($d->supervisor_score);
                if ($incomplete) {
                    DB::rollBack();
                    $msg = 'Complete every indicator before sending to HR (save as draft if you are not done).';
                    if ($request->wantsJson()) {
                        return response()->json(['success' => false, 'message' => $msg], 422);
                    }
                    return redirect()->back()->with('error', $msg);
                }
            }

            // Resubmitting after HR asked for a revision puts it back in the normal flow.
            if ($evaluation->status === KpiEvaluation::STATUS_HR_REJECTED) {
                $evaluation->status = KpiEvaluation::STATUS_DRAFT;
            }

            // Mark review timestamp and recalculate overall score
            $evaluation->reviewed_at = $now;
            $evaluation->save();
            $evaluation->recalculateScore();
            $evaluation->refreshStatus();

            DB::commit();

            if ($request->wantsJson()) {
                return response()->json([
                    'success'       => true,
                    'message'       => 'Assessment submitted to HR.',
                    'overall_score' => $evaluation->fresh()->overall_score,
                    'status'        => $evaluation->fresh()->status,
                ]);
            }

            return redirect()->route('general.kpi-evaluation.list')
                ->with('success', 'Supervisor review submitted successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Failed to submit review.');
        }
    }

    // ── Approve / Reject ──────────────────────────────────────────────────────

    /**
     * POST: HR approves a completed evaluation → visible to employee.
     */
    public function approveEvaluation(Request $request, int $id)
    {
        // One transaction + row lock: an approve and a send-back clicked at the same time
        // (two HR users) can no longer overwrite each other or both pass the status checks.
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->approveEvaluationLocked($request, $id));
    }

    private function approveEvaluationLocked(Request $request, int $id)
    {
        $evaluation = KpiEvaluation::whereKey($id)->lockForUpdate()->firstOrFail();
        $user       = session('user');

        // A self-assessment is the employee's own view of themself - nothing for HR to approve.
        if ($evaluation->isSelfType()) {
            $msg = 'Self-assessments do not need approval. HR can only review how the employee scored themself.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        if (!$evaluation->isReadyForApproval()) {
            $need = $evaluation->isSelfType()
                ? 'the employee\'s self-assessment must be submitted first.'
                : 'the lead\'s review must be completed first.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Evaluation cannot be approved yet - ' . $need,
                ], 422);
            }
            return redirect()->back()->with('error', 'Evaluation cannot be approved yet - ' . $need);
        }

        $evaluation->status          = KpiEvaluation::STATUS_HR_APPROVED;
        $evaluation->hr_approved_at  = now();
        $evaluation->hr_approved_by  = $user['id'] ?? null;
        $evaluation->hr_notes        = $request->input('hr_notes');
        $evaluation->save();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Evaluation approved successfully.']);
        }
        return redirect()->back()->with('success', 'Evaluation approved successfully. The employee can now view their results.');
    }

    /**
     * POST: HR rejects an evaluation (sends back for revision).
     */
    public function rejectEvaluation(Request $request, int $id)
    {
        // One transaction + row lock: an approve and a send-back clicked at the same time
        // (two HR users) can no longer overwrite each other or both pass the status checks.
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->rejectEvaluationLocked($request, $id));
    }

    private function rejectEvaluationLocked(Request $request, int $id)
    {
        $evaluation = KpiEvaluation::whereKey($id)->lockForUpdate()->firstOrFail();
        $user       = session('user');

        $fail = function (string $msg, int $code = 422) use ($request) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], $code);
            }
            return redirect()->back()->with('error', $msg);
        };

        $request->validate(['hr_notes' => 'required|string|min:5|max:1000']);

        if ($evaluation->isSelfType()) {
            return $fail('Self-assessments do not need approval, so they cannot be sent back.');
        }
        if ($evaluation->status === KpiEvaluation::STATUS_HR_APPROVED) {
            return $fail('This evaluation is already approved and cannot be sent back.');
        }
        if (!$evaluation->isReadyForApproval()) {
            return $fail('Nothing has been submitted for this evaluation yet.');
        }

        // "Reject" = ask the person who filled it in to revise. Their answers are kept;
        // only the submitted mark is cleared so the form opens for editing again.
        $usesSelfFields = $evaluation->isSelfType() || $evaluation->isUpwardType();
        if ($usesSelfFields) {
            $evaluation->self_assessed_at = null;
        } else {
            $evaluation->reviewed_at = null;
        }
        $evaluation->overall_score  = null;   // hidden until it is resubmitted and approved
        $evaluation->hr_approved_at = null;
        $evaluation->hr_approved_by = null;
        $evaluation->published_at   = null;
        $evaluation->published_by   = null;
        $evaluation->status         = KpiEvaluation::STATUS_HR_REJECTED;
        $evaluation->hr_notes       = trim($request->input('hr_notes'));
        $evaluation->save();

        $who = $usesSelfFields ? $evaluation->employee : ($evaluation->supervisor ?? null);
        $whoName = $who?->basicData?->full_name ?: 'the assessor';
        $msg = "Sent back to {$whoName} for revision.";

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }
        return redirect()->back()->with('success', $msg);
    }

    // ── Upward Evaluation - Publish Anonymous Average ─────────────────────────

    /**
     * POST: Compute and publish the average score across every hr_approved
     * "upward" evaluation for a supervisor (subject) + template + period, so
     * the subject sees only that average - never an individual rater's score.
     *
     * $id can be any one evaluation belonging to the group; the group itself
     * is resolved by (supervisor_id, template_id, period_month).
     */
    public function publishUpwardAverage(Request $request, int $id)
    {
        $anchor = KpiEvaluation::with('template')->findOrFail($id);

        if (!$anchor->isUpwardType()) {
            $msg = 'Only upward-assessment evaluations can be published this way.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $group = KpiEvaluation::where('template_id', $anchor->template_id)
            ->where('supervisor_id', $anchor->supervisor_id)
            ->where('period_month', $anchor->period_month)
            ->where('status', KpiEvaluation::STATUS_HR_APPROVED)
            ->get();

        if ($group->isEmpty()) {
            $msg = 'No approved rater submissions yet - approve at least one before publishing.';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $user = session('user');
        $now  = now();
        $avg  = round((float) $group->avg('overall_score'), 2);

        KpiEvaluation::whereIn('id', $group->pluck('id'))->update([
            'published_at' => $now,
            'published_by' => $user['id'] ?? null,
        ]);

        $msg = "Published average score {$avg} from {$group->count()} rater(s) - the supervisor sees only this average, not individual submissions.";
        if ($request->wantsJson()) {
            return response()->json([
                'success'      => true,
                'message'      => $msg,
                'average'      => $avg,
                'rater_count'  => $group->count(),
            ]);
        }
        return redirect()->back()->with('success', $msg);
    }

    /**
     * POST: Delete an evaluation (HR only, draft/rejected status).
     */
    public function deleteEvaluation(Request $request, int $id)
    {
        $evaluation = KpiEvaluation::findOrFail($id);

        if (!in_array($evaluation->status, [KpiEvaluation::STATUS_DRAFT, KpiEvaluation::STATUS_HR_REJECTED])) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Only draft or rejected evaluations can be deleted.'], 422);
            }
            return redirect()->back()->with('error', 'Only draft or rejected evaluations can be deleted.');
        }

        $evaluation->delete();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Evaluation deleted.']);
        }
        return redirect()->back()->with('success', 'Evaluation deleted.');
    }

    // ── AJAX: Dashboard Data ──────────────────────────────────────────────────

    /**
     * Returns chart data for the HR dashboard (JSON).
     */
    public function getDashboardData(Request $request)
    {
        $periodMonth = $request->query('period', Carbon::now()->format('Y-m'));
        $view        = $request->query('view', 'monthly'); // weekly | monthly | annual

        return response()->json([
            'scoreByDept'  => $this->getScoreByDepartment($periodMonth),
            'trend'        => $this->getTrendData($view),
            'statusCounts' => $this->getStatusCounts($periodMonth),
        ]);
    }

    /**
     * POST: force the coverage table back in step with template targeting for a
     * period (creates missing draft evaluations, drops pristine orphans).
     */
    public function syncAssignments(Request $request)
    {
        $period = $request->input('period', Carbon::now()->format('Y-m'));
        try {
            Carbon::createFromFormat('Y-m', $period);
        } catch (\Exception $e) {
            $period = Carbon::now()->format('Y-m');
        }

        $res = KpiAssignments::syncPeriod($period, session('user')['id'] ?? null, true);

        return response()->json([
            'success' => true,
            'message' => "Assignments synced - {$res['created']} added, {$res['removed']} removed.",
            'created' => $res['created'],
            'removed' => $res['removed'],
        ]);
    }

    // ── Lead & Project ──────────────────────────────────────────────────────

    /**
     * Resolve each employee's KPI "reports to" leader - DISPLAY ONLY.
     *
     * Master data (employee_basic_data.direct_supervision) is the single source
     * of truth and the only place it can be changed; nothing here is written
     * back. Resolution order:
     *
     *   1. On a delivery project → the most recent project (by id) that has a
     *      project_manager_id set                       → source 'project'
     *   2. Otherwise → employee_basic_data.direct_supervision → source 'master'
     *   3. Otherwise → no leader (caller renders "-")
     *
     * @param  \Illuminate\Support\Collection|\App\Models\Employee[]  $employees
     *         each needs `basicData` and `deliveryProjects` eager-loaded
     * @return array<int, array{id: int|null, name: string|null, source: string|null}>
     *         keyed by employee_id
     */
    private function resolveReportsTo($employees): array
    {
        $projectLeader = [];   // employee_id => project_manager_id
        $masterLeader  = [];   // employee_id => direct_supervision

        foreach ($employees as $emp) {
            $sup = $emp->basicData?->supervisorEmployeeId();
            if ($sup) {
                $masterLeader[$emp->employee_id] = $sup;
            }

            $pm = collect($emp->deliveryProjects ?? [])
                ->filter(fn ($p) => !empty($p->project_manager_id))
                ->sortByDesc('id')
                ->first();
            if ($pm) {
                $projectLeader[$emp->employee_id] = (int) $pm->project_manager_id;
            }
        }

        $ids = collect($projectLeader)->merge($masterLeader)->filter()->unique()->values();
        $names = $ids->isEmpty() ? collect() : Employee::with('basicData')
            ->whereIn('employee_id', $ids)
            ->get()
            ->mapWithKeys(fn ($e) => [$e->employee_id => ($e->basicData?->full_name ?: $e->eci)]);

        $out = [];
        foreach ($employees as $emp) {
            $id  = $projectLeader[$emp->employee_id] ?? $masterLeader[$emp->employee_id] ?? null;
            $src = isset($projectLeader[$emp->employee_id]) ? 'project'
                 : (isset($masterLeader[$emp->employee_id]) ? 'master' : null);
            $out[$emp->employee_id] = [
                'id'     => $id,
                'name'   => $id ? ($names[$id] ?? ('#' . $id)) : null,
                'source' => $src,
            ];
        }

        return $out;
    }

    /**
     * "Lead & Project" tab - read-only view of each employee's reporting line.
     * The leader is derived (project manager → employee_basic_data
     * .direct_supervision → none) and can only be changed from master employee
     * data. See {@see resolveReportsTo()}.
     */
    public function teams(Request $request)
    {
        $user           = session('user');
        $search         = trim((string) $request->query('search', ''));
        $positionFilter = $request->query('position', '');
        $projectFilter  = $request->query('project', '');
        $leadFilter     = $request->query('lead', ''); // '' | 'none' | <employee_id>

        $perPage = (int) $request->query('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50])) {
            $perPage = 15;
        }

        $q = Employee::with(['basicData', 'deliveryProjects:id,name,project_manager_id'])
            ->where('is_active', true);

        if ($search !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('eci', 'like', "%{$search}%")
                  ->orWhereHas('basicData', function ($b) use ($search) {
                      $b->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nick_name', 'like', "%{$search}%");
                  });
            });
        }
        if ($positionFilter) {
            $q->whereHas('basicData', fn($b) => $b->where('position', $positionFilter));
        }
        if ($projectFilter === 'none') {
            $q->whereDoesntHave('deliveryProjects');
        } elseif ($projectFilter !== '') {
            $q->whereHas('deliveryProjects', fn($p) => $p->where('delivery_projects.id', $projectFilter));
        }

        // Leader filter - the leader is derived (project manager → master
        // "report to"), so resolve it across the whole filtered candidate set
        // and constrain the query to the matching employees.
        if ($leadFilter !== '') {
            $resolvedAll = $this->resolveReportsTo((clone $q)->get());
            $matchIds = collect($resolvedAll)->filter(function ($r) use ($leadFilter) {
                return $leadFilter === 'none'
                    ? empty($r['id'])
                    : (string) ($r['id'] ?? '') === (string) $leadFilter;
            })->keys()->all();
            $q->whereIn('employee.employee_id', $matchIds ?: [0]);
        }

        $employees = $q->leftJoin('employee_basic_data as bd', 'employee.employee_id', '=', 'bd.employee_id')
            ->select('employee.*')
            ->orderBy('bd.first_name')->orderBy('bd.last_name')
            ->paginate($perPage)->withQueryString();

        // Derived leader for each row - project manager → master report-to →
        // none. Display only; changed only from master employee data.
        $reportsToMap = $this->resolveReportsTo(collect($employees->items()));

        $positions = EmployeeBasicData::whereNotNull('position')->where('position', '!=', '')
            ->distinct()->orderBy('position')->pluck('position');

        // Projects for the header "Project" filter dropdown.
        $projects = \App\Models\DeliveryProject::orderBy('name')->get(['id', 'name']);

        // Leaders actually in use (someone's "report to" or a project manager),
        // resolved to names for the header "Leader" filter dropdown.
        $leadIds = EmployeeBasicData::whereNotNull('direct_supervision')->where('direct_supervision', '!=', '')
            ->distinct()->pluck('direct_supervision')
            ->merge(\App\Models\DeliveryProject::whereNotNull('project_manager_id')->distinct()->pluck('project_manager_id'))
            ->filter()->unique()->values();
        $leadOptions = Employee::with('basicData')->whereIn('employee_id', $leadIds)->get()
            ->map(fn($e) => [
                'id'   => (string) $e->employee_id,
                'name' => $e->basicData?->full_name ?: $e->eci,
                'meta' => $e->eci,
            ])
            ->sortBy('name')->values();

        $totalEmployees = Employee::where('is_active', true)->count();
        $withLead = Employee::where('is_active', true)
            ->where(function ($w) {
                $w->whereHas('basicData', fn($b) => $b->whereNotNull('direct_supervision')->where('direct_supervision', '!=', ''))
                  ->orWhereHas('deliveryProjects', fn($p) => $p->whereNotNull('project_manager_id'));
            })
            ->count();

        $stats = [
            'total'    => $totalEmployees,
            'withLead' => $withLead,
            'noLead'   => max(0, $totalEmployees - $withLead),
        ];

        $viewData = compact(
            'user', 'employees', 'reportsToMap', 'positions', 'projects', 'leadOptions', 'stats',
            'search', 'positionFilter', 'projectFilter', 'leadFilter', 'perPage'
        );

        // Realtime filtering: return just the rows + pager for XHR replacement.
        if ($request->boolean('partial')) {
            return response()->json([
                'rows'  => view('hr-general.kpi.components.lead-project-rows', $viewData)->render(),
                'pager' => view('hr-general.kpi.components.lead-project-pager', $viewData)->render(),
                'total' => $employees->total(),
            ]);
        }

        return view('hr-general.kpi.lead-project', $viewData);
    }

    // ── Export ────────────────────────────────────────────────────────────────

    /**
     * Export evaluations as CSV (simple approach without Maatwebsite/Excel dependency).
     */
    public function exportEvaluations(Request $request)
    {
        $periodMonth = $request->query('period', Carbon::now()->format('Y-m'));

        $evaluations = KpiEvaluation::with(['employee.basicData', 'supervisor.basicData', 'template'])
            ->where('period_month', $periodMonth)
            ->get();

        $filename = "kpi-evaluation-{$periodMonth}.csv";

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($evaluations) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'No', 'Employee ID', 'Employee Name', 'Department', 'Position',
                'Template', 'Period', 'Supervisor', 'Status', 'Overall Score',
                'Self-Assessed At', 'Reviewed At', 'Approved At',
            ]);

            foreach ($evaluations as $i => $eval) {
                $bd = $eval->employee?->basicData;
                $supBd = $eval->supervisor?->basicData;

                fputcsv($handle, [
                    $i + 1,
                    $eval->employee?->eci ?? '',
                    $bd?->full_name ?? '-',
                    $bd?->department ?? '-',
                    $bd?->position ?? '-',
                    $eval->template?->name ?? '-',
                    $eval->period_month,
                    $supBd?->full_name ?? '-',
                    $eval->status_label,
                    $eval->overall_score ?? '-',
                    $eval->self_assessed_at?->format('Y-m-d H:i') ?? '-',
                    $eval->reviewed_at?->format('Y-m-d H:i') ?? '-',
                    $eval->hr_approved_at?->format('Y-m-d H:i') ?? '-',
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    // ── Private Helpers ───────────────────────────────────────────────────────

    /**
     * One light row per evaluation for the dashboard charts (no models, no relations): the score as the charts read it
     * (overall score, else the average of the supervisor scores, else of the self achievements), the template's target type,
     * whether the filler has submitted, and the employee's position / department. $constrain narrows `kpi_evaluations as k`.
     *
     * @return \Illuminate\Support\Collection<int, object{period_month:string, score:?float, target_type:?string, self_assessed_at:mixed, reviewed_at:mixed, position:?string, department:?string}>
     */
    private function scoredEvaluations(\Closure $constrain): \Illuminate\Support\Collection
    {
        $rows = DB::table('kpi_evaluations as k')
            ->leftJoin('kpi_templates as t', 't.id', '=', 'k.template_id')
            ->leftJoin('employee as e', 'e.employee_id', '=', 'k.employee_id')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->tap($constrain)
            ->orderBy('k.period_month')->orderBy('k.id')
            ->get(['k.id', 'k.period_month', 'k.overall_score', 'k.self_assessed_at', 'k.reviewed_at', 't.target_type', 'b.position', 'b.department']);

        // Detail rows are only needed for evaluations without an overall score.
        $noScore = $rows->whereNull('overall_score')->pluck('id');
        $details = $noScore->isEmpty() ? collect() : DB::table('kpi_evaluation_details')
            ->whereIn('evaluation_id', $noScore)->orderBy('id')
            ->get(['evaluation_id', 'supervisor_score', 'self_achievement'])->groupBy('evaluation_id');

        $mean = function ($rows, string $column): ?float {
            $values = [];
            foreach ($rows as $r) {
                if ($r->{$column} !== null) {
                    $values[] = (float) $r->{$column};
                }
            }

            return $values ? array_sum($values) / count($values) : null;
        };

        return $rows->map(function ($r) use ($details, $mean) {
            $score = $r->overall_score === null ? null : (float) $r->overall_score;
            if ($score === null && $details->has($r->id)) {
                $score = $mean($details[$r->id], 'supervisor_score') ?? $mean($details[$r->id], 'self_achievement');
            }

            return (object) [
                'period_month' => $r->period_month, 'score' => $score, 'target_type' => $r->target_type,
                'self_assessed_at' => $r->self_assessed_at, 'reviewed_at' => $r->reviewed_at,
                'position' => $r->position, 'department' => $r->department,
            ];
        });
    }

    private function getScoreByDepartment(string $periodMonth): array
    {
        $evals = $this->scoredEvaluations(fn ($q) => $q->where('k.period_month', $periodMonth));

        $groupData = [];
        foreach ($evals as $eval) {
            $name = $eval->position ?: ($eval->department ?: 'Unassigned');

            $score = $eval->score;

            if ($score !== null) {
                if (!isset($groupData[$name])) {
                    $groupData[$name] = ['sum' => 0, 'count' => 0];
                }
                $groupData[$name]['sum'] += (float) $score;
                $groupData[$name]['count'] += 1;
            }
        }

        $result = [];
        foreach ($groupData as $name => $d) {
            $result[] = [
                'position'   => $name,
                'department' => $name,
                'avg_score'  => round($d['sum'] / $d['count'], 1),
                'count'      => $d['count'],
            ];
        }

        usort($result, fn($a, $b) => $b['avg_score'] <=> $a['avg_score']);
        return $result;
    }

    private function getMonthlyTrend(int $months = 6): array
    {
        $periods = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $periods[] = Carbon::now()->subMonths($i)->format('Y-m');
        }

        // One query for all the months, split per month here.
        $byPeriod = $this->scoredEvaluations(fn ($q) => $q->whereIn('k.period_month', $periods))->groupBy('period_month');

        $trend = [];
        foreach ($periods as $period) {
            $trend[] = ['period' => $period, 'label' => Carbon::createFromFormat('Y-m', $period)->format('M Y')]
                + $this->trendPoint($byPeriod->get($period, collect()));
        }
        return $trend;
    }

    /**
     * Average score for a set of evaluations (rows of scoredEvaluations()): overall (as before) plus one
     * average per assessment kind - self, lead, upward, peer - counting only
     * evaluations whose filler has actually submitted (self/upward rows by the
     * employee, lead/peer rows by the reviewer).
     */
    private function trendPoint($evals): array
    {
        $all = [];
        $byKind = ['self' => [], 'lead' => [], 'upward' => [], 'peer' => []];

        foreach ($evals as $e) {
            $sc = $e->score;
            if ($sc === null) {
                continue;
            }
            $all[] = (float) $sc;

            $kind = match ($e->target_type ?? 'supervisor') {
                'self'   => 'self',
                'upward' => 'upward',
                'peer'   => 'peer',
                default  => 'lead',
            };
            $submitted = in_array($kind, ['self', 'upward'], true) ? $e->self_assessed_at !== null : $e->reviewed_at !== null;
            if ($submitted) {
                $byKind[$kind][] = (float) $sc;
            }
        }

        $avg = fn(array $v) => $v ? round(array_sum($v) / count($v), 1) : null;

        return [
            'avg_score' => $avg($all),
            'self'      => $avg($byKind['self']),
            'lead'      => $avg($byKind['lead']),
            'upward'    => $avg($byKind['upward']),
            'peer'      => $avg($byKind['peer']),
        ];
    }

    private function getStatusCounts(string $periodMonth): array
    {
        return KpiEvaluation::where('period_month', $periodMonth)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->toArray();
    }

    private function getTrendData(string $view): array
    {
        if ($view === 'annual') {
            // Last 5 years
            $years = [];
            for ($y = 4; $y >= 0; $y--) {
                $years[] = Carbon::now()->subYears($y)->year;
            }

            // One query for the five years, split by the year part of period_month ("2026-07" => 2026).
            $byYear = $this->scoredEvaluations(fn ($qq) => $qq->where(function ($q) use ($years) {
                foreach ($years as $year) {
                    $q->orWhere('k.period_month', 'like', "{$year}-%");
                }
            }))->groupBy(fn ($e) => (int) substr((string) $e->period_month, 0, 4));

            $data = [];
            foreach ($years as $year) {
                $data[] = ['label' => (string) $year] + $this->trendPoint($byYear->get($year, collect()));
            }
            return $data;
        }

        // Default: last 6 months
        return $this->getMonthlyTrend(6);
    }

    private function can(string $slug): bool
    {
        $shared = \Illuminate\Support\Facades\View::getShared();
        $slugs  = $shared['permSlugs'] ?? [];
        return in_array($slug, $slugs);
    }
}
