<?php

namespace Database\Seeders;

use App\Models\ReportingPeriod;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data uji tab Support pada Timesheet Review: akun SUPPORT*, customer, support, tiket, dan
 * timesheet karangan. Tidak butuh seeder demo lain. Semua nama akun berakhiran (TEST), tiket
 * berawalan TSSUP-, deskripsi berawalan [TEST]; dihapus oleh TimesheetSupportDemoCleanupSeeder.
 *
 *   php artisan db:seed --class=TimesheetSupportDemoSeeder
 *   php artisan db:seed --class=TimesheetSupportDemoCleanupSeeder
 *
 * Aman diulang dan menolak berjalan di production.
 */
class TimesheetSupportDemoSeeder extends Seeder
{
    public const TICKET_PREFIX = 'TSSUP-';

    public const CUSTOMER_CODES = ['TSSUP-CUST-1', 'TSSUP-CUST-2'];

    public const SUPPORT_ROLE = 'Timesheet Support Reviewer';

    public const SETTINGS_ROLE = 'Timesheet Support Demo Settings';

    /** Penanda pada nick_name; cleanup hanya menghapus karyawan yang memilikinya. */
    public const MARKER = 'tssup-';

    public const PASSWORD = 'password123';

    /** ECI (juga username) => [nama depan, nama belakang, posisi, role tambahan] */
    public const ACCOUNTS = [
        'SUPPORT'    => ['Reviewer Support', '(TEST)', 'Timesheet Reviewer', [self::SUPPORT_ROLE, self::SETTINGS_ROLE]],
        'SUPPORTAPP' => ['Manager Support', '(TEST)', 'Support Manager', []],
        // Approver uji dengan role seperti kepala Delivery Support (Antonius Cahyadi) dan tanda tangan karangan.
        'SUPPORTPM'  => ['Antonius Cahyadi', 'Sutanto (TEST)', 'HEAD OF DELIVERY SUPPORT & HELPDESK', ['Delivery Support Head', 'EC Head', 'Delivery Operation Head', 'Customer Access Administrator']],
        'SUPPORTUSER' => ['Konsultan Uji', '(TEST)', 'SAP Consultant', []],
        'SUPPORT1'   => ['Support Satu', '(TEST)', 'SAP Consultant', []],
        'SUPPORT2'   => ['Support Dua', '(TEST)', 'SAP Consultant', []],
        'SUPPORT3'   => ['Support Tiga', '(TEST)', 'SAP Consultant', []],
        'SUPPORT4'   => ['Support Empat', '(TEST)', 'SAP Consultant', []],
    ];

    private const BASE_ROLES = ['User System Registered', 'EC User'];

    private const SETTINGS_SLUGS = [
        'calendar', 'calendar.timesheet-review', 'calendar.timesheet-review.support', 'calendar.timesheet-review.support.settings',
        'master', 'master.employee-signature', 'master.employee-signature.upload', 'master.employee-signature.bulk', 'master.employee-signature.delete',
    ];

    /** [nomor, customer (0 atau 1), IO Number, judul] */
    private const TICKETS = [
        ['TSSUP-0001', 0, 'IO-SUP-2601', 'Error posting invoice FI'],
        ['TSSUP-0002', 0, 'IO-SUP-2601', 'Laporan stok tidak sesuai'],
        ['TSSUP-0003', 1, 'IO-SUP-2602', 'Authorization role baru'],
        ['TSSUP-0004', 1, 'IO-SUP-2602', 'Perubahan layout form cetak'],
        ['TSSUP-0005', 0, null, 'Pertanyaan proses closing bulanan (tanpa support)'],
        ['TSSUP-0006', 1, 'IO-SUP-2603-LONG-NUMBER-DEMO-0001', 'Tiket dengan IO Number panjang'],
    ];

    private const TASKS = [
        'Analisa error posting dokumen dan koreksi konfigurasi akun',
        'Pendampingan user menjalankan proses closing bulanan',
        'Perbaikan laporan stok dan validasi hasil dengan user',
        'Penyesuaian otorisasi role sesuai permintaan user',
        'Pengujian perbaikan di sistem QA dan dokumentasi hasil uji',
        'Rapat koordinasi dengan user untuk klarifikasi masalah',
    ];

    private const LONG_TASK = 'Investigasi mendalam atas selisih saldo antara laporan buku besar dan sub ledger pada beberapa company code, termasuk pengecekan dokumen reklasifikasi, jurnal koreksi manual, dan pencocokan ulang saldo akhir bulan bersama tim finance klien sampai seluruh selisih terjelaskan dan disetujui.';

