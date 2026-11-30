<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcoSlipProjectWorkController extends Controller
{
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('services.ecoslip_project_work.token');
        $token = $request->bearerToken();
        if ($secret === '' || $token === null || !hash_equals($secret, $token)) {
            return $this->response(['message' => 'Invalid or missing service token.'], 401);
        }
        if ($request->query('entity') !== 'ECLECTIC') {
            return $this->response(['message' => 'Entity is outside the export scope.'], 403);
        }
        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month)
            || (int) substr($month, 0, 4) < 2000 || str_starts_with($month, '9999-')) {
            return $this->response(['message' => 'Supply a valid month in YYYY-MM format.'], 422);
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        return DB::transaction(fn () => $this->snapshot($month));
    }

    private function snapshot(string $month): JsonResponse
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Jakarta');
        $generated = CarbonImmutable::now('Asia/Jakarta');
        $workDate = 'COALESCE(t.activity_date, t.date)';
        $rows = DB::table('timesheets as t')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 't.employee_id')
            ->where('b.employee_group', 'INTERNAL')
            ->where('t.status', 'approved')
            ->whereNotNull('t.approved_at')
            ->whereNull('t.deleted_at')
            ->whereNotNull('t.delivery_projects_id')
            ->where('t.is_non_project', false)
            ->where('t.duration_minutes', '>', 0)
            ->whereRaw("$workDate >= ? and $workDate < ?", [$start->toDateString(), $start->addMonth()->toDateString()])
            ->select(['t.id', 't.employee_id', 't.delivery_projects_id', 't.duration_minutes'])
            ->selectRaw("$workDate as work_date")
            ->orderBy('t.id')->limit(self::MAX_ROWS + 1)->get();
        if ($rows->count() > self::MAX_ROWS) {
            return $this->response(['message' => 'Project work export exceeds the row limit.'], 422);
        }
        $peopleByProject = $rows->groupBy('delivery_projects_id');
        $assignmentsByProject = [];
        foreach ($peopleByProject as $project => $members) {
            foreach ($members->pluck('employee_id')->unique()->chunk(500) as $ids) {
                $assignments = DB::table('delivery_project_employee')
                    ->where('delivery_projects_id', $project)
                    ->whereIn('employee_id', $ids->all())
                    ->where('employee_type', 'Internal')
                    ->where(fn ($query) => $query->whereNull('start_date')->orWhere('start_date', '<', $start->addMonth()->toDateString()))
                    ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
                    ->get(['employee_id', 'role', 'start_date', 'end_date'])->groupBy('employee_id');
                foreach ($assignments as $person => $options) {
                    $assignmentsByProject[$project][$person] = $options;
                }
            }
        }

        $response = $this->response([
            'entity' => 'ECLECTIC',
            'month' => $month,
            'generatedAt' => $generated->format('Y-m-d\TH:i:s.uP'),
            'rows' => $rows->map(function ($row) use ($assignmentsByProject) {
                $date = substr($row->work_date, 0, 10);
                $roles = ($assignmentsByProject[$row->delivery_projects_id][$row->employee_id] ?? collect())
                    ->filter(fn ($assignment) => ($assignment->start_date === null || $assignment->start_date <= $date)
                        && ($assignment->end_date === null || $assignment->end_date >= $date))
                    ->pluck('role')->map(fn ($role) => mb_strtoupper(trim((string) $role)))
                    ->filter(fn ($role) => $role !== '')->unique()->values();
                return [
                    'id' => (string) $row->id,
                    'employeeId' => (string) $row->employee_id,
                    'projectId' => (string) $row->delivery_projects_id,
                    'date' => $date,
                    'minutes' => (int) $row->duration_minutes,
                    'role' => $roles->count() === 1 ? $roles->first() : null,
                ];
            })->all(),
        ]);
        return strlen($response->getContent()) <= self::MAX_BYTES
            ? $response
            : $this->response(['message' => 'Project work export exceeds the response limit.'], 422);
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
