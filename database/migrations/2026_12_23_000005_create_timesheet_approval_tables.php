<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approval bertingkat timesheet project: satu paket = karyawan + project + period.
 * Langkah (steps) disimpan sebagai salinan saat paket dibuat, jadi perubahan pengaturan alur
 * berikutnya tidak mengubah paket yang sedang berjalan. Kolom status di tabel `timesheets`
 * tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timesheet_approval_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('delivery_project_id');
            $table->char('period', 7);                       // YYYY-MM, bulan penutup period 21 s/d 20
            $table->string('status', 12)->default('pending'); // pending | approved | rejected | cancelled
            $table->unsignedTinyInteger('current_level')->nullable();
            $table->unsignedBigInteger('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('reject_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'delivery_project_id', 'period'], 'idx_tab_package');
            $table->index(['status', 'current_level'], 'idx_tab_status');
        });

        Schema::create('timesheet_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('batch_id');
            $table->unsignedTinyInteger('level');
            $table->string('role', 12);                      // pm | owner | person
            $table->string('mode', 8)->default('approve');   // approve | inform
            $table->unsignedBigInteger('approver_employee_id')->nullable();
            $table->string('source', 20)->nullable();        // asal approver: pm, owner, fallback, self
            $table->string('status', 10)->default('pending'); // pending | approved | rejected | informed | skipped
            $table->boolean('auto')->default(false);          // disetujui otomatis (self approve)
            $table->unsignedBigInteger('acted_by')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'level'], 'uq_tas_batch_level');
            $table->index(['approver_employee_id', 'status'], 'idx_tas_approver');
            $table->foreign('batch_id', 'fk_tas_batch')->references('id')->on('timesheet_approval_batches')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_approval_steps');
        Schema::dropIfExists('timesheet_approval_batches');
    }
};
