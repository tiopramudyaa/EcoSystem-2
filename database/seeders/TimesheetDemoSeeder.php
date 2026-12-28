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

    public const PROJECTS = ['TSDEMO-01', 'TSDEMO-02', 'TSDEMO-03'];

    public const SETTINGS_ROLE = 'Timesheet Demo Settings';

    private const BASE_ROLES = ['User System Registered', 'EC User', 'Delivery Project User'];

    /**
     * ECI => [nama depan, nama belakang, posisi, role tambahan].
     * Angka pertama pada ECI konsultan = sesi demo (1 pribadi, 2 tim, 3 atasan); tiap
     * sesi punya project sendiri supaya latihan tidak menghabiskan bahan sesi berikutnya.
     */
    public const ACCOUNTS = [
        'DEMO11'    => ['Andi', 'Pratama - Demo', 'ABAP Consultant', []],
        'DEMO12'    => ['Sari', 'Wulandari - Demo', 'SAP FI Consultant', []],
        'DEMO21'    => ['Budi', 'Santoso - Demo', 'SAP MM Consultant', []],
        'DEMO22'    => ['Citra', 'Anggraini - Demo', 'SAP FI Consultant', []],
        'DEMO31'    => ['Dimas', 'Nugroho - Demo', 'ABAP Consultant', []],
        'DEMO32'    => ['Eka', 'Puspitasari - Demo', 'SAP MM Consultant', []],
        'DEMOPM'    => ['Rina', 'Kartika - Demo', 'Project Manager', ['Delivery Project Head']],
        'DEMOFER'   => ['Ferdinand', 'Demo', 'Project Owner', ['Delivery Project Head']],
        'DEMOREV'   => ['Dewi', 'Lestari - Demo', 'Timesheet Reviewer', ['Timesheet Reviewer']],
        'DEMOADMIN' => ['Agus', 'Setiawan - Demo', 'Timesheet Admin', ['Timesheet Reviewer', self::SETTINGS_ROLE]],
    ];

    private const SETTINGS_SLUGS = [
        'calendar', 'calendar.timesheet-review', 'calendar.timesheet-review.settings',
        'master', 'master.employee-signature', 'master.employee-signature.upload',
        'master.employee-signature.bulk', 'master.employee-signature.delete',
    ];

    /** Project per sesi demo (urutan sama dengan PROJECTS): [nama, Location Name, titik GPS] */
    private const DEMO_PROJECTS = [
        ['Implementasi SAP S/4HANA Finance (Demo 1 Pribadi)', 'Kantor Klien Cikarang',
            [-6.3054, 107.1553, 'Jalan Contoh Raya, Cikarang Utara, Bekasi, Jawa Barat, 17530, Indonesia']],
        ['Rollout SAP MM dan Warehouse (Demo 2 Tim)', 'Gudang Klien Bekasi',
            [-6.2349, 106.9896, 'Jalan Contoh Industri, Bekasi Barat, Kota Bekasi, Jawa Barat, 17134, Indonesia']],
        ['Upgrade SAP S/4HANA Nasional (Demo 3 Atasan)', 'Kantor Klien Surabaya',
            [-7.2575, 112.7521, 'Jalan Contoh Niaga, Genteng, Surabaya, Jawa Timur, 60275, Indonesia']],
    ];

    /** ECI => [project (indeks PROJECTS), module, level kualifikasi] */
    private const WORK = [
        'DEMO11' => [0, 'ABAP', 'Middle'], 'DEMO12' => [0, 'FI', 'Junior'],
        'DEMO21' => [1, 'MM', 'Senior'],   'DEMO22' => [1, 'FI', 'Associate'],
        'DEMO31' => [2, 'ABAP', 'Management Trainee'], 'DEMO32' => [2, 'MM', 'Principal'],
    ];

    /** ECI => nama grade di master `grades` (employee_hr_profile.grade_id). Sengaja bervariasi untuk uji Timesheet Recap. */
    private const GRADES = [
        'DEMO11' => 'Middle Consultant', 'DEMO12' => 'Junior Consultant', 'DEMO21' => 'Senior Consultant',
        'DEMO22' => 'Associate Consultant', 'DEMO31' => 'Management Trainee', 'DEMO32' => 'Principal Consultant',
        'DEMOPM' => 'Principal Consultant', 'DEMOFER' => 'Expert Consultant',
        'DEMOREV' => 'Associate Consultant', 'DEMOADMIN' => 'Senior Consultant',
    ];

    /** Titik GPS karangan hari Remote (Location Rumah) per konsultan, supaya form menampilkan "Rumah, <kota>". */
    private const HOME_GPS = [
        'DEMO11' => [-7.7956, 110.3695, 'Jalan Contoh Kenanga, Gedongtengen, Kota Yogyakarta, Daerah Istimewa Yogyakarta, 55271, Indonesia'],
        'DEMO12' => [-7.7160, 110.3550, 'Jalan Contoh Melati, Sinduharjo, Ngaglik, Sleman, Daerah Istimewa Yogyakarta, 55581, Indonesia'],
        'DEMO21' => [-6.2615, 106.8106, 'Jalan Contoh Mawar, Mampang Prapatan, Jakarta Selatan, Daerah Khusus Ibukota Jakarta, 12790, Indonesia'],
        'DEMO22' => [-7.2200, 110.4400, 'Jalan Contoh Anggrek, Ungaran, Kabupaten Semarang, Jawa Tengah, 50511, Indonesia'],
        'DEMO31' => [-6.9175, 107.6191, 'Jalan Contoh Dahlia, Coblong, Kota Bandung, Jawa Barat, 40132, Indonesia'],
        'DEMO32' => [-7.2459, 112.7378, 'Jalan Contoh Teratai, Tegalsari, Surabaya, Jawa Timur, 60262, Indonesia'],
    ];

    /** Periode lalu konsultan ini sudah bertanda tangan; yang lain bahan uji tombolnya. */
    private const SIGNED = ['DEMO12', 'DEMO22', 'DEMO32'];

    /** Uraian kerja per module */
    private const TASKS = [
        'ABAP' => [
            'Analisa kebutuhan report penjualan ZSD_R012',
            'Susun functional spec report penjualan ZSD_R012',
            'Develop program ZSD_R012 bagian seleksi data',
            'Develop tampilan ALV dan export Excel ZSD_R012',
            'Unit test ZSD_R012 dan perbaikan hasil temuan',
            'Develop Smartform invoice ZSF_F003',
            'Perbaikan bug hasil SIT pada program ZSD_R012',
            'Dokumentasi technical spec dan test script',
        ],
        'FI' => [
            'Workshop kebutuhan proses account payable',
            'Konfigurasi payment term dan house bank',
            'Uji jurnal otomatis pembelian dan pembayaran',
            'Susun test script modul FI untuk SIT',
            'Validasi saldo awal GL untuk data migrasi',
            'Pendampingan key user saat UAT modul FI',
            'Perbaikan konfigurasi pajak hasil UAT',
            'Susun user manual proses closing bulanan',
        ],
        'MM' => [
            'Analisa proses purchase requisition ke PO',
            'Konfigurasi release strategy purchase order',
            'Uji goods receipt dan invoice verification',
            'Siapkan template migrasi material master',
            'Validasi hasil load data material dan vendor',
            'Pelatihan key user proses inventory',
            'Perbaikan temuan SIT pada stock transfer',
            'Susun dokumen blueprint modul MM',
        ],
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
            if (isset(self::GRADES[$eci]) && ($gradeId = DB::table('grades')->where('name', self::GRADES[$eci])->value('id'))) {
                DB::table('employee_hr_profile')->updateOrInsert(['employee_id' => $id], ['grade_id' => $gradeId, 'created_at' => $now, 'updated_at' => $now]);
            }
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

        // Level kualifikasi (dipakai kolom SAP Module di report).
        foreach (self::WORK as $eci => [, $module, $level]) {
            $moduleId = DB::table('modules')->where('name', $module)->value('id');
            if ($moduleId) {
                DB::table('employee_qualification')->insert([
                    'employee_id' => $ids[$eci], 'module_id' => $moduleId, 'qualification_level' => $level, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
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
        foreach (self::DEMO_PROJECTS as $i => [$name, $building]) {
            $from = Carbon::today()->subYear()->toDateString();
            $to = Carbon::today()->addYear()->toDateString();
            $project = DB::table('delivery_projects')->insertGetId([
                'io_number' => self::PROJECTS[$i], 'name' => $name,
                'description' => 'Data uji demo. Boleh dihapus.', 'client_id' => $customer, 'location_name' => $building,
                'project_manager_id' => $ids['DEMOPM'], 'project_owner' => 'Ferdinand Demo', 'project_type' => 'Implementation', 'category' => 'In Process',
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
            // Kota pada titik GPS dipakai melengkapi kolom Location di report.
            foreach (self::WORK as $eci => [$p, $module]) {
                if ($p === $i) {
                    $team[$eci] = [$module, 'Member'];
                }
            }
            foreach ($team as $eci => [$module, $role]) {
                DB::table('delivery_project_employee')->insert([
                    'delivery_projects_id' => $project, 'employee_id' => $ids[$eci], 'module' => $module, 'role' => $role,
                    'assignment_type' => str_ends_with($eci, '2') ? 'Additional' : 'Main',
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
     * Periode sebelumnya terisi penuh dan approved. Periode berjalan terisi sampai kemarin
     * (hari ini dikosongkan supaya pengisian timesheet bisa didemokan):
     * lima hari kerja terakhir masih submitted supaya persetujuan bisa dicoba.
     */
    private function timesheets(array $ids, array $projects): void
    {
        [$previous, $current] = self::periods();
        $start = $previous['range']['start']->copy()->startOfDay();
        $holidays = DB::table('holidays')->where('is_active', 1)->whereDate('date', '>=', $start->toDateString())
            ->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $days = [];
        for ($d = $start->copy(); $d->lt(Carbon::today()); $d->addDay()) {
            if (!$d->isWeekend() && !isset($holidays[$d->toDateString()])) {
                $days[] = $d->copy();
            }
        }
        $recent = count($days) - 5;

        $rows = [];
        foreach (self::WORK as $eci => [$p, $module]) {
            [, $site, $siteGps] = self::DEMO_PROJECTS[$p];
            $homeGps = self::HOME_GPS[$eci];
            $tasks = self::TASKS[$module];
            foreach ($days as $i => $day) {
                $onsite = in_array($day->dayOfWeekIso, [2, 4], true);
                $gps = $onsite ? $siteGps : $homeGps;
                $period = ReportingPeriod::periodFor($day);
                $approved = $i < $recent || $day->lte($previous['range']['end']);
                $rows[] = [
                    'employee_id' => $ids[$eci], 'delivery_projects_id' => $projects[$p]['id'],
                    'activity_id' => $projects[$p]['activities'][intdiv($i, 4) % 2], 'is_without_activity' => 0, 'is_non_project' => 0,
                    'date' => $day->toDateString(), 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'duration_minutes' => 540,
                    'period_year' => $period['year'], 'period_month' => $period['month'],
                    'presence' => $onsite ? 'onsite' : 'remote', 'location' => $onsite ? $site : 'Rumah',
                    'description' => $tasks[$i % count($tasks)], 'is_billable' => 1,
                    // Titik GPS karangan di semua hari: onsite di lokasi klien, remote (Rumah) di kota tempat tinggal.
                    'gps_latitude' => $gps[0], 'gps_longitude' => $gps[1],
                    'gps_accuracy' => 15, 'gps_address' => $gps[2],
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
     * Semua konsultan, PM, dan Project Owner punya tanda tangan di master data.
     * Periode sebelumnya hanya di-generate untuk konsultan pada SIGNED.
     */
    private function signatures(): void
    {
        $ids = TimesheetDemoCleanupSeeder::demoIds(array_keys(self::ACCOUNTS));
        foreach ([...array_keys(self::WORK), 'DEMOPM', 'DEMOFER'] as $eci) {
            $file = $this->signatureImage($eci, self::ACCOUNTS[$eci][0] . ' ' . self::ACCOUNTS[$eci][1]);
            try {
                app(MasterSignatureService::class)->store($ids[$eci], $file);
            } finally {
                @unlink($file);
            }
        }
        [$previous] = self::periods();
        $sign = app(TimesheetSignatureService::class);
        foreach (self::SIGNED as $eci) {
            $project = (int) DB::table('delivery_projects')->where('io_number', self::PROJECTS[self::WORK[$eci][0]])->value('id');
            $sign->generate($ids['DEMOREV'], $ids[$eci], $project, $previous['year'], $previous['month']);
        }
    }

    /** Coretan tanda tangan karangan (PNG) berikut nama pemiliknya. */
    private function signatureImage(string $seed, string $name): string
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
        imagestring($img, 4, 30, 103, $name . ' (demo)', $ink);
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
