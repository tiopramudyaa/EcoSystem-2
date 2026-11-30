<?php

namespace Tests\Feature;

use App\Http\Controllers\HR_General\RecruitmentPerformanceController;
use App\Services\RecruitmentPerformanceReport;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;

class RecruitmentPerformanceReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('CREATE TABLE app_configs (key TEXT, value TEXT)');
        DB::statement('CREATE TABLE employee (employee_id INTEGER PRIMARY KEY)');
        $this->mock(\App\Services\Overtime\OvertimeService::class)->shouldReceive('isDesignatedApprover')->andReturnFalse();
    }

    public function test_report_counts_first_termination_and_manual_history_in_monthly_and_division_totals(): void
    {
        config(['database.connections.adm_headcount' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $db = DB::connection('adm_headcount');
        $pdo = $db->getPdo();
        $pdo->{(method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction')}('YEAR', static fn ($date) => (int) substr($date, 0, 4), 1);
        $pdo->{(method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction')}('DATE_FORMAT', static fn ($date, $format) => substr($date, 0, 7), 2);
        $pdo->{(method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction')}('CONCAT', static fn (...$parts) => implode('', $parts));

        $db->statement('CREATE TABLE hs_hr_employee (emp_number INTEGER, employee_id TEXT, emp_firstname TEXT, emp_middle_name TEXT, emp_lastname TEXT, joined_date TEXT, job_title_code INTEGER, work_station INTEGER)');
        $db->statement('CREATE TABLE ohrm_emp_termination (emp_number INTEGER, termination_date TEXT)');
        $db->statement('CREATE TABLE ohrm_job_title (id INTEGER, job_title TEXT)');
        $db->statement('CREATE TABLE ohrm_subunit (id INTEGER, name TEXT, lft INTEGER, rgt INTEGER)');
        $db->statement('CREATE TABLE adm_manual_termination_history (employee_code TEXT, employee_name TEXT, joined_date TEXT, resignation_date TEXT, division_group TEXT)');

        $db->insert("INSERT INTO ohrm_subunit VALUES (1, 'Project & Operational', 1, 4), (2, 'Support', 2, 3)");
        $db->insert("INSERT INTO ohrm_job_title VALUES (1, 'Consultant'), (2, 'Internship')");
        $db->insert("
            INSERT INTO hs_hr_employee VALUES
                (1, 'E1', 'Ada', NULL, 'Example', '2024-01-02', 1, 2),
                (2, 'E2', 'Bima', NULL, 'Example', '2024-01-03', 1, 2),
                (3, 'E3', 'Intern', NULL, 'Example', '2024-01-03', 2, 2),
                (4, '00001', 'Excluded', NULL, 'Example', '2024-01-03', 1, 2),
                (5, 'E5', 'Unknown', NULL, 'Example', '0000-00-00', 1, 2)
        ");
        $db->insert("
            INSERT INTO ohrm_emp_termination VALUES
                (1, '0000-00-00'), (1, '2024-03-01'), (1, '2024-04-01'),
                (2, NULL), (3, '2024-03-01')
        ");
        $db->insert("INSERT INTO adm_manual_termination_history VALUES ('M1', 'Manual Example', '2023-06-01', '2024-03-02', 'Project & Operational')");

        $report = app(RecruitmentPerformanceReport::class)->load(new DateTimeImmutable('2024-06-30'));

        $this->assertSame(2, $report['yearly'][2024]['hires']);
        $this->assertSame(2, $report['yearly'][2024]['exits']);
        $this->assertSame(1, $report['activeNow']);
        $this->assertSame(['2024-01', '2024-03'], $report['topMonthsLabels']);
        $this->assertSame([0, 2], $report['topMonthsExits']);
        $this->assertSame(['E1', 'M1'], array_column($report['yearlyDetails'][2024]['exits'], 'employee_code'));
        $this->assertSame(['2024-03-01', '2024-03-02'], array_column($report['yearlyDetails'][2024]['exits'], 'resignation_date'));
        $this->assertSame(2, $report['divisionYearlySeries'][2]['cards'][1]['exits']);

        view()->share('can', static fn ($slug) => $slug === 'general.recruitment.performance');
        view()->share('canDo', static fn () => false);
        foreach (['id' => 'Ringkasan Tahunan', 'en' => 'Annual Summary'] as $language => $heading) {
            $html = view('hr-general.recruitment.performance', $report + [
                'rkLang' => $language,
                'available' => true,
            ])->render();

            $this->assertStringContainsString($heading, $html);
            $this->assertStringContainsString('const rkMonthlyExits = [0,2];', $html);
            $this->assertSame(6, substr_count($html, '<canvas id="rk'));
            $this->assertSame(4, substr_count($html, '<details class="rk-acc-item">'));
        }
    }

    public function test_report_returns_private_unavailable_page_on_database_failure(): void
    {
        Log::shouldReceive('warning')->once();
        $service = $this->createMock(RecruitmentPerformanceReport::class);
        $service->expects($this->once())->method('load')->willThrowException(new PDOException);

        view()->share('can', static fn ($slug) => $slug === 'general.recruitment.performance');
        view()->share('canDo', static fn () => false);
        $response = app(RecruitmentPerformanceController::class)->index(
            Request::create('/general/recruitment/performance?rk_lang=en'),
            $service,
        );

        $this->assertSame(503, $response->getStatusCode());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertStringContainsString('Recruitment performance is temporarily unavailable.', $response->getContent());
        $this->assertStringNotContainsString('<canvas id="rk', $response->getContent());
    }
}
