<?php

namespace Database\Seeders;

use App\Models\EmployeeBasicData;
use App\Models\EmployeeHrProfile;
use App\Models\ObjectFund\ObjectFlowSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Lingkungan UAT Reimbursement per Object: satu akun untuk setiap peran (pemohon dan penyetuju), data contoh Office,
 * Project, dan Support ticket, serta pengaturan Objects and Funds yang siap diuji.
 *
 *   php artisan db:seed --class=UatReimbursementSeeder                          # password semua akun: uat.rb
 *   UAT_PASSWORD='...' php artisan db:seed --class=UatReimbursementSeeder
 *   UAT_CLEAN=1 php artisan db:seed --class=UatReimbursementSeeder      # hapus data UAT dan pulihkan pengaturan lama
 *
 * Aman: berhenti di production; tidak memberi role administrator; pengaturan Objects and Funds dan langkah Approval
 * Workflow yang sudah ada disimpan dulu (storage/app/uat-reimbursement-snapshot.json) lalu dipulihkan saat dibersihkan.
 * Selama data UAT terpasang, langkah workflow lama dinonaktifkan supaya dokumen uji tidak masuk ke orang sungguhan.
 * Cash Advance tidak diaktifkan.
 */
class UatReimbursementSeeder extends Seeder
{
    private const SNAPSHOT = 'uat-reimbursement-snapshot.json';
    private const SIGNATURE_DIR = 'uat-signatures/rb';
    private const DOMAIN = 'uat.ecosystem.local';
    /** Sengaja pendek supaya mudah diketik saat UAT. Aman hanya karena seeder ini menolak production. */
    private const DEFAULT_PASSWORD = 'uat.rb';
    private const CONTRACT_IO = 'UAT-DS-001';

    /** username => [eci, nama, jabatan, kelompok hak] */
    public const PERSONAS = [
        'uat.rb.requester'  => ['UATRB01', 'Rina Pemohon', 'Consultant (UAT)', 'requester'],
        'uat.rb.support'    => ['UATRB02', 'Sandi Support', 'Support Consultant (UAT)', 'requester'],
        'uat.rb.outsider'   => ['UATRB03', 'Oki Luar Tim', 'Staff (UAT)', 'requester'],
        'uat.rb.admin'      => ['UATRB04', 'Adi Project Admin', 'Project Administrator (UAT)', 'approver'],
        'uat.rb.pm'         => ['UATRB05', 'Maya Project Manager', 'Project Manager (UAT)', 'approver'],
        'uat.rb.fithriya'   => ['UATRB06', 'Fithriya Pengganti Admin', 'Admin Replacement (UAT)', 'approver'],
        'uat.rb.pmbackup'   => ['UATRB07', 'Bima Pengganti PM', 'Head of Delivery (UAT)', 'approver'],
        'uat.rb.lead'       => ['UATRB08', 'Lia Ticket Lead', 'Ticket Lead (UAT)', 'approver'],
        'uat.rb.office'     => ['UATRB09', 'Omar Office Lead', 'Office Lead (UAT)', 'approver'],
        'uat.rb.accounting' => ['UATRB10', 'Ani Accounting', 'Accounting (UAT)', 'approver'],
        'uat.rb.cashier'    => ['UATRB11', 'Cici Cashier', 'Cashier (UAT)', 'approver'],
        'uat.rb.director'   => ['UATRB12', 'Dodi Final Approver', 'Director (UAT)', 'approver'],
        'uat.rb.hr'         => ['UATRB13', 'Hana HR Finance', 'HR and Finance (UAT)', 'hr'],
    ];

    private const ROLES = ['requester' => 'UAT RB Requester', 'approver' => 'UAT RB Approver', 'hr' => 'UAT RB HR Finance'];

