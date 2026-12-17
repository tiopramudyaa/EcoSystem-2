<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use App\Enums\RoleId;
use App\Exports\EmployeeExport;
use App\Http\Controllers\Concerns\RequiresStepUpAuth;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeBasicData;
use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use App\Support\SchemaCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;

class EmployeeController extends Controller
{
    use RequiresStepUpAuth;

    private const EMPLOYMENT_SCOPES = ['current', 'past', 'all'];

    /**
     * Get current user's ECI
     */
    private function getCurrentUserECI()
    {
        return session('user.eci') ?? 'System';
    }

    /**
     * Display employee list page
     */
    public function index(Request $request)
    {
        try {
            $user = session('user');
            
            Log::debug('=== EMPLOYEE INDEX PAGE ACCESSED ===', [
                'user_id' => $user['id'] ?? null,
                'user_type' => $user['type'] ?? null,
                'user_name' => $user['name'] ?? null,
                'user_eci' => $user['eci'] ?? null
            ]);

            $employment = $this->employmentScope($request);
            return view('master.employee.index', [
                'user' => $user,
                'employment' => $employment,
                'summary' => $this->listSummary($employment),
            ]);

        } catch (\Exception $e) {
            Log::error('=== ERROR LOADING EMPLOYEE INDEX PAGE ===', [
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return redirect()->route('dashboard')->withErrors([
                'message' => 'Failed to load employee page'
            ]);
        }
    }

    /**
     * Hitungan kartu ringkasan di atas daftar Master Employee (cakupan sama dengan daftar: karyawan INTERNAL, termasuk Internship).
     *
     * @return array{total:int,active:int,blocked:int,internship:int,locked:int}
     */
    private function listSummary(string $employment): array
    {
        $hasProfile = \App\Support\SchemaCache::hasTable('employee_hr_profile');
        $locked = $hasProfile
            ? "SUM(CASE WHEN EXISTS (SELECT 1 FROM employee_hr_profile hp WHERE hp.employee_id = e.employee_id AND hp.locked_at IS NOT NULL) THEN 1 ELSE 0 END)"
            : '0';

        $query = DB::table('employee as e')->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id');
        $this->applyInternalEmployees($query);
        EmployeeDirectoryEmployment::apply($query, $employment);

        $row = $query
            ->selectRaw("COUNT(*) AS total,
                SUM(CASE WHEN e.is_active = 1 AND COALESCE(eb.block, 0) = 0 AND COALESCE(eb.deletion_flag, 0) = 0 THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN eb.block = 1 AND COALESCE(eb.deletion_flag, 0) = 0 THEN 1 ELSE 0 END) AS blocked,
                SUM(CASE WHEN eb.employee_group = 'INTERNSHIP' THEN 1 ELSE 0 END) AS internship,
                {$locked} AS locked")
            ->first();

        return [
            'total'      => (int) ($row->total ?? 0),
            'active'     => (int) ($row->active ?? 0),
            'blocked'    => (int) ($row->blocked ?? 0),
            'internship' => (int) ($row->internship ?? 0),
            'locked'     => (int) ($row->locked ?? 0),
        ];
    }

    /**
     * Display single employee detail page
     */
    public function show($id)
    {
        return $this->renderDetail($id, 'employee');
    }

    /**
     * Halaman edit KONSULTAN di External → Consultants: tampilan sama dengan detail Master Employee, tetapi izin per tab memakai
     * `external.section.*` (diatur Admin terpisah dari HR). Hanya untuk karyawan berjenis External.
     */
    public function showExternal($id)
    {
        return $this->renderDetail($id, 'external');
    }

    /** @param string $scope 'employee' (Master Employee, target Internal) | 'external' (External → Consultants, target External) */
    private function renderDetail($id, string $scope)
    {
        try {
            $user = session('user');
            
            Log::debug('=== EMPLOYEE DETAIL PAGE ACCESSED ===', [
                'employee_id' => $id,
                'user_id' => $user['id'] ?? null,
                'user_type' => $user['type'] ?? null,
                'user_eci' => $user['eci'] ?? null
            ]);

            // Get employee data dengan struktur tabel baru
            $employee = DB::table('employee as e')
                ->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id')
                ->leftJoin('employee_address as ea', 'e.employee_id', '=', 'ea.employee_id')
                ->where('e.employee_id', $id)
                ->select(
                    'e.employee_id as id',
                    'e.eci',
                    'e.is_active',
                    // Basic Data
                    'eb.basic_data_id',
                    'eb.title',
                    'eb.first_name',
                    'eb.last_name',
                    'eb.nick_name',
                    'eb.gender',
                    'eb.religion',
                    'eb.marital_status',
                    'eb.birth_date',
                    'eb.birth_place',
                    'eb.since_date',
                    'eb.personnel_area',
                    'eb.personnel_subarea',
                    'eb.employee_group',
                    'eb.employee_subgroup',
                    'eb.position',
                    'eb.division',
                    'eb.department',
                    'eb.direct_supervision',
                    'eb.manager',
                    'eb.authorization_group',
                    'eb.home_base',
                    'eb.employee_type',
                    'eb.block',
                    'eb.deletion_flag',
                    'eb.created_by',
                    'eb.created_on',
                    'eb.last_changed_by',
                    'eb.last_changed_on',
                    // Address
                    'ea.address_id',
                    'ea.address_type',
                    'ea.country',
                    'ea.region',
                    'ea.city',
                    'ea.district',
                    'ea.rural_urban_village',
                    'ea.street',
                    'ea.house_number',
                    'ea.postal_code',
                    'ea.language',
                    'ea.cell_phone',
                    'ea.telephone',
                    'ea.telephone_extension',
                    'ea.fax',
                    'ea.email_personal',
                    'ea.email_work',
                    'ea.website',
                    'ea.is_primary',
                    'ea.valid_from',
                    'ea.valid_to'
                )
                // Utamakan alamat primary (tujuan import cell_phone) bila employee
                // punya >1 alamat; deterministik via address_id.
                ->orderByDesc('ea.is_primary')
                ->orderBy('ea.address_id')
                ->first();

            if (!$employee) {
                Log::warning('=== EMPLOYEE NOT FOUND ===', [
                    'employee_id' => $id
                ]);

                return redirect()->route('master')->withErrors([
                    'message' => 'Employee not found'
                ]);
            }

            // Pemisahan menurut JENIS: Internal hanya lewat Master Employee, External hanya lewat External → Consultants.
            // Pembuka yang berhak atas halaman lawannya diarahkan ke sana; selain itu ditolak (tidak bisa menjangkau lewat ID di URL).
            $guard = Employee::find($user['id'] ?? null);
            $isExternalTarget = (($employee->employee_type ?? null) ?: 'Internal') === 'External';
            if ($scope === 'employee' && $isExternalTarget) {
                abort_unless($guard?->canAccessMenu('general.external.consultants'), 403, 'This is an external consultant. Open it from External → Consultants.');

                return redirect()->route('general.external.consultants.edit', $id);
            }
            if ($scope === 'external' && !$isExternalTarget) {
                abort_unless($guard?->canAccessMenu('master.employee'), 403, 'This is an internal employee. Open it from Master Employee.');

                return redirect()->route('master.employee.detail', $id);
            }

            Log::debug('=== EMPLOYEE DATA LOADED SUCCESSFULLY ===', [
                'employee_id' => $id,
                'eci' => $employee->eci ?? null
            ]);

            // Section mana yang boleh dilihat / diubah oleh pembuka halaman.
            // Slug employee.section.* ini dulu hanya berupa baris menu tanpa
            // pemakai - akibatnya halaman detail selalu bisa diedit penuh
            // walaupun checkbox-nya dimatikan di Control Center.
            // Padanan untuk halaman /profile ada di ProfileController.
            $viewer   = Employee::find($user['id'] ?? null);
            $matrix   = $viewer?->allPermissionMatrix() ?? [];
            $hidden   = [];
            $readonly = [];
            $crud     = [];
            $prefix = $scope === 'external' ? 'external.section' : 'employee.section';
            foreach (array_keys(SettingsController::PROFILE_SECTIONS) as $key) {
                $canView   = (bool) $viewer?->canAccessMenu("{$prefix}.{$key}.view");
                $canUpdate = (bool) $viewer?->canAccessMenu("{$prefix}.{$key}.update");
                // Create / Delete of a tab are the flags of its `.view` row (Menu Access boxes); Edit is `.update`.
                $canCreate = $canView && (bool) ($matrix["{$prefix}.{$key}.view"]['create'] ?? false);
                $canDelete = $canView && (bool) ($matrix["{$prefix}.{$key}.view"]['delete'] ?? false);
                $hidden[$key]   = !$canView;
                $readonly[$key] = $canView && !$canUpdate && !$canCreate && !$canDelete;
                $crud[$key]     = ['create' => $canCreate, 'edit' => $canUpdate, 'delete' => $canDelete];
            }

            return view('master.employee.show', [
                'employee'               => $employee,
                'user'                   => $user,
                'detailScope'            => $scope,
                'showOrangeHrmProfile'   => $scope === 'employee' && OrangeHrmDirectory::enabled() && OrangeHrmDirectory::includes((int) $id)
                    && $guard?->hasPermission('employee.section.basic_data.view'),
                'profileSectionHidden'   => $hidden,
                'profileSectionReadonly' => $readonly,
                'profileSectionCrud'     => $crud,
                'profileLocked'          => app(\App\Services\HrProfile\ProfileLockService::class)->isLocked((int) $id),
            ]);

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;   // 403 dari penjaga jenis: biarkan sampai ke pengguna
        } catch (\Exception $e) {
            Log::error('=== ERROR LOADING EMPLOYEE DETAIL PAGE ===', [
                'employee_id' => $id,
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return redirect()->route('master.employee.index')->withErrors([
                'message' => 'Failed to load employee details'
            ]);
        }
    }

    /**
     * Get all employees (API)
     */
    public function getData(Request $request)
    {
        if (!OrangeHrmDirectory::enabled()) {
            return $this->employeeList($request);
        }

        $scope = $this->employmentScope($request);
        abort_unless($scope === 'current' || (session('user.type') === 'employee'
            && Employee::find(session('user.id'))?->canAccessMenu('master.employee')), 403);

        return $this->employeeList($request, $scope);
    }

    public function getDirectory(Request $request)
    {
        return $this->employeeList($request, $this->employmentScope($request), includePhotos: true);
    }

    private function employeeList(Request $request, ?string $employment = null, bool $includePhotos = false)
    {
        try {
            Log::debug('=== API: FETCHING EMPLOYEES ===', [
                'filters' => $request->all(),
                'user_ip' => $request->ip()
            ]);

            $query = DB::table('employee as e')
                ->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id')
                ->select(
                    'e.employee_id as id',
                    'e.eci',
                    'e.is_active',
                    'eb.title',
                    'eb.first_name',
                    'eb.last_name',
                    'eb.nick_name',
                    'eb.gender',
                    'eb.birth_date',
                    'eb.position',
                    'eb.personnel_area',
                    'eb.personnel_subarea',
                    'eb.employee_group',
                    'eb.employee_subgroup',
                    'eb.division',
                    'eb.department',
                    'eb.authorization_group',
                    'eb.current_assignment',
                    'eb.direct_supervision',
                    'eb.manager',
                    'eb.home_base',
                    'eb.since_date',
                    'eb.employee_type',
                    'eb.block',
                    'eb.deletion_flag'
                );

            // Profil terkunci oleh HR (Onboarding › Verify & Lock). Subquery, bukan join, supaya tidak menggandakan
            // baris; tabel belum ada (rilis sebelum migrasi) → kolom diabaikan.
            if (\App\Support\SchemaCache::hasTable('employee_hr_profile')) {
                $query->selectSub(
                    DB::table('employee_hr_profile as hp')->select('hp.locked_at')->whereColumn('hp.employee_id', 'e.employee_id')->limit(1),
                    'profile_locked_at'
                );
            }

            $this->applyEmployeeListFilters($query, $request, $employment !== null);
            if ($employment !== null) {
                $includeReason = OrangeHrmDirectory::enabled()
                    && Employee::find(session('user.id'))?->hasPermission('general.offboarding.list');
                EmployeeDirectoryEmployment::apply($query, $employment, selectExitDate: true, includeReason: $includeReason);
                if ($includeReason) {
                    $query->addSelect('departure.reason_code as exit_reason');
                }
            }

            // Server-side pagination (mengikuti pola Master Customer)
            $perPage = max(1, min((int) $request->get('per_page', 200), 500));
            // Urutkan berdasarkan nama (A-Z); pakai full name gabungan agar konsisten
            // dengan kolom "Full Name" di tabel, fallback ke ECI bila nama kosong.
            $page = max(1, (int) $request->get('page', 1));
            $paginator = $query
                ->orderByRaw("TRIM(CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,''))) = '' asc")
                ->orderByRaw("TRIM(CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,''))) asc")
                ->orderBy('e.eci', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
            $employees = collect($paginator->items());

            // Fetch roles for all employees via pivot table (isolated so missing table won't break employee list)
            $roleAssignments = collect();
            try {
                $employeeIds = $employees->pluck('id')->all();
                if (!empty($employeeIds)) {
                    $roleAssignments = DB::table('employee_role_assignment as era')
                        ->join('employee_role as er', 'era.role_id', '=', 'er.id')
                        ->whereIn('era.employee_id', $employeeIds)
                        ->select('era.employee_id', 'er.id as role_id', 'er.name as role_name')
                        ->get()
                        ->groupBy('employee_id');
                }
            } catch (\Exception $roleEx) {
                Log::warning('getData: gagal fetch role assignments, lanjut tanpa roles', [
                    'error' => $roleEx->getMessage(),
                ]);
            }

            // Fetch qualified modules for all employees via employee_qualification -> modules
            // (isolated so missing table won't break employee list). Sama pattern dengan roles
            // di atas, dan sama query-nya dengan MandaysController::getModules() - semua module
            // dari kualifikasi employee, tanpa filter qualification_type.
            $moduleAssignments = collect();
            try {
                if (!empty($employeeIds)) {
                    $moduleAssignments = DB::table('employee_qualification as eq')
                        ->join('modules as m', 'eq.module_id', '=', 'm.id')
                        ->whereIn('eq.employee_id', $employeeIds)
                        ->select('eq.employee_id', 'm.id as module_id', 'm.name as module_name')
                        ->distinct()
                        ->get()
                        ->groupBy('employee_id');
                }
            } catch (\Exception $moduleEx) {
                Log::warning('getData: gagal fetch module qualifications, lanjut tanpa modules', [
                    'error' => $moduleEx->getMessage(),
                ]);
            }

            $photoIds = $includePhotos ? $this->directoryPhotoIds($employees) : [];

            // Transform status & attach roles + modules
            $employees = $employees->map(function ($emp) use ($roleAssignments, $moduleAssignments, $employment, $photoIds) {
                if (isset($photoIds[$emp->id])) {
                    $emp->photo_url = route('employee.hr-profile.photo', ['employeeId' => $emp->id], false);
                }

                $emp->status = $this->employeeAccountStatus($emp, $employment !== null);

                $emp->roles = isset($roleAssignments[$emp->id])
                    ? $roleAssignments[$emp->id]->map(fn($r) => ['id' => $r->role_id, 'name' => $r->role_name])->values()
                    : collect();

                $emp->modules = isset($moduleAssignments[$emp->id])
                    ? $moduleAssignments[$emp->id]->pluck('module_name')->unique()->sort()->values()
                    : collect();

                return $emp;
            });

            Log::debug('=== API: EMPLOYEES FETCHED SUCCESSFULLY ===', [
                'count' => $employees->count(),
                'total' => $paginator->total(),
                'filters_applied' => $request->all()
            ]);

            return response()->json([
                'success' => true,
                'data' => $employees,
                'count' => $employees->count(),
                'pagination' => [
                    'total' => $paginator->total(),
                    'per_page' => $paginator->perPage(),
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('=== API: ERROR FETCHING EMPLOYEES ===', [
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine(),
                'filters' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch employees'
            ], 500);
        }
    }

    private function directoryPhotoIds(Collection $employees): array
    {
        if ($employees->isEmpty() || session('user.type') !== 'employee'
            || !SchemaCache::hasTable('employee_hr_profile')) {
            return [];
        }

        $viewer = Employee::find(session('user.id'));
        $canViewOwn = $viewer?->canAccessMenu('my-profile.section.hr_profile.view');
        $canViewOthers = $viewer?->canAccessMenu('employee.section.hr_profile.view');
        $viewerId = (int) session('user.id');
        $ids = $employees->filter(fn ($employee) => (int) $employee->id === $viewerId ? $canViewOwn : $canViewOthers)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('employee_hr_profile')->whereIn('employee_id', $ids)
            ->whereNotNull('photo_path')->where('photo_path', '!=', '')
            ->pluck('employee_id')->flip()->all();
    }

    /**
     * Export Master Employee list ke Excel - pakai filter yang sama persis dengan
     * getData() (lewat applyEmployeeListFilters) supaya hasil export selalu match
     * dengan apa yang sedang ditampilkan/difilter di layar, tanpa pagination.
     */
    public function exportToExcel(Request $request)
    {
        Log::debug('=== API: EXPORTING EMPLOYEES ===', [
            'filters' => $request->all(),
            'user_ip' => $request->ip()
        ]);

        $employment = $request->has('employment') || OrangeHrmDirectory::enabled() ? $this->employmentScope($request) : null;
        $includeExitDate = in_array($employment, ['past', 'all'], true);
        $query = DB::table('employee as e')
            ->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id')
            ->select(
                'e.employee_id as id',
                'e.eci',
                'eb.title',
                'e.is_active',
                'eb.first_name',
                'eb.last_name',
                'eb.nick_name',
                'eb.gender',
                'eb.religion',
                'eb.marital_status',
                'eb.birth_date',
                'eb.birth_place',
                'eb.personnel_area',
                'eb.personnel_subarea',
                'eb.employee_group',
                'eb.employee_subgroup',
                'eb.position',
                'eb.division',
                'eb.department',
                'eb.authorization_group',
                'eb.current_assignment',
                'eb.direct_supervision',
                'eb.manager',
                'eb.home_base',
                'eb.since_date',
                'eb.employee_type',
                'eb.block',
                'eb.deletion_flag'
            );

        $this->applyEmployeeListFilters($query, $request, $employment !== null);
        if ($employment !== null) {
            EmployeeDirectoryEmployment::apply($query, $employment, selectExitDate: $includeExitDate);
        }

        $employees = $query
            ->orderByRaw("TRIM(CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,''))) = '' asc")
            ->orderByRaw("TRIM(CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,''))) asc")
            ->orderBy('e.eci', 'asc')
            ->get();

        // Module qualifications per employee (sama pattern dengan getData())
        $moduleAssignments = collect();
        $employeeIds = $employees->pluck('id')->all();
        if (!empty($employeeIds)) {
            $moduleAssignments = DB::table('employee_qualification as eq')
                ->join('modules as m', 'eq.module_id', '=', 'm.id')
                ->whereIn('eq.employee_id', $employeeIds)
                ->select('eq.employee_id', 'm.name as module_name')
                ->distinct()
                ->get()
                ->groupBy('employee_id');
        }

        $rows = $employees->map(function ($emp) use ($moduleAssignments, $employment, $includeExitDate) {
            $status = match ($this->employeeAccountStatus($emp, $employment !== null)) {
                'deleted' => 'Flagged for Deletion',
                'blocked' => $employment === null ? 'Inactive' : 'Blocked',
                'inactive' => 'Inactive',
                default => 'Active',
            };
            $modules = isset($moduleAssignments[$emp->id])
                ? $moduleAssignments[$emp->id]->pluck('module_name')->unique()->sort()->values()->implode(', ')
                : '';

            $row = [
                'eci'                  => $emp->eci,
                'full_name'            => trim(($emp->first_name ?? '') . ' ' . ($emp->last_name ?? '')) ?: '-',
                'nick_name'            => $emp->nick_name ?? '-',
                'title'                => $emp->title ?? '-',
                'gender'               => $emp->gender ?? '-',
                'religion'             => $emp->religion ?? '-',
                'marital_status'       => $emp->marital_status ?? '-',
                'birth_date'           => $emp->birth_date ?? '-',
                'birth_place'          => $emp->birth_place ?? '-',
                'personnel_area'       => $emp->personnel_area ?? '-',
                'personnel_subarea'    => $emp->personnel_subarea ?? '-',
                'employee_group'       => $emp->employee_group ?? '-',
                'employee_subgroup'    => $emp->employee_subgroup ?? '-',
                'position'             => $emp->position ?? '-',
                'division'             => $emp->division ?? '-',
                'department'           => $emp->department ?? '-',
                'authorization_group'  => $emp->authorization_group ?? '-',
                'current_assignment'   => $emp->current_assignment ?? '-',
                'direct_supervision'   => $emp->direct_supervision ?? '-',
                'manager'              => $emp->manager ?? '-',
                'home_base'            => $emp->home_base ?? '-',
                'module'               => $modules ?: '-',
                'since_date'           => $emp->since_date ?? '-',
                'status'               => $status,
            ];
            if ($includeExitDate) {
                $row['employment_status'] = $emp->exit_effective_date === null ? 'Current' : 'Former';
                $row['exit_effective_date'] = $emp->exit_effective_date ?? '-';
            }

            return $row;
        });

        $filename = 'EMPLOYEE MANAGEMENT ' . now()->timezone('Asia/Jakarta')->format('dmY') . '.xlsx';

        return \App\Support\ExportColumns::download($request, 'employee', new EmployeeExport($rows, $includeExitDate), $filename);
    }

    private function employmentScope(Request $request): string
    {
        $scope = $request->query('employment');

        return in_array($scope, self::EMPLOYMENT_SCOPES, true) ? $scope : 'current';
    }

    private function applyInternalEmployees(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('eb.employee_type')
            ->orWhere('eb.employee_type', '!=', 'External'));
    }

    private function employeeAccountStatus(object $employee, bool $directory): string
    {
        return match (true) {
            (bool) $employee->deletion_flag => 'deleted',
            (bool) $employee->block => 'blocked',
            $directory && !$employee->is_active => 'inactive',
            default => 'active',
        };
    }

    /**
     * Terapkan pencarian nama ke query employee.
     *
     * Setiap kata pada $search harus cocok (AND antar-kata) di salah satu kolom
     * nama (OR antar-kolom). Mencakup nick_name + full name gabungan sehingga
     * pencarian seperti "wida" cocok dengan "Widagdo" di kolom mana pun, dan
     * "Dado Widagdo" cocok walau tersimpan di first_name & nick_name terpisah.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @param  string  $search
     * @param  bool  $includeOrg  Sertakan kolom organisasi (position/division/dll) untuk global search
     */
    /**
     * Terapkan semua filter list Master Employee (status, employee, department,
     * home_base, modules) ke query builder. Dipakai bersama oleh getData() (list)
     * dan exportToExcel() supaya hasil export SELALU konsisten dengan filter yang
     * sedang aktif di layar - satu-satunya tempat logic filter didefinisikan.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    private function applyEmployeeListFilters($query, Request $request, bool $directory = false): void
    {
        // Pakai filled() (bukan has() + !== ''): middleware ConvertEmptyStringsToNull
        // mengubah input kosong jadi null, sehingga "null !== ''" lolos dan filter
        // telanjur jalan dengan nilai kosong. filled() false untuk null & ''.
        if ($directory) {
            $status = $request->input('status');
            if (in_array($status, ['active', 'inactive', 'blocked'], true)) {
                $query->whereRaw('COALESCE(eb.deletion_flag, 0) = 0');
            }
            match ($status) {
                'active', 'inactive' => $query->whereRaw('COALESCE(eb.block, 0) = 0')
                    ->whereRaw('COALESCE(e.is_active, 0) = ?', [$status === 'active' ? 1 : 0]),
                'blocked' => $query->where('eb.block', true),
                'deleted' => $query->where('eb.deletion_flag', true),
                default => null,
            };
        } elseif ($request->filled('status')) {
            switch ($request->status) {
                case 'active':
                    $query->where('eb.block', false)
                          ->where('eb.deletion_flag', false);
                    break;
                case 'blocked':
                    $query->where('eb.block', true);
                    break;
                case 'deleted':
                    $query->where('eb.deletion_flag', true);
                    break;
            }
            Log::debug('Filter applied: status', ['status' => $request->status]);
        }

        // Filter by ECI - separate column filter from Name below (each has its
        // own header search box on the list page).
        if ($request->filled('eci')) {
            $query->where('e.eci', 'like', "%{$request->eci}%");
            Log::info('Filter applied: eci', ['eci' => $request->eci]);
        }

        // Filter by name only (first/last/nick/search terms) - independent from
        // the ECI filter above.
        // Pisahkan jadi per-kata supaya pencarian "Dado Widagdo" cocok walau
        // first_name & nick_name terpisah, dan setiap kata dicari di SEMUA
        // kolom nama (termasuk nick_name + full name gabungan).
        if ($request->filled('name')) {
            $this->applyNameSearch($query, $request->name, false, false);
            Log::info('Filter applied: name', ['search' => $request->name]);
        }

        // Filter by ECI OR name - the ECI column header on the list page has a
        // single combined "Search by ECI or name" box that sends `employee`.
        // (The `eci` / `name` params above are the split-column variant kept for
        // other callers; the list/export UI only ever sends `employee`.)
        if ($request->filled('employee')) {
            $this->applyNameSearch($query, $request->employee, false, true);
            Log::info('Filter applied: employee', ['search' => $request->employee]);
        }

        // Filter by full name - kolom terpisah dari ECI di atas (dedicated Full
        // Name column filter), jadi HANYA cocokkan nama, bukan ECI/nick name,
        // supaya perilakunya jelas per-kolom bagi user.
        if ($request->filled('full_name')) {
            $this->applyFullNameSearch($query, $request->full_name);
            Log::info('Filter applied: full_name', ['search' => $request->full_name]);
        }

        // Filter by employee group (multi-select, comma-separated).
        if ($request->filled('employee_group')) {
            $groups = array_values(array_filter(array_map('trim', explode(',', $request->employee_group)), fn ($g) => $g !== ''));
            if (!empty($groups)) {
                $query->whereIn('eb.employee_group', $groups);
                Log::info('Filter applied: employee_group', ['employee_group' => $groups]);
            }
        }

        // Filter by department and position (multi-select). Older callers send comma-separated strings; the table
        // sends arrays so names can contain commas. Matching ignores case and surrounding spaces.
        foreach (['department', 'position'] as $field) {
            $values = $request->input($field);
            $items = is_string($values) ? explode(',', $values) : (is_array($values) ? $values : []);
            $names = array_filter(array_map(fn (string $value) => mb_strtolower(trim($value)),
                array_filter($items, 'is_string')), fn (string $value) => $value !== '');
            if ($names !== []) {
                $query->whereIn(DB::raw("LOWER(TRIM(eb.$field))"), $names);
                Log::info("Filter applied: {$field}", [$field => $names]);
            }
        }

        // Filter by division (multi-select, comma-separated) - sama semantik dengan home_base/position.
        if ($request->filled('division')) {
            $divisions = array_values(array_filter(array_map('trim', explode(',', $request->division)), fn ($d) => $d !== ''));
            if (!empty($divisions)) {
                $query->whereIn('eb.division', $divisions);
                Log::info('Filter applied: division', ['division' => $divisions]);
            }
        }

        // Filter by personnel area (multi-select, comma-separated).
        if ($request->filled('personnel_area')) {
            $areas = array_values(array_filter(array_map('trim', explode(',', $request->personnel_area)), fn ($a) => $a !== ''));
            if (!empty($areas)) {
                $query->whereIn('eb.personnel_area', $areas);
                Log::info('Filter applied: personnel_area', ['personnel_area' => $areas]);
            }
        }

        // Filter by personnel subarea (multi-select, comma-separated).
        if ($request->filled('personnel_subarea')) {
            $subareas = array_values(array_filter(array_map('trim', explode(',', $request->personnel_subarea)), fn ($s) => $s !== ''));
            if (!empty($subareas)) {
                $query->whereIn('eb.personnel_subarea', $subareas);
                Log::info('Filter applied: personnel_subarea', ['personnel_subarea' => $subareas]);
            }
        }

        // Filter by employee type (multi-select, comma-separated) - fixed set: Internal / External.
        if ($request->filled('employee_type')) {
            $types = array_values(array_filter(array_map('trim', explode(',', $request->employee_type)), fn ($t) => $t !== ''));
            if (!empty($types)) {
                $query->whereIn('eb.employee_type', $types);
                Log::info('Filter applied: employee_type', ['employee_type' => $types]);
            }
        }

        // Global search
        if ($request->filled('search')) {
            $this->applyNameSearch($query, $request->search, true);
            Log::debug('Global search applied', ['search' => $request->search]);
        }

        // Filter by profile lock state (Onboarding › Verify & Lock): 'locked' | 'unlocked'.
        if (in_array($request->input('lock'), ['locked', 'unlocked'], true) && \App\Support\SchemaCache::hasTable('employee_hr_profile')) {
            $locked = DB::table('employee_hr_profile as hpf')->selectRaw('1')
                ->whereColumn('hpf.employee_id', 'e.employee_id')->whereNotNull('hpf.locked_at');
            $request->input('lock') === 'locked' ? $query->whereExists($locked) : $query->whereNotExists($locked);
        }

        // Master Employee hanya memuat karyawan INTERNAL (termasuk Internship). Konsultan eksternal dikelola di
        // External → Consultants (keputusan pemilik 13 Okt 2026; datanya tetap satu tabel).
        $this->applyInternalEmployees($query);

        // Filter by employee group / division (multi-select, comma-separated).
        foreach (['employee_group' => 'eb.employee_group', 'division' => 'eb.division'] as $param => $column) {
            if ($request->filled($param)) {
                $values = array_values(array_filter(array_map('trim', explode(',', $request->input($param))), fn ($v) => $v !== ''));
                if ($values) {
                    $query->whereIn($column, $values);
                }
            }
        }

        // Filter by home base (multi-select, comma-separated).
        if ($request->filled('home_base')) {
            $homeBases = array_filter(explode(',', $request->home_base));
            if (!empty($homeBases)) {
                $query->whereIn('eb.home_base', $homeBases);
                Log::debug('Filter applied: home_base', ['home_base' => $homeBases]);
            }
        }

        // Filter by module qualification (multi-select, comma-separated).
        // Employee cocok kalau punya minimal satu qualification dengan module
        // yang dipilih (match ANY, bukan harus semua) - sama semantik dengan
        // filter multi-select lain yang sudah ada di ticket list.
        if ($request->filled('modules')) {
            $moduleNames = array_filter(explode(',', $request->modules));
            if (!empty($moduleNames)) {
                $query->whereIn('e.employee_id', function ($sub) use ($moduleNames) {
                    $sub->select('eq.employee_id')
                        ->from('employee_qualification as eq')
                        ->join('modules as m', 'eq.module_id', '=', 'm.id')
                        ->whereIn('m.name', $moduleNames);
                });
                Log::debug('Filter applied: modules', ['modules' => $moduleNames]);
            }
        }
    }

    private function applyNameSearch($query, string $search, bool $includeOrg = false, bool $includeEci = true): void
    {
        $terms = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);

        $query->where(function ($outer) use ($terms, $includeOrg, $includeEci) {
            foreach ($terms as $term) {
                $like = '%' . $term . '%';
                $outer->where(function ($q) use ($like, $includeOrg, $includeEci) {
                    $q->where('eb.first_name', 'like', $like)
                      ->orWhere('eb.last_name', 'like', $like)
                      ->orWhere('eb.nick_name', 'like', $like)
                      ->orWhere('eb.search_term_1', 'like', $like)
                      ->orWhere('eb.search_term_2', 'like', $like)
                      ->orWhereRaw("CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,'')) LIKE ?", [$like]);

                    if ($includeEci) {
                        $q->orWhere('e.eci', 'like', $like);
                    }

                    if ($includeOrg) {
                        $q->orWhere('eb.position', 'like', $like)
                          ->orWhere('eb.division', 'like', $like)
                          ->orWhere('eb.department', 'like', $like)
                          ->orWhere('eb.employee_subgroup', 'like', $like);
                    }
                });
            }
        });
    }

    /**
     * Filter dedicated untuk kolom Full Name di tabel - sama pola per-kata
     * (AND antar-kata, OR antar-kolom) dengan applyNameSearch(), tapi HANYA
     * mencocokkan kolom nama (bukan ECI/nick name/org fields) supaya
     * perilakunya jelas terpisah dari filter ECI di kolom sebelahnya.
     */
    private function applyFullNameSearch($query, string $search): void
    {
        $terms = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);

        $query->where(function ($outer) use ($terms) {
            foreach ($terms as $term) {
                $like = '%' . $term . '%';
                $outer->where(function ($q) use ($like) {
                    $q->where('eb.first_name', 'like', $like)
                      ->orWhere('eb.last_name', 'like', $like)
                      ->orWhereRaw("CONCAT(COALESCE(eb.first_name,''), ' ', COALESCE(eb.last_name,'')) LIKE ?", [$like]);
                });
            }
        });
    }

    /**
     * Get single employee (API)
     */
    public function getDetail($id)
    {
        try {
            Log::debug('=== API: FETCHING EMPLOYEE DETAIL ===', [
                'employee_id' => $id
            ]);

            $employee = DB::table('employee as e')
                ->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id')
                ->leftJoin('employee_address as ea', 'e.employee_id', '=', 'ea.employee_id')
                ->where('e.employee_id', $id)
                ->select(
                    'e.employee_id',
                    'e.eci',
                    'e.is_active',
                    // Basic Data
                    'eb.title',
                    'eb.first_name',
                    'eb.last_name',
                    'eb.nick_name',
                    'eb.gender',
                    'eb.religion',
                    'eb.marital_status',
                    'eb.birth_date',
                    'eb.birth_place',
                    'eb.since_date',
                    'eb.personnel_area',
                    'eb.personnel_subarea',
                    'eb.employee_group',
                    'eb.employee_subgroup',
                    'eb.position',
                    'eb.current_assignment',
                    'eb.division',
                    'eb.department',
                    'eb.direct_supervision',
                    'eb.manager',
                    'eb.authorization_group',
                    'eb.home_base',
                    'eb.employee_type',
                    // Address
                    'ea.address_type',
                    'ea.country',
                    'ea.region',
                    'ea.city',
                    'ea.district',
                    'ea.rural_urban_village',
                    'ea.street',
                    'ea.house_number',
                    'ea.postal_code',
                    'ea.language',
                    'ea.cell_phone',
                    'ea.telephone',
                    'ea.email_personal',
                    'ea.email_work'
                )
                // Utamakan alamat primary (tujuan import cell_phone) bila employee
                // punya >1 alamat; deterministik via address_id.
                ->orderByDesc('ea.is_primary')
                ->orderBy('ea.address_id')
                ->first();

            if (!$employee) {
                Log::warning('=== API: EMPLOYEE NOT FOUND ===', [
                    'employee_id' => $id
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], 404);
            }

            Log::debug('=== API: EMPLOYEE DETAIL FETCHED SUCCESSFULLY ===', [
                'employee_id' => $id,
                'eci' => $employee->eci
            ]);

            return response()->json([
                'success' => true,
                'data' => $employee
            ]);

        } catch (\Exception $e) {
            Log::error('=== API: ERROR FETCHING EMPLOYEE DETAIL ===', [
                'employee_id' => $id,
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch employee'
            ], 500);
        }
    }

    /**
     * Store new employee (API)
     */
    public function store(Request $request)
    {
        // Konsultan EXTERNAL hanya boleh dibuat oleh pemegang izin Create pada External → Consultants (bukan hanya Master Employee).
        if (mb_strtoupper(trim((string) $request->employee_group)) === 'EXTERNAL'
            && !Employee::find(session('user.id'))?->hasMenuPermission('general.external.consultants', 'can_create')) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to add an external consultant. Ask an administrator for the Create permission on External → Consultants.'], 403);
        }

        // Get current user's ECI
        $currentUserECI = $this->getCurrentUserECI();

        Log::info('=== API: CREATING NEW EMPLOYEE ===', [
            'data' => $request->except(['password', 'password_confirmation']),
            'user_ip' => $request->ip(),
            'created_by_eci' => $currentUserECI
        ]);

        $validator = Validator::make($request->all(), [
            'eci' => 'required|unique:employee,eci|unique:auth_users,username|max:50',
            'password' => 'required|string|min:6|confirmed',
            'first_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'nick_name' => 'required|string|max:100|unique:employee_basic_data,nick_name',
            'role' => 'nullable|integer',
            'gender' => 'nullable|in:Male,Female',
            'religion' => 'nullable|in:Islam,Christian,Catholic,Hindu,Buddhist,Konghucu,Confucian',   // 'Confucian' = nilai lama, tetap diterima
            'marital_status' => 'nullable|in:Single,Married,Divorced,Widow/Widower',
            'title' => 'nullable|in:Dr.,Prof.',   // gelar akademik saja; sapaan (Mr./Mrs./Ms.) sudah tercermin di Gender
            'birth_date' => 'nullable|date|before_or_equal:today',
            'birth_place' => 'nullable|string|max:100',
            'since_date' => 'nullable|date',
            'email_work' => 'required|email|unique:auth_users,email|max:255',
            'cell_phone' => 'nullable|string|max:50',
        ], [
            'eci.required' => 'Employee ID is required',
            'eci.unique' => 'Employee ID already exists',
            'first_name.required' => 'First name is required',
            'birth_date.date' => 'Birth Date must be a valid date.',
            'birth_date.before_or_equal' => 'Birth Date cannot be in the future.',
            'since_date.date' => 'Since Date must be a valid date.',
            'title.in' => 'Academic Title must be Dr. or Prof.',
            'nick_name.required' => 'Nick Name is required.',
            'nick_name.unique' => 'Nick Name is already taken. Please choose a different nick name.',
            'password.required' => 'Password is required',
            'password.min' => 'Password must be at least 6 characters',
            'password.confirmed' => 'Password confirmation does not match',
            'email_work.required' => 'Work email is required so the activation link can be sent',
            'email_work.email' => 'Work email format is invalid',
            'email_work.unique' => 'Work email is already used by another account',
        ]);

        if ($validator->fails()) {
            Log::warning('=== API: VALIDATION FAILED ===', [
                'errors' => $validator->errors()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            // Create employee - default roles come from config/roles.php (new_employee_roles)
            $employeeId = DB::table('employee')->insertGetId([
                'eci'       => $request->eci,
                'is_active' => 1,
            ]);

            // Assign the default roles (wajib untuk bisa login) - config/roles.php → new_employee_roles
            $now = now();
            foreach (\App\Models\EmployeeRole::newEmployeeRoleIds() as $roleId) {
                DB::table('employee_role_assignment')->insertOrIgnore([
                    'employee_id' => $employeeId,
                    'role_id'     => $roleId,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            // Konsultan eksternal juga mendapat role self-service "External Consultant" (profil, timesheet & invoice sendiri).
            if (mb_strtoupper(trim((string) $request->employee_group)) === 'EXTERNAL'
                && ($externalRoleId = DB::table('employee_role')->where('name', 'External Consultant')->value('id'))) {
                DB::table('employee_role_assignment')->insertOrIgnore([
                    'employee_id' => $employeeId, 'role_id' => $externalRoleId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            Log::info('Employee record created', [
                'employee_id' => $employeeId,
                'eci' => $request->eci,
                'role_ids' => \App\Models\EmployeeRole::newEmployeeRoleIds(),
            ]);

            // Create basic data
            DB::table('employee_basic_data')->insert([
                'employee_id' => $employeeId,
                'title' => $request->title,
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'search_term_1' => strtoupper($request->first_name),
                'search_term_2' => $request->last_name ? strtoupper($request->last_name) : null,
                'nick_name' => $request->nick_name,
                'gender' => $request->gender,
                'religion' => $request->religion,
                'marital_status' => $request->marital_status,
                'birth_date' => $request->birth_date ?: null,
                'birth_place' => $request->birth_place,
                'since_date' => $request->since_date,
                'personnel_area' => $request->personnel_area,
                'personnel_subarea' => $request->personnel_subarea,
                'employee_group' => $request->employee_group,
                'employee_subgroup' => $request->employee_subgroup,
                'position' => $request->position,
                'current_assignment' => $request->current_assignment,
                'division' => $request->division,
                'department' => $request->department,
                'direct_supervision' => $request->direct_supervision,
                'manager' => $request->manager,
                'authorization_group' => $request->authorization_group,
                'home_base' => $request->home_base,
                // Internal/External mengikuti Employee Group (bukan Home Base).
                'employee_type' => \App\Models\EmployeeBasicData::typeForGroup($request->employee_group),
                'created_by' => $currentUserECI,  // ✅ Gunakan ECI
                'created_on' => now(),
                'block' => false,
                'deletion_flag' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Log::info('Employee basic data created', [
                'created_by' => $currentUserECI
            ]);

            // Create address if any address field is provided
            if ($request->filled(['street']) || $request->filled(['city']) || $request->filled(['country'])) {
                DB::table('employee_address')->insert([
                    'employee_id' => $employeeId,
                    'address_type' => 'primary',
                    'country' => $request->country,
                    'region' => $request->region,
                    'city' => $request->city,
                    'district' => $request->district,
                    'rural_urban_village' => $request->rural_urban_village,
                    'street' => $request->street,
                    'house_number' => $request->house_number,
                    'postal_code' => $request->postal_code,
                    'language' => $request->language,
                    'cell_phone' => $request->cell_phone,
                    'telephone' => $request->telephone,
                    'email_personal' => $request->email_personal,
                    'email_work' => $request->email_work,
                    'is_primary' => true,
                ]);

                Log::info('Employee address created');
            }

            // Buat akun auth_users untuk login
            // is_already_cp = false → employee baru juga wajib verifikasi email & ganti password sebelum login
            DB::table('auth_users')->insert([
                'employee_id'   => $employeeId,
                'customer_id'   => null,
                'username'      => $request->eci,
                'email'         => $request->email_work ?: null,
                'phone'         => $request->cell_phone ?: null,
                'password'      => Hash::make($request->password),
                'is_active'     => true,
                'is_already_cp' => false,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);

            DB::commit();

            $employeeFullName = trim($request->first_name . ' ' . $request->last_name);
            AuditLog::recordAction(
                module: 'Employee',
                auditableType: 'Employee',
                auditableId: $employeeId,
                event: 'created',
                recordLabel: $employeeFullName ?: $request->eci,
                description: "added Employee: {$employeeFullName} (ECI: {$request->eci})",
                old: null,
                new: [
                    'eci' => $request->eci,
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'nick_name' => $request->nick_name,
                    'email_work' => $request->email_work,
                    'gender' => $request->gender,
                    'position' => $request->position,
                    'department' => $request->department,
                    'division' => $request->division,
                    'home_base' => $request->home_base,
                ],
            );

            Log::info('=== API: EMPLOYEE CREATED SUCCESSFULLY ===', [
                'employee_id' => $employeeId,
                'eci' => $request->eci,
                'created_by' => $currentUserECI
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Employee created successfully',
                'data' => [
                    'employee_id' => $employeeId
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('=== API: ERROR CREATING EMPLOYEE ===', [
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine(),
                'data' => $request->except(['password', 'password_confirmation'])
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create employee'
            ], 500);
        }
    }

    /**
     * GET /api/employees/{id}/header
     * Returns fields shown in the profile header card for AJAX refresh.
     */
    public function headerData($id)
    {
        try {
            $row = DB::table('employee as e')
                ->leftJoin('employee_basic_data as eb', 'e.employee_id', '=', 'eb.employee_id')
                ->leftJoin('employee_address as ea', function ($j) {
                    $j->on('e.employee_id', '=', 'ea.employee_id')
                      ->where('ea.is_primary', 1);
                })
                ->where('e.employee_id', $id)
                ->select(
                    'e.eci', 'e.is_active',
                    'eb.first_name', 'eb.last_name', 'eb.position',
                    'eb.department', 'eb.division', 'eb.since_date',
                    'eb.block', 'eb.deletion_flag', 'eb.employee_type',
                    'ea.email_personal', 'ea.email_work', 'ea.cell_phone', 'ea.telephone'
                )
                ->first();

            if (!$row) {
                return response()->json(['success' => false, 'message' => 'Employee not found'], 404);
            }

            $firstName = $row->first_name ?? '';
            $lastName  = $row->last_name  ?? '';
            $initials  = \App\Support\Initials::make(trim("$firstName $lastName"), 'NA');

            if (!empty($row->deletion_flag)) {
                $statusClass = 'bg-red-100 text-red-800';
                $statusLabel = 'Flagged for Deletion';
            } elseif (!empty($row->block)) {
                $statusClass = 'bg-yellow-100 text-yellow-800';
                $statusLabel = 'Blocked';
            } elseif ($row->is_active) {
                $statusClass = 'bg-green-100 text-green-800';
                $statusLabel = 'Active';
            } else {
                $statusClass = 'bg-gray-100 text-gray-800';
                $statusLabel = 'Inactive';
            }

            $sinceDate = $row->since_date
                ? \Carbon\Carbon::parse($row->since_date)->format('d M Y')
                : '';

            return response()->json([
                'success' => true,
                'data'    => [
                    'initials'       => $initials,
                    'full_name'      => trim("$firstName $lastName") ?: 'N/A',
                    'position'       => $row->position        ?? '',
                    'eci'            => $row->eci             ?? '',
                    'email_personal' => $row->email_personal  ?? '',
                    'email_work'     => $row->email_work      ?? '',
                    'phone'          => $row->cell_phone ?? $row->telephone ?? '',
                    'department'     => $row->department      ?? '',
                    'division'       => $row->division        ?? '',
                    'since_date'     => $sinceDate,
                    'status_label'   => $statusLabel,
                    'status_class'   => $statusClass,
                    'employee_type'  => $row->employee_type ?? 'Internal',
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Employee headerData error', ['id' => $id, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to load header data'], 500);
        }
    }

    /**
     * Update employee (API)
     */
    public function update(Request $request, $id)
    {
        // Get current user's ECI
        $currentUserECI = $this->getCurrentUserECI();

        Log::info('=== API: UPDATING EMPLOYEE ===', [
            'employee_id' => $id,
            'data' => $request->except(['password']),
            'user_ip' => $request->ip(),
            'updated_by_eci' => $currentUserECI
        ]);

        $existingBasicData = DB::table('employee_basic_data')->where('employee_id', $id)->first();
        $basicDataId = $existingBasicData?->basic_data_id;

        // ECI is intentionally NOT editable through this general form anymore -
        // it also doubles as the login username (auth_users.username), so it now
        // only changes through the dedicated changeEci() flow below, which keeps
        // both tables in sync and forces the affected employee to re-log in.
        // Any `eci` sent here is ignored.
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'nick_name' => 'required|string|max:100|unique:employee_basic_data,nick_name,' . $basicDataId . ',basic_data_id',
            'gender' => 'nullable|in:Male,Female',
            'religion' => 'nullable|in:Islam,Christian,Catholic,Hindu,Buddhist,Konghucu,Confucian',   // 'Confucian' = nilai lama, tetap diterima
            'marital_status' => 'nullable|in:Single,Married,Divorced,Widow/Widower',
        ], [
            'nick_name.required' => 'Nick Name is required.',
            'nick_name.unique' => 'Nick Name is already taken. Please choose a different nick name.',
        ]);

        if ($validator->fails()) {
            Log::warning('=== API: VALIDATION FAILED ===', [
                'employee_id' => $id,
                'errors' => $validator->errors()
            ]);

            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            // Check if employee exists
            $oldEmployee = DB::table('employee')->where('employee_id', $id)->first();

            if (!$oldEmployee) {
                Log::warning('=== API: EMPLOYEE NOT FOUND FOR UPDATE ===', [
                    'employee_id' => $id
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], 404);
            }

            // NOTE: `employee.eci` is intentionally NOT touched here - see the
            // comment above the validator. It only changes via changeEci().

            Log::info('Employee record updated');

            // Update basic data
            DB::table('employee_basic_data')
                ->updateOrInsert(
                    ['employee_id' => $id],
                    [
                        'title' => $request->title,
                        'first_name' => $request->first_name,
                        'last_name' => $request->last_name,
                        'search_term_1' => strtoupper($request->first_name),
                        'search_term_2' => $request->last_name ? strtoupper($request->last_name) : null,
                        'nick_name' => $request->nick_name,
                        'gender' => $request->gender,
                        'religion' => $request->religion,
                        'marital_status' => $request->marital_status,
                        'birth_date' => $request->birth_date ?: null,
                        'birth_place' => $request->birth_place,
                        'since_date' => $request->since_date,
                        'personnel_area' => $request->personnel_area,
                        'personnel_subarea' => $request->personnel_subarea,
                        'employee_group' => $request->employee_group,
                        'employee_subgroup' => $request->employee_subgroup,
                        'position' => $request->position,
                        'current_assignment' => $request->current_assignment,
                        'division' => $request->division,
                        'department' => $request->department,
                        'direct_supervision' => $request->direct_supervision,
                        'manager' => $request->manager,
                        'authorization_group' => $request->authorization_group,
                        'home_base' => $request->home_base,
                        // Internal/External mengikuti Employee Group (bukan Home Base).
                        'employee_type' => \App\Models\EmployeeBasicData::typeForGroup($request->employee_group),
                        'last_changed_by' => $currentUserECI,  // ✅ Gunakan ECI
                        'last_changed_on' => now(),
                        'updated_at' => now(),
                    ]
                );

            Log::info('Employee basic data updated', [
                'last_changed_by' => $currentUserECI
            ]);

            // Update address
            if ($request->filled(['street', 'city', 'country'])) {
                DB::table('employee_address')
                    ->updateOrInsert(
                        ['employee_id' => $id, 'is_primary' => true],
                        [
                            'address_type' => 'primary',
                            'country' => $request->country,
                            'region' => $request->region,
                            'city' => $request->city,
                            'district' => $request->district,
                            'rural_urban_village' => $request->rural_urban_village,
                            'street' => $request->street,
                            'house_number' => $request->house_number,
                            'postal_code' => $request->postal_code,
                            'language' => $request->language,
                            'cell_phone' => $request->cell_phone,
                            'telephone' => $request->telephone,
                            'email_personal' => $request->email_personal,
                            'email_work' => $request->email_work,
                        ]
                    );

                Log::info('Employee address updated');
            }

            DB::commit();

            AuditLog::recordAction(
                module: 'Employee',
                auditableType: 'Employee',
                auditableId: $id,
                event: 'updated',
                recordLabel: trim($request->first_name . ' ' . ($request->last_name ?? $existingBasicData?->last_name ?? '')) ?: $request->eci,
                description: "updated Employee: {$request->first_name} (ECI: {$request->eci})",
                old: [
                    'eci' => $oldEmployee->eci,
                    'first_name' => $existingBasicData?->first_name,
                    'last_name' => $existingBasicData?->last_name,
                    'nick_name' => $existingBasicData?->nick_name,
                    'gender' => $existingBasicData?->gender,
                    'position' => $existingBasicData?->position,
                    'department' => $existingBasicData?->department,
                    'division' => $existingBasicData?->division,
                    'home_base' => $existingBasicData?->home_base,
                ],
                new: [
                    'eci' => $request->eci,
                    'first_name' => $request->first_name,
                    'last_name' => $request->last_name,
                    'nick_name' => $request->nick_name,
                    'gender' => $request->gender,
                    'position' => $request->position,
                    'department' => $request->department,
                    'division' => $request->division,
                    'home_base' => $request->home_base,
                ],
            );

            Log::info('=== API: EMPLOYEE UPDATED SUCCESSFULLY ===', [
                'employee_id' => $id,
                'eci' => $request->eci,
                'updated_by' => $currentUserECI
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Employee updated successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('=== API: ERROR UPDATING EMPLOYEE ===', [
                'employee_id' => $id,
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update employee'
            ], 500);
        }
    }

    /**
     * Get all employee roles (API)
     */
    /**
     * GET /api/employees/mentionable
     * Returns list of employees (id, name, role_name) for @mention autocomplete.
     * Excludes the current session user from the list.
     */
    public function getMentionable(Request $request)
    {
        try {
            $sessionUser = session('user');
            $currentId   = $sessionUser['id'] ?? 0;

            $q = $request->input('q', '');

            $employees = DB::table('employee as e')
                ->leftJoin('employee_basic_data as bd', 'e.employee_id', '=', 'bd.employee_id')
                ->leftJoin('employee_role_assignment as era', 'e.employee_id', '=', 'era.employee_id')
                ->leftJoin('employee_role as r', 'era.role_id', '=', 'r.id')
                ->where('e.employee_id', '!=', $currentId)
                ->where('e.is_active', true)
                ->where(function ($q2) {
                    $q2->whereNull('bd.block')->orWhere('bd.block', false);
                })
                ->where(function ($q2) {
                    $q2->whereNull('bd.deletion_flag')->orWhere('bd.deletion_flag', false);
                })
                ->when($q, function ($query) use ($q) {
                    $query->where(function ($inner) use ($q) {
                        $inner->where(DB::raw("CONCAT(COALESCE(bd.first_name,''), ' ', COALESCE(bd.last_name,''))"), 'like', "%{$q}%")
                              ->orWhere('bd.nick_name', 'like', "%{$q}%");
                    });
                })
                ->select(
                    'e.employee_id as id',
                    DB::raw("CONCAT(COALESCE(bd.first_name,''), ' ', COALESCE(bd.last_name,'')) as full_name"),
                    DB::raw("TRIM(CONCAT(COALESCE(bd.first_name,''), ' ', COALESCE(bd.last_name,''))) as display_name"),
                    DB::raw("GROUP_CONCAT(r.name ORDER BY r.id SEPARATOR ', ') as role_name")
                )
                ->groupBy('e.employee_id', 'bd.first_name', 'bd.last_name', 'bd.nick_name', 'bd.block', 'bd.deletion_flag')
                ->orderBy('bd.first_name')
                ->limit(20)
                ->get();

            // Also include roles for @role-level mentions
            $roles = DB::table('employee_role')
                ->when($q, fn ($query) => $query->where('name', 'like', "%{$q}%"))
                ->select('id', 'name', DB::raw("'role' as type"))
                ->orderBy('name')
                ->get();

            return response()->json([
                'success'   => true,
                'employees' => $employees,
                'roles'     => $roles,
            ]);
        } catch (\Exception $e) {
            Log::error('getMentionable error', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to retrieve mentionable employees and roles.'], 500);
        }
    }

public function getRoles()
    {
        try {
            $roles = DB::table('employee_role')->select('id', 'name', 'description')->orderBy('id')->get();

            return response()->json([
                'success' => true,
                'data'    => $roles,
            ]);
        } catch (\Exception $e) {
            Log::error('=== API: ERROR FETCHING ROLES ===', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch roles',
            ], 500);
        }
    }

    /**
     * Change employee password (API)
     */
    public function changePassword(Request $request, $id)
    {
        $currentUserECI = $this->getCurrentUserECI();

        Log::info('=== API: CHANGE EMPLOYEE PASSWORD ===', [
            'employee_id'    => $id,
            'changed_by_eci' => $currentUserECI,
        ]);

        $validator = Validator::make($request->all(), [
            'password'              => 'required|string|min:6|confirmed',
            'password_confirmation' => 'required|string',
        ], [
            'password.required'              => 'New password is required',
            'password.min'                   => 'Password must be at least 6 characters',
            'password.confirmed'             => 'Password confirmation does not match',
            'password_confirmation.required' => 'Password confirmation is required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $authUser = DB::table('auth_users')->where('employee_id', $id)->first();

            if (!$authUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Auth account for this employee not found',
                ], 404);
            }

            DB::table('auth_users')
                ->where('employee_id', $id)
                ->update([
                    'password'   => Hash::make($request->password),
                    'updated_at' => now(),
                ]);

            Log::info('=== API: EMPLOYEE PASSWORD CHANGED SUCCESSFULLY ===', [
                'employee_id'    => $id,
                'changed_by_eci' => $currentUserECI,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully',
            ]);

        } catch (\Exception $e) {
            Log::error('=== API: ERROR CHANGING PASSWORD ===', [
                'employee_id' => $id,
                'error'       => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to change password',
            ], 500);
        }
    }

    /**
     * Ganti ECI (kode karyawan) - API. Wajib kata sandi AKUN YANG MENGGANTI (bukan kata sandi karyawan itu).
     *
     * - ECI harus unik; hanya huruf/angka/titik/garis bawah/strip (sama dengan ECI yang sudah ada: K22005, DEMO-INT01, ECI_ADMIN).
     * - Bila username login karyawan itu SAMA dengan ECI lamanya, username ikut diganti (login dengan ECI baru tetap jalan; login dengan
     *   email tidak berubah). Karyawan yang username-nya bukan ECI tidak disentuh - ECI barunya tetap bisa dipakai login (cadangan di AuthController).
     * - Slip payroll yang sudah terbit menyimpan salinan ECI lama (`payroll_slips.employee_eci`) dan sengaja tidak diubah (dokumen historis).
     * - Tercatat di riwayat karyawan dan log.
     */
    public function changeEci(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'eci'      => ['required', 'string', 'min:2', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-]*$/'],
            'password' => ['required', 'string'],
        ], [
            'eci.required'      => 'New ECI is required',
            'eci.regex'         => 'ECI may only contain letters, numbers, dot, underscore and hyphen, and must start with a letter or number',
            'eci.min'           => 'ECI must be at least 2 characters',
            'eci.max'           => 'ECI must be at most 50 characters',
            'password.required' => 'Enter your password to confirm',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $employee = DB::table('employee')->where('employee_id', $id)->first();
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Employee not found'], 404);
        }

        $actorId  = (int) (session('user.id') ?? 0);
        $actorHash = $actorId ? DB::table('auth_users')->where('employee_id', $actorId)->value('password') : null;
        if (!$actorHash || !Hash::check((string) $request->password, $actorHash)) {
            return response()->json(['success' => false, 'message' => 'Your password is incorrect', 'errors' => ['password' => ['Your password is incorrect']]], 422);
        }

        $old = (string) $employee->eci;
        $new = trim((string) $request->eci);
        if ($new === $old) {
            return response()->json(['success' => false, 'message' => 'The new ECI is the same as the current one'], 422);
        }
        if (DB::table('employee')->where('eci', $new)->where('employee_id', '!=', $id)->exists()) {
            return response()->json(['success' => false, 'message' => 'This ECI is already used by another employee', 'errors' => ['eci' => ['This ECI is already used by another employee']]], 422);
        }

        try {
            $usernameChanged = false;
            DB::transaction(function () use ($id, $old, $new, $actorId, &$usernameChanged) {
                DB::table('employee')->where('employee_id', $id)->update(['eci' => $new, 'updated_at' => now()]);

                $auth = DB::table('auth_users')->where('employee_id', $id)->first();
                if ($auth && strcasecmp((string) $auth->username, $old) === 0) {
                    if (DB::table('auth_users')->where('username', $new)->where('id', '!=', $auth->id)->exists()) {
                        throw new \DomainException('This ECI is already used as a login username by another account');
                    }
                    DB::table('auth_users')->where('id', $auth->id)->update(['username' => $new, 'updated_at' => now()]);
                    $usernameChanged = true;
                }

                \App\Models\EmployeeHistory::create([
                    'employee_id'  => $id,
                    'action'       => 'ECI changed',
                    'description'  => "ECI changed from {$old} to {$new}" . ($usernameChanged ? ' (login username updated too)' : ''),
                    'performed_by' => $actorId,
                    'performed_at' => now(),
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => ['eci' => [$e->getMessage()]]], 422);
        } catch (\Throwable $e) {
            Log::error('=== API: ERROR CHANGING ECI ===', ['employee_id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Failed to change ECI'], 500);
        }

        if ((int) $id === $actorId) {
            session()->put('user.eci', $new);   // yang diganti akun yang sedang login: sesi ikut diperbarui
        }
        Log::info('=== API: EMPLOYEE ECI CHANGED ===', ['employee_id' => $id, 'from' => $old, 'to' => $new, 'by' => $actorId, 'username_updated' => $usernameChanged]);

        return response()->json([
            'success' => true,
            'message' => 'ECI changed successfully',
            'data'    => ['eci' => $new, 'username_updated' => $usernameChanged],
        ]);
    }

    /**
     * Reset (matikan) 2FA karyawan yang kehilangan ponsel DAN kode pemulihannya.
     *
     * Pengamanan, karena ini membuka pintu ke akun orang lain:
     *   - izin menu `master.employee.reset-two-factor` (default hanya EC Administrator);
     *   - admin tidak boleh mereset akunnya sendiri (jalurnya Settings > Security + password);
     *   - admin yang mereset WAJIB punya 2FA aktif dan memasukkan kode 2FA baru (step-up),
     *     jadi sesi admin yang dicuri saja tidak cukup;
     *   - kunci, kode pemulihan, dan kepercayaan perangkat target dihapus;
     *   - tercatat di Audit Log, dan karyawannya diberi tahu lewat notifikasi dan email
     *     supaya reset yang tidak ia minta ketahuan.
     */
    public function resetTwoFactor(Request $request, $id)
    {
        $actorEmployeeId = (int) session('user.id');

        if ((int) $id === $actorEmployeeId) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot reset your own two-factor authentication here. Use Settings > Security.',
            ], 403);
        }

        $target = DB::table('auth_users')->where('employee_id', $id)->first();

        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Auth account for this employee not found'], 404);
        }

        if (!\App\Services\TwoFactorAuthService::isEnabled($target)) {
            return response()->json([
                'success' => false,
                'message' => 'Two-factor authentication is not enabled for this account.',
            ], 422);
        }

        $actor = DB::table('auth_users')->where('employee_id', $actorEmployeeId)->first();

        if (!$actor || !\App\Services\TwoFactorAuthService::isEnabled($actor)) {
            return response()->json([
                'success' => false,
                'message' => "Turn on your own two-factor authentication first (Settings > Security). It is needed to reset someone else's.",
            ], 403);
        }

        if ($stepUpFailure = $this->verifyStepUpOrFail($request)) {
            return $stepUpFailure;
        }

        $actorName = (string) (session('user.name') ?? 'An administrator');

        $result = \App\Services\TwoFactorResetService::reset($target, $actorName);

        Log::info('=== API: EMPLOYEE TWO-FACTOR RESET ===', [
            'employee_id'  => $id,
            'reset_by_eci' => $this->getCurrentUserECI(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $result['email_sent']
                ? "Two-factor authentication reset. {$result['target_name']} was notified by email and in the app."
                : "Two-factor authentication reset. {$result['target_name']} was notified in the app, but the email could not be sent.",
            'data'    => ['email_sent' => $result['email_sent']],
        ]);
    }

    /**
     * Sync employee roles - replaces all current roles with the given list (API)
     */
    public function changeRole(Request $request, $id)
    {
        $currentUserECI = $this->getCurrentUserECI();

        Log::info('=== API: SYNC EMPLOYEE ROLES ===', [
            'employee_id'    => $id,
            'role_ids'       => $request->role_ids,
            'changed_by_eci' => $currentUserECI,
        ]);

        $validator = Validator::make($request->all(), [
            'role_ids'   => 'required|array|min:1',
            'role_ids.*' => 'integer|exists:employee_role,id',
        ], [
            'role_ids.required' => 'At least one role must be selected.',
            'role_ids.min'      => 'At least one role must be selected.',
            'role_ids.*.exists' => 'One or more selected roles are invalid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $employee = DB::table('employee')->where('employee_id', $id)->first();

            if (!$employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found',
                ], 404);
            }

            $roleIds = array_unique(array_map('intval', $request->role_ids));

            // Snapshot old roles before the sync - this bypasses Eloquent
            // (raw query builder delete+insert below), so AuditObserver never
            // fires; log it explicitly for the Audit Log page and for the
            // Security Center's privilege-escalation detection job.
            $oldRoles = DB::table('employee_role_assignment as era')
                ->join('employee_role as er', 'era.role_id', '=', 'er.id')
                ->where('era.employee_id', $id)
                ->select('er.id', 'er.name')
                ->get();

            // Granting EC Administrator that wasn't already held needs a
            // fresh step-up 2FA code - the highest-risk action this
            // controller can perform. Other role changes stay frictionless.
            $grantingAdmin = in_array(RoleId::EC_ADMINISTRATOR->value, $roleIds, true)
                && !$oldRoles->pluck('id')->contains(RoleId::EC_ADMINISTRATOR->value);

            if ($grantingAdmin && ($stepUpFailure = $this->verifyStepUpOrFail($request))) {
                return $stepUpFailure;
            }

            // Sync pivot table (delete old, insert new)
            DB::table('employee_role_assignment')->where('employee_id', $id)->delete();

            $pivotRows = array_map(fn($roleId) => [
                'employee_id' => (int) $id,
                'role_id'     => $roleId,
                'created_at'  => now(),
                'updated_at'  => now(),
            ], $roleIds);

            DB::table('employee_role_assignment')->insert($pivotRows);

            Cache::forget("perm_slugs_{$id}");
            Cache::forget("perm_matrix_{$id}"); // dulu terlewat: matriks C/E/D basi ≤ 60 menit

            $roles = DB::table('employee_role')->whereIn('id', $roleIds)->select('id', 'name')->get();

            \App\Models\AuditLog::recordAction(
                module: 'Employee Role',
                auditableType: \App\Models\Employee::class,
                auditableId: $id,
                event: 'updated',
                recordLabel: $employee->name ?? ('Employee #' . $id),
                description: 'changed roles for ' . ($employee->name ?? ('Employee #' . $id)),
                old: ['role_ids' => $oldRoles->pluck('id')->values()->all(), 'role_names' => $oldRoles->pluck('name')->values()->all()],
                new: ['role_ids' => array_values($roleIds), 'role_names' => $roles->pluck('name')->values()->all()]
            );

            Log::info('=== API: EMPLOYEE ROLES SYNCED SUCCESSFULLY ===', [
                'employee_id'    => $id,
                'role_ids'       => $roleIds,
                'changed_by_eci' => $currentUserECI,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Roles updated successfully',
                'data'    => ['roles' => $roles],
            ]);

        } catch (\Exception $e) {
            Log::error('=== API: ERROR SYNCING ROLES ===', [
                'employee_id' => $id,
                'error'       => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update roles',
            ], 500);
        }
    }

    /**
     * Delete employee (Permanent delete)
     */
    public function destroy($id)
    {
        Log::info('=== API: DELETING EMPLOYEE (PERMANENT) ===', [
            'employee_id' => $id,
            'user_ip' => request()->ip()
        ]);

        DB::beginTransaction();

        try {
            // Check if employee exists
            $employee = DB::table('employee')->where('employee_id', $id)->first();
            
            if (!$employee) {
                Log::warning('=== API: EMPLOYEE NOT FOUND FOR DELETION ===', [
                    'employee_id' => $id
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found. The employee may have already been deleted.'
                ], 404);
            }

            $eci = $employee->eci;
            Log::info('Employee found, proceeding with permanent deletion', ['eci' => $eci]);

            // Snapshot before the cascade delete below removes it - needed for the audit log entry.
            $basicDataSnapshot = DB::table('employee_basic_data')->where('employee_id', $id)->first();

            // Delete related records first (foreign key constraints)

            // 1. Delete employee addresses
            $addressesDeleted = DB::table('employee_address')->where('employee_id', $id)->delete();
            Log::info('Employee addresses deleted', ['count' => $addressesDeleted]);

            // 2. Delete employee basic data
            $basicDataDeleted = DB::table('employee_basic_data')->where('employee_id', $id)->delete();
            Log::info('Employee basic data deleted', ['count' => $basicDataDeleted]);

            // 3. Delete employee identifications (if exists)
            $identificationsDeleted = DB::table('employee_identification')->where('employee_id', $id)->delete();
            Log::info('Employee identifications deleted', ['count' => $identificationsDeleted]);

            // 4. Delete employee families (if exists)
            $familiesDeleted = DB::table('employee_family')->where('employee_id', $id)->delete();
            Log::info('Employee families deleted', ['count' => $familiesDeleted]);

            foreach (['orangehrm_native_records', 'orangehrm_profile_sections', 'orangehrm_employees'] as $table) {
                if (SchemaCache::hasTable($table)) {
                    DB::table($table)->where('employee_id', $id)->delete();
                }
            }

            // 5. Finally, delete employee record
            $employeeDeleted = DB::table('employee')->where('employee_id', $id)->delete();
            Log::info('Employee record deleted', ['count' => $employeeDeleted]);

            DB::commit();

            $deletedFullName = trim(($basicDataSnapshot?->first_name ?? '') . ' ' . ($basicDataSnapshot?->last_name ?? ''));
            AuditLog::recordAction(
                module: 'Employee',
                auditableType: 'Employee',
                auditableId: $id,
                event: 'deleted',
                recordLabel: $deletedFullName ?: $eci,
                description: "deleted Employee: {$deletedFullName} (ECI: {$eci})",
                old: [
                    'eci' => $eci,
                    'first_name' => $basicDataSnapshot?->first_name,
                    'last_name' => $basicDataSnapshot?->last_name,
                    'nick_name' => $basicDataSnapshot?->nick_name,
                    'position' => $basicDataSnapshot?->position,
                    'department' => $basicDataSnapshot?->department,
                ],
                new: null,
            );

            Log::info('=== API: EMPLOYEE PERMANENTLY DELETED SUCCESSFULLY ===', [
                'employee_id' => $id,
                'eci' => $eci
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Employee and all related data have been permanently deleted'
            ]);

        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            
            // Handle specific database errors
            $errorCode = $e->getCode();
            $errorMessage = $e->getMessage();
            
            Log::error('=== API: DATABASE ERROR DELETING EMPLOYEE ===', [
                'employee_id' => $id,
                'error_code' => $errorCode,
                'error' => $errorMessage,
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            // Check for foreign key constraint errors
            if (str_contains($errorMessage, 'foreign key constraint')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete employee: This employee has related records that must be deleted first.'
                ], 409);
            }

            return response()->json([
                'success' => false,
                'message' => 'Database error while deleting employee'
            ], 500);

        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('=== API: ERROR DELETING EMPLOYEE ===', [
                'employee_id' => $id,
                'error' => $e->getMessage(),
                'error_at' => $e->getFile() . ':' . $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred while deleting employee'
            ], 500);
        }
    }
}
