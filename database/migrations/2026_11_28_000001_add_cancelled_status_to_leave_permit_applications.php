<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_permit_applications', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'revision', 'cancelled'])->default('pending')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('leave_permit_applications')->where('status', 'cancelled')->exists()) {
            throw new RuntimeException('Cancelled leave history must be resolved before reverting this migration.');
        }

        Schema::table('leave_permit_applications', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'revision'])->default('pending')->change();
        });
    }
};
