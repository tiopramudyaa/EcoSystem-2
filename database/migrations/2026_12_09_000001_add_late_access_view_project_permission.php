<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin "lihat saja" Late Access domain Project di bawah Calendar > Timesheets.
 *
 * Pemegangnya melihat semua permintaan Closed Period dan Back Date domain Project (semua
 * tahap dan riwayat) di Calendar > Timesheets, tab Project, tanpa tombol Approve/Reject dan
 * tanpa notifikasi, serta bisa mengingatkan Head Project. Untuk staf seperti Delivery Project
 * Administrator yang perlu memantau tanpa ikut memutuskan. Tidak butuh menu RPMO.
 *
 * Grant awal hanya EC Administrator; role lain diberikan lewat Control Center > Menu Access.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'timesheet.late-access.view-project' => 'View Late Access Requests (Project)',
    ];

    public function up(): void
    {
        // order_seq 1-10 dipakai Create, Approve dan Log per tipe, Delete Any Status
        MenuRegistrar::register('calendar.timesheets', self::PERMISSIONS, 11);
    }

    public function down(): void
    {
        MenuRegistrar::remove(array_keys(self::PERMISSIONS));
    }
};
