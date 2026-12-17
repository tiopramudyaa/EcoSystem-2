<?php

namespace App\Http\Controllers\Management;

use App\Exceptions\MenuVisibilityException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\MenuVisibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Halaman Menu Management: tab Menu Settings (status tampil per menu) dan tab ESS Settings (EssSettingsController).
 * Semua penulisan lewat MenuVisibilityService; controller ini hanya memvalidasi masukan dan menyusun data tampilan.
 */
class MenuSettingsController extends Controller
{
    public const TAB_MENU = 'menu';
    public const TAB_ESS  = 'ess';

    public const SLUG = 'management.menu-settings';

    private ?Employee $employee = null;

    private const HISTORY_LIMIT = 50;
    private const BULK_LIMIT    = 100;

    public function __construct(private MenuVisibilityService $visibility)
    {
    }

    /** Tab yang boleh dibuka pengguna saat ini, berurutan: Menu Settings lalu ESS Settings. @return string[] */
    public static function allowedTabs(): array
    {
        $employee = Employee::find(session('user.id'));
        if (!$employee) {
            return [];
        }

        $tabs = [];
        if ($employee->canAccessMenu('management.menu-settings')) {
            $tabs[] = self::TAB_MENU;
        }
        // Akses ESS lama lewat Menu Access (management.permissions) tetap berlaku.
        if ($employee->canAccessMenu('management.ess-settings') || $employee->canAccessMenu('management.permissions')) {
            $tabs[] = self::TAB_ESS;
        }

        return $tabs;
    }

    /** Render halaman gabungan. Dipakai juga oleh EssSettingsController::index untuk tab ESS. */
    public static function render(string $requestedTab)
    {
        $tabs = static::allowedTabs();
        if (!$tabs) {
            abort(403, 'Akses ditolak.');
        }
        $active = in_array($requestedTab, $tabs, true) ? $requestedTab : $tabs[0];

        $data = ['tabs' => $tabs, 'activeTab' => $active];

        if (in_array(self::TAB_ESS, $tabs, true)) {
            $data += [
                'items'          => EssSettingsController::ESS_ITEMS,
                'settings'       => EssSettingsController::getEssSettings(),
                'groups'         => EssSettingsController::getEssGroups(),
                'groupableItems' => array_diff(array_keys(EssSettingsController::ESS_ITEMS), EssSettingsController::UNGROUPABLE_ITEMS),
            ];
        }
        if (in_array(self::TAB_MENU, $tabs, true)) {
            $data['menuPayload'] = app(static::class)->payload();
        }

        return view('management.menu-management.index', $data);
    }

    public function index(Request $request)
    {
        return static::render((string) $request->query('tab', self::TAB_MENU));
    }

    /** Data segar untuk menggambar ulang tabel dan riwayat setelah penulisan. */
    public function data(): JsonResponse
    {
        return response()->json(['success' => true] + $this->payload());
    }

