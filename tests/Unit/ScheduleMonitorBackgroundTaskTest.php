<?php

namespace Tests\Unit;

use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tugas runInBackground() harus dicatat saat benar-benar selesai, bukan saat diluncurkan. */
class ScheduleMonitorBackgroundTaskTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('scheduled_task_status', function (Blueprint $table) {
            $table->string('task_name')->primary();
            foreach (['last_started_at', 'last_finished_at', 'stale_notified_at', 'updated_at'] as $column) {
                $table->timestamp($column)->nullable();
            }
            $table->string('last_status')->nullable();
            $table->integer('last_exit_code')->nullable();
            $table->integer('last_duration_ms')->nullable();
            $table->text('last_error')->nullable();
            $table->integer('consecutive_failures')->default(0);
            $table->integer('total_runs')->default(0);
        });
        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task_name');
            $table->string('status');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->integer('exit_code')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function test_launching_a_background_task_records_nothing(): void
    {
        event(new ScheduledTaskFinished($this->task(), 0.01));

        $this->assertSame(0, DB::table('scheduled_task_status')->count());
        $this->assertSame(0, DB::table('scheduled_task_runs')->count());
    }

    public function test_the_background_result_is_recorded_as_success_or_failure(): void
    {
        $task = $this->task();

        $task->exitCode = 0;
        event(new ScheduledBackgroundTaskFinished($task));
        $this->assertSame('success', $this->row()->last_status);

        $task->exitCode = 1;
        event(new ScheduledBackgroundTaskFinished($task));
        $this->assertSame('failed', $this->row()->last_status);
        $this->assertSame(1, (int) $this->row()->consecutive_failures);
    }

    private function task()
    {
        return $this->app->make(Schedule::class)->command('inspire')->runInBackground()->name('background-probe');
    }

    private function row(): object
    {
        return DB::table('scheduled_task_status')->where('task_name', 'background-probe')->first();
    }
}
