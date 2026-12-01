<?php

namespace App\Support\DataTransfer;

use Closure;
use Illuminate\Http\Request;

/**
 * Definisi satu tabel yang dapat diekspor (dan, bila `import` diisi, diimpor).
 *
 * Kolom: ['key', 'label', 'get' => fn($record), 'format' => text|int|money,
 *         'required', 'hint', 'example', 'parse' => fn($raw), 'rules' => [...]].
 * Bagian `parse` dan `rules` hanya dipakai saat impor.
 * `omit_if_empty` => true: kolom opsional yang kosong / 0 di SEMUA baris tidak
 * ikut diekspor (template impor tetap lengkap).
 */
class Dataset
{
    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @param  array<string, mixed>|null  $import  ['permission' => [slug, action], 'key' => kolom, 'find' => fn, 'save' => fn, 'check' => fn?]
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $viewSlug,
        public array $columns,
        public Closure $query,
        public ?array $import = null,
        /** Optional form-like sheet layout (export / import template / normalize), instead of one flat table. */
        public ?object $layout = null,
        /** Leading identifier columns that stay visible while the exported sheet is scrolled sideways. */
        public int $freezeColumns = 0,
    ) {
    }

    public function importable(): bool
    {
        return $this->import !== null;
    }

    /** @return array<string> */
    public function headings(): array
    {
        return array_column($this->columns, 'label');
    }

    /**
     * Dropdown options per column index: a column's own `choices`, or Yes/No for a column whose hint says so.
     *
     * @return array<int, array<int, string>>
     */
    public function choices(): array
    {
        $choices = [];

        foreach (array_values($this->columns) as $i => $column) {
            $list = $column['choices'] ?? (str_starts_with((string) ($column['hint'] ?? ''), 'Yes/No') ? ['Yes', 'No'] : null);

            if ($list) {
                $choices[$i] = array_values($list);
            }
        }

        return $choices;
    }

    /** @return array<int, string> */
    public function formats(): array
    {
        $formats = [];

        foreach (array_values($this->columns) as $i => $column) {
            $formats[$i] = $column['format'] ?? 'text';
        }

        return $formats;
    }

    /**
     * The dataset as it should be exported for these rows: without the `omit_if_empty` columns that no row
     * uses. With no rows at all every column is kept, so an empty export still shows the full layout.
     *
     * @param  array<int, array<mixed>>  $rows  as returned by rows()
     * @return array{0: self, 1: array<int, array<mixed>>}
     */
    public function withoutUnusedColumns(array $rows): array
    {
        if ($rows === []) {
            return [$this, $rows];
        }

        $columns = array_values($this->columns);
        $isUsed = fn ($v) => $v !== null && $v !== '' && !(is_numeric($v) && (float) $v === 0.0);
        $keep = array_values(array_filter(
            array_keys($columns),
            fn (int $i) => empty($columns[$i]['omit_if_empty']) || array_filter(array_column($rows, $i), $isUsed) !== []
        ));

        $trimmed = clone $this;
        $trimmed->columns = array_map(fn (int $i) => $columns[$i], $keep);

        return [$trimmed, array_map(fn (array $row) => array_map(fn (int $i) => $row[$i], $keep), $rows)];
    }

    /** @return array<int, array<mixed>> */
    public function rows(Request $request): array
    {
        $rows = [];

        foreach (($this->query)($request) as $record) {
            $rows[] = array_map(fn ($column) => ($column['get'])($record), $this->columns);
        }

        return $rows;
    }

    public function filename(): string
    {
        return str_replace('.', '_', $this->key) . '_' . now()->format('Ymd_His') . '.xlsx';
    }
}
