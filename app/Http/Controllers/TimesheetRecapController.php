<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Exports\TimesheetRecapExport;
use App\Models\TimesheetRateType;
use App\Services\TimesheetFormService;
use App\Services\TimesheetRateService;
use App\Services\TimesheetRecapService;
use App\Services\TimesheetRecapSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use App\Support\SessionUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reporting > Timesheet Recap: tab Recap (timesheet project Approved per periode) dan tab Master Rate.
 *
 * Izin (Menu Access):
 *   reporting.timesheet-recap         membuka menu
 *   reporting.timesheet-recap.rates   melihat dan mengubah tab Master Rate
 *   reporting.timesheet-recap.edit    memilih atau mengubah Type pada tab Recap
 *   reporting.timesheet-recap.export  preview, print, dan export (Excel, PDF)
 *   reporting.timesheet-recap.settings satuan rate dan penanda tangan Approved by
 */
class TimesheetRecapController extends Controller
{
    use ChecksMenuAccess;

    /** Kolom yang bisa dipilih di export, urut seperti di tabel. Kolom No selalu ada. */
    public const COLUMNS = [
        'Name' => 'name', 'ECI' => 'eci', 'Grading' => 'grade', 'Project' => 'project', 'Presence' => 'presence',
        'Days' => 'days', 'Type' => 'type', 'Rate' => 'rate', 'Total' => 'total',
    ];

    public function __construct(private TimesheetRateService $rates, private TimesheetRecapService $recap)
    {
    }

    public function index(Request $request)
    {
        $canRates = $this->menuAllowed('reporting.timesheet-recap.rates');
        $tab = $request->query('tab', 'recap');
        if ($tab === 'rates' && !$canRates) {
            $tab = 'recap';
        }

        $canSettings = $this->menuAllowed('reporting.timesheet-recap.settings');
        $data = [
            'tab' => $tab, 'canRates' => $canRates, 'canSettings' => $canSettings,
            'canExport' => $this->menuAllowed('reporting.timesheet-recap.export'),
            'settings' => TimesheetRecapSettings::get(),
            'approverName' => TimesheetRecapSettings::approver()['name'],
            'employees' => $canSettings
                ? DB::table('employee_basic_data')->orderBy('first_name')->get(['employee_id', 'first_name', 'last_name'])
                    ->map(fn ($e) => ['id' => $e->employee_id, 'name' => TimesheetFormService::personName($e->first_name, $e->last_name)])
                    ->filter(fn ($e) => $e['name'] !== '')->values()
                : collect(),
        ];

        if ($tab === 'recap') {
            $periods = TimesheetFormService::periodOptions();
            $period = $request->query('period', sprintf('%04d-%02d', $periods[0]['year'], $periods[0]['month']));
            if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $period, $m)) {
                $period = sprintf('%04d-%02d', $periods[0]['year'], $periods[0]['month']);
                preg_match('/^(\d{4})-(\d{2})$/', $period, $m);
            }
            $filters = [
                'project_id' => (int) $request->query('project_id'),
                'grade_id'   => (string) $request->query('grade_id', ''),
                'type'       => (string) $request->query('type', ''),
                'q'          => (string) $request->query('q', ''),
            ];
            $rows = $this->recap->rows((int) $m[1], (int) $m[2], $filters);
            $data += [
                'periods'    => $periods,
                'period'     => $period,
                'filters'    => $filters,
                'rows'       => $rows,
                'projects'   => DB::table('delivery_projects')->orderBy('name')->get(['id', 'name']),
                'gradeList'  => $this->rates->grades(),
                'typeList'   => TimesheetRateType::query()->where('is_selectable', true)->orderBy('sort_order')->get(),
                'canEdit'    => $this->menuAllowed('reporting.timesheet-recap.edit'),
                'exportQuery' => array_filter(['period' => $period, 'project_id' => $filters['project_id'] ?: null, 'grade_id' => $filters['grade_id'] ?: null, 'type' => $filters['type'] ?: null, 'q' => $filters['q'] ?: null], fn ($v) => $v !== null),
                'grandTotal' => $rows->sum(fn ($r) => $r['total'] ?? 0),
            ];

