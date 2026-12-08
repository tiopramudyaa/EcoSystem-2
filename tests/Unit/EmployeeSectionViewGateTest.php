<?php

namespace Tests\Unit;

use App\Http\Middleware\CheckEmployeeSectionAccess;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * GET data section karyawan (gaji, rekening, identitas, keluarga, alamat, lampiran,
 * kontrak) dulu hanya butuh login: karyawan mana pun bisa membaca data orang lain
 * dengan menebak id. Sekarang gate `view` berlaku. Hanya membaca tabel employee_basic_data (dibuat kosong di setUp).
 */
class EmployeeSectionViewGateTest extends TestCase
{
    private const SELF = 10;
    private const OTHER = 42;

    protected function setUp(): void
    {
        parent::setUp();

        // Jenis karyawan target dibaca dari employee_basic_data (tabel kosong = semua target Internal).
        Schema::dropIfExists('employee_basic_data');
        Schema::create('employee_basic_data', function ($t) {
            $t->unsignedBigInteger('employee_id');
            $t->string('employee_type')->nullable();
        });
    }

    private function statusFor(string $section, string $ability, int $targetId, array $slugs): int
    {
        Cache::put('perm_slugs_' . self::SELF, $slugs, 60);
        session()->put('user', ['id' => self::SELF, 'type' => 'employee']);

        $request = Request::create("/api/employees/{$targetId}/{$section}", 'GET');
        $request->headers->set('Accept', 'application/json');
        $route = new LaravelRoute('GET', '/api/employees/{employeeId}/' . $section, []);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        $response = (new CheckEmployeeSectionAccess())->handle(
            $request,
            fn () => response()->json(['ok' => true]),
            $section,
            $ability
        );

        return $response->getStatusCode();
    }

    public function test_reading_another_employee_without_any_permission_is_forbidden(): void
    {
        $this->assertSame(403, $this->statusFor('payment', 'view', self::OTHER, []));
        $this->assertSame(403, $this->statusFor('payment', 'view', self::OTHER, ['my-profile.section.payment.view']));
    }

    public function test_reading_another_employee_with_the_section_view_slug_passes(): void
    {
        $this->assertSame(200, $this->statusFor('payment', 'view', self::OTHER, ['employee.section.payment.view']));
    }

    public function test_holders_of_the_management_list_page_can_still_read_it(): void
    {
        // Halaman Management > Employee > Bank memuat data semua karyawan lewat endpoint ini.
        $this->assertSame(200, $this->statusFor('bank', 'view', self::OTHER, ['management.employee.bank']));
    }

    public function test_management_page_permission_does_not_grant_write(): void
    {
        $this->assertSame(403, $this->statusFor('bank', 'update', self::OTHER, ['management.employee.bank']));
    }

    public function test_management_page_of_another_section_does_not_help(): void
    {
        $this->assertSame(403, $this->statusFor('payment', 'view', self::OTHER, ['management.employee.bank']));
    }

    public function test_reading_own_data_uses_the_my_profile_slug(): void
    {
        $this->assertSame(200, $this->statusFor('payment', 'view', self::SELF, ['my-profile.section.payment.view']));
        $this->assertSame(403, $this->statusFor('payment', 'view', self::SELF, ['employee.section.payment.view']));
    }

    public function test_management_page_permission_does_not_open_own_profile_section(): void
    {
        $this->assertSame(403, $this->statusFor('bank', 'view', self::SELF, ['management.employee.bank']));
    }

    public function test_underscore_section_key_maps_to_the_dashed_management_slug(): void
    {
        $this->assertSame(200, $this->statusFor('basic_data', 'view', self::OTHER, ['management.employee.basic-data']));
    }

    public function test_every_sensitive_section_get_route_is_gated(): void
    {
        $sections = ['addresses' => 'address', 'identifications' => 'identification', 'family' => 'family',
            'contract' => 'contract', 'bank' => 'bank', 'payment' => 'payment', 'attachments' => 'attachment'];

        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! in_array('GET', $route->methods(), true)
                || ! preg_match('#^api/employees/\{employeeId\}/(addresses|identifications|family|contract|bank|payment|attachments)(/|$)#', $route->uri(), $m)) {
                continue;
            }

            $expected = 'employee.section:' . $sections[$m[1]] . ',view';
            $this->assertContains($expected, $route->gatherMiddleware(), "GET {$route->uri()} belum dikunci");
            $checked++;
        }

        // 2 + 2 + 3 + 2 + 2 + 2 + 1 route GET.
        $this->assertSame(14, $checked);
    }
}
