<?php

namespace App\Http\Controllers;

use App\Models\Attendance\AttendanceRecord;
use App\Models\Attendance\Shift;
use App\Services\HolidayService;
use App\Support\EcoSlipIntegration;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EcoSlipActualAttendanceController extends Controller
{
    private const ENTITY = 'ECLECTIC';
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function records(Request $request, HolidayService $holidays): JsonResponse
    {
        if ($error = $this->authorizeExport($request)) {
            return $error;
        }

        $month = $request->query('month');
        if (!is_string($month) || !preg_match('/\A(?:[2-8][0-9]{3}|9[0-9]{3})-(?:0[1-9]|1[0-2])\z/', $month)
            || str_starts_with($month, '9999-')) {
            return $this->json(['message' => 'Supply a valid month in YYYY-MM format.'], 422);
        }

        return $this->monthlySnapshot($month, $holidays);
    }

    public function monthlySnapshot(string $month, HolidayService $holidays): JsonResponse
    {
        return $this->snapshot(fn () => $this->exportRecords($month, $holidays));
    }

    private function exportRecords(string $month, HolidayService $holidays): JsonResponse
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $start = CarbonImmutable::parse($month.'-01', 'Asia/Jakarta');
        $holidayDates = $holidays->getHolidayDates($start->year, $start->year);
        $rows = [];
        $query = AttendanceRecord::query()
            ->with(['shift', 'checkInBranch', 'checkOutBranch', 'checkInProjectSite', 'checkOutProjectSite'])
            ->whereBetween('attendance_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereIn('employee_id', EcoSlipIntegration::activeInternal()->select('e.employee_id'));

        foreach ($query->lazyById(500) as $record) {
            if (count($rows) >= self::MAX_ROWS) {
                return $this->json(['message' => 'Attendance export exceeds the row limit.'], 422);
            }
            $date = $record->attendance_date->toDateString();
            $status = $record->day_status;
            $schedule = $record->shift ? $this->shift($record->shift) : null;
            $rest = in_array($status, ['holiday', 'weekend'], true) || in_array($date, $holidayDates, true)
                || $schedule && !in_array((int) $record->attendance_date->format('N'), $schedule['days'], true);
            $facts = [
                'status' => $status, 'dayKind' => $rest ? 'RestDay' : 'Workday',
                'in' => $this->punch($record, 'check_in'),
                'out' => $this->punch($record, 'check_out'),
                'shiftName' => $record->shift?->name, 'shiftId' => $schedule['id'] ?? null, 'schedule' => $schedule,
                'source' => $record->source, 'workSeconds' => (int) ($record->work_seconds ?? $record->work_minutes * 60),
                'overtimeMinutes' => (int) $record->overtime_minutes, 'lateMinutes' => (int) $record->late_minutes,
                'earlyLeaveMinutes' => (int) $record->early_leave_minutes, 'flags' => array_values($record->flags ?? []),
            ];
            $rows[] = [
                'id' => (string) $record->id, 'employeeId' => (string) $record->employee_id, 'date' => $date,
                'version' => hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR)), 'facts' => $facts,
            ];
        }

        return $this->bounded(['entity' => self::ENTITY, 'month' => $month,
            'generatedAt' => $now->format('Y-m-d\TH:i:s.uP'), 'rows' => $rows]);
    }

    public function master(Request $request, HolidayService $holidays): JsonResponse
    {
        if ($error = $this->authorizeExport($request)) {
            return $error;
        }

        return $this->snapshot(fn () => $this->exportMaster($holidays));
    }

    private function exportMaster(HolidayService $holidays): JsonResponse
    {
        $today = CarbonImmutable::now('Asia/Jakarta');
        $rules = DB::table('attendance_settings')->orderBy('id')->first();
        $shifts = Shift::query()->orderBy('id')->get()->map(fn ($shift) => $this->shift($shift))->all();
        if (!collect($shifts)->contains(fn ($shift) => $shift['default'] && $shift['active'])) {
            $shifts[] = [
                'id' => 'default', 'name' => 'Regular Office',
                'start' => $rules?->default_check_in ?? '08:00:00', 'end' => $rules?->default_check_out ?? '17:00:00',
                'tolerance' => (int) ($rules?->default_late_tolerance_minutes ?? 0), 'breakMinutes' => 0,
                'days' => [1, 2, 3, 4, 5], 'overnight' => ($rules?->default_check_out ?? '17:00:00') <= ($rules?->default_check_in ?? '08:00:00'),
                'default' => true, 'active' => true,
            ];
        }
        $assignments = DB::table('employee_shifts')
            ->whereIn('employee_id', EcoSlipIntegration::activeInternal()->select('e.employee_id'))
            ->orderBy('id')->get()->map(fn ($row) => [
            'shiftId' => 'eco-'.$row->shift_id, 'employeeId' => (string) $row->employee_id,
            'from' => substr((string) $row->start_date, 0, 10), 'to' => $row->end_date ? substr((string) $row->end_date, 0, 10) : null,
        ])->all();
        $offices = DB::table('branches')->whereNull('deleted_at')->orderBy('id')->get();
        $sites = DB::table('project_sites')->whereNull('deleted_at')->orderBy('id')->get();
        $projectPeople = DB::table('delivery_project_employee')->whereIn('delivery_projects_id', $sites->pluck('delivery_projects_id')->unique())
            ->whereIn('employee_id', EcoSlipIntegration::activeInternal()->select('e.employee_id'))
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $today->toDateString()))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today->toDateString()))
            ->orderBy('employee_id')->get(['delivery_projects_id', 'employee_id'])->groupBy('delivery_projects_id');
        $locations = $offices->map(fn ($row) => $this->location($row, 'office', []))
            ->concat($sites->map(fn ($row) => $this->location($row, 'project', $projectPeople->get($row->delivery_projects_id, collect())
                ->pluck('employee_id')->map(fn ($id) => (string) $id)->unique()->values()->all())))->values()->all();
        $sources = DB::table('attendance_sources')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($row) => [
            'code' => $row->code, 'name' => $row->name, 'description' => $row->description ?? '',
            'active' => (bool) $row->is_active, 'web' => (bool) $row->is_web_checkin, 'builtIn' => (bool) $row->is_builtin,
        ])->all();
        $source = $rules?->attendance_source ?? 'ess_login';
        if (!collect($sources)->contains(fn ($row) => $row['code'] === $source)) {
            $sources[] = ['code' => $source, 'name' => $source, 'description' => '',
                'active' => $source === 'ess_login', 'web' => $source === 'ess_login', 'builtIn' => true];
        }

        return $this->bounded(['entity' => self::ENTITY, 'master' => [
            'policy' => [
                'mode' => $rules?->geofence_mode ?? 'flag', 'accuracyMeters' => (int) ($rules?->min_accuracy_meters ?? 100),
                'requireLocation' => (bool) ($rules?->require_location ?? true),
                'maxShifts' => (int) ($rules?->max_shifts_per_employee ?? 1),
                'allowCorrection' => (bool) ($rules?->allow_self_correction ?? true),
                'correctionDays' => (int) ($rules?->correction_max_days ?? 30),
                'autoCloseHours' => (int) ($rules?->auto_close_hours ?? 0),
                'showDiagnostics' => (bool) ($rules?->show_location_diagnostic ?? false), 'source' => $source,
                'holidays' => array_values($holidays->getHolidayDates($today->year, $today->year + 1)),
            ],
            'shifts' => $shifts, 'assignments' => $assignments, 'locations' => $locations, 'sources' => $sources,
        ]]);
    }

    private function snapshot(callable $export): JsonResponse
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        return DB::transaction($export);
    }

    private function shift(Shift $shift): array
    {
        return [
            'id' => 'eco-'.$shift->id, 'name' => $shift->name, 'start' => $shift->check_in_time,
            'end' => $shift->check_out_time, 'tolerance' => $shift->late_tolerance_minutes,
            'breakMinutes' => $shift->break_minutes, 'days' => $shift->workDayNumbers(),
            'overnight' => $shift->crosses_midnight, 'default' => $shift->is_default, 'active' => $shift->is_active,
        ];
    }

    private function location(object $row, string $kind, array $employees): array
    {
        return ['id' => $kind.'-'.$row->id, 'name' => $row->name, 'kind' => $kind,
            'latitude' => (float) $row->latitude, 'longitude' => (float) $row->longitude,
            'radius' => (int) $row->radius_meters, 'active' => (bool) $row->is_active,
            'override' => $row->geofence_override ?? null, 'employeeIds' => $employees];
    }

    private function punch(AttendanceRecord $record, string $side): ?array
    {
        $time = $record->{$side.'_at'};
        if (!$time) {
            return null;
        }
        $branch = $side === 'check_in' ? $record->checkInBranch : $record->checkOutBranch;
        $site = $side === 'check_in' ? $record->checkInProjectSite : $record->checkOutProjectSite;
        $distance = $record->{$side.'_distance_m'};
        return [
            'at' => $time->toIso8601String(), 'gpsStatus' => $record->{$side.'_gps_status'},
            'location' => $branch?->name ?? $site?->name, 'match' => $record->{$side.'_match_type'},
            'distance' => $distance === null ? null : (float) $distance, 'source' => $record->{$side.'_source'},
        ];
    }

    private function authorizeExport(Request $request): ?JsonResponse
    {
        if (!EcoSlipIntegration::accepts($request, 'attendance')) {
            return $this->json(['message' => 'Invalid or missing service token.'], 401)
                ->header('WWW-Authenticate', 'Bearer');
        }
        if ($disabled = EcoSlipIntegration::disabledResponse('attendance')) {
            return $disabled;
        }
        return $request->query('entity') === self::ENTITY ? null :
            $this->json(['message' => 'Entity is outside the export scope.'], 403);
    }

    private function bounded(array $data): JsonResponse
    {
        $response = $this->json($data);
        return strlen($response->getContent()) <= self::MAX_BYTES ? $response :
            $this->json(['message' => 'Attendance export exceeds the response limit.'], 422);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
