<?php

namespace App\Services;

use App\Enums\PersonnelSubarea;
use App\Exceptions\MandaysClaimException;
use App\Models\ConsultantMandaysDetail;
use App\Models\Employee;
use App\Models\MandaysClaim;
use App\Models\ReportingPeriod;
use App\Models\Timesheet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aturan Claim Mandays: menguangkan timesheet Support.
 *
 * Satu-satunya tempat yang menghitung kuota MD per (karyawan, tiket):
 *   quota     = approved mandays + approved additional dari Resolution Days (ConsultantMandaysDetail)
 *   consumed  = jumlah MD klaim berstatus submitted dan approved (ditolak mengembalikan MD)
 *   remaining = quota - consumed
 *
 * Status timesheet Support mencerminkan klaimnya: draft = belum diklaim, submitted = klaim
 * menunggu, approved = klaim disetujui, klaim ditolak = kembali draft.
 */
class MandaysClaimService
{
    public function __construct(private PeriodService $periods) {}

    // ── Kuota ─────────────────────────────────────────────────────────────────

    /** Kuota MD yang disetujui Head untuk karyawan ini di tiket ini, atau null bila belum ada. */
    public function quota(int $ticketId, int $employeeId): ?float
    {
        return ConsultantMandaysDetail::approvedQuotas([$ticketId], $employeeId)[$ticketId . '_' . $employeeId] ?? null;
    }

