<?php

namespace Tests\Unit;

use App\Exports\TimesheetSupportFormExport;
use App\Services\TimesheetSupportFormService;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

class TimesheetSupportFormTest extends TestCase
{
    private function form(int $entries, string $activity = 'Analisa error posting dokumen dan koreksi konfigurasi akun'): array
    {
        $rows = [];
        for ($i = 0; $i < $entries; $i++) {
            $rows[] = [
                'id' => $i + 1, 'date' => '2026-10-21', 'label' => '21.10.2026', 'from' => '08:00', 'to' => '12:00', 'total' => '4.0',
                'ticket' => 'TSSUP-0001', 'customer' => 'PT Contoh Support Nusantara', 'io' => 'IO-SUP-2601', 'presence' => 'Onsite',
                'activity' => $activity, 'status' => 'approved', 'over' => [],
            ];
        }

        return [
            'employee_id' => 1, 'year' => 2026, 'month' => 11,
            'header' => ['eci' => 'K21001', 'name' => 'Budi Santoso', 'role' => 'SAP Consultant', 'period' => '21 Oct 2026 - 20 Nov 2026', 'pm' => 'Antonius Cahyadi Sutanto'],
            'form_number' => null, 'rows' => $rows, 'total_days' => $entries, 'total_hours' => number_format($entries * 4, 1),
            'prepared_by' => 'Budi Santoso', 'prepared_title' => 'SAP Consultant', 'approved_by' => 'Antonius Cahyadi Sutanto', 'approved_title' => 'Support Manager',
            'signatures' => ['prepared' => ['file' => null], 'approved' => ['file' => null]],
        ];
    }

    private function sheet(array $form)
    {
        $file = tempnam(sys_get_temp_dir(), 'tss') . '.xlsx';
        file_put_contents($file, Excel::raw(new TimesheetSupportFormExport($form), \Maatwebsite\Excel\Excel::XLSX));
        try {
            return IOFactory::load($file)->getActiveSheet();
        } finally {
            @unlink($file);
        }
    }

    private function pdfPages(array $form): int
    {
        return (int) TimesheetSupportFormService::pdf($form)->getDomPDF()->getCanvas()->get_page_count();
    }

    public function test_form_number_format_has_two_digits_and_the_period_year(): void
    {
        $this->assertSame('TS-04/2026', TimesheetSupportFormService::formatNumber('TS-', 4, 2026));
        $this->assertSame('TS-12/2026', TimesheetSupportFormService::formatNumber('TS-', 12, 2026));
        $this->assertSame('TS-123/2027', TimesheetSupportFormService::formatNumber('TS-', 123, 2027));
        $this->assertSame('FORM07/2026', TimesheetSupportFormService::formatNumber('FORM', 7, 2026));
    }

    public function test_default_limits_sit_inside_their_allowed_range(): void
    {
        foreach (TimesheetSupportFormService::LIMIT_RANGE as $k => [$min, $max]) {
            $this->assertGreaterThanOrEqual($min, TimesheetSupportFormService::DEFAULTS[$k]);
            $this->assertLessThanOrEqual($max, TimesheetSupportFormService::DEFAULTS[$k]);
        }
    }

    public function test_excel_is_a4_portrait_with_project_margins_and_repeating_header(): void
    {
        $ws = $this->sheet($this->form(5));
        $this->assertSame(PageSetup::PAPERSIZE_A4, $ws->getPageSetup()->getPaperSize());
        $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $ws->getPageSetup()->getOrientation());
        $this->assertSame(1, $ws->getPageSetup()->getFitToWidth());
        $this->assertSame(0, $ws->getPageSetup()->getFitToHeight());
        $m = $ws->getPageMargins();
        $this->assertEqualsWithDelta([0.75, 0.75, 0.25, 0.25], [$m->getLeft(), $m->getRight(), $m->getTop(), $m->getBottom()], 0.001);
        $this->assertSame('$8:$9', $ws->getPageSetup()->getRowsToRepeatAtTop() ? '$' . implode(':$', $ws->getPageSetup()->getRowsToRepeatAtTop()) : '');
        $this->assertSame('Timesheet Tiket - Internal EC', $ws->getCell('A1')->getValue());
    }

    public function test_excel_has_one_row_per_entry_and_the_tail_moves_down(): void
    {
        $few = $this->sheet($this->form(3));
        $many = $this->sheet($this->form(40));
        $this->assertSame('TSSUP-0001', $few->getCell('E12')->getValue());
        $this->assertNull($few->getCell('E13')->getValue());
        $this->assertSame('Total Days & Hours', $few->getCell('A13')->getValue());
        $this->assertSame('TSSUP-0001', $many->getCell('E49')->getValue());
        $this->assertSame('Total Days & Hours', $many->getCell('A50')->getValue());
    }

    public function test_excel_never_turns_user_text_into_a_formula_and_keeps_it_whole(): void
    {
        $long = '=SUM(1+1) ' . str_repeat('kalimat panjang ', 40);
        $ws = $this->sheet($this->form(1, $long));
        $this->assertSame($long, $ws->getCell('I10')->getValue());
        $this->assertSame('s', $ws->getCell('I10')->getDataType());
        // Teks panjang membuat baris lebih tinggi, bukan terpotong.
        $this->assertGreaterThan(40, $ws->getRowDimension(10)->getRowHeight());
    }

    public function test_pdf_is_one_page_for_a_short_form_and_grows_for_a_long_one(): void
    {
        $this->assertSame(1, $this->pdfPages($this->form(5)));
        $this->assertGreaterThan(1, $this->pdfPages($this->form(70)));
        $this->assertSame(1, $this->pdfPages($this->form(0)));
    }
}
