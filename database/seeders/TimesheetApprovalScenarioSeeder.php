<?php

namespace Database\Seeders;

use App\Models\ReportingPeriod;
use App\Services\TimesheetApprovalFlow;
use App\Services\TimesheetFormService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Skenario approval bertingkat yang beragam, di atas data TimesheetDemoSeeder.
 * Dipanggil otomatis oleh TimesheetApprovalUatSeeder, atau sendiri:
 *
 *   php artisan db:seed --class=TimesheetApprovalScenarioSeeder
 *
 * Aman diulang (project TSAPR-xx dibuat ulang, paket lama dibersihkan) dan hanya menyentuh data demo.
 * Menolak berjalan di production.
 *
 * Pilihan lewat variabel lingkungan:
 *  - DEMO_PM_ECI / DEMO_OWNER_ECI : ECI akun asli yang dipakai sebagai Project Manager / Project Owner
 *    project TSDEMO-01..03 dan TSAPR-01, supaya akun asli bisa ikut menguji. Kosongkan untuk kembali ke akun demo.
 *  - DEMO_APPROVAL_VOLUME : jumlah paket menunggu tambahan (contoh 300) untuk uji kecepatan antrean.
 */
class TimesheetApprovalScenarioSeeder extends Seeder
{
    public const IO_PREFIX = 'TSAPR-';
    public const ROLE = 'Demo Timesheet Approver';
    private const VOLUME_MARK = 'Data uji volume approval';

    /** [io, nama, PM (ECI atau null), Project Owner (nama persis), anggota (ECI)] */
    private const PROJECTS = [
        1 => ['TSAPR-01', 'Skenario 1: Normal 2 level (PM Dewi, Owner Ferdinand)', 'DEMOREV', 'Ferdinand Demo', ['DEMO11', 'DEMO21']],
        2 => ['TSAPR-02', 'Skenario 2: Tanpa PM, Owner Agus menyetujui sendiri', null, 'Agus Setiawan - Demo', ['DEMO22']],
        3 => ['TSAPR-03', 'Skenario 3: PM sama dengan Owner (Rina)', 'DEMOPM', 'Rina Kartika - Demo', ['DEMO31']],
        4 => ['TSAPR-04', 'Skenario 4: PM mengisi timesheet sendiri', 'DEMOPM', 'Ferdinand Demo', ['DEMOPM']],
        5 => ['TSAPR-05', 'Skenario 5: Level 1 selesai, menunggu Owner', 'DEMOREV', 'Ferdinand Demo', ['DEMO32']],
        6 => ['TSAPR-06', 'Skenario 6: Ditolak lalu submit ulang', 'DEMOREV', 'Ferdinand Demo', ['DEMO12']],
        7 => ['TSAPR-07', 'Skenario 7: Penyetuju belum lengkap (Needs attention)', null, 'Nama Tidak Ada Di Sistem', []],
    ];

    /** Hari kerja period 2027-01 (21 Des 2026 sampai 20 Jan 2027) dan period 2026-12 (21 Nov sampai 20 Des 2026). */
    private const DAYS_NOW = ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-28'];
    private const DAYS_PREV = ['2026-12-14', '2026-12-15', '2026-12-16'];

    /** Project TSAPR yang dipakai uji (untuk daftar project percontohan). */
    public static function projectIds(): array
    {
        return DB::table('delivery_projects')->where('io_number', 'like', self::IO_PREFIX . '%')->pluck('id')->all();
    }

