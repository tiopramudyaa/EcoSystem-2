<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin Timesheet Recap untuk preview, print, export, dan Settings. Sesuai aturan baku
 * MenuRegistrar, hanya aktif untuk EC Administrator sampai diberikan lewat Menu Access.
 */
return new class extends Migration
{
    private const PAGE = 'reporting.timesheet-recap';

    public function up(): void
    {
        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.export'   => 'Timesheet Recap - Preview, Print and Export',
            self::PAGE . '.settings' => 'Timesheet Recap - Settings',
        ], 3, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::PAGE . '.export', self::PAGE . '.settings']);
    }
};
