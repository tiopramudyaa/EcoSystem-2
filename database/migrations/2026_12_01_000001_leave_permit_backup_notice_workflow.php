<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leave & Permit: backup person, advance-notice policy and a two-step approval (HR review, then the direct supervisor).
 *
 *  - leave_permit_approval_steps          the CONFIGURED workflow (Leave & Permit Settings). Same shape as overtime_approval_steps.
 *  - leave_permit_application_approvals   the copy each application takes when it is submitted, so changing the workflow never
 *                                         rewrites an approval in progress.
 *  - leave_permit_settings                one row: the notice policy (standard / minimum days, urgent exception).
 *  - leave_permit_types                   per type: needs a backup, needs advance notice.
 *  - leave_permit_applications            backup, handover notes, notice tier and justification, current step.
 *
 * Applications already pending have no step rows: they keep the old rule (any holder of the Approval Inbox Edit box decides).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_permit_approval_steps', function (Blueprint $table) {
            $table->id();
            $table->string('module', 30)->default('leave_permit');
            $table->unsignedTinyInteger('order_seq')->default(1);
            $table->string('name', 100);
            $table->string('approver_type', 20)->default('role');           // role | employee | direct_manager
            $table->unsignedBigInteger('approver_role_id')->nullable();     // the position, or the fallback of direct_manager
            $table->json('approver_employee_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('approver_role_id')->references('id')->on('employee_role')->nullOnDelete();
            $table->index(['module', 'order_seq'], 'leave_permit_steps_module_order_idx');
        });

        Schema::create('leave_permit_application_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedTinyInteger('order_seq');
            $table->string('step_name', 100);
            $table->string('approver_type', 20);
            $table->unsignedBigInteger('approver_role_id')->nullable();
            $table->json('approver_employee_ids')->nullable();
            $table->string('status', 20)->default('waiting');               // waiting | approved | rejected | skipped
            $table->unsignedBigInteger('acted_by')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('application_id')->references('id')->on('leave_permit_applications')->cascadeOnDelete();
            $table->foreign('acted_by')->references('employee_id')->on('employee')->nullOnDelete();
            $table->unique(['application_id', 'order_seq'], 'leave_permit_app_approvals_order_unique');
            $table->index('status', 'leave_permit_app_approvals_status_idx');
        });

        Schema::create('leave_permit_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('standard_notice_days')->default(30);   // the normal lead time
            $table->unsignedSmallInteger('min_notice_days')->default(14);        // below this it is an urgent exception
            $table->boolean('allow_urgent_exception')->default(true);            // off = below the minimum is refused outright
            $table->unsignedSmallInteger('justification_min_chars')->default(20);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        DB::table('leave_permit_settings')->insert(['created_at' => now(), 'updated_at' => now()]);

        Schema::table('leave_permit_types', function (Blueprint $table) {
            $table->boolean('requires_backup')->default(false)->after('requires_attachment');
            $table->boolean('requires_notice')->default(false)->after('requires_backup');
        });

        Schema::table('leave_permit_applications', function (Blueprint $table) {
            $table->unsignedBigInteger('backup_employee_id')->nullable()->after('employee_id');
            $table->text('handover_notes')->nullable()->after('reason');
            $table->smallInteger('notice_days')->nullable()->after('handover_notes');
            $table->string('notice_tier', 12)->nullable()->after('notice_days');          // standard | short | urgent
            $table->text('notice_justification')->nullable()->after('notice_tier');
            $table->unsignedTinyInteger('current_step_order')->nullable()->after('status');
            $table->timestamp('completed_at')->nullable()->after('reviewed_at');

            $table->foreign('backup_employee_id')->references('employee_id')->on('employee')->nullOnDelete();
        });

        // Planned leave needs a backup and advance notice: annual leave, marriage leave, unpaid leave. Sick, maternity,
        // bereavement and similar events are not planned and stay free of both.
        DB::table('leave_permit_types')->whereIn('code', ['CTH', 'CMN', 'CTU'])->update(['requires_backup' => 1, 'requires_notice' => 1]);

        // Default workflow: HR checks balance and completeness first, then the direct supervisor decides on operational need.
        $hr = DB::table('employee_role')->where('name', 'HO HR Administrator')->value('id')
            ?? DB::table('employee_role')->where('name', 'EC Administrator')->value('id') ?? 1;

        DB::table('leave_permit_approval_steps')->insert([
            ['module' => 'leave_permit', 'order_seq' => 1, 'name' => 'HR Review', 'approver_type' => 'role', 'approver_role_id' => $hr, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['module' => 'leave_permit', 'order_seq' => 2, 'name' => 'Supervisor Approval', 'approver_type' => 'direct_manager', 'approver_role_id' => $hr, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::table('leave_permit_applications', function (Blueprint $table) {
            $table->dropForeign(['backup_employee_id']);
            $table->dropColumn(['backup_employee_id', 'handover_notes', 'notice_days', 'notice_tier', 'notice_justification', 'current_step_order', 'completed_at']);
        });
        Schema::table('leave_permit_types', fn (Blueprint $t) => $t->dropColumn(['requires_backup', 'requires_notice']));
        Schema::dropIfExists('leave_permit_settings');
        Schema::dropIfExists('leave_permit_application_approvals');
        Schema::dropIfExists('leave_permit_approval_steps');
    }
};
