<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengganti Project Manager dipisah dari pengganti Project Admin. Dengan satu isian bersama, project tanpa admin dan
 * tanpa PM hanya meminta satu orang yang sama, sehingga persetujuan PM hilang. Hanya menambah kolom; nilai pengganti
 * yang sudah ada disalin supaya perilaku instalasi yang sudah dikonfigurasi tidak berubah diam-diam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('object_flow_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('project_manager_fallback_role_id')->nullable()->after('project_fallback_employee_id');
            $table->unsignedBigInteger('project_manager_fallback_employee_id')->nullable()->after('project_manager_fallback_role_id');
        });

        DB::table('object_flow_settings')->update([
            'project_manager_fallback_role_id'     => DB::raw('project_fallback_role_id'),
            'project_manager_fallback_employee_id' => DB::raw('project_fallback_employee_id'),
        ]);
    }

    public function down(): void
    {
        Schema::table('object_flow_settings', function (Blueprint $table) {
            $table->dropColumn(['project_manager_fallback_role_id', 'project_manager_fallback_employee_id']);
        });
    }
};
