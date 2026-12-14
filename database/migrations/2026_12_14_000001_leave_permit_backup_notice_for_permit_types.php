<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leave & Permit: the family permits (CAS, CIM, CKM, CKA, CMA) and sick leave (CSK) follow the same backup and
 * advance-notice (D-minimum / D-standard) rules as annual, marriage and unpaid leave. The day limits themselves stay in
 * Leave & Permit Settings, and HR can still untick either rule per type in Master Leave Type.
 */
return new class extends Migration
{
    private const CODES = ['CAS', 'CIM', 'CKM', 'CKA', 'CMA', 'CSK'];

    public function up(): void
    {
        DB::table('leave_permit_types')->whereIn('code', self::CODES)->update(['requires_backup' => 1, 'requires_notice' => 1]);
    }

    public function down(): void
    {
        DB::table('leave_permit_types')->whereIn('code', self::CODES)->update(['requires_backup' => 0, 'requires_notice' => 0]);
    }
};