    public function run(): void
    {
        if (app()->environment('production') && getenv('ALLOW_TIMESHEET_DEMO') !== '1') {
            $this->command->error('Ditolak: APP_ENV=production.');

            return;
        }
        foreach (array_merge(['User System Registered', 'EC User', self::SUPPORT_ROLE]) as $role) {
            if (!DB::table('employee_role')->where('name', $role)->exists()) {
                $this->command->error("Role \"{$role}\" belum ada. Jalankan php artisan migrate lebih dulu.");

                return;
            }
        }
        foreach (array_keys(self::ACCOUNTS) as $eci) {
            if (DB::table('employee')->where('eci', $eci)->exists() && !TimesheetSupportDemoCleanupSeeder::ownIds([$eci])) {
                $this->command->error("ECI {$eci} sudah dipakai data asli. Tidak ada yang diubah.");

                return;
            }
        }
        (new TimesheetSupportDemoCleanupSeeder())->run();

        $ids = [];
        DB::transaction(function () use (&$ids) {
            $ids = $this->accounts();
            $now = now();
            $customers = [];
            foreach (self::CUSTOMER_CODES as $i => $code) {
                $id = DB::table('customer')->insertGetId(['customer_code' => $code, 'created_at' => $now, 'updated_at' => $now], 'customer_id');
                DB::table('customer_basic_data')->insert(['customer_id' => $id, 'created_at' => $now, 'updated_at' => $now,
                    'name_1' => $i === 0 ? 'PT Dummy Support Nusantara (TEST)' : 'PT Dummy Support Dengan Nama Perusahaan Yang Sangat Panjang Sekali Melebihi Panduan (TEST)']);
                $customers[$i] = $id;
            }

            $tickets = [];
            $supports = [];
            foreach (self::TICKETS as [$number, $c, $io, $subject]) {
                $tickets[$number] = DB::table('ticket')->insertGetId([
                    'ticket_number' => $number, 'customer_id' => $customers[$c], 'subject' => '[TEST] ' . $subject, 'description' => $subject . '. Data uji demo.',
                    'ticket_type' => 'Incident', 'status' => 'open', 'ticket_priority' => 'Medium', 'channel' => 'email', 'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($io) {
                    $supports[$io] ??= DB::table('delivery_support')->insertGetId([
                        'name' => 'TSSUP DEMO ' . $io, 'type' => 'AMS', 'client_id' => $customers[$c], 'io_number' => $io, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('delivery_support_activities')->insert([
                        'delivery_support_id' => $supports[$io], 'ticket_id' => $tickets[$number], 'name' => $subject, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $now = ReportingPeriod::periodFor(Carbon::today());
            $prevDate = Carbon::create($now['year'], $now['month'], 1)->subMonth();
            $prev = ReportingPeriod::dateRange($prevDate->year, $prevDate->month);
            $cur = ReportingPeriod::dateRange($now['year'], $now['month']);

            $rows = [];
            // [ECI, rentang, jumlah hari, status pola, tiket yang dipakai, teks panjang?]
            $plan = [
                ['SUPPORT2', $prev, 8, ['submitted', 'approved', 'draft', 'rejected'], ['TSSUP-0001', 'TSSUP-0002', 'TSSUP-0005'], false],
                ['SUPPORT3', $prev, 30, ['approved'], ['TSSUP-0001', 'TSSUP-0002', 'TSSUP-0003', 'TSSUP-0004', 'TSSUP-0006'], true],
                ['SUPPORT1', $prev, 8, ['approved'], ['TSSUP-0001', 'TSSUP-0003'], false],
                ['SUPPORTUSER', $prev, 6, ['approved'], ['TSSUP-0002', 'TSSUP-0004'], false],
                ['SUPPORT4', $cur, 5, ['submitted', 'draft'], ['TSSUP-0002', 'TSSUP-0004'], false],
            ];
            foreach ($plan as [$eci, $range, $count, $statuses, $ticketNos, $long]) {
                $days = [];
                for ($d = $range['start']->copy()->startOfDay(); $d->lte($range['end']) && $d->lt(Carbon::today()) && count($days) < $count; $d->addDay()) {
                    if (!$d->isWeekend()) {
                        $days[] = $d->copy();
                    }
                }
                foreach ($days as $i => $day) {
                    $no = $ticketNos[$i % count($ticketNos)];
                    $status = $statuses[$i % count($statuses)];
                    $period = ReportingPeriod::periodFor($day);
                    $slots = [['08:00', '12:00', 240], ['13:00', '16:30', 210]];
                    // DEMO22: hari pertama dua baris pada tiket yang sama (uji tidak menggandakan jam).
                    foreach ($slots as $s => [$from, $to, $mins]) {
                        $ticket = ($eci === 'SUPPORT1' && $i === 0) ? 'TSSUP-0001' : ($s === 0 ? $no : $ticketNos[($i + 1) % count($ticketNos)]);
                        $rows[] = [
                            'employee_id' => $ids[$eci], 'delivery_projects_id' => null, 'ticket_id' => $tickets[$ticket],
                            'is_non_project' => 0, 'is_without_activity' => 1,
                            'date' => $day->toDateString(), 'start_time' => $from . ':00', 'end_time' => $to . ':00', 'duration_minutes' => $mins,
                            'period_year' => $period['year'], 'period_month' => $period['month'],
                            'presence' => $i % 3 === 0 ? 'onsite' : 'remote', 'activity_type' => 'support',
                            'description' => ($long && $i % 9 === 4 && $s === 0) ? '[TEST] ' . self::LONG_TASK : '[TEST] ' . self::TASKS[($i + $s) % count(self::TASKS)],
                            'is_billable' => 0, 'status' => $status,
                            'approved_by' => $status === 'approved' ? $ids['SUPPORTAPP'] : null,
                            'approved_at' => $status === 'approved' ? $day->copy()->addDay()->setTime(10, 0) : null,
                            'rejection_reason' => $status === 'rejected' ? 'Deskripsi kurang jelas (data uji).' : null,
                            'created_at' => $day->copy()->setTime(17, 5), 'updated_at' => $day->copy()->setTime(17, 5),
                        ];
                    }
                }
            }
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('timesheets')->insert($chunk);
            }
        });
        $this->signatures($ids);

        $this->command->info('Data uji Support dibuat. Login SUPPORT (reviewer penuh), SUPPORTPM (approver seperti Antonius), SUPPORTUSER atau SUPPORT1 sampai SUPPORT4, password password123.');
    }

    /** @return array<string,int> ECI => employee_id */
    private function accounts(): array
    {
        $now = now();
        $settingsRole = DB::table('employee_role')->insertGetId([
            'name' => self::SETTINGS_ROLE, 'description' => 'Sementara untuk uji: Settings Support dan Employee Signatures.', 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (DB::table('menu')->whereIn('slug', self::SETTINGS_SLUGS)->pluck('id') as $menuId) {
            DB::table('role_menu')->insert(['role_id' => $settingsRole, 'menu_id' => $menuId, 'can_view' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $roles = DB::table('employee_role')->pluck('id', 'name');
        $ids = [];
        foreach (self::ACCOUNTS as $eci => [$first, $last, $position, $extra]) {
            $id = DB::table('employee')->insertGetId(['eci' => $eci, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('employee_basic_data')->insert([
                'employee_id' => $id, 'first_name' => $first, 'last_name' => $last, 'nick_name' => self::MARKER . strtolower($eci),
                'position' => $position, 'block' => 0, 'deletion_flag' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('auth_users')->insert([
                'employee_id' => $id, 'username' => $eci, 'password' => Hash::make(self::PASSWORD),
                'is_active' => 1, 'is_already_cp' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ([...self::BASE_ROLES, ...$extra] as $role) {
                DB::table('employee_role_assignment')->insert(['employee_id' => $id, 'role_id' => $roles[$role], 'created_at' => $now, 'updated_at' => $now]);
            }
            Cache::forget("perm_slugs_{$id}");
            $ids[$eci] = $id;
        }

        return $ids;
    }

    /** Tanda tangan karangan di master data untuk semua akun, supaya Generate signature bisa diuji. */
    private function signatures(array $ids): void
    {
        foreach (self::ACCOUNTS as $eci => [$first, $last]) {
            $img = imagecreatetruecolor(360, 120);
            imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
            $ink = imagecolorallocate($img, 20, 40, 120);
            imagesetthickness($img, 3);
            $h = crc32($eci);
            [$x, $y] = [20, 70];
            for ($i = 0; $i < 22; $i++) {
                $nx = $x + 14;
                $ny = 25 + (($h >> ($i % 24)) + $i * 37) % 75;
                imageline($img, $x, $y, $nx, $ny, $ink);
                [$x, $y] = [$nx, $ny];
            }
            imageline($img, 30, 100, 320, 90, $ink);
            imagestring($img, 4, 30, 103, "{$first} {$last}", $ink);
            $file = tempnam(sys_get_temp_dir(), 'tss');
            imagepng($img, $file);
            try {
                app(\App\Services\MasterSignatureService::class)->store($ids[$eci], $file);
            } finally {
                @unlink($file);
            }
        }
    }
}
