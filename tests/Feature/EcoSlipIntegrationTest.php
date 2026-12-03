<?php

namespace Tests\Feature;

use App\Enums\RoleId;
use App\Http\Controllers\EcoSlipActualAttendanceController;
use App\Http\Controllers\EcoSlipEmployeeController;
use App\Models\AppConfig;
use App\Support\EcoSlipIntegration;
use App\Support\EcoSlipWebhook;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class EcoSlipIntegrationTest extends TestCase
{
    private const API = '/api/external/ecoslip/v1/';
    private const TOKEN = 'test-internal-timesheets-token';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'services.ecoslip_internal_timesheets.token' => self::TOKEN,
        ]);
        DB::statement('CREATE TABLE app_configs (id INTEGER PRIMARY KEY, "key" TEXT UNIQUE, value TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_11_30_000001_create_ecoslip_outbox.php'))->up();
        $this->travelTo(now()->setDate(2026, 11, 29)->startOfDay());
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee (employee_id INTEGER, is_active INTEGER);
            CREATE TABLE employee_basic_data (employee_id INTEGER, employee_group TEXT, block INTEGER, deletion_flag INTEGER);
            CREATE TABLE timesheets (id INTEGER PRIMARY KEY, employee_id INTEGER, date TEXT, activity_date TEXT,
                delivery_projects_id INTEGER, is_non_project INTEGER, duration_minutes INTEGER, description TEXT,
                approved_at TEXT, status TEXT, deleted_at TEXT);
            INSERT INTO employee VALUES (42, 1), (43, 1), (44, 0);
            INSERT INTO employee_basic_data VALUES (42, 'INTERNAL', 0, 0), (43, 'EXTERNAL', 0, 0), (44, 'INTERNAL', 0, 0);
            INSERT INTO timesheets VALUES
                (1, 42, '2026-12-01', '2026-11-29', 7, 0, 120, 'Project work', '2026-11-29 12:00:00', 'approved', NULL),
                (2, 42, '2026-11-29', NULL, 7, 1, 0, 'Internal work', NULL, 'approved', NULL),
                (3, 42, '2026-11-29', NULL, NULL, 1, 45, 'Draft', NULL, 'draft', NULL),
                (4, 43, '2026-11-29', NULL, 8, 0, 15, 'External', '2026-11-29 12:00:00', 'approved', NULL),
                (5, 42, '2026-11-29', NULL, 8, 0, 60, 'Deleted', '2026-11-29 12:00:00', 'approved', '2026-11-29'),
                (6, 44, '2026-11-29', NULL, 8, 0, 60, 'Inactive', '2026-11-29 12:00:00', 'approved', NULL);
            SQL);
    }

    public function test_internal_timesheet_dedicated_token_and_snapshot_follow_approval(): void
    {
        $url = self::API.'internal-timesheets?entity=ECLECTIC&month=2026-11';
        $this->getJson($url)->assertUnauthorized();
        $this->withToken('wrong')->getJson($url)->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson(self::API.'connection?dataset=internal-timesheets')
            ->assertOk()->assertExactJson(['dataset' => 'internal-timesheets']);

        $this->getJson($url)->assertOk()->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.id', '1')->assertJsonPath('rows.0.projectId', '7')
            ->assertJsonPath('rows.0.date', '2026-11-29')->assertJsonPath('rows.1.projectId', null)
            ->assertJsonPath('rows.1.id', '2')->assertJsonPath('rows.1.approvedAt', null);

        AppConfig::setJson(EcoSlipIntegration::KEY, [
            'credentials' => ['internal-timesheets' => Crypt::encryptString('replacement-token')],
        ]);
        DB::table('timesheets')->where('id', 1)->update(['status' => 'rejected']);
        $this->getJson($url)->assertUnauthorized();
        $this->withToken('replacement-token')->getJson($url)->assertOk()
            ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', '2');
    }

    public function test_only_ec_administrators_can_edit_settings(): void
    {
        $this->withoutMiddleware();
        $url = '/settings/ecoslip-integration';
        $this->withSession(['user' => ['role_ids' => []]])->post($url)->assertForbidden();
        $this->withSession(['user' => ['role_ids' => [RoleId::EC_ADMINISTRATOR->value]]])
            ->post($url, ['ecoslip_origin' => 'http://localhost'])
            ->assertSessionHasErrors('ecoslip_origin');
    }

    public function test_disabled_dataset_is_refused_to_valid_callers_only(): void
    {
        AppConfig::setJson(EcoSlipIntegration::KEY, ['datasets' => ['internal-timesheets' => false]]);
        $url = self::API.'internal-timesheets?entity=ECLECTIC&month=2026-11';

        $this->getJson($url)->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson($url)->assertForbidden()
            ->assertJsonPath('message', 'This dataset is turned off in HCM.');
        $this->withToken(self::TOKEN)->getJson(self::API.'connection?dataset=internal-timesheets')->assertForbidden();
    }

    public function test_datasets_are_shared_unless_switched_off(): void
    {
        $this->assertSame(
            ['employees' => true, 'attendance' => true, 'internal-timesheets' => true],
            EcoSlipIntegration::datasetStates(),
        );
        AppConfig::setJson(EcoSlipIntegration::KEY, ['datasets' => ['attendance' => false]]);
        $this->assertFalse(EcoSlipIntegration::datasetEnabled('attendance'));
        $this->assertTrue(EcoSlipIntegration::datasetEnabled('employees'));
    }

    public function test_scheduler_skips_disabled_datasets(): void
    {
        AppConfig::setJson(EcoSlipIntegration::KEY, [
            'enabled' => true, 'revision' => 'e6d202fc-76f4-4220-a60a-eeace864af1a',
            'datasets' => ['employees' => false, 'attendance' => false],
        ]);
        $this->mock(EcoSlipEmployeeController::class)->shouldNotReceive('snapshot');
        $this->mock(EcoSlipActualAttendanceController::class)->shouldNotReceive('monthlySnapshot');
        $sender = Mockery::mock(EcoSlipWebhook::class);
        $sender->shouldReceive('send')->andReturnNull();
        $this->instance(EcoSlipWebhook::class, $sender);

        $this->artisan('ecoslip:sync-webhook')->assertSuccessful();
        $this->assertSame(['internal-timesheets'], DB::table('ecoslip_outbox')->distinct()->pluck('dataset')->all());
    }

    public function test_scheduler_retries_same_event_and_detects_changed_snapshot(): void
    {
        AppConfig::setJson(EcoSlipIntegration::KEY, [
            'enabled' => true, 'revision' => 'e6d202fc-76f4-4220-a60a-eeace864af1a',
        ]);

        $this->mock(EcoSlipEmployeeController::class)
            ->shouldReceive('snapshot')->andReturn(response()->json(['employees' => []]));
        $this->mock(EcoSlipActualAttendanceController::class)
            ->shouldReceive('monthlySnapshot')->andReturn(response()->json(['rows' => []]));

        $sender = Mockery::mock(EcoSlipWebhook::class);
        $failedId = null;
        $sender->shouldReceive('send')->andReturnUsing(static function ($settings, $dataset, $month, $id) use (&$failedId) {
            if ($failedId === null) {
                $failedId = $id;
                throw new RuntimeException('EcoSlip is temporarily unavailable.');
            }
        });
        $this->instance(EcoSlipWebhook::class, $sender);

        $this->artisan('ecoslip:sync-webhook')->assertSuccessful();
        $this->assertDatabaseCount('ecoslip_outbox', 5);
        $this->assertDatabaseHas('ecoslip_outbox', ['event_id' => $failedId, 'attempts' => 1, 'finished_at' => null]);

        $this->travel(5)->minutes();
        $this->artisan('ecoslip:sync-webhook')->assertSuccessful();
        $this->assertDatabaseCount('ecoslip_outbox', 5);
        $this->assertDatabaseHas('ecoslip_outbox', ['event_id' => $failedId, 'attempts' => 2, 'error' => null]);

        DB::table('timesheets')->where('id', 1)->update(['status' => 'rejected']);
        $this->travel(5)->minutes();
        $this->artisan('ecoslip:sync-webhook')->assertSuccessful();
        $this->assertDatabaseCount('ecoslip_outbox', 6);
        $this->assertDatabaseHas('ecoslip_outbox', ['dataset' => 'internal-timesheets', 'month' => '2026-11', 'attempts' => 1]);
    }
}
