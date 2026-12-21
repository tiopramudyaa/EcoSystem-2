<?php

namespace App\Services\Reimbursement;

use App\Models\DeliveryProject;
use App\Models\Employee;
use App\Models\Reimbursement\ReimbursementSetting;
use App\Models\Timesheet;
use App\Services\HolidayService;
use App\Services\ObjectFund\ObjectAccessPolicy;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * Reimbursement dari Timesheet: menghitung hari yang dibayar dari entri Approved.
 *
 * Aturan inti (lihat calculate()):
 *  - hanya tipe Project, Non Project, dan Office yang tarifnya diisi; Support lewat Claim Mandays;
 *  - satu tanggal dibayar SATU kali per karyawan, walaupun entrinya beberapa atau beda project. Harinya jatuh ke
 *    project dengan jam terbanyak, dan seluruh entri tanggal itu ikut terpakai;
 *  - nominal = jumlah hari x tarif, tidak pernah diketik.
 */
class TimesheetReimbursementService
{
    public const TYPE_PROJECT     = 'project';
    public const TYPE_NON_PROJECT = 'non_project';
    public const TYPE_OFFICE      = 'office';

    /** Dokumen terbanyak yang dibuat sekali jalan. */
    public const MAX_DOCUMENTS = 50;

    /** Entri terbanyak di daftar pemilihan (terbaru lebih dulu) dan sekali pilih. */
    public const LIST_LIMIT = 5000;
    public const MAX_ENTRIES = 2000;

    public function __construct(private HolidayService $holidays, private ObjectAccessPolicy $access, private ReimbursementService $reimbursements)
    {
    }

    /**
     * Hitungan murni, tanpa database.
     *
     * @param  iterable<array{id:int, employee_id:int, date:string, minutes:int, presence:?string, project_id:?int, is_non_project:bool, ticket_id:?int}>  $entries
     * @param  array<string, true>  $paidDates  kunci "employeeId|Y-m-d" yang sudah dibayar dokumen lain
     * @return array{groups: array<int, array<string, mixed>>, skipped: array<string, int>}
     */
    public function calculate(iterable $entries, ReimbursementSetting $settings, Closure $isNonWorking, array $paidDates = []): array
    {
        $rates = [
            self::TYPE_PROJECT     => $settings->ts_rate_project,
            self::TYPE_NON_PROJECT => $settings->ts_rate_non_project,
            self::TYPE_OFFICE      => $settings->ts_rate_office,
        ];
        $skipped = ['support' => 0, 'no_rate' => 0, 'presence' => 0, 'non_working' => 0, 'short_day' => 0, 'date_paid' => 0];
        $days = [];

        foreach ($entries as $entry) {
            $reason = $this->reasonFor($entry, $settings, $isNonWorking, $paidDates);

            if ($reason !== null) {
                $skipped[$reason]++;
            } else {
                $days[$entry['employee_id'] . '|' . $entry['date']][] = $entry + ['type' => $this->typeOf($entry)];
            }
        }

        $minimum = (float) $settings->ts_min_hours * 60;
        $groups = [];

        foreach ($days as $dayEntries) {
            if (array_sum(array_column($dayEntries, 'minutes')) < $minimum) {
                $skipped['short_day'] += count($dayEntries);
                continue;
            }

            $minutes = [];
            foreach ($dayEntries as $entry) {
                $key = $entry['type'] . '|' . (int) $entry['project_id'];
                $minutes[$key] = ($minutes[$key] ?? 0) + $entry['minutes'];
            }
            arsort($minutes);

            [$type, $projectId] = explode('|', array_key_first($minutes));
            $employeeId = $dayEntries[0]['employee_id'];
            $key = "{$employeeId}|{$type}|{$projectId}";

            $groups[$key] ??= [
                'employee_id' => (int) $employeeId,
                'type'        => $type,
                'project_id'  => (int) $projectId ?: null,
                'rate'        => (float) $rates[$type],
                'dates'       => [],
                'entry_ids'   => [],
                'entry_dates' => [],
            ];
            $groups[$key]['dates'][] = $dayEntries[0]['date'];
            array_push($groups[$key]['entry_ids'], ...array_column($dayEntries, 'id'));
            $groups[$key]['entry_dates'] += array_column($dayEntries, 'date', 'id');
        }

        foreach ($groups as &$group) {
            sort($group['dates']);
            $group['days']   = count($group['dates']);
            $group['amount'] = $group['days'] * $group['rate'];
            $group['from']   = $group['dates'][0];
            $group['to']     = end($group['dates']);
        }
        unset($group);

        return ['groups' => array_values($groups), 'skipped' => $skipped];
    }