    /**
     * Akun asli pengganti PM dan Owner (bila diminta). Hanya dipakai bila ECI ditemukan, aktif, dan
     * namanya cocok dengan tepat satu karyawan (Owner dibaca dari nama).
     *
     * @return array{pm: ?int, owner_name: ?string, owner_id: ?int, ids: int[]}
     */
    public static function overrides(?object $command = null): array
    {
        $out = ['pm' => null, 'owner_name' => null, 'owner_id' => null, 'ids' => []];
        if ($pmEci = trim((string) getenv('DEMO_PM_ECI'))) {
            $id = DB::table('employee')->where('eci', $pmEci)->where('is_active', 1)->value('employee_id');
            if ($id) {
                $out['pm'] = (int) $id;
                $out['ids'][] = (int) $id;
            } else {
                $command?->warn("DEMO_PM_ECI {$pmEci} tidak ditemukan atau tidak aktif, dilewati.");
            }
        }
        if ($ownerEci = trim((string) getenv('DEMO_OWNER_ECI'))) {
            $id = DB::table('employee')->where('eci', $ownerEci)->where('is_active', 1)->value('employee_id');
            $name = $id ? trim((string) DB::table('employee_basic_data')->where('employee_id', $id)
                ->selectRaw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,''))) as n")->value('n')) : '';
            if ($id && $name !== '' && app(TimesheetFormService::class)->employeeIdByName($name) === (int) $id) {
                $out['owner_name'] = $name;
                $out['owner_id'] = (int) $id;
                $out['ids'][] = (int) $id;
            } else {
                $command?->warn("DEMO_OWNER_ECI {$ownerEci}: namanya tidak unik atau tidak aktif, dilewati.");
            }
        }

        return $out;
    }

    /** Hapus project, baris, dan paket skenario (dipakai juga oleh seeder pembersih). */
    public static function purge(): void
    {
        $projects = self::projectIds();
        if ($projects) {
            $batches = DB::table('timesheet_approval_batches')->whereIn('delivery_project_id', $projects)->pluck('id');
            DB::table('timesheet_approval_steps')->whereIn('batch_id', $batches)->delete();
            DB::table('timesheet_approval_batches')->whereIn('id', $batches)->delete();
            DB::table('timesheets')->whereIn('delivery_projects_id', $projects)->delete();
            $activities = DB::table('delivery_project_activities')->whereIn('delivery_projects_id', $projects)->pluck('id');
            DB::table('activity_employee')->whereIn('delivery_project_activity_id', $activities)->delete();
            DB::table('delivery_project_activities')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_project_phases')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_project_employee')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('delivery_projects')->whereIn('id', $projects)->delete();
        }
    }

    public function run(TimesheetApprovalFlow $flow): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Seeder ini tidak boleh dijalankan di production.');

            return;
        }
        $ids = DB::table('employee')->whereIn('eci', ['DEMO11', 'DEMO12', 'DEMO21', 'DEMO22', 'DEMO31', 'DEMO32', 'DEMOPM', 'DEMOFER', 'DEMOREV', 'DEMOADMIN'])
            ->pluck('employee_id', 'eci')->all();
        $customer = DB::table('customer')->where('customer_code', TimesheetDemoSeeder::CUSTOMER_CODE)->value('customer_id');
        if (count($ids) < 10 || !$customer) {
            $this->command?->warn('Akun demo belum lengkap. Jalankan TimesheetDemoSeeder dulu.');

            return;
        }

        $projects = $this->createProjects($ids, (int) $customer);

        // Daftar project percontohan: project TSDEMO yang sudah ada ditambah project skenario.
        $s = TimesheetApprovalFlow::settings();
        $pilot = array_values(array_unique(array_merge($s['pilot_projects'] ?? [], array_values($projects))));
        $errors = TimesheetApprovalFlow::save([
            'enabled' => 1, 'start_date' => $s['start_date'] ?? '2026-12-21', 'pilot_projects' => $pilot,
            'levels' => array_map(fn ($l) => ['role' => $l['role'], 'mode' => $l['mode'], 'employee_id' => $l['employee_id'] ?? null], $s['levels']),
            'self_approve' => $s['self_approve'], 'fallback' => $s['fallback'], 'fallback_employee_id' => $s['fallback_employee_id'] ?? null,
        ]);
        if ($errors) {
            $this->command?->warn('Pengaturan flow ditolak: ' . implode(' ', $errors));
        }

        $made = $this->packages($flow, $ids, $projects);
        $volume = max(0, (int) getenv('DEMO_APPROVAL_VOLUME'));
        $extra = $volume ? $this->volume($flow, $ids, $projects[1], $volume) : 0;
        $this->grantMenu(array_merge(
            array_values(array_intersect_key($ids, array_flip(['DEMOPM', 'DEMOFER', 'DEMOREV', 'DEMOADMIN']))),
            self::overrides($this->command)['ids']
        ));

        $this->command?->info("Skenario approval siap: {$made} paket, " . count($projects) . ' project TSAPR' . ($extra ? ", ditambah {$extra} paket volume." : '.'));
    }

    /** @return array<int,int> nomor skenario => id project */
    private function createProjects(array $ids, int $customer): array
    {
        self::purge();
        $ov = self::overrides($this->command);
        $now = now();
        $from = Carbon::today()->subYear()->toDateString();
        $to = Carbon::today()->addYear()->toDateString();
        $out = [];
        foreach (self::PROJECTS as $n => [$io, $name, $pmEci, $owner, $members]) {
            if ($n === 1) {
                $pmId = $ov['pm'] ?? ($pmEci ? $ids[$pmEci] : null);
                $owner = $ov['owner_name'] ?? $owner;
            } else {
                $pmId = $pmEci ? $ids[$pmEci] : null;
            }
            $project = DB::table('delivery_projects')->insertGetId([
                'io_number' => $io, 'name' => $name, 'description' => 'Data uji skenario approval. Boleh dihapus.', 'client_id' => $customer,
                'location_name' => 'Gedung Demo', 'project_manager_id' => $pmId, 'project_owner' => $owner,
                'project_type' => 'Implementation', 'category' => 'In Process', 'status' => 'planning', 'is_closed' => 0,
                'contract_start_date' => $from, 'contract_end_date' => $to, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $phase = DB::table('delivery_project_phases')->insertGetId(['delivery_projects_id' => $project, 'name' => 'Realization', 'order_sequence' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $activity = DB::table('delivery_project_activities')->insertGetId([
                'delivery_projects_id' => $project, 'delivery_project_phase_id' => $phase, 'name' => 'Development and Configuration',
                'order_sequence' => 1, 'start_date' => $from, 'end_date' => $to, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $team = array_unique(array_filter(array_merge($members, $pmEci ? [$pmEci] : [])));
            foreach ($team as $eci) {
                DB::table('delivery_project_employee')->insert([
                    'delivery_projects_id' => $project, 'employee_id' => $ids[$eci], 'module' => 'General', 'role' => $eci === $pmEci ? 'Project Manager' : 'Member',
                    'assignment_type' => 'Main', 'employee_type' => 'Internal', 'start_date' => $from, 'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('activity_employee')->insert(['delivery_project_activity_id' => $activity, 'employee_id' => $ids[$eci], 'created_at' => $now, 'updated_at' => $now]);
            }
            $out[$n] = $project;
        }

        return $out;
    }

    private function packages(TimesheetApprovalFlow $flow, array $ids, array $p): int
    {
        $made = 0;
        $submit = function (string $eci, int $project, array $days) use ($flow, $ids, &$made): int {
            $this->rows($ids[$eci], $project, $days);
            $made++;

            return $flow->onRowSubmitted($ids[$eci], $project, $days[0]);
        };

        // 1. Normal: dua karyawan, dua period (period 2026-12 juga menunggu), banyak entri.
        $submit('DEMO11', $p[1], self::DAYS_NOW);
        $submit('DEMO11', $p[1], self::DAYS_PREV);
        $submit('DEMO21', $p[1], array_slice(self::DAYS_NOW, 0, 2));
        // 2. Tanpa PM: hanya satu langkah, oleh Agus.
        $submit('DEMO22', $p[2], array_slice(self::DAYS_NOW, 0, 3));
        // 3. PM sama dengan Owner: dua level menyatu jadi satu langkah, oleh Rina.
        $submit('DEMO31', $p[3], array_slice(self::DAYS_NOW, 0, 2));
        // 4. PM mengisi sendiri: level 1 disetujui otomatis, tinggal Owner.
        $submit('DEMOPM', $p[4], array_slice(self::DAYS_NOW, 0, 2));
        // 5. Level 1 (Dewi) sudah menyetujui, menunggu Ferdinand.
        $batch = $submit('DEMO32', $p[5], self::DAYS_NOW);
        $flow->approvePackage($batch, $ids['DEMOREV'], 'Data uji skenario 5');
        // 6. Ditolak Dewi, lalu karyawan memperbaiki dan submit ulang (paket baru dari level 1).
        $batch = $submit('DEMO12', $p[6], array_slice(self::DAYS_NOW, 0, 3));
        $flow->rejectPackage($batch, $ids['DEMOREV'], 'Deskripsi aktivitas belum lengkap, mohon diperbaiki.');
        DB::table('timesheets')->where('employee_id', $ids['DEMO12'])->where('delivery_projects_id', $p[6])->update(['status' => 'submitted', 'rejection_reason' => null, 'updated_at' => now()]);
        $flow->onRowSubmitted($ids['DEMO12'], $p[6], self::DAYS_NOW[0]);

        return $made;
    }

    /** Paket pending tambahan untuk uji kecepatan: karyawan demo x period mundur dari 2026-11, di project skenario 1. */
    private function volume(TimesheetApprovalFlow $flow, array $ids, int $project, int $count): int
    {
        $emps = array_values(array_intersect_key($ids, array_flip(['DEMO11', 'DEMO12', 'DEMO21', 'DEMO22', 'DEMO31', 'DEMO32'])));
        $made = 0;
        $month = Carbon::create(2026, 11, 1);
        while ($made < $count) {
            $period = ReportingPeriod::dateRange((int) $month->year, (int) $month->month);
            $date = $period['start']->copy()->addDays(3)->toDateString();
            foreach ($emps as $emp) {
                if ($made >= $count) {
                    break;
                }
                $this->rows($emp, $project, [$date], self::VOLUME_MARK);
                $flow->submit($emp, $project, sprintf('%04d-%02d', $month->year, $month->month));
                $made++;
            }
            $month->subMonth();
        }

        return $made;
    }

    private function rows(int $employee, int $project, array $dates, string $description = 'Data uji skenario approval'): void
    {
        $activity = DB::table('delivery_project_activities')->where('delivery_projects_id', $project)->value('id');
        $now = now();
        foreach ($dates as $i => $date) {
            $p = ReportingPeriod::periodFor(Carbon::parse($date));
            DB::table('timesheets')->insert([
                'employee_id' => $employee, 'delivery_projects_id' => $project, 'activity_id' => $activity, 'is_without_activity' => 0, 'is_non_project' => 0,
                'date' => $date, 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'duration_minutes' => 540,
                'period_year' => $p['year'], 'period_month' => $p['month'], 'presence' => $i % 2 ? 'onsite' : 'remote',
                'location' => $i % 2 ? 'Lokasi klien' : 'Rumah', 'description' => $description, 'is_billable' => 1, 'status' => 'submitted',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** Beri izin menu Calendar > Timesheet Approval lewat role demo, tanpa mengubah role lain. */
    private function grantMenu(array $employeeIds): void
    {
        $menuId = DB::table('menu')->where('slug', 'calendar.timesheet-approval')->value('id');
        if (!$menuId) {
            return;
        }
        $now = now();
        $roleId = DB::table('employee_role')->where('name', self::ROLE)->value('id')
            ?: DB::table('employee_role')->insertGetId(['name' => self::ROLE, 'description' => 'Hanya untuk akun uji approval timesheet', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('role_menu')->updateOrInsert(['role_id' => $roleId, 'menu_id' => $menuId], [
            'can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (array_unique($employeeIds) as $emp) {
            DB::table('employee_role_assignment')->updateOrInsert(['employee_id' => $emp, 'role_id' => $roleId], ['created_at' => $now, 'updated_at' => $now]);
        }
    }
}
