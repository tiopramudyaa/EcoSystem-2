<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;
use App\Traits\Auditable;

class Timesheet extends Model
{
    use HasFactory, SoftDeletes, Auditable;

    protected static ?string $auditModule = 'Calendar';

    protected $fillable = [
        'employee_id',
        'delivery_projects_id', // Changed from project_id to match database column
        'is_non_project',
        'activity_id', // Link to assigned activity
        'ticket_id',
        'date',
        'activity_date',
        'start_time',
        'end_time',
        'duration_minutes',
        'description',
        'notes',
        'activity_type',
        'status',
        'rejection_reason',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'is_billable',
        'presence',
        'location',
        'gps_latitude',
        'gps_longitude',
        'gps_accuracy',
        'gps_captured_at',
        'gps_address',
        'gps_original',
        'is_without_activity',
        'md_consumed',
        'period_year',
        'period_month',
        'backdate_request_id',
    ];

    protected $casts = [
        'employee_id'  => 'integer',
        'date'         => 'date',
        'activity_date' => 'date',
        'approved_at'  => 'datetime',
        'rejected_at'  => 'datetime',
        'is_billable'  => 'boolean',
        'is_without_activity' => 'boolean',
        'is_non_project' => 'boolean',
        'gps_latitude'    => 'float',
        'gps_longitude'   => 'float',
        'gps_accuracy'    => 'float',
        'gps_captured_at' => 'datetime',
        'gps_original'    => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($timesheet) {
            if ($timesheet->start_time && $timesheet->end_time) {
                $timesheet->duration_minutes = static::minutesBetween($timesheet->start_time, $timesheet->end_time);
            }
        });
    }

    /**
     * Minutes from start to end (HH:mm or HH:mm:ss). An end before the start is overnight work.
     * Also used by writers that skip the model events, such as the spreadsheet import.
     */
    public static function minutesBetween(string $startTime, string $endTime): int
    {
        $start = Carbon::parse($startTime);
        $end = Carbon::parse($endTime);

        if ($end->lt($start)) {
            $end->addDay();
        }

        return (int) $start->diffInMinutes($end);
    }

    // UPDATE: Gunakan employee_id sebagai foreign key
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by', 'employee_id');
    }

    public function rejector()
    {
        return $this->belongsTo(Employee::class, 'rejected_by', 'employee_id');
    }

    /**
     * Whether the table can say who rejected an entry (the migration may not have run yet). Saving or
     * clearing it is skipped otherwise, so rejecting still works.
     */
    public static function tracksRejecter(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('timesheets', 'rejected_by');
    }

    public function delivery_project()
    {
        return $this->belongsTo(DeliveryProject::class, 'delivery_projects_id');
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class, 'ticket_id', 'ticket_id');
    }

    /**
     * Get the activity associated with this timesheet
     */
    public function activity()
    {
        return $this->belongsTo(DeliveryProjectActivity::class, 'activity_id');
    }

    // Scopes...
    public function scopeForEmployee($query, $employeeId)
    {
        return $query->where('employee_id', $employeeId);
    }

    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('date', [$startDate, $endDate]);
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeForProject($query, $projectId)
    {
        return $query->where('delivery_projects_id', $projectId);
    }

    public function scopeBillable($query)
    {
        return $query->where('is_billable', true);
    }

    public function scopeForActivity($query, $activityId)
    {
        return $query->where('activity_id', $activityId);
    }

    public function getFormattedDurationAttribute()
    {
        $hours = floor($this->duration_minutes / 60);
        $minutes = $this->duration_minutes % 60;
        return sprintf('%d:%02d', $hours, $minutes);
    }

    public function getDurationHoursAttribute()
    {
        return round($this->duration_minutes / 60, 2);
    }
}