<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Menu Reporting > Timesheet Recap beserta izin tab Master Rate. Sesuai aturan baku
 * MenuRegistrar, semuanya hanya aktif untuk EC Administrator; role lain diberi
 * akses lewat Control Center > Menu Access.
 */
return new class extends Migration
{
    private const PAGE = 'reporting.timesheet-recap';

    public function up(): void
    {
        MenuRegistrar::register('reporting', [self::PAGE => 'Timesheet Recap'], 20, 'page');
        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.rates' => 'Timesheet Recap - Master Rate',
        ], 1, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::PAGE . '.rates', self::PAGE]);
    }
};
