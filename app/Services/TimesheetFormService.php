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

    public const LAYOUTS = ['auto', 'one', 'two'];

    private const ONE_LINE_STEPS = [[6.8, 1], [6.2, 1], [5.8, 1], [5.4, 1], [5.0, 1]];
    private const TWO_LINE_STEPS = [[6.8, 1], [6.2, 1], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2]];

    private const HEADER_STEPS = [[8.5, 1], [8.0, 1], [7.5, 1], [7.0, 1], [7.5, 2], [7.0, 2], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2]];
    private const LOCATION_STEPS = [[6.8, 1], [6.2, 1], [6.5, 2], [6.0, 2], [5.5, 2], [5.0, 2], [5.0, 3]];
    private const ACTIVITY_STEPS = [[6.8, 2], [6.2, 2], [5.8, 2], [5.4, 2], [5.0, 2], [5.0, 3]];

    public const CACHE_KEY = 'timesheet_review_settings';

    /** Default pengaturan; nilai bisa diubah lewat halaman Timesheet Review. */
    public const DEFAULTS = [
        'limit_activity'  => 130, // 2 baris font 6,5 pt pada kolom 88 mm
        'limit_location'  => 28,  // 1 baris
        'layout_activity' => 'auto', // auto | one | two (tata letak di export)
        'layout_location' => 'auto',
        'enforce_activity' => 0,  // 1 = batas juga berlaku saat karyawan mengisi timesheet
        'enforce_location' => 0,
        'approved_edit'   => 'reapprove', // reapprove | keep
        'allow_closed_period' => 1,       // 1 = koreksi boleh di periode yang sudah ditutup
        'approver_fallback_employee_id' => null,
        'approver_fallback_title' => 'Project Lead', // jabatan approver cadangan di bawah namanya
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

    public static function cut(?string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $max - 3))) . '...';
    }

    /**
     * Teks tidak dipotong dan tidak disingkat: dicoba ukuran huruf dan jumlah baris dari
     * yang paling nyaman sampai yang paling rapat, dipakai langkah pertama yang memuat utuh.
     * "..." hanya muncul bila langkah terakhir pun tidak cukup.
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
     * ke jumlah baris tetap (Activity maks 2 baris, lainnya 1 baris), dengan "..." bila
     * lebih. Ini yang menjamin tinggi halaman tetap, apa pun isi dan lebar huruf.
     * Lebar dalam pt, sudah dikurangi padding sel.
     */
    public static function forPdf(array $form): array
    {
        $fm = (new \Dompdf\Dompdf())->getFontMetrics();
        $h = &$form['header'];
        $widths = [ // 4 kolom kiri, 2 kolom tengah, kolom kanan
            'eci' => 128, 'module' => 128, 'period' => 128,
            'name' => 144, 'role' => 144, 'io' => 144,
            'customer' => 234, 'pm' => 234,
        ];
        foreach ($widths as $k => $w) {
            $h[$k . '_fit'] = self::fit((string) $h[$k], $w, self::HEADER_STEPS, $fm);
        }
        $lines = self::projectLines($h['project'], 234, $fm);
        $h['project_fit'] = implode(' ', $lines) === $h['project']
            ? ['lines' => $lines, 'size' => count($lines) > 1 || $fm->getTextWidth($h['project'], 'helvetica', 8.5) > 234 ? 8.0 : 8.5]
            : self::fit($h['project'], 234, self::HEADER_STEPS, $fm);
        unset($h);
        // Tanda tangan tetap satu baris (tinggi halaman pas), hurufnya yang menyesuaikan.
        $bold = $fm->getFont('helvetica', 'bold');
        foreach (['prepared_by', 'approved_by'] as $k) {
            foreach ([7.5, 7.0, 6.5, 6.0] as $size) {
                if ($fm->getTextWidth($form[$k], $bold, $size) <= 262) {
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
        $memo = []; // isi yang sama (sering berulang antar hari) cukup dihitung sekali
        foreach ($form['rows'] as &$r) {
            $loc = (string) ($r['location'] ?? '');
            $act = (string) ($r['activity'] ?? '');
            $r['location_fit'] = $memo['l' . $loc] ??= self::fit($loc, 98, $locSteps, $fm);
            $r['activity_fit'] = $memo['a' . $act] ??= self::fit($act, 234, $actSteps, $fm);
        }
        unset($r);

        foreach (['prepared', 'approved'] as $role) {
            $file = $form['signatures'][$role]['file'] ?? null;
            $size = $file && is_file($file) ? getimagesize($file) : null;
            if ($size) {
                $k = min(45 / $size[0], 9 / $size[1]);
                $form['signature_images'][$role] = [
                    'uri' => 'data:' . $size['mime'] . ';base64,' . base64_encode(file_get_contents($file)),
                    'w' => round($size[0] * $k, 2), 'h' => round($size[1] * $k, 2),
                ];
            }
        }

        return $form;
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
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('calendar.timesheet-review-pdf', ['form' => self::forPdf($form)])
            ->setPaper('a4', 'portrait');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fm = $dompdf->getFontMetrics();
        $font = $fm->getFont('helvetica');
        $canvas->set_opacity(0.08);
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
        $text = trim(preg_replace('/\s+/u', ' ', mb_substr($text, 0, 600)));
        if ($text === '') {
            return [];
        }
        $fits = fn (string $s) => $fm->getTextWidth($s, $font, $size) <= $width;
        $lines = [];
        $rest = $text;
        while ($rest !== '' && count($lines) < $maxLines) {
            $last = count($lines) === $maxLines - 1;
            if ($fits($rest)) {
                $lines[] = $rest;
                $rest = '';
                break;
            }
            // Ambil sebanyak mungkin karakter yang muat; mundur ke batas kata bila ada.
            $lo = 1;
            $hi = mb_strlen($rest);
            while ($lo < $hi) {
                $mid = intdiv($lo + $hi + 1, 2);
                if ($fits(mb_substr($rest, 0, $mid) . ($last ? '...' : ''))) {
                    $lo = $mid;
                } else {
                    $hi = $mid - 1;
                }
            }
            $n = $lo;
            $cut = mb_substr($rest, 0, $n);
            if (!$last) {
                $sp = mb_strrpos($cut, ' ');
                if ($sp !== false && $sp > $n * 0.5) {
                    $cut = mb_substr($rest, 0, $sp);
                    $n = $sp;
                }
            }
            $lines[] = rtrim($cut) . ($last ? '...' : '');
            $rest = ltrim(mb_substr($rest, $n));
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
     * @return array<string,mixed>|null null bila karyawan atau project tidak ada
     */
    public function build(int $employeeId, int $projectId, int $year, int $month): ?array
    {
        $s = self::settings();

        $emp = DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.employee_id', $employeeId)
            ->first(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name']);
        $project = DB::table('delivery_projects')->where('id', $projectId)->first([
            'id', 'id_delivery_list', 'name', 'description', 'io_number', 'client_id', 'project_manager_id', 'co_pm_id',
        ]);
        if (!$emp || !$project) {
            return null;
        }

        $customer = $project->client_id
            ? DB::table('customer_basic_data')->where('customer_id', $project->client_id)->value('name_1')
            : null;
        $member = DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $projectId)->where('employee_id', $employeeId)
            ->orderByDesc('id')->first(['module', 'role']);

        $range = ReportingPeriod::dateRange($year, $month);
        $start = $range['start']->copy()->startOfDay();
        $end   = $range['end']->copy()->startOfDay();

        $entries = DB::table('timesheets')
            ->where('employee_id', $employeeId)
            ->where('delivery_projects_id', $projectId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNull('deleted_at')
            ->orderBy('date')->orderBy('start_time')
            ->get(['id', 'date', 'start_time', 'end_time', 'duration_minutes', 'presence', 'location', 'description', 'notes', 'status', 'approved_by', 'is_billable']);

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
                $locations = array_unique(array_filter(array_map(fn ($e) => trim((string) $e->location), $list)));
                $acts      = array_filter(array_map(fn ($e) => trim((string) $e->description), $list));
                $loc = implode(', ', $locations);
                $act = implode('; ', $acts);
                $row['from']  = substr((string) min(array_map(fn ($e) => $e->start_time, $list)), 0, 5);
                $row['to']    = substr((string) max(array_map(fn ($e) => $e->end_time, $list)), 0, 5);
                $row['total'] = self::hours($mins);
                $row['presence'] = in_array('Onsite', $presences, true) ? 'Onsite' : (reset($presences) ?: '');
                $row['location_full'] = $loc;
                $row['activity_full'] = $act;
                $row['over_location'] = mb_strlen($loc) > $s['limit_location'];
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
        $pmName = $this->projectManagerName($project);

        return [
            'employee_id' => (int) $emp->employee_id,
            'project_id'  => (int) $project->id,
            'year' => $year, 'month' => $month,
            'layout' => ['activity' => $s['layout_activity'], 'location' => $s['layout_location']],
            'limits' => [
                'activity' => $s['limit_activity'], 'location' => $s['limit_location'],
            ],
            'header' => [
                'eci'      => self::cut($emp->eci, self::TEXT_MAX),
                'name'     => self::cut($preparedBy, self::TEXT_MAX),
                'module'   => self::cut($member->module ?? '', self::TEXT_MAX),
                'role'     => self::cut($member->role ?? '', self::TEXT_MAX),
                'project'  => self::cut(trim(($project->id_delivery_list ? $project->id_delivery_list . ' & ' : '') . ($project->name ?? '')), self::TEXT_MAX),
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
            'prepared_title' => in_array($member->role ?? '', ['Project Manager', 'Co Project Manager', 'Project Admin'], true) ? $member->role : 'SAP Consultant',
            'approved_title' => $approver ? self::cut($approver['title'], 40) : '',
            'approver'    => $approver,
            'statuses'    => $statuses,
            'range'       => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
        ];
    }

    /**
     * Approver di form: PM project, lalu Co PM, lalu Lead project, terakhir
     * karyawan cadangan dari pengaturan (mis. Arbin). Karyawan pemilik timesheet
     * ($excludeId) dilewati: seseorang tidak menyetujui timesheet-nya sendiri.
     *
     * @return array{id:int,name:string,source:string,title:string}|null
     */
    public function approverFor(object $project, ?int $fallbackId, ?int $excludeId = null): ?array
    {
        $pivot = fn (string $role) => fn () => DB::table('delivery_project_employee')
            ->where('delivery_projects_id', $project->id)->where('role', $role)
            ->whereNotNull('employee_id')->orderBy('id')->value('employee_id');

        // Kandidat dibuat malas (closure) supaya query hanya jalan sampai approver ditemukan.
        $candidates = [
            ['project_manager', fn () => $project->project_manager_id ?? null],
            ['project_manager', $pivot('Project Manager')],
            ['co_project_manager', fn () => $project->co_pm_id ?? null],
            ['co_project_manager', $pivot('Co Project Manager')],
            ['lead', $pivot('Lead')],
            ['fallback', fn () => $fallbackId],
        ];

        foreach ($candidates as [$src, $resolve]) {
            $id = $resolve();
            if ($id && (int) $id !== $excludeId && ($name = $this->employeeName((int) $id))) {
                return ['id' => (int) $id, 'name' => $name, 'source' => $src, 'title' => $this->approverTitle($src)];
            }
        }

        return null;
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
