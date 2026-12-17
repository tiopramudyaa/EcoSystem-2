<?php

namespace App\Http\Controllers\WebReport;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeHrProfile;
use App\Models\WebReport;
use App\Services\WebReport\WebReportHandling;
use App\Services\WebReport\WebReportIntake;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ManagementController extends Controller
{
    public function index(Request $request)
    {
        $employee = $this->employee();
        $canManageLapor = WebReport::canManageLapor($employee);
        $filters = $this->filters($request, $canManageLapor);
        $visible = WebReport::visibleToWebManager($canManageLapor);
        $query = $this->filtered(clone $visible, $filters);
        $requestedPageSize = $request->query('per_page');
        $perPage = in_array($requestedPageSize, ['10', '25', '50'], true) ? (int) $requestedPageSize : 25;

        if (!$this->inMemory($filters)) {
            $reports = $query->paginate($perPage)->withQueryString();
        } else {
            // Names and contacts are stored encrypted, so searching or sorting by them happens here, not in SQL.
            $page = LengthAwarePaginator::resolveCurrentPage();
            $all = $this->matching($query, $filters);
            $reports = (new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, ['path' => $request->url()]))->withQueryString();
        }

        return response()->view('admin.web-report.index', [
            'reports' => $reports,
            'filters' => $filters,
            'counts' => (clone $visible)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'overdue' => (clone $visible)->whereNotIn('status', WebReport::finalStatuses())->where('due_at', '<', now())->count(),
            'total' => $visible->count(),
            'canManageLapor' => $canManageLapor,
            'canCreateLapor' => $canManageLapor && $employee->hasMenuPermission(config('web-report.slug'), 'can_create'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function searchPeople(Request $request)
    {
        abort_unless(WebReport::canManageLapor($this->employee()), 403);
        $validator = Validator::make($request->all(), ['people_query' => 'nullable|string|max:150', 'people_in' => 'nullable|in:reporter,reported']);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $term = trim($validator->validated()['people_query'] ?? '');
        $request->session()->forget('web_report_people_query');
        $filters = array_filter($this->filters($request, false), fn ($value) => $value !== '');
        unset($filters['people_in']);
        if ($term !== '') {
            $request->session()->put('web_report_people_query', Crypt::encryptString($term));
            $filters['people'] = $validator->validated()['people_in'] ?? 'reporter';
        }

        return redirect()->route('admin.web-reports.index', $filters);
    }

    public function show(int $id, WebReportHandling $handling)
    {
        $canManageLapor = WebReport::canManageLapor($this->employee());
        $report = WebReport::visibleToWebManager($canManageLapor)->findOrFail($id);
        $handling->event($report->id, 'viewed');

        return response()->view('admin.web-report.show', [
            'report' => $report,
            'events' => $handling->events($report),
            'canManageLapor' => $canManageLapor,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function create()
    {
        abort_unless(WebReport::canManageLapor($this->employee()), 403);

        return response()->view('admin.web-report.create')->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, WebReportIntake $intake)
    {
        $employee = $this->employee();
        abort_unless(WebReport::canManageLapor($employee), 403);
        $validator = Validator::make($request->all(), [
            'reporter_name' => 'required|string|max:100',
            'reporter_contact' => 'nullable|string|max:150',
            'reported_name' => 'required|string|max:150',
            'chronology' => 'required|string|max:20000',
            'evidence' => 'nullable|file|max:' . config('web-report.evidence_max_kb') . '|mimes:jpg,jpeg,png,gif,pdf,webp',
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        try {
            $report = $intake->create($validator->validated(), $request->file('evidence'), 'id', $employee->employee_id, laporOrigin: WebReport::LAPOR_MANUAL);
        } catch (Throwable $e) {
            Log::error('Manual LAPOR report could not be stored.', ['exception_type' => $e::class]);

            return back()->withErrors(['report' => 'The report could not be saved. Please try again.']);
        }

        return redirect()->route('admin.web-reports.show', $report->id)->with('success', 'The report was added.');
    }

    public function update(Request $request, WebReportHandling $handling, int $id)
    {
        $report = $this->findVisible($id);
        $data = $request->validate(WebReportHandling::rules());
        if ($report->lapor_origin) {
            unset($data['public_note']);
        }
        $handling->update($report, $data);

        return redirect()->route('admin.web-reports.show', $report->id)->with('success', 'Report updated.');
    }

    public function evidence(WebReportHandling $handling, int $id)
    {
        return $handling->evidence($this->findVisible($id));
    }

    public function printReport(Request $request, WebReportHandling $handling, ?int $id = null)
    {
        $employee = $this->employee();
        abort_unless(WebReport::canManageLapor($employee), 403);
        $visible = WebReport::visibleToWebManager(true);
        $filters = $this->filters($request, true);
        $reports = $id !== null
            ? collect([$visible->findOrFail($id)])
            : $this->matching($this->filtered($visible, $filters), $filters);

        $signature = null;
        if ($path = EmployeeHrProfile::signaturePathOf($employee->employee_id)) {
            $disk = Storage::disk(EmployeeHrProfile::FILE_DISK);
            $mime = $disk->mimeType($path);
            if (in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                $signature = 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
            }
        }

        DB::transaction(function () use ($reports, $handling) {
            foreach ($reports as $report) {
                $handling->event($report->id, 'exported');
            }
        });

        return response()->view('admin.web-report.print', [
            'reports' => $reports,
            'single' => $id !== null,
            'signerName' => $employee->fullNameLabel(),
            'signerTitle' => $employee->basicData?->position ?: config('roles.admin_role_name'),
            'signature' => $signature,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function employee(): ?Employee
    {
        return session('user.type') === 'employee' ? Employee::find(session('user.id')) : null;
    }

    private function findVisible(int $id): WebReport
    {
        return WebReport::visibleToWebManager(WebReport::canManageLapor($this->employee()))->findOrFail($id);
    }

    private function filters(Request $request, bool $canManageLapor): array
    {
        $value = function (string $key) use ($request): string {
            $input = $request->query($key);

            return is_string($input) ? trim($input) : '';
        };
        $date = fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        $peopleIn = in_array($value('people'), ['reporter', 'reported'], true) ? $value('people') : '';
        $people = $canManageLapor && $peopleIn !== '' ? $request->session()->get('web_report_people_query') : null;
        $sort = in_array($value('sort'), self::SORTS, true) ? $value('sort') : '';

        return [
            'q' => strtoupper(substr($value('q'), 0, 16)),
            'status' => array_key_exists($value('status'), WebReport::statuses()) ? $value('status') : '',
            'due' => in_array($value('due'), ['open', 'overdue'], true) ? $value('due') : '',
            'evidence' => in_array($value('evidence'), ['yes', 'no'], true) ? $value('evidence') : '',
            'received_from' => $date($value('received_from')),
            'received_to' => $date($value('received_to')),
            'people' => $people ? Crypt::decryptString($people) : '',
            'people_in' => $people ? $peopleIn : '',
            'sort' => $sort,
            'dir' => $sort === '' ? '' : ($value('dir') === 'desc' ? 'desc' : 'asc'),
        ];
    }

    private function filtered(Builder $query, array $filters): Builder
    {
        $final = WebReport::finalStatuses();

        return $query
            ->when($filters['q'] !== '', fn ($q) => $q->where('tracking_code', 'like', '%' . addcslashes($filters['q'], '%_\\') . '%'))
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['due'] === 'open', fn ($q) => $q->whereNotIn('status', $final))
            ->when($filters['due'] === 'overdue', fn ($q) => $q->whereNotIn('status', $final)->where('due_at', '<', now()))
            ->when($filters['evidence'] === 'yes', fn ($q) => $q->whereNotNull('evidence_path'))
            ->when($filters['evidence'] === 'no', fn ($q) => $q->whereNull('evidence_path'))
            ->when($filters['received_from'] !== '', fn ($q) => $q->whereDate('created_at', '>=', $filters['received_from']))
            ->when($filters['received_to'] !== '', fn ($q) => $q->whereDate('created_at', '<=', $filters['received_to']))
            ->tap(fn ($q) => $this->ordered($q, $filters, $final));
    }

    /** Columns the list can be sorted by. `reporter` and `reported` are sorted in memory (encrypted); the rest in SQL. */
    private const SORTS = ['code', 'reporter', 'reported', 'received', 'due', 'status', 'evidence'];

    private function ordered(Builder $query, array $filters, array $final): void
    {
        $dir = $filters['dir'] === 'desc' ? 'desc' : 'asc';
        $finalSql = 'status IN (' . implode(',', array_fill(0, count($final), '?')) . ')';

        match ($filters['sort']) {
            'code' => $query->orderBy('tracking_code', $dir),
            'received' => $query->orderBy('created_at', $dir),
            'due' => $query->orderByRaw($finalSql, $final)->orderBy('due_at', $dir),
            'status' => $query->orderByRaw("CASE status WHEN 'new' THEN 1 WHEN 'in_review' THEN 2 WHEN 'investigating' THEN 3 ELSE 4 END " . $dir),
            'evidence' => $query->orderByRaw('evidence_path IS NULL ' . ($dir === 'asc' ? 'asc' : 'desc')),
            // No sort (or an in-memory one): open reports first, newest first.
            default => $query->orderByRaw($finalSql, $final)->orderByDesc('created_at'),
        };
        $query->orderByDesc('id');
    }

    private function inMemory(array $filters): bool
    {
        return $filters['people'] !== '' || in_array($filters['sort'], ['reporter', 'reported'], true);
    }

    /** The reports that match, as a collection: filtered by the name or contact searched for (in the column asked) and sorted by name when asked. */
    private function matching(Builder $query, array $filters): \Illuminate\Support\Collection
    {
        $term = $filters['people'];
        $fields = $filters['people_in'] === 'reported' ? ['reported_name'] : ['reporter_name', 'reporter_contact'];
        $rows = collect();
        foreach ($query->cursor() as $report) {
            if ($term === '') {
                $rows->push($report);
                continue;
            }
            foreach ($fields as $field) {
                if ($report->{$field} !== null && mb_stripos($report->{$field}, $term) !== false) {
                    $rows->push($report);
                    break;
                }
            }
        }

        if (in_array($filters['sort'], ['reporter', 'reported'], true)) {
            $attribute = $filters['sort'] === 'reporter' ? 'reporter_name' : 'reported_name';
            $desc = $filters['dir'] === 'desc';
            // An anonymous reporter has no name: always last, whichever way the list is sorted.
            $rows = $rows->sort(function ($a, $b) use ($attribute, $desc) {
                $x = mb_strtolower((string) $a->{$attribute});
                $y = mb_strtolower((string) $b->{$attribute});
                if ($x === '' || $y === '') {
                    return $x === $y ? 0 : ($x === '' ? 1 : -1);
                }

                return $desc ? $y <=> $x : $x <=> $y;
            });
        }

        return $rows->values();
    }
}
