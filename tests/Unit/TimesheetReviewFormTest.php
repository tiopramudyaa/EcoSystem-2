<?php

namespace Tests\Unit;

use App\Exports\TimesheetProjectFormExport;
use App\Services\TimesheetFormService;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

class TimesheetReviewFormTest extends TestCase
{
    /** Form dengan data terburuk: 31 hari, semua teks sepanjang batas, huruf lebar. */
    private function worstCaseForm(int $days = 31, bool $overLimit = false): array
    {
        $act = $overLimit ? 1000 : TimesheetFormService::DEFAULTS['limit_activity'];
        $loc = $overLimit ? 200 : TimesheetFormService::DEFAULTS['limit_location'];
        $rows = [];
        for ($i = 0; $i < $days; $i++) {
            $d = sprintf('%02d.10.2026', $i + 1);
            $rows[] = [
                'date' => '2026-10-' . sprintf('%02d', $i + 1), 'label' => $d, 'off' => $i % 7 === 5 || $i % 7 === 6,
                'from' => '08:00', 'to' => '17:00', 'total' => '9.0', 'presence' => 'Onsite',
                'location' => $overLimit ? str_repeat('WM', 200) : TimesheetFormService::cut(str_repeat('WM', 200), $loc),
                'activity' => $overLimit ? str_repeat('WMW ', 400) : TimesheetFormService::cut(str_repeat('WMW ', 400), $act),
                'over_location' => $overLimit, 'over_activity' => $overLimit, 'entry_ids' => [],
            ];
        }
        $w = fn (int $n) => TimesheetFormService::cut(str_repeat('W', 200), $n);

        return [
            'header' => [
                'eci' => $w(10), 'name' => $w(32), 'module' => $w(30), 'role' => $w(30),
                'project' => $w(60), 'customer' => $w(50), 'io' => $w(20), 'pm' => $w(40),
                'period' => '21 October 2026 - 20 November 2026',
            ],
            'rows' => $rows, 'total_days' => $days, 'total_hours' => '279.0',
            'prepared_by' => $w(32), 'approved_by' => $w(32),
        ];
    }

    private function pdfPages(array $form): int
    {
        $pdf = Pdf::loadView('calendar.timesheet-review-pdf', ['form' => TimesheetFormService::forPdf($form)])->setPaper('a4', 'portrait');
        $dom = $pdf->getDomPDF();
        $dom->render();

        return (int) $dom->getCanvas()->get_page_count();
    }

    public function test_cut_limits_length_without_dots(): void
    {
        $this->assertSame('abc', TimesheetFormService::cut('abc', 10));
        $cut = TimesheetFormService::cut(str_repeat('x', 50), 10);
        $this->assertSame(str_repeat('x', 10), $cut);
        $this->assertSame('a b c', TimesheetFormService::cut("a  \n b\t c", 20));
        $this->assertSame('', TimesheetFormService::cut(null, 5));
    }

    public function test_cut_words_never_splits_a_word(): void
    {
        $t = 'Rollout modul FI CO MM SD dan HR untuk seluruh cabang gelombang kedua';
        $this->assertSame($t, TimesheetFormService::cutWords($t, 100));
        $cut = TimesheetFormService::cutWords($t, 60);
        $this->assertSame('Rollout modul FI CO MM SD dan HR untuk seluruh cabang', $cut);
        $this->assertStringNotContainsString('gelomb', $cut);
        // Batas jatuh tepat di akhir kata: kata itu ikut utuh.
        $this->assertSame('Rollout modul', TimesheetFormService::cutWords($t, 13));
        // Satu kata lebih panjang dari batas: terpaksa dipotong.
        $this->assertSame('abcde', TimesheetFormService::cutWords('abcdefghij', 5));
    }

    public function test_last_line_is_cut_at_a_whole_word(): void
    {
        $fm = (new \Dompdf\Dompdf())->getFontMetrics();
        $text = str_repeat('gelombang ', 40);
        $lines = TimesheetFormService::fitLines($text, 120, 8, 2, $fm);
        $this->assertCount(2, $lines);
        foreach ($lines as $line) {
            $this->assertMatchesRegularExpression('/^gelombang( gelombang)*$/', $line);
        }
    }

    public function test_hours_and_presence_labels(): void
    {
        $this->assertSame('7.5', TimesheetFormService::hours(450));
        $this->assertSame('Onsite', TimesheetFormService::presenceLabel('onsite'));
        $this->assertSame('Remote', TimesheetFormService::presenceLabel('remote'));
        $this->assertSame('Remote', TimesheetFormService::presenceLabel('wfh'));
        $this->assertSame('Hybrid', TimesheetFormService::presenceLabel('hybrid'));
        $this->assertSame('', TimesheetFormService::presenceLabel(null));
    }

