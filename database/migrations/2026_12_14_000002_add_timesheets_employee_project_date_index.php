<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks gabungan untuk query "satu karyawan, satu project, satu periode"
 * (Timesheet Review dan pengecekan tumpang tindih jam). Sebelumnya hanya ada
 * indeks tunggal employee_id, date, dan status.
 */
return new class extends Migration
{
    private const NAME = 'timesheets_emp_proj_date_index';

    public function up(): void
    {
        if (!Schema::hasIndex('timesheets', self::NAME)) {
            Schema::table('timesheets', function (Blueprint $table) {
                $table->index(['employee_id', 'delivery_projects_id', 'date'], self::NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('timesheets', self::NAME)) {
            Schema::table('timesheets', function (Blueprint $table) {
                $table->dropIndex(self::NAME);
            });
        }
    }
};
