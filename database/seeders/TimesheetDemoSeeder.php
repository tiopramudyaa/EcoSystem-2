<?php

namespace Database\Seeders;

use App\Models\ReportingPeriod;
use App\Services\MasterSignatureService;
use App\Services\TimesheetSignatureService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data uji Timesheet Review untuk server dev: akun, project, planning, dan timesheet
 * yang terisi lengkap. Semua data berciri TSDEMO dan dihapus oleh TimesheetDemoCleanupSeeder.
 *
 *   php artisan db:seed --class=TimesheetDemoSeeder
 *   php artisan db:seed --class=TimesheetDemoCleanupSeeder
 *
 * Aman diulang: data demo lama dibuang dulu. Tidak dipanggil dari DatabaseSeeder dan
 * menolak berjalan di production, karena akunnya memakai password yang sama dan mudah.
 */
class TimesheetDemoSeeder extends Seeder
{
    public const PASSWORD = 'password123';

    /** Penanda pada nick_name; cleanup hanya menghapus karyawan yang memilikinya. */
    public const MARKER = 'tsdemo-';

    public const CUSTOMER_CODE = 'TSDEMO-CUST';

    public const PROJECTS = ['TSDEMO-01', 'TSDEMO-02'];

    public const SETTINGS_ROLE = 'Timesheet Demo Settings';

    private const BASE_ROLES = ['User System Registered', 'EC User', 'Delivery Project User'];

    /** ECI => [nama depan, nama belakang, posisi, role tambahan] */
    public const ACCOUNTS = [
        'DEMO01'    => ['Andi', 'Pratama', 'ABAP Consultant', []],
        'DEMO02'    => ['Sari', 'Wulandari', 'SAP FI Consultant', []],
        'DEMO03'    => ['Budi', 'Santoso', 'SAP MM Consultant', []],
        'DEMOPM'    => ['Rina', 'Kartika', 'Project Manager', ['Delivery Project Head']],
        'DEMOREV'   => ['Dewi', 'Lestari', 'Timesheet Reviewer', ['Timesheet Reviewer']],
        'DEMOADMIN' => ['Agus', 'Setiawan', 'Timesheet Admin', ['Timesheet Reviewer', self::SETTINGS_ROLE]],
    ];

    private const SETTINGS_SLUGS = [
        'calendar', 'calendar.timesheet-review', 'calendar.timesheet-review.settings',
        'master', 'master.employee-signature', 'master.employee-signature.upload',
        'master.employee-signature.bulk', 'master.employee-signature.delete',
    ];

    /** Titik peta per project: [latitude, longitude, alamat] */
    private const GPS = [
        [-6.3054, 107.1553, 'Kawasan Industri Jababeka, Cikarang (data contoh)'],
        [-6.2349, 106.9896, 'Bekasi Barat, Kota Bekasi (data contoh)'],
    ];

    /** Anggota: ECI => [project (indeks PROJECTS), module, lokasi onsite, uraian kerja] */
    private const WORK = [
        'DEMO01' => [0, 'ABAP', 'Kantor Klien Cikarang', [
            'Analisa kebutuhan report penjualan ZSD_R012',
            'Susun functional spec report penjualan ZSD_R012',
            'Develop program ZSD_R012 bagian seleksi data',
            'Develop tampilan ALV dan export Excel ZSD_R012',
            'Unit test ZSD_R012 dan perbaikan hasil temuan',
            'Develop Smartform invoice ZSF_F003',
            'Perbaikan bug hasil SIT pada program ZSD_R012',
            'Dokumentasi technical spec dan test script',
        ]],
        'DEMO02' => [0, 'FI', 'Kantor Klien Cikarang', [
            'Workshop kebutuhan proses account payable',
            'Konfigurasi payment term dan house bank',
            'Uji jurnal otomatis pembelian dan pembayaran',
            'Susun test script modul FI untuk SIT',
            'Validasi saldo awal GL untuk data migrasi',
            'Pendampingan key user saat UAT modul FI',
            'Perbaikan konfigurasi pajak hasil UAT',
            'Susun user manual proses closing bulanan',
        ]],
        'DEMO03' => [1, 'MM', 'Gudang Klien Bekasi', [
            'Analisa proses purchase requisition ke PO',
            'Konfigurasi release strategy purchase order',
            'Uji goods receipt dan invoice verification',
            'Siapkan template migrasi material master',
            'Validasi hasil load data material dan vendor',
            'Pelatihan key user proses inventory',
            'Perbaikan temuan SIT pada stock transfer',
            'Susun dokumen blueprint modul MM',
        ]],
    ];

