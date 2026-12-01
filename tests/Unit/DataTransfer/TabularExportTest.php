<?php

namespace Tests\Unit\DataTransfer;

use App\Exports\Tabular\TabularExport;
use App\Support\DataTransfer\Dataset;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * The shared Excel export must not leave holes in a report: a 0 is a value and is written, an optional column
 * nobody uses is left out, and amounts fit their column. The .xlsx is really generated and read back.
 */
class TabularExportTest extends TestCase
{
    private function dataset(): Dataset
    {
        return new Dataset('demo.offers', 'Offering Letters', 'demo', [
            ['key' => 'name', 'label' => 'Candidate Name'],
            ['key' => 'base', 'label' => 'Gaji Pokok', 'format' => 'money'],
            ['key' => 'meal', 'label' => 'Uang Makan', 'format' => 'money', 'omit_if_empty' => true],
            ['key' => 'transport', 'label' => 'Tunjangan Transport', 'format' => 'money', 'omit_if_empty' => true],
            ['key' => 'notes', 'label' => 'Notes'],
        ], fn () => []);
    }

    private function sheet(TabularExport $export): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, Excel::raw($export, ExcelFormat::XLSX));

        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            @unlink($path);
        }
    }

    public function test_an_optional_column_no_row_uses_is_left_out_and_the_others_stay_aligned(): void
    {
        [$table, $rows] = $this->dataset()->withoutUnusedColumns([
            ['Budi', 5000000.0, 0.0, 50000.0, ''],
            ['Sari', 4000000.0, 0.0, 0.0, ''],
        ]);

        $this->assertSame(['Candidate Name', 'Gaji Pokok', 'Tunjangan Transport', 'Notes'], $table->headings());
        $this->assertSame([['Budi', 5000000.0, 50000.0, ''], ['Sari', 4000000.0, 0.0, '']], $rows);
        $this->assertSame([0 => 'text', 1 => 'money', 2 => 'money', 3 => 'text'], $table->formats());
    }

    public function test_a_required_column_stays_even_when_empty(): void
    {
        [$table] = $this->dataset()->withoutUnusedColumns([['Budi', 0.0, 0.0, 0.0, null]]);

        $this->assertSame(['Candidate Name', 'Gaji Pokok', 'Notes'], $table->headings());
    }

    public function test_with_no_rows_the_full_layout_is_kept(): void
    {
        [$table, $rows] = $this->dataset()->withoutUnusedColumns([]);

        $this->assertCount(5, $table->headings());
        $this->assertSame([], $rows);
    }

    public function test_the_original_dataset_is_not_changed(): void
    {
        $dataset = $this->dataset();
        $dataset->withoutUnusedColumns([['Budi', 1.0, 0.0, 0.0, '']]);

        $this->assertCount(5, $dataset->headings());
    }

    public function test_zero_is_written_to_its_cell_and_null_stays_blank(): void
    {
        $sheet = $this->sheet(new TabularExport('Demo', 'Demo', ['Name', 'Count', 'Note'], [['Budi', 0, null]], [1 => 'int']));

        $this->assertSame(0, (int) $sheet->getCell('B5')->getValue());
        $this->assertNotNull($sheet->getCell('B5')->getValue());
        $this->assertNull($sheet->getCell('C5')->getValue());
    }

    public function test_a_zero_amount_shows_as_a_dash_and_a_large_amount_fits_its_column(): void
    {
        $sheet = $this->sheet(new TabularExport('Demo', 'Demo', ['A', 'B'], [[0.0, 125000000.0]], [0 => 'money', 1 => 'money']));

        $this->assertSame('-', trim($sheet->getCell('A5')->getFormattedValue()));
        $this->assertSame('125,000,000.00', trim($sheet->getCell('B5')->getFormattedValue()));
        $this->assertGreaterThanOrEqual(strlen('125,000,000.00') + 2, $sheet->getColumnDimension('B')->getWidth());
    }

    public function test_identifier_columns_are_frozen_and_the_title_is_then_not_merged(): void
    {
        $headings = ['A', 'B', 'C', 'D', 'E', 'F'];

        $frozen = $this->sheet(new TabularExport('Demo', 'Demo', $headings, [], freezeColumns: 4));
        $this->assertSame('E5', $frozen->getFreezePane());
        $this->assertSame([], $frozen->getMergeCells());

        $plain = $this->sheet(new TabularExport('Demo', 'Demo', $headings, []));
        $this->assertSame('A5', $plain->getFreezePane());
        $this->assertCount(2, $plain->getMergeCells());
    }
}
