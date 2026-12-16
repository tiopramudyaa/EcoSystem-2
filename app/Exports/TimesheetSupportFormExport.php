<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Form "Timesheet Tiket - Internal EC": satu sheet A4 portrait, satu baris per entri.
 * Jumlah baris mengikuti isi (bisa lebih dari satu halaman); judul kolom diulang di tiap
 * halaman, tanda tangan di halaman terakhir. Margin sama dengan form Project
 * (kiri dan kanan 0,75 inci, atas dan bawah 0,25 inci). Teks tidak pernah dipotong:
 * kolom membungkus teks dan tinggi baris mengikuti jumlah barisnya.
 */
class TimesheetSupportFormExport implements FromArray, WithEvents, WithTitle, WithColumnWidths
{
    private const HEAD = 'C3D3FB';
    private const LINE = '8A96AD';

    /** Lebar kolom A sampai I (satuan Excel). Perkiraan huruf per baris = lebar x 1,15 (dibuat hemat agar teks tidak terpotong). */
    private const WIDTHS = ['A' => 10, 'B' => 6, 'C' => 6, 'D' => 6, 'E' => 12, 'F' => 24, 'G' => 13, 'H' => 9, 'I' => 36];

    public function __construct(private array $form)
    {
    }

    public function title(): string
    {
        return 'Timesheet Support';
    }

    public function array(): array
    {
        return [];
    }

