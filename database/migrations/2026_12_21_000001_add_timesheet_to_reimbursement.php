<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dasar "Reimbursement dari Timesheet": pengaturan tarif dan penerima, tabel penghubung entri timesheet
 * dengan dokumen reimbursement, dan izin membuatnya (bawaan hanya EC Administrator).
 *
 * `active_timesheet_id` unik selama entri terpakai dan dikosongkan saat dilepas (dokumen ditolak, di-void,
 * atau dihapus), sehingga satu entri tidak bisa dibayar dua kali sementara riwayatnya tetap ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('reimbursement_settings', 'ts_payee_mode')) {
            Schema::table('reimbursement_settings', function (Blueprint $table) {
                $table->string('ts_payee_mode', 10)->default('each');
                $table->unsignedBigInteger('ts_coordinator_id')->nullable();
                $table->decimal('ts_rate_project', 12, 2)->nullable();
                $table->decimal('ts_rate_non_project', 12, 2)->nullable();
                $table->decimal('ts_rate_office', 12, 2)->nullable();
                $table->string('ts_paid_presence', 10)->default('all');
                $table->decimal('ts_min_hours', 4, 2)->default(0);
                $table->boolean('ts_count_non_working')->default(true);
            });
        }

        if (!Schema::hasTable('reimbursement_timesheet_links')) {
            Schema::create('reimbursement_timesheet_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reimbursement_request_id')->constrained('reimbursement_requests')->cascadeOnDelete();
                $table->unsignedBigInteger('timesheet_id')->index();
                $table->unsignedBigInteger('active_timesheet_id')->nullable()->unique();
                $table->unsignedBigInteger('employee_id')->index();
                $table->date('work_date')->index();
                $table->decimal('daily_rate', 12, 2);
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
            });
        }

        MenuRegistrar::register('general', ['general.reimbursement.from-timesheet' => 'Reimbursement - Create from timesheets'], 72, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove(['general.reimbursement.from-timesheet']);
        Schema::dropIfExists('reimbursement_timesheet_links');

        if (Schema::hasColumn('reimbursement_settings', 'ts_payee_mode')) {
            Schema::table('reimbursement_settings', function (Blueprint $table) {
                $table->dropColumn([
                    'ts_payee_mode', 'ts_coordinator_id', 'ts_rate_project', 'ts_rate_non_project',
                    'ts_rate_office', 'ts_paid_presence', 'ts_min_hours', 'ts_count_non_working',
                ]);
            });
        }
    }
};
