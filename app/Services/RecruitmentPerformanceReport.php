<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PDO;

class RecruitmentPerformanceReport
{
    public function load(?DateTimeInterface $asOf = null): array
    {
        $asOf ??= new DateTimeImmutable;
        $pdo = DB::connection('adm_headcount')->getPdo();

        // Keep these reporting rules aligned with ADM Kinerja Rekrutmen.
        // Compare legacy zero dates as strings for compatibility with strict SQL mode.
        $years = [2023, 2024, 2025, 2026];
        $today = $asOf->format('Y-m-d');
        $currentYear = (int) $asOf->format('Y');
        $nonInternCondition = "(j.job_title IS NULL OR TRIM(LOWER(j.job_title)) <> 'internship')";
        $excludedEmployeeCodes = [
            '0039',
            '00001',
            'C25006',
            'C26006',
            'C26053',
        ];
        $excludedEmployeeCodesSql = implode(',', array_map($pdo->quote(...), $excludedEmployeeCodes));
        $excludedEmployeeCondition = "TRIM(e.employee_id) NOT IN ({$excludedEmployeeCodesSql})";
        $excludedTerminationCodes = [
            'C26061',
        ];
        $excludedTerminationCodesSql = implode(',', array_map($pdo->quote(...), $excludedTerminationCodes));
        $excludedTerminationCondition = "TRIM(e.employee_id) NOT IN ({$excludedTerminationCodesSql})";
        $terminationTableSql = "(
            SELECT emp_number, MIN(termination_date) AS termination_date
            FROM ohrm_emp_termination
            WHERE termination_date IS NOT NULL
              AND CAST(termination_date AS CHAR) <> '0000-00-00'
            GROUP BY emp_number
        )";

        $yearly = [];
        $hireLabels = [];
        $hireSeries = [];
        $exitSeries = [];
        $headcountSeries = [];
        $manualExitNamesByYear = [];
        $manualExitMonthly = [];
        $manualExitRowsByYear = [];
        $divisionChartLabels = [];
        $divisionChartSeries = [];
        $divisionTotalActive = 0;
        $divisionYearlySeries = [];

