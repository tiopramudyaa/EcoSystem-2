<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeeReportDetailSheet extends StringValueBinder implements
    FromCollection,
    WithCustomValueBinder,
    WithHeadings,
    WithStrictNullComparison,
    WithStyles,
    WithTitle
{
    public function __construct(
        private readonly string $name,
        private readonly array $columns,
        private readonly Collection $rows,
    ) {
        $this->setNullConversion(false)->setNumericConversion(false);
    }

    public function title(): string
    {
        return $this->name;
    }

    public function headings(): array
    {
        return $this->columns;
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $last = Coordinate::stringFromColumnIndex(count($this->columns));
        $sheet->freezePane('C2');
        $sheet->setAutoFilter("A1:{$last}".$sheet->getHighestDataRow());
        $sheet->getDefaultColumnDimension()->setWidth(22);
        $sheet->getColumnDimension('A')->setWidth(14);
        $sheet->getColumnDimension('B')->setWidth(34);

        return [1 => ['font' => ['bold' => true]]];
    }
}
