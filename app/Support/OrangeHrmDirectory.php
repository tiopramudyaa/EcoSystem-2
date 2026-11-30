<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class OrangeHrmDirectory
{
    public static function enabled(): bool
    {
        return SchemaCache::hasTable('orangehrm_sync_state')
            && DB::table('orangehrm_sync_state')->where('id', 1)->exists();
    }

    public static function includes(int $employeeId): bool
    {
        return DB::table('orangehrm_employees')->where('employee_id', $employeeId)->where('present', true)->exists();
    }

    public static function excludeLegacyRecords(?string $before = null): void
    {
        if (!SchemaCache::hasColumn('employee', 'directory_excluded')) {
            return;
        }

        DB::table('employee')->when($before, fn ($query) => $query->where(fn ($date) =>
            $date->whereNull('employee.created_at')->orWhere('employee.created_at', '<=', $before)))
            ->whereNotExists(fn ($import) => $import->selectRaw('1')->from('orangehrm_employees as h')
            ->whereColumn('h.employee_id', 'employee.employee_id')->where('h.present', true))
            ->whereNotExists(fn ($external) => $external->selectRaw('1')->from('employee_basic_data as b')
                ->whereColumn('b.employee_id', 'employee.employee_id')->where('b.employee_type', 'External'))
            ->update(['directory_excluded' => true]);
    }

    public static function isFormer(int $employeeId): bool
    {
        return SchemaCache::hasTable('orangehrm_employees')
            && DB::table('orangehrm_employees as h')->join('employee as e', 'e.employee_id', '=', 'h.employee_id')
                ->where('h.employee_id', $employeeId)->whereNotNull('h.termination_id')->where('e.is_active', false)->exists();
    }
}
