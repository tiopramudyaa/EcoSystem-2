<?php

namespace App\Http\Controllers;

use App\Support\External\ExternalTimesheetRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcoSlipExternalTimesheetController extends Controller
{
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('services.ecoslip_external_timesheets.token');
        $token = $request->bearerToken();
        if ($expected === '' || $token === null || !hash_equals($expected, $token)) {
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

        $generatedAt = CarbonImmutable::now('Asia/Jakarta');
        $rows = DB::table('external_timesheets as t')
            ->join('employee_contract as c', function ($join) {
                $join->on('c.contract_id', '=', 't.contract_id')->on('c.employee_id', '=', 't.employee_id');
            })
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 't.employee_id')
            ->leftJoin('external_timesheet_entries as l', 'l.timesheet_id', '=', 't.id')
            ->where('t.status', ExternalTimesheetRules::APPROVED)
            ->where('t.period_year', (int) substr($month, 0, 4))
            ->where('t.period_month', (int) substr($month, 5, 2))
            ->select(['t.id as sheet_id', 't.sheet_no', 't.employee_id', 't.contract_id', 't.approved_at',
                'c.contract_number', 'c.start_date', 'c.end_date', 'b.first_name', 'b.last_name', 'b.nick_name',
                'l.id as entry_id', 'l.work_date', 'l.activity', 'l.project_label', 'l.location',
                'l.start_time', 'l.end_time', 'l.hours'])
            ->orderBy('t.id')->orderBy('l.id')->limit(self::MAX_ROWS + 1)->cursor();

        $sheets = [];
        $count = 0;
        foreach ($rows as $row) {
            if (++$count > self::MAX_ROWS) {
                return $this->response(['message' => 'External timesheet export exceeds the row limit.'], 422);
            }
            if ($row->approved_at === null || $row->start_date === null || $row->entry_id === null) {
                return $this->response(['message' => 'An approved timesheet is incomplete.'], 422);
            }

            $id = (string) $row->sheet_id;
            if (!isset($sheets[$id])) {
                $name = trim(($row->first_name ?? '').' '.($row->last_name ?? ''));
                $sheets[$id] = [
                    'id' => $id,
                    'number' => $row->sheet_no,
                    'consultantId' => (string) $row->employee_id,
                    'consultantName' => $name !== '' ? $name : (trim($row->nick_name ?? '') ?: (string) $row->employee_id),
                    'contractId' => (string) $row->contract_id,
                    'contractCode' => trim($row->contract_number ?? '') ?: (string) $row->contract_id,
                    'contractStart' => substr($row->start_date, 0, 10),
                    'contractEnd' => $row->end_date ? substr($row->end_date, 0, 10) : null,
                    'approvedAt' => CarbonImmutable::parse($row->approved_at, config('app.timezone'))
                        ->setTimezone('Asia/Jakarta')->toIso8601String(),
                    'entries' => [],
                ];
            }
            $sheets[$id]['entries'][] = [
                'id' => (string) $row->entry_id,
                'date' => $row->work_date,
                'activity' => $row->activity,
                'project' => $row->project_label,
                'location' => $row->location,
                'startTime' => $row->start_time === null ? null : substr($row->start_time, 0, 5).':00',
                'endTime' => $row->end_time === null ? null : substr($row->end_time, 0, 5).':00',
                'hours' => (float) $row->hours,
            ];
        }

        $response = $this->response([
            'entity' => 'ECLECTIC',
            'month' => $month,
            'generatedAt' => $generatedAt->format('Y-m-d\TH:i:s.uP'),
            'sheets' => array_values($sheets),
        ]);
        return strlen($response->getContent()) <= self::MAX_BYTES
            ? $response
            : $this->response(['message' => 'External timesheet export exceeds the response limit.'], 422);
    }

    private function response(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store');
    }
}

