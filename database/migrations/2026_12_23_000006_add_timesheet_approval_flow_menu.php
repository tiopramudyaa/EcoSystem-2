<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Management > Flow > Timesheet Approval: pengaturan alur approval bertingkat timesheet project.
 * Sesuai aturan baku MenuRegistrar, hanya aktif untuk EC Administrator sampai diberikan lewat Menu Access.
 */
return new class extends Migration
{
    public function up(): void
    {
        MenuRegistrar::register('management.flow', [
            'management.flow.timesheet-approval' => 'Timesheet Approval',
        ], 2, 'page');
    }

    public function down(): void
    {
        MenuRegistrar::remove(['management.flow.timesheet-approval']);
    }
};
