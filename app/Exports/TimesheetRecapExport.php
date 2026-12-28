<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Excel Timesheet Recap, gaya sama dengan export lain (header merah, baris pertama dibekukan).
 * Days, Rate, dan Total ditulis sebagai angka sungguhan supaya bisa dijumlah di Excel;
 * Rate dan Total memakai format uang. Teks tidak pernah dipotong.
 */
class TimesheetRecapExport implements FromArray, ShouldAutoSize, WithHeadings, WithEvents, WithTitle, WithStrictNullComparison
{
    /**
     * @param string[]        $headings     termasuk kolom No di depan
     * @param array<int,array> $rows         tiap baris sudah memuat No di depan
     * @param string          $moneyFormat  format angka Excel untuk Rate dan Total
     * @param float|null      $grandTotal   null = tanpa baris Grand total
     */
    public function __construct(private array $headings, private array $rows, private string $moneyFormat = '#,##0', private ?float $grandTotal = null)
    {
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        $rows = $this->rows;
        if ($this->grandTotal !== null) {
            $line = array_fill(0, count($this->headings), '');
            $line[count($line) - 1] = $this->grandTotal;
            $idx = array_search('Total', $this->headings, true);
            if ($idx !== false) {
                $line = array_fill(0, count($this->headings), '');
                $line[$idx] = $this->grandTotal;
                if ($idx > 0) {
                    $line[$idx - 1] = 'Grand total';
                }
            }
            $rows[] = $line;
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Timesheet Recap';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = $sheet->getHighestColumn();
                $lastRow = count($this->rows) + 1 + ($this->grandTotal !== null ? 1 : 0);

                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFCC0000']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getStyle("A1:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD1D5DB');
                $sheet->freezePane('A2');

                foreach ($this->headings as $i => $h) {
                    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                    $body = "{$col}2:{$col}{$lastRow}";
                    if ($h === 'Rate' || $h === 'Total') {
                        $sheet->getStyle($body)->getNumberFormat()->setFormatCode($this->moneyFormat);
                        $sheet->getStyle($body)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    } elseif ($h === 'Days' || $h === 'No') {
                        $sheet->getStyle($body)->getAlignment()->setHorizontal($h === 'No' ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_RIGHT);
                    }
                }
                if ($this->grandTotal !== null) {
                    $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF3F4F6');
                }
            },
        ];
    }
}
