<?php

namespace App\Services;

use App\Exceptions\BackdateNotAllowedException;
use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\PeriodLateExceptionRequest;
use App\Models\ReportingPeriod;
use App\Models\TimesheetBackdateRequest;
use App\Support\LateAccessSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aturan Back Date timesheet Project.
 *
 * Boleh tidaknya sebuah tanggal diisi tetap ditentukan PeriodService::canSubmitTimesheet.
 * Service ini hanya menambahkan syarat: tanggal lampau butuh request Back Date yang
 * disetujui. Bila periodenya sudah lewat/tertutup, akses Closed Period harus ada dulu.
 *
 * Request Back Date selalu berdomain Project: yang memutuskan Head Project, apa pun role
 * utama pemohon. Aturan periode tetap mengikuti domain periode pemohon ($periodDomain,
 * dari role utamanya; null = tidak terikat periode), sama dengan PeriodService.
 */
class TimesheetBackdateService
{
    public const MAX_DATES = 5;

    public function __construct(private PeriodService $periods) {}

    public static function periodPassedMessage(string $periodLabel): string
    {
        return "This period has already passed, so Back Date is not available yet. "
             . "Please request Closed Period access for {$periodLabel} first, then submit the Back Date request after it has been approved.";
    }

    /**
     * Periode yang hanya bisa diisi lewat akses Closed Period untuk domain ini:
     * lebih lama dari periode sebelumnya, atau ditutup (global maupun domain).
     */
    public function requiresClosedPeriodAccess(ReportingPeriod $period, string $domain): bool
    {
        $current = ReportingPeriod::periodFor(now());
        $diff    = ($current['year'] * 12 + $current['month']) - ($period->year * 12 + $period->month);

        if ($diff < 0) return false;
        if ($diff > 1) return true;

        return $period->global_status === 'closed' || $period->domainStatus($domain) === 'closed';
    }

    /**
     * Apakah tanggal ini boleh diajukan Back Date oleh karyawan.
     *
     * @return array{allowed:bool,code:string,message:string,period_id:?int,period_label:?string}
     */
    public function checkDate(int $employeeId, ?string $periodDomain, Carbon $date): array
    {
        $coords = ReportingPeriod::periodFor($date);
        $period = ReportingPeriod::where('year', $coords['year'])->where('month', $coords['month'])->first();
        $label  = Carbon::create($coords['year'], $coords['month'], 1)->format('F Y');

        $result = fn (bool $allowed, string $code, string $message = '') => [
            'allowed'      => $allowed,
            'code'         => $code,
            'message'      => $message,
            'period_id'    => $period?->id,
            'period_label' => $label,
        ];

        if ($date->copy()->startOfDay()->gte(today())) {
            return $result(false, 'not_past', 'Back Date can only be requested for dates before today.');
        }

        $gate = $this->periods->canSubmitTimesheet($employeeId, $date, PeriodService::DOMAIN_PROJECT);
        if ($gate['allowed']) {
            return $result(true, 'ok');
        }

        if (!$period) {
            return $result(false, 'no_period', $gate['reason']);
        }

        if ($periodDomain !== null && $this->requiresClosedPeriodAccess($period, $periodDomain)) {
            return $result(false, 'needs_closed_period', self::periodPassedMessage($label));
        }

        return $result(false, 'not_open', $gate['reason']);
    }

