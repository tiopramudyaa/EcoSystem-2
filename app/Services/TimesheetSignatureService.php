<?php

namespace App\Services;

use App\Models\EmployeeHrProfile;
use App\Models\ReportingPeriod;
use App\Models\TimesheetSignature;
use App\Support\TimesheetReviewException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Aturan tanda tangan form timesheet:
 *   Prepared By  : hanya karyawan itu sendiri.
 *   Approved By  : hanya approver di form (bukan karyawan itu sendiri), setelah Prepared By
 *                  berlaku dan semua entri periode itu berstatus approved.
 *   Berlaku      : selama isi timesheet sama dengan saat ditandatangani (data_hash).
 */
class TimesheetSignatureService
{
    public const DISK = 'local';

    private const REASONS = [
        'not_signed' => 'not signed yet',
        'no_profile' => 'no signature on the employee profile',
        'data_changed' => 'the timesheet changed after signing',
        'approver_changed' => 'the project approver changed after signing',
        'prepared_missing' => 'Prepared By must be signed first',
        'not_approved' => 'some entries are no longer approved',
    ];

    public function __construct(private TimesheetFormService $forms)
    {
    }

    public function dataHash(int $employeeId, int $projectId, int $year, int $month): string
    {
        return $this->hashOf($this->entries($employeeId, $projectId, $year, $month));
    }

    private function hashOf($entries): string
    {
        $rows = $entries
            ->map(fn ($e) => [substr((string) $e->date, 0, 10), (string) $e->start_time, (string) $e->end_time, (string) $e->presence, trim((string) $e->location), trim((string) $e->description)])
            ->all();

        return hash('sha256', json_encode($rows));
    }

    /**
     * Status tanda tangan kedua peran. `file` = path absolut salinan gambar, hanya bila berlaku.
     *
     * @param  array{id:int}|null  $approver  approver form (hasil TimesheetFormService::approverFor)
     * @return array<string, array{signed:bool, reason:?string, reason_text:?string, signed_at:?string, file:?string}>
     */
    public function state(int $employeeId, int $projectId, int $year, int $month, ?array $approver): array
    {
        $records = TimesheetSignature::where(['employee_id' => $employeeId, 'delivery_projects_id' => $projectId, 'period_year' => $year, 'period_month' => $month])->get()->keyBy('role');
        $entries = $records->isEmpty() ? null : $this->entries($employeeId, $projectId, $year, $month);
        $hash = $entries ? $this->hashOf($entries) : null;

        $out = [];
        foreach (['prepared' => $employeeId, 'approved' => $approver['id'] ?? null] as $role => $expected) {
            $rec = $records[$role] ?? null;
            $reason = null;
            if (!$rec) {
                $reason = $expected && EmployeeHrProfile::signaturePathOf((int) $expected) ? 'not_signed' : 'no_profile';
            } elseif ($rec->data_hash !== $hash) {
                $reason = 'data_changed';
            } elseif ((int) $rec->signer_employee_id !== (int) $expected) {
                $reason = 'approver_changed';
            } elseif ($role === 'approved' && !$out['prepared']['signed']) {
                $reason = 'prepared_missing';
            } elseif ($role === 'approved' && $entries->contains(fn ($e) => $e->status !== 'approved')) {
                $reason = 'not_approved';
            } elseif (!Storage::disk(self::DISK)->exists($rec->signature_path)) {
                $reason = 'not_signed';
            }
            $out[$role] = [
                'signed' => $reason === null,
                'reason' => $reason,
                'reason_text' => $reason ? self::REASONS[$reason] : null,
                'signed_at' => $reason === null ? $rec->signed_at->format('d M Y H:i') : null,
                'file' => $reason === null ? Storage::disk(self::DISK)->path($rec->signature_path) : null,
            ];
        }

        return $out;
    }

    /** Tambahkan status tanda tangan ke data form (dipakai export). */
    public function attach(array $form): array
    {
        $form['signatures'] = $this->state($form['employee_id'], $form['project_id'], $form['year'], $form['month'], $form['approver']);

        return $form;
    }