    public function columnWidths(): array
    {
        return self::WIDTHS;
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

        // Kop: logo dan judul di satu pita abu-abu, sama dengan form Project
        $ws->mergeCells('A1:E1');
        $number = $f['form_number'] ?? null;
        $ws->mergeCells($number ? 'F1:H1' : 'F1:I1');
        $ws->setCellValue('F1', 'Timesheet Tiket - Internal EC');
        $this->fill($ws, 'A1:I1', 'ECECEC');
        $ws->getStyle('F1')->getFont()->setSize($number ? 15 : 17)->setBold(true);
        $ws->getStyle('F1')->getAlignment()->setIndent(1)->setVertical(Alignment::VERTICAL_CENTER);
        if ($number) {
            $this->text($ws, 'I1', 'No. ' . $number);
            $ws->getStyle('I1')->getFont()->setSize(8)->setBold(true)->getColor()->setRGB('444444');
            $ws->getStyle('I1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        }
        $ws->getRowDimension(1)->setRowHeight(42);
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

        // Personal data
        $ws->mergeCells('A2:I2');
        $ws->setCellValue('A2', 'PERSONAL DATA');
        $this->fill($ws, 'A2:I2', self::HEAD);
        $ws->getStyle('A2:I2')->getFont()->setBold(true);
        $ws->getStyle('A2:I2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $blocks = [
            3 => [['A', 'C', 'ECLECTIC ID', $h['eci']], ['D', 'F', 'PERSONAL NAME', $h['name']], ['G', 'H', 'ROLE', $h['role']], ['I', 'I', 'TIMESHEET PERIOD', $h['period']]],
            5 => [['A', 'I', 'SAP PROJECT MANAGER / COORDINATOR', $h['pm']]],
        ];
        foreach ($blocks as $r => $cells) {
            foreach ($cells as [$from, $to, $label, $value]) {
                if ($from !== $to) {
                    $ws->mergeCells("{$from}{$r}:{$to}{$r}");
                    $ws->mergeCells("{$from}" . ($r + 1) . ":{$to}" . ($r + 1));
                }
                $ws->setCellValue("{$from}{$r}", $label);
                $this->text($ws, "{$from}" . ($r + 1), $value);
            }
            $ws->getStyle("A{$r}:I{$r}")->getFont()->setSize(6.5)->getColor()->setRGB('444444');
            $ws->getRowDimension($r)->setRowHeight(10);
            $ws->getRowDimension($r + 1)->setRowHeight(18);
            $ws->getStyle('A' . ($r + 1) . ':I' . ($r + 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        }
        $this->box($ws, 'A2:I6');

        // Judul tabel (baris 8 dan 9), diulang di setiap halaman cetak
        $ws->mergeCells('A8:A9');
        $ws->setCellValue('A8', 'Date');
        $ws->mergeCells('B8:D8');
        $ws->setCellValue('B8', 'Time');
        $ws->mergeCells('E8:G8');
        $ws->setCellValue('E8', 'Support / Ticket');
        $ws->mergeCells('H8:H9');
        $ws->setCellValue('H8', "Presence\n(Onsite/Remote)");
        $ws->mergeCells('I8:I9');
        $ws->setCellValue('I8', "Activity Description\n(Define Activity / Deliverable)");
        foreach (['B9' => 'From', 'C9' => 'To', 'D9' => 'Total', 'E9' => 'ID Ticket', 'F9' => 'Customer', 'G9' => 'IO Number'] as $c => $v) {
            $ws->setCellValue($c, $v);
        }
        $this->fill($ws, 'A8:I9', self::HEAD);
        $ws->getStyle('A8:I9')->getFont()->setBold(true);
        $ws->getStyle('A8:I9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getRowDimension(8)->setRowHeight(18);
        $ws->getRowDimension(9)->setRowHeight(26);

        // Baris entri: satu per entri, tinggi mengikuti jumlah baris teks terpanjang
        $first = 10;
        $r = $first;
        foreach ($f['rows'] as $row) {
            foreach (['A' => $row['label'], 'B' => $row['from'], 'C' => $row['to'], 'D' => $row['total'], 'E' => $row['ticket'], 'F' => $row['customer'], 'G' => $row['io'], 'H' => $row['presence'], 'I' => $row['activity']] as $col => $val) {
                $ws->setCellValueExplicit("{$col}{$r}", (string) $val, DataType::TYPE_STRING);
            }
            $lines = max(1, $this->lines($row['ticket'], 'E'), $this->lines($row['customer'], 'F'), $this->lines($row['io'], 'G'), $this->lines($row['activity'], 'I'));
            $ws->getRowDimension($r)->setRowHeight(max(16, 5 + $lines * 9.4));
            $r++;
        }
        $last = $r - 1;
        if ($last >= $first) {
            $body = "A{$first}:I{$last}";
            $ws->getStyle($body)->getFont()->setSize(7);
            $ws->getStyle($body)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $ws->getStyle("A{$first}:D{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle("H{$first}:H{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->box($ws, "A8:I{$last}");
        } else {
            $last = 9; // tanpa entri: hanya judul tabel
            $this->box($ws, 'A8:I9');
        }

        // Total
        $t = $last + 1;
        $ws->mergeCells("A{$t}:E{$t}");
        $ws->setCellValue("A{$t}", 'Total Days & Hours');
        $ws->mergeCells("F{$t}:I{$t}");
        $ws->setCellValue("F{$t}", $f['total_days'] . ' Days / ' . $f['total_hours'] . ' Hours');
        $ws->getStyle("A{$t}:I{$t}")->getFont()->setBold(true);
        $this->box($ws, "A{$t}:I{$t}");
        $ws->getRowDimension($t)->setRowHeight(15);

        // Tanda tangan (di halaman terakhir)
        $p = $t + 2;
        $ws->mergeCells("A{$p}:E{$p}");
        $ws->setCellValue("A{$p}", 'Prepared By');
        $ws->mergeCells("F{$p}:I{$p}");
        $ws->setCellValue("F{$p}", 'Approved By');
        $n = $p + 4;
        $ws->mergeCells("A{$n}:E{$n}");
        $this->text($ws, "A{$n}", $f['prepared_by']);
        $ws->mergeCells("F{$n}:I{$n}");
        $this->text($ws, "F{$n}", $f['approved_by']);
        $ws->getStyle("A{$n}:I{$n}")->getFont()->setBold(true)->setUnderline(true);
        $ws->getStyle("A{$n}:I{$n}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_BOTTOM);
        if (max(mb_strlen($f['prepared_by']), mb_strlen($f['approved_by'])) > 40) {
            $ws->getRowDimension($n)->setRowHeight(24);
        }
        $j = $n + 1;
        $ws->mergeCells("A{$j}:E{$j}");
        $this->text($ws, "A{$j}", $f['prepared_title'] ?? '');
        $ws->mergeCells("F{$j}:I{$j}");
        $this->text($ws, "F{$j}", $f['approved_title'] ?? '');
        for ($x = $p + 1; $x < $n; $x++) {
            $ws->getRowDimension($x)->setRowHeight(11);
        }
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

        // Watermark di header cetak, tampil di belakang sel saat dicetak atau Page Layout.
        $mark = public_path('images/timesheet_watermark.png');
        if (is_file($mark)) {
            $w = new \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooterDrawing();
            $w->setName('Watermark');
            $w->setPath($mark);
            $w->setHeight(500);
            $ws->getHeaderFooter()->addImage($w, \PhpOffice\PhpSpreadsheet\Worksheet\HeaderFooter::IMAGE_HEADER_CENTER);
            $ws->getHeaderFooter()->setOddHeader('&C&G');
        }
        $ws->getHeaderFooter()->setOddFooter('&R&"Arial,Regular"&7Page &P of &N');

        // Cetak: A4 portrait, lebar satu halaman, tinggi mengikuti isi; judul tabel diulang
        $ws->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0)->setPrintArea("A1:I{$j}")
            ->setRowsToRepeatAtTopByStartAndEnd(8, 9);
        $ws->getPageMargins()->setTop(0.25)->setBottom(0.25)->setLeft(0.75)->setRight(0.75)->setHeader(0.1)->setFooter(0.05);
        $ws->getPageSetup()->setHorizontalCentered(true);
        $ws->setShowGridlines(false);
    }

    /** Perkiraan jumlah baris teks dalam kolom (membungkus di batas kata). */
    private function lines(string $text, string $col): int
    {
        $per = max(5, (int) floor(self::WIDTHS[$col] * 1.15));
        $n = 0;
        $cur = 0;
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $len = mb_strlen($word);
            if ($cur === 0) {
                $cur = $len;
            } elseif ($cur + 1 + $len <= $per) {
                $cur += 1 + $len;
            } else {
                $n++;
                $cur = $len;
            }
            while ($cur > $per) {
                $n++;
                $cur -= $per;
            }
        }

        return $n + ($cur > 0 ? 1 : 0);
    }

    /** Teks pengguna selalu ditulis sebagai string agar tidak dibaca sebagai rumus. */
    private function text($ws, string $cell, ?string $value): void
    {
        $ws->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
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
