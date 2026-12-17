<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Models\PeriodLateExceptionRequest;
use App\Models\Timesheet;
use App\Models\TimesheetBackdateRequest;
use App\Support\LateAccessSettings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Mengingatkan pemohon Late Access yang sudah disetujui tetapi timesheet-nya belum diisi.
 * Waktunya dari pengaturan Late Access, dihitung dari persetujuan RPMO. Hanya untuk pemohon:
 * Head punya pengingatnya sendiri. Beberapa permintaan yang jatuh tempo bersamaan digabung.
 */
class SendLateAccessReminders extends Command
{
    public const TYPE = 'late_access_fill_reminder';

    /** Pengingat yang terlambat lebih dari ini (scheduler mati, pengaturan baru diubah) tidak dikirim. */
    private const LATE_MINUTES = 60;

    protected $signature = 'notifications:late-access-reminders';

    protected $description = 'Remind requesters to fill in their timesheet while their late access is active.';

    public function handle(): int
    {
        $due = [];

        foreach ([
            PeriodLateExceptionRequest::with('period'),
            TimesheetBackdateRequest::with(['dates', 'project']),
        ] as $query) {
            $rows = $query->where('status', 'approved')->where('expires_at', '>', now())->whereNotNull('rpmo_approved_at')->get();
            foreach ($rows as $row) {
                if ($this->isDue($row) && !$this->isFilled($row) && $this->claim($row)) {
                    $due[$row->employee_id][] = $row;
                }
            }
        }

        foreach ($due as $employeeId => $rows) {
            $items = array_map(fn (Model $r) => $this->describe($r) . ' until ' . $r->expires_at->format('d M Y, H:i'), $rows);
            Notification::create([
                'employee_id' => $employeeId,
                'type'        => self::TYPE,
                'from_name'   => 'Timesheet',
                'preview'     => 'Please fill in and submit your timesheet. Your late access is active for ' . implode('; ', $items) . '.',
                'link'        => '/calendar/timesheets',
                'is_read'     => false,
            ]);
        }

        $this->info('Reminders sent: ' . count($due));

        return self::SUCCESS;
    }

    private function isDue(Model $row): bool
    {
        foreach (LateAccessSettings::reminderTimes($row->rpmo_approved_at, $row->expires_at) as $at) {
            if ($at->lte(now()) && $at->gt(now()->subMinutes(self::LATE_MINUTES))
                && (!$row->fill_reminded_at || $at->gt($row->fill_reminded_at))) {
                return true;
            }
        }

        return false;
    }

    /** Draft dan timesheet yang ditolak belum dihitung terisi, karena tidak bisa diajukan lagi setelah akses berakhir. */
    private function isFilled(Model $row): bool
    {
        $mine = fn () => Timesheet::where('employee_id', $row->employee_id);
        $open = ['draft', 'rejected'];

        if ($row instanceof TimesheetBackdateRequest) {
            $filled = $mine()->where('delivery_projects_id', $row->delivery_projects_id)
                ->whereNotIn('status', $open)
                ->whereIn(DB::raw('DATE(date)'), $row->dates->map(fn ($d) => $d->date->toDateString())->all())
                ->pluck('date')->map(fn ($d) => $d->toDateString())->unique()->count();

            return $filled >= $row->dates->count();
        }

        if (!$row->period) {
            return true;
        }
        // Closed Period tidak menyebut tanggal: selesai bila tidak ada draft tersisa dan sudah ada yang diajukan sejak disetujui.
        $inPeriod = fn () => $mine()->whereDate('date', '>=', $row->period->start_date)->whereDate('date', '<=', $row->period->end_date);

        return !$inPeriod()->whereIn('status', $open)->exists()
            && $inPeriod()->where(fn ($q) => $q
                ->where('created_at', '>=', $row->rpmo_approved_at)
                ->orWhere(fn ($s) => $s->where('status', 'submitted')->where('updated_at', '>=', $row->rpmo_approved_at)))
                ->exists();
    }

    /** Ditandai lebih dulu secara atomik: dua proses bersamaan tidak mengirim pengingat yang sama. */
    private function claim(Model $row): bool
    {
        return DB::table($row->getTable())->where('id', $row->id)
            ->where(fn ($q) => $row->fill_reminded_at
                ? $q->where('fill_reminded_at', $row->getRawOriginal('fill_reminded_at'))
                : $q->whereNull('fill_reminded_at'))
            ->update(['fill_reminded_at' => now()]) === 1;
    }

    private function describe(Model $row): string
    {
        return $row instanceof TimesheetBackdateRequest
            ? ($row->project?->name ?? "Project #{$row->delivery_projects_id}") . ' (' . $row->dates->map(fn ($d) => $d->date->format('j M Y'))->implode(', ') . ')'
            : 'Closed Period ' . ($row->period?->getLabel() ?? "#{$row->period_id}");
    }
}
