<?php

namespace App\Http\Controllers;

use App\Exports\TimesheetSupportFormExport;
use App\Models\AppConfig;
use App\Models\Employee;
use App\Models\Timesheet;
use App\Observers\AuditObserver;
use App\Models\ReportingPeriod;
use App\Services\TimesheetFormService;
use App\Services\TimesheetSupportFormService;
use App\Services\TimesheetSupportSignatureService;
use App\Support\SessionUser;
use App\Support\TimesheetReviewException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Calendar > Timesheet Review > tab Support: daftar, pratinjau, tanda tangan, dan export
 * form "Timesheet Tiket - Internal EC" per karyawan per periode (21 s.d. 20).
 * Terpisah dari TimesheetReviewController (tab Project) supaya tab Project tidak tersentuh.
 *
 * Izin (Control Center > Menu Access):
 *   calendar.timesheet-review.support            View (lihat tab); Create, Edit, Delete dipakai koreksi entri (fase 2)
 *   calendar.timesheet-review.support.export     unduh Excel dan PDF
 *   calendar.timesheet-review.support.sign       memasang dan menghapus tanda tangan
 *   calendar.timesheet-review.support.settings   mengubah pengaturan tab Support
 */
class TimesheetReviewSupportController extends Controller
{
    public const MAIN = 'calendar.timesheet-review.support';

    public function __construct(private TimesheetSupportFormService $forms)
    {
    }

    /** Izin CRUD pada menu utama (can_view, can_create, can_edit, can_delete) atau fungsi berslug sendiri. */
    public static function can(string $suffix = '', string $permission = 'can_view'): bool
    {
        $me = SessionUser::fromSession(session('user'));
        $employee = $me ? Employee::find($me->id) : null;

        return $employee !== null && $employee->hasMenuPermission(self::MAIN . $suffix, $permission);
    }

    /**
     * Daftar karyawan yang mengisi timesheet Support: satu baris per karyawan dan periode.
     * Berhalaman di server; periode "all" dibatasi 12 periode terakhir supaya query selalu dibatasi rentang tanggal.
     */
    public function summary(Request $request)
    {
        $v = $request->validate([
            'q' => 'nullable|string|max:100',
            'period' => ['nullable', 'regex:/^(all|\d{4}-\d{2})$/'],
            'status' => 'nullable|in:draft,submitted,approved,rejected',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|in:10,25,50',
            'sort' => 'nullable|in:name,period,tickets,days,hours,updated',
            'dir' => 'nullable|in:asc,desc',
        ]);
        $perPage = (int) ($v['per_page'] ?? 25);
        $periodExpr = "DATE_FORMAT(DATE_ADD(t.date, INTERVAL IF(DAY(t.date) >= 21, 1, 0) MONTH), '%Y-%m')";

        if (!empty($v['period']) && $v['period'] !== 'all') {
            [$y, $m] = array_map('intval', explode('-', $v['period']));
            if ($m < 1 || $m > 12) {
                return response()->json(['success' => false, 'message' => 'Invalid period.'], 422);
            }
            $r = ReportingPeriod::dateRange($y, $m);
            $from = $r['start']->toDateString();
            $to = $r['end']->toDateString();
        } else {
            $opts = TimesheetFormService::periodOptions();
            $from = ReportingPeriod::dateRange($opts[count($opts) - 1]['year'], $opts[count($opts) - 1]['month'])['start']->toDateString();
            $to = ReportingPeriod::dateRange($opts[0]['year'], $opts[0]['month'])['end']->toDateString();
        }

        $q = DB::table('timesheets as t')
            ->join('employee as e', 'e.employee_id', '=', 't.employee_id')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->whereNull('t.deleted_at')->whereNull('t.delivery_projects_id')->whereNotNull('t.ticket_id')
            ->whereBetween('t.date', [$from, $to]);

        if (!empty($v['q'])) {
            $term = trim($v['q']);
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $q->where(function ($w) use ($like, $term) {
                $w->where('e.eci', 'like', $like)->orWhere('b.first_name', 'like', $like)->orWhere('b.last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')) LIKE ?", [$like])
                    // Nomor tiket dicari dari awal angka supaya indeks tiket bisa dipakai.
                    ->orWhereExists(fn ($x) => $x->from('ticket as k')->whereColumn('k.ticket_id', 't.ticket_id')->where('k.ticket_number', 'like', addcslashes($term, '%_\\') . '%'));
            });
        }