        $manualExitRes = $pdo->query("
            SELECT employee_code, employee_name, joined_date, resignation_date, division_group
            FROM adm_manual_termination_history
            ORDER BY resignation_date ASC, employee_name ASC
        ");
        while ($row = $manualExitRes->fetch(PDO::FETCH_ASSOC)) {
            $resignationDate = (string) ($row['resignation_date'] ?? '');
            if ($resignationDate === '' || $resignationDate === '0000-00-00') {
                continue;
            }
            $yearKey = (int) date('Y', strtotime($resignationDate));
            if (!isset($manualExitNamesByYear[$yearKey])) {
                $manualExitNamesByYear[$yearKey] = [];
            }
            $manualExitNamesByYear[$yearKey][] = trim((string) ($row['employee_name'] ?? ''));
            if (!isset($manualExitRowsByYear[$yearKey])) {
                $manualExitRowsByYear[$yearKey] = [];
            }
            $manualExitRowsByYear[$yearKey][] = [
                'employee_code' => trim((string) ($row['employee_code'] ?? '')),
                'employee_name' => trim((string) ($row['employee_name'] ?? '')),
                'joined_date' => (string) ($row['joined_date'] ?? ''),
                'resignation_date' => $resignationDate,
                'division_group' => trim((string) ($row['division_group'] ?? '')),
                'source' => 'manual',
            ];

            $monthKey = date('Y-m', strtotime($resignationDate));
            if (!isset($manualExitMonthly[$monthKey])) {
                $manualExitMonthly[$monthKey] = 0;
            }
            $manualExitMonthly[$monthKey]++;
        }

        foreach ($years as $year) {
            $startDate = $year . '-01-01';
            $endDate = $year . '-12-31';

            $hires = $this->count($pdo, "
                SELECT COUNT(*)
                FROM hs_hr_employee e
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                WHERE e.joined_date IS NOT NULL
                  AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND YEAR(e.joined_date) = {$year}
            ");

            $exits = $this->count($pdo, "
                SELECT COUNT(DISTINCT t.emp_number)
                FROM {$terminationTableSql} t
                INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                WHERE t.termination_date IS NOT NULL
                  AND CAST(t.termination_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND {$excludedTerminationCondition}
                  AND YEAR(t.termination_date) = {$year}
            ");
            $manualExits = count($manualExitNamesByYear[$year] ?? []);
            $exits += $manualExits;

            $yearEndHeadcount = $this->count($pdo, "
                SELECT COUNT(*)
                FROM hs_hr_employee e
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                LEFT JOIN {$terminationTableSql} t ON e.emp_number = t.emp_number AND {$excludedTerminationCondition}
                WHERE e.joined_date IS NOT NULL
                  AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND e.joined_date <= '{$endDate}'
                  AND (
                        t.termination_date IS NULL
                        OR CAST(t.termination_date AS CHAR) = '0000-00-00'
                        OR t.termination_date > '{$endDate}'
                  )
            ");

            $baselineHeadcount = $this->count($pdo, "
                SELECT COUNT(*)
                FROM hs_hr_employee e
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                LEFT JOIN {$terminationTableSql} t ON e.emp_number = t.emp_number AND {$excludedTerminationCondition}
                WHERE e.joined_date IS NOT NULL
                  AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND e.joined_date < '{$startDate}'
                  AND (
                        t.termination_date IS NULL
                        OR CAST(t.termination_date AS CHAR) = '0000-00-00'
                        OR t.termination_date >= '{$startDate}'
                  )
            ");

            $net = $hires - $exits;
            $retentionRate = $hires > 0 ? max(0, (($hires - $exits) / $hires) * 100) : 100;
            $avgHeadcountBase = max(1, (int) round(($baselineHeadcount + $yearEndHeadcount) / 2));
            $turnoverRate = ($exits / $avgHeadcountBase) * 100;

            $yearly[$year] = [
                'year' => $year,
                'baseline' => $baselineHeadcount,
                'hires' => $hires,
                'exits' => $exits,
                'net' => $net,
                'headcount' => $yearEndHeadcount,
                'retention' => $retentionRate,
                'turnover' => $turnoverRate,
            ];

            $hireLabels[] = (string) $year;
            $hireSeries[] = $hires;
            $exitSeries[] = $exits;
            $headcountSeries[] = $yearEndHeadcount;
        }

        $yearlyDetails = [];
        foreach ($years as $year) {
            $yearlyDetails[$year] = ['hires' => [], 'exits' => []];

            $hireRes = $pdo->query("
                SELECT employee_id,
                       TRIM(CONCAT(TRIM(emp_firstname),' ',TRIM(COALESCE(emp_middle_name,'')),' ',TRIM(emp_lastname))) AS nama,
                       joined_date
                FROM hs_hr_employee e
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                WHERE joined_date IS NOT NULL
                  AND CAST(joined_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND YEAR(joined_date) = {$year}
                ORDER BY joined_date ASC, emp_firstname ASC, emp_lastname ASC
            ");
            while ($row = $hireRes->fetch(PDO::FETCH_ASSOC)) {
                $yearlyDetails[$year]['hires'][] = [
                    'employee_code' => trim((string) ($row['employee_id'] ?? '')),
                    'employee_name' => trim((string) ($row['nama'] ?? '')),
                    'joined_date' => (string) ($row['joined_date'] ?? ''),
                    'resignation_date' => '',
                    'source' => 'hrms',
                ];
            }

            $exitRes = $pdo->query("
                SELECT e.employee_id,
                       TRIM(CONCAT(TRIM(e.emp_firstname),' ',TRIM(COALESCE(e.emp_middle_name,'')),' ',TRIM(e.emp_lastname))) AS nama,
                       e.joined_date,
                       t.termination_date
                FROM {$terminationTableSql} t
                INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                WHERE t.termination_date IS NOT NULL
                  AND CAST(t.termination_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND {$excludedTerminationCondition}
                  AND YEAR(t.termination_date) = {$year}
                ORDER BY t.termination_date ASC, e.emp_firstname ASC, e.emp_lastname ASC
            ");
            while ($row = $exitRes->fetch(PDO::FETCH_ASSOC)) {
                $yearlyDetails[$year]['exits'][] = [
                    'employee_code' => trim((string) ($row['employee_id'] ?? '')),
                    'employee_name' => trim((string) ($row['nama'] ?? '')),
                    'joined_date' => (string) ($row['joined_date'] ?? ''),
                    'resignation_date' => (string) ($row['termination_date'] ?? ''),
                    'source' => 'hrms',
                ];
            }

            if (!empty($manualExitRowsByYear[$year])) {
                foreach ($manualExitRowsByYear[$year] as $manualRow) {
                    $yearlyDetails[$year]['exits'][] = $manualRow;
                }
                usort($yearlyDetails[$year]['exits'], static function ($a, $b) {
                    return strcmp((string) ($a['resignation_date'] ?? ''), (string) ($b['resignation_date'] ?? ''));
                });
            }
        }

        $activeNow = $this->count($pdo, "
            SELECT COUNT(*)
            FROM hs_hr_employee e
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            LEFT JOIN {$terminationTableSql} t ON e.emp_number = t.emp_number AND {$excludedTerminationCondition}
            WHERE e.joined_date IS NOT NULL
              AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
              AND e.joined_date <= '{$today}'
              AND (
                    t.termination_date IS NULL
                    OR CAST(t.termination_date AS CHAR) = '0000-00-00'
                    OR t.termination_date > '{$today}'
              )
        ");

        $divisionGroups = [
            [
                'name' => 'Finance, HR & General',
                'label' => 'Finance, HR & General',
                'color' => '#0f766e',
                'title_patterns' => ['finance', 'accounting', 'tax', 'hr', 'human resource', 'general affair', 'general affairs', 'legal', 'administration', 'admin', 'driver', 'control'],
            ],
            [
                'name' => 'Business Development & Partnership',
                'label' => 'Business Development',
                'color' => '#2563eb',
                'title_patterns' => ['business development', 'presales', 'sales', 'customer success', 'solution architect', 'bd management', 'partnership'],
            ],
            [
                'name' => 'Project & Operational',
                'label' => 'Project & Operations',
                'color' => '#f59e0b',
                'title_patterns' => ['consultant', 'project', 'support', 'helpdesk', 'pmo', 'rpmo', 'internal development', 'management trainee', 'developer', 'delivery'],
            ],
        ];

        foreach ($divisionGroups as $division) {
            $divisionNameSql = $pdo->quote($division['name']);
            $divisionTitleFallback = $this->jobTitleMatches($pdo, $division['title_patterns']);
            $divisionMembershipCondition = "(
                (su.id IS NOT NULL AND su.lft >= root.lft AND su.rgt <= root.rgt)
                OR
                (su.id IS NULL AND {$divisionTitleFallback})
            )";
            $divisionCount = $this->count($pdo, "
                SELECT COUNT(DISTINCT e.emp_number)
                FROM hs_hr_employee e
                LEFT JOIN ohrm_subunit su ON su.id = e.work_station
                INNER JOIN ohrm_subunit root ON root.name = {$divisionNameSql}
                LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                LEFT JOIN {$terminationTableSql} t ON e.emp_number = t.emp_number AND {$excludedTerminationCondition}
                WHERE {$divisionMembershipCondition}
                  AND e.joined_date IS NOT NULL
                  AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                  AND {$nonInternCondition}
                  AND {$excludedEmployeeCondition}
                  AND e.joined_date <= '{$today}'
                  AND (
                        t.termination_date IS NULL
                        OR CAST(t.termination_date AS CHAR) = '0000-00-00'
                        OR t.termination_date > '{$today}'
                  )
            ");
            $divisionChartLabels[] = $division['label'];
            $divisionChartSeries[] = [
                'label' => $division['label'],
                'value' => $divisionCount,
                'color' => $division['color'],
            ];
            $divisionTotalActive += $divisionCount;

            $yearCards = [];
            $yearHires = [];
            $yearExits = [];
            $yearHeadcounts = [];
            foreach ($years as $divisionYear) {
                $divisionEndDate = $divisionYear . '-12-31';

                $divisionHireCount = $this->count($pdo, "
                    SELECT COUNT(DISTINCT e.emp_number)
                    FROM hs_hr_employee e
                    LEFT JOIN ohrm_subunit su ON su.id = e.work_station
                    INNER JOIN ohrm_subunit root ON root.name = {$divisionNameSql}
                    LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                    WHERE {$divisionMembershipCondition}
                      AND e.joined_date IS NOT NULL
                      AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                      AND {$nonInternCondition}
                      AND {$excludedEmployeeCondition}
                      AND YEAR(e.joined_date) = {$divisionYear}
                ");

                $divisionExitCount = $this->count($pdo, "
                    SELECT COUNT(DISTINCT e.emp_number)
                    FROM {$terminationTableSql} t
                    INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
                    LEFT JOIN ohrm_subunit su ON su.id = e.work_station
                    INNER JOIN ohrm_subunit root ON root.name = {$divisionNameSql}
                    LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                    WHERE {$divisionMembershipCondition}
                      AND t.termination_date IS NOT NULL
                      AND CAST(t.termination_date AS CHAR) <> '0000-00-00'
                      AND {$nonInternCondition}
                      AND {$excludedEmployeeCondition}
                      AND {$excludedTerminationCondition}
                      AND YEAR(t.termination_date) = {$divisionYear}
                ");
                $manualDivisionExitCount = 0;
                if (!empty($manualExitRowsByYear[$divisionYear])) {
                    foreach ($manualExitRowsByYear[$divisionYear] as $manualExitRow) {
                        if (trim((string) ($manualExitRow['division_group'] ?? '')) === $division['name']) {
                            $manualDivisionExitCount++;
                        }
                    }
                }
                $divisionExitCount += $manualDivisionExitCount;

                $divisionHeadcount = $this->count($pdo, "
                    SELECT COUNT(DISTINCT e.emp_number)
                    FROM hs_hr_employee e
                    LEFT JOIN ohrm_subunit su ON su.id = e.work_station
                    INNER JOIN ohrm_subunit root ON root.name = {$divisionNameSql}
                    LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
                    LEFT JOIN {$terminationTableSql} t ON e.emp_number = t.emp_number AND {$excludedTerminationCondition}
                    WHERE {$divisionMembershipCondition}
                      AND e.joined_date IS NOT NULL
                      AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
                      AND {$nonInternCondition}
                      AND {$excludedEmployeeCondition}
                      AND e.joined_date <= '{$divisionEndDate}'
                      AND (
                            t.termination_date IS NULL
                            OR CAST(t.termination_date AS CHAR) = '0000-00-00'
                            OR t.termination_date > '{$divisionEndDate}'
                      )
                ");

                $yearCards[] = [
                    'year' => $divisionYear,
                    'hires' => $divisionHireCount,
                    'exits' => $divisionExitCount,
                    'headcount' => $divisionHeadcount,
                ];
                $yearHires[] = $divisionHireCount;
                $yearExits[] = $divisionExitCount;
                $yearHeadcounts[] = $divisionHeadcount;
            }

            $divisionYearlySeries[] = [
                'slug' => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $division['name'])),
                'label' => $division['label'],
                'color' => $division['color'],
                'cards' => $yearCards,
                'hires' => $yearHires,
                'exits' => $yearExits,
                'headcounts' => $yearHeadcounts,
            ];
        }

        foreach ($divisionChartSeries as &$divisionSeriesItem) {
            $divisionSeriesItem['percent'] = $divisionTotalActive > 0
                ? round((((int) $divisionSeriesItem['value']) / $divisionTotalActive) * 100, 1)
                : 0;
        }
        unset($divisionSeriesItem);

        $currentYearHires = $this->count($pdo, "
            SELECT COUNT(*)
            FROM hs_hr_employee e
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE e.joined_date IS NOT NULL
              AND CAST(e.joined_date AS CHAR) <> '0000-00-00'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
              AND YEAR(e.joined_date) = {$currentYear}
        ");

        $currentYearExits = $this->count($pdo, "
            SELECT COUNT(DISTINCT t.emp_number)
            FROM {$terminationTableSql} t
            INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE t.termination_date IS NOT NULL
              AND CAST(t.termination_date AS CHAR) <> '0000-00-00'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
              AND {$excludedTerminationCondition}
              AND YEAR(t.termination_date) = {$currentYear}
        ");

        $latestJoinRes = $pdo->query("
            SELECT TRIM(CONCAT(TRIM(emp_firstname),' ',TRIM(COALESCE(emp_middle_name,'')),' ',TRIM(emp_lastname))) AS nama,
                   joined_date
            FROM hs_hr_employee e
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE joined_date IS NOT NULL AND CAST(joined_date AS CHAR) <> '0000-00-00'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
            ORDER BY joined_date DESC
            LIMIT 1
        ");
        $latestJoin = $latestJoinRes->fetch(PDO::FETCH_ASSOC) ?: null;

        $latestExitRes = $pdo->query("
            SELECT TRIM(CONCAT(TRIM(e.emp_firstname),' ',TRIM(COALESCE(e.emp_middle_name,'')),' ',TRIM(e.emp_lastname))) AS nama,
                   t.termination_date
            FROM {$terminationTableSql} t
            INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE t.termination_date IS NOT NULL AND CAST(t.termination_date AS CHAR) <> '0000-00-00'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
              AND {$excludedTerminationCondition}
            ORDER BY t.termination_date DESC
            LIMIT 1
        ");
        $latestExit = $latestExitRes->fetch(PDO::FETCH_ASSOC) ?: null;

        $topMonthsLabels = [];
        $topMonthsHires = [];
        $topMonthsExits = [];
        $monthMap = [];
        $monthRes = $pdo->query("
            SELECT DATE_FORMAT(joined_date, '%Y-%m') AS ym, COUNT(*) AS total
            FROM hs_hr_employee e
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE joined_date BETWEEN '2023-01-01' AND '{$today}'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
            GROUP BY DATE_FORMAT(joined_date, '%Y-%m')
            ORDER BY ym ASC
        ");
        while ($row = $monthRes->fetch(PDO::FETCH_ASSOC)) {
            $ym = (string) ($row['ym'] ?? '');
            if ($ym === '') {
                continue;
            }
            $monthMap[$ym] = [
                'hires' => (int) ($row['total'] ?? 0),
                'exits' => 0,
            ];
        }
        $exitMonthRes = $pdo->query("
            SELECT DATE_FORMAT(t.termination_date, '%Y-%m') AS ym, COUNT(DISTINCT t.emp_number) AS total
            FROM {$terminationTableSql} t
            INNER JOIN hs_hr_employee e ON e.emp_number = t.emp_number
            LEFT JOIN ohrm_job_title j ON e.job_title_code = j.id
            WHERE termination_date BETWEEN '2023-01-01' AND '{$today}'
              AND {$nonInternCondition}
              AND {$excludedEmployeeCondition}
              AND {$excludedTerminationCondition}
            GROUP BY DATE_FORMAT(termination_date, '%Y-%m')
            ORDER BY ym ASC
        ");
        while ($row = $exitMonthRes->fetch(PDO::FETCH_ASSOC)) {
            $ym = (string) ($row['ym'] ?? '');
            if ($ym === '') {
                continue;
            }
            if (!isset($monthMap[$ym])) {
                $monthMap[$ym] = ['hires' => 0, 'exits' => 0];
            }
            $monthMap[$ym]['exits'] = (int) ($row['total'] ?? 0);
        }
        foreach ($manualExitMonthly as $ym => $manualCount) {
            if (!isset($monthMap[$ym])) {
                $monthMap[$ym] = ['hires' => 0, 'exits' => 0];
            }
            $monthMap[$ym]['exits'] += (int) $manualCount;
        }
        ksort($monthMap);
        foreach ($monthMap as $ym => $series) {
            $topMonthsLabels[] = $ym;
            $topMonthsHires[] = (int) $series['hires'];
            $topMonthsExits[] = (int) $series['exits'];
        }

        $monthlyNetSeries = [];
        foreach ($topMonthsHires as $idx => $val) {
            $monthlyNetSeries[] = $val - ($topMonthsExits[$idx] ?? 0);
        }

        $bestYear = null;
        foreach ($yearly as $item) {
            if ($bestYear === null || $item['hires'] > $bestYear['hires']) {
                $bestYear = $item;
            }
        }

        $highestHeadcountYear = null;
        foreach ($yearly as $item) {
            if ($highestHeadcountYear === null || $item['headcount'] > $highestHeadcountYear['headcount']) {
                $highestHeadcountYear = $item;
            }
        }

        $bestMonthlyRecruitment = ['month' => '-', 'hires' => 0];
        foreach ($monthMap as $ym => $series) {
            if ((int) $series['hires'] > (int) $bestMonthlyRecruitment['hires']) {
                $bestMonthlyRecruitment = ['month' => $ym, 'hires' => (int) $series['hires']];
            }
        }

        $highestExitYear = null;
        foreach ($yearly as $item) {
            if ($highestExitYear === null || $item['exits'] > $highestExitYear['exits']) {
                $highestExitYear = $item;
            }
        }

        return compact(
            'activeNow',
            'today',
            'currentYear',
            'currentYearHires',
            'currentYearExits',
            'bestYear',
            'highestHeadcountYear',
            'bestMonthlyRecruitment',
            'latestJoin',
            'yearly',
            'highestExitYear',
            'latestExit',
            'manualExitNamesByYear',
            'years',
            'yearlyDetails',
            'divisionChartSeries',
            'divisionYearlySeries',
            'hireLabels',
            'hireSeries',
            'exitSeries',
            'headcountSeries',
            'topMonthsLabels',
            'topMonthsHires',
            'topMonthsExits',
            'monthlyNetSeries',
            'divisionChartLabels',
        );
    }

    private function count(PDO $pdo, string $sql): int
    {
        return (int) $pdo->query($sql)->fetchColumn();
    }

    private function jobTitleMatches(PDO $pdo, array $patterns): string
    {
        $conditions = array_map(
            static fn (string $pattern): string => "LOWER(COALESCE(j.job_title, '')) LIKE " . $pdo->quote('%' . $pattern . '%'),
            $patterns,
        );

        return '(' . implode(' OR ', $conditions) . ')';
    }
}