    private const GRANTS = [
        'requester' => ['general.my-reimbursement'],
        'approver'  => ['general.my-reimbursement', 'general.approvals'],
        'hr'        => [
            'general.my-reimbursement', 'general.approvals', 'general.reimbursement', 'general.reimbursement.create',
            'general.reimbursement.approve', 'general.reimbursement.manage', 'general.reimbursement.pay', 'general.reimbursement.export',
            'general.settings.reimbursement', 'general.approval-workflow.reimbursement',
        ],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->say('Dihentikan: data UAT tidak boleh dibuat di production.');

            return;
        }

        if (env('UAT_CLEAN')) {
            $this->clean();

            return;
        }

        $password = (string) (env('UAT_PASSWORD') ?: self::DEFAULT_PASSWORD);
        $this->snapshotOnce();

        DB::transaction(function () use ($password) {
            $this->roles();
            foreach (self::PERSONAS as $username => $persona) {
                $this->account($username, $persona, $password);
            }
            $this->masterData();
            $this->supportContract((int) DB::table('customer')->where('email', 'client@' . self::DOMAIN)->value('customer_id'));
            $this->flow();
        });

        foreach (array_keys(self::PERSONAS) as $username) {
            $this->signature($username);
        }

        ObjectFlowSetting::forgetCache();
        Cache::flush();

