<?php

namespace App\Http\Controllers\Delivery;

use App\Enums\RoleId;
use App\Http\Controllers\Controller;
use App\Models\DeliverySupport;
use App\Models\DeliverySupportType;
use App\Models\DeliverySupportPhase;
use App\Models\DeliverySupportPlanning;
use App\Models\DeliverySupportActivity;
use App\Models\DeliverySupportPaymentTerm;
use App\Models\DeliverySupportViewConfiguration;
use App\Models\DeliveryList;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\DeliverySupportCustomerPic;
use App\Models\Employee;
use App\Models\Module;
use App\Models\Ticket;
use App\Models\AuthUser;
use App\Services\OneDriveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class DeliverySupportController extends Controller
{
    /**
     * Parse the comma-separated employee-id string sent by the Support
     * Manager multi-select dropdown into a clean array of ints.
     */
    private function parseEmployeeIdList(?string $csv): array
    {
        if (!$csv) {
            return [];
        }

        return collect(explode(',', $csv))
            ->map(fn ($v) => trim($v))
            ->filter(fn ($v) => $v !== '' && is_numeric($v))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Display listing of support deliveries
     */
    public function index(Request $request)
    {
        $query = DeliverySupport::with(['client.basicData', 'deliveryOwner', 'supportManagers.basicData']);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('type', 'like', "%{$search}%")
                    ->orWhere('io_number', 'like', "%{$search}%")
                    ->orWhereHas('client', function ($cq) use ($search) {
                        $cq->whereHas('basicData', function ($bq) use ($search) {
                            $bq->where('name_1', 'like', "%{$search}%");
                        });
                    });
            });
        }

        // Filter by status
        if ($request->filled('status')) {
            if ($request->status === 'completed') {
                $query->where('calculated_progress', '>=', 100);
            } elseif ($request->status === 'in_progress') {
                $query->where('calculated_progress', '>', 0)
                    ->where('calculated_progress', '<', 100);
            } elseif ($request->status === 'not_started') {
                $query->where('calculated_progress', 0);
            }
        }

        // Filter by client
        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        $supports = $query->orderBy('created_at', 'desc')->get();
        $clients = Customer::with('basicData')->customers()->get();

        return view('delivery.support.list.index', compact('supports', 'clients'));
    }

    /**
     * Export daftar Delivery Support ke Excel. Query `ids` (opsional, dipisah
     * koma) membatasi export ke baris yang sedang terlihat di tabel.
     */
    public function export(Request $request)
    {
        $ids = $this->parseEmployeeIdList($request->query('ids'));

        $supports = DeliverySupport::with(['client.basicData', 'supportManagers'])
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->get();

        // Kolom PIC menyimpan employee_id; `full_name` adalah accessor (bukan
        // kolom), jadi resolve lewat satu map.
        $employeeIds = $supports->flatMap(fn ($s) => [
            $s->delivery_owner_id,
            $s->co_pm_id,
            $s->support_admin_id,
            $s->sales_id,
            ...$s->supportManagers->pluck('employee_id')->all(),
        ])->filter()->unique()->values();

        $employeeNames = \App\Models\EmployeeBasicData::whereIn('employee_id', $employeeIds)
            ->get()
            ->mapWithKeys(fn ($b) => [$b->employee_id => $b->full_name]);

        $name = fn ($id) => $id ? ($employeeNames[$id] ?? '-') : '-';
        $text = fn ($v) => filled($v) ? $v : '-';
        $date = fn ($d) => $d ? $d->format('Y-m-d') : '-';

        $rows = $supports->map(fn (DeliverySupport $s) => [
            'customer'        => $text($s->client->basicData->name_1 ?? null),
            'name'            => $text($s->name),
            'type'            => $text($s->type),
            'io_number'       => $text($s->io_number),
            'total_mandays'   => $s->total_mandays ?? 0,
            'start_date'      => $date($s->start_date),
            'end_date'        => $date($s->end_date),
            'delivery_owner'  => $name($s->delivery_owner_id),
            'support_manager' => $s->supportManagers->isEmpty()
                ? '-'
                : $s->supportManagers->map(fn ($m) => $name($m->employee_id))->implode(', '),
            'co_pm'           => $name($s->co_pm_id),
            'support_admin'   => $name($s->support_admin_id),
            'sales'           => $name($s->sales_id),
        ])
        // Urut per Customer (A-Z), lalu Support Name. Nama customer ada di tabel
        // basic data (bukan kolom support), jadi diurutkan di sini, bukan di query.
        ->sort(fn ($a, $b) => strcasecmp($a['customer'], $b['customer']) ?: strcasecmp($a['name'], $b['name']))
        ->values();

        return \App\Support\ExportColumns::download(
            $request,
            'delivery_support',
            new \App\Exports\DeliverySupportExport($rows),
            'Delivery_Support_' . now()->format('Ymd_His') . '.xlsx'
        );
    }

    /**
     * Display planning list - all supports with planning progress
     */
    public function planningList(Request $request)
    {
        $query = DeliverySupport::with([
            'client.basicData',
            'deliveryOwner.basicData',
            'supportManagers.basicData',
            'phases' => function ($q) {
                $q->where('is_visible', true)->orderBy('order_sequence');
            },
            'activities'
        ]);

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('client', function ($cq) use ($search) {
                        $cq->whereHas('basicData', function ($bq) use ($search) {
                            $bq->where('name_1', 'like', "%{$search}%");
                        });
                    });
            });
        }

        // Filter by status
        if ($request->filled('status')) {
            if ($request->status === 'completed') {
                $query->where('calculated_progress', '>=', 100);
            } elseif ($request->status === 'in_progress') {
                $query->where('calculated_progress', '>', 0)
                    ->where('calculated_progress', '<', 100);
            } elseif ($request->status === 'not_started') {
                $query->where('calculated_progress', 0);
            }
        }

        $supports = $query->orderBy('created_at', 'desc')->get();

        return view('delivery.support.list.planning-list', compact('supports'));
    }

    /**
     * Show create form
     */
    public function create()
    {
        $clients = Customer::with('basicData')->customers()->get();
        $vendors = $this->vendorOptions();
        $employees = Employee::with('basicData')->where('is_active', true)->get();
        $modules = Module::active()->orderBy('name')->get();

        // Dropdown "Type" - master data (menu Management > Master Delivery
        // Settings > Support Type), bukan hardcode lagi.
        $supportTypes = DeliverySupportType::active()->orderBy('order_seq')->orderBy('name')->pluck('name');

        return view('delivery.support.list.create', compact('clients', 'vendors', 'employees', 'modules', 'supportTypes'));
    }

    /**
     * Business Partner bertipe Vendor untuk dropdown "Vendor" (create/edit/show).
     * Master-nya sama dengan customer (tabel `customer`), dibedakan kolom `type`.
     */
    private function vendorOptions()
    {
        return Customer::with('basicData')
            ->vendors()
            ->get()
            ->sortBy(fn($v) => strtolower($v->basicData->name_1 ?? $v->customer_code ?? 'zzz'))
            ->values();
    }

    /**
     * Store new support delivery
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'client_id' => ['required', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)],
            'vendor_id' => ['nullable', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_VENDOR)],
            'io_number' => ['nullable', 'string', 'max:255', Rule::unique('delivery_support', 'io_number')],
            'type' => ['required', Rule::in(DeliverySupportType::active()->pluck('name'))],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'resolution_estimated' => 'nullable|date',
            'delivery_owner_id' => 'nullable|exists:employee,employee_id',
            'support_manager_ids' => 'nullable|string',
            'co_pm_id' => 'nullable|exists:employee,employee_id',
            'support_admin_id' => 'nullable|exists:employee,employee_id',
            'sales_id' => 'nullable|exists:employee,employee_id',
            'support_method' => 'nullable|string|max:100',
            'total_mandays' => 'nullable|integer|min:0',
            'approval_date' => 'nullable|date',
            'approval_name' => 'nullable|string|max:255',
            'service_window_start' => 'nullable|date_format:H:i',
            'service_window_end' => 'nullable|date_format:H:i|after_or_equal:service_window_start',
            'module_ids' => 'nullable|string',
        ], [
            'io_number.unique' => 'IO Number ini sudah digunakan oleh delivery support lain.',
        ]);

        DB::beginTransaction();
        try {
            // Create delivery list entry
            $deliveryList = DeliveryList::create([]);

            // Create support
            $support = DeliverySupport::create([
                'id_delivery_list' => $deliveryList->id,
                'client_id' => $validated['client_id'],
                'vendor_id' => ($validated['vendor_id'] ?? null) ?: null,
                'io_number' => ($validated['io_number'] ?? null) ?: null,
                'name' => $validated['name'],
                'type' => $validated['type'],
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'resolution_estimated' => $validated['resolution_estimated'] ?? null,
                'delivery_owner_id' => $validated['delivery_owner_id'] ?? null,
                'co_pm_id' => $validated['co_pm_id'] ?? null,
                'support_admin_id' => $validated['support_admin_id'] ?? null,
                'sales_id' => $validated['sales_id'] ?? null,
                'support_method' => $validated['support_method'] ?? null,
                'total_mandays' => $validated['total_mandays'] ?? null,
                'approval_date' => $validated['approval_date'] ?? null,
                'approval_name' => $validated['approval_name'] ?? null,
                'service_window_start' => $validated['service_window_start'] ?? null,
                'service_window_end' => $validated['service_window_end'] ?? null,
                'created_by_id' => session('user.id'),
            ]);

            $support->supportManagers()->sync($this->parseEmployeeIdList($validated['support_manager_ids'] ?? null));
            $support->modules()->sync($this->parseEmployeeIdList($validated['module_ids'] ?? null));

            // Create default view configuration
            DeliverySupportViewConfiguration::create([
                'delivery_support_id' => $support->id,
                'default_view' => 'table',
            ]);

            // Create default phases (Support phase + Incident group)
            $this->createDefaultPhases($support);

            DB::commit();

            return redirect()
                ->route('delivery.support.show', $support)
                ->with('success', 'Support delivery created successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating support delivery', [
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return back()
                ->withInput()
                ->with('error', 'Failed to create support delivery');
        }
    }

    /**
     * Show edit form (mirror of create, pre-filled).
     */
    public function edit(DeliverySupport $support)
    {
        $support->load([
            'client.basicData',
            'deliveryOwner.basicData',
            'supportManagers.basicData',
            'coPm.basicData',
            'supportAdmin.basicData',
            'sales.basicData',
            'modules',
        ]);

        $clients   = Customer::with('basicData')->customers()->get();
        $vendors   = $this->vendorOptions();
        $employees = Employee::with('basicData')->where('is_active', true)->get();
        $modules   = Module::active()->orderBy('name')->get();

        // Dropdown "Type" - master data, bukan hardcode lagi. Nilai type
        // support ini tetap dipastikan muncul di daftar walau tipenya sudah
        // dinonaktifkan di master data, supaya form edit tidak diam-diam
        // "menghilangkan" pilihan yang sedang terpakai.
        $supportTypes = DeliverySupportType::active()->orderBy('order_seq')->orderBy('name')->pluck('name');
        if ($support->type && !$supportTypes->contains($support->type)) {
            $supportTypes->push($support->type);
        }

        return view('delivery.support.list.edit', compact('support', 'clients', 'vendors', 'employees', 'modules', 'supportTypes'));
    }

    /**
     * Full update (PUT). Updates every field that the create form exposes.
     * Type changes still gated to TICKET_MANAGER_GROUP (consistent with updateField).
     */
    public function update(Request $request, DeliverySupport $support)
    {
        $sessionUser = session('user');
        $roleIds     = array_map('intval', $sessionUser['role_ids'] ?? [$sessionUser['role']['id'] ?? 0]);
        $canEditType = (bool) array_intersect($roleIds, RoleId::TICKET_MANAGER_GROUP);

        $rules = [
            'name'                 => 'required|string|max:255',
            'client_id'            => ['required', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)],
            'vendor_id'            => ['nullable', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_VENDOR)],
            'io_number'            => ['nullable', 'string', 'max:255', Rule::unique('delivery_support', 'io_number')->ignore($support->id)],
            'start_date'           => 'nullable|date',
            'end_date'             => 'nullable|date|after_or_equal:start_date',
            'resolution_estimated' => 'nullable|date',
            'delivery_owner_id'    => 'nullable|exists:employee,employee_id',
            'support_manager_ids'  => 'nullable|string',
            'co_pm_id'             => 'nullable|exists:employee,employee_id',
            'support_admin_id'     => 'nullable|exists:employee,employee_id',
            'sales_id'             => 'nullable|exists:employee,employee_id',
            'support_method'       => 'nullable|string|max:100',
            'total_mandays'        => 'nullable|integer|min:0',
            'approval_date'        => 'nullable|date',
            'approval_name'        => 'nullable|string|max:255',
            'service_window_start' => 'nullable|date_format:H:i',
            'service_window_end'   => 'nullable|date_format:H:i|after_or_equal:service_window_start',
            'module_ids'           => 'nullable|string',
        ];
        if ($canEditType) {
            $rules['type'] = ['required', Rule::in(DeliverySupportType::active()->pluck('name'))];
        }

        $validated = $request->validate($rules, [
            'io_number.unique' => 'IO Number ini sudah digunakan oleh delivery support lain.',
        ]);

        try {
            $updateData = [
                'name'                 => $validated['name'],
                'client_id'            => $validated['client_id'],
                'vendor_id'            => ($validated['vendor_id'] ?? null) ?: null,
                'io_number'            => ($validated['io_number'] ?? null) ?: null,
                'start_date'           => $validated['start_date']           ?? null,
                'end_date'             => $validated['end_date']             ?? null,
                'resolution_estimated' => $validated['resolution_estimated'] ?? null,
                'delivery_owner_id'    => $validated['delivery_owner_id']    ?: null,
                'co_pm_id'             => $validated['co_pm_id']             ?: null,
                'support_admin_id'     => $validated['support_admin_id']     ?: null,
                'sales_id'             => $validated['sales_id']             ?: null,
                'support_method'       => $validated['support_method']       ?? null,
                'total_mandays'        => $validated['total_mandays']        ?? null,
                'approval_date'        => $validated['approval_date']        ?? null,
                'approval_name'        => $validated['approval_name']        ?? null,
                'service_window_start' => $validated['service_window_start'] ?? null,
                'service_window_end'   => $validated['service_window_end']   ?? null,
            ];
            if ($canEditType) {
                $updateData['type'] = $validated['type'];
            }

            $support->update($updateData);
            $support->supportManagers()->sync($this->parseEmployeeIdList($validated['support_manager_ids'] ?? null));
            $support->modules()->sync($this->parseEmployeeIdList($validated['module_ids'] ?? null));

            return redirect()
                ->route('delivery.support.show', $support)
                ->with('success', 'Support delivery updated successfully');

        } catch (\Exception $e) {
            Log::error('Error updating support delivery', [
                'support_id' => $support->id,
                'error'      => $e->getMessage(),
                'error_at'   => $e->getFile() . ':' . $e->getLine(),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Failed to update support delivery');
        }
    }

    /**
     * Show support delivery detail
     */
    public function show(DeliverySupport $support)
    {
        // Folder Support Documents bawaan (01. Administrasi, 02. Deliverable) untuk
        // support yang belum punya folder; murah (satu query baca bila sudah lengkap).
        \App\Models\DeliverySupportDocumentFolder::ensureDefaults($support);

        $support->load([
            'documentFolders',
            'client.basicData',
            'vendor.basicData',
            'deliveryOwner.basicData',
            'supportManagers.basicData',
            'coPm.basicData',
            'supportAdmin.basicData',
            'sales.basicData',
            'modules',
            'phases' => function ($q) {
                $q->orderBy('order_sequence');
            },
            'activities.phase',
            'activities.employees.basicData',
            'documents',
            'updates',
            'viewConfiguration'
        ]);

        // Get available employees for assignment
        $employees = Employee::with('basicData')
            ->where('is_active', true)
            ->get();

        // Get modules for the Support Information edit modal
        $modules = Module::active()->orderBy('name')->get();

        // Get clients for modal form (Business Partner bertipe Customer saja)
        $clients = Customer::with('basicData')->customers()->get();

        // Business Partner bertipe Vendor untuk dropdown Vendor di Financial section
        $vendors = $this->vendorOptions();

        // Diatur lewat Role Management (menu slug: sla.config), bukan role hardcode,
        // supaya role apa pun bisa diberi/dicabut akses kelola SLA Policy dari UI Role Management.
        $canManage = (bool) Employee::find(session('user.id'))?->hasPermission('sla.config');

        // Actual Cost = total of all leaf-level Plan Cost actual amounts (derived from
        // expense details). Seeds the "Actual Cost / GP / %" fields in the Financial
        // section on first paint; kept in sync afterwards by the Plan Cost JS.
        $actualCost = \App\Models\DeliverySupportCost::where('delivery_support_id', $support->id)
            ->whereDoesntHave('children')
            ->sum('actual_amount');

        // Tombol "Remove Ticket from DS" - dulu di-hardcode ke role EC Administrator,
        // sekarang diatur lewat Control Center → Menu Access (slug: delivery-support.remove-ticket).
        $canRemoveTicket = (bool) Employee::find(session('user.id'))?->hasPermission('delivery-support.remove-ticket');

        $linkedTickets = $canRemoveTicket
            ? DB::table('delivery_support_activities')
                ->join('ticket', 'delivery_support_activities.ticket_id', '=', 'ticket.ticket_id')
                ->whereNull('ticket.deleted_at')
                ->where('delivery_support_activities.delivery_support_id', $support->id)
                ->whereNotNull('delivery_support_activities.ticket_id')
                ->get([
                    'delivery_support_activities.id as activity_id',
                    'ticket.ticket_id',
                    'ticket.ticket_number',
                    'ticket.description',
                    'ticket.status',
                ])
            : collect();

        return view('delivery.support.list.show', compact('support', 'employees', 'modules', 'clients', 'vendors', 'canManage', 'canRemoveTicket', 'linkedTickets', 'actualCost'));
    }

    /**
     * Update specific fields via AJAX (section-based editing)
     */
    public function updateField(Request $request, DeliverySupport $support)
    {
        $section = $request->input('section');
        $data = $request->input('data', []);

        // Satu endpoint melayani beberapa section, jadi izinnya tidak bisa
        // ditentukan lewat middleware `menu:` di route - dicek per section di sini.
        // Team hanya punya aksi tambah/hapus, sehingga dipetakan ke `.manage`.
        $requiredSlug = [
            'support-info'  => 'delivery-support.general.edit',
            'approval-info' => 'delivery-support.approval.edit',
            'team-info'     => 'delivery-support.team.manage',
        ][$section] ?? null;

        if (!$requiredSlug) {
            return response()->json(['success' => false, 'message' => 'Invalid section specified'], 400);
        }

        $userId   = session('user.id');
        $employee = $userId ? Employee::find($userId) : null;
        if (!$employee || !$employee->canAccessMenu($requiredSlug)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Role Anda tidak memiliki izin untuk mengubah bagian ini.',
            ], 403);
        }

        try {
            switch ($section) {
                case 'support-info':
                    $sessionUser = session('user');
                    $roleIds     = array_map('intval', $sessionUser['role_ids'] ?? [$sessionUser['role']['id'] ?? 0]);
                    $canEditType = (bool) array_intersect($roleIds, RoleId::TICKET_MANAGER_GROUP);

                    $rules = [
                        'name' => 'required|string|max:255',
                        'client_id' => ['required', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_CUSTOMER)],
                        'support_method' => 'nullable|string|max:100',
                        'start_date' => 'nullable|date',
                        'end_date' => 'nullable|date|after_or_equal:start_date',
                        'resolution_estimated' => 'nullable|date',
                        'total_mandays' => 'nullable|integer|min:0',
                        'service_window_start' => 'nullable|date_format:H:i',
                        'service_window_end' => 'nullable|date_format:H:i|after_or_equal:service_window_start',
                        'module_ids' => 'nullable|string',
                    ];
                    if ($canEditType) {
                        $rules['type'] = ['nullable', Rule::in(DeliverySupportType::active()->pluck('name'))];
                    }

                    $validated = validator($data, $rules)->validate();

                    $updateData = [
                        'name' => $validated['name'],
                        'client_id' => $validated['client_id'],
                        'support_method' => $validated['support_method'] ?? null,
                        'start_date' => $validated['start_date'] ?? null,
                        'end_date' => $validated['end_date'] ?? null,
                        'resolution_estimated' => $validated['resolution_estimated'] ?? null,
                        'total_mandays' => $validated['total_mandays'] ?? null,
                        'service_window_start' => $validated['service_window_start'] ?? null,
                        'service_window_end' => $validated['service_window_end'] ?? null,
                    ];
                    if ($canEditType) {
                        $updateData['type'] = $validated['type'] ?? null;
                    }

                    $support->update($updateData);
                    $support->modules()->sync($this->parseEmployeeIdList($validated['module_ids'] ?? null));
                    break;

                case 'approval-info':
                    $validated = validator($data, [
                        'approval_date' => 'nullable|date',
                        'approval_name' => 'nullable|string|max:255',
                    ])->validate();

                    $support->update([
                        'approval_date' => $validated['approval_date'] ?? null,
                        'approval_name' => $validated['approval_name'] ?? null,
                    ]);
                    break;

                case 'team-info':
                    $validated = validator($data, [
                        'delivery_owner_id'   => 'nullable|exists:employee,employee_id',
                        'support_manager_ids' => 'nullable|string',
                        'co_pm_id'            => 'nullable|exists:employee,employee_id',
                        'support_admin_id'    => 'nullable|exists:employee,employee_id',
                        'sales_id'            => 'nullable|exists:employee,employee_id',
                    ])->validate();

                    $support->update([
                        'delivery_owner_id'  => $validated['delivery_owner_id']  ?: null,
                        'co_pm_id'           => $validated['co_pm_id']           ?: null,
                        'support_admin_id'   => $validated['support_admin_id']   ?: null,
                        'sales_id'           => $validated['sales_id']           ?: null,
                    ]);
                    $support->supportManagers()->sync($this->parseEmployeeIdList($validated['support_manager_ids'] ?? null));
                    break;

                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid section specified'
                    ], 400);
            }

            return response()->json([
                'success' => true,
                'message' => 'Changes saved successfully'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Delivery support record data is invalid.',
                'errors' => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            Log::error('Error updating support field', [
                'support_id' => $support->id,
                'section' => $section,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update'
            ], 500);
        }
    }

    /**
     * Update financial / sales data (IO Number + Revenue + Plan Cost + Gross Profit).
     * Mirror dari DeliveryProject::updateFinancialInfo. IO Number wajib unik per
     * delivery support (satu IO Number hanya boleh dipakai oleh satu support).
     */
    public function updateFinancialInfo(Request $request, DeliverySupport $support)
    {
        $validated = $request->validate([
            'io_number' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('delivery_support', 'io_number')->ignore($support->id),
            ],
            'vendor_id'               => ['nullable', Rule::exists('customer', 'customer_id')->where('type', Customer::TYPE_VENDOR)],
            'revenue'                 => 'nullable|numeric|min:0',
            'plan_cost'               => 'nullable|numeric|min:0',
            // gross_profit & gross_profit_percentage sengaja TIDAK divalidasi/dipakai
            // dari request: keduanya nilai turunan yang dihitung ulang di server
            // (lihat di bawah). Selain menjaga konsistensi kalau JS gagal jalan,
            // ini juga menghilangkan 422 palsu saat Plan Cost > Revenue - dulu
            // persentase minus besar ditolak aturan `min:-100`.
        ], [
            'io_number.unique' => 'IO Number ini sudah digunakan oleh delivery support lain.',
        ]);

        $revenue  = $validated['revenue']   ?? null;
        $planCost = $validated['plan_cost'] ?? null;

        // Gross Profit = Revenue − Plan Cost; % = GP / Revenue × 100.
        // Keduanya NULL kalau dua-duanya kosong supaya field tetap tampil kosong.
        $grossProfit    = ($revenue === null && $planCost === null)
            ? null
            : (float) $revenue - (float) $planCost;
        $grossProfitPct = $grossProfit === null
            ? null
            : (((float) $revenue) != 0.0 ? round($grossProfit / (float) $revenue * 100, 2) : 0);

        // Kolom decimal(8,2) → clamp supaya rasio ekstrem (plan cost ≫ revenue)
        // tidak menggagalkan simpan dengan error DB.
        if ($grossProfitPct !== null) {
            $grossProfitPct = max(-999999.99, min(999999.99, $grossProfitPct));
        }

        $support->update([
            'io_number'               => $validated['io_number'] ?: null,
            'vendor_id'               => ($validated['vendor_id'] ?? null) ?: null,
            'revenue'                 => $revenue,
            'plan_cost'               => $planCost,
            'gross_profit'            => $grossProfit,
            'gross_profit_percentage' => $grossProfitPct,
        ]);

        // Payment term amounts are derived (amount = revenue × % / 100). Resync on
        // every save so terms that went stale from an earlier revenue edit are fixed.
        $this->syncPaymentTermAmounts($support);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Financial information updated successfully.']);
        }
        return back()->with('success', 'Financial information updated successfully.');
    }

    /**
     * Keep derived TOP amounts in sync with the current support revenue.
     * Termin basis Contract Line Item (fixed / % of line item) tidak diturunkan
     * dari revenue → dilewati.
     */
    private function syncPaymentTermAmounts(DeliverySupport $support): void
    {
        $revenue = (float) ($support->revenue ?? 0);

        DeliverySupportPaymentTerm::where('delivery_support_id', $support->id)
            ->where('basis', 'percentage')
            ->get()
            ->each(function (DeliverySupportPaymentTerm $term) use ($revenue) {
                $amount = $term->effectiveAmount($revenue);
                if (abs((float) $term->amount - $amount) > 0.001) {
                    $term->update(['amount' => $amount]);
                }
            });
    }

    /**
     * Delete support delivery
     */
    public function destroy(DeliverySupport $support)
    {
        try {
            DB::beginTransaction();

            // Delete related records
            $support->phases()->delete();
            $support->activities()->delete();
            $support->documents()->delete();
            $support->updates()->delete();
            $support->viewConfiguration()->delete();

            // Delete support
            $support->delete();

            DB::commit();

            return redirect()
                ->route('delivery.support.index')
                ->with('success', 'Support delivery deleted successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error deleting support delivery', [
                'support_id' => $support->id,
                'error' => $e->getMessage()
            ]);

            return back()->with('error', 'Failed to delete support delivery');
        }
    }

    /**
     * Get support data for planning page (JSON)
     */
    public function getData(DeliverySupport $support)
    {
        $support->load([
            'phases' => function ($q) {
                $q->where('is_active', true)->orderBy('order_sequence');
            },
            'activities.phase',
            'activities.stages',
            'activities.employees.basicData',
        ]);

        return response()->json([
            'success' => true,
            'data' => $support
        ]);
    }

    /**
     * Create default phases for new support
     * Creates "Support" phase with "Incident" group automatically
     */
    protected function createDefaultPhases(DeliverySupport $support)
    {
        try {
            // Create single "Support" phase with 100% weight
            $phase = DeliverySupportPhase::create([
                'delivery_support_id' => $support->id,
                'name' => 'Support',
                'color' => '#3B82F6',
                'weight' => 100,
                'order_sequence' => 1,
                'is_resolution_phase' => true,
                'is_system_default' => true,
                'is_visible' => true,
                'is_active' => true,
                'orientation' => 'vertical',
            ]);

            Log::info('Created Support phase', [
                'support_id' => $support->id,
                'phase_id' => $phase->id,
                'phase_name' => $phase->name
            ]);

            // Create "Incident" group under the phase with 100% weight
            $incidentGroup = DeliverySupportPlanning::create([
                'delivery_support_id' => $support->id,
                'phase_id' => $phase->id,
                'parent_id' => null,
                'name' => 'Incident',
                'group_name' => 'Incident',
                'is_group' => true,
                'level' => 0,
                'order_sequence' => 1,
                'weight' => 100,
                'status' => 'not_started',
                'progress_percentage' => 0,
            ]);

            Log::info('Created Incident group', [
                'support_id' => $support->id,
                'phase_id' => $phase->id,
                'group_id' => $incidentGroup->id,
                'group_name' => $incidentGroup->name
            ]);

            return $phase;

        } catch (\Exception $e) {
            Log::error('Error creating default phases', [
                'support_id' => $support->id,
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);
            throw $e;
        }
    }

    /**
     * Create activity from ticket
     * Activities are created directly under the group (without stages)
     */
    protected function createActivityFromTicket(DeliverySupport $support, Ticket $ticket)
    {
        // Find the default "Support" phase
        $phase = $support->phases()
            ->where('name', 'Support')
            ->where('is_system_default', true)
            ->first();

        if (!$phase) {
            // Fallback: get first active phase
            $phase = $support->phases()->where('is_active', true)->first();
        }

        if (!$phase) {
            Log::warning('No phase found for activity creation', [
                'support_id' => $support->id,
                'ticket_id' => $ticket->ticket_id
            ]);
            return null;
        }

        // Find the "Incident" group
        $group = DeliverySupportPlanning::where('delivery_support_id', $support->id)
            ->where('phase_id', $phase->id)
            ->where('is_group', true)
            ->where('name', 'Incident')
            ->first();

        // Get next order sequence
        $nextOrder = DeliverySupportActivity::where('delivery_support_id', $support->id)
            ->where('delivery_support_phase_id', $phase->id)
            ->max('order_sequence') + 1;

        // Create activity from ticket
        $activity = DeliverySupportActivity::create([
            'delivery_support_id' => $support->id,
            'delivery_support_phase_id' => $phase->id,
            'ticket_id' => $ticket->ticket_id, // Link activity to source ticket
            'stage_id' => null, // No stage - activity directly under group
            'name' => $ticket->description ?? "Ticket #{$ticket->ticket_id}",
            'description' => $ticket->description,
            'order_sequence' => $nextOrder,
            'module' => null,
            'new_issue' => true,
            'object' => null,
            'incident_type' => $ticket->type ?? 'incident',
            'complexity' => $this->mapPriorityToComplexity($ticket->ticket_priority),
            'deliverable' => null,
            'start_date' => $ticket->start_date ?? now(),
            'end_date' => $ticket->end_date,
            'status' => $this->mapTicketStatus($ticket->status),
            'progress_percentage' => 0,
            'weight' => $ticket->man_days ?? 1, // Use man_days as weight or default 1
            'notes' => "Auto-created from Ticket #{$ticket->ticket_id}",
        ]);

        // Also create a planning entry for this activity under the group
        if ($group) {
            DeliverySupportPlanning::create([
                'delivery_support_id' => $support->id,
                'phase_id' => $phase->id,
                'parent_id' => $group->id,
                'activity_id' => $activity->id,
                'name' => $activity->name,
                'is_group' => false,
                'level' => 1,
                'order_sequence' => $nextOrder,
                'start_date' => $activity->start_date,
                'end_date' => $activity->end_date,
                'weight' => $activity->weight,
                'status' => $activity->status,
                'progress_percentage' => 0,
            ]);
        }

        // Assign ticket PIC to activity if exists
        if ($ticket->ticket_lead_id) {
            $activity->employees()->attach($ticket->ticket_lead_id, [
                'role' => 'lead',
                'allocation_percentage' => 100,
                'is_active' => true,
                'assigned_date' => now(),
            ]);
        }

        Log::info('Activity created from ticket', [
            'support_id' => $support->id,
            'activity_id' => $activity->id,
            'ticket_id' => $ticket->ticket_id
        ]);

        return $activity;
    }

    /**
     * Map ticket priority to complexity
     */
    protected function mapPriorityToComplexity(?string $priority): string
    {
        return match (strtolower($priority ?? '')) {
            'high' => 'complex',
            'medium' => 'medium',
            'low' => 'simple',
            default => 'medium'
        };
    }

    /**
     * Map ticket status to activity status
     */
    protected function mapTicketStatus(?string $status): string
    {
        return match (strtolower($status ?? '')) {
            'open' => 'not_started',
            'in_progress' => 'in_progress',
            'hold' => 'on_hold',
            'closed' => 'completed',
            'cancel' => 'completed',
            default => 'not_started'
        };
    }

    /**
     * Assign ticket to support - creates activity automatically
     */
    public function assignTicket(Request $request, DeliverySupport $support)
    {
        $validated = $request->validate([
            'ticket_id' => 'required|exists:ticket,ticket_id',
        ]);

        $ticket = Ticket::find($validated['ticket_id']);

        if (!$ticket) {
            return response()->json([
                'success' => false,
                'message' => 'Ticket not found'
            ], 404);
        }

        DB::beginTransaction();
        try {
            // Create activity from ticket
            $activity = $this->createActivityFromTicket($support, $ticket);

            if (!$activity) {
                throw new \Exception('Failed to create activity from ticket');
            }

            // Update support progress
            $support->updateCalculatedProgress();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Ticket assigned successfully',
                'data' => [
                    'activity_id' => $activity->id,
                    'activity_name' => $activity->name
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error assigning ticket to support', [
                'support_id' => $support->id,
                'ticket_id' => $validated['ticket_id'],
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to assign ticket'
            ], 500);
        }
    }

    /**
     * Search delivery supports for dropdown/autocomplete
     */
    public function search(Request $request)
    {
        try {
            $query = DeliverySupport::with(['client.basicData'])
                ->where('calculated_progress', '<', 100);

            // Filter by client if provided
            if ($request->filled('client_id')) {
                $query->where('client_id', $request->client_id);
            }

            // Search by name
            if ($request->filled('q')) {
                $search = $request->q;
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($cq) use ($search) {
                            $cq->whereHas('basicData', function ($bq) use ($search) {
                                $bq->where('name_1', 'like', "%{$search}%");
                            });
                        });
                });
            }

            $supports = $query->orderBy('created_at', 'desc')
                ->limit(50)
                ->get()
                ->map(function ($support) {
                    return [
                        'id' => $support->id,
                        'name' => $support->name,
                        'type' => $support->type,
                        'client_id' => $support->client_id,
                        'client_name' => $support->client?->basicData?->name_1 ?? 'Unknown',
                        'progress' => $support->calculated_progress,
                        'created_at' => $support->created_at?->format('Y-m-d'),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $supports
            ]);

        } catch (\Exception $e) {
            Log::error('Error searching delivery supports', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to search delivery supports'
            ], 500);
        }
    }

    /**
     * Get statistics for delivery supports
     */
    public function getStatistics(Request $request)
    {
        try {
            $query = DeliverySupport::query();

            if ($request->filled('client_id')) {
                $query->where('client_id', $request->client_id);
            }

            $total = $query->count();
            $completed = (clone $query)->where('calculated_progress', '>=', 100)->count();
            $inProgress = (clone $query)->where('calculated_progress', '>', 0)
                ->where('calculated_progress', '<', 100)->count();
            $notStarted = (clone $query)->where('calculated_progress', 0)->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'completed' => $completed,
                    'in_progress' => $inProgress,
                    'not_started' => $notStarted,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get statistics'
            ], 500);
        }
    }

    /**
     * Generate (or re-generate) an OneDrive folder + anonymous edit link for a support delivery.
     * Idempotent: if a folder already exists, only the share link is recreated.
     */
    public function generateFolder(Request $request, DeliverySupport $support)
    {
        $request->validate([
            'folder_name' => ['nullable', 'string', 'max:255', 'not_regex:~[\\\\/:*?"<>|]~'],
        ], [
            'folder_name.not_regex' => 'Folder name cannot contain: \\ / : * ? " < > |',
        ]);

        try {
            $oneDrive   = new OneDriveService();
            $folderName = trim($request->input('folder_name') ?: ($support->name ?? 'Support-' . $support->id));

            if ($support->onedrive_folder_id) {
                // Folder already exists - just recreate the share link (idempotent + upgrades to edit)
                $link = $oneDrive->createShareLink($support->onedrive_folder_id);
                $support->applyOneDriveShareLink($link);
            } else {
                // First time - create folder then share link
                $folderId = $oneDrive->createFolder($folderName);
                $support->update(['onedrive_folder_id' => $folderId]);

                $link = $oneDrive->createShareLink($folderId);
                $support->applyOneDriveShareLink($link);
            }

            return response()->json([
                'success'          => true,
                'message'          => 'OneDrive folder ready.',
                'folder_url'       => $link['url'],
                'link_scope'       => $link['scope'],
                'link_scope_label' => $support->refresh()->onedrive_link_scope_label,
                'link_expires_at'  => $link['expires_at']?->toIso8601String(),
                'link_warning'     => $support->onedrive_link_warning,
            ]);

        } catch (\Exception $e) {
            Log::error('OneDrive generateFolder failed (support)', [
                'support_id' => $support->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate OneDrive folder: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function deleteFolder(Request $request, DeliverySupport $support)
    {
        if (!$support->onedrive_folder_id) {
            return response()->json(['success' => false, 'message' => 'No folder to delete.'], 400);
        }

        try {
            (new OneDriveService())->deleteFolder($support->onedrive_folder_id);
            $support->update([
                'onedrive_folder_id'       => null,
                'onedrive_folder_url'      => null,
                'onedrive_link_scope'      => null,
                'onedrive_link_expires_at' => null,
                'onedrive_link_checked_at' => null,
            ]);
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            Log::error('OneDrive deleteFolder failed (support)', [
                'support_id' => $support->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Generate a Customer Deliverable sub-folder inside the per-support folder:
     *   Delivery Support/Customer Deliverable/{padded_id} {CUSTOMER}/{padded_id} {SUPPORT}/{subfolder_name}
     *
     * Logic:
     *  1. Build customer folder name from client_id + basicData.name_1
     *  2. Find or create the customer folder inside the root "Customer Deliverable" path
     *  3. Find or create the per-support folder inside the customer folder (cached to delivery_support)
     *  4. Create the sub-folder (user-supplied name) inside the support folder
     *  5. Generate anonymous share link for the sub-folder
     */
    public function generateCustomerDeliverableFolder(Request $request, DeliverySupport $support)
    {
        $request->validate([
            'subfolder_name' => ['required', 'string', 'max:255', 'not_regex:~[\\\\/:*?"<>|]~'],
        ], [
            'subfolder_name.required'  => 'Sub-folder name is required.',
            'subfolder_name.not_regex' => 'Sub-folder name cannot contain: \\ / : * ? " < > |',
        ]);

        $customerFolderName = $support->customerDeliverableFolderName();
        if ($customerFolderName === null) {
            return response()->json([
                'success' => false,
                'message' => 'Client data not found. Please assign a client to this support first.',
            ], 422);
        }

        $supportFolderName = $support->supportDeliverableFolderName();
        $rootPath          = config('services.microsoft_graph.customer_deliverable_path', 'DELIVERY SUPPORT/CUSTOMER DELIVERABLE');
        $subfolderName     = trim($request->input('subfolder_name'));

        try {
            $oneDrive = new OneDriveService();

            // Step 1+2: find or create the customer folder
            $customerFolderId = $oneDrive->findOrCreateFolderInPath($rootPath, $customerFolderName);

            // Step 3: find or create the per-support folder; cache it on the support
            $supportFolderId = $oneDrive->findOrCreateSubFolderById($customerFolderId, $supportFolderName);
            $support->update([
                'onedrive_deliverable_folder_id'  => $supportFolderId,
                'onedrive_deliverable_folder_url' => $oneDrive->createAnonymousLink($supportFolderId),
            ]);

            // Step 4: create the user sub-folder inside the support folder
            $subFolderId = $oneDrive->createSubFolder($supportFolderId, $subfolderName);

            // Step 5: anonymous share link for the new sub-folder
            $shareUrl = $oneDrive->createAnonymousLink($subFolderId);

            return response()->json([
                'success'         => true,
                'message'         => 'Customer deliverable folder created successfully.',
                'folder_url'      => $shareUrl,
                'customer_folder' => $customerFolderName,
                'support_folder'  => $supportFolderName,
                'subfolder'       => $subfolderName,
            ]);

        } catch (\Exception $e) {
            Log::error('OneDrive generateCustomerDeliverableFolder failed', [
                'support_id'      => $support->id,
                'customer_folder' => $customerFolderName ?? null,
                'support_folder'  => $supportFolderName ?? null,
                'subfolder'       => $subfolderName,
                'error'           => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate folder: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Return list of sub-folders inside this support's deliverable folder from OneDrive.
     * Path: {root}/{customer}/{support}
     */
    public function getDeliverableSubfolders(DeliverySupport $support)
    {
        $customerFolderName = $support->customerDeliverableFolderName();
        if ($customerFolderName === null) {
            return response()->json(['subfolders' => []]);
        }

        $supportFolderName  = $support->supportDeliverableFolderName();
        $rootPath           = config('services.microsoft_graph.customer_deliverable_path', 'DELIVERY SUPPORT/CUSTOMER DELIVERABLE');
        $supportFolderPath  = $rootPath . '/' . $customerFolderName . '/' . $supportFolderName;

        try {
            $oneDrive   = new OneDriveService();
            $subfolders = $oneDrive->listFolderChildrenByPath($supportFolderPath);
            return response()->json([
                'subfolders'      => $subfolders,
                'customer_folder' => $customerFolderName . ' / ' . $supportFolderName,
            ]);
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            // Berikan pesan error yang lebih jelas jika akun OneDrive service tidak ditemukan
            if (str_contains($message, 'User not found') || str_contains($message, 'ResourceNotFound')) {
                $message = 'OneDrive service account tidak ditemukan. Hubungi administrator untuk memeriksa konfigurasi MS_SENDER_EMAIL di Azure AD.';
            }
            Log::warning('getDeliverableSubfolders: OneDrive error', [
                'support_id' => $support->id,
                'path'       => $supportFolderPath,
                'error'      => $e->getMessage(),
            ]);
            return response()->json(['subfolders' => [], 'error' => $message]);
        }
    }

    /**
     * Generate (or re-use existing) anonymous share link for a given OneDrive folder ID.
     * Link type 'edit' = anyone with link can view, upload, and edit.
     */
    public function getDeliverableShareLink(Request $request, DeliverySupport $support)
    {
        $request->validate(['folder_id' => ['required', 'string', 'max:500']]);

        try {
            $oneDrive = new OneDriveService();

            // Link ini bisa diedit siapa saja yang memegangnya, jadi hanya folder
            // yang memang ditampilkan untuk support ini (lihat
            // getDeliverableSubfolders) yang boleh dibagikan.
            $customerFolderName = $support->customerDeliverableFolderName();
            $ownFolderIds       = $customerFolderName === null ? [] : array_column(
                $oneDrive->listFolderChildrenByPath(
                    config('services.microsoft_graph.customer_deliverable_path', 'DELIVERY SUPPORT/CUSTOMER DELIVERABLE')
                        . '/' . $customerFolderName . '/' . $support->supportDeliverableFolderName()
                ),
                'id'
            );

            if (!in_array($request->input('folder_id'), $ownFolderIds, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This folder does not belong to this delivery support.',
                ], 403);
            }

            $link = $oneDrive->createShareLink($request->input('folder_id'), 'edit');

            return response()->json([
                'success'      => true,
                'url'          => $link['url'],
                'link_scope'   => $link['scope'],
                'link_warning' => $link['scope'] === 'anonymous'
                    ? null
                    : 'This link only works for people inside Eclectic Consulting (scope: ' . $link['scope'] . '). Customers cannot open it.',
            ]);
        } catch (\Throwable $e) {
            Log::error('getDeliverableShareLink failed', [
                'support_id' => $support->id,
                'folder_id'  => $request->input('folder_id'),
                'error'      => $e->getMessage(),
            ]);
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Clear the stored Customer Deliverable folder reference (does NOT delete from OneDrive).
     */
    public function deleteCustomerDeliverableFolder(Request $request, DeliverySupport $support)
    {
        $support->update([
            'onedrive_deliverable_folder_id'  => null,
            'onedrive_deliverable_folder_url' => null,
        ]);
        return response()->json(['success' => true]);
    }

    // =========================================================================
    // CUSTOMER PIC
    // =========================================================================

    /**
     * GET /delivery/support/{support}/customer-contacts
     * Kembalikan customer contact milik client dari DS ini untuk pilihan dropdown PIC,
     * kecuali contact yang sudah berstatus admin (can_view_all_tickets) - admin selalu
     * bisa lihat semua ticket company, jadi tidak relevan dijadikan PIC yang scope-nya dibatasi.
     */
    public function getClientContacts(DeliverySupport $support)
    {
        if (!$support->client_id) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $adminContactIds = AuthUser::where('customer_id', $support->client_id)
            ->where('can_view_all_tickets', true)
            ->whereNotNull('contact_id')
            ->pluck('contact_id');

        $contacts = CustomerContact::where('customer_id', $support->client_id)
            ->whereNotNull('email_work')
            ->whereNotIn('contact_id', $adminContactIds)
            ->orderBy('full_name')
            ->get(['contact_id', 'full_name', 'position', 'department', 'email_work']);

        return response()->json(['success' => true, 'data' => $contacts]);
    }

    /**
     * GET /delivery/support/{support}/customer-pics
     * Kembalikan daftar contact yang saat ini menjadi PIC Customer untuk DS ini.
     */
    public function getCustomerPics(DeliverySupport $support)
    {
        $pics = DeliverySupportCustomerPic::where('delivery_support_id', $support->id)
            ->with(['contact:contact_id,full_name,position,department,email_work'])
            ->get()
            ->map(fn($p) => [
                'id'         => $p->id,
                'contact_id' => $p->contact_id,
                'full_name'  => $p->contact->full_name ?? '-',
                'position'   => $p->contact->position ?? null,
                'department' => $p->contact->department ?? null,
                'email_work' => $p->contact->email_work ?? null,
            ]);

        return response()->json(['success' => true, 'data' => $pics]);
    }

    /**
     * POST /delivery/support/{support}/customer-pics
     * Simpan/replace daftar PIC Customer (sync: hapus yang tidak ada, tambah yang baru).
     * Body: { contact_ids: [1, 2, 3] }
     */
    public function syncCustomerPics(Request $request, DeliverySupport $support)
    {
        // Izin utamanya ditegakkan oleh middleware `menu:` pada route; cek di sini
        // dipertahankan sebagai lapis kedua (endpoint ini dipanggil dari beberapa tempat).
        $userId   = session('user.id');
        $employee = $userId ? Employee::find($userId) : null;
        if (!$employee || !$employee->canAccessMenu('delivery-support.customer-pic.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $request->validate([
            'contact_ids'   => 'present|array',
            'contact_ids.*' => 'integer|exists:customer_contact,contact_id',
        ]);

        $contactIds = collect($request->contact_ids)->filter()->unique()->values();

        // Validasi semua contact milik client yang sama
        if ($contactIds->isNotEmpty()) {
            $valid = CustomerContact::whereIn('contact_id', $contactIds)
                ->where('customer_id', $support->client_id)
                ->pluck('contact_id');

            if ($valid->count() !== $contactIds->count()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Beberapa contact tidak termasuk dalam customer yang dipilih.',
                ], 422);
            }

            // Contact yang berstatus admin (can_view_all_tickets) tidak boleh jadi PIC -
            // scope PIC membatasi visibility ticket, sedangkan admin selalu lihat semua.
            $adminCount = AuthUser::whereIn('contact_id', $contactIds)
                ->where('can_view_all_tickets', true)
                ->count();

            if ($adminCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contact yang berstatus admin (can_view_all_tickets) tidak dapat dijadikan PIC Customer.',
                ], 422);
            }
        }

        DB::transaction(function () use ($support, $contactIds) {
            $existing = DeliverySupportCustomerPic::where('delivery_support_id', $support->id)
                ->pluck('contact_id');

            $toDelete = $existing->diff($contactIds);
            $toAdd    = $contactIds->diff($existing);

            if ($toDelete->isNotEmpty()) {
                DeliverySupportCustomerPic::where('delivery_support_id', $support->id)
                    ->whereIn('contact_id', $toDelete)
                    ->delete();
            }

            foreach ($toAdd as $contactId) {
                DeliverySupportCustomerPic::create([
                    'delivery_support_id' => $support->id,
                    'contact_id'          => $contactId,
                ]);
            }
        });

        return $this->getCustomerPics($support);
    }
}
