<?php

namespace Tests\Unit;

use App\Exports\BusinessPartnerExport;
use App\Models\Customer;
use App\Models\Employee;
use App\Support\ExportColumns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Export Master Business Partner. Berjalan di SQLite in-memory (lihat phpunit.xml). */
class BusinessPartnerExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'customer' => ['customer_id', ['customer_code', 'type', 'email', 'domain', 'is_active', 'parent_customer_id', 'customer_group_id']],
            'customer_basic_data' => ['basic_data_id', ['customer_id', 'name_1', 'name_2', 'customer_group', 'customer_category', 'industry_sector', 'ec_account_executive', 'block', 'deletion_flag']],
            'customer_address' => ['address_id', ['customer_id', 'address_type', 'city']],
            'customer_bank' => ['bank_id', ['customer_id', 'bank_name', 'account_number', 'account_holder']],
        ];
        foreach ($tables as $name => [$key, $columns]) {
            Schema::create($name, function ($t) use ($key, $columns) {
                $t->id($key);
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }

        $this->partner(1, 'ACME', 'Customer', 'Acme', '2026-01-01');
        $this->partner(2, 'VEND', 'Vendor', 'Vendo', '2026-02-01');
        DB::table('customer_address')->insert(['customer_id' => 1, 'city' => 'Bandung']);
        DB::table('customer_bank')->insert(['customer_id' => 1, 'bank_name' => 'BNI', 'account_number' => '0012345678901234567', 'account_holder' => '=1+1']);
    }

    private function partner(int $id, string $code, string $type, string $name, string $created): void
    {
        DB::table('customer')->insert(['customer_id' => $id, 'customer_code' => $code, 'type' => $type, 'created_at' => $created]);
        DB::table('customer_basic_data')->insert(['customer_id' => $id, 'name_1' => $name, 'block' => 0, 'deletion_flag' => 0]);
    }

    private function export(array $columns, array $filters = []): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $partners = Customer::query()->listFilters($filters)->get();
        $path = tempnam(sys_get_temp_dir(), 'bp') . '.xlsx';
        file_put_contents($path, Excel::raw(new BusinessPartnerExport($partners, $columns), ExcelWriter::XLSX));

        return IOFactory::load($path);
    }

    private function rows(\PhpOffice\PhpSpreadsheet\Spreadsheet $book, string $sheet): array
    {
        return $book->getSheetByName($sheet)->toArray(null, false, false, false);
    }

    public function test_only_sheets_with_chosen_columns_are_written(): void
    {
        $book = $this->export(['Business Partner: Company Name', 'Business Partner: Primary City']);

        $this->assertSame(['Business Partner'], $book->getSheetNames());
        $this->assertSame(
            [['Company Name', 'Primary City'], ['Vendo', null], ['Acme', 'Bandung']],
            $this->rows($book, 'Business Partner')
        );
    }

    public function test_related_sheet_has_key_columns_and_keeps_text_as_text(): void
    {
        $book = $this->export(['Bank Account: Account Number', 'Bank Account: Account Holder']);

        $this->assertSame(['Bank Account'], $book->getSheetNames());
        $this->assertSame([
            ['Customer Code', 'Company Name', 'Account Number', 'Account Holder'],
            ['ACME', 'Acme', '0012345678901234567', '=1+1'],
        ], $this->rows($book, 'Bank Account'));
        $this->assertSame('s', $book->getSheetByName('Bank Account')->getCell('D2')->getDataType(), 'bukan rumus');
    }

    public function test_list_filters_apply_to_the_export(): void
    {
        $book = $this->export(['Business Partner: Customer Code'], ['type' => 'Vendor']);

        $this->assertSame([['Customer Code'], ['VEND']], $this->rows($book, 'Business Partner'));
    }

    public function test_tab_columns_need_the_view_permission_of_that_tab(): void
    {
        $this->assertSame(['address'], BusinessPartnerExport::allowedSections($this->viewer('customer.section.address.view')));
        $this->assertSame([], BusinessPartnerExport::allowedSections(null));

        $none = BusinessPartnerExport::catalog([]);
        $this->assertContains('Business Partner: Company Name', $none);
        $this->assertNotContains('Business Partner: Primary City', $none);
        $this->assertSame([], preg_grep('/^(Address|Contact|Identification|Bank Account): /', $none));

        $address = ExportColumns::catalogFor('business_partner', $this->viewer('customer.section.address.view'));
        $this->assertContains('Address: City', $address);
        $this->assertContains('Business Partner: Primary City', $address);
        $this->assertSame([], preg_grep('/^Bank Account: /', $address));
    }

    public function test_export_route_needs_the_export_permission(): void
    {
        $route = Route::getRoutes()->getByName('master.customer.export');

        $this->assertContains('menu:master.customer.export', $route->gatherMiddleware());
        $this->assertSame($route, Route::getRoutes()->match(\Illuminate\Http\Request::create('/master/customer/export')));
    }

    private function viewer(string $slug): Employee
    {
        $viewer = $this->createMock(Employee::class);
        $viewer->method('canAccessMenu')->willReturnCallback(fn (string $asked) => $asked === $slug);

        return $viewer;
    }
}
