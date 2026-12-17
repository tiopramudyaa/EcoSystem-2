<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Printed reimbursement document: own title, paper size, and whether capital letters are corrected automatically. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reimbursement_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('reimbursement_settings', 'document_title')) {
                $table->string('document_title', 100)->default('Reimbursement');
            }
            if (!Schema::hasColumn('reimbursement_settings', 'paper_size')) {
                $table->string('paper_size', 10)->default('A4');
            }
            if (!Schema::hasColumn('reimbursement_settings', 'auto_capitalize')) {
                $table->boolean('auto_capitalize')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('reimbursement_settings', function (Blueprint $table) {
            $table->dropColumn(['document_title', 'paper_size', 'auto_capitalize']);
        });
    }
};
