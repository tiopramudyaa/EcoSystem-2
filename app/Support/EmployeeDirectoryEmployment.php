<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class EmployeeDirectoryEmployment
{
    public static function apply(Builder $query, string $employment, bool $selectExitDate = false, bool $includeReason = false): bool
    {
        $connection = $query->getConnection();
        $departures = null;
        if (SchemaCache::hasTable('offboardings')) {
            $departures = $connection->table('offboardings as o')
                ->where('o.employee_type', 'Internal')
                ->where('o.status', 'completed')
                ->whereNotExists(fn (Builder $later) => $later->selectRaw('1')->from('offboardings as latest')
                    ->whereColumn('latest.employee_id', 'o.employee_id')->where('latest.employee_type', 'Internal')
                    ->where('latest.status', '!=', 'cancelled')->whereColumn('latest.id', '>', 'o.id'))
                ->select('o.id', 'o.employee_id', 'o.effective_date');
            if ($includeReason) {
                $departures->addSelect('o.reason_code', 'o.offboarding_type');
            }
        }

        if (OrangeHrmDirectory::enabled()) {
            $query->whereNotExists(fn (Builder $external) => $external->selectRaw('1')->from('employee_basic_data as external')
                ->whereColumn('external.employee_id', 'e.employee_id')->where('external.employee_type', 'External'));
            if (SchemaCache::hasColumn('employee', 'directory_excluded')) {
                $query->where('e.directory_excluded', false);
            }

            $imported = $connection->table('orangehrm_employees as h')->where('h.present', true)->whereNotNull('h.termination_id')
                ->selectRaw('h.termination_id as id, h.employee_id, h.effective_date');
            if ($includeReason) {
                $imported->addSelect('h.reason_code')->selectRaw('NULL as offboarding_type');
            }
            if ($departures !== null) {
                $localOverrides = (clone $departures)->select(DB::raw('1'))->whereColumn('o.employee_id', 'h.employee_id');
                $imported->whereNotExists($localOverrides);
                $departures->unionAll($imported);
            } else {
                $departures = $imported;
            }
        }

        if ($departures === null) {
            if ($employment === 'past') {
                $query->whereRaw('1 = 0');
            }
            if ($selectExitDate) {
                $query->selectRaw('NULL AS exit_effective_date');
            }

            return false;
        }

        $query->leftJoinSub($departures, 'departure', fn (JoinClause $join) =>
            $join->on('departure.employee_id', '=', 'e.employee_id')->where('e.is_active', false));

        match ($employment) {
            'current' => $query->whereNull('departure.id'),
            'past' => $query->whereNotNull('departure.id'),
            default => null,
        };

        if ($selectExitDate) {
            $query->addSelect('departure.effective_date as exit_effective_date');
        }

        return true;
    }
}