    private function typeOf(array $entry): ?string
    {
        return match (true) {
            !empty($entry['project_id'])      => self::TYPE_PROJECT,
            !empty($entry['is_non_project']) => self::TYPE_NON_PROJECT,
            !empty($entry['ticket_id'])      => null,
            default                          => self::TYPE_OFFICE,
        };
    }

    /** Mengapa sebuah entri Approved tidak bisa ditagih, atau null bila bisa. */
    private function reasonFor(array $entry, ReimbursementSetting $settings, Closure $isNonWorking, array $paidDates): ?string
    {
        $type = $this->typeOf($entry);
        $rate = match ($type) {
            self::TYPE_PROJECT     => $settings->ts_rate_project,
            self::TYPE_NON_PROJECT => $settings->ts_rate_non_project,
            self::TYPE_OFFICE      => $settings->ts_rate_office,
            default                => null,
        };

        return match (true) {
            $type === null => 'support',
            !($rate > 0)   => 'no_rate',
            $settings->ts_paid_presence === ReimbursementSetting::TS_PRESENCE_ONSITE && $entry['presence'] !== 'onsite' => 'presence',
            isset($paidDates[$entry['employee_id'] . '|' . $entry['date']]) => 'date_paid',
            !$settings->ts_count_non_working && $isNonWorking($entry['date']) => 'non_working',
            default => null,
        };
    }

    private function entry(Timesheet $t): array
    {
        return [
            'id'             => (int) $t->id,
            'employee_id'    => (int) $t->employee_id,
            'date'           => $t->date->toDateString(),
            'minutes'        => (int) $t->duration_minutes,
            'presence'       => $t->presence,
            'project_id'     => $t->delivery_projects_id ? (int) $t->delivery_projects_id : null,
            'is_non_project' => (bool) $t->is_non_project,
            'ticket_id'      => $t->ticket_id ? (int) $t->ticket_id : null,
        ];
    }

    private function open(): \Illuminate\Database\Eloquent\Builder
    {
        return Timesheet::query()->whereNotIn('id', $this->heldLinks()->select('timesheet_id'));
    }

    /** @return array<string, true> kunci "employeeId|Y-m-d" yang sudah dibayar dokumen lain */
    private function paidDates(?string $from, ?string $to): array
    {
        return $this->heldLinks()
            ->when($from, fn ($q) => $q->whereBetween('work_date', [$from, $to]))
            ->get(['employee_id', 'work_date'])
            ->mapWithKeys(fn ($l) => [$l->employee_id . '|' . substr((string) $l->work_date, 0, 10) => true])
            ->all();
    }

