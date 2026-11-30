<?php

use App\Support\OrangeHrmDirectory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee', function (Blueprint $table) {
            $table->boolean('directory_excluded')->default(false);
        });

        if (OrangeHrmDirectory::enabled()) {
            OrangeHrmDirectory::excludeLegacyRecords(DB::table('orangehrm_sync_state')->where('id', 1)->value('last_synced_at'));
        }
    }

    public function down(): void
    {
        Schema::table('employee', function (Blueprint $table) {
            $table->dropColumn('directory_excluded');
        });
    }
};
