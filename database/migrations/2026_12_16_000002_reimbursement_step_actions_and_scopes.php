<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alur persetujuan reimbursement per jenis Object, dan apa yang dilakukan tiap langkah.
 *
 *  action     : sign   = menyetujui dan menandatangani (tercetak di dokumen)
 *               review = menyetujui tanpa tanda tangan (tidak tercetak)
 *               done   = sesudah dokumen disetujui, menandai transfer selesai
 *  applies_to : jenis Object yang memakai langkah ini (branch, project, support); null = semuanya.
 *  step_actions: sign atau review untuk penyetuju otomatis dari Object.
 *
 * Langkah Accounting dan Cashier yang sudah dikonfigurasi menjadi `done`: keduanya hanya
 * memastikan uangnya sudah ditransfer. Salinan langkah pada dokumen yang sudah ada tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reimbursement_approval_steps', function (Blueprint $table) {
            if (!Schema::hasColumn('reimbursement_approval_steps', 'action')) {
                $table->string('action', 10)->default('sign');
            }
            if (!Schema::hasColumn('reimbursement_approval_steps', 'applies_to')) {
                $table->json('applies_to')->nullable();
            }
        });

        Schema::table('reimbursement_request_approvals', function (Blueprint $table) {
            if (!Schema::hasColumn('reimbursement_request_approvals', 'action')) {
                $table->string('action', 10)->default('sign');
            }
        });

        Schema::table('object_flow_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('object_flow_settings', 'step_actions')) {
                $table->json('step_actions')->nullable();
            }
        });

        DB::table('reimbursement_approval_steps')
            ->where('module', 'reimbursement')
            ->whereIn('signs_as', ['accounting', 'cashier'])
            ->update(['action' => 'done']);
    }

    public function down(): void
    {
        Schema::table('reimbursement_approval_steps', fn (Blueprint $table) => $table->dropColumn(['action', 'applies_to']));
        Schema::table('reimbursement_request_approvals', fn (Blueprint $table) => $table->dropColumn('action'));
        Schema::table('object_flow_settings', fn (Blueprint $table) => $table->dropColumn('step_actions'));
    }
};
