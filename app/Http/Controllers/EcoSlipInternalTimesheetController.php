<?php

namespace App\Http\Controllers;

use App\Support\EcoSlipIntegration;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcoSlipInternalTimesheetController extends Controller
{
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function __invoke(Request $request): JsonResponse
    {
        if (!EcoSlipIntegration::accepts($request, 'internal-timesheets')) {
            return $this->json(['message' => 'Invalid or missing service token.'], 401);
        }
        if ($disabled = EcoSlipIntegration::disabledResponse('internal-timesheets')) {
            return $disabled;
        }
        if ($request->query('entity') !== 'ECLECTIC') {
            return $this->json(['message' => 'Entity is outside the export scope.'], 403);
        }
        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/\A[2-9][0-9]{3}-(?:0[1-9]|1[0-2])\z/', $month)
            || str_starts_with($month, '9999-')) {
            return $this->json(['message' => 'Supply a valid month in YYYY-MM format.'], 422);
        }

        return $this->snapshot($month);
    }

    public function snapshot(string $month): JsonResponse
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'Asia/Jakarta');
        $first = $start->toDateString();
        $end = $start->addMonth()->toDateString();
        $generated = CarbonImmutable::now('Asia/Jakarta');
        $rows = DB::table('timesheets as t')
            ->whereIn('t.employee_id', EcoSlipIntegration::activeInternal()->select('e.employee_id'))
            ->where('t.status', 'approved')
            ->whereNull('t.deleted_at')
            ->where(function ($query) use ($first, $end) {
                $query->where(fn ($q) => $q->where('t.activity_date', '>=', $first)->where('t.activity_date', '<', $end))
                    ->orWhere(fn ($q) => $q->whereNull('t.activity_date')->where('t.date', '>=', $first)->where('t.date', '<', $end));
            })
            ->orderBy('t.id')
            ->limit(self::MAX_ROWS + 1)
            ->get(['t.id', 't.employee_id', 't.delivery_projects_id', 't.is_non_project', 't.date', 't.activity_date',
                't.duration_minutes', 't.description', 't.approved_at']);
        if ($rows->count() > self::MAX_ROWS) {
            return $this->json(['message' => 'Internal timesheet export exceeds the row limit.'], 422);
        }
        $response = $this->json([
            'entity' => 'ECLECTIC', 'month' => $month, 'generatedAt' => $generated->toIso8601String(),
            'rows' => $rows->map(static fn ($row) => [
                'id' => (string) $row->id, 'employeeId' => (string) $row->employee_id,
                'date' => substr($row->activity_date ?? $row->date, 0, 10),
                'minutes' => (int) $row->duration_minutes,
                'projectId' => $row->is_non_project || $row->delivery_projects_id === null ? null : (string) $row->delivery_projects_id,
                'activity' => $row->description,
                'approvedAt' => $row->approved_at === null ? null
                    : CarbonImmutable::parse($row->approved_at, config('app.timezone'))->toIso8601String(),
            ])->all(),
        ]);

        return strlen($response->getContent()) <= self::MAX_BYTES
            ? $response
            : $this->json(['message' => 'Internal timesheet export exceeds the response limit.'], 422);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
