<?php

namespace App\Services;

use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkforceStatsReport
{
    private const DIVISIONS = [
        WorkforceData::FINANCE => '#0f766e',
        WorkforceData::BUSINESS => '#2563eb',
        WorkforceData::OPERATIONS => '#f59e0b',
    ];

    private const COLORS = ['#0f766e', '#2563eb', '#14b8a6', '#f59e0b', '#ef4444', '#7c3aed', '#0ea5e9', '#84cc16', '#f97316', '#64748b', '#06b6d4', '#8b5cf6'];

    public function __construct(private WorkforceData $workforce) {}

    public function load(?DateTimeImmutable $asOf = null): array
    {
        $asOf = $this->workforce->reportDate($asOf);
        $employees = $this->workforce->activeEmployees($asOf);
        $members = $employees->groupBy('report_division');
        $gradePanels = [];
        $divisions = [];
        foreach (self::DIVISIONS as $label => $color) {
            $group = $members->get($label, collect());
            $count = $group->count();
            $divisions[] = ['label' => $label, 'value' => $count, 'color' => $color];
            $gradePanels[] = [
                'label' => $label,
                'grades' => $this->rankedRows($group->countBy(fn ($employee) => trim((string) $employee->grade) ?: WorkforceData::UNRECORDED), $count, true),
                'details' => $this->rankedRows($group->countBy(fn ($employee) => trim((string) $employee->position) ?: WorkforceData::UNRECORDED), $count),
                'total' => $count,
            ];
        }

        $divisionTotal = array_sum(array_column($divisions, 'value'));
        foreach ($divisions as &$division) {
            $division['percent'] = $this->percent($division['value'], $divisionTotal);
        }
        unset($division);
        $largestDivision = $smallestDivision = $divisions[0];
        foreach ($divisions as $division) {
            if ($division['value'] > $largestDivision['value']) {
                $largestDivision = $division;
            }
            if ($division['value'] < $smallestDivision['value']) {
                $smallestDivision = $division;
            }
        }

        $operational = $members->get(WorkforceData::OPERATIONS, collect());
        $qualifications = $operational->isEmpty() ? collect() : DB::table('employee_qualification as q')
            ->join('modules as m', 'm.id', '=', 'q.module_id')
            ->whereIntegerInRaw('q.employee_id', $operational->pluck('employee_id')->all())
            ->select('q.employee_id', 'm.name')->distinct()->get();
        $modules = $this->rankedRows($qualifications->countBy('name'), $operational->count());

        $locationGroups = $employees->groupBy(fn ($employee) => trim((string) $employee->home_base) ?: 'Belum Diatur');
        $locations = array_slice($this->rankedRows($locationGroups->map->count(), $employees->count(), true), 0, 12);
        $locationEmployees = [];
        foreach ($locations as $location) {
            $locationEmployees[$location['label']] = $locationGroups[$location['label']]->map(fn ($employee) => [
                'employee_code' => $employee->report_code,
                'employee_name' => $employee->report_name,
            ])->values()->all();
        }

        return [
            'asOf' => $asOf,
            'activeCount' => $employees->count(),
            'divisions' => $divisions,
            'divisionTotal' => $divisionTotal,
            'largestDivision' => $largestDivision,
            'smallestDivision' => $smallestDivision,
            'gradePanels' => $gradePanels,
            'modules' => $modules,
            'moduleTeamCount' => $operational->count(),
            'moduleUnmappedCount' => $operational->count() - $qualifications->pluck('employee_id')->unique()->count(),
            'locations' => $locations,
            'locationEmployees' => $locationEmployees,
        ];
    }

    private function rankedRows(Collection $counts, int $total, bool $withColors = false): array
    {
        $rows = [];
        foreach ($counts as $label => $value) {
            $rows[] = ['label' => (string) $label, 'value' => $value, 'percent' => $this->percent($value, $total)];
        }
        usort($rows, fn ($left, $right) => ($right['value'] <=> $left['value']) ?: strnatcasecmp($left['label'], $right['label']));

        if ($withColors) {
            foreach ($rows as $index => &$row) {
                $row['color'] = self::COLORS[$index % count(self::COLORS)];
            }
        }

        return $rows;
    }

    private function percent(int $count, int $total): float
    {
        return $total > 0 ? round($count / $total * 100, 1) : 0.0;
    }
}
