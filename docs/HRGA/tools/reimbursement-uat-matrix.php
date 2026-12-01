<?php
/**
 * Memeriksa seluruh skenario UAT Reimbursement per Object lewat service yang dipakai layar, pada data dari
 * UatReimbursementSeeder. Setiap skenario diajukan lalu disetujui sampai selesai. SEMUANYA dibatalkan (rollback),
 * jadi tidak ada dokumen yang tersisa. Berhenti bila APP_ENV bukan local atau testing.
 *
 *   php docs/HRGA/tools/reimbursement-uat-matrix.php
 */
require __DIR__ . '/../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ObjectFund\FundEntry;
use App\Services\ObjectFund\ObjectAccessPolicy;
use App\Services\Reimbursement\ReimbursementService;
use Illuminate\Support\Facades\DB;

if (!$app->environment('local', 'testing')) {
    fwrite(STDERR, "Hanya untuk lingkungan local atau testing.\n");
    exit(2);
}

$emp = fn (string $user) => (int) DB::table('auth_users')->where('username', 'uat.rb.' . $user)->value('employee_id');
if (!$emp('requester')) {
    fwrite(STDERR, "Data UAT belum ada. Jalankan: php artisan db:seed --class=UatReimbursementSeeder\n");
    exit(2);
}
$nameOf = DB::table('auth_users')->where('username', 'like', 'uat.rb.%')->pluck('username', 'employee_id')->map(fn ($u) => substr($u, 7))->all();

$branch = (int) DB::table('branches')->where('code', 'UAT-JKT')->value('id');
$project = fn (string $x) => (int) DB::table('delivery_projects')->where('io_number', 'UAT-PRJ-' . $x)->value('id');
$ticket = fn (int $n) => (int) DB::table('ticket')->where('ticket_number', 'UAT-T-000' . $n)->value('ticket_id');

$office = fn (float $amount = 150000) => ['cost_center_type' => 'branch', 'branch_id' => $branch, 'amount' => $amount];
// Dana Project A hanya dibagi per kategori, jadi kategorinya wajib dipilih.
$onProject = fn (string $x, float $amount = 150000) => ['cost_center_type' => 'project', 'delivery_project_id' => $project($x), 'amount' => $amount] + ($x === 'A' ? ['fund_category' => 'Transport'] : []);
$onTicket = fn (int $n, float $amount = 150000) => ['cost_center_type' => 'support', 'ticket_id' => $ticket($n), 'amount' => $amount];

$payload = function (array $items, array $extra = []) {
    $today = now()->toDateString();

    return $extra + [
        'request_date' => $today, 'title' => 'UAT matrix', 'supporting_url' => 'https://drive.google.com/uat',
        'items' => array_map(fn ($i, $n) => $i + ['description' => 'Biaya uji ' . ($n + 1), 'receipt_no' => 'UAT-' . $n, 'receipt_date_from' => $today, 'receipt_date_to' => $today], $items, array_keys($items)),
    ];
};

$service = app(ReimbursementService::class);
$pass = $fail = 0;
$check = function (string $code, string $what, bool $ok, string $detail = '') use (&$pass, &$fail) {
    $ok ? $pass++ : $fail++;
    printf("%s  %-4s %s%s\n", $ok ? 'LULUS' : 'GAGAL', $code, $what, $detail !== '' ? "\n            " . $detail : '');
};

