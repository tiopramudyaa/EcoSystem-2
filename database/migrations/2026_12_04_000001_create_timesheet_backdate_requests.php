<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Request Late Access tipe Back Date: tanggal lampau tertentu pada satu project,
 * disetujui Head lalu RPMO. Hanya menambah tabel/kolom; data lama tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timesheet_backdate_requests', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('employee_id');
            $table->foreign('employee_id', 'tbr_employee_fk')->references('employee_id')->on('employee')->cascadeOnDelete();

            $table->enum('domain', ['project', 'support']);
            $table->unsignedBigInteger('delivery_projects_id');
            $table->text('notes');

            $table->enum('status', ['pending_head', 'pending_rpmo', 'approved', 'rejected'])->default('pending_head');

            $table->unsignedBigInteger('head_id')->nullable();
            $table->timestamp('head_approved_at')->nullable();
            $table->text('head_notes')->nullable();

            $table->unsignedBigInteger('rpmo_id')->nullable();
            $table->timestamp('rpmo_approved_at')->nullable();
            $table->text('rpmo_notes')->nullable();

            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_notes')->nullable();

            // Diisi otomatis saat RPMO menyetujui
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            $table->index(['employee_id', 'delivery_projects_id', 'status'], 'tbr_access_idx');
            $table->index(['status', 'domain'], 'tbr_queue_idx');
        });

        Schema::create('timesheet_backdate_request_dates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('backdate_request_id');
            $table->foreign('backdate_request_id', 'tbrd_request_fk')->references('id')->on('timesheet_backdate_requests')->cascadeOnDelete();
            $table->date('date');
            $table->unique(['backdate_request_id', 'date'], 'tbrd_unique_date');
        });

        Schema::table('timesheets', function (Blueprint $table) {
            // Terisi hanya untuk entri yang dibuat lewat akses Back Date
            $table->unsignedBigInteger('backdate_request_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('timesheets', function (Blueprint $table) {
            $table->dropIndex(['backdate_request_id']);
            $table->dropColumn('backdate_request_id');
        });
        Schema::dropIfExists('timesheet_backdate_request_dates');
        Schema::dropIfExists('timesheet_backdate_requests');
    }
};
