<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Konsep Object menjadi permanen untuk Reimbursement, dan IO (asal dana):
 * diatur per cabang, lalu dibekukan ke tiap baris biaya saat dokumen diajukan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('object_office_settings', 'io_number')) {
            Schema::table('object_office_settings', function (Blueprint $table) {
                $table->string('io_number', 100)->nullable()->after('branch_id');
            });
        }

        if (!Schema::hasColumn('reimbursement_items', 'io_number')) {
            Schema::table('reimbursement_items', function (Blueprint $table) {
                $table->string('io_number', 255)->nullable()->after('cost_center_label');
            });
        }

        DB::table('object_flow_settings')->update(['enabled' => true]);
    }

    public function down(): void
    {
        Schema::table('reimbursement_items', fn (Blueprint $t) => $t->dropColumn('io_number'));
        Schema::table('object_office_settings', fn (Blueprint $t) => $t->dropColumn('io_number'));
    }
};
