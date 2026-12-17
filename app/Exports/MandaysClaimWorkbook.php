<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Claim Mandays export file: the "Claims" sheet (one row per claim, fields as picked) and the
 * "Timesheets" sheet (every timesheet behind those claims), for review and recap.
 */
class MandaysClaimWorkbook implements WithMultipleSheets
{
    public function __construct(private object $claims, private MandaysClaimTimesheetSheet $timesheets) {}

    public function sheets(): array
    {
        return [$this->claims, $this->timesheets];
    }
}