    /**
     * Daftar entri yang belum ditagih, untuk layar pemilihan. Hanya membaca.
     * `reason` kosong berarti bisa dipilih.
     *
     * @return array{entries: array<int, array<string, mixed>>, truncated: bool}
     */
    public function listing(): array
    {
        $settings = ReimbursementSetting::current();
        $models = $this->open()->whereIn('status', ['approved', 'submitted'])
            ->with(['employee.basicData', 'delivery_project:id,io_number,name', 'ticket:ticket_id,ticket_number', 'activity'])
            ->orderByDesc('date')->orderBy('employee_id')->orderBy('id')
            ->limit(self::LIST_LIMIT + 1)->get();
        $truncated = $models->count() > self::LIST_LIMIT;
        $models = $models->take(self::LIST_LIMIT);

        $isNonWorking = fn (string $date) => $this->holidays->isNonWorkingDay($date);
        $paidDates = $this->paidDates(null, null);
        $approved = $models->where('status', 'approved')->map(fn (Timesheet $t) => $this->entry($t));
        $payable = array_fill_keys(array_merge([], ...array_column(
            $this->calculate($approved, $settings, $isNonWorking, $paidDates)['groups'], 'entry_ids'
        )), true);

        $entries = $models->map(function (Timesheet $t) use ($settings, $isNonWorking, $paidDates, $payable) {
            $entry = $this->entry($t);
            $type = $this->typeOf($entry);
            $project = $t->delivery_project;

            return [
                'id'       => $entry['id'],
                'date'     => $entry['date'],
                'emp'      => $entry['employee_id'],
                'name'     => $t->employee?->fullNameLabel() ?? '#' . $entry['employee_id'],
                'type'     => $type ?? 'support',
                'project'  => $entry['project_id'],
                'charged'  => $project ? trim(($project->io_number ? $project->io_number . ' - ' : '') . $project->name)
                    : ($t->ticket ? '#' . $t->ticket->ticket_number : ''),
                'note'     => mb_substr(trim(($t->activity?->name ? $t->activity->name . ': ' : '') . $t->description), 0, 120),
                'minutes'  => $entry['minutes'],
                'presence' => $entry['presence'],
                // Sudah lolos semua syarat per entri tetapi tidak terhitung berarti jam harinya kurang.
                'reason'   => $t->status !== 'approved' ? 'not_approved'
                    : (isset($payable[$entry['id']]) ? null : ($this->reasonFor($entry, $settings, $isNonWorking, $paidDates) ?? 'short_day')),
            ];
        })->values()->all();

        return ['entries' => $entries, 'truncated' => $truncated];
    }

    /**
     * Hitungan untuk entri yang dipilih. Hanya membaca.
     *
     * Satu tanggal dibayar sekali, jadi entri lain milik karyawan yang sama pada tanggal terpilih ikut dihitung.
     *
     * @param  array<int, int>  $ids
     * @return array{rows: Collection, documents: Collection, problems: array<int, string>}
     */
    public function preview(array $ids): array
    {
        $settings = ReimbursementSetting::current();
        $chosen = $this->open()->where('status', 'approved')->whereIn('id', $ids)->get(['id', 'employee_id', 'date']);
        $days = $chosen->mapWithKeys(fn (Timesheet $t) => [$t->employee_id . '|' . $t->date->toDateString() => true])->all();
        $from = $chosen->min('date')?->toDateString();
        $to = $chosen->max('date')?->toDateString();

        $entries = $chosen->isEmpty() ? collect() : $this->open()->where('status', 'approved')
            ->whereIn('employee_id', $chosen->pluck('employee_id')->unique()->all())
            ->where('date', '>=', $from)->where('date', '<', Carbon::parse($to)->addDay()->toDateString())
            ->orderBy('date')->orderBy('id')->get()
            ->map(fn (Timesheet $t) => $this->entry($t))
            ->filter(fn (array $e) => isset($days[$e['employee_id'] . '|' . $e['date']]));

        $result = $this->calculate(
            $entries, $settings, fn (string $date) => $this->holidays->isNonWorkingDay($date),
            $chosen->isEmpty() ? [] : $this->paidDates($from, $to)
        );

        $rows = $this->describe(collect($result['groups']), $settings);
        $documents = $this->documents($rows, $settings);

        return [
            'rows'      => $rows,
            'documents' => $documents,
            'problems'  => $this->problems($documents, $settings),
        ];
    }

