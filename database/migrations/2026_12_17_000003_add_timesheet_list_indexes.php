<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks untuk daftar timesheet (filter pegawai, status, project, periode).
 * Dibuat dalam satu perubahan tabel. Dilewati bila kolomnya tidak ada, bertipe teks panjang/biner/json (tidak layak diindeks),
 * atau sudah ada indeks lain (nama apa pun) yang diawali kolom yang sama persis.
 */
return new class extends Migration
{
    private const TABLE = 'timesheets';

    /** nama indeks => kolom */
    private const INDEXES = [
        'ts_list_employee_date_idx' => ['employee_id', 'date'],
        'ts_list_status_date_idx'   => ['status', 'date'],
        'ts_list_project_idx'       => ['delivery_projects_id'],
        'ts_list_period_idx'        => ['period_year', 'period_month'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $existing = array_map(fn ($i) => array_map('strtolower', $i['columns'] ?? []), Schema::getIndexes(self::TABLE));
        $types    = [];
        foreach (Schema::getColumns(self::TABLE) as $column) {
            $types[strtolower($column['name'])] = strtolower((string) ($column['type_name'] ?? $column['type'] ?? ''));
        }

        $toCreate = [];
        foreach (self::INDEXES as $name => $columns) {
            if (!$this->indexable($columns, $types) || $this->covered($columns, $existing)) {
                continue;
            }
            $toCreate[$name] = $columns;
        }

        if (!$toCreate) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($toCreate) {
            foreach ($toCreate as $name => $columns) {
                $table->index($columns, $name);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $present = array_filter(array_keys(self::INDEXES), fn ($name) => Schema::hasIndex(self::TABLE, $name));
        if (!$present) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($present) {
            foreach ($present as $name) {
                $table->dropIndex($name);
            }
        });
    }

    /** @param string[] $columns @param array<string,string> $types */
    private function indexable(array $columns, array $types): bool
    {
        foreach ($columns as $column) {
            $type = $types[strtolower($column)] ?? null;
            if ($type === null || preg_match('/text|blob|json|geometry/', $type)) {
                return false;
            }
        }

        return true;
    }

    /** Indeks yang ada menutup $columns bila kolom awalnya sama urut (mis. indeks (a,b,c) menutup (a,b)). */
    private function covered(array $columns, array $existing): bool
    {
        $wanted = array_map('strtolower', $columns);
        foreach ($existing as $have) {
            if (array_slice($have, 0, count($wanted)) === $wanted) {
                return true;
            }
        }

        return false;
    }
};
