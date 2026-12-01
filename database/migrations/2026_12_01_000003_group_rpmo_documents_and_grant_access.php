<?php

use App\Support\External\ExternalRules;
use App\Support\Letters\DocumentPortalAccess;
use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $rpmoId = DB::table('menu')->where('slug', 'rpmo')->value('id');
            if ($rpmoId !== null) {
                DB::table('menu')->where('slug', 'general.external')->update(['parent_id' => $rpmoId]);
            }

            $slug = ExternalRules::INTERNAL_REFERENCE_DOCUMENT['slug'];
            if (!DB::table('menu')->where('slug', $slug)->exists()
                && MenuRegistrar::register('general.letters', [$slug => 'Reference Letter'], 6, 'page')) {
                DB::table('menu')->where('slug', $slug)->update(['route_name' => 'general.letters.reference.index', 'icon' => 'fa-file-signature']);
            }

            DocumentPortalAccess::grant();
        });
    }

    public function down(): void
    {
        MenuRegistrar::remove([ExternalRules::INTERNAL_REFERENCE_DOCUMENT['slug']]);
        $general = DB::table('menu')->where('slug', 'general')->value('id');
        if ($general !== null) {
            DB::table('menu')->where('slug', 'general.external')->update(['parent_id' => $general]);
        }

        // Leave additions to the existing menus intact; a role may already have had those grants.
    }
};