    public function test_default_limits_do_not_exceed_hard_max(): void
    {
        foreach (TimesheetFormService::HARD_MAX as $k => $max) {
            $this->assertLessThanOrEqual($max, TimesheetFormService::DEFAULTS[$k]);
        }
    }

    public function test_pdf_is_one_page_for_31_days_worst_case(): void
    {
        $this->assertSame(1, $this->pdfPages($this->worstCaseForm(31)));
    }

    public function test_pdf_is_one_page_even_when_text_is_far_over_the_limit(): void
    {
        // Teks mentah jauh di atas batas: pengukuran lebar di forPdf harus tetap menjaga 1 halaman.
        $this->assertSame(1, $this->pdfPages($this->worstCaseForm(31, true)));
    }

    public function test_pdf_is_one_page_for_short_and_empty_periods(): void
    {
        $this->assertSame(1, $this->pdfPages($this->worstCaseForm(28)));
        $this->assertSame(1, $this->pdfPages($this->worstCaseForm(0)));
    }

    public function test_excel_is_a4_portrait_fit_to_one_page(): void
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tsr_' . uniqid() . '.xlsx';
        Excel::store(new TimesheetProjectFormExport($this->worstCaseForm(31)), basename($file), 'local');
        $stored = \Illuminate\Support\Facades\Storage::disk('local')->path(basename($file));
        try {
            $ws = IOFactory::load($stored)->getActiveSheet();
            $setup = $ws->getPageSetup();
            $this->assertSame(PageSetup::PAPERSIZE_A4, $setup->getPaperSize());
            $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $setup->getOrientation());
            $this->assertTrue($setup->getFitToPage());
            $this->assertSame(1, $setup->getFitToWidth());
            $this->assertSame(1, $setup->getFitToHeight());
            $this->assertSame('Timesheet Project - Internal EC', $ws->getCell('F1')->getValue());
            $this->assertSame('PERSONAL DATA', $ws->getCell('A2')->getValue());
            $this->assertSame('01.10.2026', $ws->getCell('A12')->getValue());
            $this->assertSame('31.10.2026', $ws->getCell('A42')->getValue());
            $this->assertSame('Total Days & Hours', $ws->getCell('A43')->getValue());
            $this->assertSame('31 Days / 279.0 Hours', $ws->getCell('E43')->getValue());
        } finally {
            @unlink($stored);
        }
    }

    /** Margin atas tetap 0,25 inci; sisa tinggi bulan biasa dipakai di sekitar tanda tangan. */
    public function test_pdf_spacing_follows_the_free_space(): void
    {
        $form = $this->worstCaseForm(31);
        foreach ($form['rows'] as &$r) {
            $r['location'] = 'Rumah';
            $r['activity'] = 'Unit test sales order';
        }
        unset($r);
        $usual = TimesheetFormService::forPdf($form)['pdf'];
        $full  = TimesheetFormService::forPdf($this->worstCaseForm(31, true))['pdf'];

        $this->assertSame(20.0, $usual['loc']);
        $this->assertSame(30.0, $full['loc']);
        $this->assertSame(6.35, $usual['top']);
        $this->assertSame(6.35, $full['top']);
        foreach (['gap', 'sign'] as $k) {
            $this->assertGreaterThan($full[$k], $usual[$k], $k);
        }
        $this->assertSame(1, $this->pdfPages($form));
    }

    /** Tabel PDF tidak boleh melewati tepi kanan area cetak A4 (210 mm dikurangi margin 8 mm). */
    public function test_pdf_table_stays_inside_the_printable_width(): void
    {
        $form = TimesheetFormService::forPdf($this->worstCaseForm(31, true));
        $pdf = Pdf::loadView('calendar.timesheet-review-pdf', ['form' => $form])->setPaper('a4', 'portrait');
        $dompdf = $pdf->getDomPDF();
        $mm = 72 / 25.4;
        $right = 0.0;
        $dompdf->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$right, $mm) {
            $n = strtolower($frame->get_node()->nodeName ?? '');
            if ($n === 'td' || $n === 'th') {
                $b = $frame->get_border_box();
                $right = max($right, ($b['x'] + $b['w']) / $mm);
            }
        }]]);
        $dompdf->render();

        $this->assertGreaterThan(150, $right, 'Tidak ada sel yang terukur.');
        $this->assertLessThanOrEqual(202.0, $right, 'Tabel PDF melewati tepi kanan halaman A4.');
    }

    /** Gambar tanda tangan harus muat di kotak yang sudah ada: tetap 1 halaman di PDF dan ikut di Excel. */
    public function test_signature_images_keep_one_page_and_reach_excel(): void
    {
        $png = tempnam(sys_get_temp_dir(), 'sig') . '.png';
        $im = imagecreatetruecolor(600, 300); // ukuran terbesar yang disimpan
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagepng($im, $png);
        imagedestroy($im);

        $form = $this->worstCaseForm(31, true);
        $form['signatures'] = ['prepared' => ['file' => $png], 'approved' => ['file' => $png]];

        $fitted = TimesheetFormService::forPdf($form);
        $this->assertLessThanOrEqual(11, $fitted['signature_images']['prepared']['h']);
        $this->assertSame(1, $this->pdfPages($fitted));

        $xlsx = tempnam(sys_get_temp_dir(), 'ts') . '.xlsx';
        file_put_contents($xlsx, Excel::raw(new TimesheetProjectFormExport($form), \Maatwebsite\Excel\Excel::XLSX));
        $this->assertCount(3, IOFactory::load($xlsx)->getActiveSheet()->getDrawingCollection());
        @unlink($xlsx);
        @unlink($png);
    }

    public function test_long_names_are_never_abbreviated(): void
    {
        foreach (['Raden Bambang Hermawan Sulistyo Wicaksono', 'MAXIMILLIAN WIRAWAN HADININGRAT MANGKUNEGORO WIRADIKUSUMA'] as $name) {
            $form = $this->worstCaseForm();
            $form['header']['name'] = $form['header']['pm'] = $form['prepared_by'] = $form['approved_by'] = $name;
            $pdf = TimesheetFormService::forPdf($form);

            $this->assertSame($name, implode(' ', $pdf['header']['name_fit']['lines']));
            $this->assertSame($name, implode(' ', $pdf['header']['pm_fit']['lines']));
            $this->assertSame($name, $pdf['prepared_by']);
            $this->assertSame(1, $this->pdfPages($form));
        }
    }

    public function test_layout_setting_controls_line_count_per_column(): void
    {
        $form = $this->worstCaseForm();
        foreach ($form['rows'] as &$r) {
            $r['location'] = 'Jakarta Selatan Kantor Pusat';
            $r['activity'] = 'Menyusun functional specification dan mengembangkan program laporan penjualan';
        }
        unset($r);
        $lines = function (array $layout) use ($form) {
            $row = TimesheetFormService::forPdf(['layout' => $layout] + $form)['rows'][0];

            return [count($row['location_fit']['lines']), count($row['activity_fit']['lines'])];
        };

        $this->assertSame([1, 2], $lines(['location' => 'auto', 'activity' => 'auto']));
        $this->assertSame([1, 1], $lines(['location' => 'auto', 'activity' => 'one']));
        $this->assertSame(1, $this->pdfPages(['layout' => ['location' => 'one', 'activity' => 'two']] + $form));
    }

    public function test_input_limit_applies_only_when_enabled_and_text_changed(): void
    {
        $set = fn (array $v) => \Illuminate\Support\Facades\Cache::put(TimesheetFormService::CACHE_KEY, $v, 60);
        $long = ['description' => str_repeat('a', 61), 'location' => 'Office'];

        $set([]);
        $this->assertNull(TimesheetFormService::inputLimitError($long));

        $set(['timesheet_review.enforce_activity' => '1', 'timesheet_review.limit_activity' => '60']);
        $this->assertStringContainsString('60 characters (now 61)', TimesheetFormService::inputLimitError($long));
        $this->assertNull(TimesheetFormService::inputLimitError($long, (object) $long));
        $this->assertNull(TimesheetFormService::inputLimitError(['description' => str_repeat('a', 60), 'location' => 'Office']));
        \Illuminate\Support\Facades\Cache::forget(TimesheetFormService::CACHE_KEY);
    }

    public function test_gps_city_is_read_only_from_a_recognised_address(): void
    {
        $city = fn (string $a) => \App\Support\GpsCity::from($a);
        $this->assertSame('Jakarta Selatan', $city('Jalan Kemang Raya, RW 01, Bangka, Mampang Prapatan, Jakarta Selatan, Daerah Khusus Ibukota Jakarta, 12150, Indonesia'));
        $this->assertSame('Surabaya', $city('RW 11, Sambikerep, Surabaya, Jawa Timur, 60185, Indonesia'));
        $this->assertSame('Bekasi', $city('Jalan A, Cikarang Utara, Bekasi, Jawa Barat, Jawa, 17530, Indonesia'));
        $this->assertSame('Bekasi', $city('Jatiraden, Jatisampurna, Kota Bekasi, Jawa Barat, 17433, Indonesia'));
        $this->assertSame('Jakarta Pusat', $city('Gambir, Kota Administrasi Jakarta Pusat, Daerah Khusus Ibukota Jakarta, 10110, Indonesia'));
        $this->assertSame('Kotabaru', $city('Pulau Laut, Kotabaru, Kalimantan Selatan, 72111, Indonesia'));
        $this->assertSame('Semarang', $city('Praguman, Tuntang, Kabupaten Semarang, Jawa Tengah, 50773, Indonesia'));
        $this->assertSame('Bekasi', $city('Monaco, Kota Jababeka, Jatireja, Kab Bekasi, Jawa Barat, 17533, Indonesia'));
        $this->assertSame('Bekasi', $city('Jatireja, Kab. Bekasi, Jawa Barat, 17533, Indonesia'));
        $this->assertSame('Kepulauan Seribu', $city('Pulau Pari, Kabupaten Administrasi Kepulauan Seribu, Daerah Khusus Ibukota Jakarta, 14510, Indonesia'));
        $this->assertSame('Kabanjahe', $city('Jalan A, Kecamatan X, Kabanjahe, Sumatera Utara, 22111, Indonesia'));
        $this->assertSame('Praguman, Tuntang, Semarang, Jawa Tengah, 50773, Indonesia', \App\Support\GpsCity::cleanAddress('Praguman, Tuntang, Kabupaten Semarang, Jawa Tengah, 50773, Indonesia'));
        $this->assertSame('Kota Baru, Bekasi, Jawa Barat, 17133, Indonesia', \App\Support\GpsCity::cleanAddress('Kota Baru, Kota Bekasi, Jawa Barat, 17133, Indonesia'));
        $this->assertNull($city('Gedung A, Kawasan Industri (data contoh)'));
        $this->assertNull($city('Orchard Road, Singapore, 238801'));
        $this->assertNull($city(''));
    }

    public function test_gps_city_completes_the_typed_location_without_replacing_it(): void
    {
        $address = 'RW 11, Sambikerep, Surabaya, Jawa Timur, 60185, Indonesia';
        $this->assertSame('Kantor BGN, Surabaya', TimesheetFormService::locationWithCity('Kantor BGN', $address));
        $this->assertSame('Kantor Surabaya', TimesheetFormService::locationWithCity('Kantor Surabaya', $address));
        $this->assertSame('Surabaya', TimesheetFormService::locationWithCity('', $address));
        $this->assertSame('Rumah', TimesheetFormService::locationWithCity('Rumah', null));
        $this->assertSame('Gudang Klien Bekasi', TimesheetFormService::locationWithCity('Gudang Klien Bekasi', 'Jatiraden, Kota Bekasi, Jawa Barat, 17433, Indonesia'));
    }

    public function test_reason_and_confirmation_are_required_by_default_and_can_be_switched_off(): void
    {
        \Illuminate\Support\Facades\Cache::put(TimesheetFormService::CACHE_KEY, [], 60);
        $s = TimesheetFormService::settings();
        $this->assertSame([1, 1], [$s['require_reason'], $s['require_confirm']]);

        \Illuminate\Support\Facades\Cache::put(TimesheetFormService::CACHE_KEY, ['timesheet_review.require_reason' => '0', 'timesheet_review.require_confirm' => '0'], 60);
        $s = TimesheetFormService::settings();
        $this->assertSame([0, 0], [$s['require_reason'], $s['require_confirm']]);
    }

    public function test_the_form_shows_only_the_project_id_label(): void
    {
        foreach (['resources/views/calendar/timesheet-review-pdf.blade.php', 'resources/views/calendar/timesheet-review.blade.php', 'app/Exports/TimesheetProjectFormExport.php'] as $file) {
            $code = file_get_contents(base_path($file));
            $this->assertStringNotContainsString('DESCRIPTION', preg_replace('/Activity Description|ACTIVITY DESCRIPTION/i', '', $code), $file);
            $this->assertStringContainsString("PROJECT ID", $code, $file);
        }
    }

    public function test_gps_city_is_shown_everywhere_by_default_and_each_place_can_be_switched_off(): void
    {
        \Illuminate\Support\Facades\Cache::put(TimesheetFormService::CACHE_KEY, [], 60);
        $s = TimesheetFormService::settings();
        $this->assertSame([1, 1, 1], [$s['gps_city_daily'], $s['gps_city_preview'], $s['gps_city_export']]);

        \Illuminate\Support\Facades\Cache::put(TimesheetFormService::CACHE_KEY, ['timesheet_review.gps_city_export' => '0'], 60);
        $s = TimesheetFormService::settings();
        $this->assertSame([1, 1, 0], [$s['gps_city_daily'], $s['gps_city_preview'], $s['gps_city_export']]);
        \Illuminate\Support\Facades\Cache::forget(TimesheetFormService::CACHE_KEY);
    }
}
