<?php

namespace App\Http\Controllers;

use App\Support\EcoSlipIntegration;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcoSlipAttendanceController extends Controller
{
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function __invoke(Request $request): JsonResponse
    {
        if (!EcoSlipIntegration::accepts($request, 'attendance')) {
            return $this->response(['message' => 'Invalid or missing service token.'], 401);
        }
        if ($disabled = EcoSlipIntegration::disabledResponse('attendance')) {
            return $disabled;
        }
        if ($request->query('entity') !== 'ECLECTIC') {
            return $this->response(['message' => 'Entity is outside the export scope.'], 403);
        }

        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month)
            || (int) substr($month, 0, 4) < 2000 || str_starts_with($month, '9999-')) {
            return $this->response(['message' => 'Supply a valid month in YYYY-MM format.'], 422);
        }

        $generatedAt = CarbonImmutable::now('Asia/Jakarta');
        $first = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');
        $from = $first->toDateString();
        $to = $first->endOfMonth()->toDateString();
        $timesheets = DB::table('timesheets as t')
            ->where('t.status', 'approved')
            ->whereNull('t.deleted_at')
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('t.activity_date', [$from, $to])
                    ->orWhere(fn ($fallback) => $fallback->whereNull('t.activity_date')->whereBetween('t.date', [$from, $to]));
            })
            ->whereIn('t.employee_id', EcoSlipIntegration::activeInternal()->select('e.employee_id'))
            ->selectRaw('t.employee_id, COALESCE(t.activity_date, t.date) AS work_date, t.start_time, t.end_time')
            ->orderBy('t.employee_id')->orderBy('work_date')->orderBy('t.start_time')->orderBy('t.id');

        $rows = [];
        $employeeId = null;
        $date = null;
        $covered = $coveredUntil = 0;
        foreach ($timesheets->cursor() as $row) {
            if ($employeeId !== (string) $row->employee_id || $date !== $row->work_date) {
                if ($covered >= 60) {
                    $rows[] = ['employeeId' => $employeeId, 'date' => $date, 'workedMinutes' => intdiv($covered, 60)];
                    if (count($rows) > self::MAX_ROWS) {
                        return $this->response(['message' => 'Attendance export exceeds the row limit.'], 422);
                    }
                }
                $employeeId = (string) $row->employee_id;
                $date = $row->work_date;
                $covered = $coveredUntil = 0;
            }

            $start = $this->seconds($row->start_time);
            $end = $this->seconds($row->end_time);
            if ($start === null || $end === null) {
                return $this->response(['message' => 'Attendance export contains an invalid time.'], 422);
            }
            if ($end < $start) {
                $end += 86400;
            }
            $covered += max(0, $end - max($start, $coveredUntil));
            $coveredUntil = max($coveredUntil, $end);
            if ($covered > 86400) {
                return $this->response(['message' => 'Attendance export contains a day longer than 24 hours.'], 422);
            }
        }
        if ($covered >= 60) {
            $rows[] = ['employeeId' => $employeeId, 'date' => $date, 'workedMinutes' => intdiv($covered, 60)];
        }
        if (count($rows) > self::MAX_ROWS) {
            return $this->response(['message' => 'Attendance export exceeds the row limit.'], 422);
        }

        $response = $this->response([
            'entity' => 'ECLECTIC',
            'month' => $month,
            'generatedAt' => $generatedAt->format('Y-m-d\TH:i:s.uP'),
            'rows' => $rows,
        ]);
        return strlen($response->getContent()) <= self::MAX_BYTES
            ? $response
            : $this->response(['message' => 'Attendance export exceeds the response limit.'], 422);
    }

    private function seconds(?string $time): ?int
    {
        if ($time === null || !preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])(?::([0-5][0-9]))?\z/', $time, $parts)) {
            return null;
        }

        return (int) $parts[1] * 3600 + (int) $parts[2] * 60 + (int) ($parts[3] ?? 0);
    }

    private function response(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'no-store, private']);
    }
}
