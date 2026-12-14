<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who rejected a timesheet, and when. Until now only the reason was kept, so the approval list could name who
 * approved an entry but not who rejected it. Cleared again when the owner corrects the entry.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('timesheets')) {
            return;
        }
        Schema::table('timesheets', function (Blueprint $table) {
            if (!Schema::hasColumn('timesheets', 'rejected_by')) {
                $table->unsignedBigInteger('rejected_by')->nullable()->after('rejection_reason');
            }
            if (!Schema::hasColumn('timesheets', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('timesheets')) {
            return;
        }
        Schema::table('timesheets', function (Blueprint $table) {
            foreach (['rejected_at', 'rejected_by'] as $column) {
                if (Schema::hasColumn('timesheets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
