<?php

namespace App\Exports;

use App\Services\TimesheetFormService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Form "Timesheet Project - Internal EC": 1 sheet, A4 portrait, selalu 1 halaman
 * (fit to 1x1, 31 baris bertinggi tetap, teks dipotong sesuai batas karakter).
 */
class TimesheetProjectFormExport implements FromArray, WithEvents, WithTitle, WithColumnWidths
{
    private const HEAD  = 'C3D3FB';
    private const OFF   = 'F7DEDE';
    private const LINE  = '8A96AD';

    public function __construct(private array $form)
    {
    }

    public function title(): string
    {
        return 'Timesheet';
    }

    public function array(): array
    {
        return [];
    }

    public function columnWidths(): array
    {
        return ['A' => 10.5, 'B' => 6.5, 'C' => 6.5, 'D' => 6.5, 'E' => 11, 'F' => 23, 'G' => 54];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->draw($e->sheet->getDelegate())];
    }

    private function draw($ws): void
    {
        $f = $this->form;
        $h = $f['header'];
        $ws->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(8);

        // Kop: logo dan judul di satu pita abu-abu
        $ws->mergeCells('A1:E1');
        $ws->mergeCells('F1:G1');
        $ws->setCellValue('F1', 'Timesheet Project - Internal EC');
        $this->fill($ws, 'A1:G1', 'ECECEC');
        $ws->getStyle('F1')->getFont()->setSize(18)->setBold(true);
        $ws->getStyle('F1')->getAlignment()->setIndent(1)->setVertical(Alignment::VERTICAL_CENTER);
        $ws->getRowDimension(1)->setRowHeight(39);
        $logo = public_path('images/eclectic_logo_kop.png');
        if (is_file($logo)) {
            $d = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $d->setPath($logo);
            $d->setWidth(180);
            $d->setCoordinates('A1');
            $d->setOffsetX(56);
            $d->setOffsetY((int) max(0, (52 - $d->getHeight()) / 2));
            $d->setWorksheet($ws);
        }

        // Blok data
        $ws->mergeCells('A2:F2');
        $ws->setCellValue('A2', 'PERSONAL DATA');
        $ws->setCellValue('G2', 'PROJECT DATA');
        $this->fill($ws, 'A2:G2', self::HEAD);
        $ws->getStyle('A2:G2')->getFont()->setBold(true);
        $ws->getStyle('A2:G2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $blocks = [
            [3, ['ECLECTIC ID', $h['eci']], ['PERSONAL NAME', $h['name']], ['PROJECT ID & DESCRIPTION', $h['project']]],
            [5, ['SAP MODULE', $h['module']], ['SAP PROJECT ROLE', $h['role']], ['CUSTOMER', $h['customer']]],
            [7, ['TIMESHEET PERIOD', $h['period']], ['IO NUMBER', $h['io']], ['SAP PROJECT MANAGER / COORDINATOR', $h['pm']]],
        ];
        foreach ($blocks as [$r, $a, $b, $c]) {
            $ws->mergeCells("A{$r}:D{$r}");
            $ws->mergeCells('A' . ($r + 1) . ':D' . ($r + 1));
            $ws->mergeCells("E{$r}:F{$r}");
            $ws->mergeCells('E' . ($r + 1) . ':F' . ($r + 1));
            $ws->setCellValue("A{$r}", $a[0]);
            $this->text($ws, 'A' . ($r + 1), $a[1]);
            $ws->setCellValue("E{$r}", $b[0]);
            $this->text($ws, 'E' . ($r + 1), $b[1]);
            $ws->setCellValue("G{$r}", $c[0]);
            $this->text($ws, 'G' . ($r + 1), $c[1]);
            $ws->getStyle("A{$r}:G{$r}")->getFont()->setSize(6.5)->getColor()->setRGB('444444');
            $ws->getRowDimension($r)->setRowHeight(10);
            $ws->getRowDimension($r + 1)->setRowHeight(13);
        }
        // Tidak ada yang dipotong: ukuran huruf dan bungkus baris mengikuti hitungan PDF.
        $print = TimesheetFormService::forPdf($f);
        $cells = ['eci' => 'A4', 'name' => 'E4', 'project' => 'G4', 'module' => 'A6', 'role' => 'E6', 'customer' => 'G6', 'period' => 'A8', 'io' => 'E8', 'pm' => 'G8'];
        foreach ($cells as $k => $c) {
            $t = $print['header'][$k . '_fit'];
            if (count($t['lines']) > 1 || $t['size'] < 8.5) {
                $ws->getStyle($c)->getFont()->setSize($t['size']);
                $ws->getStyle($c)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
                $ws->getRowDimension((int) substr($c, 1))->setRowHeight(22);
            }
        }
        $this->box($ws, 'A2:G8');

        // Header tabel (baris 10-11)
        $ws->setCellValue('A10', 'Date');
        $ws->mergeCells('A10:A11');
        $ws->mergeCells('B10:D10');
        $ws->setCellValue('B10', 'Time');
        $ws->mergeCells('E10:F10');
        $ws->setCellValue('E10', 'Work Presence');
        $ws->mergeCells('G10:G11');
        $ws->setCellValue('G10', "Activity Description\n(Define Activity / RICEF ID / Deliverable)");
        foreach (['B11' => 'From', 'C11' => 'To', 'D11' => 'Total', 'E11' => 'Presence', 'F11' => 'Location'] as $c => $v) {
            $ws->setCellValue($c, $v);
        }
        $this->fill($ws, 'A10:G11', self::HEAD);
        $ws->getStyle('A10:G11')->getFont()->setBold(true);
        $ws->getStyle('A10:G11')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getRowDimension(10)->setRowHeight(14);
        $ws->getRowDimension(11)->setRowHeight(22);

        // Baris harian: selalu 31 baris supaya tinggi halaman tetap
        $first = 12;
        $rows = $f['rows'];
        for ($i = 0; $i < TimesheetFormService::ROWS; $i++) {
            $r = $first + $i;
            $row = $rows[$i] ?? null;
            if ($row) {
                $ws->setCellValueExplicit("A{$r}", $row['label'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("B{$r}", $row['from'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("C{$r}", $row['to'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("D{$r}", $row['total'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("E{$r}", $row['presence'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("F{$r}", $row['location'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $ws->setCellValueExplicit("G{$r}", $row['activity'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                if ($row['off']) {
                    $this->fill($ws, "A{$r}:G{$r}", self::OFF);
                    $ws->getStyle("A{$r}")->getFont()->getColor()->setRGB('9B1C4A');
                }
            }
            $ws->getRowDimension($r)->setRowHeight(17.6);
        }
        $last = $first + TimesheetFormService::ROWS - 1;
        $body = "A{$first}:G{$last}";
        $ws->getStyle($body)->getFont()->setSize(6.5);
        $ws->getStyle($body)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $ws->getStyle("F{$first}:G{$last}")->getAlignment()->setWrapText(true);
        // Pilihan "One line": satu baris, hurufnya yang mengecil (isi tetap lengkap).
        foreach (['F' => 'location', 'G' => 'activity'] as $col => $field) {
            if (($f['layout'][$field] ?? 'auto') === 'one') {
                $ws->getStyle("{$col}{$first}:{$col}{$last}")->getAlignment()->setWrapText(false)->setShrinkToFit(true);
            }
        }
        foreach ($print['rows'] as $i => $p) {
            foreach (['F' => 'location_fit', 'G' => 'activity_fit'] as $col => $key) {
                if (($p[$key]['size'] ?? 6.8) < 6.5) {
                    $ws->getStyle($col . ($first + $i))->getFont()->setSize($p[$key]['size']);
                }
            }
        }
        $ws->getStyle("B{$first}:E{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->box($ws, "A10:G{$last}");

        // Total
        $t = $last + 1;
        $ws->mergeCells("A{$t}:D{$t}");
        $ws->setCellValue("A{$t}", 'Total Days & Hours');
        $ws->mergeCells("E{$t}:G{$t}");
        $ws->setCellValue("E{$t}", $f['total_days'] . ' Days / ' . $f['total_hours'] . ' Hours');
        $ws->getStyle("A{$t}:G{$t}")->getFont()->setBold(true);
        $this->box($ws, "A{$t}:G{$t}");
        $ws->getRowDimension($t)->setRowHeight(15);

        // Tanda tangan
        $p = $t + 2;
        $ws->mergeCells("A{$p}:E{$p}");
        $ws->setCellValue("A{$p}", 'Prepared By');
        $ws->mergeCells("F{$p}:G{$p}");
        $ws->setCellValue("F{$p}", 'Approved By');
        $n = $p + 4;
        $ws->mergeCells("A{$n}:E{$n}");
        $this->text($ws, "A{$n}", $f['prepared_by']);
        $ws->mergeCells("F{$n}:G{$n}");
        $this->text($ws, "F{$n}", $f['approved_by']);
        $ws->getStyle("A{$n}:G{$n}")->getFont()->setBold(true)->setUnderline(true);
        // Nama panjang dibungkus dua baris, supaya hurufnya tidak mengecil sampai sulit dibaca.
        $ws->getStyle("A{$n}:G{$n}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_BOTTOM);
        if (max(mb_strlen($f['prepared_by']), mb_strlen($f['approved_by'])) > 34) {
            $ws->getRowDimension($n)->setRowHeight(24);
        }
        // Jabatan di bawah nama
        $j = $n + 1;
        $ws->mergeCells("A{$j}:E{$j}");
        $this->text($ws, "A{$j}", $f['prepared_title'] ?? '');
        $ws->mergeCells("F{$j}:G{$j}");
        $this->text($ws, "F{$j}", $f['approved_title'] ?? '');
        for ($r = $p + 1; $r < $n; $r++) {
            $ws->getRowDimension($r)->setRowHeight(11);
        }
        // Gambar tanda tangan menumpang di baris kosong, jadi tinggi halaman tidak bertambah.
        foreach (['prepared' => 'A', 'approved' => 'F'] as $role => $col) {
            $file = $f['signatures'][$role]['file'] ?? null;
            if ($file && is_file($file) && ($size = getimagesize($file))) {
                $d = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                $d->setPath($file);
                $d->setResizeProportional(true);
                $d->setHeight((int) min(40, round(170 * $size[1] / $size[0])));
                $d->setCoordinates($col . ($p + 1));
                $d->setWorksheet($ws);
            }
        }

        // Watermark: gambar di header cetak, tampil di belakang sel saat dicetak atau Page Layout.
        $mark = public_path('images/timesheet_watermark.png');
        if (is_file($mark)) {
            $w = new \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooterDrawing();
            $w->setName('Watermark');
            $w->setPath($mark);
            $w->setHeight(820);
            $ws->getHeaderFooter()->addImage($w, \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooter::IMAGE_HEADER_CENTER);
            $ws->getHeaderFooter()->setOddHeader('&C&G');
        }

        // Cetak: A4 portrait, satu halaman
        $ws->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(1)->setPrintArea("A1:G{$j}");
        $ws->getPageMargins()->setTop(0.25)->setBottom(0.25)->setLeft(0.75)->setRight(0.75)->setHeader(0.1)->setFooter(0.1);
        $ws->getPageSetup()->setHorizontalCentered(true);
        $ws->setShowGridlines(false);
    }

    /** Teks pengguna selalu ditulis sebagai string agar tidak dibaca sebagai rumus. */
    private function text($ws, string $cell, ?string $value): void
    {
        $ws->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }

    private function fill($ws, string $range, string $rgb): void
    {
        $ws->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
    }

    private function box($ws, string $range): void
    {
        $ws->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::LINE);
    }
}
