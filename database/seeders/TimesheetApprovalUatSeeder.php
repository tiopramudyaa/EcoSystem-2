<?php

namespace Database\Seeders;

use App\Models\TimesheetRateType;
use App\Services\TimesheetApprovalFlow;
use App\Services\TimesheetRecapService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data uji approval bertingkat dan Timesheet Recap, di atas data TimesheetDemoSeeder.
 *
 *   php artisan db:seed --class=TimesheetApprovalUatSeeder
 *
 * Yang dilakukan (aman diulang, hanya menyentuh karyawan "- Demo"):
 *  - mengaktifkan approval bertingkat untuk project demo (PM lalu Project Owner),
 *  - membuat paket approval dari timesheet demo berstatus submitted pada project itu,
 *  - mengisi Type pada beberapa baris Recap periode Desember 2026 (sisanya sengaja kosong).
 * Menolak berjalan di production.
 */
class TimesheetApprovalUatSeeder extends Seeder
{
    public const PROJECT_IO = ['TSDEMO-01', 'TSDEMO-02', 'TSDEMO-03'];

    /** ECI => [presence, nama Type] untuk periode 2026-12. */
    private const TYPES = [
        'DEMO11' => ['onsite', 'Project Onsite Jawa'],
        'DEMO21' => ['remote', 'Project Remote'],
        'DEMO22' => ['onsite', 'Project Onsite Luar Jawa'],
        'DEMO32' => ['remote', 'Role Project (Integrator)'],
    ];

    /** Penanda baris riwayat periode November 2026 yang dibuat seeder ini. */
    private const HISTORY_MARK = 'Data uji UAT riwayat';

    public function run(TimesheetApprovalFlow $flow, TimesheetRecapService $recap): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Seeder ini tidak boleh dijalankan di production.');

