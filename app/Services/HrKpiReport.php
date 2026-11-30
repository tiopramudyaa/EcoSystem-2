<?php

namespace App\Services;

use App\Services\HrProfile\EmploymentStatus;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

class HrKpiReport
{
    public function __construct(private WorkforceData $workforce) {}

    public function load(?DateTimeImmutable $asOf = null): array
    {
        $asOf = $this->workforce->reportDate($asOf);
        $employees = $this->workforce->activeEmployees($asOf);
        $activeCount = $employees->count();
        $ages = [];
        $ageBuckets = array_fill_keys([20, 30, 40, 50, 60], 0);
        $genderCounts = ['Pria' => 0, 'Wanita' => 0, 'Lainnya' => 0];
        $statusCounts = array_fill_keys(array_values(EmploymentStatus::options()), 0);
        $statusCounts[WorkforceData::UNRECORDED] = 0;
        $departmentEmployees = array_fill_keys([
            WorkforceData::BUSINESS, WorkforceData::FINANCE, WorkforceData::OPERATIONS, WorkforceData::UNMAPPED,
        ], []);

        foreach ($employees as $employee) {
            $birthday = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $employee->birth_date, $asOf->getTimezone());
            if ($birthday !== false && $birthday->format('Y-m-d') === $employee->birth_date && $birthday < $asOf) {
                $age = $birthday->diff($asOf)->y;
                if ($age > 0) {
                    $ages[] = $age;
                    $ageBuckets[max(20, min(60, intdiv($age, 10) * 10))]++;
                }
            }

            $genderCounts[match (mb_strtolower(trim((string) $employee->gender))) {
                '1', 'male', 'laki-laki', 'laki laki', 'pria', 'm', 'l' => 'Pria',
                '2', 'female', 'perempuan', 'wanita', 'f', 'p' => 'Wanita',
                default => 'Lainnya',
            }]++;

            $status = $employee->employment_status;
            $statusCounts[EmploymentStatus::isValid($status) ? EmploymentStatus::label($status) : WorkforceData::UNRECORDED]++;

            $departmentEmployees[$employee->report_division][] = [
                'name' => $employee->report_name,
                'id' => $employee->report_code,
                'title' => trim((string) $employee->position),
            ];
        }

        sort($ages, SORT_NUMERIC);
        $ageCount = count($ages);
        $medianAge = $ageCount ? ($ages[intdiv($ageCount - 1, 2)] + $ages[intdiv($ageCount, 2)]) / 2 : null;
        $monthStart = $asOf->modify('first day of this month');
        $workdays = $this->weekdays($monthStart, $asOf);
        $terminationCount = $this->workforce->countDepartures($asOf);
        $leaveDays = $this->approvedLeaveDays($employees->pluck('employee_id')->all(), $monthStart, $asOf);

        return [
            'asOf' => $asOf,
            'activeCount' => $activeCount,
            'medianAge' => $medianAge,
            'averageAge' => $ageCount ? array_sum($ages) / $ageCount : null,
            'ageBuckets' => $ageBuckets,
            'terminationCount' => $terminationCount,
            'turnoverRate' => $activeCount ? $terminationCount / ($activeCount + $terminationCount) * 100 : 0,
            'leaveDays' => $leaveDays,
            'absenceRate' => $activeCount && $workdays ? $leaveDays / ($activeCount * $workdays) * 100 : 0,
            'departmentEmployees' => $departmentEmployees,
            'departmentCounts' => array_map('count', $departmentEmployees),
            'statusCounts' => array_filter($statusCounts),
            'genderCounts' => $genderCounts,
            'genderMalePie' => round($genderCounts['Pria'] / max(1, $activeCount) * 100, 1),
        ];
    }

    private function approvedLeaveDays(array $employeeIds, DateTimeImmutable $from, DateTimeImmutable $through): float
    {
        if ($employeeIds === []) {
            return 0.0;
        }

        $applications = DB::table('leave_permit_applications')
            ->whereIntegerInRaw('employee_id', $employeeIds)
            ->where('status', 'approved')
            ->where('start_date', '<=', $through->format('Y-m-d'))
            ->where('end_date', '>=', $from->format('Y-m-d'))
            ->get(['start_date', 'end_date', 'total_days']);

        return $applications->sum(function ($application) use ($from, $through) {
            $start = new DateTimeImmutable($application->start_date, $from->getTimezone());
            $end = new DateTimeImmutable($application->end_date, $from->getTimezone());
            $overlapStart = max($start, $from);
            $overlapEnd = min($end, $through);
            $applicationWorkdays = $this->weekdays($start, $end);
            $overlapWorkdays = $this->weekdays($overlapStart, $overlapEnd);

            if ($applicationWorkdays === 0) {
                // HCM allows weekend-only entries and records their duration explicitly.
                $totalDays = $start->diff($end)->days + 1;
                $overlapDays = $overlapStart->diff($overlapEnd)->days + 1;

                return (float) $application->total_days * $overlapDays / $totalDays;
            }

            return (float) $application->total_days * $overlapWorkdays / $applicationWorkdays;
        });
    }

    private function weekdays(DateTimeImmutable $start, DateTimeImmutable $end): int
    {
        $count = 0;
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $count += (int) ((int) $day->format('N') <= 5);
        }

        return $count;
    }
}