    public function approverOf(int $employeeId, int $projectId): ?array
    {
        $project = DB::table('delivery_projects')->where('id', $projectId)->first(['id', 'project_manager_id', 'co_pm_id']);

        return $project ? $this->forms->approverFor($project, TimesheetFormService::settings()['approver_fallback_employee_id'], $employeeId) : null;
    }

    /** @throws TimesheetReviewException */
    public function sign(string $role, int $signerId, int $employeeId, int $projectId, int $year, int $month, ?string $seenVersion = null): void
    {
        $entries = $this->entries($employeeId, $projectId, $year, $month);
        // Yang ditandatangani harus sama dengan yang dilihat penandatangan di daftar.
        if ($seenVersion !== null && !hash_equals($this->hashOf($entries), $seenVersion)) {
            throw new TimesheetReviewException('The timesheet changed while you were reviewing it. Reload the page, check it again, then sign.', 'version', 409);
        }
        if ($entries->isEmpty()) {
            throw new TimesheetReviewException('There are no timesheet entries in this period to sign.');
        }

        if ($role === 'prepared') {
            if ($signerId !== $employeeId) {
                throw new TimesheetReviewException('Only the employee can sign Prepared By.', 'role', 403);
            }
        } else {
            $approver = $this->approverOf($employeeId, $projectId);
            if (!$approver || $approver['id'] !== $signerId || $signerId === $employeeId) {
                throw new TimesheetReviewException('Only the project approver can sign Approved By.', 'role', 403);
            }
            if (!$this->state($employeeId, $projectId, $year, $month, $approver)['prepared']['signed']) {
                throw new TimesheetReviewException('The employee has to sign Prepared By first.', 'role');
            }
            if ($entries->contains(fn ($e) => $e->status !== 'approved')) {
                throw new TimesheetReviewException('All entries of this period must be approved before signing Approved By.', 'role');
            }
        }

        $source = EmployeeHrProfile::signaturePathOf($signerId);
        if (!$source) {
            throw new TimesheetReviewException('Add your signature in My Signature first.', 'signature');
        }

        $target = sprintf('timesheet-signatures/%d/%s.png', $employeeId, Str::random(32));
        Storage::disk(self::DISK)->put($target, Storage::disk(EmployeeHrProfile::FILE_DISK)->get($source));

        $scope = ['employee_id' => $employeeId, 'delivery_projects_id' => $projectId, 'period_year' => $year, 'period_month' => $month, 'role' => $role];
        $rec = TimesheetSignature::firstOrNew($scope);
        $old = $rec->signature_path;
        $rec->fill(['signer_employee_id' => $signerId, 'signature_path' => $target, 'data_hash' => $this->dataHash($employeeId, $projectId, $year, $month), 'signed_at' => now()])->save();
        if ($old && $old !== $target) {
            Storage::disk(self::DISK)->delete($old);
        }
    }

    /** Cabut tanda tangan sendiri. Mencabut Prepared By ikut mencabut Approved By. @throws TimesheetReviewException */
    public function revoke(string $role, int $signerId, int $employeeId, int $projectId, int $year, int $month): void
    {
        $q = fn (array $roles) => TimesheetSignature::where(['employee_id' => $employeeId, 'delivery_projects_id' => $projectId, 'period_year' => $year, 'period_month' => $month])->whereIn('role', $roles)->get();
        $mine = $q([$role])->first();
        if (!$mine || (int) $mine->signer_employee_id !== $signerId) {
            throw new TimesheetReviewException('You can only remove your own signature.', 'role', 403);
        }
        foreach ($q($role === 'prepared' ? ['prepared', 'approved'] : ['approved']) as $rec) {
            Storage::disk(self::DISK)->delete($rec->signature_path);
            $rec->delete();
        }
    }

    private function entries(int $employeeId, int $projectId, int $year, int $month)
    {
        $range = ReportingPeriod::dateRange($year, $month);

        return DB::table('timesheets')->where('employee_id', $employeeId)->where('delivery_projects_id', $projectId)
            ->whereBetween('date', [$range['start']->toDateString(), $range['end']->toDateString()])
            ->whereNull('deleted_at')->orderBy('date')->orderBy('start_time')->orderBy('id')
            ->get(['date', 'start_time', 'end_time', 'presence', 'location', 'description', 'status']);
    }
}