        $q->groupBy('t.employee_id', DB::raw($periodExpr), 'e.eci', 'b.first_name', 'b.last_name')
            ->selectRaw("t.employee_id, {$periodExpr} AS period, e.eci, b.first_name, b.last_name,
                COUNT(DISTINCT t.ticket_id) AS tickets, COUNT(*) AS entries, COUNT(DISTINCT t.date) AS days, COALESCE(SUM(t.duration_minutes), 0) AS minutes,
                SUM(t.status = 'draft') AS draft, SUM(t.status = 'submitted') AS submitted, SUM(t.status = 'approved') AS approved, SUM(t.status = 'rejected') AS rejected,
                MAX(t.updated_at) AS last_updated");
        if (!empty($v['status'])) {
            $q->havingRaw('SUM(t.status = ?) > 0', [$v['status']]);
        }
        $dir = ($v['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $sortMap = ['name' => 'b.first_name', 'period' => 'period', 'tickets' => 'tickets', 'days' => 'days', 'hours' => 'minutes', 'updated' => 'last_updated'];
        if (!empty($v['sort'])) {
            $q->orderBy($sortMap[$v['sort']], $dir)->orderBy('b.first_name')->orderByDesc('period');
        } else {
            $q->orderByDesc('period')->orderBy('b.first_name');
        }

        $page = $q->paginate($perPage, ['*'], 'page', (int) ($v['page'] ?? 1));
        $rows = collect($page->items())->map(function ($r) {
            [$y, $m] = array_map('intval', explode('-', $r->period));

            return [
                'employee_id' => (int) $r->employee_id, 'year' => $y, 'month' => $m,
                'period_label' => Carbon::create($y, $m, 1)->format('M Y'),
                'eci' => $r->eci, 'name' => TimesheetFormService::personName($r->first_name, $r->last_name),
                'tickets' => (int) $r->tickets, 'entries' => (int) $r->entries, 'days' => (int) $r->days, 'hours' => round($r->minutes / 60, 1),
                'draft' => (int) $r->draft, 'submitted' => (int) $r->submitted, 'approved' => (int) $r->approved, 'rejected' => (int) $r->rejected,
                'last_updated' => $r->last_updated ? Carbon::parse($r->last_updated)->format('d M Y H:i') : '',
            ];
        });

        return response()->json([
            'success' => true, 'data' => $rows,
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $perPage, 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    /** Data form, status tanda tangan, dan pengaturan untuk satu karyawan dan periode. */
    public function data(Request $request)
    {
        [$e, $y, $m] = $this->scope($request);
        $form = $this->forms->build($e, $y, $m);
        if (!$form) {
            return response()->json(['success' => false, 'message' => 'Employee not found.'], 404);
        }
        $signatures = app(TimesheetSupportSignatureService::class)->attach($form)['signatures'];
        // Gambar di pratinjau hanya untuk yang boleh memasang atau mengekspornya.
        if (self::can('.sign') || self::can('.export')) {
            foreach ($signatures as $role => $x) {
                $form['signature_images'][$role] = TimesheetFormService::signatureImage($x['file']);
            }
        }
        $form['signatures'] = array_map(fn ($x) => \Illuminate\Support\Arr::except($x, 'file'), $signatures);

        return response()->json(['success' => true, 'form' => $form, 'settings' => TimesheetSupportFormService::settings() + ['approved_edit' => TimesheetFormService::settings()['approved_edit']]]);
    }

    /** Cari tiket untuk kotak pilihan ID Ticket (nomor tiket dicari dari awal angka agar indeks terpakai). */
    public function tickets(Request $request)
    {
        if (!self::can('', 'can_create') && !self::can('', 'can_edit')) {
            return $this->forbidden();
        }
        $q = trim((string) $request->query('q'));
        $rows = DB::table('ticket as k')->whereNull('k.deleted_at')
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $esc = addcslashes($q, '%_\\');
                $x->where('k.ticket_number', 'like', $esc . '%')->orWhere('k.subject', 'like', '%' . $esc . '%');
            }))
            ->orderByDesc('k.ticket_id')->limit(20)->get(['k.ticket_id', 'k.ticket_number', 'k.subject', 'k.customer_id']);
        $names = $this->customerNames($rows->pluck('customer_id')->filter()->unique()->all());

        return response()->json(['success' => true, 'data' => $rows->map(fn ($r) => [
            'ticket_id' => (int) $r->ticket_id, 'number' => $r->ticket_number ?: '#' . $r->ticket_id,
            'customer' => $names[$r->customer_id] ?? '', 'subject' => (string) $r->subject,
        ])]);
    }

    private function customerNames(array $ids): array
    {
        $out = [];
        if ($ids) {
            foreach (DB::table('customer_basic_data')->whereIn('customer_id', $ids)->orderBy('customer_id')->get(['customer_id', 'name_1']) as $c) {
                $out[$c->customer_id] ??= trim((string) $c->name_1);
            }
        }

        return $out;
    }

    private const ENTRY_RULES = [
        'id' => 'nullable|integer',
        'date' => 'required|date',
        'start_time' => ['required', 'date_format:H:i'],
        'end_time' => ['required', 'date_format:H:i'],
        'ticket_id' => 'required|integer',
        'presence' => 'required|in:onsite,remote',
        'description' => 'required|string|max:5000',
        'md_consumed' => 'nullable|numeric|min:0|max:99',
        'approved_edit' => 'nullable|in:reapprove,keep',
    ];

    /** Tambah (izin Create) atau ubah (izin Edit) satu entri Support atas nama karyawan. */
    public function saveEntry(Request $request)
    {
        if (!self::can('', $request->filled('id') ? 'can_edit' : 'can_create')) {
            return $this->forbidden();
        }
        $request->validate(self::ENTRY_RULES + ['employee_id' => 'required|integer', 'year' => 'required|integer', 'month' => 'required|integer|between:1,12', 'reason' => 'required|string|min:3|max:500']);
        if ($blocked = $this->closedPeriodMessage((int) $request->year, (int) $request->month)) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        try {
            $ts = $this->persistEntry($request->only(array_keys(self::ENTRY_RULES)), $request->only('employee_id', 'year', 'month', 'reason'));
        } catch (TimesheetReviewException $e) {
            return $e->status === 422 ? $this->invalid($e->field, $e->getMessage()) : response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['success' => true, 'id' => $ts->id, 'status' => $ts->status]);
    }

    public function deleteEntry(Request $request, int $id)
    {
        if (!self::can('', 'can_delete')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => 'required|string|min:3|max:500', 'employee_id' => 'required|integer']);
        $ts = Timesheet::query()->whereNull('delivery_projects_id')->whereNotNull('ticket_id')->find($id);
        if (!$ts || (int) $ts->employee_id !== (int) $request->employee_id) {
            return response()->json(['success' => false, 'message' => 'Entry not found.'], 404);
        }
        $p = ReportingPeriod::periodFor(Carbon::parse($ts->date));
        if ($blocked = $this->closedPeriodMessage($p['year'], $p['month'])) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        AuditObserver::$reason = $request->reason;
        try {
            $ts->delete();
        } finally {
            AuditObserver::$reason = null;
        }
        Log::info('Timesheet support review delete', ['timesheet_id' => $id, 'by_employee_id' => SessionUser::fromSession(session('user'))?->id, 'reason' => $request->reason]);

        return response()->json(['success' => true]);
    }

    private function persistEntry(array $in, array $ctx): Timesheet
    {
        $s = TimesheetSupportFormService::settings();
        $range = ReportingPeriod::dateRange((int) $ctx['year'], (int) $ctx['month']);
        $date = Carbon::parse($in['date'])->startOfDay();
        if ($date->lt($range['start']->copy()->startOfDay()) || $date->gt($range['end']->copy()->startOfDay())) {
            throw new TimesheetReviewException('The date must be inside the selected period.', 'date');
        }
        if ($in['end_time'] <= $in['start_time']) {
            throw new TimesheetReviewException('End time must be after start time.', 'end_time');
        }
        if (!DB::table('ticket')->where('ticket_id', $in['ticket_id'])->whereNull('deleted_at')->exists()) {
            throw new TimesheetReviewException('Ticket not found.', 'ticket_id');
        }
        $id = !empty($in['id']) ? (int) $in['id'] : null;
        $ts = $id ? Timesheet::query()->whereNull('delivery_projects_id')->whereNotNull('ticket_id')->find($id) : new Timesheet();
        if ($id && (!$ts || (int) $ts->employee_id !== (int) $ctx['employee_id'])) {
            throw new TimesheetReviewException('Entry not found.', 'id', 404);
        }
        // Sama dengan menu Timesheets: waktu hanya tidak boleh bentrok dengan entri Project atau Non Project
        // karyawan itu. Beberapa tiket Support boleh berbagi jam yang sama (jatah dihitung dalam MD).
        $overlap = DB::table('timesheets')->where('employee_id', $ctx['employee_id'])->whereDate('date', $date->toDateString())->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNotNull('delivery_projects_id')->orWhere('is_non_project', 1))
            ->where('status', '!=', 'rejected')
            ->when($id, fn ($q) => $q->where('id', '!=', $id))
            ->where('start_time', '<', $in['end_time'] . ':00')->where('end_time', '>', $in['start_time'] . ':00')->exists();
        if ($overlap) {
            throw new TimesheetReviewException('This time overlaps a project entry of the employee on the same day.', 'start_time');
        }
        // Jatah MD dan batas MD per entri: aturan yang sama dengan menu Timesheets.
        $md = array_key_exists('md_consumed', $in) && $in['md_consumed'] !== null && $in['md_consumed'] !== '' ? (float) $in['md_consumed'] : ($ts->exists ? (float) $ts->md_consumed : 0.0);
        $timesheets = app(\App\Http\Controllers\TimesheetController::class);
        if ($msg = $timesheets->checkResolutionQuota((int) $in['ticket_id'], (int) $ctx['employee_id'], $md, $id)) {
            throw new TimesheetReviewException($msg, 'md_consumed');
        }
        if ($msg = $timesheets->checkPersonnelSubareaDayLimit((int) $ctx['employee_id'], $md)) {
            throw new TimesheetReviewException($msg, 'md_consumed');
        }
        // Batas karakter hanya dipaksakan pada teks yang berubah, supaya data lama yang lebih panjang tidak menghalangi koreksi kolom lain.
        $desc = trim((string) $in['description']);
        if ($desc !== trim((string) $ts->description) && mb_strlen($desc) > $s['limit_activity']) {
            throw new TimesheetReviewException("Activity description is limited to {$s['limit_activity']} characters.", 'description');
        }
        $mode = $in['approved_edit'] ?? TimesheetFormService::settings()['approved_edit'];
        $wasApproved = $ts->exists && $ts->status === 'approved';

        $ts->fill([
            'employee_id' => (int) $ctx['employee_id'], 'delivery_projects_id' => null, 'ticket_id' => (int) $in['ticket_id'], 'is_non_project' => false,
            'date' => $date->toDateString(), 'start_time' => $in['start_time'] . ':00', 'end_time' => $in['end_time'] . ':00',
            'presence' => $in['presence'], 'description' => $desc, 'activity_type' => 'support', 'md_consumed' => $md ?: null,
            'period_year' => (int) $ctx['year'], 'period_month' => (int) $ctx['month'],
        ]);
        if (!$ts->exists) {
            $ts->is_without_activity = true;
            $ts->status = 'submitted';
        } elseif ($wasApproved && $mode === 'reapprove') {
            $ts->status = 'submitted';
            $ts->approved_by = null;
            $ts->approved_at = null;
        }
        AuditObserver::$reason = $ctx['reason'];
        try {
            $ts->save();
        } finally {
            AuditObserver::$reason = null;
        }
        Log::info('Timesheet support review correction', ['timesheet_id' => $ts->id, 'by_employee_id' => SessionUser::fromSession(session('user'))?->id, 'reason' => $ctx['reason'], 'approved_edit' => $wasApproved ? $mode : null]);

        return $ts;
    }

