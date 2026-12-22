<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timesheet Review: titik GPS yang dihapus reviewer disimpan di sini (JSON) supaya bisa dikembalikan.
 * NULL = tidak ada titik yang dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timesheets', function (Blueprint $table) {
            $table->text('gps_original')->nullable()->after('gps_address');
        });
    }

    public function down(): void
    {
        Schema::table('timesheets', function (Blueprint $table) {
            $table->dropColumn('gps_original');
        });
    }
};
