<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pilihan Type pada Timesheet Recap: satu baris per karyawan, project, presence, dan
 * periode (YYYY-MM). Periode berikutnya yang belum punya pilihan sendiri membaca
 * pilihan periode terakhir sebelumnya untuk kunci yang sama. Izin mengubah Type
 * didaftarkan terpisah dari izin melihat.
 */
return new class extends Migration
{
    private const PAGE = 'reporting.timesheet-recap';

    public function up(): void
    {
        Schema::create('timesheet_recap_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('delivery_project_id');
            $table->string('presence', 20)->default('');
            $table->char('period', 7);
            $table->foreignId('rate_type_id')->constrained('timesheet_rate_types')->cascadeOnDelete();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'delivery_project_id', 'presence', 'period'], 'timesheet_recap_types_unique');
            $table->index('period');
        });

        MenuRegistrar::register(self::PAGE, [
            self::PAGE . '.edit' => 'Timesheet Recap - Edit Type',
        ], 2, 'function');
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::PAGE . '.edit']);
        Schema::dropIfExists('timesheet_recap_types');
    }
};
