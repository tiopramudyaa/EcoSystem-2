<?php

namespace App\Services\OrganizationStructure;

use App\Models\Department;
use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrganizationChart
{
    private function eligibleEmployees()
    {
        $query = DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id');
        if (OrangeHrmDirectory::enabled()) {
            EmployeeDirectoryEmployment::apply($query, 'current');
        } else {
            $query->where('e.is_active', true);
        }

        return $query
            ->where('b.block', false)
            ->where('b.deletion_flag', false)
            ->whereRaw("UPPER(TRIM(COALESCE(b.employee_group, ''))) <> 'EXTERNAL'");
    }

    public function containsEmployee(int $id): bool
    {
        return $this->eligibleEmployees()->where('e.employee_id', $id)->exists();
    }

    public function departmentKey(?string $name): string
    {
        return mb_strtolower(trim((string) $name));
    }

    /** @return array{departments: array<string,string>, cards: Collection} */
    public function load(): array
    {
        $departments = [];
        foreach (Department::options() as $name) {
            $departments[$this->departmentKey($name)] = trim($name);
        }

        $employees = $this->eligibleEmployees()
            ->leftJoin('employee_hr_profile as p', 'p.employee_id', '=', 'e.employee_id')
            ->select('e.employee_id as id', 'e.eci', 'b.first_name', 'b.last_name', 'b.position',
                'b.department', 'b.home_base', 'b.direct_supervision', 'p.photo_path')
            ->orderBy('e.employee_id')
            ->get()
            ->keyBy('id');

        // Numeric references take precedence over legacy ECI, even when the ID belongs to someone outside the chart.
        $identities = DB::table('employee')->pluck('eci', 'employee_id');
        $byEci = $identities->mapWithKeys(fn ($eci, $id) => [mb_strtolower(trim((string) $eci)) => $id]);
        $managers = [];
        foreach ($employees as $id => $employee) {
            $departmentKey = $this->departmentKey($employee->department);
            if ($departmentKey !== '') {
                $departments[$departmentKey] ??= trim($employee->department);
            }

            $reference = trim((string) $employee->direct_supervision);
            $manager = ctype_digit($reference) && $identities->has((int) $reference)
                ? (int) $reference
                : ($reference === '' ? null : $byEci->get(mb_strtolower($reference)));
            if ($employees->has($manager)) {
                $managers[$id] = $manager;
            }
        }
        uasort($departments, 'strnatcasecmp');

        $this->breakCycles($managers);
        $reports = [];
        foreach ($managers as $id => $manager) {
            $reports[$manager][] = $id;
        }

        $heights = [];
        $height = function (int $id) use (&$height, &$heights, $reports): int {
            if (!isset($heights[$id])) {
                $level = 1;
                foreach ($reports[$id] ?? [] as $report) {
                    $level = max($level, min(4, $height($report) + 1));
                }
                $heights[$id] = $level;
            }
            return $heights[$id];
        };

        $cards = $employees->map(function ($employee, $id) use ($managers, $height) {
            $position = mb_strtoupper(trim((string) $employee->position));
            $level = match (true) {
                str_contains($position, 'PRESIDENT DIRECTOR') => 7,
                str_contains($position, 'VICE PRESIDENT'), str_contains($position, 'VICE DIRECTOR') => 6,
                str_contains($position, 'DIRECTOR') => 5,
                default => $height($id),
            };
            $tone = match (true) {
                str_contains($position, 'VICE PRESIDENT') => 'vice-president',
                str_contains($position, 'VICE') => 'vice-director',
                str_contains($position, 'MANAGER') => 'manager',
                default => [1 => 'executive', 2 => 'manager', 3 => 'support'][$level] ?? 'trainee',
            };

            return [
                'id' => $id,
                'manager' => $managers[$id] ?? null,
                'name' => mb_strtoupper(trim($employee->first_name . ' ' . $employee->last_name)) ?: ($employee->eci ?: '—'),
                'position' => $position ?: '—',
                'department' => $this->departmentKey($employee->department),
                'metadata' => implode(' • ', array_filter([trim((string) $employee->department), trim((string) $employee->home_base)], 'strlen')) ?: '—',
                'photo' => (bool) $employee->photo_path,
                'level' => $level,
                'tone' => $tone,
            ];
        })->sortBy([['department', 'asc'], ['name', 'asc'], ['id', 'asc']]);

        return ['departments' => $departments, 'cards' => $cards];
    }

    private function breakCycles(array &$managers): void
    {
        $visited = [];
        foreach (array_keys($managers) as $id) {
            $path = [];
            $current = $id;
            while (isset($managers[$current]) && !isset($visited[$current])) {
                if (isset($path[$current])) {
                    $cycle = array_slice(array_keys($path), $path[$current]);
                    unset($managers[min($cycle)]);
                    break;
                }
                $path[$current] = count($path);
                $current = $managers[$current];
            }
            $visited += $path;
        }
    }
}
