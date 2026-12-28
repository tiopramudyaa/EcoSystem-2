<?php

namespace App\Http\Controllers;

use App\Exports\TimesheetProjectFormExport;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\AppConfig;
use App\Observers\AuditObserver;
use App\Models\ReportingPeriod;
use App\Models\Timesheet;
use App\Services\TimesheetFormService;
use App\Services\TimesheetSignatureService;
use App\Support\SessionUser;
use App\Support\TimesheetReviewException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Calendar > Timesheet Review: tinjau, koreksi, dan export form timesheet project
 * per karyawan per periode. Terpisah dari TimesheetController supaya jalur input
 * harian dan approval tidak tersentuh.
 *
 * Izin (Menu Access):
 *   calendar.timesheet-review           membuka halaman dan pratinjau
 *   calendar.timesheet-review.create    menambah entri
 *   calendar.timesheet-review.edit      mengubah entri
 *   calendar.timesheet-review.delete    menghapus entri
 *   calendar.timesheet-review.export    unduh Excel dan PDF
 *   calendar.timesheet-review.sign      memasang dan menghapus tanda tangan (Generate signature)
 *   calendar.timesheet-review.settings  mengubah pengaturan
 */
class TimesheetReviewController extends Controller
{
    use ChecksMenuAccess;

    public function __construct(private TimesheetFormService $forms)
    {
    }

    public function index()
    {
        $canProject = $this->menuAllowed('calendar.timesheet-review');
        $canSupport = TimesheetReviewSupportController::can();
        $support = [];
        if ($canSupport) {
            $supportCtl = app(TimesheetReviewSupportController::class);
            $support = [
                'canCreate' => TimesheetReviewSupportController::can('', 'can_create'),
                'canEdit' => TimesheetReviewSupportController::can('', 'can_edit'),
                'canDelete' => TimesheetReviewSupportController::can('', 'can_delete'),
                'canExport' => TimesheetReviewSupportController::can('.export'),
                'canSign' => TimesheetReviewSupportController::can('.sign'),
                'canSettings' => TimesheetReviewSupportController::can('.settings'),
                'settings' => \App\Services\TimesheetSupportFormService::settings(),
                'names' => $supportCtl->settingNames(),
            ];
        }

        return view('calendar.timesheet-review', [
            'canProject' => $canProject,
            'canSupport' => $canSupport,
            'support' => $support,
            'settings' => TimesheetFormService::settings(),
            'periods'  => TimesheetFormService::periodOptions(),
            'canCreate'   => $this->menuAllowed('calendar.timesheet-review.create'),
            'canEdit'     => $this->menuAllowed('calendar.timesheet-review.edit'),
            'canDelete'   => $this->menuAllowed('calendar.timesheet-review.delete'),
            'canExport'   => $this->menuAllowed('calendar.timesheet-review.export'),
            'canSettings' => $this->menuAllowed('calendar.timesheet-review.settings'),
            'canSign'     => $this->menuAllowed('calendar.timesheet-review.sign'),
            'fallbackName' => $this->employeeLabel(TimesheetFormService::settings()['approver_fallback_employee_id']),
            // Saran untuk kotak jabatan approver (bisa diketik bebas).
            'roleOptions' => $this->menuAllowed('calendar.timesheet-review.settings')
                ? DB::table('employee_basic_data')->whereNotNull('position')->where('position', '!=', '')->distinct()->orderBy('position')->limit(200)->pluck('position')
                : collect(),
        ]);
    }

    /**
     * Daftar semua karyawan yang mengisi timesheet project: satu baris per karyawan, project, dan periode (21 s.d. 20),
     * lengkap dengan jumlah hari, jam, dan status entri. Dipaginasi di server; filter memakai kolom date yang berindeks.
     */
    public function summary(Request $request)
    {
        $v = $request->validate([
            'q' => 'nullable|string|max:100',
            'project_id' => 'nullable|integer',
            'period' => ['nullable', 'regex:/^(all|\d{4}-\d{2})$/'],
            'status' => 'nullable|in:draft,submitted,approved,rejected',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|in:10,25,50',
            'sort' => 'nullable|in:name,project,period,days,hours,updated',
            'dir' => 'nullable|in:asc,desc',
        ]);
        $perPage = (int) ($v['per_page'] ?? 25);
        // Periode sebuah tanggal: tanggal 21 ke atas masuk periode bulan berikutnya (sama dengan ReportingPeriod::periodFor).
        $periodExpr = "DATE_FORMAT(DATE_ADD(t.date, INTERVAL IF(DAY(t.date) >= 21, 1, 0) MONTH), '%Y-%m')";

        $q = DB::table('timesheets as t')
            ->join('employee as e', 'e.employee_id', '=', 't.employee_id')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->join('delivery_projects as p', 'p.id', '=', 't.delivery_projects_id')
            ->whereNull('t.deleted_at')
            ->whereNotNull('t.delivery_projects_id');

        if (!empty($v['project_id'])) {
            $q->where('t.delivery_projects_id', (int) $v['project_id']);
        }
        if (!empty($v['period']) && $v['period'] !== 'all') {
            [$y, $m] = array_map('intval', explode('-', $v['period']));
            if ($m < 1 || $m > 12) {
                return response()->json(['success' => false, 'message' => 'Invalid period.'], 422);
            }
            $r = ReportingPeriod::dateRange($y, $m);
            $q->whereBetween('t.date', [$r['start']->toDateString(), $r['end']->toDateString()]);
        }
        if (!empty($v['q'])) {
            $like = '%' . addcslashes(trim($v['q']), '%_\\') . '%';
            $q->where(function ($w) use ($like) {
                $w->where('e.eci', 'like', $like)->orWhere('b.first_name', 'like', $like)->orWhere('b.last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')) LIKE ?", [$like])
                    ->orWhere('p.name', 'like', $like);
            });
        }