    /** @param string[] $dates format Y-m-d */
    public function createRequest(int $employeeId, ?string $periodDomain, int $projectId, array $dates, string $notes): TimesheetBackdateRequest
    {
        $dates = array_values(array_unique($dates));
        sort($dates);

        if (!$dates) {
            throw new BackdateNotAllowedException('Please choose at least one date.');
        }
        if (count($dates) > self::MAX_DATES) {
            throw new BackdateNotAllowedException('A request can hold at most ' . self::MAX_DATES . ' dates.');
        }

        return DB::transaction(function () use ($employeeId, $periodDomain, $projectId, $dates, $notes) {
            // Kunci per karyawan: dua klik/tab tidak bisa membuat request ganda
            Employee::where('employee_id', $employeeId)->lockForUpdate()->first();

            if (!$this->openProjectOf($employeeId, $projectId)) {
                throw new BackdateNotAllowedException('Please choose an active project of which you are a member.');
            }

            foreach ($dates as $date) {
                $check = $this->checkDate($employeeId, $periodDomain, Carbon::parse($date));
                if (!$check['allowed']) {
                    throw new BackdateNotAllowedException($check['message'], $check['code'], $check['period_id']);
                }

                $duplicate = TimesheetBackdateRequest::where('employee_id', $employeeId)
                    ->where('delivery_projects_id', $projectId)
                    ->where(fn ($q) => $q
                        ->whereIn('status', ['pending_head', 'pending_rpmo'])
                        ->orWhere(fn ($a) => $a->where('status', 'approved')->where('expires_at', '>', now())))
                    ->whereHas('dates', fn ($q) => $q->whereDate('date', $date))
                    ->exists();

                if ($duplicate) {
                    throw new BackdateNotAllowedException(
                        'You already have a pending or active Back Date request for '
                        . Carbon::parse($date)->format('D, j M Y') . ' on this project.'
                    );
                }
            }

            $request = TimesheetBackdateRequest::create([
                'employee_id'          => $employeeId,
                'domain'               => PeriodService::DOMAIN_PROJECT,
                'delivery_projects_id' => $projectId,
                'notes'                => $notes,
                'status'               => 'pending_head',
            ]);

            foreach ($dates as $date) {
                $request->dates()->create(['date' => $date]);
            }

            return $request->load(['dates', 'project']);
        });
    }

    public function headDecide(TimesheetBackdateRequest $request, int $actorId, bool $approve, ?string $notes): TimesheetBackdateRequest
    {
        return $this->decide($request, $actorId, 'pending_head', function (TimesheetBackdateRequest $locked) use ($actorId, $approve, $notes) {
            $locked->update($approve
                ? ['status' => 'pending_rpmo', 'head_id' => $actorId, 'head_approved_at' => now(), 'head_notes' => $notes]
                : ['status' => 'rejected', 'rejected_by' => $actorId, 'rejected_at' => now(), 'rejection_notes' => $notes]);
        });
    }

    public function rpmoDecide(TimesheetBackdateRequest $request, int $actorId, bool $approve, ?string $notes): TimesheetBackdateRequest
    {
        return $this->decide($request, $actorId, 'pending_rpmo', function (TimesheetBackdateRequest $locked) use ($actorId, $approve, $notes) {
            if (!$approve) {
                $locked->update(['status' => 'rejected', 'rejected_by' => $actorId, 'rejected_at' => now(), 'rejection_notes' => $notes]);
                return;
            }

            $locked->update([
                'status'           => 'approved',
                'rpmo_id'          => $actorId,
                'rpmo_approved_at' => now(),
                'rpmo_notes'       => $notes,
                'expires_at'       => $this->expiryFor($locked),
            ]);
        });
    }

    /** Request aktif yang memberi karyawan hak mengisi tanggal ini pada project ini. */
    public function activeAccess(int $employeeId, int $projectId, Carbon $date): ?TimesheetBackdateRequest
    {
        return TimesheetBackdateRequest::where('employee_id', $employeeId)
            ->where('delivery_projects_id', $projectId)
            ->where('status', 'approved')
            ->where('expires_at', '>', now())
            ->whereHas('dates', fn ($q) => $q->whereDate('date', $date->toDateString()))
            ->orderByDesc('expires_at')
            ->first();
    }

