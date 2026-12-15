<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Anggota tim project: penugasan Main, Additional, atau SubCon (di samping Role). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('delivery_project_employee', 'assignment_type')) {
            Schema::table('delivery_project_employee', function (Blueprint $table) {
                $table->string('assignment_type', 10)->nullable()->after('role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('delivery_project_employee', 'assignment_type')) {
            Schema::table('delivery_project_employee', fn (Blueprint $table) => $table->dropColumn('assignment_type'));
        }
    }
};
