<?php

namespace App\Services;

use App\Models\AppConfig;
use App\Models\ReportingPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun data form "Timesheet Project - Internal EC" untuk satu karyawan,
 * satu project, satu periode (21 s.d. 20). Dipakai bersama oleh pratinjau,
 * export Excel, dan export PDF supaya isinya selalu identik.
 *
 * Performa: sekitar 8 sampai 11 query kecil (employee, project, customer, pivot, entri,
 * libur, pengaturan ber-cache, approver), hanya kolom yang dipakai, tanpa N+1.
 */
class TimesheetFormService
{
    public const ROWS = 31;

    /** Pengaman data ganjil saja. Di bawah ini teks tidak pernah dipotong. */
    private const TEXT_MAX = 200;

    private const PROJECT_TEXT_MAX = 300;

    /** Urutan level kualifikasi, tertinggi dulu. */
    private const LEVELS = ['Principal', 'Expert', 'Senior', 'Middle', 'Associate', 'Junior', 'Trainee', 'Management Trainee'];

    public const LAYOUTS = ['auto', 'one', 'two'];

    public const APPROVER_SOURCES = ['owner', 'person', 'team'];

    /** Pilihan Location timesheet Project saat Presence = Remote. */
    public const REMOTE_LOCATIONS = ['Rumah', 'Kantor EC'];

