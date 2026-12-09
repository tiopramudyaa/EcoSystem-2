<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('delivery_projects')
            ->where('delivery_method', 'WFH')
            ->update(['delivery_method' => 'Remote']);
    }

    public function down(): void
    {
        DB::table('delivery_projects')
            ->where('delivery_method', 'Remote')
            ->update(['delivery_method' => 'WFH']);
    }
};