    /** Pesan penolakan bila periode Support tertutup dan pengaturan tidak mengizinkan koreksi; null bila boleh. */
    private function closedPeriodMessage(int $year, int $month): ?string
    {
        if (TimesheetFormService::settings()['allow_closed_period']) {
            return null;
        }
        $period = ReportingPeriod::where('year', $year)->where('month', $month)->first();
        if ($period && $period->isSupportOpen()) {
            return null;
        }

        return 'This period is closed. Corrections are not allowed in closed periods (see Settings).';
    }

    private function invalid(string $field, string $message)
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    public function generateSignature(Request $request)
    {
        $me = SessionUser::fromSession(session('user'));
        if (!self::can('.sign') || !$me || $me->type !== 'employee') {
            return $this->forbidden();
        }
        [$e, $y, $m] = $this->scope($request);
        try {
            $result = app(TimesheetSupportSignatureService::class)->generate($me->id, $e, $y, $m);
        } catch (TimesheetReviewException $ex) {
            return response()->json(['success' => false, 'message' => $ex->getMessage()], $ex->status);
        }
        Log::info('Timesheet support signature generated', ['by_employee_id' => $me->id, 'employee_id' => $e, 'period' => "{$y}-{$m}", 'roles' => $result['done']]);

        return response()->json(['success' => true] + $result);
    }

