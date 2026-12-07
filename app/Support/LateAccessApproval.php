<?php

namespace App\Support;

use App\Models\Employee;

/**
 * Tempat seorang Head memutuskan Late Access (Closed Period dan Back Date).
 *
 * Head Project memutuskan di Calendar > Timesheets (tab Project). RPMO dan Head Support tetap di
 * RPMO > Period Management. Penentunya izin Menu Access, bukan nama orang atau role tertentu.
 */
class LateAccessApproval
{
    public const TIMESHEET_LINK = '/calendar/timesheets?late_access=1';
    public const PERIOD_LINK    = '/rpmo/periods';

    /**
     * Harus bisa membuka halaman persetujuan timesheet Project. Kalau tidak, orang itu tetap di
     * Period Management supaya tidak kehilangan akses persetujuan.
     */
    public static function projectHeadUsesTimesheets(?Employee $employee): bool
    {
        return $employee !== null
            && $employee->canAccessMenu('rpmo.periods.manage-project')
            && $employee->canAccessMenu('calendar.timesheets')
            && in_array('project', TimesheetApproval::approvableTypes($employee), true);
    }

    /** Tautan notifikasi untuk Head yang harus memutuskan permintaan domain ini. */
    public static function headLink(?Employee $employee, string $domain): string
    {
        return $domain === 'project' && self::projectHeadUsesTimesheets($employee)
            ? self::TIMESHEET_LINK
            : self::PERIOD_LINK;
    }
}