    private const ONE_LINE_STEPS = [[6.8, 1], [6.2, 1], [5.8, 1], [5.4, 1], [5.0, 1]];
    private const TWO_LINE_STEPS = [[6.8, 1], [6.2, 1], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2]];

    private const HEADER_STEPS = [[8.5, 1], [8.0, 1], [7.5, 1], [7.0, 1], [7.5, 2], [7.0, 2], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2]];
    private const LOCATION_STEPS = [[6.8, 1], [6.2, 1], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2], [5.0, 3]];
    private const ACTIVITY_STEPS = [[6.8, 2], [6.2, 2], [5.8, 2], [5.4, 2], [5.0, 2], [5.0, 3]];

    /** Ketebalan watermark di PDF dan Form Preview; cukup tipis agar tabel tetap mudah dibaca. */
    public const WATERMARK_OPACITY = 0.04;

    /** PDF dalam mm: lebar Location + Activity, dan tinggi halaman di luar baris harian (termasuk margin). */
    private const PDF_LOC_ACT = 111;
    private const PDF_FIXED = 103.0;

    public const CACHE_KEY = 'timesheet_review_settings';

    /** Default pengaturan; nilai bisa diubah lewat halaman Timesheet Review. */
    public const DEFAULTS = [
        'limit_activity'  => 130, // 2 baris font 6,5 pt pada kolom 88 mm
        'limit_location'  => 28,  // 1 baris
        'layout_activity' => 'auto', // auto | one | two (tata letak di export)
        'layout_location' => 'auto',
        'enforce_activity' => 0,  // 1 = batas juga berlaku saat karyawan mengisi timesheet
        'enforce_location' => 1,
        'approved_edit'   => 'reapprove', // reapprove | keep
        'allow_closed_period' => 1,       // 1 = koreksi boleh di periode yang sudah ditutup
        'approver_source' => 'owner', // owner | person | team (asal nama Approved By)
        'approver_fallback_employee_id' => null, // PM default
        'approver_fallback_title' => 'Project Manager', // jabatan di bawah nama Approved By
        // Nama kota dari GPS: 1 = tampil
        'gps_city_daily'   => 1,
        'gps_city_preview' => 1,
        'gps_city_export'  => 1,
    ];

    /** Batas keras yang masih menjamin 1 halaman A4; pengaturan tidak boleh melewatinya. */
    public const HARD_MAX = [
        'limit_activity' => 130,
        'limit_location' => 28,
    ];

    public static function settings(): array
    {
        $stored = \Illuminate\Support\Facades\Cache::remember(self::CACHE_KEY, 300, fn () => AppConfig::where('key', 'like', 'timesheet_review.%')->pluck('value', 'key')->all());
        $out = [];
        foreach (self::DEFAULTS as $k => $default) {
            $v = $stored['timesheet_review.' . $k] ?? null;
            $out[$k] = ($v === null || $v === '') ? $default : $v;
        }
        foreach (self::DEFAULTS as $k => $default) {
            if (is_int($default)) {
                $out[$k] = (int) $out[$k];
            }
        }
        foreach (self::HARD_MAX as $k => $max) {
            $out[$k] = max(10, min($max, (int) $out[$k]));
        }
        if (!in_array($out['approved_edit'], ['reapprove', 'keep'], true)) {
            $out['approved_edit'] = 'reapprove';
        }
        if (!in_array($out['approver_source'], self::APPROVER_SOURCES, true)) {
            $out['approver_source'] = 'owner';
        }
        foreach (['layout_activity', 'layout_location'] as $k) {
            if (!in_array($out[$k], self::LAYOUTS, true)) {
                $out[$k] = 'auto';
            }
        }
        $out['allow_closed_period'] = (int) ((string) $out['allow_closed_period'] === '1' || $out['allow_closed_period'] === 1 || $out['allow_closed_period'] === true);
        $out['approver_fallback_employee_id'] = $out['approver_fallback_employee_id'] ? (int) $out['approver_fallback_employee_id'] : null;

        return $out;
    }

    /**
     * Batas karakter saat karyawan mengisi timesheet Project, hanya bila diaktifkan di
     * Settings. Isi lama yang tidak diubah tidak ditolak.
     *
     * @return string|null pesan penolakan, null bila boleh disimpan
     */
    public static function inputLimitError(array $data, ?object $old = null): ?string
    {
        $s = self::settings();
        foreach (['description' => ['activity', 'Activity Detail'], 'location' => ['location', 'Location']] as $field => [$key, $label]) {
            if (!$s["enforce_{$key}"]) {
                continue;
            }
            $value = trim((string) ($data[$field] ?? ''));
            if ($old && $value === trim((string) $old->{$field})) {
                continue;
            }
            $max = $s["limit_{$key}"];
            if (mb_strlen($value) > $max) {
                return "{$label} is limited to {$max} characters (now " . mb_strlen($value) . '). Shorten it and save again.';
            }
        }

        return null;
    }

    /**
     * Aturan Location timesheet Project: Remote memilih dari REMOTE_LOCATIONS, On-site
     * memakai lokasi gedung project (Location Information). Project tanpa Location Name
     * dan Presence lain tetap diisi bebas. $data['location'] disesuaikan di tempat.
     * Entri lama yang project, presence, dan lokasinya tidak diubah dibiarkan apa adanya.
     * $allowOtherSite (form koreksi reviewer): lokasi On-site boleh diganti; kosong tetap diisi lokasi project.
     *
     * @return array{0:?string,1:bool} [pesan salah, lokasi ditentukan sistem]
     */
    public static function applyLocationRule(array &$data, ?object $old = null, bool $allowOtherSite = false): array
    {
        $presence = $data['presence'] ?? null;
        $location = trim((string) ($data['location'] ?? ''));
        if ($old && (int) $old->delivery_projects_id === (int) $data['delivery_projects_id']
            && (strtolower((string) $old->presence) ?: 'remote') === $presence && trim((string) $old->location) === $location) {
            return [null, true];
        }
        if ($presence === 'remote') {
            return in_array($location, self::REMOTE_LOCATIONS, true)
                ? [null, true]
                : ['Location for a Remote timesheet must be ' . implode(' or ', self::REMOTE_LOCATIONS) . '.', true];
        }
        if ($presence === 'onsite') {
            $project = DB::table('delivery_projects')->where('id', $data['delivery_projects_id'])->first();
            $building = trim((string) ($project->location_name ?? ''));
            if ($building !== '' && (!$allowOtherSite || $location === '' || $location === $building)) {
                $data['location'] = $building;

                return [null, true];
            }
        }

        return [null, false];
    }

    /**
     * Potong ke paling banyak $max karakter pada batas kata terakhir, tanpa titik-titik.
     * Kata tidak dipotong di tengah (kecuali satu kata saja sudah melebihi batas).
     */
    public static function cutWords(?string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $head = mb_substr($text, 0, $max);
        if (mb_substr($text, $max, 1) !== ' ') {
            $sp = mb_strrpos($head, ' ');
            if ($sp !== false && $sp > 0) {
                $head = mb_substr($head, 0, $sp);
            }
        }

        return rtrim($head, " \t,;:&-");
    }

    public static function cut(?string $text, int $max): string
    {
        return self::cutWords($text, max(1, $max));
    }

    /**
     * Teks tidak dipotong dan tidak disingkat: dicoba ukuran huruf dan jumlah baris dari
     * yang paling nyaman sampai yang paling rapat, dipakai langkah pertama yang memuat utuh.
     * Bila langkah terakhir pun tidak cukup, teks berhenti di kata utuh terakhir.
     *
     * @param  array<int,array{0:float,1:int}>  $steps  [ukuran huruf, maksimal baris]
     * @return array{lines: string[], size: float}
     */
    private static function fit(string $text, float $width, array $steps, $fm): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $lines = [];
        $size = $steps[0][0];
        foreach ($steps as $i => [$size, $max]) {
            if ($i < count($steps) - 1 && $fm->getTextWidth($text, 'helvetica', $size) > $width * $max) {
                continue;
            }
            $lines = self::fitLines($text, $width, $size, $max, $fm);
            if (implode(' ', $lines) === $text) {
                break;
            }
        }

        return ['lines' => $lines, 'size' => $size];
    }

    /**
     * Siapkan form untuk PDF: setiap teks diukur dengan metrik font dompdf lalu dibungkus
     * ke jumlah baris tetap (Activity maks 2 baris, lainnya 1 baris), berhenti di kata
     * utuh bila lebih. Ini yang menjamin tinggi halaman tetap, apa pun isi dan lebar huruf.
     * Lebar dalam pt, sudah dikurangi padding sel.
     */
    public static function forPdf(array $form): array
    {
        $fm = (new \Dompdf\Dompdf())->getFontMetrics();
        $h = &$form['header'];
        $widths = [ // 4 kolom kiri, 2 kolom tengah, kolom kanan
            'eci' => 117, 'module' => 117, 'period' => 117,
            'name' => 128, 'role' => 128, 'io' => 128,
            'customer' => 206, 'pm' => 206,
        ];
        foreach ($widths as $k => $w) {
            $h[$k . '_fit'] = self::fit((string) $h[$k], $w, self::HEADER_STEPS, $fm);
        }
        $lines = self::projectLines($h['project'], 206, $fm);
        $h['project_fit'] = implode(' ', $lines) === $h['project']
            ? ['lines' => $lines, 'size' => count($lines) > 1 || $fm->getTextWidth($h['project'], 'helvetica', 8.5) > 206 ? 8.0 : 8.5]
            : self::fit($h['project'], 206, [...self::HEADER_STEPS, [5.0, 3], [4.6, 3], [4.2, 3]], $fm);
        unset($h);
        // Tanda tangan tetap satu baris (tinggi halaman pas), hurufnya yang menyesuaikan.
        $bold = $fm->getFont('helvetica', 'bold');
        foreach (['prepared_by', 'approved_by'] as $k) {
            foreach ([8.0, 7.5, 7.0, 6.5, 6.0] as $size) {
                if ($fm->getTextWidth($form[$k], $bold, $size) <= 222) {
                    break;
                }
            }
            $form['signer_size'][$k] = $size;
        }
        // Pilihan tata letak per kolom dari Settings; 'auto' memuat semua teks.
        $steps = fn (string $field, array $auto) => match ($form['layout'][$field] ?? 'auto') {
            'one' => self::ONE_LINE_STEPS,
            'two' => self::TWO_LINE_STEPS,
            default => $auto,
        };
        $locSteps = $steps('location', self::LOCATION_STEPS);
        $actSteps = $steps('activity', self::ACTIVITY_STEPS);
        // Excel memakai lebar kolom tetap; di PDF kolom Location mengikuti lokasi terpanjang
        // dan sisa lebarnya dipakai Activity.
        $mm = 72 / 25.4;
        $longest = 0.0;
        foreach (array_unique(array_column($form['rows'], 'location')) as $text) {
            $longest = max($longest, $fm->getTextWidth((string) $text, 'helvetica', 6.8) / $mm);
        }
        $locWidth = min(30.0, max(20.0, ceil(($longest + 3) * 2) / 2));
        $memo = []; // isi yang sama (sering berulang antar hari) cukup dihitung sekali
        foreach ($form['rows'] as &$r) {
            $loc = (string) ($r['location'] ?? '');
            $act = (string) ($r['activity'] ?? '');
            $r['location_fit'] = $memo['l' . $loc] ??= self::fit($loc, 87, $locSteps, $fm);
            $r['activity_fit'] = $memo['a' . $act] ??= self::fit($act, 206, $actSteps, $fm);
            $r['location_pdf'] = $memo['pl' . $loc] ??= self::fit($loc, ($locWidth - 2.8) * $mm, $locSteps, $fm);
            $r['activity_pdf'] = $memo['pa' . $act] ??= self::fit($act, (self::PDF_LOC_ACT - $locWidth - 4.3) * $mm, $actSteps, $fm);
        }
        unset($r);
        $form['pdf'] = ['loc' => $locWidth] + self::pdfSpacing($form['rows']);

        foreach (['prepared', 'approved'] as $role) {
            if ($image = self::signatureImage($form['signatures'][$role]['file'] ?? null)) {
                $form['signature_images'][$role] = $image;
            }
        }

        return $form;
    }

    /**
     * Sisa tinggi A4 dibagi supaya form tidak menempel di atas: jarak tabel ke tanda tangan,
     * ruang tanda tangan, lalu posisi form di halaman. Bulan yang padat tetap satu halaman.
     *
     * @return array{top: float, gap: float, sign: float} mm
     */
    private static function pdfSpacing(array $rows): array
    {
        // Margin atas 0,25 inci (6,35 mm) dan sisa di bawah form paling banyak 0,25 inci: sisa tinggi
        // dibagi rata ke baris harian, bukan menjadi ruang kosong di atas dan di bawah form.
        // 0,6 mm: hasil ukur render, tinggi nyata paling jauh 2,6 mm di atas perkiraan ini.
        $used = self::PDF_FIXED;
        for ($i = 0; $i < self::ROWS; $i++) {
            $used += max(count($rows[$i]['location_pdf']['lines'] ?? []), count($rows[$i]['activity_pdf']['lines'] ?? [])) > 1 ? 5.8 : 3.8;
        }
        $free = max(0.0, 297 - $used);
        $gap  = min(7.0, $free * 0.2);
        $sign = min(11.0, $free * 0.3);

        return [
            'top'  => 6.35,
            'row'  => floor(max(0.0, $free - $gap - $sign - 0.6) / self::ROWS * 100) / 100,
            'gap'  => round(2 + $gap, 2),
            'sign' => round(9.5 + $sign, 2),
        ];
    }

    /**
     * Project ID & Description: satu baris 8.5pt bila muat; bila tidak, dua baris 8pt
     * yang panjangnya diseimbangkan supaya tidak menyisakan satu-dua kata di baris kedua.
     *
     * @return string[]
     */
    private static function projectLines(string $text, float $width, $fm): array
    {
        if ($text === '' || $fm->getTextWidth($text, 'helvetica', 8.5) <= $width) {
            return [$text];
        }
        $best = self::fitLines($text, $width, 8, 2, $fm);
        // Persempit baris pertama selama teks tetap utuh dan baris kedua tidak lebih panjang.
        for ($w = $width - 4; $w > $width / 2 && count($best) === 2 && implode(' ', $best) === $text; $w -= 4) {
            $try = self::fitLines($text, $w, 8, 2, $fm);
            if (count($try) !== 2 || implode(' ', $try) !== $text
                || $fm->getTextWidth($try[1], 'helvetica', 8) > $fm->getTextWidth($try[0], 'helvetica', 8)) {
                break;
            }
            $best = $try;
        }

        return $best;
    }

    /**
     * PDF form satu halaman beserta watermark. Watermark digambar di kanvas setelah isi
     * tersusun (transparan), karena elemen HTML di belakang tabel terpotong oleh dompdf.
     */
    public static function pdf(array $form): \Barryvdh\DomPDF\PDF
    {
        $data = self::forPdf($form);
        // Tinggi baris diperkirakan; bila isi yang padat membuatnya jadi 2 halaman, tambahan
        // tinggi dikurangi sampai muat.
        while (true) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('calendar.timesheet-review-pdf', ['form' => $data])
                ->setPaper('a4', 'portrait');
            $pdf->render();
            if ($data['pdf']['row'] <= 0 || $pdf->getDomPDF()->getCanvas()->get_page_count() === 1) {
                break;
            }
            $data['pdf']['row'] = max(0, round($data['pdf']['row'] - 0.3, 2));
        }

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fm = $dompdf->getFontMetrics();
        $font = $fm->getFont('helvetica');
        $canvas->set_opacity(self::WATERMARK_OPACITY);
        foreach (['DATA', 'CONFIDENTIAL', 'TIMESHEET', 'From', 'ECLECTIC', 'CONSULTING'] as $i => $word) {
            $x = ($canvas->get_width() - $fm->getTextWidth($word, $font, 70)) / 2;
            $canvas->text($x, 130 + $i * 98, $word, $font, 70, [0, 0, 0]);
        }
        $canvas->set_opacity(1);

        return $pdf;
    }

    /** @return string[] paling banyak $maxLines baris yang masing-masing muat dalam $width pt */
    public static function fitLines(string $text, float $width, float $size, int $maxLines, $fm, string $font = 'helvetica'): array
    {
        // Batas awal: dua baris penuh tidak mungkin memuat lebih dari ini, jadi pengukuran tetap murah.
        $text = self::cutWords($text, 600);
        $fits = fn (string $s) => $fm->getTextWidth($s, $font, $size) <= $width;
        $lines = [];
        $line = '';
        foreach (preg_split('/ /u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $try = $line === '' ? $word : "{$line} {$word}";
            if ($fits($try)) {
                $line = $try;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
                if (count($lines) === $maxLines) {
                    break;
                }
            }
            // Satu kata lebih lebar dari kolom: terpaksa dibagi.
            while (!$fits($word) && count($lines) < $maxLines) {
                $n = mb_strlen($word);
                while ($n > 1 && !$fits(mb_substr($word, 0, $n))) {
                    $n--;
                }
                $lines[] = mb_substr($word, 0, $n);
                $word = mb_substr($word, $n);
                if ($word === '') {
                    break;
                }
            }
            if (count($lines) === $maxLines) {
                break;
            }
            $line = $word;
        }
        if ($line !== '' && count($lines) < $maxLines) {
            $lines[] = $line;
        }
        // Teks yang terpotong tidak diakhiri tanda baca yang menggantung.
        if ($lines && implode(' ', $lines) !== $text) {
            $lines[] = rtrim((string) array_pop($lines), " \t,;:&-");
        }

        return $lines;
    }

    public static function hours(float $minutes): string
    {
        return number_format($minutes / 60, 1, '.', '');
    }

    public static function presenceLabel(?string $p): string
    {
        return match (strtolower(trim((string) $p))) {
            'onsite' => 'Onsite',
            'hybrid' => 'Hybrid',
            ''       => '',
            default  => 'Remote',
        };
    }

    /**
     * @param bool $gpsCity lengkapi Location dengan kota dari GPS (pengaturan gps_city_preview / gps_city_export)
     * @return array<string,mixed>|null null bila karyawan atau project tidak ada
     */
    public function build(int $employeeId, int $projectId, int $year, int $month, bool $gpsCity = true): ?array
    {
        $s = self::settings();

        $emp = DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.employee_id', $employeeId)
            ->first(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name']);
        $project = DB::table('delivery_projects')->where('id', $projectId)->first([
            'id', 'id_delivery_list', 'name', 'description', 'io_number', 'client_id', 'project_manager_id', 'co_pm_id', 'project_owner',
        ]);
        if (!$emp || !$project) {
            return null;
        }

        $customer = $this->customerLabel($project->client_id);

        $range = ReportingPeriod::dateRange($year, $month);
        $start = $range['start']->copy()->startOfDay();
        $end   = $range['end']->copy()->startOfDay();
        $member = $this->memberFor($projectId, $employeeId, $start->toDateString(), $end->toDateString());

        $entries = DB::table('timesheets')
            ->where('employee_id', $employeeId)
            ->where('delivery_projects_id', $projectId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNull('deleted_at')
            ->orderBy('date')->orderBy('start_time')
            ->get(['id', 'date', 'start_time', 'end_time', 'duration_minutes', 'presence', 'location', 'description', 'notes', 'status', 'approved_by', 'is_billable', 'gps_address']);

        $holidays = DB::table('holidays')->where('is_active', 1)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('name', 'date')->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => $n])->all();

        $byDate = [];
        foreach ($entries as $e) {
            $byDate[substr((string) $e->date, 0, 10)][] = $e;
        }

        $rows = [];
        $totalMinutes = 0.0;
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key  = $d->toDateString();
            $list = $byDate[$key] ?? [];
            $row = [
                'date' => $key, 'label' => $d->format('d.m.Y'),
                'off' => $d->isWeekend() || isset($holidays[$key]),
                'holiday' => $holidays[$key] ?? null,
                'from' => '', 'to' => '', 'total' => '', 'presence' => '', 'location' => '', 'activity' => '',
                'entry_ids' => [], 'over_location' => false, 'over_activity' => false,
            ];
            if ($list) {
                $mins = array_sum(array_map(fn ($e) => (float) $e->duration_minutes, $list));
                $totalMinutes += $mins;
                $days++;
                $presences = array_unique(array_filter(array_map(fn ($e) => self::presenceLabel($e->presence), $list)));
                $typed     = implode(', ', array_unique(array_filter(array_map(fn ($e) => trim((string) $e->location), $list))));
                $locations = array_unique(array_filter(array_map(fn ($e) => self::locationWithCity($e->location, $gpsCity ? $e->gps_address : null), $list)));
                $acts      = array_filter(array_map(fn ($e) => trim((string) $e->description), $list));
                $loc = implode(', ', $locations);
                $act = implode('; ', $acts);
                $row['from']  = substr((string) min(array_map(fn ($e) => $e->start_time, $list)), 0, 5);
                $row['to']    = substr((string) max(array_map(fn ($e) => $e->end_time, $list)), 0, 5);
                $row['total'] = self::hours($mins);
                $row['presence'] = in_array('Onsite', $presences, true) ? 'Onsite' : (reset($presences) ?: '');
                $row['location_full'] = $loc;
                $row['activity_full'] = $act;
                $row['over_location'] = mb_strlen($typed) > $s['limit_location'];
                $row['over_activity'] = mb_strlen($act) > $s['limit_activity'];
                $row['location'] = $loc;
                $row['activity'] = $act;
                $row['entry_ids'] = array_map(fn ($e) => (int) $e->id, $list);
            }
            $rows[] = $row;
        }

        $statuses = $entries->pluck('status')->unique()->values()->all();
        $approver = $this->approverFor($project, $s['approver_fallback_employee_id'], (int) $emp->employee_id);
        $preparedBy = self::personName($emp->first_name, $emp->last_name);
        $pmName = match ($s['approver_source']) {
            'owner'  => trim((string) $project->project_owner) ?: $this->employeeName($s['approver_fallback_employee_id']),
            'person' => $this->employeeName($s['approver_fallback_employee_id']),
            default  => $this->projectManagerName($project),
        };

        return [
            'employee_id' => (int) $emp->employee_id,
            'project_id'  => (int) $project->id,
            'year' => $year, 'month' => $month,
            // Nama berkas default saat export: nama karyawan, kode project (IO Number), periode.
            'file_name' => \App\Support\ExportFileName::make(
                (string) $preparedBy,
                trim((string) $project->io_number, " -") !== '' ? (string) $project->io_number : 'P' . $project->id,
                sprintf('%04d-%02d', $year, $month),
            ),
            'layout' => ['activity' => $s['layout_activity'], 'location' => $s['layout_location']],
            'limits' => [
                'activity' => $s['limit_activity'], 'location' => $s['limit_location'],
            ],
            'header' => [
                'eci'      => self::cut($emp->eci, self::TEXT_MAX),
                'name'     => self::cut($preparedBy, self::TEXT_MAX),
                'module'   => self::cut($this->moduleLabel($employeeId, $member->module ?? ''), self::TEXT_MAX),
                'role'     => self::cut(implode(' - ', array_filter([$member->role ?? '', $member->assignment_type ?? ''])), self::TEXT_MAX),
                'project'  => self::cut(implode(' & ', array_filter([
                    self::cutWords($project->name, \App\Models\DeliveryProject::SOFT_LENGTHS['name']),
                    self::cutWords($project->description, \App\Models\DeliveryProject::SOFT_LENGTHS['description']),
                ])), self::PROJECT_TEXT_MAX),
                'customer' => self::cut($customer, self::TEXT_MAX),
                'io'       => self::cut($project->io_number, self::TEXT_MAX),
                'pm'       => self::cut($pmName, self::TEXT_MAX),
                'period'   => $start->format("d M Y") . " - " . $end->format("d M Y"),
            ],
            'rows' => $rows,
            'total_days' => $days,
            'total_hours' => self::hours($totalMinutes),
            'prepared_by' => self::cut($preparedBy, self::TEXT_MAX),
            'approved_by' => $approver ? self::cut($approver['name'], self::TEXT_MAX) : '',
            'prepared_title' => in_array($member->role ?? '', ['Project Manager', 'Co Project Manager', 'Project Admin', 'Coordinator Project'], true) ? $member->role : 'SAP Consultant',
            'approved_title' => $approver ? self::cut($approver['title'], 40) : '',
            'approver'    => $approver,
            'statuses'    => $statuses,
            'range'       => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
        ];
    }

    /** Baris anggota tim yang masa tugasnya menyentuh periode; bila tidak ada, yang terbaru. */
    private function memberFor(int $projectId, int $employeeId, string $from, string $to): ?object
    {
        $rows = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $projectId)->where('employee_id', $employeeId)
            ->orderByDesc('id')->get(['module', 'role', 'assignment_type', 'start_date', 'end_date']);

        return $rows->first(fn ($r) => (!$r->start_date || substr((string) $r->start_date, 0, 10) <= $to)
            && (!$r->end_date || substr((string) $r->end_date, 0, 10) >= $from)) ?? $rows->first();
    }

    /** "Junior - FI": level dari kualifikasi karyawan untuk tiap modul anggota tim. */
    private function moduleLabel(int $employeeId, ?string $modules): string
    {
        $names = array_values(array_filter(array_map('trim', explode(',', (string) $modules)), 'strlen'));
        if (!$names) {
            return '';
        }
        $levels = DB::table('employee_qualification as q')->join('modules as m', 'm.id', '=', 'q.module_id')
            ->where('q.employee_id', $employeeId)->whereIn('m.name', $names)->whereNotNull('q.qualification_level')
            ->get(['m.name', 'q.qualification_level'])
            ->groupBy(fn ($r) => mb_strtoupper($r->name));
        $rank = fn ($r) => ($i = array_search($r->qualification_level, self::LEVELS, true)) === false ? count(self::LEVELS) : $i;

        return implode(', ', array_map(function ($name) use ($levels, $rank) {
            $best = ($levels[mb_strtoupper($name)] ?? collect())->sortBy($rank)->first();

            return $best ? $best->qualification_level . ' - ' . $name : $name;
        }, $names));
    }

    /** "SML - Sinergi Mitra Lestari": kode customer lalu nama lengkapnya. */
    private function customerLabel(?int $customerId): string
    {
        if (!$customerId) {
            return '';
        }
        $c = DB::table('customer as c')->leftJoin('customer_basic_data as b', 'b.customer_id', '=', 'c.customer_id')
            ->where('c.customer_id', $customerId)->first(['c.customer_code', 'b.name_1', 'b.name_2']);
        $name = trim(($c->name_1 ?? '') . ' ' . ($c->name_2 ?? ''));

        return implode(' - ', array_filter([trim((string) ($c->customer_code ?? '')), $name]));
    }

    /** Lokasi isian karyawan, dilengkapi kota dari titik GPS (tidak menggantikan). */
    public static function locationWithCity(?string $location, ?string $gpsAddress): string
    {
        $location = trim((string) $location);
        $city = \App\Support\GpsCity::from($gpsAddress);
        if ($city === null || mb_stripos($location, $city) !== false) {
            return $location;
        }

        return $location === '' ? $city : $location . ', ' . $city;
    }

    /**
     * Approver (PM) di form, menurut pengaturan `approver_source`:
     *   owner  : Project Owner project, lalu PM default
     *   person : selalu PM default
     *   team   : PM project, Co PM, Lead, lalu PM default
     * Karyawan pemilik timesheet ($excludeId) dilewati: seseorang tidak
     * menyetujui timesheet-nya sendiri.
     *
     * @return array{id:int,name:string,source:string,title:string}|null
     */
    public function approverFor(object $project, ?int $fallbackId, ?int $excludeId = null): ?array
    {
        $pivot = fn (string $role) => fn () => DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)->where('role', $role)
            ->whereNotNull('employee_id')->orderBy('id')->value('employee_id');

        $source = self::settings()['approver_source'];
        // Kandidat dibuat malas (closure) supaya query hanya jalan sampai approver ditemukan.
        $team = [
            ['project_manager', fn () => $project->project_manager_id ?? null],
            ['project_manager', $pivot('Project Manager')],
            ['co_project_manager', fn () => $project->co_pm_id ?? null],
            ['co_project_manager', $pivot('Co Project Manager')],
            ['lead', $pivot('Lead')],
        ];
        $candidates = match ($source) {
            'owner'  => [['project_owner', fn () => $this->employeeIdByName($project->project_owner ?? null)]],
            'person' => [],
            default  => $team,
        };
        $candidates[] = ['fallback', fn () => $fallbackId];

        foreach ($candidates as [$src, $resolve]) {
            $id = $resolve();
            if ($id && (int) $id !== $excludeId && ($name = $this->employeeName((int) $id))) {
                return ['id' => (int) $id, 'name' => $name, 'source' => $src, 'title' => $this->approverTitle($src)];
            }
        }

        return null;
    }

    /**
     * Project Owner disimpan sebagai nama. Hanya dipakai bila tepat satu karyawan aktif
     * bernama sama, supaya tanda tangan orang lain tidak pernah terpasang.
     */
    private function employeeIdByName(?string $name): ?int
    {
        $name = mb_strtolower(trim((string) $name));
        if ($name === '') {
            return null;
        }
        $ids = DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', 1)
            ->whereRaw("LOWER(TRIM(CONCAT(COALESCE(b.first_name,''),' ',COALESCE(b.last_name,'')))) = ?", [$name])
            ->limit(2)->pluck('e.employee_id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    /** Ukuran dan data gambar tanda tangan (kotak paling besar 45 x 9 mm), null bila berkas tidak ada. */
    public static function signatureImage(?string $file): ?array
    {
        $size = $file && is_file($file) ? getimagesize($file) : null;
        if (!$size) {
            return null;
        }
        $k = min(45 / $size[0], 9 / $size[1]);

        return [
            'uri' => 'data:' . $size['mime'] . ';base64,' . base64_encode(file_get_contents($file)),
            'w' => round($size[0] * $k, 2), 'h' => round($size[1] * $k, 2),
        ];
    }

    /** Nama tampilan. Nama belakang yang hanya berisi tanda baca (mis. "-") diabaikan. */
    public static function personName(?string $first, ?string $last): string
    {
        $parts = array_filter([trim((string) $first), trim((string) $last)], fn ($p) => preg_match('/[\p{L}\p{N}]/u', $p));

        return implode(' ', $parts);
    }

    /** Project Manager, lalu Co PM: dari kolom project, lalu dari tim project. */
    private function projectManagerName(object $project): string
    {
        foreach ([['project_manager_id', 'Project Manager'], ['co_pm_id', 'Co Project Manager']] as [$column, $role]) {
            $id = $project->{$column} ?: DB::table('delivery_project_employee')
                ->where('delivery_projects_id', $project->id)->where('role', $role)
                ->whereNotNull('employee_id')->orderBy('id')->value('employee_id');
            if ($name = $this->employeeName($id ? (int) $id : null)) {
                return $name;
            }
        }

        return '';
    }

    /** Jabatan di bawah nama Approved By: sesuai perannya di project, atau jabatan approver cadangan. */
    private function approverTitle(string $source): string
    {
        return match ($source) {
            'project_manager'    => 'Project Manager',
            'co_project_manager' => 'Co Project Manager',
            'lead'               => 'Project Lead',
            default              => trim((string) self::settings()['approver_fallback_title']),
        };
    }

    private array $nameCache = [];

    private function employeeName(?int $id): string
    {
        if (!$id) {
            return '';
        }

        if (!isset($this->nameCache[$id])) {
            $row = DB::table('employee_basic_data')->where('employee_id', $id)->first(['first_name', 'last_name']);
            $this->nameCache[$id] = self::personName($row->first_name ?? '', $row->last_name ?? '');
        }

        return $this->nameCache[$id];
    }

    /** Daftar periode (tahun, bulan, label) untuk dropdown: periode berjalan dan 11 sebelumnya. */
    public static function periodOptions(?Carbon $now = null): array
    {
        $now = $now ?: Carbon::today();
        $p = ReportingPeriod::periodFor($now);
        $out = [];
        $y = $p['year'];
        $m = $p['month'];
        for ($i = 0; $i < 12; $i++) {
            $r = ReportingPeriod::dateRange($y, $m);
            $out[] = [
                'year' => $y, 'month' => $m,
                'label' => Carbon::create($y, $m, 1)->format('F Y') . ' (' . $r['start']->format('d M') . ' - ' . $r['end']->format('d M Y') . ')',
            ];
            $m--;
            if ($m === 0) {
                $m = 12;
                $y--;
            }
        }

        return $out;
    }
}
