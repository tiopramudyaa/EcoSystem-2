<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('web_reports', 'lapor_origin')) {
            Schema::table('web_reports', function (Blueprint $table) {
                $table->string('lapor_origin', 10)->nullable();
            });
        }

        if (!Schema::hasColumn('web_reports', 'lapor_source_id')) {
            Schema::table('web_reports', function (Blueprint $table) {
                $table->unsignedBigInteger('lapor_source_id')->nullable();
            });
        }

        if (!Schema::hasIndex('web_reports', ['lapor_source_id'], 'unique')) {
            Schema::table('web_reports', function (Blueprint $table) {
                $table->unique('lapor_source_id');
            });
        }

        $adminId = DB::table('employee_role')->where('name', config('roles.admin_role_name'))->value('id');
        $menuId = DB::table('menu')->where('slug', config('web-report.slug'))->value('id');

        if ($adminId && $menuId) {
            DB::table('role_menu')->where('role_id', $adminId)->where('menu_id', $menuId)->update(['can_create' => true]);
            MenuRegistrar::flushPermCache(collect([$adminId]));
        }
    }

    public function down(): void
    {
        if (DB::table('web_reports')->whereNotNull('lapor_origin')->exists()) {
            throw new RuntimeException('Keep the LAPOR access metadata while LAPOR reports exist.');
        }

        Schema::table('web_reports', function (Blueprint $table) {
            $table->dropUnique(['lapor_source_id']);
            $table->dropColumn(['lapor_origin', 'lapor_source_id']);
        });
    }
};