    /**
     * Buat dokumen reimbursement dari baris preview yang dipilih. Semua dokumen jadi, atau tidak satu pun.
     *
     * Baris dan nominal dihitung ulang di sini; yang dikirim layar hanya kunci pilihannya.
     *
     * @param  array{entries: array<int, int>, picks: array<int, string>, branch_id?: ?int, supporting_url?: ?string, over_allocation_reason?: ?string, step_signer?: array, step_approver?: array}  $input
     * @return array{allowed: bool, reason: string, requests: array<int, string>}
     */
    public function create(array $input, int $actorId): array
    {
        try {
            $numbers = DB::transaction(function () use ($input, $actorId) {
                $settings = ReimbursementSetting::current();
                $rows = $this->preview($input['entries'])['rows']->keyBy('key');
                $picks = array_unique($input['picks']);

                if (array_diff($picks, $rows->keys()->all()) !== []) {
                    throw new \DomainException('The data changed since this preview was shown. Check the rows again, then create.');
                }

                $each = $settings->ts_payee_mode !== ReimbursementSetting::TS_PAYEE_ONE;
                if (!$each && !$settings->ts_coordinator_id) {
                    throw new \DomainException('Choose the coordinator in Reimbursement Settings, Rules, first.');
                }

                $documents = $rows->only($picks)->values()
                    ->groupBy(fn (array $r) => ($each ? $r['employee_id'] . '|' : '') . $r['type'] . '|' . (int) $r['project_id']);

                // Satu transaksi menahan penomoran RB bulan itu, jadi jumlahnya dibatasi.
                if ($documents->count() > self::MAX_DOCUMENTS) {
                    throw new \DomainException('Select at most ' . self::MAX_DOCUMENTS . ' documents at a time, then create the rest.');
                }

                return $documents->map(fn (Collection $items) => $this->createDocument($items, $settings, $input, $actorId))->values()->all();
            });
        } catch (\DomainException $e) {
            return ['allowed' => false, 'reason' => $e->getMessage(), 'requests' => []];
        } catch (UniqueConstraintViolationException) {
            return ['allowed' => false, 'reason' => 'Some of these timesheet entries were just used by another reimbursement. Show the preview again.', 'requests' => []];
        }

        Log::info('Reimbursements created from timesheets.', ['requests' => $numbers, 'actor_id' => $actorId]);

        return ['allowed' => true, 'reason' => '', 'requests' => $numbers];
    }

    private function createDocument(Collection $rows, ReimbursementSetting $settings, array $input, int $actorId): string
    {
        $first = $rows->first();
        $objectMode = $this->reimbursements->objectMode();
        $today = today()->toDateString();

        $items = $rows->map(function (array $row) use ($objectMode, $input) {
            $onProject = $objectMode && $row['project_id'];

            return [
                'description'         => mb_substr($row['employee'], 0, 200),
                'cost_center_type'    => $onProject ? 'project' : 'branch',
                'delivery_project_id' => $onProject ? $row['project_id'] : null,
                'fund_category'       => $onProject ? ($input['fund_category'][$row['project_id']] ?? null) : null,
                'branch_id'           => $onProject ? null : ($input['branch_id'] ?? null),
                'receipt_no'          => $row['receipt_no'],
                'receipt_date_from'   => $row['from'],
                'receipt_date_to'     => $row['to'],
                'amount'              => $row['amount'],
            ];
        })->values()->all();

        $payload = [
            'request_date'           => $today,
            'title'                  => mb_substr($this->titleFor($rows), 0, 200),
            'supporting_url'         => $input['supporting_url'] ?? null,
            'items'                  => $items,
            'over_allocation_reason' => $input['over_allocation_reason'] ?? null,
            'step_signer'            => $input['step_signer'] ?? [],
            'step_approver'          => $input['step_approver'] ?? [],
            'from_timesheet'         => true,
        ];

        // Aturan yang sama dengan New RB (umur nota, nomor struk, cabang).
        $validator = Validator::make($payload, $this->reimbursements->itemRules($settings, $payload), [
            'items.*.branch_id.required'    => 'Choose the office (branch) to charge.',
            'items.*.branch_id.required_if' => 'Choose the office (branch) to charge.',
        ]);
        if ($validator->fails()) {
            throw new \DomainException($first['charged_to'] . ': ' . $validator->errors()->first());
        }

        $result = $this->reimbursements->submit($first['payee_id'], $payload, $actorId);
        if (!$result['allowed']) {
            throw new \DomainException($first['charged_to'] . ' (' . $first['payee'] . '): ' . $result['reason']);
        }

        $request = $result['request'];
        $now = now();
        $links = [];
        foreach ($rows as $row) {
            foreach ($row['entry_dates'] as $timesheetId => $date) {
                $links[] = [
                    'reimbursement_request_id' => $request->id,
                    'timesheet_id'             => $timesheetId,
                    'active_timesheet_id'      => $timesheetId,
                    'employee_id'              => $row['employee_id'],
                    'work_date'                => $date,
                    'daily_rate'               => $row['rate'],
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ];
            }
        }
        DB::table('reimbursement_timesheet_links')->insert($links);

        return $request->request_no;
    }

