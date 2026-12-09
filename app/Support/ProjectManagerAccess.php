<?php

namespace App\Support;

use App\Models\DeliveryProject;
use App\Models\DeliveryProjectUpdate;
use App\Models\Document;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Izin tambahan untuk Project Manager sebuah Delivery Project.
 *
 * "Project Manager" bukan role employee: ia baris di Team Members project
 * (pivot delivery_project_employee ber-role "Project Manager"), ditambah
 * kolom lama project_manager_id untuk project era pra-pivot (hanya bila
 * employee itu tidak punya baris pivot sama sekali di project tsb, sama
 * dengan aturan kolom Project Manager di halaman list). Baris pivot hanya
 * dihitung selama Period-nya berjalan (start_date..end_date, kosong = bebas).
 * Co Project Manager sengaja TIDAK ikut.
 *
 * Grant ini ADITIF dan HANYA berlaku di project tempat ia PM:
 *  - lihat semua section project;
 *  - ubah section lain, KECUALI General Information, Delivery Data,
 *    Delivery Information (termasuk TOP), Team Members dan Plan Cost
 *    (view saja);
 *  - tidak termasuk Add New, Close/Reopen dan Delete Project.
 *
 * Tanpa {project} di route, PM hanya boleh membuka halaman daftar di
 * LIST_ROUTES (Project, export Project List, Issues, Planning); controller
 * masing-masing menyaring isinya lewat listableProjectIds().
 */
final class ProjectManagerAccess
{
    public const ROLE = 'Project Manager';

    /** Slug navigasi: PM di project mana pun melihat menu Delivery › Project. */
    public const NAV_SLUGS = ['delivery', 'delivery.project'];

    /** Section yang PM boleh LIHAT saja. */
    public const VIEW_ONLY_SLUGS = [
        'delivery-project.general.view',
        'delivery-project.delivery-data.view',
        'delivery-project.delivery-info.view',
        'delivery-project.team.view',
        'delivery-project.plan-cost.view',
    ];

    /** Section yang PM boleh lihat DAN ubah (edit + tambah/hapus). */
    public const EDITABLE_SLUGS = [
        'delivery-project.location.view',
        'delivery-project.location.edit',
        'delivery-project.documents.view',
        'delivery-project.documents.edit',
        'delivery-project.documents.manage',
        'delivery-project.stakeholder.view',
        'delivery-project.stakeholder.edit',
        'delivery-project.stakeholder.manage',
        'delivery-project.issue-log.view',
        'delivery-project.issue-log.edit',
        'delivery-project.issue-log.manage',
        'delivery-project.risk.view',
        'delivery-project.risk.edit',
        'delivery-project.risk.manage',
        'delivery-project.wricef.view',
        'delivery-project.wricef.edit',
        'delivery-project.wricef.manage',
        'delivery-project.planning.view',
        'delivery-project.planning.edit',
        'delivery-project.planning.manage',
    ];

    /**
     * Route tanpa {project} yang boleh dibuka PM lewat slug delivery.project.
     * Controller-nya wajib menyaring isi ke project milik PM.
     */
    public const LIST_ROUTES = ['projects.index', 'projects.export', 'issues.index', 'planning.index'];

    private const CACHE_ATTR = '_pm_project_ids';

    /** Semua slug yang diberikan pada project tempat ia PM. */
    public static function projectSlugs(): array
    {
        return array_merge(self::NAV_SLUGS, self::VIEW_ONLY_SLUGS, self::EDITABLE_SLUGS);
    }