    public function run(): void
    {
        if (app()->environment('production') && getenv('ALLOW_TIMESHEET_DEMO') !== '1') {
            $this->command->error('Ditolak: APP_ENV=production. Untuk server dev yang memakai APP_ENV=production, jalankan dengan ALLOW_TIMESHEET_DEMO=1.');

            return;
        }
        foreach (['Delivery Project Head', 'Timesheet Reviewer', ...self::BASE_ROLES] as $role) {
            if (!DB::table('employee_role')->where('name', $role)->exists()) {
                $this->command->error("Role \"{$role}\" belum ada. Jalankan php artisan migrate (dan RoleSeeder) lebih dulu.");

                return;
            }
        }
        foreach (array_keys(self::ACCOUNTS) as $eci) {
            if (DB::table('employee')->where('eci', $eci)->exists() && !TimesheetDemoCleanupSeeder::demoIds([$eci])) {
                $this->command->error("ECI {$eci} sudah dipakai data asli. Tidak ada yang diubah.");

                return;
            }
        }

        $this->callSilent(TimesheetDemoCleanupSeeder::class);

        DB::transaction(function () {
            $ids = $this->accounts();
            $projects = $this->projects($ids);
            $this->timesheets($ids, $projects);
        });
        $this->signatures();

        Cache::forget(\App\Services\TimesheetFormService::CACHE_KEY);
        $this->command->info('Data demo Timesheet Review siap. Password semua akun: ' . self::PASSWORD);
        $this->command->table(['Username', 'Nama', 'Peran'], collect(self::ACCOUNTS)->map(
            fn ($a, $eci) => [$eci, "{$a[0]} {$a[1]}", $a[2]]
        )->values()->all());
    }

