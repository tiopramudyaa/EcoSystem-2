<?php

namespace App\Http\Controllers;

use App\Models\TimesheetSignature;
use App\Services\TimesheetFormService;
use App\Services\TimesheetSignatureService;
use App\Support\SessionUser;
use App\Support\TimesheetReviewException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Calendar > Timesheet Signature: karyawan menandatangani Prepared By untuk timesheet-nya
 * sendiri, approver menandatangani Approved By. Setiap orang hanya melihat miliknya dan
 * yang menunggu tanda tangannya.
 */
class TimesheetSignatureController extends Controller
{
    public function __construct(private TimesheetFormService $forms, private TimesheetSignatureService $signatures)
    {
    }

    public function index()
    {
        $hasSignature = (bool) app(\App\Services\MasterSignatureService::class)->file($this->me());

        return view('calendar.timesheet-signature', ['hasSignature' => $hasSignature]);
    }

    public function list()
    {
        $me = $this->me();
        $periodExpr = "DATE_FORMAT(DATE_ADD(date, INTERVAL IF(DAY(date) >= 21, 1, 0) MONTH), '%Y-%m')";
        // Mulai tepat di awal periode (11 periode ke belakang), supaya periode tertua tidak terpotong.
        $p = \App\Models\ReportingPeriod::periodFor(Carbon::today());
        $oldest = Carbon::create($p['year'], $p['month'], 1)->subMonths(11);
        $from = \App\Models\ReportingPeriod::dateRange($oldest->year, $oldest->month)['start']->toDateString();

        $groups = DB::table('timesheets')
            ->where('employee_id', $me)->whereNotNull('delivery_projects_id')->whereNull('deleted_at')->where('date', '>=', $from)
            ->groupBy('delivery_projects_id', DB::raw($periodExpr))
            ->selectRaw("delivery_projects_id AS project_id, {$periodExpr} AS period, COUNT(*) AS entries, SUM(status = 'approved') AS approved, COALESCE(SUM(duration_minutes),0) AS minutes, COUNT(DISTINCT date) AS days")
            ->orderByDesc('period')->limit(36)->get();
        $projects = DB::table('delivery_projects')->whereIn('id', $groups->pluck('project_id'))->pluck('name', 'id');

        $approvers = [];
        $mine = $groups->map(function ($g) use ($me, $projects, &$approvers) {
            [$y, $m] = array_map('intval', explode('-', $g->period));
            $ap = $approvers[$g->project_id] ??= $this->signatures->approverOf($me, (int) $g->project_id);

            return $this->row($me, (int) $g->project_id, $y, $m, $ap) + [
                'project' => $projects[$g->project_id] ?? '', 'approver' => $ap['name'] ?? '',
                'days' => (int) $g->days, 'hours' => round($g->minutes / 60, 1),
                'entries' => (int) $g->entries, 'approved_entries' => (int) $g->approved,
            ];
        })->values();

        // Menunggu tanda tangan approver: dari Prepared By yang sudah ada, bukan memindai seluruh timesheet.
        $waiting = [];
        $seen = [];
        // Saring dulu ke project yang approver-nya bisa saya (approver cadangan: semua project).
        $isFallback = TimesheetFormService::settings()['approver_fallback_employee_id'] === $me;
        $myProjects = $isFallback ? null : DB::table('delivery_projects')->where('project_manager_id', $me)->orWhere('co_pm_id', $me)->pluck('id')
            ->merge(DB::table('delivery_project_employee')->where('employee_id', $me)->whereIn('role', ['Project Manager', 'Co Project Manager', 'Lead'])->pluck('delivery_projects_id'))
            ->unique()->values();
        $prepared = TimesheetSignature::where('role', 'prepared')->where('employee_id', '!=', $me)->where('period_year', '>=', $oldest->year)
            ->when($myProjects !== null, fn ($q) => $q->whereIn('delivery_projects_id', $myProjects))
            ->orderByDesc('signed_at')->get();
        foreach ($prepared as $p) {
            $key = $p->employee_id . '-' . $p->delivery_projects_id;
            $ap = $seen[$key] ??= $this->signatures->approverOf((int) $p->employee_id, (int) $p->delivery_projects_id) ?: ['id' => 0, 'name' => ''];
            if ($ap['id'] !== $me) {
                continue;
            }
            $waiting[] = $p;
        }
        $names = DB::table('employee_basic_data')->whereIn('employee_id', array_map(fn ($p) => $p->employee_id, $waiting))
            ->get(['employee_id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($r) => [$r->employee_id => \App\Services\TimesheetFormService::personName($r->first_name, $r->last_name)]);
        $otherProjects = DB::table('delivery_projects')->whereIn('id', array_map(fn ($p) => $p->delivery_projects_id, $waiting))->pluck('name', 'id');

        $approvals = array_map(function ($p) use ($me, $names, $otherProjects) {
            $row = $this->row((int) $p->employee_id, (int) $p->delivery_projects_id, (int) $p->period_year, (int) $p->period_month, ['id' => $me]);
            $range = \App\Models\ReportingPeriod::dateRange((int) $p->period_year, (int) $p->period_month);
            $open = DB::table('timesheets')->where('employee_id', $p->employee_id)->where('delivery_projects_id', $p->delivery_projects_id)
                ->whereBetween('date', [$range['start']->toDateString(), $range['end']->toDateString()])->whereNull('deleted_at')
                ->where('status', '!=', 'approved')->count();

            return $row + ['employee' => trim($names[$p->employee_id] ?? ''), 'project' => $otherProjects[$p->delivery_projects_id] ?? '', 'not_approved' => $open];
        }, $waiting);

        return response()->json(['success' => true, 'mine' => $mine, 'approvals' => $approvals]);
    }

    public function sign(Request $request)
    {
        return $this->act($request, 'sign');
    }

    public function revoke(Request $request)
    {
        return $this->act($request, 'revoke');
    }

    /** PDF untuk dibaca sebelum menandatangani: hanya pemilik timesheet atau approver-nya. */
    public function preview(Request $request)
    {
        $me = $this->me();
        $v = $this->scope($request);
        $approver = $this->signatures->approverOf($v['employee_id'], $v['project_id']);
        abort_unless($me === $v['employee_id'] || ($approver['id'] ?? null) === $me, 403, 'You cannot open this timesheet.');

        $form = $this->forms->build($v['employee_id'], $v['project_id'], $v['year'], $v['month']);
        abort_if(!$form || $form['total_days'] === 0, 404, 'No timesheet entries in this period.');
        $form = $this->signatures->attach($form);

        return TimesheetFormService::pdf($form)->stream('Timesheet_preview.pdf');
    }

    private function act(Request $request, string $action)
    {
        $me = $this->me();
        $v = $this->scope($request);
        $in = $request->validate(['role' => 'required|in:prepared,approved', 'version' => ($action === 'sign' ? 'required' : 'nullable') . '|string|size:64']);
        $args = [$in['role'], $me, $v['employee_id'], $v['project_id'], $v['year'], $v['month']];
        if ($action === 'sign') {
            $args[] = $in['version'];
        }
        try {
            $this->signatures->{$action}(...$args);
        } catch (TimesheetReviewException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['success' => true]);
    }

    private function row(int $employeeId, int $projectId, int $year, int $month, ?array $approver): array
    {
        $state = $this->signatures->state($employeeId, $projectId, $year, $month, $approver);

        return [
            'employee_id' => $employeeId, 'project_id' => $projectId, 'year' => $year, 'month' => $month,
            'period_label' => Carbon::create($year, $month, 1)->format('M Y'),
            'version' => $this->signatures->dataHash($employeeId, $projectId, $year, $month),
            'prepared' => \Illuminate\Support\Arr::except($state['prepared'], 'file'),
            'approved_sign' => \Illuminate\Support\Arr::except($state['approved'], 'file'),
        ];
    }

    /** @return array{employee_id:int,project_id:int,year:int,month:int} */
    private function scope(Request $request): array
    {
        $v = $request->validate([
            'employee_id' => 'required|integer', 'project_id' => 'required|integer',
            'year' => 'required|integer|between:2000,2100', 'month' => 'required|integer|between:1,12',
        ]);

        return array_map('intval', $v);
    }

    private function me(): int
    {
        $user = SessionUser::fromSession(session('user'));
        abort_unless($user && $user->type === 'employee', 403, 'Only employees can sign timesheets.');

        return $user->id;
    }
}
