<?php

namespace App\Support\Letters;

use App\Models\Employee;
use App\Models\Letters\Letter;
use App\Support\External\ExternalRules;
use App\Support\MenuRegistrar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DocumentPortalAccess
{
    private const HR = ['HO HR Administrator', 'HO HR Head', 'HO HR User'];
    private const RPMO = ['Delivery RPMO Administrator', 'Delivery RPMO Head', 'Delivery RPMO Manager', 'Delivery RPMO User'];

    public static function authorizeReference(Letter $letter): void
    {
        $type = ExternalRules::portalDocumentKey($letter->template_key, $letter->fields[ExternalRules::PORTAL_FIELD] ?? null);
        if ($type === 'reference' || $type === ExternalRules::INTERNAL_REFERENCE) {
            abort_unless(Employee::find(session('user.id'))?->canAccessMenu(ExternalRules::document($type)['slug']), 403);
        }
    }

    public static function visibleReferences(Builder $letters): Builder
    {
        $actor = Employee::find(session('user.id'));
        $external = ExternalRules::DOCUMENTS['reference'];
        $internal = ExternalRules::INTERNAL_REFERENCE_DOCUMENT;
        if (!$actor?->canAccessMenu($external['slug'])) {
            $letters->where(fn (Builder $query) => $query->whereNull('template_key')->orWhere('template_key', '!=', $external['template']));
        }
        if (!$actor?->canAccessMenu($internal['slug'])) {
            $portal = 'fields->'.ExternalRules::PORTAL_FIELD;
            $letters->where(fn (Builder $query) => $query->whereNull('template_key')->orWhere('template_key', '!=', $internal['template'])
                ->orWhereNull($portal)->orWhere($portal, '!=', ExternalRules::INTERNAL_REFERENCE));
        }

        return $letters;
    }

    public static function grant(?array $slugs = null): void
    {
        $targets = [
            'general.external.assignment-letters' => [...self::HR, ...self::RPMO],
            'general.external.reference-letters' => self::RPMO,
            ExternalRules::INTERNAL_REFERENCE_DOCUMENT['slug'] => self::HR,
        ];
        $affected = collect();
        $now = now();

        foreach ($targets as $slug => $roles) {
            if ($slugs !== null && !in_array($slug, $slugs, true)) {
                continue;
            }

            $menuId = DB::table('menu')->where('slug', $slug)->value('id');
            if ($menuId === null) {
                continue;
            }

            $roleIds = DB::table('employee_role')->whereIn('name', $roles)->pluck('id')->push(MenuRegistrar::adminRoleId())->unique();
            DB::table('role_menu')->upsert($roleIds->map(fn ($roleId) => [
                'menu_id' => $menuId, 'role_id' => $roleId, 'can_view' => true, 'can_create' => true,
                'can_edit' => false, 'can_delete' => false, 'created_at' => $now, 'updated_at' => $now,
            ])->all(), ['role_id', 'menu_id'], ['can_view', 'can_create', 'updated_at']);
            $affected = $affected->concat($roleIds);
        }

        MenuRegistrar::flushPermCache($affected->unique());
    }
}
