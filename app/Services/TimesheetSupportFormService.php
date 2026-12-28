<?php

namespace App\Services;

use App\Models\AppConfig;
use App\Models\ReportingPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun data form "Timesheet Tiket - Internal EC" untuk satu karyawan dan satu
 * periode (21 s.d. 20). Satu baris per entri timesheet Support (entri yang terhubung
 * ke tiket, tanpa project). Dipakai bersama oleh pratinjau, export Excel, dan PDF.
 *
 * Performa: entri diambil sekali, lalu tiket, customer, dan support dicari dengan
 * satu whereIn per jenis (tanpa query per baris). Join ke support lewat subquery
 * MIN per tiket supaya tiket yang terhubung ke lebih dari satu activity tidak
 * menggandakan baris maupun jam.
 */
class TimesheetSupportFormService
{
    public const CACHE_KEY = 'timesheet_review_support_settings';

    public const ROLE_TEXT = 'SAP Consultant';

    /** Pengaman data ganjil saja; teks tidak pernah dipotong di bawah ini. */
    private const TEXT_MAX = 300;

    public const DEFAULTS = [
        'approver_employee_id'    => null,
        'approver_title'          => 'Support Manager',
        'coordinator_employee_id' => null,
        // Panduan karakter per kolom. Teks lebih panjang tetap tercetak utuh (baris bertambah).
        'limit_ticket'            => 12,
        'limit_customer'          => 60,
        'limit_io'                => 20,
        'limit_activity'          => 130,
        // Nomor form: mati bawaan. Bila dinyalakan, nomor bertambah sendiri saat form pertama kali di-export.
        'form_number_enabled'     => 0,
        'form_number_prefix'      => 'TS-',
        'form_number_next'        => 1,
    ];

    /** Batas rentang yang masih wajar untuk pengaturan panduan karakter. */
    public const LIMIT_RANGE = [
        'limit_ticket'   => [8, 20],
        'limit_customer' => [20, 120],
        'limit_io'       => [10, 30],
        'limit_activity' => [40, 300],
    ];

    public static function settings(): array
    {
        $stored = Cache::remember(self::CACHE_KEY, 300, fn () => AppConfig::where('key', 'like', 'timesheet_review_support.%')->pluck('value', 'key')->all());
        $out = [];
        foreach (self::DEFAULTS as $k => $default) {
            $v = $stored['timesheet_review_support.' . $k] ?? null;
            $out[$k] = ($v === null || $v === '') ? $default : $v;
        }
        foreach (['approver_employee_id', 'coordinator_employee_id'] as $k) {
            $out[$k] = $out[$k] ? (int) $out[$k] : null;
        }
        foreach (self::LIMIT_RANGE as $k => [$min, $max]) {
            $out[$k] = max($min, min($max, (int) $out[$k]));
        }
        $out['form_number_enabled'] = (int) ((string) $out['form_number_enabled'] === '1');
        $out['form_number_next'] = max(1, (int) $out['form_number_next']);
        $out['form_number_prefix'] = mb_substr(trim((string) $out['form_number_prefix']), 0, 12);
        $out['approver_title'] = mb_substr(trim((string) $out['approver_title']) ?: self::DEFAULTS['approver_title'], 0, 40);

        return $out;
    }

