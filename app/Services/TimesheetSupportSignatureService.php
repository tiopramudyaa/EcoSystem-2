<?php

namespace App\Services;

use App\Models\EmployeeHrProfile;
use App\Models\ReportingPeriod;
use App\Support\TimesheetReviewException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tanda tangan form Timesheet Support. Konsepnya sama dengan form Project
 * (TimesheetSignatureService): gambar diambil dari master data karyawan (Employee Signatures),
 * disalin saat Generate signature, dan hanya berlaku selama isi timesheet sama (data_hash).
 *
 *   Prepared By : karyawan pemilik timesheet; hanya entri rejected yang menahan.
 *   Approved By : approver dari Settings (bukan karyawan itu sendiri), setelah Prepared By
 *                 berlaku dan semua entri periode itu berstatus approved.
 *
 * Disimpan di tabel sendiri (timesheet_support_signatures) karena form Support tidak punya project.
 */
class TimesheetSupportSignatureService
{
    public const DISK = 'local';

    private const REASONS = [
        'not_signed' => 'not signed yet',
        'no_profile' => 'no signature on the employee profile',
        'data_changed' => 'the timesheet changed after signing',
        'approver_changed' => 'the approver changed after signing',
        'prepared_missing' => 'Prepared By must be signed first',
        'not_approved' => 'some entries are no longer approved',
    ];

    public function __construct(private TimesheetSupportFormService $forms)
    {
    }

    private function entries(int $employeeId, int $year, int $month)
    {
        $r = ReportingPeriod::dateRange($year, $month);

        return TimesheetSupportFormService::entries($employeeId, $r['start']->toDateString(), $r['end']->toDateString());
    }

    private function hashOf($entries): string
    {
        return hash('sha256', json_encode($entries->map(fn ($e) => [
            substr((string) $e->date, 0, 10), (string) $e->start_time, (string) $e->end_time, (string) $e->presence, (int) $e->ticket_id, trim((string) $e->description), (string) (float) $e->md_consumed,
        ])->all()));
    }

    private function records(int $employeeId, int $year, int $month)
    {
        return DB::table('timesheet_support_signatures')->where(['employee_id' => $employeeId, 'period_year' => $year, 'period_month' => $month])->get()->keyBy('role');
    }

    /**
     * Status tanda tangan kedua peran. `file` = path absolut salinan gambar, hanya bila berlaku.
     *
     * @return array<string, array{signed:bool, reason:?string, reason_text:?string, signed_at:?string, file:?string}>
     */
    public function state(int $employeeId, int $year, int $month, ?array $approver): array
    {
        $records = $this->records($employeeId, $year, $month);
        $entries = $records->isEmpty() ? null : $this->entries($employeeId, $year, $month);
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
                'signed_at' => $reason === null ? \Carbon\Carbon::parse($rec->signed_at)->format('d M Y H:i') : null,
                'file' => $reason === null ? Storage::disk(self::DISK)->path($rec->signature_path) : null,
            ];
        }

        return $out;
    }

    /** Tambahkan status tanda tangan ke data form (dipakai export dan pratinjau). */
    public function attach(array $form): array
    {
        $form['signatures'] = $this->state($form['employee_id'], $form['year'], $form['month'], $form['approver']);

        return $form;
    }

    /**
     * Pasang tanda tangan dari master data untuk kedua peran atas nama reviewer.
     * Gambar selalu diambil berdasarkan id karyawan, bukan nama. Yang masih berlaku tidak diganti.
     *
     * @return array{done: string[], skipped: array<string,string>}
     * @throws TimesheetReviewException
     */
    public function generate(int $actorId, int $employeeId, int $year, int $month): array
    {
        $entries = $this->entries($employeeId, $year, $month);
        if ($entries->isEmpty()) {
            throw new TimesheetReviewException('There are no support timesheet entries in this period to sign.');
        }
        $approver = $this->forms->approverFor($employeeId);
        $done = [];
        $skipped = [];
        foreach (['prepared' => $employeeId, 'approved' => $approver['id'] ?? null] as $role => $signerId) {
            $state = $this->state($employeeId, $year, $month, $approver);
            if ($state[$role]['signed']) {
                continue;
            }
            $reason = match (true) {
                !$signerId => 'No approver found. Set Approved By in Settings (the employee cannot approve their own timesheet).',
                $role === 'prepared' && $entries->contains(fn ($e) => $e->status === 'rejected') => 'Some entries are rejected.',
                $role === 'approved' && !$state['prepared']['signed'] => 'Prepared By has to be filled first.',
                $role === 'approved' && $entries->contains(fn ($e) => $e->status !== 'approved') => 'Not all entries are approved yet.',
                default => null,
            };
            $source = $reason ? null : EmployeeHrProfile::signaturePathOf((int) $signerId);
            if (!$reason && !$source) {
                $reason = 'No signature in the employee master data.';
            }
            if ($reason) {
                $skipped[$role] = $reason;
                continue;
            }
            $this->store($role, $source, (int) $signerId, $employeeId, $year, $month, $actorId, $this->hashOf($entries));
            $done[] = $role;
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /** Kosongkan tanda tangan periode ini. */
    public function remove(int $employeeId, int $year, int $month): int
    {
        $records = $this->records($employeeId, $year, $month);
        foreach ($records as $rec) {
            Storage::disk(self::DISK)->delete($rec->signature_path);
        }
        DB::table('timesheet_support_signatures')->whereIn('id', $records->pluck('id'))->delete();

        return $records->count();
    }

    /** Berkas disalin dulu, lalu satu upsert singkat (tidak ada I/O berkas di dalam kunci database). */
    private function store(string $role, string $source, int $signerId, int $employeeId, int $year, int $month, ?int $generatedBy, string $hash): void
    {
        $target = sprintf('timesheet-signatures/support/%d/%s.png', $employeeId, Str::random(32));
        Storage::disk(self::DISK)->put($target, Storage::disk(EmployeeHrProfile::FILE_DISK)->get($source));

        $scope = ['employee_id' => $employeeId, 'period_year' => $year, 'period_month' => $month, 'role' => $role];
        $old = DB::table('timesheet_support_signatures')->where($scope)->value('signature_path');
        DB::table('timesheet_support_signatures')->updateOrInsert($scope, [
            'signer_employee_id' => $signerId, 'generated_by_employee_id' => $generatedBy, 'signature_path' => $target,
            'data_hash' => $hash, 'signed_at' => now(), 'updated_at' => now(), 'created_at' => now(),
        ]);
        if ($old && $old !== $target) {
            Storage::disk(self::DISK)->delete($old);
        }
    }
}