    /**
     * Pasangan tanggal + project yang sekarang bisa diisi karyawan (untuk dropdown Submit Date).
     *
     * @return array<int, array<string, mixed>>
     */
    public function availableDates(int $employeeId): array
    {
        $requests = TimesheetBackdateRequest::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('expires_at', '>', now())
            ->with(['dates', 'project'])
            ->get();

        $rows = [];
        foreach ($requests as $request) {
            if (!$request->project || !$this->openProjectOf($employeeId, $request->delivery_projects_id)) {
                continue;
            }
            foreach ($request->dates as $row) {
                if (!$this->periods->canSubmitTimesheet($employeeId, $row->date, PeriodService::DOMAIN_PROJECT)['allowed']) {
                    continue;
                }
                $key = $row->date->toDateString() . '_' . $request->delivery_projects_id;
                if (isset($rows[$key]) && $rows[$key]['expires_at_iso'] >= $request->expires_at->toIso8601String()) {
                    continue;
                }
                $rows[$key] = [
                    'date'           => $row->date->toDateString(),
                    'date_label'     => $row->date->format('D, j M Y'),
                    'date_short'     => $row->date->format('j M'),
                    'project_id'     => $request->delivery_projects_id,
                    'project_name'   => $request->project->name,
                    'expires_label'  => $request->expires_at->format('D, j M H:i'),
                    'expires_at_iso' => $request->expires_at->toIso8601String(),
                ];
            }
        }
        ksort($rows);

        return array_values($rows);
    }

    /** Project aktif (belum ditutup) tempat karyawan menjadi anggota tim. */
    public function openProjectOf(int $employeeId, int $projectId): ?DeliveryProject
    {
        $project = DeliveryProject::whereKey($projectId)
            ->whereHas('teamMembers', fn ($q) => $q->where('employee.employee_id', $employeeId))
            ->first();

        return ($project && !$project->is_closed && $project->category !== 'Closed') ? $project : null;
    }

    private function decide(TimesheetBackdateRequest $request, int $actorId, string $expected, callable $apply): TimesheetBackdateRequest
    {
        return DB::transaction(function () use ($request, $actorId, $expected, $apply) {
            $locked = TimesheetBackdateRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== $expected) {
                throw new BackdateNotAllowedException(
                    'This request is no longer waiting for ' . ($expected === 'pending_head' ? 'Head' : 'RPMO') . ' approval. Please refresh the list.'
                );
            }
            if ((int) $locked->employee_id === $actorId) {
                throw new BackdateNotAllowedException('You cannot approve or reject your own request. Another authorised approver must decide it.');
            }

            $apply($locked);

            return $locked->fresh(['dates', 'project']);
        });
    }

    /**
     * Batas akses dari pengaturan Late Access, tetapi tidak melewati akses Closed Period bila ada
     * tanggal yang bergantung pada akses itu.
     */
    private function expiryFor(TimesheetBackdateRequest $request): Carbon
    {
        $expires      = LateAccessSettings::expiry();
        $periodDomain = $this->periods->getDomainForEmployee((int) $request->employee_id);

        foreach ($request->dates()->get() as $row) {
            $check = $this->checkDate((int) $request->employee_id, $periodDomain, $row->date);
            if (!$check['allowed']) {
                throw new BackdateNotAllowedException(
                    'Cannot approve ' . $row->date->format('D, j M Y') . ': ' . $check['message'], $check['code'], $check['period_id']
                );
            }

            $period = ReportingPeriod::find($check['period_id']);
            if ($period && $periodDomain !== null && $this->requiresClosedPeriodAccess($period, $periodDomain)) {
                $closedUntil = PeriodLateExceptionRequest::where('period_id', $period->id)
                    ->where('employee_id', $request->employee_id)
                    ->where('status', 'approved')
                    ->where('expires_at', '>', now())
                    ->max('expires_at');

                if ($closedUntil && Carbon::parse($closedUntil)->lt($expires)) {
                    $expires = Carbon::parse($closedUntil);
                }
            }
        }

        return $expires;
    }
}