    public static function forgetSettings(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** "TS-04/2026": awalan, nomor (minimal 2 digit), tahun akhir periode. */
    public static function formatNumber(string $prefix, int $number, int $year): string
    {
        return sprintf('%s%02d/%d', $prefix, $number, $year);
    }

    /** Nomor yang sudah diberikan untuk form ini, atau null. */
    public static function assignedNumber(int $employeeId, int $year, int $month): ?string
    {
        $n = DB::table('timesheet_support_forms')->where(['employee_id' => $employeeId, 'period_year' => $year, 'period_month' => $month])->value('form_number');

        return $n ? self::formatNumber(self::settings()['form_number_prefix'], (int) $n, $year) : null;
    }

    /**
     * Nomor form: bila penomoran mati, null. Bila nyala, form yang belum bernomor diberi nomor berikutnya
     * (naik 1) dalam satu transaksi dengan kunci baris, supaya dua export bersamaan tidak memakai nomor sama.
     */
    public static function numberFor(int $employeeId, int $year, int $month): ?string
    {
        $s = self::settings();
        if (!$s['form_number_enabled']) {
            return null;
        }
        $scope = ['employee_id' => $employeeId, 'period_year' => $year, 'period_month' => $month];
        $existing = DB::table('timesheet_support_forms')->where($scope)->value('form_number');
        if ($existing) {
            return self::formatNumber($s['form_number_prefix'], (int) $existing, $year);
        }

        $number = DB::transaction(function () use ($scope) {
            $key = 'timesheet_review_support.form_number_next';
            $row = DB::table('app_configs')->where('key', $key)->lockForUpdate()->first();
            $next = max(1, (int) ($row->value ?? self::DEFAULTS['form_number_next']));
            // Jaga dari nomor ganda bila pengaturan diturunkan: lewati nomor yang sudah terpakai.
            $used = (int) DB::table('timesheet_support_forms')->max('form_number');
            $next = max($next, $used + 1);
            DB::table('timesheet_support_forms')->insert($scope + ['form_number' => $next, 'created_at' => now(), 'updated_at' => now()]);
            if ($row) {
                DB::table('app_configs')->where('key', $key)->update(['value' => (string) ($next + 1), 'updated_at' => now()]);
            } else {
                DB::table('app_configs')->insert(['key' => $key, 'value' => (string) ($next + 1), 'description' => 'Timesheet Review Support', 'created_at' => now(), 'updated_at' => now()]);
            }

            return $next;
        });
        self::forgetSettings();

        return self::formatNumber($s['form_number_prefix'], $number, $year);
    }

    /** Entri Support satu karyawan pada rentang tanggal: terhubung ke tiket, bukan ke project. */
    public static function entries(int $employeeId, string $from, string $to)
    {
        return DB::table('timesheets as t')
            ->leftJoin('ticket as k', 'k.ticket_id', '=', 't.ticket_id')
            ->where('t.employee_id', $employeeId)
            ->whereNull('t.deleted_at')->whereNull('t.delivery_projects_id')->whereNotNull('t.ticket_id')
            ->whereBetween('t.date', [$from, $to])
            ->orderBy('t.date')->orderBy('t.start_time')->orderBy('t.id')
            ->get(['t.id', 't.date', 't.start_time', 't.end_time', 't.duration_minutes', 't.presence', 't.description', 't.status', 't.md_consumed', 't.ticket_id', 'k.ticket_number', 'k.customer_id']);
    }

    /**
     * @return array<string,mixed>|null null bila karyawan tidak ada
     */
    public function build(int $employeeId, int $year, int $month): ?array
    {
        $s = self::settings();
        $emp = DB::table('employee as e')
            ->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.employee_id', $employeeId)
            ->first(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name']);
        if (!$emp) {
            return null;
        }

        $range = ReportingPeriod::dateRange($year, $month);
        $start = $range['start']->copy()->startOfDay();
        $end   = $range['end']->copy()->startOfDay();
        $entries = self::entries($employeeId, $start->toDateString(), $end->toDateString());

        // Support dan customer: satu pencarian per jenis untuk semua tiket di periode ini.
        $ticketIds = $entries->pluck('ticket_id')->unique()->values()->all();
        $supports = $this->supportsByTicket($ticketIds);
        $customerIds = $entries->pluck('customer_id')->merge(collect($supports)->pluck('client_id'))->filter()->unique()->values()->all();
        $customers = $this->customerNames($customerIds);

        $rows = [];
        $minutes = 0.0;
        $dates = [];
        $over = 0;
        foreach ($entries as $e) {
            $sup = $supports[$e->ticket_id] ?? null;
            $customerId = $e->customer_id ?: ($sup->client_id ?? null);
            $row = [
                'id'       => (int) $e->id,
                'ticket_id' => (int) $e->ticket_id,
                'md' => $e->md_consumed !== null ? rtrim(rtrim(number_format((float) $e->md_consumed, 2, '.', ''), '0'), '.') : '',
                'presence_raw' => strtolower((string) $e->presence),
                'description' => (string) $e->description,
                'date'     => substr((string) $e->date, 0, 10),
                'label'    => Carbon::parse($e->date)->format('d.m.Y'),
                'from'     => substr((string) $e->start_time, 0, 5),
                'to'       => substr((string) $e->end_time, 0, 5),
                'total'    => TimesheetFormService::hours((float) $e->duration_minutes),
                'ticket'   => $e->ticket_number ?: '#' . $e->ticket_id,
                'customer' => $customerId ? ($customers[$customerId] ?? '') : '',
                'io'       => trim((string) ($sup->io_number ?? '')) ?: '-',
                'presence' => TimesheetFormService::presenceLabel($e->presence),
                'activity' => trim(preg_replace('/\s+/u', ' ', (string) $e->description)),
                'status'   => $e->status,
            ];
            $row['over'] = array_keys(array_filter([
                'ticket'   => mb_strlen($row['ticket']) > $s['limit_ticket'],
                'customer' => mb_strlen($row['customer']) > $s['limit_customer'],
                'io'       => mb_strlen($row['io']) > $s['limit_io'],
                'activity' => mb_strlen($row['activity']) > $s['limit_activity'],
            ]));
            $over += $row['over'] ? 1 : 0;
            $rows[] = $row;
            $minutes += (float) $e->duration_minutes;
            $dates[$row['date']] = true;
        }

        $name = TimesheetFormService::personName($emp->first_name, $emp->last_name);
        $approver = $this->approverFor($employeeId, $s);
        $coordinator = $this->personName($s['coordinator_employee_id']);

        return [
            'employee_id' => (int) $emp->employee_id,
            'year' => $year, 'month' => $month,
            'file_name' => \App\Support\ExportFileName::make($name, 'Support', sprintf('%04d-%02d', $year, $month)),
            'limits' => array_intersect_key($s, array_flip(array_keys(self::LIMIT_RANGE))),
            'header' => [
                'eci'    => TimesheetFormService::cut($emp->eci, self::TEXT_MAX),
                'name'   => TimesheetFormService::cut($name, self::TEXT_MAX),
                'role'   => self::ROLE_TEXT,
                'period' => $start->format('d M Y') . ' - ' . $end->format('d M Y'),
                'pm'     => TimesheetFormService::cut($coordinator, self::TEXT_MAX),
            ],
            'form_number' => self::assignedNumber($employeeId, $year, $month),
            'form_number_enabled' => (bool) $s['form_number_enabled'],
            'rows' => $rows,
            'over_count' => $over,
            'total_days' => count($dates),
            'total_hours' => TimesheetFormService::hours($minutes),
            'prepared_by' => TimesheetFormService::cut($name, self::TEXT_MAX),
            'prepared_title' => self::ROLE_TEXT,
            'approved_by' => $approver ? TimesheetFormService::cut($approver['name'], self::TEXT_MAX) : '',
            'approved_title' => $approver ? $s['approver_title'] : '',
            'approver' => $approver,
            'statuses' => $entries->pluck('status')->unique()->values()->all(),
            'holidays' => DB::table('holidays')->where('is_active', 1)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->pluck('name', 'date')->all(),
            'range' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
        ];
    }

    /** Approved By dari Settings. Karyawan tidak menyetujui timesheet-nya sendiri. */
    public function approverFor(int $employeeId, ?array $s = null): ?array
    {
        $s ??= self::settings();
        $id = $s['approver_employee_id'];
        if (!$id || $id === $employeeId) {
            return null;
        }
        $name = $this->personName($id);

        return $name === '' ? null : ['id' => $id, 'name' => $name, 'title' => $s['approver_title']];
    }

    /**
     * Satu support per tiket: yang terkecil id-nya lewat activity.
     * @return array<int,object> [ticket_id => {io_number, client_id}]
     */
    private function supportsByTicket(array $ticketIds): array
    {
        if (!$ticketIds) {
            return [];
        }
        $pick = DB::table('delivery_support_activities')->whereIn('ticket_id', $ticketIds)->whereNotNull('delivery_support_id')
            ->groupBy('ticket_id')->selectRaw('ticket_id, MIN(delivery_support_id) AS support_id')->pluck('support_id', 'ticket_id');
        $supportIds = $pick->values()->unique()->values()->all();
        $rows = $supportIds ? DB::table('delivery_support')->whereIn('id', $supportIds)->get(['id', 'io_number', 'client_id'])->keyBy('id') : collect();

        $out = [];
        foreach ($ticketIds as $tid) {
            $sid = $pick[$tid] ?? null;
            if ($sid && isset($rows[$sid])) {
                $out[$tid] = $rows[$sid];
            }
        }

        return $out;
    }

    /** @return array<int,string> [customer_id => nama] */
    private function customerNames(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        foreach (DB::table('customer_basic_data')->whereIn('customer_id', $ids)->orderBy('customer_id')->get(['customer_id', 'name_1', 'name_2']) as $c) {
            $out[$c->customer_id] ??= trim(trim((string) $c->name_1) . ' ' . trim((string) $c->name_2));
        }

        return $out;
    }

    private array $names = [];

    private function personName(?int $id): string
    {
        if (!$id) {
            return '';
        }
        if (!isset($this->names[$id])) {
            $r = DB::table('employee_basic_data')->where('employee_id', $id)->first(['first_name', 'last_name']);
            $this->names[$id] = TimesheetFormService::personName($r->first_name ?? '', $r->last_name ?? '');
        }

        return $this->names[$id];
    }

    /** PDF portrait A4, banyak halaman, watermark dan nomor halaman di tiap halaman. */
    public static function pdf(array $form): \Barryvdh\DomPDF\PDF
    {
        foreach (['prepared', 'approved'] as $role) {
            if ($image = TimesheetFormService::signatureImage($form['signatures'][$role]['file'] ?? null)) {
                $form['signature_images'][$role] = $image;
            }
        }
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('calendar.timesheet-review-support-pdf', ['form' => $form])->setPaper('a4', 'portrait');
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $dompdf->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas, $fm) {
            $font = $fm->getFont('helvetica');
            $canvas->set_opacity(TimesheetFormService::WATERMARK_OPACITY);
            foreach (['DATA', 'CONFIDENTIAL', 'TIMESHEET', 'From', 'ECLECTIC', 'CONSULTING'] as $i => $word) {
                $x = ($canvas->get_width() - $fm->getTextWidth($word, $font, 70)) / 2;
                $canvas->text($x, 130 + $i * 98, $word, $font, 70, [0, 0, 0]);
            }
            $canvas->set_opacity(1);
            $label = "Page {$pageNumber} of {$pageCount}";
            $canvas->text($canvas->get_width() - 54 - $fm->getTextWidth($label, $font, 7), $canvas->get_height() - 12, $label, $font, 7, [0.35, 0.35, 0.35]);
        });

        return $pdf;
    }
}
