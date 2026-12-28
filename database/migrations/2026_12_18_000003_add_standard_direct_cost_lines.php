<?php

use App\Models\DeliveryProjectCost;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Project lama yang sudah punya Plan Cost; project lain mendapatkannya saat Plan Cost pertama dibuka. */
    public function up(): void
    {
        $ids = DB::table('delivery_project_costs')->whereNull('parent_id')->distinct()->pluck('delivery_projects_id');
        foreach ($ids as $id) {
            DeliveryProjectCost::addStandardDirectLines((int) $id);
        }
    }

    /** Baris standar tidak dibedakan dari buatan pengguna, jadi tidak dihapus saat rollback. */
    public function down(): void
    {
    }
};