            if ($request->ajax()) {
                return view('reporting.partials.timesheet-recap-results', $data);
            }
        }

        if ($canRates) {
            $versions = $this->rates->versions();
            $selected = $versions->firstWhere('id', (int) $request->query('version')) ?? $versions->first();
            $data += [
                'grades'   => $this->rates->grades(),
                'types'    => $this->rates->types(),
                'versions' => $versions,
                'selected' => $selected,
                'matrix'   => $this->rates->matrix($selected),
                'isLatest' => $selected && $versions->first() && $selected->id === $versions->first()->id,
                'currentVersionId' => $this->rates->versionFor(now())?->id,
            ];
        }

        return view('reporting.timesheet-recap', $data);
    }

    public function saveRates(Request $request)
    {
        abort_unless($this->menuAllowed('reporting.timesheet-recap.rates'), 403);

        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'note'           => ['nullable', 'string', 'max:255'],
            'cells'          => ['nullable', 'array'],
        ]);

        $user = SessionUser::fromSession(session('user'));
        try {
            $version = $this->rates->saveVersion($data['cells'] ?? [], $data['effective_from'], $data['note'] ?? null, $user?->id);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('reporting.timesheet-recap', ['tab' => 'rates'])
                ->withInput()
                ->with('rate_error', $e->getMessage());
        }

        return redirect()->route('reporting.timesheet-recap', ['tab' => 'rates', 'version' => $version->id])
            ->with('rate_status', 'New rate version saved. It takes effect on ' . $version->effective_from->format('d M Y') . '. Older versions are kept.');
    }

    public function setType(Request $request)
    {
        abort_unless($this->menuAllowed('reporting.timesheet-recap.edit'), 403);

        $d = $request->validate([
            'period'      => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'employee_id' => ['required', 'integer'],
            'project_id'  => ['required', 'integer'],
            'presence'    => ['nullable', 'string', 'max:20'],
            'type_id'     => ['nullable', 'integer'],
        ]);

        $user = SessionUser::fromSession(session('user'));
        try {
            $this->recap->setType($d['period'], (int) $d['employee_id'], (int) $d['project_id'], (string) ($d['presence'] ?? ''), $d['type_id'] ?? null, $user?->id);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        [$y, $mo] = array_map('intval', explode('-', $d['period']));
        $row = $this->recap->rows($y, $mo, ['project_id' => (int) $d['project_id']])
            ->firstWhere('key', $d['employee_id'] . '|' . $d['project_id'] . '|' . ($d['presence'] ?? ''));

        return response()->json(['success' => true, 'row' => $row]);
    }

    public function saveSettings(Request $request)
    {
        abort_unless($this->menuAllowed('reporting.timesheet-recap.settings'), 403);

        $d = $request->validate([
            'currency_symbol'         => ['nullable', 'string', 'max:10'],
            'multiplier'              => ['required', 'integer', 'min:1', 'max:1000000'],
            'decimals'                => ['required', 'integer', 'min:0', 'max:2'],
            'approved_by_employee_id' => ['nullable', 'integer', 'exists:employee,employee_id'],
            'approved_by_title'       => ['nullable', 'string', 'max:60'],
        ]);
        TimesheetRecapSettings::save($d);

        $params = $request->input('back_tab') === 'rates'
            ? ['tab' => 'rates']
            : $request->only(['period', 'project_id', 'grade_id', 'type', 'q']);

        return redirect()->route('reporting.timesheet-recap', $params)
            ->with('rate_status', 'Settings saved.');
    }

    /** Preview (HTML), Print (halaman yang sama), PDF, dan Excel dengan kolom pilihan. */
    public function export(Request $request)
    {
        abort_unless($this->menuAllowed('reporting.timesheet-recap.export'), 403);

        $v = $request->validate([
            'format'      => ['required', 'in:preview,pdf,xlsx'],
            'period'      => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'project_id'  => ['nullable', 'integer'],
            'grade_id'    => ['nullable', 'string', 'max:10'],
            'type'        => ['nullable', 'string', 'max:10'],
            'q'           => ['nullable', 'string', 'max:100'],
            'cols'        => ['nullable', 'array'],
            'cols.*'      => ['string', 'in:' . implode(',', array_keys(self::COLUMNS))],
            'sign'        => ['nullable', 'boolean'],
            'autoprint'   => ['nullable', 'boolean'],
        ]);

        [$y, $m] = array_map('intval', explode('-', $v['period']));
        $rows = $this->recap->rows($y, $m, [
            'project_id' => (int) ($v['project_id'] ?? 0), 'grade_id' => (string) ($v['grade_id'] ?? ''),
            'type' => (string) ($v['type'] ?? ''), 'q' => (string) ($v['q'] ?? ''),
        ]);

        $cols = $v['cols'] ?? array_keys(self::COLUMNS);
        $cols = array_values(array_filter(array_keys(self::COLUMNS), fn ($c) => in_array($c, $cols, true)));
        if (!$cols) {
            $cols = array_keys(self::COLUMNS);
        }
        $settings = TimesheetRecapSettings::get();
        $body = $rows->map(function ($r) use ($cols, $settings) {
            $cell = fn ($c) => match ($c) {
                'Name' => $r['name'], 'ECI' => (string) $r['eci'], 'Grading' => (string) ($r['grade'] ?? ''),
                'Project' => $r['project'], 'Presence' => ucfirst($r['presence'] ?: '-'), 'Days' => (string) $r['days'],
                'Type' => (string) ($r['type'] ?? ''), 'Rate' => TimesheetRecapSettings::money($r['rate'], $settings),
                'Total' => TimesheetRecapSettings::money($r['total'], $settings),
            };

            return array_map($cell, $cols);
        })->all();

        $periodLabel = collect(TimesheetFormService::periodOptions())->firstWhere(fn ($p) => sprintf('%04d-%02d', $p['year'], $p['month']) === $v['period'])['label']
            ?? \Carbon\Carbon::create($y, $m, 1)->format('F Y');
        $data = [
            'periodLabel' => $periodLabel,
            'headings'    => $cols,
            'rows'        => $body,
            'showTotal'   => in_array('Total', $cols, true),
            'grandTotal'  => TimesheetRecapSettings::money((float) $rows->sum(fn ($r) => $r['total'] ?? 0), $settings),
            'sign'        => (bool) ($v['sign'] ?? true),
            'approver'    => TimesheetRecapSettings::approver($settings),
        ];
        $name = 'Timesheet-Recap-' . $v['period'];

        if ($v['format'] === 'xlsx') {
            $mult = (int) $settings['multiplier'];
            $dec = (int) $settings['decimals'];
            $amount = fn ($n) => $n === null ? null : round($n * $mult, $dec);
            $numeric = $rows->values()->map(function ($r, $i) use ($cols, $amount) {
                $cell = fn ($c) => match ($c) {
                    'Name' => $r['name'], 'ECI' => (string) $r['eci'], 'Grading' => (string) ($r['grade'] ?? ''),
                    'Project' => $r['project'], 'Presence' => ucfirst($r['presence'] ?: '-'), 'Days' => (int) $r['days'],
                    'Type' => (string) ($r['type'] ?? ''), 'Rate' => $amount($r['rate']), 'Total' => $amount($r['total']),
                };

                return array_merge([$i + 1], array_map($cell, $cols));
            })->all();
            $symbol = str_replace('"', '', (string) $settings['currency_symbol']);
            $format = ($symbol !== '' ? '"' . $symbol . '" ' : '') . '#,##0' . ($dec > 0 ? '.' . str_repeat('0', $dec) : '');
            $grand = in_array('Total', $cols, true) ? (float) $amount((float) $rows->sum(fn ($r) => $r['total'] ?? 0)) : null;

            return Excel::download(new TimesheetRecapExport(array_merge(['No'], $cols), $numeric, $format, $grand), $name . '.xlsx');
        }
        if ($v['format'] === 'pdf') {
            return Pdf::loadView('reporting.timesheet-recap-report', $data)->setPaper('a4', 'landscape')->download($name . '.pdf');
        }

        return view('reporting.timesheet-recap-report', $data + [
            'preview' => true,
            'autoprint' => (bool) ($v['autoprint'] ?? false),
            'pdfUrl'  => route('reporting.timesheet-recap.export', array_merge($request->query(), ['format' => 'pdf'])),
        ]);
    }
}
