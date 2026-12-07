<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claim Mandays: menguangkan timesheet Support.
 *
 * Timesheet Support hanya mencatat jam kerja. Klaim memilih beberapa timesheet satu tiket,
 * mengisi MD Consumed, lalu di-approve Head. Kuota (approved mandays) dikurangi oleh klaim,
 * bukan oleh timesheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mandays_claims', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('ticket_id');

            $table->date('submit_date');
            $table->decimal('md_consumed', 8, 2);
            $table->text('notes')->nullable();

            $table->enum('status', ['submitted', 'approved', 'rejected'])->default('submitted');
            $table->text('rejection_reason')->nullable();

            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();

            $table->unsignedSmallInteger('period_year')->nullable();
            $table->unsignedTinyInteger('period_month')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('employee_id', 'mc_employee_fk')->references('employee_id')->on('employee')->cascadeOnDelete();
            $table->foreign('ticket_id', 'mc_ticket_fk')->references('ticket_id')->on('ticket')->cascadeOnDelete();
            $table->foreign('approved_by', 'mc_approver_fk')->references('employee_id')->on('employee')->nullOnDelete();

            // Kuota dihitung per (karyawan, tiket) dari klaim berstatus submitted dan approved.
            $table->index(['employee_id', 'ticket_id', 'status'], 'mc_quota_idx');
            $table->index(['status', 'submit_date'], 'mc_queue_idx');
        });

        Schema::create('mandays_claim_timesheets', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('mandays_claim_id');
            $table->unsignedBigInteger('timesheet_id');

            // Sengaja tanpa unique: klaim yang ditolak membebaskan timesheet-nya, jadi satu
            // timesheet boleh muncul di beberapa klaim sepanjang riwayat. Hanya satu yang aktif,
            // dijaga oleh status timesheet (draft = belum diklaim) di bawah lock karyawan.
            $table->foreign('mandays_claim_id', 'mct_claim_fk')->references('id')->on('mandays_claims')->cascadeOnDelete();
            $table->foreign('timesheet_id', 'mct_timesheet_fk')->references('id')->on('timesheets')->cascadeOnDelete();

            $table->index('timesheet_id', 'mct_timesheet_idx');
            $table->unique(['mandays_claim_id', 'timesheet_id'], 'mct_unique_pair');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mandays_claim_timesheets');
        Schema::dropIfExists('mandays_claims');
    }
};
