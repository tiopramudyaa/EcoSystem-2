<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orangehrm_sync_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('last_synced_at');
            $table->json('summary');
        });

        Schema::create('orangehrm_employees', function (Blueprint $table) {
            $table->unsignedInteger('emp_number')->primary();
            $table->foreignId('employee_id')->unique()->constrained('employee', 'employee_id')->restrictOnDelete();
            $table->boolean('present')->default(true)->index();
            $table->unsignedInteger('termination_id')->nullable();
            $table->date('effective_date')->nullable();
            $table->string('reason_code')->nullable();
            $table->timestamps();
        });

        Schema::create('orangehrm_native_records', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employee', 'employee_id')->restrictOnDelete();
            $table->string('section', 32);
            $table->string('source_key', 80);
            $table->unsignedBigInteger('record_id');
            $table->primary(['employee_id', 'section', 'source_key']);
            $table->index(['section', 'record_id']);
        });

        Schema::create('orangehrm_profile_sections', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employee', 'employee_id')->restrictOnDelete();
            $table->string('section', 32);
            $table->longText('payload');
            $table->primary(['employee_id', 'section']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orangehrm_profile_sections');
        Schema::dropIfExists('orangehrm_native_records');
        Schema::dropIfExists('orangehrm_employees');
        Schema::dropIfExists('orangehrm_sync_state');
    }
};
