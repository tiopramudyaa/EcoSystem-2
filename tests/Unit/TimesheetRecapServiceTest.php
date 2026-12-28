<?php

namespace Tests\Unit;

use App\Models\Grade;
use App\Models\TimesheetRateType;
use App\Services\TimesheetRateService;
use App\Services\TimesheetRecapService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Timesheet Recap: hanya entri Approved, Days = tanggal berbeda, Type manual yang terwarisi antar periode,
 * rate dari matriks versi yang berlaku. Berjalan di SQLite in-memory dengan tabel minimal.
 */
class TimesheetRecapServiceTest extends TestCase
{
    private TimesheetRecapService $svc;

    protected function setUp(): void
    {
        parent::setUp();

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
        Schema::create('employee', function ($t) {
            $t->id('employee_id');
            $t->string('eci')->nullable();
        });
        Schema::create('employee_basic_data', function ($t) {
            $t->id('basic_data_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        Schema::create('employee_qualification', function ($t) {
            $t->id('qualification_id');
            $t->unsignedBigInteger('employee_id');
            $t->string('qualification_type')->nullable();
            $t->string('qualification_level')->nullable();
        });
        Schema::create('employee_hr_profile', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('grade_id')->nullable();
        });
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('timesheets', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('delivery_projects_id')->nullable();
            $t->date('date');
            $t->string('presence')->nullable();
            $t->string('status')->default('draft');
            $t->timestamp('deleted_at')->nullable();
        });
        (require base_path('database/migrations/2026_12_23_000001_create_timesheet_rate_tables.php'))->up();
        Schema::create('timesheet_recap_types', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('delivery_project_id');
            $t->string('presence', 20)->default('');
            $t->char('period', 7);
            $t->unsignedBigInteger('rate_type_id');
            $t->unsignedBigInteger('grade_id')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });

        $senior = Grade::where('name', 'Senior Consultant')->value('id');
        DB::table('employee')->insert([['employee_id' => 1, 'eci' => 'E1'], ['employee_id' => 2, 'eci' => 'E2']]);
        DB::table('employee_basic_data')->insert([
            ['employee_id' => 1, 'first_name' => 'Sari', 'last_name' => 'Satu'],
            ['employee_id' => 2, 'first_name' => 'Tono', 'last_name' => 'Dua'],
        ]);
        DB::table('employee_hr_profile')->insert(['employee_id' => 1, 'grade_id' => $senior]); // karyawan 2 tanpa grade
        DB::table('delivery_projects')->insert([['id' => 10, 'name' => 'Proyek A'], ['id' => 11, 'name' => 'Proyek B']]);

        $this->svc = new TimesheetRecapService(new TimesheetRateService());
    }

    private function entry(int $emp, int $proj, string $date, string $presence, string $status = 'approved'): void
    {
        DB::table('timesheets')->insert(['employee_id' => $emp, 'delivery_projects_id' => $proj, 'date' => $date, 'presence' => $presence, 'status' => $status]);
    }

    private function typeId(string $name): int
    {
        return (int) TimesheetRateType::where('name', $name)->value('id');
    }

    public function test_counts_distinct_dates_of_approved_entries_only_within_the_21_to_20_period(): void
    {
        // Periode Januari 2027 = 21 Des 2026 s.d. 20 Jan 2027.
        $this->entry(1, 10, '2026-12-21', 'remote');
        $this->entry(1, 10, '2026-12-21', 'remote');            // tanggal sama, dihitung satu
        $this->entry(1, 10, '2027-01-20', 'remote');
        $this->entry(1, 10, '2027-01-21', 'remote');            // periode berikutnya
        $this->entry(1, 10, '2026-12-22', 'remote', 'submitted'); // belum approved
        $this->entry(1, 10, '2026-12-23', 'onsite');            // presence berbeda: baris sendiri

        $rows = $this->svc->rows(2027, 1);

        $this->assertCount(2, $rows);
        $this->assertSame(2, $rows->firstWhere('presence', 'remote')['days']);
        $this->assertSame(1, $rows->firstWhere('presence', 'onsite')['days']);
    }

    public function test_total_is_days_times_rate_and_missing_pieces_are_flagged_not_zero(): void
    {
        $this->entry(1, 10, '2027-01-05', 'onsite');
        $this->entry(1, 10, '2027-01-06', 'onsite');
        $this->entry(2, 10, '2027-01-05', 'remote'); // tanpa grade
        $type = $this->typeId('Project Onsite Jawa'); // Senior = 30

        $this->svc->setType('2027-01', 1, 10, 'onsite', $type, null);
        $this->svc->setType('2027-01', 2, 10, 'remote', $type, null);

        $rows = $this->svc->rows(2027, 1);
        $a = $rows->firstWhere('employee_id', 1);
        $b = $rows->firstWhere('employee_id', 2);

        $this->assertSame(30.0, $a['rate']);
        $this->assertSame(60.0, $a['total']);
        $this->assertNull($a['flag']);
        $this->assertNull($b['rate']);
        $this->assertNull($b['total']);
        $this->assertSame('no_grade', $b['flag']);
    }

    public function test_type_is_inherited_from_the_latest_earlier_period_and_can_be_overridden(): void
    {
        $this->entry(1, 10, '2026-12-10', 'remote'); // periode 2026-12
        $this->entry(1, 10, '2027-01-10', 'remote'); // periode 2027-01
        $this->entry(1, 11, '2027-01-10', 'remote'); // project baru
        $remote = $this->typeId('Project Remote');
        $onsite = $this->typeId('Project Onsite Jawa');

        $this->svc->setType('2026-12', 1, 10, 'remote', $remote, null);

        $jan = $this->svc->rows(2027, 1);
        $same = $jan->firstWhere('project_id', 10);
        $new = $jan->firstWhere('project_id', 11);
        $this->assertSame($remote, $same['type_id']);
        $this->assertTrue($same['inherited']);
        $this->assertSame('2026-12', $same['inherited_from']);
        $this->assertNull($new['type_id'], 'project baru dibiarkan kosong');
        $this->assertSame('no_type', $new['flag']);

        $this->svc->setType('2027-01', 1, 10, 'remote', $onsite, null);
        $again = $this->svc->rows(2027, 1)->firstWhere('project_id', 10);
        $this->assertSame($onsite, $again['type_id']);
        $this->assertFalse($again['inherited']);
        // Periode lama tidak ikut berubah.
        $this->assertSame($remote, $this->svc->rows(2026, 12)->firstWhere('project_id', 10)['type_id']);
    }

    public function test_inherited_type_is_dropped_when_the_grade_changed_since_it_was_chosen(): void
    {
        $this->entry(1, 10, '2026-12-10', 'remote');
        $this->entry(1, 10, '2027-01-10', 'remote');
        $remote = $this->typeId('Project Remote');

        $this->svc->setType('2026-12', 1, 10, 'remote', $remote, null); // grade saat itu: Senior
        $this->assertSame($remote, $this->svc->rows(2027, 1)->first()['type_id']);

        $principal = Grade::where('name', 'Principal Consultant')->value('id');
        DB::table('employee_hr_profile')->where('employee_id', 1)->update(['grade_id' => $principal]); // naik grade

        $jan = $this->svc->rows(2027, 1)->first();
        $this->assertNull($jan['type_id'], 'grade berubah, Type kosong lagi');
        $this->assertSame('2026-12', $this->svc->rows(2026, 12)->first()['inherited_from'] ?? '2026-12');
        $this->assertSame($remote, $this->svc->rows(2026, 12)->first()['type_id'], 'periode lama tidak berubah');

        // Pilihan di periode itu sendiri tetap berlaku.
        $this->svc->setType('2027-01', 1, 10, 'remote', $remote, null);
        $this->assertSame($remote, $this->svc->rows(2027, 1)->first()['type_id']);
    }

    public function test_overtime_type_cannot_be_chosen_and_clearing_removes_the_choice(): void
    {
        $this->entry(1, 10, '2027-01-10', 'remote');
        $overtime = (int) TimesheetRateType::where('unit', 'hour')->value('id');
        $remote = $this->typeId('Project Remote');

        try {
            $this->svc->setType('2027-01', 1, 10, 'remote', $overtime, null);
            $this->fail('tipe lembur belum boleh dipilih');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak dapat dipilih', $e->getMessage());
        }

        $this->svc->setType('2027-01', 1, 10, 'remote', $remote, null);
        $this->svc->setType('2027-01', 1, 10, 'remote', null, null);
        $this->assertNull($this->svc->rows(2027, 1)->first()['type_id']);
    }

    public function test_filters_by_grade_and_type(): void
    {
        $this->entry(1, 10, '2027-01-10', 'remote');
        $this->entry(2, 10, '2027-01-10', 'remote');
        $this->svc->setType('2027-01', 1, 10, 'remote', $this->typeId('Project Remote'), null);

        $this->assertCount(1, $this->svc->rows(2027, 1, ['grade_id' => 'none']));
        $this->assertSame(2, $this->svc->rows(2027, 1, ['grade_id' => 'none'])->first()['employee_id']);
        $this->assertCount(1, $this->svc->rows(2027, 1, ['type' => 'none']));
        $this->assertCount(1, $this->svc->rows(2027, 1, ['type' => (string) $this->typeId('Project Remote')]));
    }

    public function test_grade_falls_back_to_the_highest_certification_level_when_hr_profile_is_empty(): void
    {
        foreach ([['Certification', 'Junior'], ['Certification', 'Senior'], ['Certification', 'Trainee'], ['Other', 'Expert']] as [$type, $level]) {
            DB::table('employee_qualification')->insert(['employee_id' => 7, 'qualification_type' => $type, 'qualification_level' => $level]);
        }
        DB::table('employee_qualification')->insert(['employee_id' => 8, 'qualification_type' => 'Certification', 'qualification_level' => 'Trainee']);

        $got = $this->svc->qualificationGrades([7, 8, 9]);

        $this->assertSame('Senior Consultant', $got[7][1]);
        $this->assertArrayNotHasKey(8, $got, 'A level that is not in the grade master must not be guessed.');
        $this->assertArrayNotHasKey(9, $got);
    }
}