        $q->groupBy('t.employee_id', 't.delivery_projects_id', DB::raw($periodExpr), 'e.eci', 'b.first_name', 'b.last_name', 'p.name')
            ->selectRaw("t.employee_id, t.delivery_projects_id AS project_id, {$periodExpr} AS period, e.eci, b.first_name, b.last_name, p.name AS project_name,
                COUNT(*) AS entries, COUNT(DISTINCT t.date) AS days, COALESCE(SUM(t.duration_minutes), 0) AS minutes,
                SUM(t.status = 'draft') AS draft, SUM(t.status = 'submitted') AS submitted, SUM(t.status = 'approved') AS approved, SUM(t.status = 'rejected') AS rejected,
                MAX(t.updated_at) AS last_updated");
        if (!empty($v['status'])) {
            $q->havingRaw("SUM(t.status = ?) > 0", [$v['status']]);
        }
        // Urutan bawaan: periode terbaru, lalu nama. Kolom sort memakai daftar putih (bukan input mentah).
        $dir = ($v['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $sortMap = ['name' => 'b.first_name', 'project' => 'p.name', 'period' => 'period', 'days' => 'days', 'hours' => 'minutes', 'updated' => 'last_updated'];
        if (!empty($v['sort'])) {
            $q->orderBy($sortMap[$v['sort']], $dir)->orderBy('b.first_name')->orderBy('p.name')->orderByDesc('period');
        } else {
            $q->orderByDesc('period')->orderBy('b.first_name')->orderBy('p.name');
        }

        $page = $q->paginate($perPage, ['*'], 'page', (int) ($v['page'] ?? 1));
        $rows = collect($page->items())->map(function ($r) {
            [$y, $m] = array_map('intval', explode('-', $r->period));

            return [
                'employee_id' => (int) $r->employee_id, 'project_id' => (int) $r->project_id, 'year' => $y, 'month' => $m,
                'period_label' => Carbon::create($y, $m, 1)->format('M Y'),
                'eci' => $r->eci, 'name' => TimesheetFormService::personName($r->first_name, $r->last_name), 'project' => $r->project_name,
                'entries' => (int) $r->entries, 'days' => (int) $r->days, 'hours' => round($r->minutes / 60, 1),
                'draft' => (int) $r->draft, 'submitted' => (int) $r->submitted, 'approved' => (int) $r->approved, 'rejected' => (int) $r->rejected,
                'last_updated' => $r->last_updated ? Carbon::parse($r->last_updated)->format('d M Y H:i') : '',
            ];
        });

        return response()->json([
            'success' => true, 'data' => $rows,
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $perPage, 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    /** Daftar project untuk filter. */
    public function projects()
    {
        $rows = DB::table('delivery_projects')->orderBy('name')
            ->get(['id', 'id_delivery_list', 'name', 'is_closed']);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /** Anggota project (karyawan internal yang punya akun karyawan). */
    public function members(Request $request)
    {
        $projectId = (int) $request->query('project_id');
        $rows = DB::table('delivery_project_employee as p')
            ->join('employee as e', 'e.employee_id', '=', 'p.employee_id')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('p.delivery_projects_id', $projectId)
            ->whereNotNull('p.employee_id')
            ->groupBy('e.employee_id', 'e.eci', 'b.first_name', 'b.last_name')
            ->orderBy('b.first_name')
            ->get(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name'])
            ->map(fn ($r) => [
                'employee_id' => (int) $r->employee_id,
                'label' => trim($r->eci . ' - ' . TimesheetFormService::personName($r->first_name, $r->last_name)),
            ]);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /** Data form + daftar entri yang bisa diedit. */
    public function data(Request $request)
    {
        [$e, $p, $y, $m] = $this->scope($request);
        $settings = TimesheetFormService::settings();
        $form = $this->forms->build($e, $p, $y, $m, (bool) $settings['gps_city_preview']);
        if (!$form) {
            return response()->json(['success' => false, 'message' => 'Employee or project not found.'], 404);
        }

        $site = DB::table('delivery_projects')->where('id', $p)->first(['location_name', 'location_latitude', 'location_longitude']);
        $form['project_location'] = trim((string) ($site->location_name ?? ''));
        $entries = DB::table('timesheets')
            ->where('employee_id', $e)->where('delivery_projects_id', $p)
            ->whereBetween('date', [$form['range']['start'], $form['range']['end']])
            ->whereNull('deleted_at')
            ->orderBy('date')->orderBy('start_time')
            ->get(['id', 'date', 'start_time', 'end_time', 'duration_minutes', 'presence', 'location', 'description', 'status', 'gps_latitude', 'gps_longitude', 'gps_accuracy', 'gps_address', 'gps_original'])
            ->map(fn ($t) => [
                'id' => (int) $t->id,
                'date' => substr((string) $t->date, 0, 10),
                'start_time' => substr((string) $t->start_time, 0, 5),
                'end_time' => substr((string) $t->end_time, 0, 5),
                'presence' => strtolower((string) $t->presence) ?: 'remote',
                'location' => (string) $t->location,
                'description' => (string) $t->description,
                'status' => $t->status,
                // Titik GPS yang pernah dihapus reviewer masih tersimpan dan bisa dikembalikan.
                'gps_removed' => $t->gps_original !== null,
                // GPS perangkat saat mengisi, sama dengan yang tampil di menu Timesheets.
                'gps_latitude' => $t->gps_latitude, 'gps_longitude' => $t->gps_longitude,
                'gps_accuracy' => $t->gps_accuracy, 'gps_address' => $settings['gps_city_daily'] ? \App\Support\GpsCity::cleanAddress($t->gps_address) : null,
                'project_latitude' => $site->location_latitude ?? null, 'project_longitude' => $site->location_longitude ?? null,
            ]);

        // Status tanda tangan saja; path berkas tidak pernah dikirim ke browser.
        $signatures = app(TimesheetSignatureService::class)->attach($form)['signatures'];
        // Gambar di pratinjau hanya untuk yang boleh memasang atau mengekspornya.
        if ($this->menuAllowed('calendar.timesheet-review.sign') || $this->menuAllowed('calendar.timesheet-review.export')) {
            foreach ($signatures as $role => $x) {
                $form['signature_images'][$role] = TimesheetFormService::signatureImage($x['file']);
            }
        }
        $form['signatures'] = array_map(fn ($x) => \Illuminate\Support\Arr::except($x, 'file'), $signatures);

        return response()->json(['success' => true, 'form' => $form, 'entries' => $entries, 'settings' => $settings]);
    }

    private const ENTRY_RULES = [
        'id' => 'nullable|integer',
        'date' => 'required|date',
        'start_time' => ['required', 'date_format:H:i'],
        'end_time' => ['required', 'date_format:H:i'],
        'presence' => 'required|in:onsite,remote,hybrid',
        'location' => 'nullable|string|max:2000',
        'description' => 'required|string|max:5000',
        'approved_edit' => 'nullable|in:reapprove,keep',
    ];

    /** Alasan koreksi per entri: wajib atau tidak sesuai pengaturan. Simpan massal dan hapus semua GPS selalu wajib. */
    private function reasonRule(): string
    {
        return (TimesheetFormService::settings()['require_reason'] ? 'required' : 'nullable') . '|string|min:3|max:500';
    }

    /** Tambah atau ubah satu entri. Wajib izin .create / .edit dan alasan koreksi. */
    public function saveEntry(Request $request)
    {
        // Menambah entri butuh izin Create, mengubah entri butuh izin Edit.
        if (!$this->menuAllowed($request->filled('id') ? 'calendar.timesheet-review.edit' : 'calendar.timesheet-review.create')) {
            return $this->forbidden();
        }
        $request->validate(self::ENTRY_RULES + [
            'employee_id' => 'required|integer', 'project_id' => 'required|integer',
            'year' => 'required|integer', 'month' => 'required|integer|between:1,12',
            'reason' => $this->reasonRule(),
        ]);
        if ($blocked = $this->closedPeriodMessage((int) $request->year, (int) $request->month)) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        try {
            $r = $this->persistEntry($request->only(array_keys(self::ENTRY_RULES)), $request->only('employee_id', 'project_id', 'year', 'month', 'reason'), TimesheetFormService::settings());
        } catch (TimesheetReviewException $e) {
            return $e->status === 422 ? $this->invalid($e->field, $e->getMessage())
                : response()->json(['success' => false, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['success' => true, 'id' => $r->id, 'status' => $r->status]);
    }

    /**
     * Simpan banyak entri sekaligus (tambah dan ubah) dalam satu transaksi: semua tersimpan
     * atau tidak ada yang berubah, dengan satu alasan untuk seluruh perubahan.
     */
    public function saveEntries(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|integer', 'project_id' => 'required|integer',
            'year' => 'required|integer', 'month' => 'required|integer|between:1,12',
            'reason' => 'required|string|min:3|max:500',
            'items' => 'required|array|min:1|max:60',
        ]);
        $items = array_values((array) $request->input('items'));
        $ctx = $request->only('employee_id', 'project_id', 'year', 'month', 'reason');
        $s = TimesheetFormService::settings();

        // Izin diperiksa per jenis perubahan, sebelum ada yang disimpan.
        foreach ($items as $i => $it) {
            $perm = !empty($it['id']) ? 'calendar.timesheet-review.edit' : 'calendar.timesheet-review.create';
            if (!$this->menuAllowed($perm)) {
                return $this->forbidden();
            }
            $v = validator((array) $it, self::ENTRY_RULES);
            if ($v->fails()) {
                return response()->json(['success' => false, 'row' => $i, 'message' => 'Row ' . ($i + 1) . ': ' . $v->errors()->first(), 'errors' => $v->errors()], 422);
            }
        }
        if ($blocked = $this->closedPeriodMessage((int) $request->year, (int) $request->month)) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        // Tumpang tindih antar baris yang disimpan bersamaan diperiksa di sini, karena
        // pemeriksaan basis data sengaja tidak menghitung baris-baris ini (tukar jam antar baris tetap boleh).
        for ($i = 0; $i < count($items); $i++) {
            for ($j = $i + 1; $j < count($items); $j++) {
                if (substr((string) $items[$i]['date'], 0, 10) === substr((string) $items[$j]['date'], 0, 10)
                    && $items[$i]['start_time'] < $items[$j]['end_time'] && $items[$i]['end_time'] > $items[$j]['start_time']) {
                    return response()->json(['success' => false, 'row' => $j, 'message' => 'Row ' . ($j + 1) . ': this time overlaps row ' . ($i + 1) . '.'], 422);
                }
            }
        }
        $excludeIds = array_values(array_filter(array_map(fn ($it) => (int) ($it['id'] ?? 0), $items)));

        $saved = [];
        try {
            DB::transaction(function () use ($items, $ctx, $s, $excludeIds, &$saved) {
                foreach ($items as $i => $it) {
                    try {
                        $ts = $this->persistEntry($it, $ctx, $s, $excludeIds);
                    } catch (TimesheetReviewException $e) {
                        throw new TimesheetReviewException('Row ' . ($i + 1) . ': ' . $e->getMessage(), (string) $i, $e->status);
                    }
                    $saved[] = ['id' => $ts->id, 'status' => $ts->status];
                }
            });
        } catch (TimesheetReviewException $e) {
            return response()->json(['success' => false, 'row' => ctype_digit($e->field) ? (int) $e->field : null, 'message' => $e->getMessage() . ' Nothing was saved.'], $e->status);
        }
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review bulk correction', ['count' => count($saved), 'by_employee_id' => $user?->id, 'employee_id' => (int) $ctx['employee_id'], 'project_id' => (int) $ctx['project_id']]);

        return response()->json(['success' => true, 'saved' => $saved, 'count' => count($saved)]);
    }

    /**
     * Validasi bisnis dan simpan satu entri (dipakai simpan satuan dan massal).
     * Pemanggil sudah memeriksa izin, validasi bentuk data, dan periode tertutup.
     *
     * @param  int[]  $excludeIds  id entri yang ikut disimpan bersamaan, tidak dihitung pada cek tumpang tindih
     * @throws TimesheetReviewException
     */
    private function persistEntry(array $in, array $ctx, array $s, array $excludeIds = []): Timesheet
    {
        $range = ReportingPeriod::dateRange((int) $ctx['year'], (int) $ctx['month']);
        $date  = Carbon::parse($in['date'])->startOfDay();
        if ($date->lt($range['start']->copy()->startOfDay()) || $date->gt($range['end']->copy()->startOfDay())) {
            throw new TimesheetReviewException('The date must be inside the selected period.', 'date');
        }
        if ($in['end_time'] <= $in['start_time']) {
            throw new TimesheetReviewException('End time must be after start time.', 'end_time');
        }
        if (!DB::table('delivery_project_employee')->where('delivery_projects_id', $ctx['project_id'])->where('employee_id', $ctx['employee_id'])->exists()) {
            throw new TimesheetReviewException('This employee is not a member of the project.', 'employee_id');
        }

        $id = !empty($in['id']) ? (int) $in['id'] : null;
        $skip = $excludeIds ?: ($id ? [$id] : []);
        $overlap = DB::table('timesheets')->where('employee_id', $ctx['employee_id'])
            ->whereDate('date', $date->toDateString())->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNotNull('delivery_projects_id')->orWhere('is_non_project', 1))
            ->when($skip, fn ($q) => $q->whereNotIn('id', $skip))
            ->whereIn('status', ['draft', 'submitted', 'approved'])
            ->where('start_time', '<', $in['end_time'] . ':00')->where('end_time', '>', $in['start_time'] . ':00')->exists();
        if ($overlap) {
            throw new TimesheetReviewException('This time overlaps another project entry of the employee on the same day.', 'start_time');
        }

        $ts = $id ? Timesheet::find($id) : new Timesheet();
        if ($id && (!$ts || (int) $ts->employee_id !== (int) $ctx['employee_id'] || (int) $ts->delivery_projects_id !== (int) $ctx['project_id'])) {
            throw new TimesheetReviewException('Entry not found.', 'id', 404);
        }

        // Batas karakter hanya dipaksakan pada teks yang berubah, supaya data lama yang
        // lebih panjang tidak menghalangi koreksi kolom lain.
        $desc = trim((string) $in['description']);
        $loc  = trim((string) ($in['location'] ?? ''));
        if ($desc !== trim((string) $ts->description) && mb_strlen($desc) > $s['limit_activity']) {
            throw new TimesheetReviewException("Activity description is limited to {$s['limit_activity']} characters.", 'description');
        }
        // Aturan Location yang sama dengan form isi timesheet: Remote memilih dari daftar,
        // On-site memakai lokasi gedung project.
        $rule = ['delivery_projects_id' => (int) $ctx['project_id'], 'presence' => $in['presence'], 'location' => $loc];
        [$locationError, $fixedLocation] = TimesheetFormService::applyLocationRule($rule, $ts->exists ? $ts : null, true);
        if ($locationError) {
            throw new TimesheetReviewException($locationError, 'location');
        }
        $loc = trim((string) $rule['location']);
        if (!$fixedLocation && $loc !== trim((string) $ts->location) && mb_strlen($loc) > $s['limit_location']) {
            throw new TimesheetReviewException("Location is limited to {$s['limit_location']} characters.", 'location');
        }

        $mode = $in['approved_edit'] ?? $s['approved_edit'];
        // Project pilot alur bertingkat punya pilihan sendiri untuk edit setelah approval.
        $flowCfg = \App\Services\TimesheetApprovalFlow::settings();
        if ($flowCfg['edit_after_approval'] !== 'follow' && !isset($in['approved_edit'])
            && app(\App\Services\TimesheetApprovalFlow::class)->appliesTo((int) $ctx['project_id'], $date->toDateString(), $flowCfg)) {
            $mode = $flowCfg['edit_after_approval'];
        }
        // Hybrid sudah dihapus; hanya entri lama yang memang Hybrid yang boleh tetap begitu.
        if ($in['presence'] === 'hybrid' && (!$ts->exists || strtolower((string) $ts->presence) !== 'hybrid')) {
            throw new TimesheetReviewException('Presence must be On-site or Remote.', 'presence');
        }
        $wasApproved = $ts->exists && $ts->status === 'approved';

        $ts->fill([
            'employee_id' => (int) $ctx['employee_id'],
            'delivery_projects_id' => (int) $ctx['project_id'],
            'is_non_project' => false,
            'date' => $date->toDateString(),
            'start_time' => $in['start_time'] . ':00',
            'end_time' => $in['end_time'] . ':00',
            'presence' => $in['presence'],
            'location' => $loc !== '' ? $loc : null,
            'description' => $desc,
            'period_year' => (int) $ctx['year'],
            'period_month' => (int) $ctx['month'],
        ]);
        if (!$ts->exists) {
            $ts->is_without_activity = true; // entri lama mempertahankan nilainya
            $ts->status = 'submitted';
        } elseif ($wasApproved && $mode === 'reapprove') {
            $ts->status = 'submitted';
            $ts->approved_by = null;
            $ts->approved_at = null;
        }
        // Lewat Eloquent: durasi dihitung otomatis dan perubahan tercatat di Audit Log beserta alasannya.
        AuditObserver::$reason = ($ctx['reason'] ?? null);
        try {
            $ts->save();
        } finally {
            AuditObserver::$reason = null;
        }

        // Alur bertingkat: baris yang kembali ke submitted masuk paket (atau memulai paket baru dari level 1).
        if ($ts->status === 'submitted') {
            $flow = app(\App\Services\TimesheetApprovalFlow::class);
            if ($flow->usesPackage($ts)) {
                $flow->onRowSubmitted((int) $ts->employee_id, (int) $ts->delivery_projects_id, (string) $ts->date, (int) $ts->employee_id);
            }
        }

        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review correction', [
            'timesheet_id' => $ts->id, 'by_employee_id' => $user?->id, 'reason' => ($ctx['reason'] ?? null),
            'approved_edit' => $wasApproved ? $mode : null,
        ]);

        return $ts;
    }
    public function deleteEntry(Request $request, int $id)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.delete')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => $this->reasonRule(), 'employee_id' => 'required|integer', 'project_id' => 'required|integer']);
        $ts = Timesheet::find($id);
        if (!$ts || (int) $ts->employee_id !== (int) $request->employee_id || (int) $ts->delivery_projects_id !== (int) $request->project_id) {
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
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review delete', ['timesheet_id' => $id, 'by_employee_id' => $user?->id, 'reason' => $request->reason]);

        return response()->json(['success' => true]);
    }

    /** Kolom GPS dikosongkan, titik aslinya disimpan di gps_original supaya bisa dikembalikan. */
    private static function gpsCleared(Timesheet $ts): array
    {
        return [
            'gps_original' => [
                'latitude' => $ts->gps_latitude, 'longitude' => $ts->gps_longitude, 'accuracy' => $ts->gps_accuracy,
                'captured_at' => $ts->gps_captured_at?->toDateTimeString(), 'address' => $ts->gps_address,
            ],
            'gps_latitude' => null, 'gps_longitude' => null, 'gps_accuracy' => null, 'gps_captured_at' => null, 'gps_address' => null,
        ];
    }

    /** Kembalikan titik GPS yang pernah dihapus pada satu entri. Alasan mengikuti pengaturan per entri. */
    public function restoreGps(Request $request, int $id)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.edit')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => $this->reasonRule(), 'employee_id' => 'required|integer', 'project_id' => 'required|integer']);
        $ts = Timesheet::find($id);
        if (!$ts || (int) $ts->employee_id !== (int) $request->employee_id || (int) $ts->delivery_projects_id !== (int) $request->project_id) {
            return response()->json(['success' => false, 'message' => 'Entry not found.'], 404);
        }
        if ($ts->gps_original === null) {
            return response()->json(['success' => false, 'message' => 'This entry has no removed GPS location to restore.'], 422);
        }
        $p = ReportingPeriod::periodFor(Carbon::parse($ts->date));
        if ($blocked = $this->closedPeriodMessage($p['year'], $p['month'])) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        AuditObserver::$reason = $request->reason;
        try {
            $ts->fill(self::gpsRestored($ts))->save();
        } finally {
            AuditObserver::$reason = null;
        }
        // Kota GPS kembali tercetak di form, jadi tanda tangan periode ini tidak berlaku lagi.
        app(TimesheetSignatureService::class)->remove((int) $ts->employee_id, (int) $ts->delivery_projects_id, $p['year'], $p['month']);
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review GPS restored', ['timesheet_id' => $id, 'by_employee_id' => $user?->id, 'reason' => $request->reason]);

        return response()->json(['success' => true]);
    }

    /** Kembalikan titik GPS semua entri periode ini yang pernah dihapus. Selalu wajib alasan. */
    public function restoreAllGps(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.edit')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => 'required|string|min:3|max:500']);
        [$e, $p, $y, $m] = $this->scope($request);
        if ($blocked = $this->closedPeriodMessage($y, $m)) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        $range = ReportingPeriod::dateRange($y, $m);
        $entries = Timesheet::where('employee_id', $e)->where('delivery_projects_id', $p)
            ->whereBetween('date', [$range['start']->toDateString(), $range['end']->toDateString()])
            ->whereNotNull('gps_original')->limit(500)->get();
        if ($entries->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No removed GPS location to restore.'], 422);
        }
        AuditObserver::$reason = $request->reason;
        try {
            DB::transaction(function () use ($entries) {
                foreach ($entries as $ts) {
                    $ts->fill(self::gpsRestored($ts))->save();
                }
            });
        } finally {
            AuditObserver::$reason = null;
        }
        app(TimesheetSignatureService::class)->remove($e, $p, $y, $m);
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review GPS restored (all)', ['count' => $entries->count(), 'by_employee_id' => $user?->id, 'employee_id' => $e, 'project_id' => $p, 'period' => "{$y}-{$m}", 'reason' => $request->reason]);

        return response()->json(['success' => true, 'count' => $entries->count()]);
    }

    private static function gpsRestored(Timesheet $ts): array
    {
        $g = (array) $ts->gps_original;

        return [
            'gps_latitude' => $g['latitude'] ?? null, 'gps_longitude' => $g['longitude'] ?? null, 'gps_accuracy' => $g['accuracy'] ?? null,
            'gps_captured_at' => $g['captured_at'] ?? null, 'gps_address' => $g['address'] ?? null, 'gps_original' => null,
        ];
    }

    /** Hapus titik GPS sebuah entri; titiknya disimpan dan bisa dikembalikan (Restore GPS). */
    public function removeGps(Request $request, int $id)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.edit')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => $this->reasonRule(), 'employee_id' => 'required|integer', 'project_id' => 'required|integer']);
        $ts = Timesheet::find($id);
        if (!$ts || (int) $ts->employee_id !== (int) $request->employee_id || (int) $ts->delivery_projects_id !== (int) $request->project_id) {
            return response()->json(['success' => false, 'message' => 'Entry not found.'], 404);
        }
        if ($ts->gps_latitude === null && $ts->gps_longitude === null && !$ts->gps_address) {
            return response()->json(['success' => false, 'message' => 'This entry has no GPS location.'], 422);
        }
        $p = ReportingPeriod::periodFor(Carbon::parse($ts->date));
        if ($blocked = $this->closedPeriodMessage($p['year'], $p['month'])) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        AuditObserver::$reason = $request->reason;
        try {
            $ts->fill(self::gpsCleared($ts))->save();
        } finally {
            AuditObserver::$reason = null;
        }
        // Kota GPS tercetak di form, jadi tanda tangan periode ini tidak berlaku lagi.
        app(TimesheetSignatureService::class)->remove((int) $ts->employee_id, (int) $ts->delivery_projects_id, $p['year'], $p['month']);
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review GPS removed', ['timesheet_id' => $id, 'by_employee_id' => $user?->id, 'reason' => $request->reason]);

        return response()->json(['success' => true]);
    }

    /** Hapus titik GPS semua entri orang, project, dan periode ini sekaligus. */
    public function removeAllGps(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.edit')) {
            return $this->forbidden();
        }
        $request->validate(['reason' => 'required|string|min:3|max:500']);
        [$e, $p, $y, $m] = $this->scope($request);
        if ($blocked = $this->closedPeriodMessage($y, $m)) {
            return response()->json(['success' => false, 'message' => $blocked], 403);
        }
        $range = ReportingPeriod::dateRange($y, $m);
        $entries = Timesheet::where('employee_id', $e)->where('delivery_projects_id', $p)
            ->whereBetween('date', [$range['start']->toDateString(), $range['end']->toDateString()])
            ->where(fn ($q) => $q->whereNotNull('gps_latitude')->orWhereNotNull('gps_longitude')->orWhereNotNull('gps_address'))
            ->limit(500)->get();
        if ($entries->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No entry in this period has a GPS location.'], 422);
        }
        // Satu transaksi: semua titik terhapus atau tidak ada yang berubah. Lewat Eloquent agar tiap entri tercatat di Audit Log.
        AuditObserver::$reason = $request->reason;
        try {
            DB::transaction(function () use ($entries) {
                foreach ($entries as $ts) {
                    $ts->fill(self::gpsCleared($ts))->save();
                }
            });
        } finally {
            AuditObserver::$reason = null;
        }
        app(TimesheetSignatureService::class)->remove($e, $p, $y, $m);
        $user = SessionUser::fromSession(session('user'));
        Log::info('Timesheet review GPS removed (all)', ['count' => $entries->count(), 'by_employee_id' => $user?->id, 'employee_id' => $e, 'project_id' => $p, 'period' => "{$y}-{$m}", 'reason' => $request->reason]);

        return response()->json(['success' => true, 'count' => $entries->count()]);
    }

    /** Pasang tanda tangan karyawan dan PM dari master data ke form periode ini. */
    public function generateSignature(Request $request)
    {
        $me = SessionUser::fromSession(session('user'));
        if (!$this->menuAllowed('calendar.timesheet-review.sign') || !$me || $me->type !== 'employee') {
            return $this->forbidden();
        }
        [$e, $p, $y, $m] = $this->scope($request);
        try {
            $result = app(TimesheetSignatureService::class)->generate($me->id, $e, $p, $y, $m);
        } catch (TimesheetReviewException $ex) {
            return response()->json(['success' => false, 'message' => $ex->getMessage()], $ex->status);
        }
        Log::info('Timesheet signature generated', ['by_employee_id' => $me->id, 'employee_id' => $e, 'project_id' => $p, 'period' => "{$y}-{$m}", 'roles' => $result['done']]);

        return response()->json(['success' => true] + $result);
    }

    public function removeSignature(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.sign')) {
            return $this->forbidden();
        }
        [$e, $p, $y, $m] = $this->scope($request);
        $count = app(TimesheetSignatureService::class)->remove($e, $p, $y, $m);
        Log::info('Timesheet signature removed', ['by_employee_id' => SessionUser::fromSession(session('user'))?->id, 'employee_id' => $e, 'project_id' => $p, 'period' => "{$y}-{$m}", 'count' => $count]);

        return response()->json(['success' => true, 'count' => $count]);
    }

    public function saveSettings(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.settings')) {
            return $this->forbidden();
        }
        $max = TimesheetFormService::HARD_MAX;
        $v = $request->validate([
            'limit_activity' => 'required|integer|min:20|max:' . $max['limit_activity'],
            'limit_location' => 'required|integer|min:8|max:' . $max['limit_location'],
            'layout_activity' => 'sometimes|in:auto,one,two',
            'layout_location' => 'sometimes|in:auto,one,two',
            'enforce_activity' => 'sometimes|boolean',
            'enforce_location' => 'sometimes|boolean',
            'approved_edit' => 'required|in:reapprove,keep',
            'allow_closed_period' => 'required|boolean',
            'approver_source' => 'sometimes|in:' . implode(',', TimesheetFormService::APPROVER_SOURCES),
            'approver_fallback_employee_id' => 'nullable|integer|exists:employee,employee_id',
            'approver_fallback_title' => 'nullable|string|max:40',
            'gps_city_daily' => 'sometimes|boolean',
            'gps_city_preview' => 'sometimes|boolean',
            'gps_city_export' => 'sometimes|boolean',
            'require_reason' => 'sometimes|boolean',
            'require_confirm' => 'sometimes|boolean',
        ]);
        foreach ($v as $k => $val) {
            $val = is_bool($val) ? (int) $val : $val;
            AppConfig::set('timesheet_review.' . $k, $val === null ? '' : (string) $val, 'Timesheet Review');
        }
        \Illuminate\Support\Facades\Cache::forget(TimesheetFormService::CACHE_KEY);

        return response()->json(['success' => true, 'settings' => TimesheetFormService::settings()]);
    }

