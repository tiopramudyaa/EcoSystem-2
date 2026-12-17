<?php

namespace App\Support;

use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Tempat seorang Head memutuskan Late Access (Closed Period dan Back Date).
 *
 * Head Project memutuskan di Calendar > Timesheets (tab Project). RPMO dan Head Support tetap di
 * RPMO > Period Management. Penentunya izin Menu Access, bukan nama orang atau role tertentu.
 */
class LateAccessApproval
{
    public const TIMESHEET_LINK = '/calendar/timesheets?late_access=1';
    public const PERIOD_LINK    = '/rpmo/periods?late_access=1';

    /**
     * Melihat semua Late Access domain Project tanpa bisa memutuskan dan tanpa notifikasi, di
     * Calendar > Timesheets (tab Project). Bisa mengingatkan Head Project.
     */
    public const VIEW_PROJECT = 'timesheet.late-access.view-project';

    /** Jeda minimal antar pengingat ke Head untuk satu permintaan. */
    public const REMIND_HOURS = 24;

    public static function reminderKey(string $type, int $id): string
    {
        return "late-access-remind:{$type}:{$id}";
    }

    /**
     * Data pengingat untuk antrean: pemantau (izin lihat saja) boleh mengingatkan Head Project
     * selama permintaan Project masih menunggu Head.
     *
     * @return array{can_remind: bool, reminded_at: ?string}
     */
    public static function reminder(string $type, int $id, string $status, string $domain, bool $viewProject): array
    {
        $eligible = $viewProject && $status === 'pending_head' && $domain === 'project';
        $at       = $eligible ? Cache::get(self::reminderKey($type, $id)) : null;

        return [
            'can_remind'  => $eligible && $at === null,
            'reminded_at' => $at ? Carbon::parse($at)->format('d M Y, H:i') : null,
        ];
    }

    /**
     * Boleh tidaknya aktor memutuskan baris ini sekarang: tahap Head butuh izin domainnya,
     * tahap RPMO butuh Manage Global.
     *
     * @param  string[]  $managedDomains
     */
    public static function canDecide(string $status, string $domain, array $managedDomains, bool $isGlobal): bool
    {
        return ($status === 'pending_head' && in_array($domain, $managedDomains, true))
            || ($status === 'pending_rpmo' && $isGlobal);
    }

    /** Menolak selalu butuh alasan. Catatan saat menyetujui mengikuti pengaturan. */
    public static function notesRule(Request $request): string
    {
        $required = $request->input('decision') !== 'approve' || LateAccessSettings::get()['notes'] === 'required';

        return ($required ? 'required' : 'nullable') . '|string|max:1000';
    }

    /** Pengaturan Late Access diubah oleh pengelola periode global (RPMO). */
    public static function canManageSettings(?Employee $employee): bool
    {
        return $employee !== null && $employee->canAccessMenu('rpmo.periods.manage-global');
    }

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

    /**
     * Pemantau (lihat saja) melihat Late Access Project di halaman timesheet miliknya sendiri,
     * Calendar > Timesheets tab Project. Head yang sudah memutuskan di sana tidak perlu tampilan ini.
     */
    public static function viewerUsesTimesheets(?Employee $employee): bool
    {
        return $employee !== null
            && !self::projectHeadUsesTimesheets($employee)
            && $employee->canAccessMenu(self::VIEW_PROJECT)
            && $employee->canAccessMenu('calendar.timesheets');
    }

    /** Tautan notifikasi untuk Head yang harus memutuskan permintaan domain ini. */
    public static function headLink(?Employee $employee, string $domain): string
    {
        return $domain === 'project' && self::projectHeadUsesTimesheets($employee)
            ? self::TIMESHEET_LINK
            : self::PERIOD_LINK;
    }
}