            return;
        }

        $projects = DB::table('delivery_projects')->whereIn('io_number', self::PROJECT_IO)->pluck('id')->all();
        if (!$projects) {
            $this->command?->warn('Project TSDEMO belum ada. Jalankan TimesheetDemoSeeder dulu.');

            return;
        }

        $errors = TimesheetApprovalFlow::save([
            'enabled' => 1,
            'start_date' => '2026-12-21',
            'pilot_projects' => $projects,
            'levels' => [['role' => 'pm', 'mode' => 'approve'], ['role' => 'owner', 'mode' => 'approve']],
            'self_approve' => 1,
            'fallback' => 'owner',
        ]);
        if ($errors) {
            $this->command?->warn('Pengaturan flow ditolak: ' . implode(' ', $errors));
        }

        $demo = DB::table('employee_basic_data')->where('last_name', 'like', '%Demo%')->pluck('employee_id')->all();

        $this->grantApproverMenu();
        // Agar seeder bisa diulang setelah uji klik: baris yang sudah disetujui atau ditolak lewat
        // paket pada period berjalan dikembalikan ke submitted, dan paket lamanya dibersihkan.
        $stale = DB::table('timesheet_approval_batches')
            ->whereIn('employee_id', $demo)->whereIn('delivery_project_id', $projects)->where('period', '>=', '2027-01')
            ->pluck('id');
        if ($stale->isNotEmpty()) {
            DB::table('timesheet_approval_steps')->whereIn('batch_id', $stale)->delete();
            DB::table('timesheet_approval_batches')->whereIn('id', $stale)->delete();
        }
        DB::table('timesheets')
            ->whereIn('employee_id', $demo)->whereIn('delivery_projects_id', $projects)
            ->where('date', '>=', '2026-12-21')->whereIn('status', ['approved', 'rejected'])
            ->where(fn ($q) => $q->whereNull('description')->orWhere('description', '!=', self::HISTORY_MARK))
            ->update(['status' => 'submitted', 'rejection_reason' => null, 'approved_by' => null, 'approved_at' => null]);

        $submitted = DB::table('timesheets')
            ->whereIn('employee_id', $demo)->whereIn('delivery_projects_id', $projects)
            ->where('status', 'submitted')->whereNull('deleted_at')
            ->get(['employee_id', 'delivery_projects_id', 'date'])
            ->groupBy(fn ($r) => $r->employee_id . '|' . $r->delivery_projects_id . '|' . TimesheetApprovalFlow::periodOf(substr($r->date, 0, 10)));

        $made = 0;
        foreach ($submitted as $rows) {
            $first = $rows->first();
            $flow->onRowSubmitted((int) $first->employee_id, (int) $first->delivery_projects_id, substr($first->date, 0, 10));
            $made++;
        }

        $types = TimesheetRateType::query()->pluck('id', 'name');
        $set = 0;
        foreach (self::TYPES as $eci => [$presence, $typeName]) {
            $emp = DB::table('employee')->where('eci', $eci)->value('employee_id');
            $typeId = $types[$typeName] ?? null;
            if (!$emp || !$typeId) {
                continue;
            }
            $projectIds = DB::table('timesheets')->where('employee_id', $emp)->where('status', 'approved')
                ->whereIn('delivery_projects_id', $projects)->where('presence', $presence)->distinct()->pluck('delivery_projects_id');
            foreach ($projectIds as $pid) {
                $recap->setType('2026-12', (int) $emp, (int) $pid, $presence, (int) $typeId, null);
                $set++;
            }
        }

        $history = $this->history($projects, $recap);
        $listed = $this->approvalHistory($projects);

        $this->command?->info("Riwayat November 2026 untuk uji pewarisan Type: {$history} baris.");
        $this->command?->info("Riwayat approval untuk uji filter dan paging: {$listed} paket.");
        $this->command?->info("Approval bertingkat aktif untuk " . count($projects) . " project demo, {$made} paket dibuat, {$set} Type Recap diisi.");
    }

    /**
     * Riwayat paket approval untuk menguji tab History (filter hasil, period, project, pencarian, halaman).
     * Penyetuju level 1 adalah PM demo (DEMOPM) dan level 2 Project Owner demo (DEMOFER). Dibuat langsung di tabel
     * paket (tanpa baris timesheet), jadi tombol Details menampilkan "No entries". Dihapus dan dibuat ulang tiap dijalankan.
     */
    /**
     * Role khusus demo agar PM dan Owner demo bisa membuka Calendar > Timesheet Approval tanpa mengubah
     * role lain yang dipakai orang sungguhan.
     */
    private function grantApproverMenu(): void
    {
        $menuId = DB::table('menu')->where('slug', 'calendar.timesheet-approval')->value('id');
        if (!$menuId) {
            return;
        }
        $now = now();
        $roleId = DB::table('employee_role')->where('name', 'Demo Timesheet Approver')->value('id')
            ?: DB::table('employee_role')->insertGetId([
                'name' => 'Demo Timesheet Approver', 'description' => 'Hanya untuk akun demo uji approval timesheet',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        DB::table('role_menu')->updateOrInsert(['role_id' => $roleId, 'menu_id' => $menuId], [
            'can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        foreach (['DEMOPM', 'DEMOFER'] as $eci) {
            $emp = DB::table('employee')->where('eci', $eci)->value('employee_id');
            if ($emp) {
                DB::table('employee_role_assignment')->updateOrInsert(['employee_id' => $emp, 'role_id' => $roleId], ['created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    private function approvalHistory(array $projects): int
    {
        $mark = 'Data uji UAT riwayat approval';
        $old = DB::table('timesheet_approval_steps')->where('note', $mark)->pluck('batch_id');
        DB::table('timesheet_approval_batches')->whereIn('id', $old)->delete();
        DB::table('timesheet_approval_steps')->whereIn('batch_id', $old)->delete();

        $pm = DB::table('employee')->where('eci', 'DEMOPM')->value('employee_id');
        $owner = DB::table('employee')->where('eci', 'DEMOFER')->value('employee_id');
        $people = DB::table('employee')->whereIn('eci', ['DEMO11', 'DEMO12', 'DEMO21', 'DEMO22', 'DEMO31', 'DEMO32'])->pluck('employee_id')->values()->all();
        if (!$pm || !$owner || !$people || !$projects) {
            return 0;
        }

        $periods = ['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'];
        $results = ['approved', 'approved', 'rejected', 'approved', 'rejected', 'approved'];
        $n = 0;
        foreach ($periods as $pi => $period) {
            foreach ($people as $ei => $emp) {
                $project = $projects[($pi + $ei) % count($projects)];
                $result = $results[($pi * 3 + $ei) % count($results)];
                $now = now()->subDays(200 - $pi * 30 - $ei);
                $id = DB::table('timesheet_approval_batches')->insertGetId([
                    'employee_id' => $emp, 'delivery_project_id' => $project, 'period' => $period, 'status' => $result,
                    'current_level' => null, 'submitted_by' => $emp, 'submitted_at' => $now, 'finished_at' => $now,
                    'reject_reason' => $result === 'rejected' ? 'Please complete the activity description.' : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('timesheet_approval_steps')->insert([
                    ['batch_id' => $id, 'level' => 1, 'role' => 'pm', 'mode' => 'approve', 'approver_employee_id' => $pm, 'source' => 'pm',
                        'status' => $result === 'rejected' ? 'rejected' : 'approved', 'auto' => 0, 'acted_by' => $pm, 'acted_at' => $now, 'note' => $mark, 'created_at' => $now, 'updated_at' => $now],
                    ['batch_id' => $id, 'level' => 2, 'role' => 'owner', 'mode' => 'approve', 'approver_employee_id' => $owner, 'source' => 'owner',
                        'status' => $result === 'rejected' ? 'skipped' : 'approved', 'auto' => 0, 'acted_by' => $result === 'rejected' ? null : $owner,
                        'acted_at' => $result === 'rejected' ? null : $now, 'note' => $mark, 'created_at' => $now, 'updated_at' => $now],
                ]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * Riwayat periode 2026-11 (21 Okt sampai 20 Nov) untuk menguji pewarisan Type ke Desember:
     *  - DEMO12 Sari, project Demo 1, sama di Desember dan grade sama: Type ikut ("from 2026-11").
     *  - DEMO31 Dimas, November di project Demo 2, Desember di Demo 3: project beda, Type kosong.
     *  - DEMO22 Citra, November saat masih Junior, kini Associate: grade beda, Type kosong.
     */
    private function history(array $projects, TimesheetRecapService $recap): int
    {
        $types = TimesheetRateType::query()->pluck('id', 'name');
        $grades = DB::table('grades')->pluck('id', 'name');
        $ids = DB::table('employee')->whereIn('eci', ['DEMO12', 'DEMO31', 'DEMO22'])->pluck('employee_id', 'eci');
        $byIo = DB::table('delivery_projects')->whereIn('io_number', self::PROJECT_IO)->orderBy('io_number')->pluck('id', 'io_number');
        [$p1, $p2] = [$byIo['TSDEMO-01'] ?? null, $byIo['TSDEMO-02'] ?? null];
        if (count($ids) < 3 || !$p1 || !$p2) {
            return 0;
        }

        // Bersihkan riwayat lama dari seeder ini supaya aman diulang.
        DB::table('timesheets')->where('description', self::HISTORY_MARK)->delete();
        DB::table('timesheet_recap_types')->where('period', '2026-11')->whereIn('employee_id', $ids->values())->delete();

        $plan = [
            // eci => [project, presence, type, grade saat Type dipilih, tanggal]
            ['DEMO12', $p1, 'onsite', 'Project Onsite Jawa', 'Junior Consultant', ['2026-10-27', '2026-10-29', '2026-11-03']],
            ['DEMO12', $p1, 'remote', 'Project Remote', 'Junior Consultant', ['2026-10-28', '2026-11-02']],
            ['DEMO31', $p2, 'remote', 'Project Remote', 'Management Trainee', ['2026-11-04', '2026-11-05', '2026-11-06']],
            ['DEMO22', $p2, 'remote', 'Project Remote', 'Junior Consultant', ['2026-11-09', '2026-11-10']],
        ];

        $n = 0;
        $now = now();
        foreach ($plan as [$eci, $project, $presence, $typeName, $gradeName, $dates]) {
            $emp = (int) $ids[$eci];
            $activity = DB::table('timesheets')->where('employee_id', $emp)->whereNotNull('activity_id')->value('activity_id');
            foreach ($dates as $date) {
                DB::table('timesheets')->insert([
                    'employee_id' => $emp, 'delivery_projects_id' => $project, 'activity_id' => $activity, 'is_without_activity' => 0, 'is_non_project' => 0,
                    'date' => $date, 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'duration_minutes' => 540,
                    'period_year' => 2026, 'period_month' => 11, 'presence' => $presence, 'location' => $presence === 'onsite' ? 'Lokasi klien' : 'Rumah',
                    'description' => self::HISTORY_MARK, 'is_billable' => 1, 'status' => 'approved',
                    'approved_by' => DB::table('employee')->where('eci', 'DEMOPM')->value('employee_id'), 'approved_at' => $now,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $n++;
            }
            $recap->setType('2026-11', $emp, (int) $project, $presence, (int) $types[$typeName], null);
            DB::table('timesheet_recap_types')->where(['employee_id' => $emp, 'delivery_project_id' => $project, 'presence' => $presence, 'period' => '2026-11'])
                ->update(['grade_id' => $grades[$gradeName] ?? null]);
        }

        return $n;
    }
}