    /**
     * ID project tempat employee ini Project Manager. Di-memo per request.
     *
     * @return int[]
     */
    public static function projectIds($employeeId, ?Request $request = null): array
    {
        if (empty($employeeId)) {
            return [];
        }

        $request ??= request();
        $cache = $request->attributes->get(self::CACHE_ATTR, []);
        $key = (string) $employeeId;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        // Hanya baris yang Period-nya sedang berjalan: start kosong atau sudah
        // lewat, end kosong ("Present") atau belum lewat (hari ini masih masuk).
        $today = now()->toDateString();

        $fromPivot = DB::table('delivery_project_employee')
            ->where('employee_id', $employeeId)
            ->where('role', self::ROLE)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $today))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->pluck('delivery_projects_id');

        $fromColumn = DB::table('delivery_projects')
            ->where('project_manager_id', $employeeId)
            ->whereNotExists(function ($q) use ($employeeId) {
                $q->select(DB::raw(1))
                  ->from('delivery_project_employee as dpe')
                  ->whereColumn('dpe.delivery_projects_id', 'delivery_projects.id')
                  ->where('dpe.employee_id', $employeeId);
            })
            ->pluck('id');

        $ids = $fromPivot->merge($fromColumn)->map(fn ($id) => (int) $id)->unique()->values()->all();

        $cache[$key] = $ids;
        $request->attributes->set(self::CACHE_ATTR, $cache);

        return $ids;
    }

    /**
     * Batas daftar project (Project, Issues, Planning) untuk pembuka yang
     * lolos HANYA karena ia Project Manager: null = semua project (role-nya
     * punya menu Delivery › Project), array = hanya project tempat ia PM.
     *
     * @return int[]|null
     */
    public static function listableProjectIds($employeeId, ?Request $request = null): ?array
    {
        $employee = Employee::find($employeeId);

        if ($employee && $employee->canAccessMenu('delivery.project')) {
            return null;
        }

        return self::projectIds($employeeId, $request);
    }

    public static function isProjectManager(DeliveryProject|int|null $project, $employeeId, ?Request $request = null): bool
    {
        $id = $project instanceof DeliveryProject ? $project->id : $project;

        return $id !== null && in_array((int) $id, self::projectIds($employeeId, $request), true);
    }

    /** Apakah grant PM meloloskan salah satu slug ini pada request ini? */
    public static function allows(Request $request, $employeeId, string ...$slugs): bool
    {
        $granted = array_intersect($slugs, self::projectSlugs());
        if (empty($granted) || empty($employeeId)) {
            return false;
        }

        $projectId = self::resolveProjectId($request);
        if ($projectId !== null) {
            return self::isProjectManager($projectId, $employeeId, $request);
        }

        // Tanpa project: hanya daftar project (disaring di controller).
        $route = optional($request->route())->getName();

        return in_array('delivery.project', $granted, true)
            && $route !== null
            && in_array($route, self::LIST_ROUTES, true)
            && !empty(self::projectIds($employeeId, $request));
    }

    /**
     * Slug tambahan untuk $can() di view pada request ini: semua grant bila
     * halaman ini milik project tempat ia PM, atau slug navigasi saja bila ia
     * PM di project lain.
     */
    public static function viewSlugs(Request $request, $employeeId): array
    {
        $ids = self::projectIds($employeeId, $request);
        if (empty($ids)) {
            return [];
        }

        $projectId = self::resolveProjectId($request);

        return $projectId !== null && in_array($projectId, $ids, true)
            ? self::projectSlugs()
            : self::NAV_SLUGS;
    }

    /**
     * Project yang sedang diakses, dari {project} atau dari parent
     * sub-resource yang tidak membawa {project} di path (dokumen, update).
     */
    public static function resolveProjectId(Request $request): ?int
    {
        $route = $request->route();
        if (!$route) {
            return null;
        }

        $project = $route->parameter('project');
        if ($project instanceof DeliveryProject) {
            return $project->id;
        }
        if (!empty($project) && is_numeric($project)) {
            return (int) $project;
        }

        $document = $route->parameter('document');
        if (!empty($document)) {
            $doc = $document instanceof Document ? $document : Document::find($document);
            return $doc && $doc->delivery_projects_id ? (int) $doc->delivery_projects_id : null;
        }

        $update = $route->parameter('project_update');
        if (!empty($update)) {
            $upd = $update instanceof DeliveryProjectUpdate ? $update : DeliveryProjectUpdate::find($update);
            $id = $upd ? ($upd->delivery_projects_id ?? $upd->delivery_project_id ?? null) : null;
            return $id ? (int) $id : null;
        }

        return null;
    }
}
