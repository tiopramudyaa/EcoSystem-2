<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timesheet Review tab Support.
 *
 * - timesheet_support_signatures: tanda tangan form Support (per karyawan dan periode).
 *   Dipisah dari timesheet_signatures supaya tabel Project tidak berubah sama sekali.
 * - timesheet_support_forms: nomor form yang sudah diberikan (bila penomoran dinyalakan di Settings).
 * - Indeks tambahan untuk query daftar dan form Support. Hanya menambah indeks.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('timesheet_support_signatures')) {
            Schema::create('timesheet_support_signatures', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id');
                $table->unsignedSmallInteger('period_year');
                $table->unsignedTinyInteger('period_month');
                $table->string('role', 10); // prepared | approved
                $table->unsignedBigInteger('signer_employee_id');
                $table->unsignedBigInteger('generated_by_employee_id')->nullable();
                $table->string('signature_path', 255);
                $table->char('data_hash', 64);
                $table->timestamp('signed_at');
                $table->timestamps();
                $table->unique(['employee_id', 'period_year', 'period_month', 'role'], 'ts_sup_sign_scope_role_unique');
            });
        }

        if (!Schema::hasTable('timesheet_support_forms')) {
            Schema::create('timesheet_support_forms', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_id');
                $table->unsignedSmallInteger('period_year');
                $table->unsignedTinyInteger('period_month');
                $table->unsignedInteger('form_number');
                $table->timestamps();
                $table->unique(['employee_id', 'period_year', 'period_month'], 'ts_sup_form_scope_unique');
                $table->unique('form_number', 'ts_sup_form_number_unique');
            });
        }

        $this->addIndex('timesheets', 'timesheets_emp_date_ticket_index', ['employee_id', 'date', 'ticket_id']);
        $this->addIndex('timesheets', 'timesheets_date_ticket_emp_index', ['date', 'ticket_id', 'employee_id']);
        $this->addIndex('delivery_support_activities', 'dsa_ticket_support_index', ['ticket_id', 'delivery_support_id']);
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_support_forms');
        Schema::dropIfExists('timesheet_support_signatures');
        $this->dropIndex('timesheets', 'timesheets_emp_date_ticket_index');
        $this->dropIndex('timesheets', 'timesheets_date_ticket_emp_index');
        $this->dropIndex('delivery_support_activities', 'dsa_ticket_support_index');
    }

    private function addIndex(string $table, string $name, array $columns): void
    {
        if (Schema::hasTable($table) && !Schema::hasIndex($table, $name)) {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
        }
    }

    private function dropIndex(string $table, string $name): void
    {
        if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
        }
    }
};
