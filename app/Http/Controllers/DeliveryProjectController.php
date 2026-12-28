<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DeliveryProject;
use App\Models\DeliveryProjectCost;
use App\Models\DeliveryProjectType;
use App\Models\Employee;
use App\Models\EmployeeBasicData;
use App\Models\Document;
use App\Models\DeliveryProjectPlanning;
use App\Models\DeliveryProjectPhase;
use App\Models\DeliveryProjectActivity;
use App\Models\DeliveryProjectPaymentTerm;
use App\Models\DeliveryProjectDocumentFolder;
use App\Services\OneDriveService;
use App\Services\ProjectDocumentFolderService;
use App\Services\ProjectReminderService;
use App\Support\ProjectManagerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DeliveryProjectController extends Controller
{
    /** Lihat ProjectManagerAccess::listableProjectIds(). */
    private function listableProjectIds(): ?array
    {
        return ProjectManagerAccess::listableProjectIds(session('user.id'));
    }

    public function index()
    {
        $onlyIds = $this->listableProjectIds();

        $projects = DeliveryProject::with('client.basicData')
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->orderByLastUpdate()
            ->get();

        // Kolom Progress = "Overall Project Progress" di Project Planning
        // (calculateOverallProgress memakai rumus yang sama). Relasinya di-preload
        // massal supaya tidak N+1 per group/activity.
        DeliveryProject::preloadProgressRelations($projects, true);
        $progress = $projects->mapWithKeys(fn ($p) => [$p->id => (float) $p->calculateOverallProgress()]);

        // Kolom Project Manager = isi Team Members ber-role Project Manager.
        $projectManagers = $this->projectManagerNames($projects);

        return view('delivery.project.projects.index', compact('projects', 'progress', 'projectManagers'));
    }

    /**
     * Nama Project Manager per project, persis seperti yang tampil di tabel
     * Team Members halaman detail: semua baris pivot ber-role "Project Manager"
     * (anggota vendor memakai member_name), ditambah FK-fallback
     * project_manager_id bila employee-nya tidak punya baris pivot sama sekali
     * (project era pra-pivot). Satu project bisa punya lebih dari satu PM.
     *
     * @param  \Illuminate\Support\Collection<int, DeliveryProject>  $projects
     * @return array<int, array<int, string>>  [project_id => [nama, ...]]
     */
    private function projectManagerNames($projects): array
    {
        $projectIds = $projects->pluck('id');
        if ($projectIds->isEmpty()) {
            return [];
        }

        $pivotRows = DB::table('delivery_project_employee')
            ->whereIn('delivery_projects_id', $projectIds)
            ->orderBy('created_at')
            ->get(['delivery_projects_id', 'employee_id', 'member_name', 'role']);

        $pivotEmpIds = $pivotRows->whereNotNull('employee_id')
            ->groupBy('delivery_projects_id')
            ->map(fn ($g) => $g->pluck('employee_id')->map(fn ($id) => (string) $id)->all());

        $pmRows = $pivotRows->where('role', 'Project Manager')->groupBy('delivery_projects_id');

        $employeeIds = $pivotRows->where('role', 'Project Manager')->pluck('employee_id')
            ->merge($projects->pluck('project_manager_id'))
            ->filter()->unique()->values();

        // full_name adalah accessor, jadi di-resolve lewat model, bukan query.
        $names = EmployeeBasicData::whereIn('employee_id', $employeeIds)
            ->get()
            ->mapWithKeys(fn ($b) => [(string) $b->employee_id => $b->full_name]);

        $result = [];
        foreach ($projects as $project) {
            $list = collect();

            $fk = $project->project_manager_id;
            if ($fk && !in_array((string) $fk, $pivotEmpIds[$project->id] ?? [], true)) {
                $list->push($names[(string) $fk] ?? null);
            }

            foreach ($pmRows[$project->id] ?? [] as $row) {
                $list->push($row->employee_id ? ($names[(string) $row->employee_id] ?? null) : $row->member_name);
            }

            $result[$project->id] = $list->map(fn ($n) => trim((string) $n))->filter()->unique()->values()->all();
        }

        return $result;
    }

    /**
     * Export daftar project ke Excel - satu baris per project, lengkap dengan
     * angka progres (aktual, rencana, deviasi, SPI) dan ringkasan tiap section.
     *
     * Filter & sort tabel di halaman list dikerjakan client-side, jadi tombol
     * Export mengirim `ids` = id baris yang sedang terlihat supaya isi file
     * persis sama dengan isi layar. Tanpa `ids`, seluruh project diekspor.
     */
    public function export(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter()
            ->unique()
            ->values();

        // Project Manager tanpa menu Delivery › Project hanya boleh mengekspor
        // project tempat ia PM, apa pun isi `ids`.
        $onlyIds = $this->listableProjectIds();

        // `plannings.stages` + `phases` di-eager load karena dipakai perhitungan
        // progres (weightedProgressRaw) untuk SETIAP project - tanpa ini export
        // memicu query per project per group.
        $projects = DeliveryProject::with(['client.basicData', 'plannings.stages', 'phases'])
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('id', $onlyIds))
            ->orderByLastUpdate()
            ->get();

        // Phase yang tampil untuk semua project dalam satu query (dipakai progressSnapshot per project di bawah).
        DeliveryProject::preloadProgressRelations($projects, true);

        $projectIds = $projects->pluck('id');

        // Nama PIC: kolomnya menyimpan employee_id, sedangkan `full_name` adalah
        // ACCESSOR di EmployeeBasicData (bukan kolom, tidak bisa di-join/where),
        // jadi resolve lewat satu map sekali jalan.
        $employeeIds = $projects->flatMap(fn ($p) => [
            $p->delivery_owner_id,
            $p->delivery_manager_id,
            $p->project_manager_id,
            $p->co_pm_id,
            $p->project_admin_id,
        ])->filter()->unique()->values();

        $employeeNames = EmployeeBasicData::whereIn('employee_id', $employeeIds)
            ->get()
            ->mapWithKeys(fn ($b) => [$b->employee_id => $b->full_name]);

        // Actual Cost = SUM actual_amount seluruh cost item (baris parent menyimpan
        // null, jadi menjumlahkan semua baris = total leaf). Sama dengan angka
        // "Total Actual" di section Plan Cost.
        $actualCosts = DeliveryProjectCost::whereIn('delivery_projects_id', $projectIds)
            ->selectRaw('delivery_projects_id, SUM(actual_amount) AS total')
            ->groupBy('delivery_projects_id')
            ->pluck('total', 'delivery_projects_id');

        $teamCounts = DB::table('delivery_project_employee')
            ->whereIn('delivery_projects_id', $projectIds)
            ->selectRaw('delivery_projects_id, COUNT(*) AS total')
            ->groupBy('delivery_projects_id')
            ->pluck('total', 'delivery_projects_id');

        $documentCounts = DB::table('documents')
            ->whereIn('delivery_projects_id', $projectIds)
            ->selectRaw('delivery_projects_id, COUNT(*) AS total')
            ->groupBy('delivery_projects_id')
            ->pluck('total', 'delivery_projects_id');

        $issueStats  = $this->openTotalStats('delivery_project_issues', $projectIds);
        $riskStats   = $this->openTotalStats('delivery_project_risks', $projectIds);
        $wricefStats = $this->openTotalStats('delivery_project_wricefs', $projectIds);

        // TOP: amount TIDAK dibaca dari kolom tersimpan - nilai turunan itu bisa
        // basi kalau revenue berubah lewat jalur lain. Dihitung ulang di sini,
        // sama seperti resyncAmount() di DeliveryProjectPaymentTermController.
        $paymentTerms = DeliveryProjectPaymentTerm::whereIn('delivery_projects_id', $projectIds)
            ->get()
            ->groupBy('delivery_projects_id');

        // Sama dengan kolom Project Manager di list: diambil dari Team Members.
        $projectManagers = $this->projectManagerNames($projects);

        $rows = $projects->map(function (DeliveryProject $project) use (
            $employeeNames, $actualCosts, $teamCounts, $documentCounts,
            $issueStats, $riskStats, $wricefStats, $paymentTerms, $projectManagers
        ) {
            $revenue    = (float) ($project->revenue ?? 0);
            $actualCost = (float) ($actualCosts[$project->id] ?? 0);
            $actualGp   = $revenue - $actualCost;

            // Sekali hitung untuk keempat angka progres - lihat progressSnapshot().
            $progress = $project->progressSnapshot();

            $activities   = $project->plannings->where('is_group', false);
            $activityDone = $activities->filter(fn ($a) => (float) ($a->progress_percentage ?? 0) >= 100)->count();

            $terms       = $paymentTerms[$project->id] ?? collect();
            $termAmount  = fn ($t) => $t->effectiveAmount($revenue);
            $topAmount   = $terms->sum($termAmount);
            $topPaid     = $terms->where('status', 'Paid')->sum($termAmount);

            $name = fn ($id) => $id ? ($employeeNames[$id] ?? '-') : '-';
            $date = fn ($d) => $d ? Carbon::parse($d)->format('Y-m-d') : '-';
            $text = fn ($v) => filled($v) ? $v : '-';

            return [
                'name'                => $project->name,
                'io_number'           => $text($project->io_number),
                'customer'            => $text($project->client->basicData->name_1 ?? null),
                'project_type'        => $text($project->project_type),
                'category'            => $text($project->category),
                'status'              => $text($project->status),
                'phase'               => $text($project->phase),
                'high_level_risk'     => $text($project->high_level_risk),
                'project_owner'       => $text($project->project_owner),
                'delivery_owner'      => $name($project->delivery_owner_id),
                'delivery_manager'    => $name($project->delivery_manager_id),
                'project_manager'     => $text(implode(', ', $projectManagers[$project->id] ?? [])),
                'co_pm'               => $name($project->co_pm_id),
                'project_admin'       => $name($project->project_admin_id),
                'ae_type'             => $text($project->ae_type),
                'ae_name'             => $text($project->ae_name),
                'ae_email'            => $text($project->ae_email),
                'ae_phone'            => $text($project->ae_phone),
                'contract_start_date' => $date($project->contract_start_date),
                'contract_end_date'   => $date($project->contract_end_date),
                'go_live_estimated'   => $date($project->go_live_estimated),
                'delivery_method'     => $text($project->delivery_method),
                'warranty_period'     => $project->warranty_period ?? 0,
                'total_mandays'       => $project->total_mandays ?? 0,

                'revenue'                        => $revenue,
                'plan_cost'                      => (float) ($project->plan_cost ?? 0),
                'actual_cost'                    => $actualCost,
                'gross_profit'                   => (float) ($project->gross_profit ?? 0),
                'gross_profit_percentage'        => (float) ($project->gross_profit_percentage ?? 0),
                'actual_gross_profit'            => $actualGp,
                'actual_gross_profit_percentage' => $revenue > 0 ? round($actualGp / $revenue * 100, 2) : 0,

                'overall_progress'    => $progress['actual'],
                'planned_progress'    => $progress['planned'],
                'progress_deviation'  => $progress['deviation'],
                'spi'                 => $progress['spi'] ?? '-',

                'activities_total'    => $activities->count(),
                'activities_done'     => $activityDone,
                'team_members'        => (int) ($teamCounts[$project->id] ?? 0),
                'issues_open'         => $issueStats[$project->id]['open'] ?? 0,
                'issues_total'        => $issueStats[$project->id]['total'] ?? 0,
                'risks_open'          => $riskStats[$project->id]['open'] ?? 0,
                'risks_total'         => $riskStats[$project->id]['total'] ?? 0,
                'wricefs_open'        => $wricefStats[$project->id]['open'] ?? 0,
                'wricefs_total'       => $wricefStats[$project->id]['total'] ?? 0,
                'documents'           => (int) ($documentCounts[$project->id] ?? 0),

                'payment_terms'       => $terms->count(),
                'top_amount'          => $topAmount,
                'top_paid'            => $topPaid,
                'top_outstanding'     => $topAmount - $topPaid,

                'location_name'       => $text($project->location_name),
                'location_type'       => $text($project->location_type),
                'location_city'       => $text($project->location_city),
                'location_region'     => $text($project->location_region),
                'location_country'    => $text($project->location_country),

                'is_closed'           => $project->is_closed ? 'Yes' : 'No',
                'closed_at'           => $project->closed_at ? $project->closed_at->format('Y-m-d') : '-',
                'updated_at'          => $project->last_update_date ? $project->last_update_date->format('Y-m-d H:i') : '-',
                'description'         => $text($project->description),
            ];
        });

        $filename = 'Delivery_Projects_' . now()->format('Ymd_His') . '.xlsx';

        return \App\Support\ExportColumns::download($request, 'delivery_project', new \App\Exports\DeliveryProjectExport($rows), $filename);
    }

    /**
     * Export revenue SELURUH Delivery Project (tidak ikut filter tabel) -
     * satu baris per project: revenue, plan/actual cost, gross profit, dan
     * posisi penagihan TOP. Lihat DeliveryProjectRevenueExport.
     */
    public function exportRevenue()
    {
        $projects = DeliveryProject::with('client.basicData')->get();
        $projectIds = $projects->pluck('id');

        // Sama dengan export(): Actual Cost = SUM actual_amount seluruh cost item.
        $actualCosts = DeliveryProjectCost::whereIn('delivery_projects_id', $projectIds)
            ->selectRaw('delivery_projects_id, SUM(actual_amount) AS total')
            ->groupBy('delivery_projects_id')
            ->pluck('total', 'delivery_projects_id');

        // Amount TOP dihitung ulang dari revenue terkini (effectiveAmount), bukan
        // kolom tersimpan yang bisa basi.
        $paymentTerms = DeliveryProjectPaymentTerm::whereIn('delivery_projects_id', $projectIds)
            ->get()
            ->groupBy('delivery_projects_id');

        $rows = $projects
            ->map(function (DeliveryProject $project) use ($actualCosts, $paymentTerms) {
                $revenue = (float) ($project->revenue ?? 0);
                $terms   = $paymentTerms[$project->id] ?? collect();
                $amount  = fn ($t) => $t->effectiveAmount($revenue);
                // Invoiced = termin ber-Invoice No (sama dengan export Invoiced TOP).
                $invoiced = $terms->filter(fn ($t) => trim((string) $t->invoice_number) !== '');

                return [
                    'io_number'           => $project->io_number,
                    'customer'            => $project->client->basicData->name_1 ?? null,
                    'project_type'        => $project->project_type,
                    'project_name'        => $project->name,
                    'ae_name'             => $project->ae_name,
                    'project_owner'       => $project->project_owner,
                    'category'            => $project->category,
                    'status'              => $project->status,
                    'contract_start_date' => $project->contract_start_date,
                    'contract_end_date'   => $project->contract_end_date,
                    'revenue'             => $revenue,
                    'plan_cost'           => (float) ($project->plan_cost ?? 0),
                    'actual_cost'         => (float) ($actualCosts[$project->id] ?? 0),
                    'top_terms'           => $terms->count(),
                    'top_amount'          => $terms->sum($amount),
                    'invoiced'            => $invoiced->sum($amount),
                    'paid'                => $terms->where('status', 'Paid')->sum($amount),
                ];
            })
            ->sortBy([
                fn ($a, $b) => strnatcasecmp((string) $a['customer'], (string) $b['customer']),
                fn ($a, $b) => strnatcasecmp((string) $a['io_number'], (string) $b['io_number']),
                fn ($a, $b) => strnatcasecmp((string) $a['project_name'], (string) $b['project_name']),
            ])
            ->values()
            ->all();

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\DeliveryProjectRevenueExport($rows),
            'Delivery_Project_Revenue_' . now()->format('Ymd_His') . '.xlsx'
        );
    }

    /**
     * Hitung jumlah baris total & yang belum Closed per project untuk salah satu
     * tabel section (issue/risk/WRICEF) dalam satu query.
     *
     * @return array<int, array{total: int, open: int}>
     */
    private function openTotalStats(string $table, $projectIds): array
    {
        return DB::table($table)
            ->whereIn('delivery_projects_id', $projectIds)
            ->selectRaw("delivery_projects_id, COUNT(*) AS total, SUM(CASE WHEN status <> 'Closed' THEN 1 ELSE 0 END) AS open_count")
            ->groupBy('delivery_projects_id')
            ->get()
            ->mapWithKeys(fn ($r) => [
                (int) $r->delivery_projects_id => [
                    'total' => (int) $r->total,
                    'open'  => (int) $r->open_count,
                ],
            ])
            ->all();
    }

    public function create()
    {
        // Hanya Business Partner bertipe Customer yang bisa dipilih sebagai client.
        $clients = Customer::with('basicData')->customers()->get()->sortBy(function($client) {
            return $client->basicData->name_1 ?? '';
        });
        $clientPicMap = $clients->pluck('pic', 'customer_id');
        // `qualifications.module` dipakai modal Add Team Member (Module bukan free text).
        $employees = Employee::with(['basicData', 'qualifications.module', 'addresses' => fn($q) => $q->where('is_primary', true)])->get()->sortBy(fn($e) => strtolower($e->basicData->full_name ?? 'zzz'))->values();

        // Dropdown "Vendor" pada Add Team Member (Business Partner bertipe Vendor).
        $vendors = Customer::with('basicData')->vendors()->get()->sortBy(fn($v) => strtolower($v->basicData->name_1 ?? $v->customer_code ?? 'zzz'))->values();

        // Account Executive dropdown: karyawan aktif ber-role family "Sales Operation"
        // selain "Sales Operation User" (lihat salesRoleEmployees()).
        $aeEmployees = $this->salesRoleEmployees();

        // IO number existing per company (client) - dipakai form Body Hire untuk
        // memilih IO yang sudah ada; hanya IO milik company yang sama yang muncul.
        $iosByClient = $this->existingIosByClient();

        // Dropdown "Project Type" - master data (menu Management > Master
        // Delivery Settings > Project Type), bukan hardcode lagi.
        $projectTypes = DeliveryProjectType::active()->orderBy('order_seq')->orderBy('name')->pluck('name');

        // Project Owner bawaan: PM default di pengaturan Timesheet Review.
        $defaultOwnerId = \App\Services\TimesheetFormService::settings()['approver_fallback_employee_id'];
        $defaultOwner = $defaultOwnerId ? EmployeeBasicData::where('employee_id', $defaultOwnerId)->first()?->full_name : null;

        return view('delivery.project.projects.create', compact('clients', 'clientPicMap', 'employees', 'vendors', 'aeEmployees', 'iosByClient', 'projectTypes', 'defaultOwner'));
    }

    public function store(Request $request)
    {
        // Semua project type boleh berbagi satu IO number lintas delivery - tapi
        // HANYA dalam company (client) yang sama.
        $ioNumberRule = ['required', 'string', ...DeliveryProject::lengthRule('io_number', $request->input('io_number')), $this->sameCompanyIoRule($request->input('client_id'))];

        $request->validate([
            'client_id' => ['required', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)],
            'project_owner' => 'required|string|max:255',
            'name' => ['required', 'string', ...DeliveryProject::lengthRule('name', $request->input('name'))],
            'description' => ['required', 'string', ...DeliveryProject::lengthRule('description', $request->input('description'))],
            'project_type' => 'required|string|max:255',
            'high_level_risk' => 'nullable|in:Low,Moderate,High',
            'contract_start_date' => 'required|date',
            'contract_end_date' => 'required|date|after_or_equal:contract_start_date',
            'io_number' => $ioNumberRule,
            'ae_type' => 'nullable|in:Internal,External',
            'ae_name' => 'nullable|string',
            'ae_phone' => 'nullable|string',
            'ae_email' => 'nullable|email',
            'delivery_owner_id' => 'nullable|exists:employee,employee_id',
            'delivery_manager_id' => 'nullable|exists:employee,employee_id',
            'project_manager_id' => 'nullable|exists:employee,employee_id',
            'co_pm_id' => 'nullable|exists:employee,employee_id',
            'project_admin_id' => 'nullable|exists:employee,employee_id',
            'revenue' => 'nullable|numeric|min:0',
            'plan_cost' => 'nullable|numeric|min:0',
            'gross_profit' => 'nullable|numeric',
            'gross_profit_percentage' => 'nullable|numeric|min:-100|max:100',
            'delivery_method' => 'nullable|in:Onsite,Hybrid,Remote',
            'warranty_period' => 'nullable|integer|min:0',
            'total_mandays' => 'nullable|integer|min:0',
            'location_name' => ['nullable', 'string', ...DeliveryProject::lengthRule('location_name', $request->input('location_name'))],
            'location_type' => 'nullable|in:Head Office,Plant',
            'location_country' => 'nullable|string|max:255',
            'location_geographical' => 'nullable|string',
            'location_region' => 'nullable|string',
            'location_city' => 'nullable|string',
            'location_street' => 'nullable|string',
            'location_latitude' => 'nullable|numeric|between:-90,90|required_with:location_longitude',
            'location_longitude' => 'nullable|numeric|between:-180,180|required_with:location_latitude',
            // Anggota tim punya dua jalur: "employee" (master Employee) dan
            // "vendor" (orang vendor di luar master). Kelengkapan tiap jalur
            // diperiksa saat baris diproses - lihat loop attach di bawah.
            'team_members'                    => 'nullable|array',
            'team_members.*.member_source'    => 'nullable|in:employee,vendor',
            'team_members.*.employee_id'      => 'nullable|exists:employee,employee_id',
            'team_members.*.vendor_id'        => 'nullable|exists:customer,customer_id',
            'team_members.*.member_name'      => 'nullable|string|max:255',
            'team_members.*.member_position'  => 'nullable|string|max:255',
            'team_members.*.module'           => 'nullable|string|max:255',
            'team_members.*.role'             => 'required|in:Member,Lead,Project Manager,Co Project Manager,Project Admin,Coordinator Project',
            'team_members.*.assignment_type'  => ['nullable', Rule::in(DeliveryProject::ASSIGNMENT_TYPES)],
            'team_members.*.start_date'       => 'required|date',
            'team_members.*.end_date'         => 'nullable|date|after_or_equal:team_members.*.start_date',
            'team_members.*.notes'            => 'nullable|string',
        ]);

        // Get employee_id from session (ECOSYSTEM uses session-based auth)
        $user = session('user');
        $createdById = $user['id'] ?? null;

        $projectData = [
            'client_id' => $request->client_id,
            'project_owner' => $request->project_owner,
            'name' => $request->name,
            'description' => $request->description,
            'project_type' => $request->project_type,
            'high_level_risk' => $request->high_level_risk,
            'contract_start_date' => $request->contract_start_date,
            'contract_end_date' => $request->contract_end_date,
            'io_number' => $request->io_number,
            'category' => 'Open',
            'phase' => null,
            // No planning baseline yet → SPI is undefined → On Track (no variance).
            'status' => 'On Track',
            'created_by_id' => null,
        ];

        $projectData = array_merge($projectData, $request->only([
            'ae_type', 'ae_name', 'ae_phone', 'ae_email',
            'delivery_owner_id', 'delivery_manager_id',
            'project_manager_id', 'co_pm_id', 'project_admin_id',
            'revenue', 'plan_cost', 'gross_profit', 'gross_profit_percentage',
            'delivery_method', 'warranty_period', 'total_mandays',
            'location_name', 'location_type', 'location_country',
            'location_geographical', 'location_region', 'location_city', 'location_street',
            'location_latitude', 'location_longitude'
        ]));

        foreach (['location_latitude', 'location_longitude'] as $coord) {
            if (($projectData[$coord] ?? null) === '') {
                $projectData[$coord] = null;
            }
        }

        try {
            $project = DeliveryProject::create($projectData);

            // Attach additional team members from the table UI
            if ($request->filled('team_members') && is_array($request->input('team_members'))) {
                $roleColsDirty = false;
                foreach ($request->input('team_members') as $tm) {
                    $common = [
                        'role'       => $tm['role'],
                        'assignment_type' => ($tm['assignment_type'] ?? null) ?: 'Main',
                        'start_date' => $tm['start_date'],
                        'end_date'   => $tm['end_date'] ?: null,
                        'notes'      => $tm['notes'] ?? null,
                    ];

                    if (($tm['member_source'] ?? 'employee') === 'vendor') {
                        // Orang vendor: tidak ada di master employee. Vendor wajib
                        // Business Partner bertipe Vendor; nama diketik manual.
                        $vendor = !empty($tm['vendor_id'])
                            ? Customer::with('basicData')->vendors()->where('customer_id', $tm['vendor_id'])->first()
                            : null;
                        $memberName = trim((string) ($tm['member_name'] ?? ''));

                        if (!$vendor || $memberName === '') {
                            continue;
                        }

                        $vendorModules = collect(explode(',', (string) ($tm['module'] ?? '')))
                            ->map(fn ($m) => trim($m))->filter()->unique()->values();

                        DB::table('delivery_project_employee')->insert($common + [
                            'delivery_projects_id' => $project->id,
                            'employee_id'          => null,
                            'vendor_id'            => $vendor->customer_id,
                            'vendor_name'          => $vendor->basicData->name_1 ?? $vendor->customer_code,
                            'member_name'          => $memberName,
                            'member_position'      => !empty($tm['member_position']) ? trim($tm['member_position']) : null,
                            'module'               => $vendorModules->isEmpty() ? null : $vendorModules->implode(', '),
                            'employee_type'        => 'Vendor',
                            'created_at'           => now(),
                            'updated_at'           => now(),
                        ]);

                        // Kolom FK project-role menunjuk master employee - dilewati.
                        continue;
                    }

                    if (empty($tm['employee_id'])) {
                        continue;
                    }

                    // Employee Type & Module turunan data employee, bukan input form.
                    [$moduleValue] = $this->sanitizeEmployeeModules($tm['employee_id'], $tm['module'] ?? null);

                    $project->teamMembers()->attach($tm['employee_id'], $common + [
                        'module'        => $moduleValue,
                        'employee_type' => EmployeeBasicData::where('employee_id', $tm['employee_id'])->value('employee_type') ?: 'Internal',
                        'vendor_id'     => null,
                        'vendor_name'   => null,
                    ]);

                    // Sync FK columns if a project-level role was assigned via the table
                    if (isset(self::PROJECT_ROLE_COLUMNS[$tm['role']])) {
                        $col = self::PROJECT_ROLE_COLUMNS[$tm['role']];
                        $project->$col = $tm['employee_id'];
                        $roleColsDirty = true;
                    }
                }
                if ($roleColsDirty) {
                    $project->save();
                }
            }
        } catch (\Exception $e) {
            Log::error('DeliveryProjectController@store', ['error' => $e->getMessage()]);
            return redirect()->back()
                             ->withInput()
                             ->with('error', 'Failed to create the project due to a server error. Please try again.');
        }

        // A freshly created project may already sit inside the contract-end window.
        app(ProjectReminderService::class)->syncAllQuietly();

        return redirect()->route('projects.index')
                         ->with('success', 'Project successfully created.');
    }

    public function show(DeliveryProject $project)
    {
        // Jaring pengaman untuk project yang dibuat lewat jalur tanpa event model
        // (seeder / import): folder standar + dokumen tanpa folder → 00. Other.
        DeliveryProjectDocumentFolder::ensureDefaults($project);

        $project->load([
            'client.basicData',
            'phases',
            'updates',
            'deliveryOwner.basicData',
            'deliveryManager.basicData',
            'createdBy',
            'closedBy.basicData',
            'documents',
            'documentFolders',
            'teamMembers.basicData',
            'plannings.phase',
            'plannings.activity'
        ]);

        // Pakai plannings yang sudah di-eager-load di atas (bukan query ulang).
        $planning = $project->plannings->filter(fn ($p) => $p->start_date !== null);

        $firstStartDate = null;
        $lastEndDate = null;
        $goLiveDate = null;

        foreach ($planning as $plan) {
            if (!empty($plan->start_date)) {
                $startDate = Carbon::parse($plan->start_date);
                if (!$firstStartDate || $startDate < $firstStartDate) {
                    $firstStartDate = $startDate;
                }
            }

            if (!empty($plan->end_date)) {
                $endDate = Carbon::parse($plan->end_date);
                if (!$lastEndDate || $endDate > $lastEndDate) {
                    $lastEndDate = $endDate;
                }
            }

            // Go-Live ditandai di level activity (planning leaf). Estimasi = Planned
            // Start Date activity tsb (tanggal otoritatif di tabel activities; planning
            // leaf bisa lag). Hanya satu yang boleh go-live per project.
            if ($plan->is_golive && !$plan->is_group) {
                $goLiveDate = $plan->activity?->start_date ?: $plan->start_date;
            }
        }

        $project->go_live_estimated = DeliveryProject::normalizeGoLiveDate($goLiveDate);

        if (!$project->location_valid_from && $firstStartDate) {
            $project->location_valid_from = $firstStartDate->toDateString();
        }
        if (!$project->location_valid_to && $lastEndDate) {
            $project->location_valid_to = $lastEndDate->toDateString();
        }

        // Sinkronisasi otomatis saat halaman dibuka - bukan aktivitas user, jadi
        // tidak boleh menggeser "Last Update Date" (last_activity_at).
        try {
            DeliveryProject::withoutActivityTracking(function () use ($project) {
                $project->save();
                $project->updateStatusAutomatically();
            });
        } catch (\Exception $e) {
            Log::error('DeliveryProjectController@show: failed to auto-update project', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
        }

        // `qualifications.module` ikut di-eager-load: dropdown Module pada modal
        // Add Team Member mengambil pilihannya dari kualifikasi employee
        // (bukan lagi free text).
        $employees = Employee::with(['basicData', 'addresses', 'qualifications.module'])->get()->sortBy(fn($e) => strtolower($e->basicData->full_name ?? 'zzz'))->values();

        // AE dropdown: karyawan aktif ber-role "Sales Operation" (lihat salesRoleEmployees()).
        $aeEmployees = $this->salesRoleEmployees();

        $clients = Customer::with('basicData')->customers()->get()->sortBy(fn($c) => strtolower($c->basicData->name_1 ?? ''))->values();

        // Dropdown "Vendor" pada Add Team Member - master-nya sama dengan customer
        // (tabel `customer`), dibedakan kolom `type` = Vendor.
        $vendors = Customer::with('basicData')->vendors()->get()->sortBy(fn($v) => strtolower($v->basicData->name_1 ?? $v->customer_code ?? 'zzz'))->values();

        // IO number existing milik company yang sama (pilihan di field IO/Number Order).
        $sameCompanyIos = DeliveryProject::where('client_id', $project->client_id)
            ->where('id', '!=', $project->id)
            ->whereNotNull('io_number')
            ->where('io_number', '!=', '')
            ->pluck('io_number')
            ->filter()
            ->unique()
            ->values();

        $hasPlanning = DeliveryProjectPlanning::where('delivery_projects_id', $project->id)->exists();

        $phases = collect();
        $deliveryActivities = collect();
        $finalPhaseWeights = [];

        if ($hasPlanning) {
            $phases = $project->phases()->with([
                'activities' => function ($query) use ($project) {
                    $query->with(['plannings' => function ($q) use ($project) {
                        $q->where('delivery_projects_id', $project->id);
                    }]);
                }
            ])->get();

            $deliveryActivities = $project->activities()
                ->with(['delivery_plannings' => function ($q) use ($project) {
                    $q->where('delivery_projects_id', $project->id);
                }])
                ->get()
                ->groupBy('delivery_project_phase_id');

            $phaseWeights = $project->phases()
                ->pluck('weight', 'id')
                ->toArray();

            $defaultPhaseWeights = DeliveryProjectPhase::where('is_system_default', true)
                ->whereNull('delivery_projects_id')
                ->pluck('weight', 'id')
                ->toArray();

            $finalPhaseWeights = $phaseWeights + $defaultPhaseWeights;
        }

        // Raw pivot rows - one entry per row in the junction table.
        // belongsToMany deduplicates by employee_id, so this is the only
        // reliable way to surface every role entry (including multiple roles
        // for the same employee).
        $teamPivotRows = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)
            ->orderBy('created_at')
            ->get();

        // Actual Cost = total actual spending across all cost items (mirrors the
        // "Total Actual" summary in the Plan Cost section). Parent rows store a
        // null actual (aggregate only), so summing every row yields the leaf
        // total. Used to seed Delivery Information → Actual Cost / GP / % on
        // first paint; the frontend keeps it live as expenses change.
        $actualCost = (float) DeliveryProjectCost::where('delivery_projects_id', $project->id)
            ->sum('actual_amount');

        // Project Owner project ini dapat izin tambahan pada section tertentu
        // (mis. Risk Register) walau role-nya tidak punya slug-nya. Grant ini
        // hanya berlaku di project ini - lihat CheckMenuOrProjectOwner.
        $isProjectOwner = $project->isOwnedByEmployee(session('user.id'));

        // Dropdown "Project Type" (modal-general-info partial) - master data,
        // bukan hardcode lagi. Nilai project_type project ini tetap dipastikan
        // muncul di daftar walau tipenya sudah dinonaktifkan di master data,
        // supaya form edit tidak diam-diam "menghilangkan" pilihan yang sedang
        // terpakai.
        $projectTypes = DeliveryProjectType::active()->orderBy('order_seq')->orderBy('name')->pluck('name');
        if ($project->project_type && !$projectTypes->contains($project->project_type)) {
            $projectTypes->push($project->project_type);
        }

        return view('delivery.project.projects.show', compact(
            'project',
            'employees',
            'aeEmployees',
            'clients',
            'vendors',
            'hasPlanning',
            'phases',
            'deliveryActivities',
            'finalPhaseWeights',
            'teamPivotRows',
            'actualCost',
            'sameCompanyIos',
            'isProjectOwner',
            'projectTypes'
        ));
    }

    public function updateField(Request $request, DeliveryProject $project)
    {
        $field = $request->input('field');
        $value = $request->input('value');

        $rules = [];
        if ($field === 'category') {
            $rules['value'] = ['required', Rule::in(['Open', 'In Process', 'Closed'])];
        } elseif ($field === 'status') {
            $rules['value'] = ['required', Rule::in(['On Track', 'At Risk', 'At Critical'])];
        } elseif ($field === 'phase') {
            $rules['value'] = ['required', Rule::in(['Prepare', 'Explore', 'Realize', 'Deploy'])];
        } elseif ($field === 'project_owner') {
            $rules['value'] = 'nullable|string|max:255';
        } elseif ($field === 'high_level_risk') {
            $rules['value'] = ['nullable', Rule::in(['Low', 'Moderate', 'High'])];
        } elseif ($field === 'io_number') {
            // IO boleh dipakai ulang dalam company yang sama (semua project type).
            $rules['value'] = ['required', 'string', ...DeliveryProject::lengthRule('io_number', $value, $project->io_number), $this->sameCompanyIoRule($project->client_id, $project->id)];
        } elseif ($field === 'description') {
            $rules['value'] = ['nullable', 'string', ...DeliveryProject::lengthRule('description', $value, $project->description)];
        } elseif ($field === 'name') {
            $rules['value'] = ['required', 'string', ...DeliveryProject::lengthRule('name', $value, $project->name)];
        } elseif ($field === 'project_type') {
            $rules['value'] = ['nullable', Rule::in(DeliveryProjectType::active()->pluck('name'))];
        } elseif ($field === 'client_id') {
            $rules['value'] = ['nullable', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)];
        } else {
            $rules['value'] = 'nullable|string|max:255';
        }
        
        $request->validate($rules);

        if ($field === 'project_owner') {
            $project->update(['project_owner' => $value]);
            return back()->with('success', 'Project Owner updated successfully.');
        }

        if ($field === 'description') {
            $project->update(['description' => $value]);
            return back()->with('success', 'Description updated successfully.');
        }

        if ($field === 'name') {
            $project->update(['name' => $value]);
            return back()->with('success', 'Project Name updated successfully.');
        }

        if ($field === 'client_id') {
            $project->update(['client_id' => $value ?: null]);
            return back()->with('success', 'Customer updated successfully.');
        }

        if ($field === 'project_type') {
            $project->update(['project_type' => $value ?: null]);
            return back()->with('success', 'Project Type updated successfully.');
        }

        $project->$field = $value;
        $project->save();

        return back()->with('success', 'Project ' . ucfirst($field) . ' updated successfully.');
    }

    public function updateGeneralInfo(Request $request, DeliveryProject $project)
    {
        // IO boleh dipakai ulang dalam company yang sama (semua project type).
        // Pakai client yang dikirim; fallback ke client project saat ini.
        $incomingClient = $request->input('client_id', $project->client_id);
        $ioNumberRule   = ['required', 'string', ...DeliveryProject::lengthRule('io_number', $request->input('io_number'), $project->io_number), $this->sameCompanyIoRule($incomingClient, $project->id)];

        $validated = $request->validate([
            'client_id'           => ['nullable', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)],
            'name'                => ['required', 'string', ...DeliveryProject::lengthRule('name', $request->input('name'), $project->name)],
            'project_owner'       => 'nullable|string|max:255',
            'project_type'        => ['nullable', Rule::in(DeliveryProjectType::active()->pluck('name'))],
            'high_level_risk'     => ['nullable', Rule::in(['Low','Moderate','High'])],
            'contract_start_date' => 'required|date',
            'contract_end_date'   => 'required|date|after_or_equal:contract_start_date',
            'io_number'           => $ioNumberRule,
            'description'         => ['nullable', 'string', ...DeliveryProject::lengthRule('description', $request->input('description'), $project->description)],
        ]);

        $project->update($validated);

        // Contract end date changed → re-evaluate the contract-deadline bell reminders now
        // instead of waiting for the next daily run.
        app(ProjectReminderService::class)->syncAllQuietly();

        // The new contract window is allowed to fall outside existing planning, but we
        // surface a clear warning so the user can reconcile against the contract document.
        $warning = $this->planningOutsideContractWarning($project);

        $message = 'General information updated successfully.';
        if ($request->expectsJson()) {
            $payload = ['success' => true, 'message' => $message];
            if ($warning) {
                $payload['warning'] = $warning; // structured: count, window, items[]
            }
            return response()->json($payload);
        }
        $flashWarning = $warning
            ? $warning['count'] . ' planning item(s) fall outside the contract window (' . $warning['window'] . '). Please review.'
            : null;
        return back()->with('success', $message)->with('warning', $flashWarning);
    }

    /**
     * Build a structured warning when existing (leaf) planning items fall outside the
     * project's contract window. Returns null when everything is within range, otherwise
     * ['count' => int, 'window' => string, 'items' => string[]] so the client modal can
     * render the full (expandable) list.
     */
    private function planningOutsideContractWarning(DeliveryProject $project): ?array
    {
        $cStart = $project->contract_start_date;
        $cEnd   = $project->contract_end_date;
        if (!$cStart && !$cEnd) {
            return null;
        }

        $offenders = $project->plannings()
            ->where('is_group', false)
            ->where(function ($q) {
                $q->whereNotNull('start_date')->orWhereNotNull('end_date');
            })
            ->get()
            ->filter(function ($p) use ($cStart, $cEnd) {
                $startsTooEarly = $cStart && $p->start_date && Carbon::parse($p->start_date)->lt(Carbon::parse($cStart));
                $endsTooLate    = $cEnd && $p->end_date && Carbon::parse($p->end_date)->gt(Carbon::parse($cEnd));
                return $startsTooEarly || $endsTooLate;
            });

        if ($offenders->isEmpty()) {
            return null;
        }

        $items = $offenders->map(function ($p) {
            $s = $p->start_date ? Carbon::parse($p->start_date)->format('d M Y') : '-';
            $e = $p->end_date ? Carbon::parse($p->end_date)->format('d M Y') : '-';
            return ($p->name ?: 'Planning #' . $p->id) . ' (' . $s . ' → ' . $e . ')';
        })->values()->all();

        $window = ($cStart ? Carbon::parse($cStart)->format('d M Y') : '-')
                . ' → ' . ($cEnd ? Carbon::parse($cEnd)->format('d M Y') : '-');

        return [
            'count'  => $offenders->count(),
            'window' => $window,
            'items'  => $items,
        ];
    }

    public function updateDeliveryInfo(Request $request, DeliveryProject $project)
    {
        $validatedData = $request->validate([
            'project_type' => 'nullable|string',
            'ae_type' => 'nullable|in:Internal,External',
            'ae_name' => 'nullable|string',
            'ae_phone' => 'nullable|string',
            'ae_email' => 'nullable|email',
            'revenue' => 'nullable|numeric|min:0',
            'plan_cost' => 'nullable|numeric|min:0',
            'gross_profit' => 'nullable|numeric',
            'gross_profit_percentage' => 'nullable|numeric|min:-100|max:100',
            'project_manager_id' => 'nullable|exists:employee,employee_id',
            'co_pm_id' => 'nullable|exists:employee,employee_id',
            'project_admin_id' => 'nullable|exists:employee,employee_id',
            'delivery_method' => 'nullable|in:Onsite,Hybrid,Remote',
            'warranty_period' => 'nullable|integer|min:0',
            'total_mandays' => 'nullable|integer|min:0',
            'approval_date' => 'nullable|date',
            'approval_name' => 'nullable|string',
        ]);

        // Normalize AE name against AE type. When no type is selected the AE Name
        // input is disabled and not submitted, so without this guard a previously
        // stored name would linger without a type - causing confusion on next edit.
        // Tying the name to the type keeps the record consistent whether the user
        // clears the type intentionally or by accident.
        if (empty($validatedData['ae_type'])) {
            $validatedData['ae_type'] = null;
            $validatedData['ae_name'] = null;
        }

        $project->update($validatedData);

        // Payment term amounts are derived (amount = revenue × % / 100). We resync on
        // every save - not just when revenue changes on this request - so terms that
        // went stale from an earlier revenue edit are corrected too. It's idempotent.
        $this->syncPaymentTermAmounts($project);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Delivery information updated successfully.']);
        }
        return back()->with('success', 'Delivery information updated successfully.');
    }

    // Delivery Data (warranty / delivery method / mandays) berdiri sebagai section
    // & form tersendiri di halaman detail, terpisah dari Sales Data + Term Of Payment,
    // agar tombol simpannya tidak rancu dengan "Update Information" milik Delivery
    // Information. Endpoint ini sengaja tidak menyentuh field AE/finansial.
    public function updateDeliveryData(Request $request, DeliveryProject $project)
    {
        $validatedData = $request->validate([
            'delivery_method' => 'nullable|in:Onsite,Hybrid,Remote',
            'warranty_period' => 'nullable|integer|min:0',
            'total_mandays'   => 'nullable|integer|min:0',
        ]);

        $project->update($validatedData);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Delivery data updated successfully.']);
        }
        return back()->with('success', 'Delivery data updated successfully.');
    }

    public function updateFinancialInfo(Request $request, DeliveryProject $project)
    {
        $validatedData = $request->validate([
            'revenue' => 'nullable|numeric|min:0',
            'plan_cost' => 'nullable|numeric|min:0',
            'gross_profit' => 'nullable|numeric',
            'gross_profit_percentage' => 'nullable|numeric|min:-100|max:100',
        ]);

        $project->update($validatedData);

        // Keep derived payment term amounts in sync with the current revenue (see above).
        $this->syncPaymentTermAmounts($project);

        return back()->with('success', 'Financial information updated successfully.');
    }

    /**
     * Karyawan aktif kandidat "Account Executive" (dropdown create & detail
     * project) = pemegang role family "Sales Operation" SELAIN "Sales Operation
     * User": yaitu Administrator, Director, Account Executive, dan Head.
     * Role di-resolve via NAMA (`Sales Operation%` minus "Sales Operation User")
     * karena ID role diverge antar environment. Pengecualian berada di closure
     * `whereHas` yang sama, jadi karyawan yang juga punya role Sales Operation
     * lain tetap muncul. Diurutkan berdasarkan nama lengkap agar konsisten
     * dengan daftar karyawan lain di form.
     */
    /**
     * IO number yang sudah ada, dikelompokkan per company (client_id):
     * [client_id => ['IO-1', 'IO-2', ...]]. Dipakai form create agar user
     * bisa memilih IO existing milik company yang sama.
     */
    private function existingIosByClient(): array
    {
        return DeliveryProject::whereNotNull('io_number')
            ->where('io_number', '!=', '')
            ->get(['io_number', 'client_id'])
            ->groupBy('client_id')
            ->map(fn($g) => $g->pluck('io_number')->filter()->unique()->values()->all())
            ->all();
    }

    /**
     * Rule IO number (semua project type): IO boleh dipakai ulang, TETAPI hanya
     * dalam company (client) yang sama. Gagal bila IO yang sama sudah dipakai oleh
     * project company lain - termasuk project tanpa company, atau bila project ini
     * sendiri belum punya company. $ignoreId mengecualikan project yang sedang diedit.
     */
    private function sameCompanyIoRule($clientId, $ignoreId = null): \Closure
    {
        return function ($attribute, $value, $fail) use ($clientId, $ignoreId) {
            $query = DeliveryProject::where('io_number', $value);
            if ($clientId) {
                $query->where(fn($q) => $q->where('client_id', '!=', $clientId)->orWhereNull('client_id'));
            }
            if ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            }
            if ($query->exists()) {
                $fail('IO Number tersebut sudah digunakan company lain. IO Number hanya boleh dipakai ulang dalam company yang sama.');
            }
        };
    }

    private function salesRoleEmployees()
    {
        return Employee::with('basicData')
            ->where('is_active', true)
            ->whereHas('roles', fn($q) => $q
                ->where('employee_role.name', 'like', 'Sales Operation%')
                ->where('employee_role.name', '!=', 'Sales Operation User'))
            ->get()
            ->sortBy(fn($e) => strtolower($e->basicData->full_name ?? 'zzz'))
            ->values();
    }

    /**
     * Hitung ulang amount setiap payment term dari revenue project terkini,
     * mengikuti rumus amount = revenue × payment_percentage / 100 yang juga dipakai
     * saat term dibuat/diedit (lihat DeliveryProjectPaymentTermController::computeAmount).
     * Termin nominal tetap (mode Line Item) tidak diturunkan dari revenue → dilewati.
     */
    private function syncPaymentTermAmounts(DeliveryProject $project): void
    {
        $revenue = (float) ($project->revenue ?? 0);

        DeliveryProjectPaymentTerm::where('delivery_projects_id', $project->id)
            ->where('basis', 'percentage')
            ->get()
            ->each(function (DeliveryProjectPaymentTerm $term) use ($revenue) {
                $amount = $term->effectiveAmount($revenue);
                if (abs((float) $term->amount - $amount) > 0.001) {
                    $term->update(['amount' => $amount]);
                }
            });
    }

    public function updateLocationInfo(Request $request, DeliveryProject $project)
    {
        $validatedData = $request->validate([
            'location_name' => ['nullable', 'string', ...DeliveryProject::lengthRule('location_name', $request->input('location_name'), $project->location_name)],
            'location_type' => 'nullable|in:Head Office,Plant',
            'location_country' => 'nullable|string|max:255',
            'location_geographical' => 'nullable|string',
            'location_region' => 'nullable|string',
            'location_city' => 'nullable|string',
            'location_street' => 'nullable|string',
            'location_latitude' => 'nullable|numeric|between:-90,90|required_with:location_longitude',
            'location_longitude' => 'nullable|numeric|between:-180,180|required_with:location_latitude',
            'location_valid_from' => 'nullable|date',
            'location_valid_to' => 'nullable|date|after_or_equal:location_valid_from',
        ]);

        // Blank coordinates mean "not set"; never write '' into a decimal column.
        foreach (['location_latitude', 'location_longitude'] as $coord) {
            if (($validatedData[$coord] ?? null) === '') {
                $validatedData[$coord] = null;
            }
        }

        $project->update($validatedData);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Location information updated successfully.']);
        }
        return back()->with('success', 'Location information updated successfully.');
    }

    // ============================================
    // DOCUMENT MANAGEMENT WITH AJAX SUPPORT
    // ============================================
    
    /**
     * Folder dokumen milik project dari request (`folder_id`); tanpa `folder_id`
     * dokumen masuk "00. Other". Folder project lain ditolak lewat validasi.
     */
    private function resolveDocumentFolder(Request $request, DeliveryProject $project): DeliveryProjectDocumentFolder
    {
        $request->validate([
            'folder_id' => [
                'nullable', 'integer',
                Rule::exists('delivery_project_document_folders', 'id')->where('delivery_projects_id', $project->id),
            ],
        ], [
            'folder_id.exists' => 'The selected folder does not belong to this project.',
        ]);

        if ($request->filled('folder_id')) {
            return DeliveryProjectDocumentFolder::findOrFail($request->integer('folder_id'));
        }

        return DeliveryProjectDocumentFolder::defaultFolder($project, DeliveryProjectDocumentFolder::OTHER_NUMBER);
    }

    public function storeDocument(Request $request, DeliveryProject $project)
    {
        $request->validate([
            'document_name' => 'required|string|max:255',
            'link_document' => 'required|url',
            'document_type' => 'required|string|max:100',
        ]);
        $folder = $this->resolveDocumentFolder($request, $project);

        $document = $project->documents()->create(
            $request->only(['document_name', 'link_document', 'document_type']) + ['folder_id' => $folder->id]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Document added successfully',
                'document' => $document
            ]);
        }

        return back()->with('success', 'Document added successfully.');
    }

    public function updateDocument(Request $request, Document $document)
    {
        $request->validate([
            'document_name' => 'required|string|max:255',
            'document_type' => 'required|string|max:100',
            'file'          => 'nullable|file|max:102400',
        ], [
            'file.max' => 'Ukuran file maksimal 100 MB.',
        ]);

        $project = DeliveryProject::findOrFail($document->delivery_projects_id);

        // Folder tujuan: dikirim form Edit; tanpa folder_id dokumen tetap di
        // foldernya sekarang.
        $folder = $request->filled('folder_id')
            ? $this->resolveDocumentFolder($request, $project)
            : ($document->folder ?? DeliveryProjectDocumentFolder::defaultFolder($project, DeliveryProjectDocumentFolder::OTHER_NUMBER));

        $updateData = $request->only(['document_name', 'document_type']) + ['folder_id' => $folder->id];
        $folders    = new ProjectDocumentFolderService();

        try {
            if ($request->hasFile('file')) {
                if (!$project->onedrive_folder_id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'OneDrive folder has not been created for this project.',
                    ], 422);
                }

                // File pengganti di-upload ke folder (tujuan) dokumen.
                $oneDrive = new OneDriveService();
                $file     = $request->file('file');
                $result   = $oneDrive->uploadFile(
                    $folders->ensureOneDriveFolder($folder, $project),
                    $file->getClientOriginalName(),
                    file_get_contents($file->getRealPath()),
                    $file->getMimeType() ?: 'application/octet-stream'
                );

                $updateData['link_document']    = $oneDrive->createAnonymousLink($result['id'], 'view');
                $updateData['onedrive_item_id'] = $result['id'];
            } elseif ((int) $document->folder_id !== (int) $folder->id
                && $document->onedrive_item_id && $project->onedrive_folder_id) {
                // Pindah folder: file di OneDrive ikut dipindah. Item ID tetap,
                // jadi link dokumen tidak berubah. Dokumen lama tanpa item ID
                // hanya berpindah di EcoSystem.
                $folders->moveFile($document->onedrive_item_id, $folder, $project);
            }
        } catch (\Throwable $e) {
            Log::error('updateDocument OneDrive step failed', [
                'document_id' => $document->id,
                'error'       => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update the file in OneDrive: ' . $e->getMessage(),
            ], 500);
        }

        $document->update($updateData);
        $document->refresh();

        return response()->json([
            'success'  => true,
            'message'  => 'Document updated successfully.',
            'document' => $this->documentPayload($document),
        ]);
    }

    /** Bentuk JSON satu dokumen untuk tabel Project Documents. */
    private function documentPayload(Document $document): array
    {
        return [
            'id'            => $document->id,
            'folder_id'     => $document->folder_id,
            'document_name' => $document->document_name,
            'document_type' => $document->document_type,
            'link_document' => $document->link_document,
        ];
    }

    // ============================================
    // DOCUMENT FOLDERS
    // ============================================

    /** Aturan nama folder tambahan (tanpa nomor; nomor diberikan sistem). */
    private function documentFolderNameRules(DeliveryProject $project, ?int $ignoreId = null): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                'not_regex:~[\\\\/:*?"<>|]~',
                'not_regex:~^\s*\d+\s*\.~',
                function ($attribute, $value, $fail) use ($project, $ignoreId) {
                    $taken = DeliveryProjectDocumentFolder::where('delivery_projects_id', $project->id)
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->get(['name'])
                        ->contains(fn ($f) => mb_strtolower(trim($f->name)) === mb_strtolower(trim((string) $value)));
                    if ($taken) {
                        $fail('A folder with this name already exists in this project.');
                    }
                },
            ],
        ];
    }

    private const DOCUMENT_FOLDER_NAME_MESSAGES = [
        'name.required'  => 'Folder name is required.',
        'name.max'       => 'Folder name may not be longer than 100 characters.',
        'name.not_regex' => 'Folder name cannot contain \\ / : * ? " < > | and cannot start with a number and a dot (the number is added automatically).',
    ];

    private function folderPayload(DeliveryProjectDocumentFolder $folder): array
    {
        return [
            'id'           => $folder->id,
            'number'       => $folder->number,
            'name'         => $folder->name,
            'display_name' => $folder->display_name,
            'is_default'   => $folder->is_default,
        ];
    }

    /**
     * Tambah folder dokumen. Nomor otomatis: 11, 12, 13, ... Subfolder OneDrive
     * langsung dibuat bila folder OneDrive project sudah ada; bila gagal, dibuat
     * saat upload pertama.
     */
    public function storeDocumentFolder(Request $request, DeliveryProject $project)
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $request->validate($this->documentFolderNameRules($project), self::DOCUMENT_FOLDER_NAME_MESSAGES);

        DeliveryProjectDocumentFolder::ensureDefaults($project);

        $folder = DB::transaction(function () use ($request, $project) {
            // Kunci baris project supaya dua Add Folder bersamaan tidak berebut nomor.
            DeliveryProject::whereKey($project->id)->lockForUpdate()->first();

            return DeliveryProjectDocumentFolder::create([
                'delivery_projects_id' => $project->id,
                'number'               => DeliveryProjectDocumentFolder::nextCustomNumber($project->id),
                'name'                 => $request->input('name'),
                'is_default'           => false,
            ]);
        });

        DeliveryProject::markActivity($project->id);

        $warning = null;
        if ($project->onedrive_folder_id) {
            try {
                (new ProjectDocumentFolderService())->ensureOneDriveFolder($folder, $project);
            } catch (\Throwable $e) {
                Log::warning('OneDrive document folder create failed', [
                    'project_id' => $project->id,
                    'folder_id'  => $folder->id,
                    'error'      => $e->getMessage(),
                ]);
                $warning = 'The folder was added, but it could not be created in OneDrive yet. It will be created on the first upload.';
            }
        }

        return response()->json([
            'success'     => true,
            'message'     => "Folder {$folder->display_name} added.",
            'warning'     => $warning,
            'folder'      => $this->folderPayload($folder),
            'next_number' => DeliveryProjectDocumentFolder::nextCustomNumber($project->id),
        ]);
    }

    /** Rename folder tambahan. Folder standar tidak bisa di-rename. */
    public function updateDocumentFolder(Request $request, DeliveryProject $project, DeliveryProjectDocumentFolder $folder)
    {
        if ((int) $folder->delivery_projects_id !== (int) $project->id) {
            abort(404);
        }
        if ($folder->is_default) {
            return response()->json(['success' => false, 'message' => 'Standard folders cannot be renamed.'], 422);
        }

        $request->merge(['name' => trim((string) $request->input('name'))]);
        $request->validate($this->documentFolderNameRules($project, $folder->id), self::DOCUMENT_FOLDER_NAME_MESSAGES);

        $folder->name = $request->input('name');

        if ($project->onedrive_folder_id) {
            try {
                (new ProjectDocumentFolderService())->renameOneDriveFolder($folder);
            } catch (\Throwable $e) {
                Log::error('OneDrive document folder rename failed', [
                    'folder_id' => $folder->id,
                    'error'     => $e->getMessage(),
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to rename the folder in OneDrive: ' . $e->getMessage(),
                ], 500);
            }
        }

        $folder->save();
        DeliveryProject::markActivity($project->id);

        return response()->json([
            'success' => true,
            'message' => 'Folder renamed.',
            'folder'  => $this->folderPayload($folder),
        ]);
    }

    /**
     * Hapus folder tambahan yang sudah kosong. Folder standar tidak bisa dihapus.
     * Subfolder OneDrive ikut dihapus hanya bila di sana juga kosong.
     */
    public function destroyDocumentFolder(DeliveryProject $project, DeliveryProjectDocumentFolder $folder)
    {
        if ((int) $folder->delivery_projects_id !== (int) $project->id) {
            abort(404);
        }
        if ($folder->is_default) {
            return response()->json(['success' => false, 'message' => 'Standard folders cannot be deleted.'], 422);
        }
        if ($folder->documents()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This folder still has documents. Move or delete them first.',
            ], 422);
        }

        $note = null;
        if ($project->onedrive_folder_id) {
            try {
                if (!(new ProjectDocumentFolderService())->deleteOneDriveFolderIfEmpty($folder)) {
                    $note = 'The folder in OneDrive still contains files, so it was kept there.';
                }
            } catch (\Throwable $e) {
                Log::warning('OneDrive document folder delete failed', [
                    'folder_id' => $folder->id,
                    'error'     => $e->getMessage(),
                ]);
                $note = 'The folder could not be removed from OneDrive and was kept there.';
            }
        }

        $folder->delete();
        DeliveryProject::markActivity($project->id);

        return response()->json([
            'success'     => true,
            'message'     => 'Folder deleted.',
            'warning'     => $note,
            'next_number' => DeliveryProjectDocumentFolder::nextCustomNumber($project->id),
        ]);
    }

    public function destroyDocument(Document $document)
    {
        $document->delete();
        
        if (request()->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Document deleted successfully'
            ]);
        }
        
        return back()->with('success', 'Document deleted successfully.');
    }

    // ============================================
    // TEAM MEMBER MANAGEMENT
    // ============================================

    /**
     * Get all team members for a project (API endpoint)
     */
    public function getTeamMembers(DeliveryProject $project)
    {
        // One entry per pivot row so that members holding multiple roles (e.g.
        // someone who is both Project Manager AND an MM Member) all surface in
        // the dropdown. belongsToMany() deduplicates by employee_id, so we query
        // the junction table directly and join the name from employee_basic_data.
        $rows = DB::table('delivery_project_employee as dpe')
            ->leftJoin('employee_basic_data as ebd', 'ebd.employee_id', '=', 'dpe.employee_id')
            ->where('dpe.delivery_projects_id', $project->id)
            ->orderBy('dpe.created_at')
            ->get([
                'dpe.employee_id',
                'dpe.role',
                'dpe.module',
                'dpe.employee_type',
                'dpe.member_name',
                'ebd.first_name',
                'ebd.last_name',
            ]);

        $teamMembers = $rows->map(function ($r) {
            // Anggota vendor tidak ada di master employee - namanya dari member_name.
            $name = trim(($r->first_name ?? '') . ' ' . ($r->last_name ?? ''));
            if ($name === '') {
                $name = trim((string) ($r->member_name ?? ''));
            }
            return [
                'employee_id'   => $r->employee_id,
                'name'          => $name !== '' ? $name : ('Employee #' . $r->employee_id),
                'role'          => $r->role,
                'module'        => $r->module,
                'employee_type' => $r->employee_type,
            ];
        });

        // FK-fallback roles: PM / Co PM / Project Admin stored only on the project
        // row (no pivot entry, e.g. projects created before the pivot flow). Mirror
        // the Team Members table on the show page so the dropdown is complete.
        $pivotIds = $rows->pluck('employee_id')->map(fn($id) => (string) $id)->all();
        $fkRoles = [
            ['id' => $project->project_manager_id, 'role' => 'Project Manager'],
            ['id' => $project->co_pm_id,            'role' => 'Co Project Manager'],
            ['id' => $project->project_admin_id,    'role' => 'Project Admin'],
        ];
        foreach ($fkRoles as $fk) {
            if (!$fk['id'] || in_array((string) $fk['id'], $pivotIds, true)) {
                continue;
            }
            $ebd = DB::table('employee_basic_data')
                ->where('employee_id', $fk['id'])
                ->first(['first_name', 'last_name']);
            $name = $ebd ? trim(($ebd->first_name ?? '') . ' ' . ($ebd->last_name ?? '')) : '';
            $teamMembers->push([
                'employee_id'   => $fk['id'],
                'name'          => $name !== '' ? $name : ('Employee #' . $fk['id']),
                'role'          => $fk['role'],
                'module'        => null,
                'employee_type' => null,
            ]);
        }

        return response()->json([
            'success' => true,
            'team_members' => $teamMembers->values(),
        ]);
    }

    // ── project-role FK map ──────────────────────────────────────────────────
    private const PROJECT_ROLE_COLUMNS = [
        'Project Manager'    => 'project_manager_id',
        'Co Project Manager' => 'co_pm_id',
        'Project Admin'      => 'project_admin_id',
    ];

    /**
     * Sync project_manager_id / co_pm_id / project_admin_id on the project row
     * after a team-member role change.
     *
     * @param DeliveryProject $project
     * @param string|int      $oldEmpId  - employee that previously held the URL param slot
     * @param string|int      $newEmpId  - employee that will now be attached
     * @param string          $newRole   - new role value
     */
    private function syncRoleColumns(DeliveryProject $project, $oldEmpId, $newEmpId, string $newRole): void
    {
        // Clear the old employee from any project-role column they held
        foreach (self::PROJECT_ROLE_COLUMNS as $col) {
            if ((string) $project->$col === (string) $oldEmpId) {
                $project->$col = null;
            }
        }

        // Assign the new employee to the matching column (if role is a project role)
        if (isset(self::PROJECT_ROLE_COLUMNS[$newRole])) {
            $project->{self::PROJECT_ROLE_COLUMNS[$newRole]} = $newEmpId ?: null;
        }

        $project->save();
    }

    /**
     * Tambah anggota tim. Dua jalur, dibedakan `member_source`:
     *
     *  - "employee" → orang dari master Employee. Employee Type TIDAK dikirim
     *    dari form; diturunkan dari employee_basic_data.employee_type
     *    (Internal/External, lihat EmployeeBasicData::deriveEmployeeType).
     *    Module dipilih dari kualifikasi employee tersebut.
     *
     *  - "vendor" → orang vendor yang tidak ada di master Employee. Vendor
     *    dipilih dari master Business Partner bertipe Vendor; nama, posisi, dan
     *    module diisi manual. Employee Type selalu "Vendor".
     */
    public function storeTeamMember(Request $request, DeliveryProject $project)
    {
        $source = $request->input('member_source') === 'vendor' ? 'vendor' : 'employee';

        $request->validate([
            'member_source' => 'nullable|in:employee,vendor',
            'role'          => 'required|in:Member,Lead,Project Manager,Co Project Manager,Project Admin,Coordinator Project',
            'assignment_type' => ['nullable', Rule::in(DeliveryProject::ASSIGNMENT_TYPES)],
            'start_date'    => 'required|date',
            'end_date'      => 'nullable|date|after_or_equal:start_date',
            'notes'         => 'nullable|string',
            'module'        => 'nullable|string|max:255',

            // Jalur employee
            'employee_id'   => [Rule::requiredIf($source === 'employee'), 'nullable', 'exists:employee,employee_id'],

            // Jalur vendor
            'vendor_id'     => [Rule::requiredIf($source === 'vendor'), 'nullable', 'exists:customer,customer_id'],
            'member_name'   => [Rule::requiredIf($source === 'vendor'), 'nullable', 'string', 'max:255'],
            'member_position' => 'nullable|string|max:255',
        ]);

        $pivotData = [
            'role'       => $request->role,
            'assignment_type' => $request->assignment_type ?: 'Main',
            'start_date' => $request->start_date,
            'end_date'   => $request->end_date,
            'notes'      => $request->notes,
        ];

        if ($source === 'vendor') {
            $vendor = Customer::with('basicData')->vendors()->where('customer_id', $request->vendor_id)->first();
            if (!$vendor) {
                return $this->teamMemberError($request, 'The selected vendor is not a Business Partner of type Vendor.');
            }

            $memberName = trim((string) $request->member_name);

            // Duplikat vendor: nama orang yang sama pada vendor & role yang sama
            // dan masih aktif (end_date NULL).
            $existsActive = DB::table('delivery_project_employee')
                ->where('delivery_projects_id', $project->id)
                ->whereNull('employee_id')
                ->where('vendor_id', $vendor->customer_id)
                ->where('member_name', $memberName)
                ->where('role', $request->role)
                ->whereNull('end_date')
                ->exists();

            if ($existsActive) {
                return $this->teamMemberError($request, 'This vendor person already has the same active role. Please set an end date on the previous entry first.');
            }

            // Module vendor bebas diketik - hanya dirapikan formatnya.
            $moduleValue = collect(explode(',', (string) $request->module))
                ->map(fn ($m) => trim($m))->filter()->unique()->values();

            DB::table('delivery_project_employee')->insert($pivotData + [
                'delivery_projects_id' => $project->id,
                'employee_id'          => null,
                'vendor_id'            => $vendor->customer_id,
                'vendor_name'          => $vendor->basicData->name_1 ?? $vendor->customer_code,
                'member_name'          => $memberName,
                'member_position'      => $request->member_position ? trim($request->member_position) : null,
                'module'               => $moduleValue->isEmpty() ? null : $moduleValue->implode(', '),
                'employee_type'        => 'Vendor',
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);

            // Kolom FK project-role (project_manager_id dkk) menunjuk ke master
            // employee, jadi TIDAK bisa diisi orang vendor - sengaja dilewati.

            // Pivot ditulis via query builder (tanpa event) → catat manual.
            $project->touchActivity();

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Team member added successfully']);
            }
            return back()->with('success', 'Team member added successfully.');
        }

        // ── Jalur employee ───────────────────────────────────────────────────
        // Employee Type turunan data employee, bukan input form.
        $employeeType = EmployeeBasicData::where('employee_id', $request->employee_id)->value('employee_type') ?: 'Internal';

        [$moduleValue, $unknownModules] = $this->sanitizeEmployeeModules($request->employee_id, $request->module);

        if ($unknownModules->isNotEmpty()) {
            return $this->teamMemberError(
                $request,
                'Module "' . $unknownModules->implode('", "') . '" is not part of this employee\'s qualification.'
            );
        }

        // Cek duplikat: satu employee boleh punya role sama selama entry sebelumnya
        // sudah memiliki end_date. Jika masih aktif (end_date NULL), tolak.
        $existsActive = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)
            ->where('employee_id', $request->employee_id)
            ->where('role', $request->role)
            ->whereNull('end_date')
            ->exists();

        if ($existsActive) {
            return $this->teamMemberError($request, 'This employee already has the same active role. Please set an end date on the previous entry first.');
        }

        $project->teamMembers()->attach($request->employee_id, $pivotData + [
            'module'        => $moduleValue,
            'employee_type' => $employeeType,
            'vendor_id'     => null,
            'vendor_name'   => null,
        ]);

        $project->touchActivity();

        // Sync project-role FK column if applicable
        if (isset(self::PROJECT_ROLE_COLUMNS[$request->role])) {
            $project->{self::PROJECT_ROLE_COLUMNS[$request->role]} = $request->employee_id;
            $project->save();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Team member added successfully']);
        }
        return back()->with('success', 'Team member added successfully.');
    }

    /**
     * Module anggota tim BUKAN free text: hanya modul yang ada pada kualifikasi
     * employee (employee_qualification → modules) yang boleh dipakai. Dipanggil
     * di jalur BACA input mana pun (create project & add team member) supaya
     * request manual tidak bisa menyelundupkan modul asing.
     *
     * @return array{0: ?string, 1: \Illuminate\Support\Collection} [nilai siap simpan, modul tak dikenal]
     */
    private function sanitizeEmployeeModules($employeeId, $moduleInput): array
    {
        $allowed = DB::table('employee_qualification as eq')
            ->join('modules as m', 'm.id', '=', 'eq.module_id')
            ->where('eq.employee_id', $employeeId)
            ->pluck('m.name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values();

        $selected = collect(explode(',', (string) $moduleInput))
            ->map(fn ($m) => trim($m))
            ->filter()
            ->unique()
            ->values();

        $unknown = $selected->reject(
            fn ($m) => $allowed->contains(fn ($a) => strcasecmp($a, $m) === 0)
        )->values();

        return [$selected->isEmpty() ? null : $selected->implode(', '), $unknown];
    }

    /**
     * Balasan error seragam untuk aksi team member (AJAX 422 / redirect back).
     */
    private function teamMemberError(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }
        return back()->with('error', $message);
    }

    /**
     * Hapus SATU baris pivot team member berdasarkan ID barisnya.
     *
     * Identifikasinya lewat ID baris (bukan employee_id) karena anggota vendor
     * tidak punya entri di master employee - employee_id-nya NULL. Kolom FK
     * project-role (project_manager_id dkk) ikut dibersihkan kalau baris yang
     * dihapus adalah baris yang sedang dirujuk kolom tersebut.
     *
     * Gated `menu:delivery-project.team.delete`.
     */
    public function destroyTeamRow(Request $request, DeliveryProject $project, $rowId)
    {
        $row = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)
            ->where('id', $rowId)
            ->first();

        if (!$row) {
            return $this->teamMemberError($request, 'Team member entry not found.');
        }

        DB::table('delivery_project_employee')->where('id', $row->id)->delete();
        $project->touchActivity();

        if ($row->employee_id !== null && isset(self::PROJECT_ROLE_COLUMNS[$row->role])) {
            $col = self::PROJECT_ROLE_COLUMNS[$row->role];
            if ((string) $project->$col === (string) $row->employee_id) {
                $project->$col = null;
                $project->save();
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Team member removed successfully']);
        }
        return back()->with('success', 'Team member removed successfully.');
    }

    public function destroyTeamMember(Request $request, DeliveryProject $project, $employeeId)
    {
        $role = $request->input('role');

        if ($role) {
            // Targeted delete: remove only the specific role entry.
            DB::table('delivery_project_employee')
                ->where('delivery_projects_id', $project->id)
                ->where('employee_id', $employeeId)
                ->where('role', $role)
                ->delete();

            // Sync FK column only for this specific role
            if (isset(self::PROJECT_ROLE_COLUMNS[$role])) {
                $col = self::PROJECT_ROLE_COLUMNS[$role];
                if ((string) $project->$col === (string) $employeeId) {
                    $project->$col = null;
                    $project->save();
                }
            }
        } else {
            // Legacy / bulk: remove all pivot entries for this employee
            $project->teamMembers()->detach($employeeId);

            // Clear all FK columns that referenced this employee
            $dirty = false;
            foreach (self::PROJECT_ROLE_COLUMNS as $col) {
                if ((string) $project->$col === (string) $employeeId) {
                    $project->$col = null;
                    $dirty = true;
                }
            }
            if ($dirty) $project->save();
        }

        $project->touchActivity();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Team member removed successfully']);
        }
        return back()->with('success', 'Team member removed successfully.');
    }

    /**
     * Update satu baris penugasan tim (identifikasi via ID baris pivot).
     *
     * Baris diidentifikasi lewat ID pivot - bukan employee_id - karena anggota
     * vendor tidak punya employee_id sama sekali (lihat storeTeamMember).
     * Hanya role, end_date, dan notes yang boleh berubah.
     */
    public function updateTeamRow(Request $request, DeliveryProject $project, $rowId)
    {
        $request->validate([
            'role'      => 'required|in:Member,Lead,Project Manager,Co Project Manager,Project Admin,Coordinator Project',
            'assignment_type' => ['nullable', Rule::in(DeliveryProject::ASSIGNMENT_TYPES)],
            'end_date'  => 'nullable|date',
            'notes'     => 'nullable|string',
        ]);

        $row = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)
            ->where('id', $rowId)
            ->first();

        if (!$row) {
            return $this->teamMemberError($request, 'Team member entry not found.');
        }

        $oldRole = (string) $row->role;
        $newRole = $request->role;

        // Kalau role berubah, pastikan orang yang sama belum punya entri AKTIF
        // (end_date NULL) dengan role baru tersebut di baris lain.
        if ($newRole !== $oldRole) {
            $conflictQuery = DB::table('delivery_project_employee')
                ->where('delivery_projects_id', $project->id)
                ->where('id', '!=', $row->id)
                ->where('role', $newRole)
                ->whereNull('end_date');

            if ($row->employee_id !== null) {
                $conflictQuery->where('employee_id', $row->employee_id);
            } else {
                $conflictQuery->whereNull('employee_id')
                    ->where('vendor_id', $row->vendor_id)
                    ->where('member_name', $row->member_name);
            }

            if ($conflictQuery->exists()) {
                return $this->teamMemberError($request, 'This person already has an active entry with the selected role. Please set an end date on that entry first.');
            }
        }

        DB::table('delivery_project_employee')
            ->where('id', $row->id)
            ->update([
                'role'       => $newRole,
                'assignment_type' => $request->assignment_type ?: $row->assignment_type,
                'end_date'   => $request->end_date ?: null,
                'notes'      => $request->notes,
                'updated_at' => now(),
            ]);

        $project->touchActivity();

        // Sinkronkan FK column project-role. Kolom ini menunjuk master employee,
        // jadi hanya relevan untuk baris employee (baris vendor dilewati).
        if ($row->employee_id !== null) {
            if (isset(self::PROJECT_ROLE_COLUMNS[$oldRole])) {
                $oldCol = self::PROJECT_ROLE_COLUMNS[$oldRole];
                if ((string) $project->$oldCol === (string) $row->employee_id) {
                    $project->$oldCol = null;
                }
            }

            if (isset(self::PROJECT_ROLE_COLUMNS[$newRole])) {
                $newCol = self::PROJECT_ROLE_COLUMNS[$newRole];
                $project->$newCol = $row->employee_id;
            }

            $project->save();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Team member updated successfully']);
        }
        return back()->with('success', 'Team member updated successfully.');
    }

    /**
     * Close a project manually. Overrides the auto-derived category (kept 'Closed'
     * regardless of planning progress) and locks the project read-only until it is
     * reopened. Gated by menu:delivery-project.close-project.
     */
    public function close(Request $request, DeliveryProject $project)
    {
        if (!$project->is_closed) {
            $project->update([
                'is_closed' => true,
                'closed_at' => now(),
                'closed_by' => session('user.id'),
                'category'  => 'Closed',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Project closed successfully.']);
        }
        return back()->with('success', 'Project closed successfully.');
    }

    /**
     * Reopen a closed project. Clears the manual-close flag and lets the category
     * be recomputed from planning progress. Gated by menu:delivery-project.close-project.
     */
    public function reopen(Request $request, DeliveryProject $project)
    {
        if ($project->is_closed) {
            $project->is_closed = false;
            $project->closed_at = null;
            $project->closed_by = null;
            $project->save();

            // Category was pinned to 'Closed' while locked - recompute from planning now.
            $project->updateFromPlanning();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Project reopened successfully.']);
        }
        return back()->with('success', 'Project reopened successfully.');
    }

    public function destroy(Request $request, $project)
    {
        // NOTE: We resolve the model manually (instead of route-model binding) so
        // the operation is idempotent. A double-submitted DELETE (the second request
        // arriving after the row is already gone) previously threw ModelNotFound and
        // surfaced a scary "No query results" error even though the delete succeeded.
        // Treating an already-deleted project as success matches the desired end state.
        $model = DeliveryProject::find($project);

        if ($model) {
            try {
                $model->delete();
            } catch (\Throwable $e) {
                Log::error('DeliveryProjectController@destroy', ['id' => $project, 'error' => $e->getMessage()]);
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Failed to delete project. It may still have related records.',
                    ], 500);
                }
                return redirect()->route('projects.index')->with('error', 'Failed to delete the project.');
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Project deleted successfully.']);
        }
        return redirect()->route('projects.index')->with('success', 'Project deleted successfully.');
    }
    
    // Helper methods for region/city dropdowns
    public function getRegions(Request $request)
    {
        $geographical = $request->get('geographical');
        $regions = $this->getIndonesiaRegions($geographical);
        return response()->json($regions);
    }
    
    public function getCities(Request $request)
    {
        $region = $request->get('region');
        $cities = $this->getIndonesiaCities($region);
        return response()->json($cities);
    }
    
    private function getIndonesiaRegions($geographical = null)
    {
        $regions = [
            'Jawa' => [
                'DKI Jakarta', 'Jawa Barat', 'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur', 'Banten'
            ],
            'Sumatera' => [
                'Aceh', 'Sumatera Utara', 'Sumatera Barat', 'Riau', 'Kepulauan Riau', 
                'Jambi', 'Sumatera Selatan', 'Bengkulu', 'Lampung', 'Kepulauan Bangka Belitung'
            ],
            'Bali & Nusa Tenggara' => [
                'Bali', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur'
            ],
            'Kalimantan' => [
                'Kalimantan Barat', 'Kalimantan Tengah', 'Kalimantan Selatan', 
                'Kalimantan Timur', 'Kalimantan Utara'
            ],
            'Sulawesi' => [
                'Sulawesi Utara', 'Sulawesi Tengah', 'Sulawesi Selatan', 
                'Sulawesi Tenggara', 'Gorontalo', 'Sulawesi Barat'
            ],
            'Maluku' => [
                'Maluku', 'Maluku Utara'
            ],
            'Papua' => [
                'Papua', 'Papua Barat', 'Papua Selatan', 'Papua Tengah', 
                'Papua Pegunungan', 'Papua Barat Daya'
            ]
        ];
        
        return $geographical ? ($regions[$geographical] ?? []) : $regions;
    }
    
    private function getIndonesiaCities($region)
    {
        $cities = [
            'DKI Jakarta' => [
                'Jakarta Pusat', 'Jakarta Utara', 'Jakarta Barat', 'Jakarta Selatan', 'Jakarta Timur',
                'Kepulauan Seribu'
            ],
            
            'Jawa Barat' => [
                'Bandung', 'Bekasi', 'Bogor', 'Cirebon', 'Depok', 'Sukabumi', 'Tasikmalaya',
                'Banjar', 'Cimahi', 'Garut', 'Indramayu', 'Karawang', 'Kuningan', 'Majalengka',
                'Purwakarta', 'Subang', 'Sumedang', 'Ciamis', 'Cianjur', 'Pangandaran'
            ],
            
            'Jawa Tengah' => [
                'Semarang', 'Solo', 'Magelang', 'Salatiga', 'Pekalongan', 'Tegal',
                'Banyumas', 'Cilacap', 'Purbalingga', 'Banjarnegara', 'Kebumen', 'Purworejo',
                'Wonosobo', 'Klaten', 'Boyolali', 'Sukoharjo', 'Wonogiri', 'Karanganyar',
                'Sragen', 'Grobogan', 'Blora', 'Rembang', 'Pati', 'Kudus', 'Jepara',
                'Demak', 'Kendal', 'Temanggung', 'Batang', 'Pemalang', 'Brebes'
            ],
            
            'DI Yogyakarta' => [
                'Yogyakarta', 'Bantul', 'Sleman', 'Gunungkidul', 'Kulon Progo'
            ],
            
            'Jawa Timur' => [
                'Surabaya', 'Malang', 'Sidoarjo', 'Gresik', 'Mojokerto', 'Kediri', 'Jember',
                'Batu', 'Blitar', 'Madiun', 'Pasuruan', 'Probolinggo',
                'Bangkalan', 'Banyuwangi', 'Bojonegoro', 'Bondowoso', 'Jombang',
                'Lamongan', 'Lumajang', 'Magetan', 'Nganjuk', 'Ngawi', 'Pacitan',
                'Pamekasan', 'Ponorogo', 'Sampang', 'Situbondo', 'Sumenep',
                'Trenggalek', 'Tuban', 'Tulungagung'
            ],
            
            'Banten' => [
                'Serang', 'Tangerang', 'Tangerang Selatan', 'Cilegon',
                'Pandeglang', 'Lebak'
            ],
            
            'Aceh' => [
                'Banda Aceh', 'Sabang', 'Langsa', 'Lhokseumawe', 'Subulussalam',
                'Aceh Besar', 'Aceh Jaya', 'Aceh Selatan', 'Aceh Singkil', 'Aceh Tengah',
                'Aceh Tenggara', 'Aceh Timur', 'Aceh Utara', 'Bener Meriah', 'Bireuen',
                'Gayo Lues', 'Nagan Raya', 'Pidie', 'Pidie Jaya', 'Simeulue'
            ],
            
            'Sumatera Utara' => [
                'Medan', 'Binjai', 'Pematangsiantar', 'Tanjungbalai', 'Tebing Tinggi',
                'Padang Sidempuan', 'Gunungsitoli', 'Sibolga',
                'Asahan', 'Batubara', 'Dairi', 'Deli Serdang', 'Humbang Hasundutan',
                'Karo', 'Labuhanbatu', 'Labuhanbatu Selatan', 'Labuhanbatu Utara',
                'Langkat', 'Mandailing Natal', 'Nias', 'Nias Barat', 'Nias Selatan',
                'Nias Utara', 'Padang Lawas', 'Padang Lawas Utara', 'Pakpak Bharat',
                'Samosir', 'Serdang Bedagai', 'Simalungun', 'Tapanuli Selatan',
                'Tapanuli Tengah', 'Tapanuli Utara', 'Toba Samosir'
            ],
            
            'Sumatera Barat' => [
                'Padang', 'Bukittinggi', 'Padang Panjang', 'Pariaman', 'Payakumbuh',
                'Sawahlunto', 'Solok',
                'Agam', 'Dharmasraya', 'Kepulauan Mentawai', 'Lima Puluh Kota',
                'Padang Pariaman', 'Pasaman', 'Pasaman Barat', 'Pesisir Selatan',
                'Sijunjung', 'Solok Selatan', 'Tanah Datar'
            ],
            
            'Riau' => [
                'Pekanbaru', 'Dumai',
                'Bengkalis', 'Indragiri Hilir', 'Indragiri Hulu', 'Kampar',
                'Kepulauan Meranti', 'Kuantan Singingi', 'Pelalawan', 'Rokan Hilir',
                'Rokan Hulu', 'Siak'
            ],
            
            'Kepulauan Riau' => [
                'Batam', 'Tanjung Pinang',
                'Bintan', 'Karimun', 'Kepulauan Anambas', 'Lingga', 'Natuna'
            ],
            
            'Jambi' => [
                'Jambi', 'Sungai Penuh',
                'Batang Hari', 'Bungo', 'Kerinci', 'Merangin', 'Muaro Jambi',
                'Sarolangun', 'Tanjung Jabung Barat', 'Tanjung Jabung Timur', 'Tebo'
            ],
            
            'Sumatera Selatan' => [
                'Palembang', 'Lubuklinggau', 'Pagar Alam', 'Prabumulih',
                'Banyuasin', 'Empat Lawang', 'Lahat', 'Muara Enim', 'Musi Banyuasin',
                'Musi Rawas', 'Musi Rawas Utara', 'Ogan Ilir', 'Ogan Komering Ilir',
                'Ogan Komering Ulu', 'Ogan Komering Ulu Selatan', 'Ogan Komering Ulu Timur',
                'Penukal Abab Lematang Ilir'
            ],
            
            'Bengkulu' => [
                'Bengkulu',
                'Bengkulu Selatan', 'Bengkulu Tengah', 'Bengkulu Utara', 'Kaur',
                'Kepahiang', 'Lebong', 'Mukomuko', 'Rejang Lebong', 'Seluma'
            ],
            
            'Lampung' => [
                'Bandar Lampung', 'Metro',
                'Lampung Barat', 'Lampung Selatan', 'Lampung Tengah', 'Lampung Timur',
                'Lampung Utara', 'Mesuji', 'Pesawaran', 'Pesisir Barat', 'Pringsewu',
                'Tanggamus', 'Tulang Bawang', 'Tulang Bawang Barat', 'Way Kanan'
            ],
            
            'Kepulauan Bangka Belitung' => [
                'Pangkal Pinang',
                'Bangka', 'Bangka Barat', 'Bangka Selatan', 'Bangka Tengah',
                'Belitung', 'Belitung Timur'
            ],
            
            'Bali' => [
                'Denpasar',
                'Badung', 'Bangli', 'Buleleng', 'Gianyar', 'Jembrana', 'Karangasem',
                'Klungkung', 'Tabanan'
            ],
            
            'Nusa Tenggara Barat' => [
                'Mataram', 'Bima',
                'Dompu', 'Lombok Barat', 'Lombok Tengah', 'Lombok Timur', 'Lombok Utara',
                'Sumbawa', 'Sumbawa Barat'
            ],
            
            'Nusa Tenggara Timur' => [
                'Kupang',
                'Alor', 'Belu', 'Ende', 'Flores Timur', 'Kupang', 'Lembata',
                'Manggarai', 'Manggarai Barat', 'Manggarai Timur', 'Nagekeo', 'Ngada',
                'Rote Ndao', 'Sabu Raijua', 'Sikka', 'Sumba Barat', 'Sumba Barat Daya',
                'Sumba Tengah', 'Sumba Timur', 'Timor Tengah Selatan', 'Timor Tengah Utara'
            ],
            
            'Kalimantan Barat' => [
                'Pontianak', 'Singkawang',
                'Bengkayang', 'Kapuas Hulu', 'Kayong Utara', 'Ketapang', 'Kubu Raya',
                'Landak', 'Melawi', 'Mempawah', 'Sambas', 'Sanggau', 'Sekadau', 'Sintang'
            ],
            
            'Kalimantan Tengah' => [
                'Palangka Raya',
                'Barito Selatan', 'Barito Timur', 'Barito Utara', 'Gunung Mas',
                'Kapuas', 'Katingan', 'Kotawaringin Barat', 'Kotawaringin Timur',
                'Lamandau', 'Murung Raya', 'Pulang Pisau', 'Seruyan', 'Sukamara'
            ],
            
            'Kalimantan Selatan' => [
                'Banjarmasin', 'Banjarbaru',
                'Balangan', 'Banjar', 'Barito Kuala', 'Hulu Sungai Selatan',
                'Hulu Sungai Tengah', 'Hulu Sungai Utara', 'Kotabaru', 'Tabalong',
                'Tanah Bumbu', 'Tanah Laut', 'Tapin'
            ],
            
            'Kalimantan Timur' => [
                'Balikpapan', 'Bontang', 'Samarinda',
                'Berau', 'Kutai Barat', 'Kutai Kartanegara', 'Kutai Timur',
                'Mahakam Ulu', 'Paser', 'Penajam Paser Utara'
            ],
            
            'Kalimantan Utara' => [
                'Tarakan',
                'Bulungan', 'Malinau', 'Nunukan', 'Tana Tidung'
            ],
            
            'Sulawesi Utara' => [
                'Manado', 'Bitung', 'Kotamobagu', 'Tomohon',
                'Bolaang Mongondow', 'Bolaang Mongondow Selatan', 'Bolaang Mongondow Timur',
                'Bolaang Mongondow Utara', 'Kepulauan Sangihe', 'Kepulauan Siau Tagulandang Biaro',
                'Kepulauan Talaud', 'Minahasa', 'Minahasa Selatan', 'Minahasa Tenggara',
                'Minahasa Utara'
            ],
            
            'Sulawesi Tengah' => [
                'Palu',
                'Banggai', 'Banggai Kepulauan', 'Banggai Laut', 'Buol', 'Donggala',
                'Morowali', 'Morowali Utara', 'Parigi Moutong', 'Poso', 'Sigi',
                'Tojo Una-Una', 'Toli-Toli'
            ],
            
            'Sulawesi Selatan' => [
                'Makassar', 'Palopo', 'Parepare',
                'Bantaeng', 'Barru', 'Bone', 'Bulukumba', 'Enrekang', 'Gowa',
                'Jeneponto', 'Kepulauan Selayar', 'Luwu', 'Luwu Timur', 'Luwu Utara',
                'Maros', 'Pangkajene dan Kepulauan', 'Pinrang', 'Sidenreng Rappang',
                'Sinjai', 'Soppeng', 'Takalar', 'Tana Toraja', 'Toraja Utara', 'Wajo'
            ],
            
            'Sulawesi Tenggara' => [
                'Kendari', 'Baubau',
                'Bombana', 'Buton', 'Buton Selatan', 'Buton Tengah', 'Buton Utara',
                'Kolaka', 'Kolaka Timur', 'Kolaka Utara', 'Konawe', 'Konawe Kepulauan',
                'Konawe Selatan', 'Konawe Utara', 'Muna', 'Muna Barat', 'Wakatobi'
            ],
            
            'Gorontalo' => [
                'Gorontalo',
                'Boalemo', 'Bone Bolango', 'Gorontalo', 'Gorontalo Utara', 'Pohuwato'
            ],
            
            'Sulawesi Barat' => [
                'Mamuju',
                'Majene', 'Mamasa', 'Mamuju', 'Mamuju Tengah', 'Mamuju Utara', 'Polewali Mandar'
            ],
            
            'Maluku' => [
                'Ambon', 'Tual',
                'Buru', 'Buru Selatan', 'Kepulauan Aru', 'Maluku Barat Daya',
                'Maluku Tengah', 'Maluku Tenggara', 'Maluku Tenggara Barat', 'Seram Bagian Barat',
                'Seram Bagian Timur'
            ],
            
            'Maluku Utara' => [
                'Ternate', 'Tidore Kepulauan',
                'Halmahera Barat', 'Halmahera Selatan', 'Halmahera Tengah', 'Halmahera Timur',
                'Halmahera Utara', 'Kepulauan Sula', 'Pulau Morotai', 'Pulau Taliabu'
            ], 
            'Papua' => [
                'Jayapura', 'Biak Numfor', 'Jayapura', 'Keerom', 'Kepulauan Yapen',
                'Mamberamo Raya', 'Sarmi', 'Supiori', 'Waropen'
            ],
            'Papua Barat' => [
                'Manokwari', 'Fakfak', 'Kaimana', 'Manokwari Selatan', 'Pegunungan Arfak',
                'Teluk Bintuni', 'Teluk Wondama'
            ],
            'Papua Selatan' => [
                'Merauke', 'Asmat', 'Boven Digoel', 'Mappi'
            ],
            'Papua Tengah' => [
                'Nabire', 'Mimika', 'Paniai', 'Puncak Jaya', 'Puncak', 'Dogiyai', 
                'Intan Jaya', 'Deiyai'
            ],
            'Papua Pegunungan' => [
                'Jayawijaya', 'Lanny Jaya', 'Tolikara', 'Mamberamo Tengah', 'Yalimo',
                'Nduga', 'Pegunungan Bintang', 'Yahukimo'
            ],
            'Papua Barat Daya' => [
                'Sorong', 'Sorong Selatan', 'Raja Ampat', 'Maybrat', 'Tambrauw'
            ],
        ];
        
        return $cities[$region] ?? [];
    }

    /**
     * Generate (or re-generate) an OneDrive folder + anonymous edit link for a project.
     * Struktur hierarki: DELIVERY PROJECT / {Customer} / {ProjectFolder}
     * Idempotent: if a folder already exists, only the share link is recreated.
     */
    public function generateFolder(Request $request, DeliveryProject $project)
    {
        $request->validate([
            'folder_name' => ['nullable', 'string', 'max:255', 'not_regex:~[\\\\/:*?"<>|]~'],
        ], [
            'folder_name.not_regex' => 'Folder name cannot contain: \\ / : * ? " < > |',
        ]);

        try {
            $oneDrive   = new OneDriveService();
            $folderName = trim($request->input('folder_name') ?: ($project->name ?? 'Project-' . $project->id));

            if ($project->onedrive_folder_id) {
                // Folder already exists - just recreate the share link
                $link = $oneDrive->createShareLink($project->onedrive_folder_id);
                $project->applyOneDriveShareLink($link);
            } else {
                // Hierarki: DELIVERY PROJECT > Customer > Project Folder
                $project->load('client.basicData');
                // config(), bukan env(): env() di luar config/ selalu null saat config:cache aktif.
                $deliveryProjectPath = config('services.microsoft_graph.delivery_project_path', 'DELIVERY PROJECT');
                $customerName        = strtoupper(trim($project->client->basicData->name_1 ?? 'UNKNOWN'));

                // Find or create customer folder inside DELIVERY PROJECT
                $customerFolderId = $oneDrive->findOrCreateFolderInPath($deliveryProjectPath, $customerName);

                // Create project sub-folder inside customer folder
                $folderId = $oneDrive->createSubFolder($customerFolderId, $folderName);
                $project->update(['onedrive_folder_id' => $folderId]);

                $link = $oneDrive->createShareLink($folderId);
                $project->applyOneDriveShareLink($link);

                // ID subfolder lama (bila ada) milik folder project sebelumnya.
                DeliveryProjectDocumentFolder::where('delivery_projects_id', $project->id)
                    ->update(['onedrive_folder_id' => null]);
            }

            // Subfolder dokumen (01. Discover ... 00. Other + folder tambahan,
            // Plan Cost di dalam Discover). Juga melengkapi project lama yang
            // foldernya dibuat sebelum ada folder dokumen. Gagal per folder
            // hanya dicatat; folder itu dibuat saat upload pertama.
            (new ProjectDocumentFolderService($oneDrive))->syncAll($project);

            return response()->json([
                'success'          => true,
                'message'          => 'OneDrive folder ready.',
                'folder_url'       => $link['url'],
                'link_scope'       => $link['scope'],
                'link_scope_label' => $project->refresh()->onedrive_link_scope_label,
                'link_expires_at'  => $link['expires_at']?->toIso8601String(),
                // Ditampilkan sebagai peringatan di UI: link bukan "Anyone with the link",
                // jadi customer di luar tenant tidak akan bisa membukanya.
                'link_warning'     => $project->onedrive_link_warning,
            ]);

        } catch (\Exception $e) {
            Log::error('OneDrive generateFolder failed (project)', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate OneDrive folder: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload a file to the project's OneDrive folder and save metadata to DB.
     */
    public function uploadDocument(Request $request, DeliveryProject $project)
    {
        if (!$project->onedrive_folder_id) {
            return response()->json([
                'success' => false,
                'message' => 'OneDrive folder has not been created. Please create the folder first.',
            ], 422);
        }

        $request->validate([
            'file'          => 'required|file|max:102400',
            'document_name' => 'nullable|string|max:255',
            'document_type' => 'required|string|max:100',
        ], [
            'file.max' => 'Ukuran file maksimal 100 MB.',
        ]);

        $folder       = $this->resolveDocumentFolder($request, $project);
        $file         = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $docName      = $request->input('document_name') ?: $originalName;

        try {
            $oneDrive = new OneDriveService();

            $result   = $oneDrive->uploadFile(
                (new ProjectDocumentFolderService($oneDrive))->ensureOneDriveFolder($folder, $project),
                $originalName,
                file_get_contents($file->getRealPath()),
                $file->getMimeType() ?: 'application/octet-stream'
            );

            // Create anonymous view link for the uploaded file
            $shareUrl = $oneDrive->createAnonymousLink($result['id'], 'view');

            $document = $project->documents()->create([
                'folder_id'        => $folder->id,
                'document_name'    => $docName,
                'link_document'    => $shareUrl,
                'onedrive_item_id' => $result['id'],
                'document_type'    => $request->document_type,
            ]);

            return response()->json([
                'success'  => true,
                'message'  => 'Document uploaded successfully.',
                'document' => $this->documentPayload($document),
            ]);

        } catch (\Exception $e) {
            Log::error('Document upload to OneDrive failed', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Upload failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a OneDrive upload session so the client can upload the file directly.
     * Returns only an uploadUrl - no file data passes through this server.
     */
    public function createDocumentUploadSession(Request $request, DeliveryProject $project)
    {
        if (!$project->onedrive_folder_id) {
            return response()->json([
                'success' => false,
                'message' => 'OneDrive folder has not been created for this project.',
            ], 422);
        }

        $request->validate([
            'filename'      => 'required|string|max:255',
            'document_name' => 'nullable|string|max:255',
            'document_type' => 'required|string|max:100',
            'folder_id'     => 'required',
        ], [
            'folder_id.required' => 'Please choose a folder.',
        ]);
        $folder = $this->resolveDocumentFolder($request, $project);

        try {
            $oneDrive  = new OneDriveService();
            // File langsung di-upload ke subfolder OneDrive folder yang dipilih.
            $uploadUrl = $oneDrive->createUploadSession(
                (new ProjectDocumentFolderService($oneDrive))->ensureOneDriveFolder($folder, $project),
                $request->input('filename')
            );

            return response()->json([
                'success'    => true,
                'upload_url' => $uploadUrl,
            ]);
        } catch (\Exception $e) {
            Log::error('createDocumentUploadSession failed', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create upload session: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * After the client has uploaded the file directly to OneDrive,
     * create a share link and save the document metadata to the database.
     */
    public function finalizeDocumentUpload(Request $request, DeliveryProject $project)
    {
        if (!$project->onedrive_folder_id) {
            return response()->json([
                'success' => false,
                'message' => 'OneDrive folder not found.',
            ], 422);
        }

        $request->validate([
            'onedrive_item_id' => 'required|string',
            'document_name'    => 'nullable|string|max:255',
            'document_type'    => 'required|string|max:100',
            'filename'         => 'required|string|max:255',
            'folder_id'        => 'required',
        ], [
            'folder_id.required' => 'Please choose a folder.',
        ]);
        $folder = $this->resolveDocumentFolder($request, $project);

        try {
            $oneDrive = new OneDriveService();
            $shareUrl = $oneDrive->createAnonymousLink($request->input('onedrive_item_id'), 'view');

            $docName  = $request->input('document_name') ?: $request->input('filename');
            $document = $project->documents()->create([
                'folder_id'        => $folder->id,
                'document_name'    => $docName,
                'link_document'    => $shareUrl,
                'onedrive_item_id' => $request->input('onedrive_item_id'),
                'document_type'    => $request->input('document_type'),
            ]);

            return response()->json([
                'success'  => true,
                'message'  => 'Document uploaded successfully.',
                'document' => $this->documentPayload($document),
            ]);
        } catch (\Exception $e) {
            Log::error('finalizeDocumentUpload failed', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to finalize upload: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteFolder(Request $request, DeliveryProject $project)
    {
        if (!$project->onedrive_folder_id) {
            return response()->json(['success' => false, 'message' => 'No folder to delete.'], 400);
        }

        try {
            (new OneDriveService())->deleteFolder($project->onedrive_folder_id);
            $project->update([
                'onedrive_folder_id'       => null,
                'onedrive_folder_url'      => null,
                'onedrive_link_scope'      => null,
                'onedrive_link_expires_at' => null,
                'onedrive_link_checked_at' => null,
            ]);
            // Subfolder dokumen ikut terhapus bersama folder project di OneDrive;
            // folder dokumen di EcoSystem tetap ada dan dibuat ulang nanti.
            DeliveryProjectDocumentFolder::where('delivery_projects_id', $project->id)
                ->update(['onedrive_folder_id' => null]);
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('OneDrive deleteFolder failed (project)', [
                'project_id' => $project->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}