    /** Dokumen ditolak, di-void, atau dihapus: entrinya boleh ditagih lagi. Riwayat penghubungnya tetap ada. */
    public static function release(int $requestId): void
    {
        if (!Schema::hasTable('reimbursement_timesheet_links')) {
            return;
        }

        DB::table('reimbursement_timesheet_links')
            ->where('reimbursement_request_id', $requestId)
            ->whereNotNull('active_timesheet_id')
            ->update(['active_timesheet_id' => null, 'released_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Penghubung yang entrinya belum boleh ditagih lagi: dokumennya masih berlaku, atau dokumennya masih tercantum di
     * slip gaji (di-void sesudah masuk payroll). Slip periode terbuka yang dihitung ulang membuang dokumen batal,
     * sehingga entrinya bebas sendiri; slip periode terkunci tetap menahannya.
     */
    private function heldLinks(): \Illuminate\Database\Query\Builder
    {
        return DB::table('reimbursement_timesheet_links')->where(function ($q) {
            $q->whereNotNull('active_timesheet_id');

            if (Schema::hasTable('payroll_slip_items')) {
                $q->orWhereExists(fn ($s) => $s->selectRaw('1')->from('payroll_slip_items as i')
                    ->where('i.source_type', 'reimbursement_request')
                    ->whereColumn('i.source_id', 'reimbursement_timesheet_links.reimbursement_request_id'));
            }
        });
    }

    /** Lengkapi tiap baris dengan nama, penerima, rekening (disamarkan), dan peringatannya. */
    private function describe(Collection $groups, ReimbursementSetting $settings): Collection
    {
        $coordinator = $settings->ts_payee_mode === ReimbursementSetting::TS_PAYEE_ONE ? $settings->ts_coordinator_id : null;
        $ids = $groups->pluck('employee_id')->push($coordinator)->filter()->unique()->values();

        $names = Employee::with('basicData')->whereIn('employee_id', $ids)->get()
            ->mapWithKeys(fn (Employee $e) => [(int) $e->employee_id => $e->fullNameLabel()]);
        $projects = DeliveryProject::whereIn('id', $groups->pluck('project_id')->filter()->unique())
            ->get(['id', 'io_number', 'name'])->keyBy('id');

        $today = now()->toDateString();
        $banks = DB::table('employee_bank')->whereIn('employee_id', $ids)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today))
            ->orderByDesc('valid_from')->get()->groupBy('employee_id')->map->first();

        $labels = [self::TYPE_NON_PROJECT => 'Non Project', self::TYPE_OFFICE => 'Office'];
        $maxAge = (int) $settings->receipt_max_age_days;

        return $groups->map(function (array $g) use ($settings, $coordinator, $names, $projects, $banks, $labels, $maxAge) {
            $project = $g['project_id'] ? $projects->get($g['project_id']) : null;
            $label = $project
                ? trim(($project->io_number ? $project->io_number . ' - ' : '') . $project->name)
                : ($labels[$g['type']] ?? 'Project');

            $payee = $settings->ts_payee_mode === ReimbursementSetting::TS_PAYEE_ONE ? (int) $coordinator : $g['employee_id'];
            $bank = $banks->get($payee);
            $account = (string) ($bank->account_number ?? '');

            $warnings = [];
            if ($payee && $account === '') {
                $warnings[] = 'No bank account on file for the receiver.';
            }
            if ($payee && $g['project_id'] && !$this->access->canCharge($payee, 'project', $g['project_id'])) {
                $warnings[] = 'The receiver is not allowed to charge to this project.';
            }
            if ($maxAge > 0 && Carbon::parse($g['from'])->lt(today()->subDays($maxAge))) {
                $warnings[] = "Some dates are older than {$maxAge} days"
                    . ($settings->blocksOldReceipt() ? ' and will be refused.' : ' and will be flagged.');
            }

            return $g + [
                // Ikut memuat hari, nominal, dan penerima: bila berubah sesudah preview, pilihan lama ditolak.
                'key'        => implode('|', [$g['employee_id'], $g['type'], (int) $g['project_id'], $g['days'], (int) round($g['amount']), $payee]),
                'employee'   => $names->get($g['employee_id'], '#' . $g['employee_id']),
                'charged_to' => $label,
                'payee_id'   => $payee ?: null,
                'payee'      => $payee ? $names->get($payee, '#' . $payee) : null,
                'account'    => $account === '' ? null : trim(($bank->bank_name ?? '') . ' ****' . substr($account, -4)),
                'receipt_no' => 'P' . $g['days'],
                'subject'    => $project->name ?? $label,
                'warnings'   => $warnings,
            ];
        })->sortBy([['charged_to', 'asc'], ['employee', 'asc']])->values();
    }

    /** Judul dokumen: apa yang dibebankan dan rentang tanggal yang benar-benar dibayar. */
    private function titleFor(Collection $rows): string
    {
        return 'TS ' . $rows->first()['subject'] . ' '
            . Carbon::parse($rows->min('from'))->format('d/m/Y') . ' - ' . Carbon::parse($rows->max('to'))->format('d/m/Y');
    }

    /** Baris menjadi dokumen: per karyawan per pembebanan, atau per pembebanan untuk satu koordinator. */
    private function documents(Collection $rows, ReimbursementSetting $settings): Collection
    {
        $each = $settings->ts_payee_mode !== ReimbursementSetting::TS_PAYEE_ONE;

        return $rows
            ->groupBy(fn (array $r) => ($each ? $r['employee_id'] . '|' : '') . $r['type'] . '|' . (int) $r['project_id'])
            ->map(fn (Collection $items) => [
                'title' => $this->titleFor($items),
                'items' => $items->count(),
                'total' => $items->sum('amount'),
            ])
            ->values();
    }

    /** @return array<int, string> Hal yang harus dibereskan sebelum dokumen bisa dibuat. */
    private function problems(Collection $documents, ReimbursementSetting $settings): array
    {
        $problems = [];

        if (!($settings->ts_rate_project > 0 || $settings->ts_rate_non_project > 0 || $settings->ts_rate_office > 0)) {
            $problems[] = 'No daily rate is set. Fill it in under Reimbursement Settings, Rules.';
        }
        if ($settings->ts_payee_mode === ReimbursementSetting::TS_PAYEE_ONE && !$settings->ts_coordinator_id) {
            $problems[] = 'Pay to is One coordinator, but no coordinator is chosen in Settings.';
        }
        if ($settings->hasItemLimit() && $documents->contains(fn ($d) => $d['items'] > $settings->max_items_per_request)) {
            $problems[] = "A document would exceed the limit of {$settings->max_items_per_request} items.";
        }
        $max = (float) $settings->max_request_amount;
        if ($max > 0 && $documents->contains(fn ($d) => $d['total'] > $max)) {
            $problems[] = 'A document would exceed the maximum total per document'
                . ($settings->blocksOverLimit() ? ' and will be refused.' : ' and will be flagged.');
        }

        return $problems;
    }
}
