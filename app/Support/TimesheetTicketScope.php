<?php

namespace App\Support;

use App\Enums\RoleId;
use App\Models\ConsultantMandaysDetail;
use App\Models\Employee;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tiket mana yang "milik" seorang karyawan untuk Timesheet Support. Dipakai oleh pemilih tiket
 * (TicketController::myTicketsForTimesheet) dan oleh server saat menyimpan entri, supaya yang
 * bisa disimpan tidak pernah lebih luas daripada yang bisa dipilih.
 */
class TimesheetTicketScope
{
    /**
     * Karyawan external (selain EC Administrator) hanya melihat tiket yang ia pimpin atau ikuti.
     * Dibaca dari data karyawan, supaya pemilih tiket dan penyimpanan di server memakai aturan yang sama.
     */
    public static function isExternalOnly(int $employeeId): bool
    {
        $employee = Employee::with('basicData')->find($employeeId);
        if (!$employee) {
            return false;
        }

        return strtolower((string) ($employee->basicData?->employee_type ?? 'internal')) === 'external'
            && !$employee->hasRole(RoleId::EC_ADMINISTRATOR->value);
    }

    /**
     * Tiket yang tidak disembunyikan dan terhubung ke karyawan: Lead, Member, Co PM delivery
     * support-nya, atau DS Manager-nya (dengan izin ticket.my-tickets.ds-manager).
     * Karyawan external hanya Lead dan Member.
     */
    public static function connected(int $employeeId, bool $externalOnly = false): Builder
    {
        $managed = collect();
        $coPm    = collect();

        if (!$externalOnly) {
            $coPm = self::coPmTicketIds($employeeId);

            if (Employee::find($employeeId)?->hasMenuPermission('ticket.my-tickets.ds-manager')) {
                $managed = DB::table('delivery_support_activities')
                    ->whereIn('delivery_support_id', DB::table('delivery_support_managers')
                        ->where('employee_id', $employeeId)->select('delivery_support_id'))
                    ->whereNotNull('ticket_id')
                    ->pluck('ticket_id');
            }
        }

        $extra = $managed->merge($coPm)->unique()->values();

        return Ticket::whereNull('is_hidden')->where(function ($query) use ($employeeId, $extra) {
            $query->where('ticket.ticket_lead_id', $employeeId)
                ->orWhereHas('members', fn ($inner) => $inner->where('ticket_member.employee_id', $employeeId));
            if ($extra->isNotEmpty()) {
                $query->orWhereIn('ticket.ticket_id', $extra);
            }
        });
    }

    /**
     * Boleh mencatat waktu Support pada tiket ini: tiketnya terhubung ke karyawan, atau karyawan
     * punya mandays yang sudah disetujui di tiket itu. Tiket tersembunyi dan terhapus ditolak.
     */
    public static function mayLog(int $employeeId, int $ticketId): bool
    {
        if (!Ticket::whereNull('is_hidden')->whereKey($ticketId)->exists()) {
            return false;
        }

        return !empty(ConsultantMandaysDetail::approvedQuotas([$ticketId], $employeeId))
            || self::connected($employeeId, self::isExternalOnly($employeeId))->whereKey($ticketId)->exists();
    }

    /** Ticket id yang terhubung ke delivery support dimana karyawan menjadi Co PM. */
    public static function coPmTicketIds(int $employeeId): \Illuminate\Support\Collection
    {
        return DB::table('delivery_support_activities')
            ->whereIn('delivery_support_id', DB::table('delivery_support')->where('co_pm_id', $employeeId)->select('id'))
            ->whereNotNull('ticket_id')
            ->pluck('ticket_id')
            ->unique()
            ->values();
    }
}
