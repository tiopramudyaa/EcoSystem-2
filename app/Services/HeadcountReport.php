<?php

namespace App\Services;

use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class HeadcountReport
{
    private const GROUPS = [
        'BOD' => 'Board of Directors',
        'FAC' => 'Finance Accounting Controller',
        'HCGA' => 'HR, Staff HCGA, Legal',
        'Business Development & Partnership' => 'Growth, sales, and strategic partnership',
        'Project Operations' => 'Project and operational delivery support',
        'Consultant' => 'Consultant delivery team',
        'Helpdesk' => 'Support and service desk',
    ];

    private const DIVISIONS = [
        ['BOD', 'BOD', ['BOD']],
        ['Finance, HR & General', 'FHRG', ['FAC', 'HCGA']],
        ['Business Development', 'BD', ['Business Development & Partnership']],
        ['Project & Operations', 'P&O', ['Project Operations', 'Consultant', 'Helpdesk']],
        ['Internship', 'Intern', ['Internship']],
    ];

    public function load(): array
    {
        if (OrangeHrmDirectory::enabled()) {
            $query = DB::table('employee as e')
                ->join('employee_basic_data as b', 'e.employee_id', '=', 'b.employee_id');
            EmployeeDirectoryEmployment::apply($query, 'current');
            return $this->summarize($query->orderBy('b.department')->orderBy('b.first_name')->orderBy('b.last_name')
                ->selectRaw('e.eci as employee_id, b.first_name as emp_firstname, NULL as emp_middle_name,
                    b.last_name as emp_lastname, b.position as job_title_name, b.department as subunit_name')
                ->get());
        }

        $rows = DB::connection('adm_headcount')->table('hs_hr_employee as e')
            ->leftJoin('ohrm_job_title as j', function ($join) {
                $join->on('e.job_title_code', '=', 'j.id')->where('j.is_deleted', 0);
            })
            ->leftJoin('ohrm_subunit as su', 'e.work_station', '=', 'su.id')
            ->whereNull('e.termination_id')
            ->whereNotExists(function (Builder $query) {
                $query->selectRaw('1')->from('users as u')
                    ->whereColumn('u.email', 'e.emp_work_email')
                    ->where('u.user_level', 'superadmin');
            })
            ->orderByRaw("COALESCE(su.name, '')")
            ->orderBy('e.emp_firstname')->orderBy('e.emp_middle_name')->orderBy('e.emp_lastname')
            ->get([
                'e.employee_id', 'e.emp_firstname', 'e.emp_middle_name', 'e.emp_lastname',
                'j.job_title as job_title_name', 'su.name as subunit_name',
            ]);

        return $this->summarize($rows);
    }

    public function summarize(iterable $rows): array
    {
        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        $internships = [];
        $unmapped = [];

        foreach ($rows as $row) {
            $name = trim(implode(' ', array_filter(
                [$row->emp_firstname, $row->emp_middle_name, $row->emp_lastname],
                static fn ($part) => trim((string) $part) !== '',
            )));
            $employeeId = trim((string) $row->employee_id);
            $id = strtoupper($employeeId);
            $title = strtolower(trim((string) $row->job_title_name));
            $lowerName = strtolower($name);

            if (in_array($id, ['00001', 'S00001'], true)
                || str_contains($lowerName, 'superadmin eclectic')
                || str_contains($lowerName, 'alfred herman')
                || str_contains($title, 'commissioner')) {
                continue;
            }

            $employee = [
                'id' => $employeeId !== '' ? $employeeId : '-',
                'name' => $name ?: '-',
                'title' => trim((string) $row->job_title_name) ?: '-',
                'subunit' => trim((string) $row->subunit_name) ?: '-',
            ];

            if (str_contains($title, 'intern')) {
                $internships[] = $employee;
                continue;
            }

            $group = $this->groupFor($id, strtolower((string) $row->subunit_name.' '.(string) $row->job_title_name));
            if ($group === null) {
                $unmapped[] = $employee;
                continue;
            }

            $groups[$group][] = $employee;
        }

        $counts = array_map('count', $groups);
        $filled = count(array_filter($counts));
        $counts['Internship'] = count($internships);
        $total = array_sum($counts);
        $divisions = [];

        foreach (self::DIVISIONS as [$label, $short, $members]) {
            $value = array_sum(array_intersect_key($counts, array_flip($members)));
            $divisions[] = ['label' => $label, 'short' => $short, 'value' => $value, 'percent' => $this->percent($value, $total)];
        }

        $cards = [];
        foreach (self::GROUPS as $label => $subtitle) {
            $cards[] = $this->card($label, $subtitle, $groups[$label], $total);
        }

        return [
            'total' => $total,
            'filled' => $filled,
            'groupCount' => count(self::GROUPS),
            'largest' => max($counts),
            'divisions' => $divisions,
            'axisMax' => max(20, (int) (ceil(max(array_column($divisions, 'value')) / 20) * 20)),
            'cards' => $cards,
            'unmapped' => $unmapped,
            'internship' => $this->card('Internship', '', $internships, $total),
        ];
    }

    private function groupFor(string $id, string $text): ?string
    {
        if (in_array($id, ['S09006', 'D10000', 'S09003', 'S14027', 'S17079', 'K25019', 'K25020'], true)) {
            return 'BOD';
        }

        if (in_array($id, ['C26059', 'X25018'], true)) {
            return 'HCGA';
        }

        // Order and substring matching follow the ADM Headcount page.
        return match (true) {
            (bool) preg_match('/\bbod\b|board|direktur utama|chief executive|\bceo\b|\bcfo\b|\bcoo\b|\bcto\b/', $text) => 'BOD',
            (bool) preg_match('/finance|accounting|controller|\bfac\b/', $text) => 'FAC',
            (bool) preg_match('/hcga|human capital|hr|legal|general affair|driver/', $text) => 'HCGA',
            (bool) preg_match('/business development|partnership|sales admin/', $text) => 'Business Development & Partnership',
            (bool) preg_match('/business operation|project operational|project & operational|operations/', $text) => 'Project Operations',
            (bool) preg_match('/helpdesk|help desk/', $text) => 'Helpdesk',
            (bool) preg_match('/consultant|konsultan/', $text) => 'Consultant',
            default => null,
        };
    }

    private function card(string $label, string $subtitle, array $employees, int $total): array
    {
        return [
            'label' => $label,
            'subtitle' => $subtitle,
            'employees' => $employees,
            'count' => count($employees),
            'percent' => $this->percent(count($employees), $total),
        ];
    }

    private function percent(int $count, int $total): float
    {
        return $total > 0 ? round($count / $total * 100, 1) : 0.0;
    }
}
