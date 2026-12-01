<?php

namespace App\Exports;

use App\Services\EmployeeReport;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EmployeeReportExport extends StringValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle, WithMultipleSheets
{
    public function __construct(
        private readonly array $columns,
        private readonly Collection $rows,
        private readonly array $filters,
        private readonly array $details = [],
    ) {}

    public function sheets(): array
    {
        $sheets = [$this];
        foreach ($this->details as $title => [$columns, $rows]) {
            $sheets[] = new EmployeeReportDetailSheet($title, $columns, $rows);
        }

        return $sheets;
    }

    public function headings(): array
    {
        $scope = EmployeeReport::SCOPES[$this->filters['scope']];
        $parts = [$scope];
        if (isset($this->filters['month'])) {
            $parts[] = 'Bulan bergabung '.$this->filters['month'];
        }
        foreach ([
            ['Tanggal bergabung', 'start_date', 'end_date'],
            ['Masa kerja', 'period_start', 'period_end'],
        ] as [$label, $from, $to]) {
            if (isset($this->filters[$from]) || isset($this->filters[$to])) {
                $parts[] = $label.' '.($this->filters[$from] ?? 'awal').' s/d '.($this->filters[$to] ?? 'akhir');
            }
        }

        return [['Laporan Karyawan'], [implode(' · ', $parts)], [], array_values($this->columns)];
    }

    public function collection(): Collection
    {
        return $this->rows->map(fn ($row) => array_values(array_intersect_key($row, $this->columns)));
    }

    public function title(): string
    {
        return 'Laporan Karyawan';
    }

    public function styles(Worksheet $sheet): array
    {
        $last = Coordinate::stringFromColumnIndex(count($this->columns));
        $sheet->mergeCells("A1:{$last}1");
        $sheet->mergeCells("A2:{$last}2");
        $sheet->freezePane('A5');
        $sheet->setAutoFilter("A4:{$last}".$sheet->getHighestDataRow());
        foreach (array_keys($this->columns) as $index => $key) {
            $width = match ($key) {
                'number' => 7,
                'name', 'organization', 'birth', 'personal_email', 'work_email', 'departure_reason' => 30,
                'address' => 48,
                default => 22,
            };
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        return [1 => ['font' => ['bold' => true, 'size' => 14]], 4 => ['font' => ['bold' => true]]];
    }
}
