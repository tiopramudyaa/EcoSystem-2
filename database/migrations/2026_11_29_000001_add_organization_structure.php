<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MENU = 'general.organization-structure';

    public function up(): void
    {
        if (!Schema::hasTable('organization_chart_layouts')) {
            Schema::create('organization_chart_layouts', function (Blueprint $table) {
                $table->char('scope_key', 64)->primary();
                $table->json('state');
                $table->unsignedInteger('version');
                $table->timestamp('updated_at');
            });
        }

        DB::transaction(function () {
            if (!MenuRegistrar::register('general', [self::MENU => 'Struktur Organisasi'], 15, 'page')) {
                throw new RuntimeException('Menu induk general tidak ditemukan.');
            }
            MenuRegistrar::grantToAdminAndRoles([self::MENU], [], ['edit']);
        });
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::MENU]);
        Schema::dropIfExists('organization_chart_layouts');
    }
};