    /** Pencarian karyawan untuk pengaturan approver cadangan. */
    public function employeeSearch(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.settings')) {
            return $this->forbidden();
        }
        $q = trim((string) $request->query('q'));
        $rows = DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $x->where('e.eci', 'like', "%{$q}%")->orWhere('b.first_name', 'like', "%{$q}%")->orWhere('b.last_name', 'like', "%{$q}%");
            }))
            ->orderBy('b.first_name')->limit(50)
            ->get(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name'])
            ->map(fn ($r) => ['employee_id' => (int) $r->employee_id, 'label' => trim($r->eci . ' - ' . TimesheetFormService::personName($r->first_name, $r->last_name))]);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function exportExcel(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.export')) {
            return $this->forbidden();
        }
        [$form, $name] = $this->formForExport($request);

        return Excel::download(new TimesheetProjectFormExport($form), $name . '.xlsx');
    }

    public function exportPdf(Request $request)
    {
        if (!$this->menuAllowed('calendar.timesheet-review.export')) {
            return $this->forbidden();
        }
        [$form, $name] = $this->formForExport($request);

        return TimesheetFormService::pdf($form)->download($name . '.pdf');
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function formForExport(Request $request): array
    {
        [$e, $p, $y, $m] = $this->scope($request);
        $form = $this->forms->build($e, $p, $y, $m, (bool) TimesheetFormService::settings()['gps_city_export']);
        abort_if(!$form, 404, 'Employee or project not found.');
        $form = app(TimesheetSignatureService::class)->attach($form);
        return [$form, \App\Support\ExportFileName::resolve($request->query('file_name'), $form['file_name'])];
    }

    private function scope(Request $request): array
    {
        $request->validate([
            'employee_id' => 'required|integer', 'project_id' => 'required|integer',
            'year' => 'required|integer|min:2020|max:2100', 'month' => 'required|integer|between:1,12',
        ]);

        return [(int) $request->employee_id, (int) $request->project_id, (int) $request->year, (int) $request->month];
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

    /** Pesan penolakan bila periode tertutup dan pengaturan tidak mengizinkan koreksi; null bila boleh. */
    private function closedPeriodMessage(int $year, int $month): ?string
    {
        if (TimesheetFormService::settings()['allow_closed_period']) {
            return null;
        }
        $period = ReportingPeriod::where('year', $year)->where('month', $month)->first();
        if ($period && $period->isProjectOpen()) {
            return null;
        }

        return 'This period is closed. Corrections are not allowed in closed periods (see Settings).';
    }

    private function forbidden()
    {
        return response()->json(['success' => false, 'message' => 'Forbidden: your role does not allow this action.'], 403);
    }

    private function invalid(string $field, string $message)
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => [$field => [$message]]], 422);
    }
}