    /**
     * MD yang sudah dipakai klaim, per "ticketId_employeeId".
     *
     * @param  iterable<int>       $ticketIds
     * @param  iterable<int>|null  $employeeIds  null = semua karyawan
     * @return array<string,float>
     */
    public function consumedMap(iterable $ticketIds, ?iterable $employeeIds = null, ?int $excludeClaimId = null): array
    {
        $ticketIds = collect($ticketIds)->filter()->unique()->values();
        if ($ticketIds->isEmpty()) {
            return [];
        }

        $rows = MandaysClaim::countsAgainstQuota()
            ->whereIn('ticket_id', $ticketIds)
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('employee_id', collect($employeeIds)->filter()->unique()->values()))
            ->when($excludeClaimId, fn ($q) => $q->where('id', '!=', $excludeClaimId))
            ->groupBy('ticket_id', 'employee_id')
            ->selectRaw('ticket_id, employee_id, SUM(md_consumed) as total')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->ticket_id . '_' . $row->employee_id] = round((float) $row->total, 2);
        }

        return $map;
    }

    public function consumed(int $ticketId, int $employeeId, ?int $excludeClaimId = null): float
    {
        return $this->consumedMap([$ticketId], [$employeeId], $excludeClaimId)[$ticketId . '_' . $employeeId] ?? 0.0;
    }

    /** Sisa kuota, atau null bila belum ada MD yang disetujui. */
    public function remaining(int $ticketId, int $employeeId, ?int $excludeClaimId = null): ?float
    {
        $quota = $this->quota($ticketId, $employeeId);

        return $quota === null ? null : round($quota - $this->consumed($ticketId, $employeeId, $excludeClaimId), 2);
    }

    // ── Timesheet yang bisa diklaim ───────────────────────────────────────────

    /** Timesheet Support milik karyawan di tiket ini yang belum diklaim (status draft). */
    public function claimableTimesheets(int $employeeId, int $ticketId): Collection
    {
        return Timesheet::where('employee_id', $employeeId)
            ->where('ticket_id', $ticketId)
            ->whereNull('delivery_projects_id')
            ->where('is_non_project', false)
            ->where('status', 'draft')
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Klaim yang sedang memegang tiap timesheet (menunggu atau disetujui).
     *
     * @param  iterable<int>  $timesheetIds
     * @return array<int, array{id:int, status:string}>  dikunci id timesheet
     */
    public function liveClaimsByTimesheet(iterable $timesheetIds): array
    {
        $ids = collect($timesheetIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('mandays_claim_timesheets as mct')
            ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
            ->whereIn('mct.timesheet_id', $ids)
            ->whereIn('mc.status', ['submitted', 'approved'])
            ->whereNull('mc.deleted_at')
            ->get(['mct.timesheet_id', 'mc.id', 'mc.status'])
            ->mapWithKeys(fn ($r) => [(int) $r->timesheet_id => ['id' => (int) $r->id, 'status' => $r->status]])
            ->all();
    }

    // ── Membuat klaim ─────────────────────────────────────────────────────────

    /**
     * @param  int[]  $timesheetIds
     * @throws MandaysClaimException
     */
    public function create(
        int $employeeId,
        int $ticketId,
        array $timesheetIds,
        float $mdConsumed,
        ?string $notes,
        bool $bypassPeriodGate = false,
    ): MandaysClaim {
        $timesheetIds = array_values(array_unique(array_map('intval', $timesheetIds)));

        if (!$timesheetIds) {
            throw new MandaysClaimException('Select at least one timesheet to claim.');
        }
        if ($mdConsumed <= 0) {
            throw new MandaysClaimException('MD Consumed must be greater than 0.');
        }

        $submitDate = today();

        return DB::transaction(function () use ($employeeId, $ticketId, $timesheetIds, $mdConsumed, $notes, $bypassPeriodGate, $submitDate) {
            // Kunci per karyawan: dua klik atau tab tidak bisa mengklaim timesheet yang sama
            // atau melewati sisa kuota bersamaan (pola yang sama dengan cek overlap timesheet).
            Employee::where('employee_id', $employeeId)->lockForUpdate()->first();

            $quota = $this->quota($ticketId, $employeeId);
            if ($quota === null) {
                throw new MandaysClaimException('No approved mandays found for you on this ticket. Contact your Head.');
            }

            $rows = Timesheet::whereIn('id', $timesheetIds)->lockForUpdate()->get();
            if ($rows->count() !== count($timesheetIds)) {
                throw new MandaysClaimException('One or more selected timesheets no longer exist. Refresh and try again.');
            }

            foreach ($rows as $row) {
                if ((int) $row->employee_id !== $employeeId) {
                    throw new MandaysClaimException('You can only claim your own timesheets.');
                }
                $isSupport = $row->ticket_id !== null && !$row->delivery_projects_id && !$row->is_non_project;
                if (!$isSupport || (int) $row->ticket_id !== $ticketId) {
                    throw new MandaysClaimException('All selected timesheets must be Support timesheets of the chosen ticket.');
                }
                if ($row->status !== 'draft') {
                    throw new MandaysClaimException(
                        'The timesheet of ' . ($row->activity_date ?? $row->date)->format('D, j M Y') . ' is already claimed or not claimable.'
                    );
                }
            }

            if (!$bypassPeriodGate) {
                $check = $this->periods->canSubmitTimesheet($employeeId, $submitDate, PeriodService::DOMAIN_SUPPORT);
                if (!$check['allowed']) {
                    throw new MandaysClaimException($check['reason']);
                }
            }

            if ($mdConsumed > 1) {
                $subarea = Employee::find($employeeId)?->basicData?->personnel_subarea;
                if ($subarea === PersonnelSubarea::PROJECT->value) {
                    throw new MandaysClaimException(
                        'Personnel under the Project subarea can claim a maximum of 1 MD per claim. Please split this into multiple claims.'
                    );
                }
            }

            $remaining = round($quota - $this->consumed($ticketId, $employeeId), 2);
            if (round($mdConsumed, 2) > $remaining) {
                throw new MandaysClaimException(
                    "MD Consumed exceeds the remaining quota for this ticket. Remaining is {$remaining}. Contact your Head to increase the quota."
                );
            }

            $period = ReportingPeriod::periodFor($submitDate);

            $claim = MandaysClaim::create([
                'employee_id'  => $employeeId,
                'ticket_id'    => $ticketId,
                'submit_date'  => $submitDate->toDateString(),
                'md_consumed'  => round($mdConsumed, 2),
                'notes'        => $notes,
                'status'       => 'submitted',
                'period_year'  => $period['year'],
                'period_month' => $period['month'],
            ]);

            $claim->timesheets()->attach($rows->pluck('id')->all());

            foreach ($rows as $row) {
                $row->update([
                    'status'       => 'submitted',
                    'period_year'  => $period['year'],
                    'period_month' => $period['month'],
                ]);
            }

            return $claim->load('timesheets');
        });
    }

    // ── Keputusan approver ────────────────────────────────────────────────────

    /** @throws MandaysClaimException */
    public function approve(MandaysClaim $claim, int $actorId): MandaysClaim
    {
        return DB::transaction(function () use ($claim, $actorId) {
            $locked = MandaysClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw new MandaysClaimException('Only submitted claims can be approved.');
            }

            // Serialkan dengan create(): kuota dibaca di bawah lock karyawan yang sama.
            Employee::where('employee_id', $locked->employee_id)->lockForUpdate()->first();

            $quota = $this->quota((int) $locked->ticket_id, (int) $locked->employee_id);
            if ($quota === null) {
                throw new MandaysClaimException('Cannot approve: no approved mandays found for the employee on this ticket.');
            }

            // Kuota bisa diturunkan setelah klaim diajukan: klaim ini harus masih muat.
            $others    = $this->consumed((int) $locked->ticket_id, (int) $locked->employee_id, (int) $locked->id);
            $remaining = round($quota - $others - $locked->md_consumed, 2);
            if ($remaining < 0) {
                throw new MandaysClaimException(
                    "Cannot approve: MD Consumed exceeds the remaining quota for this ticket. Remaining would be {$remaining}."
                );
            }

            $approval = ['status' => 'approved', 'approved_by' => $actorId, 'approved_at' => now()];

            $locked->update($approval);

            // Timesheet ikut membawa approver: kolom Action By, panel detail, dan export membacanya dari sana.
            foreach ($locked->timesheets()->get() as $timesheet) {
                $timesheet->update($approval);
            }

            return $locked->fresh(['timesheets']);
        });
    }

    /** @throws MandaysClaimException */
    public function reject(MandaysClaim $claim, string $reason): MandaysClaim
    {
        return DB::transaction(function () use ($claim, $reason) {
            $locked = MandaysClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'submitted') {
                throw new MandaysClaimException('Only submitted claims can be rejected.');
            }

            $locked->update(['status' => 'rejected', 'rejection_reason' => $reason]);

            // Timesheet-nya bebas diklaim ulang.
            foreach ($locked->timesheets()->get() as $timesheet) {
                $timesheet->update(['status' => 'draft']);
            }

            return $locked->fresh(['timesheets']);
        });
    }

    // ── MD per timesheet untuk laporan ────────────────────────────────────────

    /**
     * Ekspresi SQL: MD yang dibebankan ke SATU timesheet.
     *
     * Entri Support mengambil bagiannya dari klaim yang menaunginya (submitted atau approved):
     * MD klaim dibagi ke timesheet-nya sebanding dengan durasi, jadi jumlah per klaim tetap sama
     * dengan MD klaim. Entri lama yang punya md_consumed memakai nilai itu, dan (bila diminta)
     * entri tanpa keduanya memakai durasi / 480 (8 jam = 1 hari).
     *
     * @param  string  $table  nama atau alias tabel timesheets di query pemanggil
     */
    public static function mdSqlExpression(string $table = 'timesheets', bool $fallbackToDuration = true): string
    {
        $share = "(SELECT mc.md_consumed * 1.0 * {$table}.duration_minutes / NULLIF("
            . '(SELECT SUM(t2.duration_minutes) FROM mandays_claim_timesheets m2'
            . ' JOIN timesheets t2 ON t2.id = m2.timesheet_id WHERE m2.mandays_claim_id = mc.id), 0)'
            . ' FROM mandays_claim_timesheets mct'
            . ' JOIN mandays_claims mc ON mc.id = mct.mandays_claim_id'
            . " WHERE mct.timesheet_id = {$table}.id AND mc.status IN ('submitted', 'approved') AND mc.deleted_at IS NULL"
            . ' LIMIT 1)';

        return $fallbackToDuration
            ? "COALESCE({$share}, {$table}.md_consumed, {$table}.duration_minutes / 480.0, 0)"
            : "COALESCE({$share}, {$table}.md_consumed, 0)";
    }

    /**
     * Untuk export: bagian MD tiap timesheet dari klaim aktifnya (dibagi sebanding durasi).
     * Timesheet yang belum diklaim tidak muncul di hasil.
     *
     * @param  iterable<int>  $timesheetIds
     * @return array<int, array{claim_id:int, md:float}>  dikunci id timesheet
     */
    public function claimShares(iterable $timesheetIds): array
    {
        $ids = collect($timesheetIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $rows = DB::table('timesheets')
            ->join('mandays_claim_timesheets as mct', 'mct.timesheet_id', '=', 'timesheets.id')
            ->join('mandays_claims as mc', 'mc.id', '=', 'mct.mandays_claim_id')
            ->whereIn('timesheets.id', $ids)
            ->whereIn('mc.status', ['submitted', 'approved'])
            ->whereNull('mc.deleted_at')
            ->select(
                'timesheets.id',
                'mc.id as claim_id',
                DB::raw('mc.md_consumed * 1.0 * timesheets.duration_minutes / NULLIF('
                    . '(SELECT SUM(t2.duration_minutes) FROM mandays_claim_timesheets m2'
                    . ' JOIN timesheets t2 ON t2.id = m2.timesheet_id WHERE m2.mandays_claim_id = mc.id), 0) as md')
            )
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->id] = ['claim_id' => (int) $row->claim_id, 'md' => round((float) $row->md, 2)];
        }

        return $map;
    }

    // ── Pembantu tampilan ─────────────────────────────────────────────────────

    /** Total hari dari timesheet yang dipilih (8 jam = 1 hari), dua desimal. */
    public static function totalDays(iterable $timesheets): float
    {
        $minutes = 0;
        foreach ($timesheets as $timesheet) {
            $minutes += (int) $timesheet->duration_minutes;
        }

        return MandaysClaim::daysFor($minutes);
    }
}
