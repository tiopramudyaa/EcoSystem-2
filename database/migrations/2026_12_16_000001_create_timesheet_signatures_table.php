<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda tangan pada form timesheet project (satu karyawan, project, periode).
 * Gambar tanda tangan dari master data disalin saat menandatangani, dan data_hash
 * mencatat isi timesheet saat itu: bila isinya berubah, tanda tangan tidak lagi berlaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('timesheet_signatures')) {
            return;
        }
        Schema::create('timesheet_signatures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('delivery_projects_id');
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->string('role', 10); // prepared | approved
            $table->unsignedBigInteger('signer_employee_id');
            $table->string('signature_path', 255);
            $table->char('data_hash', 64);
            $table->timestamp('signed_at');
            $table->timestamps();

            $table->unique(['employee_id', 'delivery_projects_id', 'period_year', 'period_month', 'role'], 'ts_sign_scope_role_unique');
            $table->index(['role', 'delivery_projects_id'], 'ts_sign_role_project_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_signatures');
    }
};
