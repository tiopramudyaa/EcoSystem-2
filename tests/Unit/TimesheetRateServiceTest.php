<?php

namespace Tests\Unit;

use App\Models\Grade;
use App\Models\TimesheetRateType;
use App\Services\TimesheetRateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class TimesheetRateServiceTest extends TestCase
{
    private TimesheetRateService $svc;

    protected function setUp(): void
    {
        parent::setUp();

        // SQLite in-memory (phpunit.xml): hanya tabel yang dibutuhkan. Tabel rate dibuat dari migrasi aslinya.
        Schema::create('grades', function ($t) {
            $t->id();
            $t->string('name');
            $t->decimal('md_price', 12, 2)->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        foreach (['Management Trainee', 'Junior Consultant', 'Associate Consultant', 'Middle Consultant', 'Senior Consultant', 'Principal Consultant', 'Expert Consultant'] as $i => $name) {
            DB::table('grades')->insert(['name' => $name, 'sort_order' => $i + 1, 'is_active' => true]);
        }
        (require base_path('database/migrations/2026_12_23_000001_create_timesheet_rate_tables.php'))->up();

        $this->svc = new TimesheetRateService();
    }

    private function typeId(string $name): int
    {
        return (int) TimesheetRateType::where('name', $name)->value('id');
    }

    private function gradeId(string $name): int
    {
        return (int) Grade::where('name', $name)->value('id');
    }

    public function test_seed_matches_the_excel_matrix_and_hides_overtime(): void
    {
        $this->assertCount(13, $this->svc->types());
        $this->assertSame(
            30.0,
            $this->svc->rateFor($this->typeId('Project Onsite Jawa'), $this->gradeId('Senior Consultant'), '2026-12-25')
        );
        $this->assertSame(
            25.0,
            $this->svc->rateFor($this->typeId('Role Project (Project Manager)'), $this->gradeId('Principal Consultant'), '2026-12-25')
        );
        // Expert tidak ada di contoh Excel: kosong, bukan nol.
        $this->assertNull($this->svc->rateFor($this->typeId('Project Remote'), $this->gradeId('Expert Consultant'), '2026-12-25'));
        $this->assertFalse((bool) TimesheetRateType::where('unit', 'hour')->value('is_selectable'));
    }

    public function test_rate_is_null_without_grade_or_before_first_version(): void
    {
        $type = $this->typeId('Project Remote');
        $this->assertNull($this->svc->rateFor($type, null, '2026-12-25'));
        $this->assertNull($this->svc->rateFor($type, $this->gradeId('Senior Consultant'), '2025-12-31'));
    }

    public function test_saving_creates_a_new_version_and_keeps_the_old_one(): void
    {
        $type = $this->typeId('Project Remote');
        $grade = $this->gradeId('Senior Consultant');
        $matrix = $this->svc->matrix($this->svc->versions()->first());
        $cells = [];
        foreach ($matrix as $t => $byGrade) {
            foreach ($byGrade as $g => $amount) {
                $cells[$t][$g] = $amount;
            }
        }
        $cells[$type][$grade] = '20,5';

        $version = $this->svc->saveVersion($cells, '2027-01-21', 'Naik', null);

        $this->assertSame(2, $this->svc->versions()->count());
        $this->assertSame(20.5, $this->svc->rateFor($type, $grade, '2027-01-21'));
        $this->assertSame(15.0, $this->svc->rateFor($type, $grade, '2027-01-20'), 'versi lama tetap berlaku sebelum tanggal berlaku');
        $this->assertSame($version->id, $this->svc->versionFor('2027-02-01')->id);
    }

    public function test_rejects_duplicate_date_no_change_and_bad_numbers(): void
    {
        $type = $this->typeId('Project Remote');
        $grade = $this->gradeId('Senior Consultant');
        $same = [];
        foreach ($this->svc->matrix($this->svc->versions()->first()) as $t => $byGrade) {
            foreach ($byGrade as $g => $amount) {
                $same[$t][$g] = $amount;
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->svc->saveVersion($same, '2027-01-21', null, null); // tidak ada perubahan
    }

    public function test_rejects_negative_and_existing_date(): void
    {
        $type = $this->typeId('Project Remote');
        $grade = $this->gradeId('Senior Consultant');

        try {
            $this->svc->saveVersion([$type => [$grade => '-1']], '2027-01-21', null, null);
            $this->fail('nilai negatif harus ditolak');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('number', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->svc->saveVersion([$type => [$grade => '5']], '2026-01-01', null, null); // tanggal sudah dipakai versi awal
    }

    public function test_empty_cells_stay_empty_not_zero(): void
    {
        $type = $this->typeId('Project Remote');
        $grade = $this->gradeId('Junior Consultant');
        $this->svc->saveVersion([$type => [$grade => '']], '2027-02-21', null, null);

        $this->assertNull($this->svc->rateFor($type, $grade, '2027-02-21'));
    }
}
