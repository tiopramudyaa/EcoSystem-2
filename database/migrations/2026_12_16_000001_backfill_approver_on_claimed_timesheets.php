<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Support timesheets approved through a Mandays claim did not record who approved them, so Action By
 * and Approved By stayed empty. Copy the approver and the time from the approved claim.
 *
 * Only empty values are filled, so running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mandays_claims') || !Schema::hasTable('mandays_claim_timesheets')) {
            return;
        }

        DB::table('mandays_claims')
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->whereNotNull('approved_by')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('mandays_claim_timesheets as mct')
                ->join('timesheets as t', 't.id', '=', 'mct.timesheet_id')
                ->whereColumn('mct.mandays_claim_id', 'mandays_claims.id')
                ->where('t.status', 'approved')
                ->whereNull('t.approved_by'))
            ->select('id', 'approved_by', 'approved_at')
            ->chunkById(200, function ($claims) {
                foreach ($claims as $claim) {
                    DB::table('timesheets')
                        ->whereIn('id', DB::table('mandays_claim_timesheets')->where('mandays_claim_id', $claim->id)->pluck('timesheet_id'))
                        ->where('status', 'approved')
                        ->whereNull('approved_by')
                        ->update(['approved_by' => $claim->approved_by, 'approved_at' => $claim->approved_at]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the values are the true approver of each entry.
    }
};
