<?php

namespace App\Services;

use App\Models\AppConfig;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Mesin approval bertingkat timesheet project.
 *
 * Unit kerja adalah paket: karyawan + project + period. Pengaturan disimpan di app_configs
 * (`timesheet_approval.*`). Langkah-langkah disalin ke tabel saat paket dibuat, sehingga
 * mengubah pengaturan tidak mengubah paket yang sedang berjalan.
 *
 * Aturan penentuan penyetuju:
 *  - Level berisi peran: pm (Project Manager), owner (Project Owner), atau person (orang tertentu).
 *  - Peran pm tanpa PM di project: Project Owner yang menyetujui.
 *  - Dua level berurutan yang jatuh ke orang yang sama digabung menjadi satu langkah
 *    (Owner sama dengan PM berarti satu langkah).
 *  - Penyetuju sama dengan pengirim: bila `self_approve` aktif langkah itu disetujui otomatis,
 *    bila tidak, diganti penyetuju cadangan.
 *  - Penyetuju belum ada: dipakai cadangan (`fallback`); bila tetap kosong, langkah ditandai
 *    "unresolved" dan muncul sebagai peringatan di pengaturan alur.
 *  - Mode `inform`: penyetuju hanya diberi tahu, tidak menahan proses.
 */
class TimesheetApprovalFlow
{
    public const ROLES = ['pm' => 'Project Manager', 'owner' => 'Project Owner', 'person' => 'Specific person'];
    public const MAX_LEVELS = 3;

    public const DEFAULTS = [
        'enabled'        => 0,
        'start_date'     => '2026-12-21',
        'pilot_projects' => [],
        'levels'         => [
            ['role' => 'pm', 'mode' => 'approve', 'employee_id' => null],
            ['role' => 'owner', 'mode' => 'approve', 'employee_id' => null],
        ],
        'self_approve'   => 1,
        'fallback'       => 'owner',   // owner | person
        'fallback_employee_id' => null,
        'edit_after_approval' => 'follow', // follow | reapprove | keep
    ];

    public function __construct(private TimesheetFormService $forms)
    {
    }

    // ---------------------------------------------------------------- pengaturan

    public static function settings(): array
    {
        $raw = AppConfig::get('timesheet_approval.config');
        $stored = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $s = array_replace(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));

        $s['enabled'] = (int) (bool) $s['enabled'];
        $s['self_approve'] = (int) (bool) $s['self_approve'];
        $s['pilot_projects'] = array_values(array_unique(array_map('intval', (array) $s['pilot_projects'])));
        $s['fallback'] = $s['fallback'] === 'person' ? 'person' : 'owner';
        $s['fallback_employee_id'] = $s['fallback_employee_id'] ? (int) $s['fallback_employee_id'] : null;
        if (!in_array($s['edit_after_approval'], ['follow', 'reapprove', 'keep'], true)) {
            $s['edit_after_approval'] = 'follow';
        }
        $levels = [];
        foreach (array_slice((array) $s['levels'], 0, self::MAX_LEVELS) as $l) {
            $role = $l['role'] ?? 'pm';
            if (!isset(self::ROLES[$role])) {
                continue;
            }
            $levels[] = [
                'role' => $role,
                'mode' => ($l['mode'] ?? 'approve') === 'inform' ? 'inform' : 'approve',
                'employee_id' => $role === 'person' && !empty($l['employee_id']) ? (int) $l['employee_id'] : null,
            ];
        }
        $s['levels'] = $levels ?: self::DEFAULTS['levels'];

