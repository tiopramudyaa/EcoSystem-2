<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Izin mengekspor timesheet (Excel dan PDF) di halaman Timesheets.
 *
 * Sebelumnya tombol Export Timesheet muncul otomatis untuk siapa pun yang boleh menyetujui timesheet.
 * Sekarang diatur di Control Center > Menu Access, di bawah menu Timesheets. Tombol Print / PDF
 * memakai izin yang sama dan bisa dipakai karyawan biasa untuk mencetak timesheet miliknya.
 *
 * Grant awal meniru perilaku lama supaya tidak ada yang kehilangan akses mendadak (keputusan
 * pemilik sistem, bukan aturan baku "hanya Admin"): setiap role pemegang salah satu
 * timesheet.approve.* ikut diberi izin ini, ditambah EC Administrator. Role lain mendapatkannya
 * lewat Menu Access.
 */
return new class extends Migration
{
    private const SLUG = 'timesheet.export';

    public function up(): void
    {
        // order_seq 1-10 sudah dipakai menu Timesheets lain
        if (!MenuRegistrar::register('calendar.timesheets', [self::SLUG => 'Export Timesheet'], 11)) {
            return;
        }

        $roleNames = DB::table('role_menu')
            ->join('menu', 'menu.id', '=', 'role_menu.menu_id')
            ->join('employee_role', 'employee_role.id', '=', 'role_menu.role_id')
            ->where('menu.slug', 'like', 'timesheet.approve.%')
            ->where('role_menu.can_view', true)
            ->distinct()
            ->pluck('employee_role.name')
            ->all();

        MenuRegistrar::grantToAdminAndRoles([self::SLUG], $roleNames);
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::SLUG]);
    }
};
