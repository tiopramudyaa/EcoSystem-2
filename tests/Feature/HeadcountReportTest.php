<?php

namespace Tests\Feature;

use App\Services\HeadcountReport;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;

class HeadcountReportTest extends TestCase
{
    public function test_report_keeps_adm_filters_priorities_and_totals(): void
    {
        config(['database.connections.adm_headcount' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]]);

        $db = DB::connection('adm_headcount');
        $db->statement('CREATE TABLE hs_hr_employee (employee_id TEXT, emp_firstname TEXT, emp_middle_name TEXT, emp_lastname TEXT, job_title_code INTEGER, work_station INTEGER, termination_id INTEGER, emp_work_email TEXT)');
        $db->statement('CREATE TABLE ohrm_job_title (id INTEGER, job_title TEXT, is_deleted INTEGER)');
        $db->statement('CREATE TABLE ohrm_subunit (id INTEGER, name TEXT)');
        $db->statement('CREATE TABLE users (email TEXT, user_level TEXT)');

        $db->table('ohrm_job_title')->insert([
            ['id' => 1, 'job_title' => 'Consultant', 'is_deleted' => 0],
            ['id' => 2, 'job_title' => 'Finance Intern', 'is_deleted' => 0],
            ['id' => 3, 'job_title' => 'Commissioner', 'is_deleted' => 0],
            ['id' => 4, 'job_title' => 'Helpdesk', 'is_deleted' => 1],
            ['id' => 5, 'job_title' => 'Finance Controller', 'is_deleted' => 0],
        ]);
        $db->table('ohrm_subunit')->insert(['id' => 1, 'name' => 'Project Operations']);
        $db->table('users')->insert(['email' => 'admin@example.test', 'user_level' => 'superadmin']);

        foreach ([
            ['X1', 'Bima', 1, 1],
            ['X2', 'Ada', 1, 1],
            ['S09006', 'Board', 1, 1],
            ['C26059', 'Intern', 2, 1],
            ['00001', 'System', 1, 1],
            ['X3', 'Retired', 1, 1, 10],
            ['X4', 'System Account', 1, 1, null, 'admin@example.test'],
            ['X5', 'Commissioner', 3, 1],
            ['X6', 'Unmapped', 4, null],
            ['X7', 'Finance', 5, null],
        ] as $row) {
            $db->table('hs_hr_employee')->insert(array_combine(
                ['employee_id', 'emp_firstname', 'job_title_code', 'work_station', 'termination_id', 'emp_work_email'],
                array_pad($row, 6, null),
            ));
        }

        $report = app(HeadcountReport::class)->load();
        $cards = array_column($report['cards'], null, 'label');

        $this->assertSame(5, $report['total']);
        $this->assertSame(3, $report['filled']);
        $this->assertSame(7, $report['groupCount']);
        $this->assertSame(2, $report['largest']);
        $this->assertSame([1, 1, 0, 2, 1], array_column($report['divisions'], 'value'));
        $this->assertSame([20.0, 20.0, 0.0, 40.0, 20.0], array_column($report['divisions'], 'percent'));
        $this->assertSame(['X2', 'X1'], array_column($cards['Project Operations']['employees'], 'id'));
        $this->assertSame(['S09006'], array_column($cards['BOD']['employees'], 'id'));
        $this->assertSame(['C26059'], array_column($report['internship']['employees'], 'id'));
        $this->assertSame(['X6'], array_column($report['unmapped'], 'id'));
        $this->assertSame('-', $report['unmapped'][0]['title']);
    }

    public function test_empty_report_has_zero_totals_and_a_usable_chart_scale(): void
    {
        $report = app(HeadcountReport::class)->summarize([]);

        $this->assertSame(0, $report['total']);
        $this->assertSame(0, $report['filled']);
        $this->assertSame(0, $report['largest']);
        $this->assertSame(20, $report['axisMax']);
        $this->assertSame(array_fill(0, 5, 0.0), array_column($report['divisions'], 'percent'));
    }
}