    public function removeSignature(Request $request)
    {
        if (!self::can('.sign')) {
            return $this->forbidden();
        }
        [$e, $y, $m] = $this->scope($request);
        $count = app(TimesheetSupportSignatureService::class)->remove($e, $y, $m);
        Log::info('Timesheet support signature removed', ['by_employee_id' => SessionUser::fromSession(session('user'))?->id, 'employee_id' => $e, 'period' => "{$y}-{$m}", 'count' => $count]);

        return response()->json(['success' => true, 'count' => $count]);
    }

    public function saveSettings(Request $request)
    {
        if (!self::can('.settings')) {
            return $this->forbidden();
        }
        $rules = [
            'approver_employee_id' => 'nullable|integer|exists:employee,employee_id',
            'approver_title' => 'nullable|string|max:40',
            'coordinator_employee_id' => 'nullable|integer|exists:employee,employee_id',
            'form_number_enabled' => 'required|boolean',
            'form_number_prefix' => 'nullable|string|max:12',
            'form_number_next' => 'required|integer|min:1|max:99999999',
        ];
        foreach (TimesheetSupportFormService::LIMIT_RANGE as $k => [$min, $max]) {
            $rules[$k] = "required|integer|min:{$min}|max:{$max}";
        }
        $v = $request->validate($rules);
        // Nomor berikutnya tidak boleh mundur ke nomor yang sudah terpakai.
        $used = (int) DB::table('timesheet_support_forms')->max('form_number');
        if ((int) $v['form_number_next'] <= $used && (int) $v['form_number_next'] !== TimesheetSupportFormService::settings()['form_number_next']) {
            return response()->json(['success' => false, 'message' => "Next number must be higher than {$used}, the last number already used.", 'errors' => ['form_number_next' => ["Next number must be higher than {$used}."]]], 422);
        }
        foreach ($v as $k => $val) {
            $val = is_bool($val) ? (int) $val : $val;
            AppConfig::set('timesheet_review_support.' . $k, $val === null ? '' : (string) $val, 'Timesheet Review Support');
        }
        TimesheetSupportFormService::forgetSettings();

        return response()->json(['success' => true, 'settings' => TimesheetSupportFormService::settings(), 'names' => $this->settingNames()]);
    }

