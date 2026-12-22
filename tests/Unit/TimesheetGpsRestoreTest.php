<?php

namespace Tests\Unit;

use App\Models\Timesheet;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Titik GPS yang dihapus reviewer disimpan supaya bisa dikembalikan (Undo). */
class TimesheetGpsRestoreTest extends TestCase
{
    public function test_migration_adds_gps_original_and_can_be_reverted(): void
    {
        Schema::create('timesheets', function ($t) {
            $t->id();
            $t->text('gps_address')->nullable();
        });
        $migration = require base_path('database/migrations/2026_12_22_000002_add_gps_original_to_timesheets.php');

        $migration->up();
        $this->assertTrue(Schema::hasColumn('timesheets', 'gps_original'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('timesheets', 'gps_original'));
        Schema::drop('timesheets');
    }

    public function test_the_model_keeps_the_removed_gps_point_as_an_array(): void
    {
        $ts = new Timesheet();
        $ts->fill(['gps_original' => ['latitude' => -6.2, 'longitude' => 106.8, 'address' => 'Jakarta Selatan']]);

        $this->assertSame(-6.2, $ts->gps_original['latitude']);
        $this->assertSame('Jakarta Selatan', $ts->gps_original['address']);
    }
}