    /** @return array<string,int> ECI => employee_id */
    private function accounts(): array
    {
        $now = now();
        $settingsRole = DB::table('employee_role')->insertGetId([
            'name' => self::SETTINGS_ROLE, 'description' => 'Sementara untuk uji: pengaturan Timesheet Review dan Employee Signatures.',
            'created_at' => $now, 'updated_at' => $now,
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

    /** @return array<int,array{id:int,activities:int[]}> */
    private function projects(array $ids): array
    {
        $now = now();
        $customer = DB::table('customer')->insertGetId(['customer_code' => self::CUSTOMER_CODE, 'created_at' => $now, 'updated_at' => $now], 'customer_id');
        DB::table('customer_basic_data')->insert(['customer_id' => $customer, 'name_1' => 'PT Nusantara Demo Sejahtera', 'created_at' => $now, 'updated_at' => $now]);

        $out = [];
        foreach (['Implementasi SAP S/4HANA Finance dan Sales (Demo)', 'Rollout SAP MM dan Warehouse (Demo)'] as $i => $name) {
            $from = Carbon::today()->subYear()->toDateString();
            $to = Carbon::today()->addYear()->toDateString();
            $project = DB::table('delivery_projects')->insertGetId([
                'io_number' => self::PROJECTS[$i], 'name' => $name,
                'description' => 'Data uji Timesheet Review. Boleh dihapus.', 'client_id' => $customer,
                'project_manager_id' => $ids['DEMOPM'], 'project_type' => 'Implementation', 'category' => 'In Process',
                'status' => 'planning', 'is_closed' => 0, 'contract_start_date' => $from, 'contract_end_date' => $to,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $phase = DB::table('delivery_project_phases')->insertGetId([
                'delivery_projects_id' => $project, 'name' => 'Realization', 'order_sequence' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $activities = [];
            foreach (['Development and Configuration', 'Testing and Documentation'] as $n => $activity) {
                $activities[] = DB::table('delivery_project_activities')->insertGetId([
                    'delivery_projects_id' => $project, 'delivery_project_phase_id' => $phase, 'name' => $activity,
                    'order_sequence' => $n + 1, 'start_date' => $from, 'end_date' => $to, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $team = ['DEMOPM' => ['Management', 'Project Manager']];
            foreach (self::WORK as $eci => [$p, $module]) {
                if ($p === $i) {
                    $team[$eci] = [$module, 'Member'];
                }
            }
            foreach ($team as $eci => [$module, $role]) {
                DB::table('delivery_project_employee')->insert([
                    'delivery_projects_id' => $project, 'employee_id' => $ids[$eci], 'module' => $module, 'role' => $role,
                    'employee_type' => 'Internal', 'start_date' => $from, 'created_at' => $now, 'updated_at' => $now,
                ]);
                foreach ($activities as $activity) {
                    DB::table('activity_employee')->insert(['delivery_project_activity_id' => $activity, 'employee_id' => $ids[$eci], 'created_at' => $now, 'updated_at' => $now]);
                }
            }
            $out[$i] = ['id' => $project, 'activities' => $activities];
        }

        return $out;
    }

    /**
     * Periode sebelumnya terisi penuh dan approved. Periode berjalan terisi sampai hari ini:
     * lima hari kerja terakhir masih submitted supaya persetujuan bisa dicoba.
     */
    private function timesheets(array $ids, array $projects): void
    {
        [$previous, $current] = self::periods();
        $start = $previous['range']['start']->copy()->startOfDay();
        $holidays = DB::table('holidays')->where('is_active', 1)->whereDate('date', '>=', $start->toDateString())
            ->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $days = [];
        for ($d = $start->copy(); $d->lte(Carbon::today()); $d->addDay()) {
            if (!$d->isWeekend() && !isset($holidays[$d->toDateString()])) {
                $days[] = $d->copy();
            }
        }
        $recent = count($days) - 5;

        $rows = [];
        foreach (self::WORK as $eci => [$p, , $site, $tasks]) {
            foreach ($days as $i => $day) {
                $onsite = in_array($day->dayOfWeekIso, [2, 4], true);
                $period = ReportingPeriod::periodFor($day);
                $approved = $i < $recent || $day->lte($previous['range']['end']);
                $rows[] = [
                    'employee_id' => $ids[$eci], 'delivery_projects_id' => $projects[$p]['id'],
                    'activity_id' => $projects[$p]['activities'][intdiv($i, 4) % 2], 'is_without_activity' => 0, 'is_non_project' => 0,
                    'date' => $day->toDateString(), 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'duration_minutes' => 540,
                    'period_year' => $period['year'], 'period_month' => $period['month'],
                    'presence' => $onsite ? 'onsite' : 'remote', 'location' => $onsite ? $site : 'Rumah',
                    'description' => $tasks[$i % count($tasks)], 'is_billable' => 1,
                    // Titik GPS karangan untuk hari onsite, supaya tautan peta bisa diuji.
                    'gps_latitude' => $onsite ? self::GPS[$p][0] : null, 'gps_longitude' => $onsite ? self::GPS[$p][1] : null,
                    'gps_accuracy' => $onsite ? 15 : null, 'gps_address' => $onsite ? self::GPS[$p][2] : null,
                    'status' => $approved ? 'approved' : 'submitted',
                    'approved_by' => $approved ? $ids['DEMOPM'] : null,
                    'approved_at' => $approved ? $day->copy()->addDay()->setTime(10, 0) : null,
                    'created_at' => $day->copy()->setTime(17, 5), 'updated_at' => $day->copy()->setTime(17, 5),
                ];
            }
        }
        DB::table('timesheets')->insert($rows);
    }

    /**
     * Periode sebelumnya: DEMO01 lengkap dua tanda tangan, DEMO02 baru Prepared By,
     * DEMO03 belum ditandatangani (bahan uji tanda tangan).
     */
    private function signatures(): void
    {
        $ids = TimesheetDemoCleanupSeeder::demoIds(array_keys(self::ACCOUNTS));
        foreach (['DEMO01', 'DEMO02', 'DEMOPM'] as $eci) {
            $file = $this->signatureImage($eci);
            try {
                app(MasterSignatureService::class)->store($ids[$eci], $file);
            } finally {
                @unlink($file);
            }
        }
        [$previous] = self::periods();
        $sign = app(TimesheetSignatureService::class);
        foreach (['DEMO01' => ['prepared', 'approved'], 'DEMO02' => ['prepared']] as $eci => $roles) {
            $project = (int) DB::table('delivery_projects')->where('io_number', self::PROJECTS[self::WORK[$eci][0]])->value('id');
            foreach ($roles as $role) {
                $signer = $role === 'prepared' ? $ids[$eci] : $ids['DEMOPM'];
                $sign->sign($role, $signer, $ids[$eci], $project, $previous['year'], $previous['month']);
            }
        }
    }

    /** Coretan tanda tangan karangan (PNG), berbeda untuk tiap akun. */
    private function signatureImage(string $seed): string
    {
        $img = imagecreatetruecolor(360, 120);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $ink = imagecolorallocate($img, 20, 40, 120);
        imagesetthickness($img, 3);
        $h = crc32($seed);
        $x = 20;
        $y = 70;
        for ($i = 0; $i < 22; $i++) {
            $nx = $x + 14;
            $ny = 25 + (($h >> ($i % 24)) + $i * 37) % 75;
            imageline($img, $x, $y, $nx, $ny, $ink);
            [$x, $y] = [$nx, $ny];
        }
        imageline($img, 30, 100, 320, 90, $ink);
        $file = tempnam(sys_get_temp_dir(), 'tsd');
        imagepng($img, $file);

        return $file;
    }

    /** @return array{0:array,1:array} periode sebelumnya dan berjalan: year, month, range */
    public static function periods(): array
    {
        $now = ReportingPeriod::periodFor(Carbon::today());
        $prev = Carbon::create($now['year'], $now['month'], 1)->subMonth();

        return array_map(
            fn ($y, $m) => ['year' => $y, 'month' => $m, 'range' => ReportingPeriod::dateRange($y, $m)],
            [$prev->year, $now['year']],
            [$prev->month, $now['month']]
        );
    }
}
