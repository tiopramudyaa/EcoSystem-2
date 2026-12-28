<?php

namespace App\Http\Controllers;

use App\Enums\RoleId;
use App\Http\Controllers\Concerns\ChecksMenuAccess;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\PeriodAuditLog;
use App\Models\PeriodLateExceptionRequest;
use App\Models\TimesheetBackdateRequest;
use Carbon\Carbon;
use App\Models\ReportingPeriod;
use App\Services\PeriodService;
use App\Services\TimesheetBackdateService;
use App\Support\LateAccessApproval;
use App\Support\LateAccessSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PeriodManagementController extends Controller
{
    use ChecksMenuAccess;

    /**
     * Izin Period Management seluruhnya lewat Menu Access (tidak ada RoleId di sini):
     *  - rpmo.periods                          : boleh membuka halaman (tanpa izin lain = hanya baca + audit log)
     *  - rpmo.periods.manage-global            : buat/ubah/hapus periode, buka/tutup global, force close, putusan akses terlambat tingkat RPMO
     *  - rpmo.periods.manage-project / -support: buka/tutup bagian domain itu dan putusan akses terlambat tingkat Head untuk domain itu
     * Pemegang timesheet.late-access.view-project (lihat saja, Calendar > Timesheets) juga membaca daftar
     * akses terlambat domain Project lewat API di sini, tanpa memutuskan.
     * Domain Closed Period dipilih pemohon di form ("Untuk timesheet": Project / Support), dibatasi pilihan yang
     * sesuai dengan dirinya (PeriodService::lateAccessDomains). Back Date selalu Project.
     */
    private const PERM_PAGE   = 'rpmo.periods';
    private const PERM_GLOBAL = 'rpmo.periods.manage-global';
    private const PERM_DOMAIN = [
        PeriodService::DOMAIN_PROJECT => 'rpmo.periods.manage-project',
        PeriodService::DOMAIN_SUPPORT => 'rpmo.periods.manage-support',
    ];

    public function __construct(private PeriodService $svc) {}

    private function canManageGlobal(): bool
    {
        return $this->menuAllowed(self::PERM_GLOBAL);
    }

    /**
     * Role yang memegang sebuah izin menu, untuk menentukan siapa yang diberi tahu. Administrator tidak ikut
     * diberi tahu (ia memegang semua izin dan akan kebanjiran pesan), jadi penerima = pemegang izin yang bekerja di alurnya.
     *
     * @return int[]
     */
    private function roleIdsHolding(string $slug): array
    {
        return \DB::table('role_menu as rm')
            ->join('menu as m', 'm.id', '=', 'rm.menu_id')
            ->where('m.slug', $slug)
            ->where('m.is_active', 1)
            ->where('rm.can_view', 1)
            ->where('rm.role_id', '!=', RoleId::EC_ADMINISTRATOR->value)
            ->pluck('rm.role_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Domain yang boleh dikelola aktor ini ('project', 'support', atau keduanya). @return string[] */
    private function managedDomains(): array
    {
        return array_values(array_filter(array_keys(self::PERM_DOMAIN), fn (string $d) => $this->menuAllowed(self::PERM_DOMAIN[$d])));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function sessionUser(): array
    {
        return session('user', []);
    }

    private function actorId(): int
    {
        return (int) ($this->sessionUser()['id'] ?? 0);
    }

    private function actorRoleId(): int
    {
        return (int) ($this->sessionUser()['role']['id'] ?? 0);
    }

    private function unauthorized(string $msg = 'Unauthorized.'): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $msg], 403);
    }

    private function invalid(string $msg): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $msg], 422);
    }

    // ── Notification helpers ───────────────────────────────────────────────────

    /** Resolve the display name of the current actor. */
    private function actorName(): string
    {
        $actor = Employee::with('basicData')->where('employee_id', $this->actorId())->first();
        return $actor?->basicData?->full_name ?? "EMP#{$this->actorId()}";
    }

    /**
     * Create a notification record for one recipient.
     *
     * @param int    $toId      recipient employee_id
     * @param string $type      notification type constant
     * @param string $fromName  sender display name
     * @param string $preview   short message body
     * @param string $link      URL the user is taken to on click
     */
    private function notify(int $toId, string $type, string $fromName, string $preview, string $link): void
    {
        Notification::create([
            'employee_id'      => $toId,
            'type'             => $type,
            'from_employee_id' => $this->actorId(),
            'from_name'        => $fromName,
            'preview'          => $preview,
            'link'             => $link,
            'is_read'          => false,
        ]);
    }

    /** Notify every active employee that holds one of the given role IDs. */
    private function notifyRoles(array $roleIds, string $type, string $fromName, string $preview, string $link): void
    {
        Employee::withAnyRole($roleIds)
            ->pluck('employee_id')
            ->each(fn ($id) => $this->notify($id, $type, $fromName, $preview, $link));
    }

    // ── Web view ──────────────────────────────────────────────────────────────

    public function index()
    {
        if (!$this->menuAllowed(self::PERM_PAGE)) {
            abort(403, 'Access denied. You do not have permission to open period management.');
        }

        $canManageGlobal = $this->canManageGlobal();
        $manageDomains   = $this->managedDomains();
        $lateInTimesheets = LateAccessApproval::projectHeadUsesTimesheets(Employee::find($this->actorId()));
        $periods = ReportingPeriod::orderBy('year', 'desc')->orderBy('month', 'desc')->get();
        $active  = ReportingPeriod::getActive();

        // Period created but not yet opened globally (waiting for RPMO to open)
        $pending = ReportingPeriod::where('global_status', 'not_open')
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->first();

        // Karyawan yang bisa diberi akses terlambat: anggota domain yang dikelola aktor ini.
        $domainRoleIds = [];
        if (in_array(PeriodService::DOMAIN_PROJECT, $manageDomains, true)) {
            $domainRoleIds[] = RoleId::DELIVERY_PROJECT_USER->value;
        }
        if (in_array(PeriodService::DOMAIN_SUPPORT, $manageDomains, true)) {
            $domainRoleIds[] = RoleId::DELIVERY_SUPPORT_USER->value;
        }
        $domainEmployees = $domainRoleIds
            ? Employee::withAnyRole($domainRoleIds)->with('basicData')->orderBy('employee_id')->get(['employee_id'])
            : collect();

        return view('rpmo.periods.index', compact('lateInTimesheets', 'periods', 'active', 'pending', 'canManageGlobal', 'manageDomains', 'domainEmployees'));
    }

    // ── Superadmin check ──────────────────────────────────────────────────────


    // ── API: Create period (RPMO / Admin) ─────────────────────────────────────

    public function store(Request $request): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to create periods.');
        }

        $data = $request->validate([
            'year'       => 'required|integer|min:2020|max:2100',
            'month'      => 'required|integer|min:1|max:12',
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date',
        ]);

        try {
            $period = $this->svc->createPeriod(
                $data['year'],
                $data['month'],
                $data['start_date'],
                $data['end_date'],
                $this->actorId(),
                $this->actorRoleId()
            );
            return response()->json([
                'success' => true,
                'message' => 'Period created successfully.',
                'data'    => $period,
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Open global (RPMO / Admin) ──────────────────────────────────────

    public function openGlobal(ReportingPeriod $period): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to open periods globally.');
        }

        try {
            $this->svc->openGlobal($period, $this->actorId(), $this->actorRoleId());
            return response()->json([
                'success' => true,
                'message' => "Period {$period->getLabel()} opened globally.",
                'data'    => $period->fresh(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Close global (RPMO / Admin) ─────────────────────────────────────

    public function closeGlobal(ReportingPeriod $period): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to close periods globally.');
        }

        try {
            $this->svc->closeGlobal($period, $this->actorId(), $this->actorRoleId());
            return response()->json([
                'success' => true,
                'message' => "Period {$period->getLabel()} closed globally.",
                'data'    => $period->fresh(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Force close domain (RPMO / Admin) ───────────────────────────────

    public function forceCloseDomain(Request $request, ReportingPeriod $period): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to force-close domains.');
        }

        $data = $request->validate(['domain' => 'required|in:project,support']);

        try {
            $this->svc->forceCloseDomain($period, $data['domain'], $this->actorId(), $this->actorRoleId());
            return response()->json([
                'success' => true,
                'message' => ucfirst($data['domain']) . " domain force-closed for {$period->getLabel()}.",
                'data'    => $period->fresh(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Open domain (Project/Support Head / Admin) ──────────────────────

    public function openDomain(Request $request, ReportingPeriod $period): JsonResponse
    {
        $roleId  = $this->actorRoleId();
        $domains = $this->managedDomains();

        if (!$domains) {
            return $this->unauthorized('You do not have permission to open domain periods.');
        }

        // Satu domain: dipakai langsung. Dua domain: domain wajib dikirim dan harus salah satu yang dikelola.
        $domain = count($domains) === 1 ? $domains[0] : $request->input('domain');
        if (!in_array($domain, $domains, true)) {
            return $this->invalid('Domain parameter must be "project" or "support".');
        }

        try {
            $this->svc->openDomain($period, $domain, $this->actorId(), $roleId);
            return response()->json([
                'success' => true,
                'message' => ucfirst($domain) . " domain opened for {$period->getLabel()}.",
                'data'    => $period->fresh(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Close domain (Project/Support Head / Admin) ─────────────────────

    public function closeDomain(Request $request, ReportingPeriod $period): JsonResponse
    {
        $roleId  = $this->actorRoleId();
        $domains = $this->managedDomains();

        if (!$domains) {
            return $this->unauthorized('You do not have permission to close domain periods.');
        }

        // Satu domain: dipakai langsung. Dua domain: domain wajib dikirim dan harus salah satu yang dikelola.
        $domain = count($domains) === 1 ? $domains[0] : $request->input('domain');
        if (!in_array($domain, $domains, true)) {
            return $this->invalid('Domain parameter must be "project" or "support".');
        }

        try {
            $this->svc->closeDomain($period, $domain, $this->actorId(), $roleId);
            return response()->json([
                'success' => true,
                'message' => ucfirst($domain) . " domain closed for {$period->getLabel()}.",
                'data'    => $period->fresh(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Audit logs ───────────────────────────────────────────────────────

    public function auditLogs(ReportingPeriod $period): JsonResponse
    {
        if (!$this->menuAllowed(self::PERM_PAGE)) {
            return $this->unauthorized();
        }

        $logs = PeriodAuditLog::where('period_id', $period->id)
            ->with(['actor.basicData'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($log) => [
                'id'           => $log->id,
                'action'       => $log->action,
                'action_label' => $log->getActionLabel(),
                'action_color' => $log->getActionColor(),
                'is_force'     => $log->is_force,
                'actor_name'   => $log->actor?->basicData?->full_name ?? 'System',
                'actor_role'   => $log->actor_role_id,
                'metadata'     => $log->metadata,
                'created_at'   => $log->created_at?->format('d M Y, H:i'),
            ]);

        return response()->json(['success' => true, 'data' => $logs]);
    }

    // ── Legacy grant/revoke endpoints removed ─────────────────────────────────
    // All late exception access is now request-based (2-level approval).
    // Use POST /api/periods/exception-requests to submit a request.

    // ── API: Update period dates (RPMO / Admin) ───────────────────────────────

    public function updateDates(Request $request, ReportingPeriod $period): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to edit period dates.');
        }

        $data = $request->validate([
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after:start_date',
        ]);

        if (ReportingPeriod::hasOverlap($data['start_date'], $data['end_date'], $period->id)) {
            return $this->invalid('Period dates overlap with an existing period. Please choose a non-overlapping range.');
        }

        $period->start_date = $data['start_date'];
        $period->end_date   = $data['end_date'];
        $period->save();

        PeriodAuditLog::create([
            'period_id'     => $period->id,
            'action'        => 'date_updated',
            'actor_id'      => $this->actorId(),
            'actor_role_id' => $this->actorRoleId(),
            'is_force'      => false,
            'metadata'      => ['start_date' => $data['start_date'], 'end_date' => $data['end_date']],
        ]);

        return response()->json([
            'success' => true,
            'message' => "Period {$period->getLabel()} dates updated.",
            'data'    => $period->fresh(),
        ]);
    }

    // ── API: Delete period (RPMO / Admin) ─────────────────────────────────────

    public function destroy(ReportingPeriod $period): JsonResponse
    {
        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to delete periods.');
        }

        $label = $period->getLabel();

        try {
            // Remove related records before deleting the period itself
            $period->auditLogs()->delete();
            $period->lateExceptions()->delete();
            $period->lateExceptionRequests()->delete();
            $period->delete();
        } catch (\Exception $e) {
            return $this->invalid('Cannot delete period: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => "Period {$label} has been deleted."]);
    }

    // ── API: Active period (used by other pages) ──────────────────────────────

    public function activePeriod(): JsonResponse
    {
        $period = ReportingPeriod::getActive();
        return response()->json(['success' => true, 'data' => $period]);
    }

    // ── API: Closed periods employee can request late access for ─────────────

    /**
     * Domain Closed Period yang boleh dipilih aktor (lihat PeriodService::lateAccessDomains).
     *
     * @return string[]
     */
    private function requestDomains(): array
    {
        $employee = Employee::with('roles')->where('employee_id', $this->actorId())->first();

        return $this->svc->lateAccessDomains(
            $this->svc->getDomainForEmployee((int) $this->actorId()),
            $employee?->getRoleIds() ?? [],
            $this->menuAllowed('timesheet.log.project')
        );
    }

    public function closedPeriods(): JsonResponse
    {
        // Tim Project/Support juga perlu periode yang hanya ditutup di domainnya atau sudah
        // di luar periode berjalan dan sebelumnya; role lain tetap melihat yang closed global.
        $domains   = $this->requestDomains();
        $backdates = app(TimesheetBackdateService::class);

        $periods = ReportingPeriod::orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->get()
            ->filter(fn($p) => $p->global_status === 'closed'
                || collect($domains)->contains(fn ($d) => $backdates->requiresClosedPeriodAccess($p, $d)))
            ->values()
            ->map(fn($p) => [
                'id'         => $p->id,
                'label'      => $p->getLabel(),
                'start_date' => $p->start_date?->format('d M Y'),
                'end_date'   => $p->end_date?->format('d M Y'),
            ]);

        // domains: pilihan "Untuk timesheet" di form (Project / Support).
        return response()->json(['success' => true, 'data' => $periods, 'domains' => $domains]);
    }

    // ── API: Employee submits late exception request ───────────────────────────

    public function createExceptionRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period_id' => 'required|integer|exists:reporting_periods,id',
            'notes'     => LateAccessSettings::reasonRule(),
            'domain'    => 'nullable|in:project,support',
        ], [
            'period_id.required' => 'Please select a period.',
            'period_id.exists'   => 'The selected period no longer exists. Please refresh the page.',
            'notes.required'     => 'Please provide a reason for your request.',
            'notes.max'          => 'The reason may not exceed 1000 characters.',
            'domain.in'          => 'Please choose Project or Support.',
        ]);

        $employeeId = $this->actorId();
        if (!$employeeId) {
            return $this->unauthorized('Your session has expired. Please sign in again.');
        }
        if (!$this->menuAllowed('timesheet.create')) {
            return $this->unauthorized('You do not have permission to request late access. Please contact your administrator.');
        }

        // Domain mengikuti pilihan "Untuk timesheet" di form; tanpa pilihan = domain role utama.
        $domains = $this->requestDomains();
        if (!$domains) {
            return $this->invalid('Late access is not applicable to your main role, because your timesheets are not restricted by reporting periods.');
        }
        $domain = $data['domain'] ?? $this->svc->getDomainForEmployee((int) $this->actorId());
        if (!in_array($domain, $domains, true)) {
            return $this->invalid('You are not allowed to request late access for ' . ucfirst((string) $domain) . ' timesheets.');
        }

        try {
            $req = $this->svc->createLateExceptionRequest(
                (int) $data['period_id'],
                $employeeId,
                $domain,
                $data['notes'] ?? null
            );

            // ── Notify domain heads ───────────────────────────────────────────
            $period      = $req->period ?? ReportingPeriod::find($data['period_id']);
            $periodLabel = $period?->getLabel() ?? "Period #{$data['period_id']}";
            $senderName  = $this->actorName();
            $domainLabel = ucfirst($domain);
            // Tautan mengikuti tempat tiap Head memutuskan.
            $preview = "{$senderName} submitted a late access request for {$periodLabel} ({$domainLabel} domain)." . (!empty($data['notes']) ? " Notes: {$data['notes']}" : '');
            Employee::withAnyRole($this->roleIdsHolding(self::PERM_DOMAIN[$domain]))->get()->each(
                fn (Employee $head) => $this->notify($head->employee_id, 'late_exception_submitted', $senderName, $preview, LateAccessApproval::headLink($head, $domain))
            );

            return response()->json([
                'success' => true,
                'message' => 'Late access request submitted. Waiting for Head approval.',
                'data'    => $this->formatRequest($req),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: Employee views own exception requests ────────────────────────────

    public function myExceptionRequests(): JsonResponse
    {
        $employeeId = $this->actorId();
        if (!$employeeId) {
            return $this->unauthorized();
        }

        $requests = PeriodLateExceptionRequest::where('employee_id', $employeeId)
            ->with(['period', 'head.basicData', 'rpmo.basicData', 'rejectedBy.basicData'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($r) => $this->formatRequest($r));

        return response()->json(['success' => true, 'data' => $requests]);
    }

    // ── API: Head/RPMO lists pending requests ─────────────────────────────────

    public function listExceptionRequests(Request $request): JsonResponse
    {
        $isGlobal    = $this->canManageGlobal();
        $domains     = $this->managedDomains();
        $viewProject = $this->menuAllowed(LateAccessApproval::VIEW_PROJECT);
        // Head Project memutuskan langsung, jadi tidak diberi tombol pengingat walau juga memegang izin lihat saja.
        $canRemind   = $viewProject && !in_array(PeriodService::DOMAIN_PROJECT, $domains, true);

        if (!$isGlobal && !$domains && !$viewProject) {
            return $this->unauthorized('You do not have permission to view Late Access requests.');
        }

        $query = PeriodLateExceptionRequest::with([
            'period', 'employee.basicData', 'head.basicData', 'rpmo.basicData', 'rejectedBy.basicData',
        ]);

        // Pengelola global dan semua domain melihat semuanya. Selain itu: tingkat RPMO melihat
        // pending_rpmo, tingkat Head melihat pending_head pada domain yang dikelolanya.
        // Riwayat (approved/rejected) mengikuti cakupan yang sama. Izin lihat saja Project
        // menambah semua tahap domain Project, tanpa hak memutuskan.
        if (!($isGlobal && count($domains) === count(self::PERM_DOMAIN))) {
            $query->where(function ($w) use ($isGlobal, $domains, $viewProject) {
                if ($isGlobal) {
                    $w->orWhereIn('status', ['pending_rpmo', 'approved', 'rejected']);
                }
                if ($domains) {
                    $w->orWhere(fn ($h) => $h->whereIn('domain', $domains)->whereIn('status', ['pending_head', 'approved', 'rejected']));
                }
                if ($viewProject) {
                    $w->orWhere('domain', PeriodService::DOMAIN_PROJECT);
                }
            });
        }

        $requests = $query->orderBy('created_at', 'desc')
            ->get()
            ->map(fn($r) => $this->formatRequest($r) + [
                'can_decide' => (int) $r->employee_id !== $this->actorId()
                    && LateAccessApproval::canDecide($r->status, $r->domain, $domains, $isGlobal),
            ] + LateAccessApproval::reminder('closed_period', (int) $r->id, $r->status, $r->domain, $canRemind));

        return response()->json(['success' => true, 'data' => $requests]);
    }

    // ── API: Pemantau mengingatkan Head Project ───────────────────────────────

    /**
     * Pemegang izin lihat saja (timesheet.late-access.view-project) mengingatkan Head Project tentang
     * permintaan Project yang masih menunggu Head. Satu kali per 24 jam per permintaan.
     * Hanya mengirim notifikasi: status permintaan tidak pernah diubah (tidak menyetujui, tidak menolak).
     */
    public function remindHead(string $type, int $id): JsonResponse
    {
        if (!$this->actorId() || !$this->menuAllowed(LateAccessApproval::VIEW_PROJECT)) {
            return $this->unauthorized('You do not have permission to send reminders for Late Access requests.');
        }

        // Head Project tidak perlu mengingatkan dirinya sendiri: ia menyetujui atau menolak langsung.
        if (in_array(PeriodService::DOMAIN_PROJECT, $this->managedDomains(), true)) {
            return $this->invalid('Project Heads decide Project requests directly and cannot send reminders.');
        }

        $row = $type === 'back_date'
            ? TimesheetBackdateRequest::with(['employee.basicData', 'project', 'dates'])->find($id)
            : PeriodLateExceptionRequest::with(['employee.basicData', 'period'])->find($id);

        if (!$row || $row->domain !== PeriodService::DOMAIN_PROJECT || $row->status !== 'pending_head') {
            return $this->invalid('A reminder can only be sent for a Project request that is still waiting for Head approval.');
        }

        // Penerima diperiksa dulu supaya jatah 24 jam tidak terpakai bila tidak ada yang bisa diingatkan.
        $heads = Employee::withAnyRole($this->roleIdsHolding(self::PERM_DOMAIN[PeriodService::DOMAIN_PROJECT]))->get();
        if ($heads->isEmpty()) {
            return $this->invalid('No Project Head is available to receive the reminder. Please contact your administrator.');
        }

        if (!Cache::add(LateAccessApproval::reminderKey($type, $id), now()->toIso8601String(), now()->addHours(LateAccessApproval::REMIND_HOURS))) {
            return response()->json([
                'success' => false,
                'message' => 'The Project Head has already been reminded about this request. A new reminder can be sent 24 hours after the previous one.',
            ], 429);
        }

        $requester = $row->employee?->basicData?->full_name ?? "EMP#{$row->employee_id}";
        $what      = $type === 'back_date'
            ? 'Back Date for ' . ($row->project?->name ?? "Project #{$row->delivery_projects_id}")
                . ' (' . $row->dates->map(fn ($d) => $d->date->format('j M Y'))->implode(', ') . ')'
            : 'Closed Period ' . ($row->period?->getLabel() ?? "#{$row->period_id}");
        $sender    = $this->actorName();
        $preview   = "{$sender} reminds you: {$requester}'s {$what} request is still waiting for your approval.";

        $heads->each(
            fn (Employee $head) => $this->notify($head->employee_id, 'late_exception_reminder', $sender, $preview, LateAccessApproval::headLink($head, PeriodService::DOMAIN_PROJECT))
        );

        return response()->json(['success' => true, 'message' => 'Reminder sent to the Project Head.']);
    }

    // ── API: Head approve/reject (Level 1) ────────────────────────────────────

    public function headDecideRequest(Request $request, PeriodLateExceptionRequest $exRequest): JsonResponse
    {
        $roleId  = $this->actorRoleId();
        $domains = $this->managedDomains();

        if (!$domains) {
            return $this->unauthorized('You do not have permission to approve or reject requests at the Head level.');
        }

        // Hanya permintaan pada domain yang dikelola aktor ini
        if (!in_array($exRequest->domain, $domains, true)) {
            return $this->unauthorized('You are not allowed to decide this request because it belongs to a domain you do not manage.');
        }

        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'notes'    => LateAccessApproval::notesRule($request),
        ], [
            'decision.required' => 'Please choose Approve or Reject.',
            'decision.in'       => 'Please choose Approve or Reject.',
            'notes.required'    => 'Please enter your notes before submitting the decision.',
            'notes.max'         => 'The notes may not exceed 1000 characters.',
        ]);

        try {
            $exRequest->load(['period', 'employee.basicData']);
            $periodLabel = $exRequest->period?->getLabel() ?? "Period #{$exRequest->period_id}";
            $empId       = $exRequest->employee_id;
            $empName     = $exRequest->employee?->basicData?->full_name ?? "EMP#{$empId}";
            $headName    = $this->actorName();

            if ($data['decision'] === 'approve') {
                $this->svc->headApproveLateRequest($exRequest, $this->actorId(), $roleId, $data['notes'] ?? null);
                $msg = 'Request approved. Waiting for RPMO approval.';

                // Notify the employee
                $this->notify(
                    $empId,
                    'late_exception_head_approved',
                    $headName,
                    "Your late access request for {$periodLabel} was approved by {$headName}. Waiting for RPMO approval.",
                    '/calendar/timesheets'
                );

                // Notify all RPMO
                $this->notifyRoles(
                    $this->roleIdsHolding(self::PERM_GLOBAL),
                    'late_exception_pending_rpmo',
                    $headName,
                    "{$empName}'s late access request for {$periodLabel} was approved by Head {$headName}. Your review is needed.",
                    LateAccessApproval::PERIOD_LINK
                );
            } else {
                $this->svc->headRejectLateRequest($exRequest, $this->actorId(), $roleId, $data['notes']);
                $msg = 'Request rejected.';

                // Notify the employee
                $this->notify(
                    $empId,
                    'late_exception_head_rejected',
                    $headName,
                    "Your late access request for {$periodLabel} was rejected by {$headName}. Reason: {$data['notes']}",
                    '/calendar/timesheets'
                );
            }

            return response()->json([
                'success' => true,
                'message' => $msg,
                'data'    => $this->formatRequest($exRequest->fresh()),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: RPMO approve/reject (Level 2) ───────────────────────────────────

    public function rpmoDecideRequest(Request $request, PeriodLateExceptionRequest $exRequest): JsonResponse
    {
        $roleId = $this->actorRoleId();

        if (!$this->canManageGlobal()) {
            return $this->unauthorized('You do not have permission to approve or reject requests at the RPMO level.');
        }

        $data = $request->validate([
            'decision'   => 'required|in:approve,reject',
            'notes'      => LateAccessApproval::notesRule($request),
            // Kosong = batas akses dari pengaturan Late Access
            'expires_at' => 'nullable|date|after:now',
        ], [
            'decision.required' => 'Please choose Approve or Reject.',
            'decision.in'       => 'Please choose Approve or Reject.',
            'notes.required'    => 'Please enter your notes before submitting the decision.',
            'notes.max'         => 'The notes may not exceed 1000 characters.',
            'expires_at.date'        => 'The Access Deadline is not a valid date and time.',
            'expires_at.after'       => 'The Access Deadline must be later than the current time.',
        ]);

        try {
            $exRequest->load(['period', 'employee.basicData']);
            $periodLabel = $exRequest->period?->getLabel() ?? "Period #{$exRequest->period_id}";
            $empId       = $exRequest->employee_id;
            $rpmoName    = $this->actorName();

            if ($data['decision'] === 'approve') {
                // Parse the local-time string with the app timezone so the stored value and display both reflect what the user picked
                $expiresAt = !empty($data['expires_at'])
                    ? Carbon::parse($data['expires_at'], config('app.timezone'))
                    : LateAccessSettings::expiry();
                $this->svc->rpmoApproveLateRequest(
                    $exRequest,
                    $this->actorId(),
                    $roleId,
                    $expiresAt,
                    $data['notes'] ?? null
                );
                $msg = 'Late access approved. Access is active until ' . $expiresAt->format('d M Y, H:i') . '.';

                // Notify the employee
                $this->notify(
                    $empId,
                    'late_exception_approved',
                    $rpmoName,
                    "Your late access request for {$periodLabel} has been approved! Access is active until {$expiresAt->format('d M Y, H:i')}.",
                    '/calendar/timesheets'
                );
            } else {
                $this->svc->rpmoRejectLateRequest($exRequest, $this->actorId(), $roleId, $data['notes']);
                $msg = 'Request rejected.';

                // Notify the employee
                $this->notify(
                    $empId,
                    'late_exception_rejected',
                    $rpmoName,
                    "Your late access request for {$periodLabel} was rejected by RPMO {$rpmoName}. Reason: {$data['notes']}",
                    '/calendar/timesheets'
                );
            }

            return response()->json([
                'success' => true,
                'message' => $msg,
                'data'    => $this->formatRequest($exRequest->fresh()),
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->invalid($e->getMessage());
        }
    }

    // ── API: menyetujui beberapa permintaan sekaligus ─────────────────────────

    /**
     * Approve All / Approve Selected. Setiap baris lewat pintu keputusan yang sama dengan Approve
     * satu per satu (izin, kunci baris, notifikasi). Baris yang gagal tidak menghentikan yang lain.
     * level = tahap yang dilihat aktor di layar, supaya baris yang sudah berpindah tahap tidak ikut disetujui.
     */
    public function approveMany(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items'         => 'required|array|min:1|max:200',
            'items.*.type'  => 'required|in:closed_period,back_date',
            'items.*.id'    => 'required|integer',
            'items.*.level' => 'required|in:head,rpmo',
            'notes'         => LateAccessApproval::notesRule($request->merge(['decision' => 'approve'])),
        ], [
            'items.*'        => 'Please select at least one request.',
            'notes.required' => 'Please enter your notes before submitting the decision.',
            'notes.max'      => 'The notes may not exceed 1000 characters.',
        ]);

        $decision = Request::create('/', 'POST', ['decision' => 'approve', 'notes' => $data['notes'] ?? null]);
        $approved = [];
        $failed   = [];

        // Closed Period lebih dulu: Back Date pada periode yang sama bergantung pada aksesnya.
        foreach (collect($data['items'])->sortBy(fn ($i) => $i['type'] === 'closed_period' ? 0 : 1) as $item) {
            $back = $item['type'] === 'back_date';
            $row  = $back ? TimesheetBackdateRequest::find($item['id']) : PeriodLateExceptionRequest::find($item['id']);
            if (!$row) {
                $failed[] = 'A request is no longer available. Please refresh the list.';
                continue;
            }

            $response = match (true) {
                $back && $item['level'] === 'head' => app(TimesheetBackdateController::class)->headDecide($decision, $row),
                $back                              => app(TimesheetBackdateController::class)->rpmoDecide($decision, $row),
                $item['level'] === 'head'          => $this->headDecideRequest($decision, $row),
                default                            => $this->rpmoDecideRequest($decision, $row),
            };
            $result = $response->getData(true);

            if ($result['success'] ?? false) {
                $approved[] = $result;
            } else {
                $failed[] = ($row->employee?->basicData?->full_name ?? "EMP#{$row->employee_id}") . ': ' . ($result['message'] ?? 'could not be approved.');
            }
        }

        $count   = count($approved);
        $message = $count === 1 ? $approved[0]['message'] : "{$count} requests approved.";
        if ($count > 1) {
            $until = array_unique(array_filter(array_map(fn ($r) => $r['data']['status'] === 'approved' ? $r['data']['expires_at'] : null, $approved)));
            $message .= match (count($until)) {
                0       => ' Waiting for RPMO approval.',
                1       => ' Access is active until ' . reset($until) . '.',
                default => ' The access end of each request is shown on the Approved tab.',
            };
        }
        if ($failed) {
            $message = ($count ? $message . ' ' : '') . count($failed) . ' could not be approved. ' . implode(' ', array_unique($failed));
        }

        return response()->json(['success' => $count > 0, 'message' => $message, 'approved' => $count, 'failed' => count($failed)], $count ? 200 : 422);
    }

    // ── API: pengaturan Late Access ───────────────────────────────────────────

    public function saveLateAccessSettings(Request $request): JsonResponse
    {
        if (!LateAccessApproval::canManageSettings(Employee::find($this->actorId()))) {
            return $this->unauthorized('You do not have permission to change the Late Access settings.');
        }

        $data = $request->validate(LateAccessSettings::rules(), LateAccessSettings::messages());

        return response()->json([
            'success' => true,
            'message' => 'Late Access settings saved. They apply to approvals from now on.',
            'data'    => LateAccessSettings::save($data),
        ]);
    }

    // ── Private: format a request record for API response ────────────────────

    private function formatRequest(PeriodLateExceptionRequest $r): array
    {
        return [
            'id'               => $r->id,
            'period_id'        => $r->period_id,
            'period_label'     => $r->period?->getLabel(),
            'period_start'     => $r->period?->start_date?->format('d M Y'),
            'period_end'       => $r->period?->end_date?->format('d M Y'),
            'employee_id'      => $r->employee_id,
            'employee_name'    => $r->employee?->basicData?->full_name ?? "EMP#{$r->employee_id}",
            'domain'           => $r->domain,
            'notes'            => $r->notes,
            'status'           => $r->status,
            'status_label'     => $r->getStatusLabel(),
            'sort_at'          => $r->created_at?->toIso8601String(),
            'status_color'     => $r->getStatusColor(),
            'is_access_active' => $r->isAccessActive(),
            'is_expired'       => $r->isExpired(),
            'expires_at'       => $r->expires_at?->setTimezone(config('app.timezone'))->format('d M Y, H:i'),
            'expires_at_iso'   => $r->expires_at?->setTimezone(config('app.timezone'))->toIso8601String(),
            'head_name'        => $r->head?->basicData?->full_name,
            'head_approved_at' => $r->head_approved_at?->format('d M Y, H:i'),
            'head_notes'       => $r->head_notes,
            'rpmo_name'        => $r->rpmo?->basicData?->full_name,
            'rpmo_approved_at' => $r->rpmo_approved_at?->format('d M Y, H:i'),
            'rpmo_notes'       => $r->rpmo_notes,
            'rejected_by'      => $r->rejectedBy?->basicData?->full_name,
            'rejected_at'      => $r->rejected_at?->format('d M Y, H:i'),
            'rejection_notes'  => $r->rejection_notes,
            'created_at'       => $r->created_at?->format('d M Y, H:i'),
        ];
    }
}