    /** Nama untuk kotak Approved By dan SAP PM / Coordinator di Settings. */
    public function settingNames(): array
    {
        $s = TimesheetSupportFormService::settings();

        return ['approver' => $this->employeeLabel($s['approver_employee_id']), 'coordinator' => $this->employeeLabel($s['coordinator_employee_id'])];
    }

    public function employeeSearch(Request $request)
    {
        if (!self::can('.settings')) {
            return $this->forbidden();
        }
        $q = trim((string) $request->query('q'));
        $rows = DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $x->where('e.eci', 'like', $like)->orWhere('b.first_name', 'like', $like)->orWhere('b.last_name', 'like', $like);
            }))
            ->orderBy('b.first_name')->limit(50)
            ->get(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name'])
            ->map(fn ($r) => ['employee_id' => (int) $r->employee_id, 'label' => trim($r->eci . ' - ' . TimesheetFormService::personName($r->first_name, $r->last_name))]);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function exportExcel(Request $request)
    {
        if (!self::can('.export')) {
            return $this->forbidden();
        }
        [$form, $name] = $this->formForExport($request);

        return Excel::download(new TimesheetSupportFormExport($form), $name . '.xlsx');
    }

    public function exportPdf(Request $request)
    {
        if (!self::can('.export')) {
            return $this->forbidden();
        }
        [$form, $name] = $this->formForExport($request);

        return TimesheetSupportFormService::pdf($form)->download($name . '.pdf');
    }

    private function formForExport(Request $request): array
    {
        [$e, $y, $m] = $this->scope($request);
        $form = $this->forms->build($e, $y, $m);
        abort_if(!$form, 404, 'Employee not found.');
        $form = app(TimesheetSupportSignatureService::class)->attach($form);
        // Nomor form diberikan saat form pertama kali di-export (hanya bila penomoran dinyalakan).
        $form['form_number'] = TimesheetSupportFormService::numberFor($e, $y, $m);
        $eci = preg_replace('/[^A-Za-z0-9_-]/', '', (string) DB::table('employee')->where('employee_id', $e)->value('eci'));

        return [$form, sprintf('Timesheet_Support_%s_%04d-%02d', $eci, $y, $m)];
    }

    private function scope(Request $request): array
    {
        $request->validate(['employee_id' => 'required|integer', 'year' => 'required|integer|min:2020|max:2100', 'month' => 'required|integer|between:1,12']);

        return [(int) $request->employee_id, (int) $request->year, (int) $request->month];
    }

    private function employeeLabel(?int $id): string
    {
        if (!$id) {
            return '';
        }
        $r = DB::table('employee as e')->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.employee_id', $id)->first(['e.eci', 'b.first_name', 'b.last_name']);

        return $r ? trim($r->eci . ' - ' . TimesheetFormService::personName($r->first_name, $r->last_name)) : '';
    }

    private function forbidden()
    {
        return response()->json(['success' => false, 'message' => 'Forbidden: your role does not allow this action.'], 403);
    }
}