    public function updateState(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slugs'   => ['required', 'array', 'min:1', 'max:' . self::BULK_LIMIT],
            'slugs.*' => ['required', 'string', 'max:100'],
            'state'   => ['required', 'in:visible,hidden,disabled'],
            'reason'  => ['nullable', 'string', 'max:255'],
        ]);

        $state    = $data['state'] === 'visible' ? null : $data['state'];
        $essSlugs = array_filter(MenuVisibilityService::ESS_MENU_SLUGS);
        $applied  = 0;
        $failed   = [];

        foreach (array_unique($data['slugs']) as $slug) {
            try {
                if ($state !== null && in_array($slug, $essSlugs, true)) {
                    throw new MenuVisibilityException('Item ESS diatur di tab ESS Settings.');
                }
                $this->visibility->setState($slug, $state, $data['reason'] ?? null, $this->employeeId());
                $applied++;
            } catch (MenuVisibilityException $e) {
                $failed[$slug] = $e->getMessage();
            }
        }

        if ($applied === 0) {
            return response()->json(['success' => false, 'message' => reset($failed), 'failed' => $failed], 422);
        }

        $message = $applied . ' menu updated.' . ($failed ? ' ' . count($failed) . ' skipped.' : '');

        return response()->json(['success' => true, 'message' => $message, 'applied' => $applied, 'failed' => $failed]);
    }

    /** Tambah perlindungan (izin Create). */
    public function updateProtection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug'   => ['required', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->visibility->setProtected($data['slug'], true, $data['reason'] ?? null, $this->employeeId());
        } catch (MenuVisibilityException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Menu protected.']);
    }

    /** Lepas perlindungan (izin Delete). Perlindungan yang terkunci tetap ditolak service. */
    public function removeProtection(Request $request): JsonResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:100']]);

        try {
            $this->visibility->setProtected($data['slug'], false, null, $this->employeeId());
        } catch (MenuVisibilityException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Protection removed.']);
    }

    public function pruneOrphans(): JsonResponse
    {
        try {
            $count = $this->visibility->pruneOrphans();
        } catch (MenuVisibilityException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'count' => $count, 'message' => $count . ' orphan slug(s) removed.']);
    }

    /** Pulihkan keadaan sebelum satu entri riwayat (status tampil atau perlindungan). */
    public function restore(Request $request): JsonResponse
    {
        $data = $request->validate(['log_id' => ['required', 'integer', 'min:1']]);

        $log = AuditLog::query()
            ->where('module', 'Menu Management')
            ->where('auditable_type', 'MenuVisibility')
            ->find($data['log_id']);
        $old  = is_array($log?->old_values) ? $log->old_values : null;
        $slug = $old['slug'] ?? null;

        if (!$log || !$slug) {
            return response()->json(['success' => false, 'message' => 'This entry cannot be restored.'], 422);
        }

        // Memulihkan perlindungan sama dengan menambah (Create) atau melepas (Delete) perlindungan, jadi izinnya ikut diperiksa.
        if (!array_key_exists('state', $old) && array_key_exists('protected', $old)) {
            $needed = $old['protected'] ? 'create' : 'delete'; // kembali ke terlindungi = tambah (Create), kembali ke tidak terlindungi = lepas (Delete)
            if (!$this->can($needed)) {
                return response()->json(['success' => false, 'message' => 'Akses ditolak. Akun Anda tidak memiliki izin untuk melakukan aksi ini. Hubungi administrator.'], 403);
            }
        }

        // Item ESS hanya boleh diubah di tab ESS Settings, sama seperti updateState (kembali ke Visible tetap boleh).
        if (array_key_exists('state', $old) && $old['state'] !== null
            && in_array($slug, array_filter(MenuVisibilityService::ESS_MENU_SLUGS), true)) {
            return response()->json(['success' => false, 'message' => 'Item ESS diatur di tab ESS Settings.'], 422);
        }

        try {
            if (array_key_exists('state', $old)) {
                $this->visibility->setState($slug, $old['state'], $old['reason'] ?? null, $this->employeeId());
            } elseif (array_key_exists('protected', $old)) {
                $this->visibility->setProtected($slug, (bool) $old['protected'], null, $this->employeeId());
            } else {
                return response()->json(['success' => false, 'message' => 'This entry cannot be restored.'], 422);
            }
        } catch (MenuVisibilityException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Previous setting restored.']);
    }

    // ── data tampilan ───────────────────────────────────────────────────────

    /** @return array{rows: array<int,array>, history: array<int,array>, tablesReady: bool} */
    public function payload(): array
    {
        // Satu query untuk seluruh menu; status dan perlindungan dari cache service.
        $menus = DB::table('menu')
            ->whereIn('type', ['group', 'page'])
            ->orderBy('order_seq')->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'type', 'is_active']);

        $states    = $this->visibility->states();
        $hidden    = array_flip($this->visibility->hiddenSlugs());
        $disabled  = array_flip($this->visibility->disabledSlugs());
        $protected = array_flip($this->visibility->protectedSlugs());
        $reasons   = [];
        $locked    = [];
        $tablesReady = $this->visibility->tablesReady();
        $can = ['create' => $this->can('create'), 'edit' => $this->can('edit'), 'delete' => $this->can('delete')];
        if ($tablesReady) {
            $reasons = DB::table('menu_visibility')->pluck('reason', 'menu_slug')->all();
            $locked  = array_flip(DB::table('menu_protected')->where('locked', true)->pluck('menu_slug')->all());
        }

        $essBySlug = [];
        foreach (MenuVisibilityService::ESS_MENU_SLUGS as $key => $slug) {
            if ($slug) {
                $essBySlug[$slug] = EssSettingsController::ESS_ITEMS[$key]['name'] ?? $key;
            }
        }

        $byParent = [];
        foreach ($menus as $m) {
            $byParent[$m->parent_id ?? 0][] = $m;
        }
        $known = $menus->pluck('id')->flip();

        $rows = [];
        $walk = function (int $parentId, int $depth, ?string $parentSlug, ?object $top = null) use (&$walk, &$rows, $byParent, $states, $hidden, $disabled, $protected, $locked, $reasons, $essBySlug) {
            foreach ($byParent[$parentId] ?? [] as $m) {
                $effective = isset($disabled[$m->slug]) ? 'disabled' : (isset($hidden[$m->slug]) ? 'hidden' : 'visible');
                $root = $top ?? $m; // grup tingkat atas tempat baris ini berada (dirinya sendiri bila ia tingkat atas)
                $rows[] = [
                    'slug'      => $m->slug,
                    'name'      => $m->name,
                    'type'      => $m->type,
                    'parent'    => $parentSlug,
                    'depth'     => $depth,
                    'group'     => $root->slug,
                    'groupName' => $root->name,
                    'children'  => count($byParent[$m->id] ?? []),
                    'active'    => (bool) $m->is_active,
                    'state'     => $states[$m->slug] ?? 'visible',
                    'effective' => $effective,
                    'reason'    => $reasons[$m->slug] ?? null,
                    'protected' => isset($protected[$m->slug]),
                    'locked'    => isset($locked[$m->slug]),
                    'ess'       => $essBySlug[$m->slug] ?? null,
                ];
                $walk((int) $m->id, $depth + 1, $m->slug, $root);
            }
        };
        $walk(0, 0, null);
        // Menu yatim (induk tidak ada di daftar, mis. induknya bertipe function) tetap ditampilkan di akhir.
        foreach ($menus as $m) {
            if ($m->parent_id && !$known->has($m->parent_id)) {
                $effective = isset($disabled[$m->slug]) ? 'disabled' : (isset($hidden[$m->slug]) ? 'hidden' : 'visible');
                $rows[] = [
                    'slug' => $m->slug, 'name' => $m->name, 'type' => $m->type, 'parent' => null, 'depth' => 0,
                    'group' => $m->slug, 'groupName' => $m->name, 'children' => count($byParent[$m->id] ?? []),
                    'active' => (bool) $m->is_active, 'state' => $states[$m->slug] ?? 'visible', 'effective' => $effective,
                    'reason' => $reasons[$m->slug] ?? null, 'protected' => isset($protected[$m->slug]), 'locked' => isset($locked[$m->slug]),
                    'ess' => $essBySlug[$m->slug] ?? null,
                ];
            }
        }

        return [
            'rows'        => $rows,
            'history'     => $this->history($can),
            'tablesReady' => $tablesReady,
            'orphans'     => $this->orphanCount($menus->pluck('slug')->all(), array_keys($states)),
            'can'         => $can,
        ];
    }

    /** Jumlah slug berstatus yang menunya sudah tidak ada (informasi untuk tombol pembersihan). */
    private function orphanCount(array $menuSlugs, array $stateSlugs): int
    {
        return count(array_diff($stateSlugs, $menuSlugs));
    }

    /** @return array<int,array> 50 entri terakhir dari audit log */
    private function history(array $can): array
    {
        try {
            return AuditLog::query()
                ->where('module', 'Menu Management')
                ->where('auditable_type', 'MenuVisibility')
                ->orderByDesc('id')
                ->limit(self::HISTORY_LIMIT)
                ->get(['id', 'event', 'record_label', 'description', 'actor_name', 'old_values', 'new_values', 'created_at'])
                ->map(function (AuditLog $log) use ($can) {
                    $old = is_array($log->old_values) ? $log->old_values : [];
                    $new = is_array($log->new_values) ? $log->new_values : [];

                    return [
                        'id'          => $log->id,
                        'when'        => optional($log->created_at)->format('Y-m-d H:i'),
                        'actor'       => $log->actor_name ?: 'System',
                        'description' => $log->description,
                        'slug'        => $new['slug'] ?? $old['slug'] ?? null,
                        'restorable'  => $this->canRestore($old, $can),
                    ];
                })->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Izin Create/Edit/Delete untuk halaman ini (kotak di Menu Access). */
    private function can(string $action): bool
    {
        $id = session('user.id');
        if (!$this->employee || $this->employee->getKey() !== $id) {
            $this->employee = Employee::find($id);
        }

        return (bool) $this->employee?->hasMenuPermission(self::SLUG, "can_{$action}");
    }

    /** Entri riwayat bisa dipulihkan bila pengguna berhak atas jenis perubahannya: status = Edit, perlindungan = Edit plus Create/Delete. */
    private function canRestore(array $old, array $can): bool
    {
        if (!isset($old['slug']) || !$can['edit']) {
            return false;
        }
        if (array_key_exists('state', $old)) {
            return true;
        }

        return array_key_exists('protected', $old) && $can[$old['protected'] ? 'create' : 'delete'];
    }

    private function employeeId(): ?int
    {
        $id = session('user.id');

        return $id ? (int) $id : null;
    }
}