        $this->say('Data UAT Reimbursement siap. Password semua akun: ' . $password);
        foreach (self::PERSONAS as $username => $persona) {
            $this->say(sprintf('  %-18s %s', $username, $persona[1]));
        }
    }

    // ── Pengaturan lama ─────────────────────────────────────────────────────

    /** Disimpan hanya sekali, supaya menjalankan ulang tidak menimpa keadaan asli dengan keadaan UAT. */
    private function snapshotOnce(): void
    {
        if (Storage::disk('local')->exists(self::SNAPSHOT)) {
            return;
        }

        Storage::disk('local')->put(self::SNAPSHOT, json_encode([
            'flow'         => (array) DB::table('object_flow_settings')->orderBy('id')->first(),
            'active_steps' => DB::table('reimbursement_approval_steps')->where('module', 'reimbursement')->where('is_active', 1)->pluck('id')->all(),
        ], JSON_PRETTY_PRINT));
    }

    // ── Akun ────────────────────────────────────────────────────────────────

    private function roles(): void
    {
        foreach (self::ROLES as $group => $name) {
            DB::table('employee_role')->updateOrInsert(['name' => $name], ['description' => 'UAT only: Reimbursement', 'updated_at' => now()]);
            $roleId = DB::table('employee_role')->where('name', $name)->value('id');

            foreach (self::GRANTS[$group] as $slug) {
                $menuId = DB::table('menu')->where('slug', $slug)->value('id');
                if (!$menuId) {
                    throw new \RuntimeException("Menu \"{$slug}\" tidak ada di database ini.");
                }
                DB::table('role_menu')->updateOrInsert(['role_id' => $roleId, 'menu_id' => $menuId], [
                    'can_view' => 1, 'can_create' => 1, 'can_edit' => $group === 'hr' ? 1 : 0, 'can_delete' => $group === 'hr' ? 1 : 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function account(string $username, array $persona, string $password): void
    {
        [$eci, $name, $position, $group] = $persona;
        [$first, $last] = explode(' ', $name, 2);
        $now = now();

        $id = $this->emp($eci) ?: (int) DB::table('employee')->insertGetId(['eci' => $eci, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

        DB::table('employee_basic_data')->updateOrInsert(['employee_id' => $id], [
            'title' => 'Mr.', 'first_name' => $first, 'last_name' => $last, 'nick_name' => $name, 'search_term_1' => 'UAT', 'search_term_2' => $eci,
            'gender' => 'Male', 'marital_status' => 'Single', 'birth_date' => '1995-01-01', 'birth_place' => 'Jakarta',
            'position' => $position, 'department' => 'UAT', 'division' => 'UAT', 'employee_group' => 'INTERNAL', 'home_base' => 'Jakarta',
            'employee_type' => EmployeeBasicData::deriveEmployeeType('Jakarta'),
            'created_by' => 'UatSeeder', 'created_on' => $now, 'block' => false, 'deletion_flag' => false,
        ]);
        DB::table('auth_users')->updateOrInsert(['employee_id' => $id], [
            'customer_id' => null, 'username' => $username, 'email' => $username . '@' . self::DOMAIN, 'password' => Hash::make($password),
            'is_active' => true, 'is_already_cp' => true, 'email_verified_at' => $now, 'cp_token' => null, 'cp_token_expires_at' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // "User System Registered" wajib untuk masuk; "EC User" memberi dashboard.
        foreach (['User System Registered', 'EC User', self::ROLES[$group]] as $role) {
            $roleId = DB::table('employee_role')->where('name', $role)->value('id');
            if (!$roleId) {
                throw new \RuntimeException("Role \"{$role}\" tidak ada di database ini.");
            }
            DB::table('employee_role_assignment')->insertOrIgnore(['employee_id' => $id, 'role_id' => $roleId, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Tanda tangan contoh yang terlihat di cetakan: persetujuan Reimbursement mensyaratkan tanda tangan. */
    private function signature(string $username): void
    {
        $path = self::SIGNATURE_DIR . '/' . $username . '.png';
        $image = imagecreatetruecolor(320, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 20, 40, 120);
        imagestring($image, 5, 30, 35, 'UAT ' . $username, $ink);
        imageline($image, 30, 70, 290, 62, $ink);
        ob_start();
        imagepng($image);
        Storage::disk(EmployeeHrProfile::FILE_DISK)->put($path, ob_get_clean());

        $id = $this->emp(self::PERSONAS[$username][0]);
        $exists = DB::table('employee_hr_profile')->where('employee_id', $id)->exists();
        DB::table('employee_hr_profile')->updateOrInsert(['employee_id' => $id], ['signature_path' => $path, 'updated_at' => now()] + ($exists ? [] : ['created_at' => now()]));
    }

    // ── Office, Project, Support ────────────────────────────────────────────

    private function masterData(): void
    {
        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        foreach (['UAT-JKT' => 'UAT Office Jakarta', 'UAT-YOG' => 'UAT Office Yogyakarta'] as $code => $name) {
            DB::table('branches')->updateOrInsert(['code' => $code], ['name' => $name, 'latitude' => -6.2, 'longitude' => 106.8, 'is_active' => 1] + $stamp);
        }

        DB::table('customer')->updateOrInsert(['email' => 'client@' . self::DOMAIN], $stamp);
        $client = (int) DB::table('customer')->where('email', 'client@' . self::DOMAIN)->value('customer_id');

        // A lengkap, B tanpa Project Admin, C tanpa Admin dan tanpa PM.
        $projects = [
            'UAT-PRJ-A' => ['UAT Project A (lengkap)', 'UATRB04', 'UATRB05'],
            'UAT-PRJ-B' => ['UAT Project B (tanpa admin)', null, 'UATRB05'],
            'UAT-PRJ-C' => ['UAT Project C (tanpa admin dan PM)', null, null],
        ];
        foreach ($projects as $io => [$name, $admin, $manager]) {
            DB::table('delivery_projects')->updateOrInsert(['io_number' => $io], [
                'name' => $name, 'client_id' => $client, 'is_closed' => 0,
                'project_admin_id' => $admin ? $this->emp($admin) : null, 'project_manager_id' => $manager ? $this->emp($manager) : null,
            ] + $stamp);
            $projectId = $this->project($io);
            // Pemohon (dan pada B juga pengganti admin) adalah anggota tim, supaya project muncul di pencariannya.
            foreach ($io === 'UAT-PRJ-B' ? ['UATRB01', 'UATRB06'] : ['UATRB01'] as $member) {
                DB::table('delivery_project_employee')->updateOrInsert(['delivery_projects_id' => $projectId, 'employee_id' => $this->emp($member)], ['role' => 'Member']);
            }
        }

        $tickets = [
            'UAT-T-0001' => ['UAT: dukungan on-site klien', 'UATRB08', ['UATRB01', 'UATRB02']],
            'UAT-T-0002' => ['UAT: tiket tanpa Ticket Lead', null, ['UATRB01', 'UATRB02']],
            // Tanpa anggota tiket: hanya terlihat lewat penugasan di Delivery Support.
            'UAT-T-0003' => ['UAT: tiket dari kontrak Delivery Support', 'UATRB08', []],
        ];
        foreach ($tickets as $number => [$description, $lead, $members]) {
            DB::table('ticket')->updateOrInsert(['ticket_number' => $number], [
                'description' => $description, 'ticket_lead_id' => $lead ? $this->emp($lead) : null, 'status' => 'open',
            ] + $stamp);
            foreach ($members as $member) {
                DB::table('ticket_member')->updateOrInsert(['ticket_id' => $this->ticket($number), 'employee_id' => $this->emp($member)], $stamp);
            }
        }
    }

    /**
     * Kontrak Delivery Support contoh: ketiga tiket terhubung lewat aktivitas, Support Admin kontraknya adalah
     * uat.rb.admin, dan uat.rb.support ditugaskan pada aktivitas UAT-T-0003. Satu baris Plan Cost menjadi dana
     * kontrak yang dipakai bersama tiket tanpa dana sendiri (UAT-T-0002 dan UAT-T-0003).
     */
    private function supportContract(int $client): void
    {
        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];

        DB::table('delivery_support')->updateOrInsert(['io_number' => self::CONTRACT_IO], [
            'name' => 'UAT Support Contract', 'type' => 'AMS', 'client_id' => $client, 'support_admin_id' => $this->emp('UATRB04'),
        ] + $stamp);
        $contract = (int) DB::table('delivery_support')->where('io_number', self::CONTRACT_IO)->value('id');

        foreach (['UAT-T-0001', 'UAT-T-0002', 'UAT-T-0003'] as $number) {
            DB::table('delivery_support_activities')->updateOrInsert(
                ['delivery_support_id' => $contract, 'ticket_id' => $this->ticket($number)], ['name' => 'UAT activity ' . $number] + $stamp
            );
        }

        $activity = (int) DB::table('delivery_support_activities')->where('delivery_support_id', $contract)
            ->where('ticket_id', $this->ticket('UAT-T-0003'))->value('id');
        DB::table('delivery_support_activity_employee')->updateOrInsert(
            ['delivery_support_activity_id' => $activity, 'employee_id' => $this->emp('UATRB02')], ['is_active' => 1] + $stamp
        );

        DB::table('delivery_support_costs')->updateOrInsert(['delivery_support_id' => $contract, 'code' => '200'], ['name' => 'DIRECT', 'cost_type' => 'direct'] + $stamp);
        $parent = (int) DB::table('delivery_support_costs')->where('delivery_support_id', $contract)->where('code', '200')->value('id');
        DB::table('delivery_support_costs')->updateOrInsert(['delivery_support_id' => $contract, 'code' => '201'], [
            'parent_id' => $parent, 'name' => 'Transport dan Akomodasi', 'cost_type' => 'direct', 'budget' => 3000000,
        ] + $stamp);
        $line = (int) DB::table('delivery_support_costs')->where('delivery_support_id', $contract)->where('code', '201')->value('id');

        DB::table('object_fund_pools')->updateOrInsert(['object_type' => 'contract', 'ref_id' => $contract, 'category' => '', 'period' => ''], [
            'ref_label' => self::CONTRACT_IO . ' - UAT Support Contract', 'amount' => 3000000, 'source' => 'support_plan', 'source_cost_id' => $line,
            'is_active' => 1, 'status' => 'approved', 'approved_at' => $now,
        ] + $stamp);
    }

    private function flow(): void
    {
        $now = now();

        DB::table('object_flow_settings')->update([
            'enabled' => 1, 'project_admin_enabled' => 1, 'project_manager_enabled' => 1, 'project_order' => 'admin_first',
            'project_fallback_role_id' => null, 'project_fallback_employee_id' => $this->emp('UATRB06'),
            'project_manager_fallback_role_id' => null, 'project_manager_fallback_employee_id' => $this->emp('UATRB07'),
            'support_lead_enabled' => 1, 'support_manager_enabled' => 0,
            'support_fallback_role_id' => null, 'support_fallback_employee_id' => $this->emp('UATRB07'),
            'policy_project' => 'warn', 'policy_office' => 'warn', 'policy_support' => 'warn',
            'access_project' => 'team', 'access_support' => 'team', 'updated_at' => $now,
        ]);

        foreach (['UAT-JKT' => [true, 5000000], 'UAT-YOG' => [false, 0]] as $code => [$active, $amount]) {
            DB::table('object_office_settings')->updateOrInsert(['branch_id' => $this->branch($code)], [
                'fund_active' => $active, 'monthly_amount' => $amount, 'approver_role_id' => null,
                'approver_employee_id' => $this->emp('UATRB09'), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $pools = [
            ['project', $this->project('UAT-PRJ-A'), 'UAT-PRJ-A - UAT Project A (lengkap)', 'Transport', 2000000],
            ['support', $this->ticket('UAT-T-0001'), 'UAT-T-0001', '', 1000000],
        ];
        foreach ($pools as [$type, $ref, $label, $category, $amount]) {
            DB::table('object_fund_pools')->updateOrInsert(['object_type' => $type, 'ref_id' => $ref, 'category' => $category, 'period' => ''], [
                'ref_label' => $label, 'amount' => $amount, 'is_active' => 1, 'status' => 'approved', 'approved_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Langkah umum setelah langkah Object: Accounting, Cashier, penyetuju akhir.
        DB::table('reimbursement_approval_steps')->where('module', 'reimbursement')->where('name', 'not like', 'UAT %')->update(['is_active' => 0]);
        foreach ([[1, 'UAT Accounting', 'UATRB10', 'accounting'], [2, 'UAT Cashier', 'UATRB11', 'cashier'], [3, 'UAT Final Approval', 'UATRB12', 'approver']] as [$seq, $name, $eci, $signs]) {
            DB::table('reimbursement_approval_steps')->updateOrInsert(['module' => 'reimbursement', 'name' => $name], [
                'order_seq' => $seq, 'approver_type' => 'employee', 'approver_role_id' => null,
                'approver_employee_ids' => json_encode([$this->emp($eci)]), 'signs_as' => $signs,
                'requester_selectable' => 0, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    // ── Bersihkan ───────────────────────────────────────────────────────────

    private function clean(): void
    {
        $ids = DB::table('employee')->whereIn('eci', array_column(self::PERSONAS, 0))->pluck('employee_id')->all();
        $projects = DB::table('delivery_projects')->where('io_number', 'like', 'UAT-PRJ-%')->pluck('id')->all();
        $tickets = DB::table('ticket')->where('ticket_number', 'like', 'UAT-T-%')->pluck('ticket_id')->all();
        $branches = DB::table('branches')->whereIn('code', ['UAT-JKT', 'UAT-YOG'])->pluck('id')->all();
        $contracts = DB::table('delivery_support')->where('io_number', self::CONTRACT_IO)->pluck('id')->all();

        DB::transaction(function () use ($ids, $projects, $tickets, $branches, $contracts) {
            // Hanya dokumen milik akun UAT.
            $documents = DB::table('reimbursement_requests')->whereIn('employee_id', $ids)->pluck('id')->all();
            DB::table('object_fund_entries')->where('document_type', 'reimbursement')->whereIn('document_id', $documents)->delete();
            DB::table('reimbursement_items')->whereIn('reimbursement_request_id', $documents)->delete();
            DB::table('reimbursement_request_approvals')->whereIn('reimbursement_request_id', $documents)->delete();
            DB::table('reimbursement_requests')->whereIn('id', $documents)->delete();

            $pools = DB::table('object_fund_pools')->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('object_type', 'project')->whereIn('ref_id', $projects))
                ->orWhere(fn ($w) => $w->where('object_type', 'support')->whereIn('ref_id', $tickets))
                ->orWhere(fn ($w) => $w->where('object_type', 'office')->whereIn('ref_id', $branches))
                ->orWhere(fn ($w) => $w->where('object_type', 'contract')->whereIn('ref_id', $contracts)))->pluck('id');
            DB::table('object_fund_entries')->whereIn('pool_id', $pools)->delete();
            DB::table('object_fund_pools')->whereIn('id', $pools)->delete();
            DB::table('object_office_settings')->whereIn('branch_id', $branches)->delete();
            DB::table('reimbursement_approval_steps')->where('module', 'reimbursement')->where('name', 'like', 'UAT %')->delete();

            $this->restore();

            $activities = DB::table('delivery_support_activities')->whereIn('delivery_support_id', $contracts)->pluck('id');
            DB::table('delivery_support_activity_employee')->whereIn('delivery_support_activity_id', $activities)->delete();
            DB::table('delivery_support_activities')->whereIn('id', $activities)->delete();
            DB::table('delivery_support_costs')->whereIn('delivery_support_id', $contracts)->whereNotNull('parent_id')->delete();
            DB::table('delivery_support_costs')->whereIn('delivery_support_id', $contracts)->delete();
            DB::table('delivery_support')->whereIn('id', $contracts)->delete();

            DB::table('ticket_member')->whereIn('ticket_id', $tickets)->delete();
            DB::table('delivery_project_employee')->whereIn('delivery_projects_id', $projects)->delete();
            DB::table('ticket')->whereIn('ticket_id', $tickets)->delete();
            DB::table('delivery_projects')->whereIn('id', $projects)->delete();
            DB::table('customer')->where('email', 'client@' . self::DOMAIN)->delete();
            DB::table('branches')->whereIn('id', $branches)->delete();

            DB::table('notifications')->whereIn('employee_id', $ids)->delete();
            foreach (['employee_hr_profile', 'auth_users', 'employee_role_assignment', 'employee_basic_data', 'employee'] as $table) {
                DB::table($table)->whereIn('employee_id', $ids)->delete();
            }

            $roles = DB::table('employee_role')->whereIn('name', array_values(self::ROLES))->pluck('id');
            DB::table('role_menu')->whereIn('role_id', $roles)->delete();
            DB::table('employee_role_assignment')->whereIn('role_id', $roles)->delete();
            DB::table('employee_role')->whereIn('id', $roles)->delete();
        });

        Storage::disk(EmployeeHrProfile::FILE_DISK)->deleteDirectory(self::SIGNATURE_DIR);
        Storage::disk('local')->delete(self::SNAPSHOT);
        ObjectFlowSetting::forgetCache();
        Cache::flush();
        $this->say('Data UAT Reimbursement dihapus dan pengaturan lama dipulihkan.');
    }

    private function restore(): void
    {
        if (!Storage::disk('local')->exists(self::SNAPSHOT)) {
            // Tanpa catatan keadaan lama, pilihan yang aman adalah mematikan saklar.
            DB::table('object_flow_settings')->update(['enabled' => 0]);

            return;
        }

        $snapshot = json_decode(Storage::disk('local')->get(self::SNAPSHOT), true);
        $flow = $snapshot['flow'];
        $id = $flow['id'];
        unset($flow['id']);
        DB::table('object_flow_settings')->where('id', $id)->update($flow);
        DB::table('reimbursement_approval_steps')->whereIn('id', $snapshot['active_steps'])->update(['is_active' => 1]);
    }

    private function emp(string $eci): int
    {
        return (int) DB::table('employee')->where('eci', $eci)->value('employee_id');
    }

    private function project(string $io): int
    {
        return (int) DB::table('delivery_projects')->where('io_number', $io)->value('id');
    }

    private function ticket(string $number): int
    {
        return (int) DB::table('ticket')->where('ticket_number', $number)->value('ticket_id');
    }

    private function branch(string $code): int
    {
        return (int) DB::table('branches')->where('code', $code)->value('id');
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
