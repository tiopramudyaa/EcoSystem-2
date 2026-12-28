<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grade karyawan saat Type dipilih. Type hanya diwariskan ke periode berikutnya bila
 * grade karyawan masih sama; bila grade berubah, Type kosong lagi supaya dipilih ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('timesheet_recap_types', 'grade_id')) {
            Schema::table('timesheet_recap_types', function (Blueprint $table) {
                $table->unsignedBigInteger('grade_id')->nullable()->after('rate_type_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('timesheet_recap_types', 'grade_id')) {
            Schema::table('timesheet_recap_types', function (Blueprint $table) {
                $table->dropColumn('grade_id');
            });
        }
    }
};
