<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;

/**
 * Calendar > Timesheet Approval: antrean approval bertingkat timesheet project.
 * Sesuai aturan baku MenuRegistrar, hanya aktif untuk EC Administrator sampai diberikan lewat Menu Access.
 * Penyetuju (PM, Project Owner, atau orang yang ditunjuk) perlu izin ini untuk membuka antreannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        MenuRegistrar::register('calendar', [
            'calendar.timesheet-approval' => 'Timesheet Approval',
        ], 30, 'page');
    }

    public function down(): void
    {
        MenuRegistrar::remove(['calendar.timesheet-approval']);
    }
};
