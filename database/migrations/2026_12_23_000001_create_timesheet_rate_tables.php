<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master Rate untuk Timesheet Recap: tipe insentif, versi matriks (berlaku mulai
 * tanggal tertentu), dan nilai rate per tipe dan grade. Kolom grade mengikuti
 * tabel `grades`. Versi lama tidak pernah diubah, perubahan selalu membuat
 * versi baru. Isi awal diambil dari contoh Excel.
 */
return new class extends Migration
{
    /** Urutan nilai sesuai kolom grade pada contoh: Management Trainee, Junior, Associate, Middle, Senior, Principal. */
    private const SEED = [
        ['Role Project (Team Leader, Co-PM, PC, Advisor)', 'day', true, [0, 10, 10, 15, 15, 20]],
        ['Role Project (Project Manager)', 'day', true, [0, 10, 10, 15, 20, 25]],
        ['Role Project (Integrator)', 'day', true, [0, 0, 0, 15, 25, 25]],
        ['Project Remote', 'day', true, [10, 10, 15, 15, 15, 15]],
        ['Project Onsite Jawa', 'day', true, [15, 20, 30, 30, 30, 30]],
        ['Project Onsite Luar Jawa', 'day', true, [30, 30, 60, 60, 60, 60]],
        ['Ticket/Add Proj Remote (On Project)', 'day', true, [15, 20, 40, 45, 50, 60]],
        ['Ticket/Add Proj Onsite (On Project)', 'day', true, [20, 30, 60, 65, 70, 75]],
        ['Ticket/Add Proj Onsite Luar Jawa (On Project)', 'day', true, [30, 30, 70, 75, 80, 85]],
        ['Ticket Support Remote (Jogja)', 'day', true, [10, 10, 15, 15, 15, 20]],
        ['Ticket Support Onsite (Jogja)', 'day', true, [15, 20, 30, 30, 30, 40]],
        ['Ticket Support Onsite Luar Jawa (Jogja)', 'day', true, [30, 30, 60, 60, 60, 80]],
        // Aplikasi belum punya konsep lembur, jadi tipe ini ada di matriks tetapi belum bisa dipilih di rekap.
        ['Additional Activity (Lembur), per Hour', 'hour', false, [0, 0, 0, 16, 16, 16]],
    ];

    private const GRADE_NAMES = [
        'Management Trainee', 'Junior Consultant', 'Associate Consultant',
        'Middle Consultant', 'Senior Consultant', 'Principal Consultant',
    ];

    public function up(): void
    {
        Schema::create('timesheet_rate_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('unit', 10)->default('day'); // day | hour
            $table->boolean('is_selectable')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('timesheet_rate_versions', function (Blueprint $table) {
            $table->id();
            $table->date('effective_from')->unique();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('timesheet_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('timesheet_rate_versions')->cascadeOnDelete();
            $table->foreignId('rate_type_id')->constrained('timesheet_rate_types')->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
            $table->unique(['version_id', 'rate_type_id', 'grade_id'], 'timesheet_rates_unique');
        });

        $now = now();
        $versionId = DB::table('timesheet_rate_versions')->insertGetId([
            'effective_from' => '2026-01-01',
            'note'           => 'Initial version, from the Excel template',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $gradeIds = DB::table('grades')->whereIn('name', self::GRADE_NAMES)->pluck('id', 'name');

        foreach (self::SEED as $i => [$name, $unit, $selectable, $values]) {
            $typeId = DB::table('timesheet_rate_types')->insertGetId([
                'name' => $name, 'unit' => $unit, 'is_selectable' => $selectable,
                'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (self::GRADE_NAMES as $g => $gradeName) {
                if (!isset($gradeIds[$gradeName])) {
                    continue;
                }
                DB::table('timesheet_rates')->insert([
                    'version_id' => $versionId, 'rate_type_id' => $typeId, 'grade_id' => $gradeIds[$gradeName],
                    'amount' => $values[$g], 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_rates');
        Schema::dropIfExists('timesheet_rate_versions');
        Schema::dropIfExists('timesheet_rate_types');
    }
};
