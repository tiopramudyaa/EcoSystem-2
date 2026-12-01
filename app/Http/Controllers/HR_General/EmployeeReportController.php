<?php

namespace App\Http\Controllers\HR_General;

use App\Exports\EmployeeReportExport;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\EmployeeReport;
use App\Services\EmployeeReportDetails;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use PDOException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class EmployeeReportController extends Controller
{
    private const DATE_FILTERS = ['start_date', 'end_date', 'period_start', 'period_end'];
    private const PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function index(Request $request, EmployeeReport $report): Response
    {
        $validation = $this->filterValidation($request);
        $permissions = $this->permissions();
        $columns = $report->headings($permissions);

        try {
            $options = $report->options();
            if ($validation->fails()) {
                return response()->view('hr-general.employee-report.index', [
                    'columns' => $columns, 'options' => $options, 'filters' => ['scope' => 'current'],
                    'rows' => null, 'issues' => $validation->errors(),
                ], 422, self::PRIVATE_HEADERS);
            }

            $filters = $this->normalizeFilters($validation->validated());
            $rows = $report->rows($filters, $permissions);
        } catch (PDOException $exception) {
            return $this->unavailable($exception);
        }

        return response()->view('hr-general.employee-report.index', [
            'columns' => $columns,
            'options' => $options,
            'filters' => $filters,
            'rows' => $rows,
            'canExport' => $permissions[EmployeeReport::EXPORT],
            'currentCount' => $rows->where('scope', 'Current')->count(),
        ], 200, self::PRIVATE_HEADERS);
    }

    public function export(Request $request, EmployeeReport $report, EmployeeReportDetails $details): HttpResponse
    {
        $validation = $this->filterValidation($request);
        if ($validation->fails()) {
            return response('Filter laporan tidak valid. Buka kembali Laporan Karyawan dan periksa filter.', 422, self::PRIVATE_HEADERS);
        }

        $filters = $this->normalizeFilters($validation->validated());
        $employee = Employee::findOrFail(session('user.id'));
        $permissions = $this->permissions($employee);
        try {
            $rows = $report->rows($filters, $permissions, includeEmployeeDetails: true);
            $detailSheets = $details->sheets($rows, $employee);
        } catch (PDOException $exception) {
            return $this->unavailable($exception);
        }

        $filename = 'laporan_karyawan_'.now()->format('Ymd_His').'.xlsx';

        return Excel::download(
            new EmployeeReportExport($report->headings($permissions), $rows, $filters, $detailSheets),
            $filename,
            headers: self::PRIVATE_HEADERS,
        );
    }

    private function filterValidation(Request $request): \Illuminate\Contracts\Validation\Validator
    {
        $body = $request->isMethod('POST') ? ($request->isJson() ? $request->json()->all() : $request->post()) : [];
        $rules = [
            'scope' => ['nullable', Rule::in(array_keys(EmployeeReport::SCOPES))],
            'search' => ['nullable', 'string', 'max:150'],
            'month' => ['nullable', 'date_format:Y-m', 'regex:/\A[1-9]\d{3}-\d{2}\z/'],
            'location' => ['nullable', 'string', 'max:255'],
            'position_filter' => ['nullable', 'string', 'max:255'],
            'subunit' => ['nullable', 'array', 'list', 'max:200'],
            'subunit.*' => ['string', 'max:270', 'regex:/\A(?:division|department):[^\r\n]+\z/u'],
        ];
        foreach (self::DATE_FILTERS as $key) {
            $rules[$key] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'];
        }

        return Validator::make($body, $rules, [
            'date_format' => ':attribute harus berupa tanggal yang valid.',
            'after_or_equal' => ':attribute di luar rentang tanggal yang didukung.',
            'scope.in' => 'Pilih status karyawan yang tersedia.',
            'subunit.*.regex' => 'Pilih divisi atau departemen dari daftar.',
        ], [
            'month' => 'Bulan bergabung', 'start_date' => 'Tanggal bergabung dari', 'end_date' => 'Tanggal bergabung sampai',
            'period_start' => 'Masa kerja dari', 'period_end' => 'Masa kerja sampai',
        ]);
    }

    private function normalizeFilters(array $filters): array
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $filters['scope'] ??= 'current';
        foreach ([['start_date', 'end_date'], ['period_start', 'period_end']] as [$from, $to]) {
            if (isset($filters[$from], $filters[$to]) && $filters[$from] > $filters[$to]) {
                [$filters[$from], $filters[$to]] = [$filters[$to], $filters[$from]];
            }
        }

        return $filters;
    }

    private function permissions(?Employee $employee = null): array
    {
        $employee ??= Employee::findOrFail(session('user.id'));
        $permissions = [];
        foreach ([
            EmployeeReport::BASIC, EmployeeReport::ADDRESS, EmployeeReport::IDENTIFICATION, EmployeeReport::BANK,
            EmployeeReport::PROFILE, EmployeeReport::OFFBOARDING, EmployeeReport::EXPORT,
        ] as $slug) {
            $permissions[$slug] = $employee->canAccessMenu($slug);
        }

        return $permissions;
    }

    private function unavailable(PDOException $exception): Response
    {
        Log::warning('Unable to load HCM employee report.', ['database_code' => $exception->getCode()]);

        return response()->view('hr-general.employee-report.index', ['unavailable' => true], 503, self::PRIVATE_HEADERS);
    }
}
