<?php

namespace App\Http\Controllers;

use App\Services\TimesheetApprovalFlow;
use App\Services\TimesheetFormService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Management > Flow > Timesheet Approval (slug management.flow.timesheet-approval).
 * Mengatur alur approval bertingkat timesheet project: level, aturan, dan project pilot.
 */
class TimesheetApprovalFlowController extends Controller
{
    public function __construct(private TimesheetApprovalFlow $flow)
    {
    }

    public function page()
    {
        $s = TimesheetApprovalFlow::settings();

        $projects = DB::table('delivery_projects')->where(fn ($q) => $q->whereNull('is_closed')->orWhere('is_closed', 0))
            ->orderBy('name')->get(['id', 'name', 'project_owner'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->name, 'owner' => (string) $p->project_owner]);
        // Project pilot yang sudah ditutup tetap tampil supaya bisa dilepas.
        $missing = array_diff($s['pilot_projects'], $projects->pluck('id')->all());
        if ($missing) {
            $projects = $projects->concat(DB::table('delivery_projects')->whereIn('id', $missing)->get(['id', 'name', 'project_owner'])
                ->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name . ' (closed)', 'owner' => (string) $p->project_owner]))->sortBy('name')->values();
        }

        $employees = DB::table('employee as e')->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)->orderBy('b.first_name')->get(['e.employee_id', 'b.first_name', 'b.last_name'])
            ->map(fn ($e) => ['id' => (int) $e->employee_id, 'name' => TimesheetFormService::personName($e->first_name, $e->last_name)])
            ->filter(fn ($e) => $e['name'] !== '')->values();

        $previews = [];
        foreach ($s['pilot_projects'] as $pid) {
            $p = $projects->firstWhere('id', $pid);
            if (!$p) {
                continue;
            }
            $previews[] = ['project' => $p] + $this->flow->resolve($pid, 0, $s);
        }

        return view('management.flow.timesheet-approval', [
            'settings'  => $s,
            'projects'  => $projects,
            'employees' => $employees,
            'previews'  => $previews,
            'roles'     => TimesheetApprovalFlow::ROLES,
            'maxLevels' => TimesheetApprovalFlow::MAX_LEVELS,
            'openCount' => DB::table('timesheet_approval_batches')->where('status', 'pending')->count(),
        ]);
    }

    public function save(Request $request)
    {
        $in = $request->all();
        $errors = TimesheetApprovalFlow::save($in);
        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        return redirect()->route('management.flow.timesheet-approval.index')->with('success', 'Timesheet approval flow saved.');
    }
}
