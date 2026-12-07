<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Klaim MD atas beberapa timesheet Support satu tiket.
 * Satu klaim = satu karyawan, satu tiket. Aturan ada di App\Services\MandaysClaimService.
 */
class MandaysClaim extends Model
{
    use SoftDeletes, Auditable;

    protected static ?string $auditModule = 'Calendar';

    /** 8 jam kerja = 1 hari. */
    public const MINUTES_PER_DAY = 480;

    protected $fillable = [
        'employee_id',
        'ticket_id',
        'submit_date',
        'md_consumed',
        'notes',
        'status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'period_year',
        'period_month',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'ticket_id'   => 'integer',
        'submit_date' => 'date',
        'md_consumed' => 'float',
        'approved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by', 'employee_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class, 'ticket_id', 'ticket_id');
    }

    public function timesheets()
    {
        return $this->belongsToMany(Timesheet::class, 'mandays_claim_timesheets', 'mandays_claim_id', 'timesheet_id');
    }

    /** Hanya klaim yang mengurangi kuota: menunggu dan disetujui. Ditolak mengembalikan MD. */
    public function scopeCountsAgainstQuota($query)
    {
        return $query->whereIn('status', ['submitted', 'approved']);
    }

    /** Hari dari durasi sebuah timesheet (8 jam = 1 hari), dua desimal. */
    public static function daysFor(int $durationMinutes): float
    {
        return round($durationMinutes / self::MINUTES_PER_DAY, 2);
    }
}