DB::beginTransaction();
try {
    $general = ['accounting', 'cashier', 'director'];
    $chains = [
        ['S1', 'Office: penanggung jawab Office', 'requester', [$office()], ['office']],
        ['S2', 'Project A lengkap: Admin lalu PM', 'requester', [$onProject('A')], ['admin', 'pm']],
        ['S3', 'Project B tanpa admin: Fithriya lalu PM', 'requester', [$onProject('B')], ['fithriya', 'pm']],
        ['S4', 'Project C tanpa admin dan PM: Fithriya lalu pengganti PM', 'requester', [$onProject('C')], ['fithriya', 'pmbackup']],
        ['S5', 'PM sebagai pemohon: Admin lalu pengganti PM', 'pm', [$onProject('A')], ['admin', 'pmbackup']],
        ['S6', 'Fithriya mengajukan untuk project tanpa admin: langsung PM', 'fithriya', [$onProject('B')], ['pm']],
        ['S7', 'Support tiket 1: Ticket Lead', 'support', [$onTicket(1)], ['lead']],
        ['S8', 'Support tiket tanpa lead: pengganti Support', 'support', [$onTicket(2)], ['pmbackup']],
        ['S9', 'Satu dokumen Project + Support + Office', 'requester', [$onProject('A'), $onTicket(1), $office()], ['admin', 'pm', 'lead', 'office']],
    ];

    foreach ($chains as [$code, $what, $requester, $items, $objectApprovers]) {
        $result = $service->submit($emp($requester), $payload($items));
        if (!$result['allowed']) {
            $check($code, $what, false, 'Pengajuan ditolak: ' . $result['reason']);
            continue;
        }
        $document = $result['request'];
        $expected = array_merge($objectApprovers, $general);
        $actual = $document->approvals()->orderBy('order_seq')->get()->map(fn ($a) => $nameOf[$a->approver_employee_ids[0] ?? 0] ?? '?')->all();

        $problem = $actual === $expected ? '' : 'Urutan seharusnya ' . implode(' > ', $expected) . ', ternyata ' . implode(' > ', $actual);
        if ($problem === '') {
            // Orang yang bukan gilirannya ditolak, lalu rantai disetujui sampai selesai.
            if ($service->canAct($document->fresh(), $emp('outsider'))['allowed']) {
                $problem = 'Akun di luar rantai ternyata boleh menyetujui.';
            }
            foreach ($expected as $approver) {
                $step = $service->approve($document->fresh(), $emp($approver));
                if (!$step['allowed']) {
                    $problem = $approver . ' tidak bisa menyetujui: ' . $step['reason'];
                    break;
                }
            }
            if ($problem === '' && $document->fresh()->status !== 'approved') {
                $problem = 'Status akhir: ' . $document->fresh()->status;
            }
        }
        $check($code, $what, $problem === '', $problem === '' ? implode(' > ', $actual) : $problem);
    }

    // Hak memilih Object.
    $policy = app(ObjectAccessPolicy::class);
    foreach ([
        ['N1', 'Orang luar tim ditolak membebankan ke project', $onProject('A')],
        ['N2', 'Orang luar tim ditolak membebankan ke tiket', $onTicket(1)],
    ] as [$code, $what, $item]) {
        $result = $service->submit($emp('outsider'), $payload([$item]));
        $check($code, $what, !$result['allowed'], (string) $result['reason']);
    }
    $result = $service->submit($emp('outsider'), $payload([$office()]));
    $check('N3', 'Office terbuka untuk semua orang', $result['allowed'], $result['allowed'] ? '' : $result['reason']);
    $check('N4', 'Pencarian: orang luar tidak boleh memakai project dan tiket UAT',
        !$policy->canCharge($emp('outsider'), 'project', $project('A')) && !$policy->canCharge($emp('outsider'), 'support', $ticket(1)));

    // Tim Delivery Support dan izin "charge any".
    $check('N7', 'Petugas aktivitas Delivery Support boleh memakai tiket kontrak tanpa jadi anggota tiket',
        $policy->canCharge($emp('support'), 'support', $ticket(3)) && !$policy->canCharge($emp('requester'), 'support', $ticket(3)));
    $check('N8', 'Support Admin kontrak boleh memakai semua tiket kontraknya', $policy->canCharge($emp('admin'), 'support', $ticket(3)));
    $admins = DB::table('employee_role_assignment as a')->join('employee_role as r', 'r.id', '=', 'a.role_id')
        ->where('r.name', config('roles.admin_role_name', 'EC Administrator'))->pluck('a.employee_id');
    $anyTicket = (int) DB::table('ticket')->where('ticket_number', 'not like', 'UAT-%')->whereNull('deleted_at')->max('ticket_id');
    $check('N9', 'EC Administrator boleh memilih tiket dan project mana pun', $admins->isNotEmpty()
        && $policy->canCharge((int) $admins->first(), 'support', $anyTicket) && $policy->scope((int) $admins->first(), 'support')['all']);

    // HR mengganti Object setelah diajukan.
    $document = $service->submit($emp('requester'), $payload([$onProject('A')]))['request'];
    $result = $service->update($document->fresh(), $payload([$onProject('B')]), $emp('hr'));
    $check('N5', 'Object tidak bisa diganti lewat edit', !$result['allowed'], (string) $result['reason']);
    $result = $service->update($document->fresh(), $payload([$onProject('A', 175000)]), $emp('hr'));
    $check('N6', 'Nominal masih bisa dikoreksi tanpa ganti Object', $result['allowed'], (string) $result['reason']);

    // Dana: kebijakan Warn meminta alasan; dana berkurang hanya setelah disetujui penuh.
    $result = $service->submit($emp('support'), $payload([$onTicket(1, 5000000)]));
    $check('F1', 'Melebihi dana tanpa alasan ditolak (Warn)', !$result['allowed'], (string) $result['reason']);
    $before = (float) FundEntry::where('status', 'committed')->sum('amount');
    $result = $service->submit($emp('support'), $payload([$onTicket(1, 5000000)], ['over_allocation_reason' => 'Perjalanan darurat ke klien']));
    $check('F2', 'Dengan alasan diterima, dana belum berkurang', $result['allowed'] && (float) FundEntry::where('status', 'committed')->sum('amount') === $before, (string) $result['reason']);

    DB::table('object_flow_settings')->update(['policy_support' => 'block']);
    App\Models\ObjectFund\ObjectFlowSetting::forgetCache();
    $result = $service->submit($emp('support'), $payload([$onTicket(1, 5000000)], ['over_allocation_reason' => 'Perjalanan darurat ke klien']));
    $check('F3', 'Kebijakan Block menolak pengajuan melebihi dana', !$result['allowed'], (string) $result['reason']);
    // Dana kontrak support: dipakai bersama tiket tanpa dana sendiri.
    DB::table('object_flow_settings')->update(['policy_support' => 'warn']);
    App\Models\ObjectFund\ObjectFlowSetting::forgetCache();
    $funds = app(App\Services\ObjectFund\FundService::class);
    $poolOf = fn (int $n) => $funds->poolFor(['cost_center_type' => 'support', 'ticket_id' => $ticket($n)], Carbon\Carbon::now());
    $check('D1', 'Tiket dengan dana sendiri memakai dananya sendiri', $poolOf(1)?->object_type === 'support');
    $check('D2', 'Tiket tanpa dana sendiri memakai dana kontrak (mengikuti Plan Cost Rp 3.000.000)',
        $poolOf(2)?->object_type === 'contract' && $poolOf(2)?->id === $poolOf(3)?->id && $funds->balance($poolOf(2))['allocation'] === 3000000.0);

    $shared = $poolOf(2);
    $before = $funds->balance($shared)['available'];
    $first = $service->submit($emp('requester'), $payload([$onTicket(2, 2000000)]));
    $ok = $first['allowed'];
    foreach (['pmbackup', 'accounting', 'cashier', 'director'] as $approver) {
        $ok = $ok && $service->approve($first['request']->fresh(), $emp($approver))['allowed'];
    }
    $check('D3', 'Disetujui penuh pada tiket 2 mengurangi dana kontrak', $ok && $funds->balance($shared)['available'] === $before - 2000000);
    $second = $service->submit($emp('support'), $payload([$onTicket(3, 2000000)]));
    $check('D4', 'Tiket 3 melihat sisa yang sama sehingga diminta alasan', !$second['allowed'], (string) $second['reason']);
} finally {
    DB::rollBack();
}

echo "\n{$pass} lulus, {$fail} gagal. Semua dokumen uji dibatalkan (rollback).\n";
exit($fail === 0 ? 0 : 1);
