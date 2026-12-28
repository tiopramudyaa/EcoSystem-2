<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kapan pemohon terakhir diingatkan mengisi timesheet, supaya pengingat yang sama tidak terkirim dua kali. */
return new class extends Migration
{
    private const TABLES = ['period_late_exception_requests', 'timesheet_backdate_requests'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (!Schema::hasColumn($name, 'fill_reminded_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->timestamp('fill_reminded_at')->nullable()->after('expires_at'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'fill_reminded_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('fill_reminded_at'));
            }
        }
    }
};
