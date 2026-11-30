<?php

use App\Services\EmployeeReport;
use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            if (! MenuRegistrar::register('general', [EmployeeReport::MENU => 'Laporan Karyawan'], 81, 'page')
                || ! MenuRegistrar::register(EmployeeReport::MENU, [EmployeeReport::EXPORT => 'Export XLSX'], 1)) {
                throw new RuntimeException('The HR & General menu must exist before registering Laporan Karyawan.');
            }

            DB::table('menu')->where('slug', EmployeeReport::MENU)->update([
                'route_name' => 'general.employee-report.index',
                'icon' => 'fa-file-excel',
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(fn () => MenuRegistrar::remove([EmployeeReport::EXPORT, EmployeeReport::MENU]));
    }
};
