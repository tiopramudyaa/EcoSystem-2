<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The employee may state that no backup is needed (agreed with their supervisor). Shown to the approvers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_permit_applications', function (Blueprint $table) {
            $table->boolean('no_backup')->default(false)->after('backup_employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('leave_permit_applications', fn (Blueprint $t) => $t->dropColumn('no_backup'));
    }
};
