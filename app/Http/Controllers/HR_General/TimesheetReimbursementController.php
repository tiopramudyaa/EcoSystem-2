<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Models\Reimbursement\ReimbursementSetting;
use App\Models\ReportingPeriod;
use App\Services\ObjectFund\FundService;
use App\Services\Reimbursement\ReimbursementService;
use App\Services\Reimbursement\TimesheetReimbursementService;
use Illuminate\Http\Request;

/** "Create RB" dari timesheet: preview lalu buat dokumen lewat jalur reimbursement yang sudah ada. */
class TimesheetReimbursementController extends Controller
{
    /** Pilihan entri disimpan di sesi agar halaman periksa bisa dimuat ulang dan dikembalikan saat gagal. */
    private const SELECTION = 'ts_rb_selection';

    public function store(Request $request, TimesheetReimbursementService $service, ReimbursementService $reimbursement)
    {
        abort_unless(ReimbursementSetting::supportsTimesheet(), 404);

        $settings = ReimbursementSetting::current();
        $data = $request->validate([
            'entry_ids'              => ['required', 'string', 'regex:/^\d+(,\d+)*$/'],
            'picks'                  => ['required', 'array', 'min:1'],
            'picks.*'                => ['string', 'max:100'],
            'branch_id'              => ['nullable', 'integer', 'exists:branches,id'],
            'supporting_url'         => [$settings->require_supporting_url ? 'required' : 'nullable', 'url', 'max:1000'],
            'fund_category'          => ['nullable', 'array'],
            'fund_category.*'        => ['nullable', 'string', 'max:60'],
            'over_allocation_reason' => ['nullable', 'string', 'max:500'],
            'step_signer'            => ['nullable', 'array'],
            'step_signer.*'          => ['nullable', 'integer'],
            'step_approver'          => ['nullable', 'array'],
            'step_approver.*'        => ['nullable', 'integer'],
            'confirm'                => ['accepted'],
        ], [
            'picks.required'   => 'Select at least one row.',
            'confirm.accepted' => 'Tick the confirmation before creating.',
        ]);

        $data['entries'] = $this->ids($data['entry_ids']);
        $result = $service->create($data, (int) session('user.id'));

        if (!$result['allowed']) {
            return back()->withInput()->with('error', $result['reason']);
        }

        session()->forget(self::SELECTION);

        return redirect()->route('general.reimbursement.from-timesheet')
            ->with('success', count($result['requests']) . ' reimbursement(s) created: ' . implode(', ', $result['requests']) . '.');
    }

    /** Langkah 1: daftar entri yang belum ditagih, disaring di layar. */
    public function index(TimesheetReimbursementService $service)
    {
        abort_unless(ReimbursementSetting::supportsTimesheet(), 404);

        $settings = ReimbursementSetting::current();
        $listing = $service->listing();

        return view('hr-general.reimbursement.from-timesheet', [
            'entries'   => $listing['entries'],
            'truncated' => $listing['truncated'],
            'selected'  => session(self::SELECTION, []),
            'periods'   => ReportingPeriod::recent(12),
            'rates'     => [
                'project'     => (float) $settings->ts_rate_project,
                'non_project' => (float) $settings->ts_rate_non_project,
                'office'      => (float) $settings->ts_rate_office,
            ],
        ]);
    }

    public function select(Request $request)
    {
        abort_unless(ReimbursementSetting::supportsTimesheet(), 404);

        $data = $request->validate(
            ['entry_ids' => ['required', 'string', 'regex:/^\d+(,\d+)*$/']],
            ['entry_ids.required' => 'Select at least one entry.']
        );
        $ids = $this->ids($data['entry_ids']);

        if (count($ids) > TimesheetReimbursementService::MAX_ENTRIES) {
            return back()->with('error', 'Select at most ' . TimesheetReimbursementService::MAX_ENTRIES . ' entries at a time.');
        }

        session()->put(self::SELECTION, $ids);

        return redirect()->route('general.reimbursement.from-timesheet.review');
    }

    /** Langkah 2: periksa hari, nominal, dan penerima, lalu buat. */
    public function review(TimesheetReimbursementService $service, ReimbursementService $reimbursement, FundService $funds)
    {
        abort_unless(ReimbursementSetting::supportsTimesheet(), 404);

        $ids = session(self::SELECTION, []);
        if ($ids === []) {
            return redirect()->route('general.reimbursement.from-timesheet');
        }

        $result = $service->preview($ids);
        $rows = $result['rows'];
        $objectMode = $reimbursement->objectMode();
        $needsBranch = $rows->contains(fn (array $r) => !$objectMode || !$r['project_id']);

        // Project yang dananya dibagi per kategori harus dipilih kategorinya, sama seperti New RB.
        $categories = $rows->filter(fn (array $r) => $objectMode && $r['project_id'])
            ->unique('project_id')
            ->map(fn (array $r) => [
                'project_id' => $r['project_id'],
                'label'      => $r['charged_to'],
                'names'      => $funds->requiredCategories('project', $r['project_id']),
            ])
            ->filter(fn (array $c) => $c['names'] !== [])
            ->values();

        return view('hr-general.reimbursement.from-timesheet-review', [
            'entryIds'    => implode(',', $ids),
            'result'      => $result,
            'categories'  => $categories,
            'needsBranch' => $needsBranch,
            'branches'    => $needsBranch ? $reimbursement->branchOptions() : collect(),
            'choosers'    => $rows->isEmpty() ? [] : $reimbursement->choosers(
                $rows->pluck('payee_id')->filter()->unique()->values()->all(),
                $rows->map(fn (array $r) => $objectMode && $r['project_id'] ? 'project' : 'branch')->unique()->values()->all()
            ),
            'settings'    => ReimbursementSetting::current(),
            'payeeMode'   => ReimbursementSetting::current()->ts_payee_mode,
        ]);
    }

    /** @return array<int, int> */
    private function ids(string $list): array
    {
        return array_values(array_unique(array_map('intval', explode(',', $list))));
    }
}
