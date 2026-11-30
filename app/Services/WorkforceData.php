<?php

namespace App\Services;

use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkforceData
{
    public const FINANCE = 'Finance, HR & General';
    public const BUSINESS = 'Business Development';
    public const OPERATIONS = 'Project & Operations';
    public const UNMAPPED = 'Belum Dipetakan';
    public const UNRECORDED = 'Belum Diisi';

    public function reportDate(?DateTimeImmutable $date): DateTimeImmutable
    {
        $zone = new DateTimeZone(config('app.timezone'));

        return ($date ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->setTime(0, 0);
    }

    public function activeEmployees(DateTimeImmutable $date): Collection
    {
        $query = $this->workforce();
        if (OrangeHrmDirectory::enabled()) {
            EmployeeDirectoryEmployment::apply($query, 'current');
        } else {
            $query->where('e.is_active', true);
        }

        return $query->where('b.block', false)->where('b.deletion_flag', false)
            ->where(fn ($query) => $query->whereNull('b.since_date')->orWhere('b.since_date', '<=', $date->format('Y-m-d')))
            ->leftJoin('employee_hr_profile as p', 'p.employee_id', '=', 'e.employee_id')
            ->leftJoin('grades as g', 'g.id', '=', 'p.grade_id')
            ->orderBy('b.first_name')->orderBy('b.last_name')->orderBy('e.employee_id')
            ->get([
                'e.employee_id', 'e.eci', 'b.first_name', 'b.last_name', 'b.nick_name',
                'b.position', 'b.department', 'b.division', 'b.home_base',
                'b.birth_date', 'b.gender', 'p.employment_status', 'g.name as grade',
            ])->each(function ($employee) {
                $employee->report_division = $this->division($employee);
                $employee->report_name = trim($employee->first_name.' '.$employee->last_name)
                    ?: ($employee->nick_name ?: ($employee->eci ?: '–'));
                $employee->report_code = trim((string) $employee->eci) ?: (string) $employee->employee_id;
            });
    }

    public function countDepartures(DateTimeImmutable $date): int
    {
        $query = $this->workforce();
        if (OrangeHrmDirectory::enabled()) {
            EmployeeDirectoryEmployment::apply($query, 'past');
            return $query->whereBetween('departure.effective_date', [$date->format('Y-01-01'), $date->format('Y-m-d')])->count();
        }

        return $query->join('offboardings as o', 'o.employee_id', '=', 'e.employee_id')
            ->whereBetween('o.effective_date', [$date->format('Y-01-01'), $date->format('Y-m-d')])
            ->where(fn ($query) => $query->where('o.status', 'completed')
                ->orWhere(fn ($inProgress) => $inProgress->where('o.status', 'in_progress')
                    ->whereNotNull('o.access_deactivated_at')
                    ->where('o.access_deactivated_at', '<', $date->modify('+1 day')->format('Y-m-d'))))
            ->distinct()->count('e.employee_id');
    }

    private function workforce(): Builder
    {
        return DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->whereRaw("UPPER(TRIM(COALESCE(b.employee_group, ''))) <> 'INTERNSHIP'")
            ->whereRaw("LOWER(TRIM(COALESCE(b.employee_subgroup, ''))) <> 'system'")
            ->whereRaw("LOWER(TRIM(COALESCE(b.position, ''))) NOT IN ('intern', 'internship', 'superadmin', 'commissioner')");
    }

    private function division(object $employee): string
    {
        $official = [
            'business support' => self::FINANCE,
            'human capital' => self::FINANCE,
            'sales & business development' => self::BUSINESS,
            'operations' => self::OPERATIONS,
            'operation' => self::OPERATIONS,
            'it & security' => self::OPERATIONS,
        ];
        $division = mb_strtolower(trim((string) $employee->division));
        if (isset($official[$division])) {
            return $official[$division];
        }

        foreach ([$employee->division, $employee->department, $employee->position] as $field) {
            $value = mb_strtolower(trim((string) $field));
            foreach ([
                self::BUSINESS => '/business development|sales\s*&\s*marketing|\bsales\b|customer success|presales|partnership/',
                self::FINANCE => '/finance|accounting|human capital|human resource|general affair|legal|administration|\bhr\b|back office/',
                self::OPERATIONS => '/operation|project|delivery|helpdesk|consultant|developer|system support/',
            ] as $label => $pattern) {
                if (preg_match($pattern, $value)) {
                    return $label;
                }
            }
        }

        return self::UNMAPPED;
    }
}
