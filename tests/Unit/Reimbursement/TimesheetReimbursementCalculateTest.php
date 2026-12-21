<?php

namespace Tests\Unit\Reimbursement;

use App\Models\Reimbursement\ReimbursementSetting;
use App\Services\Reimbursement\TimesheetReimbursementService;
use Tests\TestCase;

/** Hitungan hari Reimbursement dari Timesheet. Murni, tanpa database. */
class TimesheetReimbursementCalculateTest extends TestCase
{
    private int $id = 0;

    private function entry(string $date, array $override = []): array
    {
        return $override + [
            'id' => ++$this->id, 'employee_id' => 1, 'date' => $date, 'minutes' => 480, 'presence' => 'onsite',
            'project_id' => 10, 'is_non_project' => false, 'ticket_id' => null,
        ];
    }

    private function calculate(array $entries, array $settings = [], array $paid = []): array
    {
        $model = (new ReimbursementSetting())->forceFill($settings + [
            'ts_rate_project' => 100000, 'ts_rate_non_project' => null, 'ts_rate_office' => null,
            'ts_paid_presence' => 'all', 'ts_min_hours' => 0, 'ts_count_non_working' => true,
        ]);

        // 5 Desember 2026 = Sabtu.
        return app(TimesheetReimbursementService::class)
            ->calculate($entries, $model, fn (string $d) => $d === '2026-12-05', $paid);
    }

    public function test_one_date_is_paid_once_and_goes_to_the_project_with_most_hours(): void
    {
        $result = $this->calculate([
            $this->entry('2026-12-01', ['minutes' => 120]),
            $this->entry('2026-12-01', ['minutes' => 360, 'project_id' => 20]),
            $this->entry('2026-12-02'),
        ]);

        $byProject = collect($result['groups'])->keyBy('project_id');
        $this->assertSame(1, $byProject[20]['days']);
        $this->assertSame([1, 2], $byProject[20]['entry_ids']);
        $this->assertSame(1, $byProject[10]['days']);
        $this->assertSame(200000.0, (float) collect($result['groups'])->sum('amount'));
    }

    public function test_types_without_a_rate_and_support_are_not_paid(): void
    {
        $result = $this->calculate([
            $this->entry('2026-12-01', ['project_id' => null, 'is_non_project' => true]),
            $this->entry('2026-12-02', ['project_id' => null, 'ticket_id' => 5]),
        ]);

        $this->assertSame([], $result['groups']);
        $this->assertSame(1, $result['skipped']['no_rate']);
        $this->assertSame(1, $result['skipped']['support']);
    }

    public function test_presence_minimum_hours_holidays_and_paid_dates(): void
    {
        $result = $this->calculate([
            $this->entry('2026-12-01', ['presence' => 'wfh']),
            $this->entry('2026-12-02', ['minutes' => 60]),
            $this->entry('2026-12-03'),
            $this->entry('2026-12-04'),
            $this->entry('2026-12-05'),
        ], ['ts_paid_presence' => 'onsite', 'ts_min_hours' => 4, 'ts_count_non_working' => false], ['1|2026-12-03' => true]);

        $this->assertSame(1, $result['groups'][0]['days']);
        $this->assertSame('2026-12-04', $result['groups'][0]['from']);
        foreach (['presence', 'short_day', 'date_paid', 'non_working'] as $reason) {
            $this->assertSame(1, $result['skipped'][$reason], $reason);
        }
    }

    public function test_two_short_entries_on_one_date_add_up(): void
    {
        $result = $this->calculate([
            $this->entry('2026-12-01', ['minutes' => 120]),
            $this->entry('2026-12-01', ['minutes' => 120]),
        ], ['ts_min_hours' => 4]);

        $this->assertSame(1, $result['groups'][0]['days']);
    }
}