        return $s;
    }

    /**
     * Simpan pengaturan. Mengembalikan daftar pesan galat (kosong bila sukses).
     *
     * @return string[]
     */
    public static function save(array $in): array
    {
        $errors = [];
        $levels = [];
        foreach ((array) ($in['levels'] ?? []) as $l) {
            $role = $l['role'] ?? '';
            if ($role === '') {
                continue; // baris dikosongkan = level dihapus
            }
            if (!isset(self::ROLES[$role])) {
                $errors[] = 'Unknown approver role.';
                continue;
            }
            $emp = (int) ($l['employee_id'] ?? 0);
            if ($role === 'person' && !$emp) {
                $errors[] = 'Choose the person for each "Specific person" level.';
            }
            $levels[] = ['role' => $role, 'mode' => ($l['mode'] ?? '') === 'inform' ? 'inform' : 'approve', 'employee_id' => $role === 'person' ? $emp : null];
        }
        if (!$levels) {
            $errors[] = 'At least one approval level is needed.';
        }
        if (count($levels) > self::MAX_LEVELS) {
            $errors[] = 'At most ' . self::MAX_LEVELS . ' levels are allowed.';
        }
        if ($levels && collect($levels)->every(fn ($l) => $l['mode'] === 'inform')) {
            $errors[] = 'At least one level must approve. A flow of "inform only" levels would approve nothing.';
        }
        $startDate = (string) ($in['start_date'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !strtotime($startDate)) {
            $errors[] = 'Start date is not a valid date.';
        }
        $fallback = ($in['fallback'] ?? 'owner') === 'person' ? 'person' : 'owner';
        $fallbackEmp = (int) ($in['fallback_employee_id'] ?? 0);
        if ($fallback === 'person' && !$fallbackEmp) {
            $errors[] = 'Choose the fallback approver, or use the Project Owner as fallback.';
        }
        if ($errors) {
            return array_values(array_unique($errors));
        }

        $payload = [
            'enabled' => !empty($in['enabled']) ? 1 : 0,
            'start_date' => $startDate,
            'pilot_projects' => array_values(array_unique(array_map('intval', (array) ($in['pilot_projects'] ?? [])))),
            'levels' => $levels,
            'self_approve' => !empty($in['self_approve']) ? 1 : 0,
            'fallback' => $fallback,
            'fallback_employee_id' => $fallback === 'person' ? $fallbackEmp : null,
            'edit_after_approval' => in_array($in['edit_after_approval'] ?? '', ['follow', 'reapprove', 'keep'], true) ? $in['edit_after_approval'] : 'follow',
        ];
        AppConfig::set('timesheet_approval.config', json_encode($payload), 'Timesheet approval flow settings');

        return [];
    }

    /** Apakah alur baru berlaku untuk project dan tanggal (tanggal timesheet atau tanggal submit). */
    public function appliesTo(int $projectId, string $date, ?array $s = null): bool
    {
        $s ??= self::settings();

        return $s['enabled'] === 1
            && $date >= $s['start_date']
            && in_array($projectId, $s['pilot_projects'], true);
    }

    // ---------------------------------------------------------------- penentuan penyetuju

    /**
     * Rantai approval untuk satu project dan pengirim.
     *
     * @return array{steps: array<int,array>, warnings: string[]}
     *   step: level, role, mode, approver_id, approver_name, source, auto, unresolved
     */
    public function resolve(int $projectId, int $submitterId, ?array $s = null): array
    {
        $s ??= self::settings();
        $project = DB::table('delivery_projects')->where('id', $projectId)->first(['id', 'name', 'project_manager_id', 'co_pm_id', 'project_owner']);
        if (!$project) {
            throw new InvalidArgumentException('Project not found.');
        }

        $pm = $this->projectManagerId($project);
        $owner = $this->forms->employeeIdByName($project->project_owner);
        $fallbackId = $s['fallback'] === 'person' ? $s['fallback_employee_id'] : $owner;

        $steps = [];
        $warnings = [];
        foreach ($s['levels'] as $l) {
            [$id, $source] = match ($l['role']) {
                'pm'     => $pm ? [$pm, 'pm'] : [$owner, $owner ? 'owner (no PM)' : null],
                'owner'  => [$owner, $owner ? 'owner' : null],
                default  => [$l['employee_id'], $l['employee_id'] ? 'person' : null],
            };
            if (!$id && $fallbackId) {
                [$id, $source] = [$fallbackId, 'fallback'];
            }
            $steps[] = ['role' => $l['role'], 'mode' => $l['mode'], 'approver_id' => $id ? (int) $id : null, 'source' => $source, 'auto' => false];
        }

        // Gabungkan langkah berurutan yang jatuh ke orang yang sama. Langkah approve menang atas inform.
        $merged = [];
        foreach ($steps as $st) {
            $last = end($merged);
            if ($last !== false && $st['approver_id'] && $last['approver_id'] === $st['approver_id']) {
                $merged[array_key_last($merged)]['mode'] = ($last['mode'] === 'approve' || $st['mode'] === 'approve') ? 'approve' : 'inform';
                continue;
            }
            $merged[] = $st;
        }

        foreach ($merged as $i => &$st) {
            $st['level'] = $i + 1;
            if ($st['approver_id'] === $submitterId && $st['approver_id']) {
                if ($s['self_approve']) {
                    $st['auto'] = true;
                    $st['source'] = 'self';
                } else {
                    $alt = $fallbackId && $fallbackId !== $submitterId ? $fallbackId : null;
                    $st['approver_id'] = $alt;
                    $st['source'] = $alt ? 'fallback' : null;
                }
            }
            $st['unresolved'] = !$st['approver_id'];
            $st['approver_name'] = $st['approver_id'] ? $this->personName($st['approver_id']) : null;
            if ($st['unresolved'] && $st['mode'] === 'approve') {
                $warnings[] = 'Level ' . $st['level'] . ' (' . self::ROLES[$st['role']] . ') has no approver. Set the Project Owner or a fallback approver.';
            }
        }
        unset($st);

        if ($merged && collect($merged)->every(fn ($st) => $st['mode'] === 'inform' || $st['unresolved'])) {
            $warnings[] = 'No level can approve, so submissions would stay open.';
        }

        return ['steps' => $merged, 'warnings' => array_values(array_unique($warnings))];
    }

    // ---------------------------------------------------------------- paket

    /** Buat paket baru. Paket terbuka sebelumnya untuk kombinasi yang sama dibatalkan. */
    public function submit(int $employeeId, int $projectId, string $period, ?int $submittedBy = null): int
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new InvalidArgumentException('Period must look like 2026-12.');
        }
        $chain = $this->resolve($projectId, $employeeId);
        $blocking = collect($chain['steps'])->first(fn ($st) => $st['mode'] === 'approve' && $st['unresolved']);
        if ($blocking) {
            throw new RuntimeException('This project has no approver for level ' . $blocking['level'] . '. Ask an administrator to complete the flow settings.');
        }

        return DB::transaction(function () use ($employeeId, $projectId, $period, $submittedBy, $chain) {
            DB::table('timesheet_approval_batches')
                ->where(['employee_id' => $employeeId, 'delivery_project_id' => $projectId, 'period' => $period, 'status' => 'pending'])
                ->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);

            $batchId = DB::table('timesheet_approval_batches')->insertGetId([
                'employee_id' => $employeeId, 'delivery_project_id' => $projectId, 'period' => $period,
                'status' => 'pending', 'submitted_by' => $submittedBy ?? $employeeId, 'submitted_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($chain['steps'] as $st) {
                $status = $st['mode'] === 'inform' ? 'informed' : ($st['auto'] ? 'approved' : 'pending');
                DB::table('timesheet_approval_steps')->insert([
                    'batch_id' => $batchId, 'level' => $st['level'], 'role' => $st['role'], 'mode' => $st['mode'],
                    'approver_employee_id' => $st['approver_id'], 'source' => $st['source'], 'status' => $status,
                    'auto' => $st['auto'] && $st['mode'] === 'approve', 'acted_by' => $status === 'approved' ? $st['approver_id'] : null,
                    'acted_at' => in_array($status, ['approved', 'informed'], true) ? now() : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->advance($batchId);

            return $batchId;
        });
    }

    /** Langkah approve berikutnya yang menunggu, atau null. */
    public function currentStep(int $batchId): ?object
    {
        return DB::table('timesheet_approval_steps')->where('batch_id', $batchId)
            ->where('mode', 'approve')->where('status', 'pending')->orderBy('level')->first();
    }

    public function approve(int $batchId, int $actorId, ?string $note = null): void
    {
        DB::transaction(function () use ($batchId, $actorId, $note) {
            $batch = $this->openBatch($batchId);
            $step = $this->currentStep($batchId);
            if (!$step || (int) $step->approver_employee_id !== $actorId) {
                throw new RuntimeException('It is not your turn to approve this package.');
            }
            DB::table('timesheet_approval_steps')->where('id', $step->id)->update([
                'status' => 'approved', 'acted_by' => $actorId, 'acted_at' => now(), 'note' => $note ? mb_substr($note, 0, 500) : null, 'updated_at' => now(),
            ]);
            $this->advance($batch->id);
        });
    }

    public function reject(int $batchId, int $actorId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('A reason is required to reject.');
        }
        DB::transaction(function () use ($batchId, $actorId, $reason) {
            $this->openBatch($batchId);
            $step = $this->currentStep($batchId);
            if (!$step || (int) $step->approver_employee_id !== $actorId) {
                throw new RuntimeException('It is not your turn to reject this package.');
            }
            DB::table('timesheet_approval_steps')->where('id', $step->id)->update([
                'status' => 'rejected', 'acted_by' => $actorId, 'acted_at' => now(), 'note' => mb_substr($reason, 0, 500), 'updated_at' => now(),
            ]);
            DB::table('timesheet_approval_steps')->where('batch_id', $batchId)->where('status', 'pending')->update(['status' => 'skipped', 'updated_at' => now()]);
            DB::table('timesheet_approval_batches')->where('id', $batchId)->update([
                'status' => 'rejected', 'current_level' => null, 'finished_at' => now(), 'reject_reason' => mb_substr($reason, 0, 500), 'updated_at' => now(),
            ]);
        });
    }

    /** Batalkan paket terbuka, mis. karena timesheet diedit setelah submit. */
    public function cancel(int $batchId): void
    {
        DB::table('timesheet_approval_batches')->where('id', $batchId)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'current_level' => null, 'finished_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Paket yang sedang menunggu orang ini: level aktif (level approve terendah yang masih pending) adalah miliknya.
     * Set-based, dua query berapa pun jumlah paket di sistem. $f = filter dari filters().
     *
     * @return array<int,array{batch:object,step:object}>
     */
    public function pendingFor(int $employeeId, array $f = []): array
    {
        $steps = $this->pendingStepsQuery($employeeId, $f)->orderBy('b.id')->get(['s.*']);
        $batches = $steps->isEmpty() ? collect() : DB::table('timesheet_approval_batches')->whereIn('id', $steps->pluck('batch_id'))->get()->keyBy('id');
        $rows = [];
        foreach ($steps as $st) {
            if (isset($batches[$st->batch_id])) {
                $rows[] = ['batch' => $batches[$st->batch_id], 'step' => $st];
            }
        }

        return $rows;
    }

    /** Jumlah paket yang menunggu orang ini (satu query, tanpa filter). */
    public function pendingCount(int $employeeId): int
    {
        return $this->pendingStepsQuery($employeeId, [])->count();
    }

    /**
     * Angka untuk lencana sidebar. Gagal diam-diam (0) bila tabel belum ada, supaya sidebar tidak pernah merusak halaman lain.
     */
    public function waitingBadge(int $employeeId): int
    {
        try {
            return $this->pendingCount($employeeId);
        } catch (\Throwable) {
            return 0;
        }
    }

    private function pendingStepsQuery(int $employeeId, array $f)
    {
        $q = DB::table('timesheet_approval_steps as s')->join('timesheet_approval_batches as b', 'b.id', '=', 's.batch_id')
            ->where('b.status', 'pending')->where('s.mode', 'approve')->where('s.status', 'pending')
            ->where('s.approver_employee_id', $employeeId)
            ->whereRaw("s.level = (select min(s2.level) from timesheet_approval_steps s2 where s2.batch_id = s.batch_id and s2.mode = 'approve' and s2.status = 'pending')");

        return $this->applyFilters($q, $f);
    }

    /**
     * Filter bersama antrean dan riwayat. q: setiap kata harus cocok dengan salah satu dari nama depan, nama belakang,
     * ECI karyawan, nama project, atau nomor IO. project: id. period: YYYY-MM.
     */
    private function applyFilters($q, array $f)
    {
        if (!empty($f['project'])) {
            $q->where('b.delivery_project_id', (int) $f['project']);
        }
        if (!empty($f['period']) && preg_match('/^\d{4}-\d{2}$/', (string) $f['period'])) {
            $q->where('b.period', $f['period']);
        }
        $words = preg_split('/\s+/', trim((string) ($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        if ($words) {
            $q->whereExists(fn ($x) => $x->selectRaw('1')->from('employee_basic_data as bd')->whereColumn('bd.employee_id', 'b.employee_id'))
              ->whereExists(fn ($x) => $x->selectRaw('1')->from('delivery_projects as dp')->whereColumn('dp.id', 'b.delivery_project_id'));
            foreach (array_slice($words, 0, 6) as $w) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $w) . '%';
                $q->where(function ($o) use ($like) {
                    $o->whereExists(fn ($x) => $x->selectRaw('1')->from('employee_basic_data as bd')->whereColumn('bd.employee_id', 'b.employee_id')
                            ->where(fn ($n) => $n->where('bd.first_name', 'like', $like)->orWhere('bd.last_name', 'like', $like)))
                      ->orWhereExists(fn ($x) => $x->selectRaw('1')->from('employee as em')->whereColumn('em.employee_id', 'b.employee_id')->where('em.eci', 'like', $like))
                      ->orWhereExists(fn ($x) => $x->selectRaw('1')->from('delivery_projects as dp')->whereColumn('dp.id', 'b.delivery_project_id')
                            ->where(fn ($n) => $n->where('dp.name', 'like', $like)->orWhere('dp.io_number', 'like', $like)));
                });
            }
        }

        return $q;
    }

    /** Pilihan filter untuk layar: project dan period yang muncul di paket orang ini (antrean dan riwayat). */
    public function filterOptions(int $employeeId): array
    {
        $ids = DB::table('timesheet_approval_steps')->where('approver_employee_id', $employeeId)->select('batch_id');
        $b = DB::table('timesheet_approval_batches')->whereIn('id', $ids);
        $projects = DB::table('delivery_projects')->whereIn('id', (clone $b)->select('delivery_project_id'))->orderBy('name')->get(['id', 'name'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->name])->all();
        $periods = (clone $b)->distinct()->orderByDesc('period')->pluck('period')->all();

        return ['projects' => $projects, 'periods' => $periods];
    }

    // ---------------------------------------------------------------- integrasi dengan baris timesheet

    /** Period (YYYY-MM, bulan penutup period 21 s/d 20) dari satu tanggal. */
    public static function periodOf(string $date): string
    {
        $p = \App\Models\ReportingPeriod::periodFor(\Carbon\Carbon::parse($date));

        return sprintf('%04d-%02d', $p['year'], $p['month']);
    }

    /** Apakah baris timesheet ini diproses lewat paket (project timesheet di project pilot, tanggal sesuai). */
    public function usesPackage(object $row, ?array $s = null): bool
    {
        return !empty($row->delivery_projects_id) && empty($row->is_non_project)
            && $this->appliesTo((int) $row->delivery_projects_id, substr((string) $row->date, 0, 10), $s);
    }

    /** Pesan galat bila paket tidak bisa dibuat (belum ada penyetuju), atau null bila aman. */
    public function submitBlocker(int $employeeId, int $projectId): ?string
    {
        foreach ($this->resolve($projectId, $employeeId)['steps'] as $st) {
            if ($st['mode'] === 'approve' && $st['unresolved']) {
                return 'This project has no approver for level ' . $st['level'] . '. Ask an administrator to complete Management > Flow > Timesheet Approval.';
            }
        }

        return null;
    }

    /**
     * Dipanggil setelah sebuah baris menjadi `submitted`. Baris bergabung ke paket yang masih terbuka,
     * atau paket baru dibuat. Mengembalikan id paket.
     */
    public function onRowSubmitted(int $employeeId, int $projectId, string $date, ?int $submittedBy = null): int
    {
        $period = self::periodOf($date);

        // Satu transaksi dengan kunci pada baris karyawan: dua submit bersamaan untuk paket yang sama
        // diserialkan, jadi tidak lahir dua paket pending kembar.
        [$id, $created] = DB::transaction(function () use ($employeeId, $projectId, $period, $submittedBy) {
            DB::table('employee')->where('employee_id', $employeeId)->lockForUpdate()->value('employee_id');
            $open = DB::table('timesheet_approval_batches')
                ->where(['employee_id' => $employeeId, 'delivery_project_id' => $projectId, 'period' => $period, 'status' => 'pending'])->value('id');
            if ($open) {
                return [(int) $open, false];
            }
            $id = $this->submit($employeeId, $projectId, $period, $submittedBy);
            $b = DB::table('timesheet_approval_batches')->find($id);
            if ($b->status === 'approved') {
                // Semua level disetujui otomatis (self approve), jadi baris langsung approved.
                $this->packageRows($b)->where('status', 'submitted')->update(['status' => 'approved', 'approved_by' => $employeeId, 'approved_at' => now(), 'updated_at' => now()]);

                return [$id, false];
            }

            return [$id, true];
        });
        if ($created) {
            $this->notifyCurrent($id);
        }

        return $id;
    }

    /** Setujui langkah aktif. Bila itu langkah terakhir, baris `submitted` paket menjadi `approved`. */
    public function approvePackage(int $batchId, int $actorId, ?string $note = null): string
    {
        // Persetujuan paket dan perubahan status baris satu transaksi: tidak ada keadaan setengah jadi.
        $b = DB::transaction(function () use ($batchId, $actorId, $note) {
            $this->approve($batchId, $actorId, $note);
            $b = DB::table('timesheet_approval_batches')->find($batchId);
            if ($b->status === 'approved') {
                $this->packageRows($b)->where('status', 'submitted')->update(['status' => 'approved', 'approved_by' => $actorId, 'approved_at' => now(), 'updated_at' => now()]);
            }

            return $b;
        });
        if ($b->status === 'approved') {
            $this->notifyEmployee($b, 'timesheet_package_approved', 'Your timesheet for ' . $this->projectName($b->delivery_project_id) . ' (' . $b->period . ') is fully approved.');

            return 'approved';
        }
        $this->notifyCurrent($batchId);

        return 'next';
    }

    /** Tolak paket: baris `submitted` menjadi `rejected` dengan alasan yang sama. */
    public function rejectPackage(int $batchId, int $actorId, string $reason): void
    {
        $b = DB::transaction(function () use ($batchId, $actorId, $reason) {
            $this->reject($batchId, $actorId, $reason);
            $b = DB::table('timesheet_approval_batches')->find($batchId);
            $this->packageRows($b)->where('status', 'submitted')->update(['status' => 'rejected', 'rejection_reason' => mb_substr(trim($reason), 0, 500), 'updated_at' => now()]);

            return $b;
        });
        $this->notifyEmployee($b, 'timesheet_package_rejected', 'Your timesheet for ' . $this->projectName($b->delivery_project_id) . ' (' . $b->period . ') was rejected: ' . mb_substr(trim($reason), 0, 200));
    }

    /** Baris timesheet milik paket. */
    public function packageRows(object $batch)
    {
        [$y, $m] = array_map('intval', explode('-', $batch->period));
        $r = \App\Models\ReportingPeriod::dateRange($y, $m);

        return DB::table('timesheets')->where('employee_id', $batch->employee_id)->where('delivery_projects_id', $batch->delivery_project_id)
            ->whereNull('deleted_at')->whereBetween('date', [$r['start']->toDateString(), $r['end']->toDateString()]);
    }

    /**
     * Antrean: paket yang sedang menunggu orang ini, lengkap dengan ringkasan, dengan filter.
     *
     * @return array<int,array>
     */
    public function queue(int $employeeId, array $f = []): array
    {
        $pairs = $this->pendingFor($employeeId, $f);
        $sum = $this->summaries(array_map(fn ($p) => $p['batch'], $pairs));
        $out = [];
        foreach ($pairs as ['batch' => $b, 'step' => $step]) {
            $out[] = $sum[$b->id] + ['level' => (int) $step->level];
        }

        return $out;
    }

    /**
     * Antrean per halaman (bawaan 50 paket): hanya satu halaman yang diringkas, jadi cepat walau ratusan paket menunggu.
     *
     * @return array{rows: array<int,array>, total: int, page: int, per_page: int, pages: int}
     */
    public function queuePage(int $employeeId, array $f = [], int $page = 1, int $perPage = 50): array
    {
        $q = $this->pendingStepsQuery($employeeId, $f);
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $steps = $q->orderBy('b.id')->forPage($page, $perPage)->get(['s.*']);
        $batches = $steps->isEmpty() ? collect() : DB::table('timesheet_approval_batches')->whereIn('id', $steps->pluck('batch_id'))->get()->keyBy('id');
        $sum = $this->summaries($batches->values()->all());
        $rows = [];
        foreach ($steps as $st) {
            if (isset($sum[$st->batch_id])) {
                $rows[] = $sum[$st->batch_id] + ['level' => (int) $st->level];
            }
        }

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    /**
     * Riwayat paket yang pernah diproses orang ini sebagai penyetuju, per halaman.
     * $f: q, project, period, result (approved|rejected|cancelled|pending).
     *
     * @return array{rows: array<int,array>, total: int, page: int, per_page: int, pages: int}
     */
    public function historyPage(int $employeeId, array $f = [], int $page = 1, int $perPage = 25): array
    {
        $mine = DB::table('timesheet_approval_steps')->where('approver_employee_id', $employeeId)
            ->whereIn('status', ['approved', 'rejected', 'informed'])->select('batch_id');
        $q = DB::table('timesheet_approval_batches as b')->whereIn('b.id', $mine);
        if (in_array($f['result'] ?? '', ['approved', 'rejected', 'cancelled', 'pending'], true)) {
            $q->where('b.status', $f['result']);
        }
        $q = $this->applyFilters($q, $f);
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $batches = $q->orderByDesc('b.id')->forPage($page, $perPage)->get(['b.*']);

        return ['rows' => array_values($this->summaries($batches->all())), 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages];
    }

    /** Dipertahankan untuk pemanggil lama: seratus paket terbaru tanpa filter. */
    public function history(int $employeeId, int $limit = 100): array
    {
        return $this->historyPage($employeeId, [], 1, $limit)['rows'];
    }

    public function summary(object $b): array
    {
        return $this->summaries([$b])[$b->id];
    }

    /**
     * Ringkasan banyak paket sekaligus. Query tetap: langkah, nama orang, nama project, dan satu query timesheet
     * per period yang berbeda, bukan satu set query per paket.
     *
     * @param array<int,object> $batches
     * @return array<int,array> dikunci id paket
     */
    public function summaries(array $batches): array
    {
        if (!$batches) {
            return [];
        }
        $ids = array_map(fn ($b) => (int) $b->id, $batches);
        $steps = DB::table('timesheet_approval_steps')->whereIn('batch_id', $ids)->orderBy('level')->get()->groupBy('batch_id');

        $people = array_unique(array_merge(
            array_map(fn ($b) => (int) $b->employee_id, $batches),
            $steps->flatten(1)->pluck('approver_employee_id')->filter()->map(fn ($v) => (int) $v)->all()
        ));
        $names = [];
        foreach (DB::table('employee_basic_data')->whereIn('employee_id', $people)->get(['employee_id', 'first_name', 'last_name']) as $r) {
            $names[(int) $r->employee_id] = TimesheetFormService::personName($r->first_name, $r->last_name) ?: null;
        }
        $projects = DB::table('delivery_projects')->whereIn('id', array_unique(array_map(fn ($b) => (int) $b->delivery_project_id, $batches)))->pluck('name', 'id');

        // Baris timesheet: satu query untuk semua paket (rentang tanggal dari period paling awal sampai paling akhir),
        // lalu dikelompokkan per period, karyawan, dan project. Jumlah query tidak bergantung pada jumlah period.
        $start = null;
        $end = null;
        foreach (collect($batches)->pluck('period')->unique() as $period) {
            [$y, $m] = array_map('intval', explode('-', $period));
            $r = \App\Models\ReportingPeriod::dateRange($y, $m);
            $start = $start === null || $r['start']->lt($start) ? $r['start'] : $start;
            $end = $end === null || $r['end']->gt($end) ? $r['end'] : $end;
        }
        $rowsBy = [];
        $periodOfDate = [];
        $found = DB::table('timesheets')
            ->whereIn('employee_id', collect($batches)->pluck('employee_id')->unique()->all())
            ->whereIn('delivery_projects_id', collect($batches)->pluck('delivery_project_id')->unique()->all())
            ->whereNull('deleted_at')->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', ['submitted', 'approved', 'rejected'])
            ->get(['employee_id', 'delivery_projects_id', 'date', 'duration_minutes', 'status']);
        foreach ($found as $t) {
            $d = substr((string) $t->date, 0, 10);
            $period = $periodOfDate[$d] ??= self::periodOf($d);
            $rowsBy[$period][$t->employee_id . ':' . $t->delivery_projects_id][] = $t;
        }

        $out = [];
        foreach ($batches as $b) {
            $rows = collect($rowsBy[$b->period][$b->employee_id . ':' . $b->delivery_project_id] ?? []);
            $out[(int) $b->id] = [
                'id' => (int) $b->id, 'status' => $b->status, 'period' => $b->period, 'employee_id' => (int) $b->employee_id,
                'employee' => $names[(int) $b->employee_id] ?? null, 'project_id' => (int) $b->delivery_project_id,
                'project' => (string) ($projects[$b->delivery_project_id] ?? ''), 'days' => $rows->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->count(),
                'hours' => round($rows->sum('duration_minutes') / 60, 1), 'entries' => $rows->count(),
                'reject_reason' => $b->reject_reason, 'submitted_at' => $b->submitted_at,
                'steps' => collect($steps[$b->id] ?? [])->map(fn ($st) => [
                    'level' => (int) $st->level, 'role' => $st->role, 'mode' => $st->mode, 'status' => $st->status, 'auto' => (bool) $st->auto,
                    'approver' => $st->approver_employee_id ? ($names[(int) $st->approver_employee_id] ?? null) : null, 'note' => $st->note, 'acted_at' => $st->acted_at,
                ])->all(),
            ];
        }

        return $out;
    }

    private function projectName($id): string
    {
        return (string) DB::table('delivery_projects')->where('id', $id)->value('name');
    }

    private function notifyCurrent(int $batchId): void
    {
        try {
            $step = $this->currentStep($batchId);
            $b = DB::table('timesheet_approval_batches')->find($batchId);
            if (!$step || !$step->approver_employee_id) {
                return;
            }
            \App\Models\Notification::create([
                'employee_id' => $step->approver_employee_id, 'type' => 'timesheet_package_waiting', 'from_employee_id' => $b->employee_id,
                'from_name' => $this->personName((int) $b->employee_id), 'is_read' => false, 'link' => '/calendar/timesheet-approval',
                'preview' => $this->projectName($b->delivery_project_id) . ' (' . $b->period . ') waits for your approval, level ' . $step->level . '.',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Timesheet package notification failed: ' . $e->getMessage());
        }
    }

    private function notifyEmployee(object $b, string $type, string $text): void
    {
        try {
            \App\Models\Notification::create([
                'employee_id' => $b->employee_id, 'type' => $type, 'from_employee_id' => null, 'from_name' => 'Timesheet Approval',
                'is_read' => false, 'link' => '/calendar/timesheets', 'preview' => $text,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Timesheet package notification failed: ' . $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- internal

    private function advance(int $batchId): void
    {
        $next = $this->currentStep($batchId);
        if ($next) {
            DB::table('timesheet_approval_batches')->where('id', $batchId)->update(['current_level' => $next->level, 'updated_at' => now()]);

            return;
        }
        DB::table('timesheet_approval_batches')->where('id', $batchId)->update([
            'status' => 'approved', 'current_level' => null, 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function openBatch(int $batchId): object
    {
        $b = DB::table('timesheet_approval_batches')->where('id', $batchId)->lockForUpdate()->first();
        if (!$b || $b->status !== 'pending') {
            throw new RuntimeException('This package is no longer open for approval.');
        }

        return $b;
    }

    private function projectManagerId(object $project): ?int
    {
        $id = $project->project_manager_id
            ?: DB::table('delivery_project_employee')->where('delivery_projects_id', $project->id)->where('role', 'Project Manager')
                ->whereNotNull('employee_id')->orderBy('id')->value('employee_id');

        return $id ? (int) $id : null;
    }

    private function personName(int $employeeId): ?string
    {
        $b = DB::table('employee_basic_data')->where('employee_id', $employeeId)->first(['first_name', 'last_name']);

        return $b ? (TimesheetFormService::personName($b->first_name, $b->last_name) ?: null) : null;
    }
}
