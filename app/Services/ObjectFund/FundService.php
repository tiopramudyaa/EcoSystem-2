<?php

namespace App\Services\ObjectFund;

use App\Models\CashAdvance\CashAdvance;
use App\Models\ObjectFund\FundEntry;
use App\Models\ObjectFund\FundPool;
use App\Models\ObjectFund\ObjectFlowSetting;
use App\Models\ObjectFund\OfficeSetting;
use App\Models\Reimbursement\ReimbursementRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dana per Object: sisa, pemeriksaan, pengurangan saat disetujui, dan pengembalian.
 *
 * Aturan (keputusan D1 sampai D4 dan E1 sampai E3):
 *  - Sisa = alokasi dikurangi entri `committed`. Dana BERKURANG SAAT DISETUJUI,
 *    bukan saat dikirim; dokumen yang menunggu hanya ditampilkan sebagai informasi.
 *  - Sisa diperiksa ulang tepat sebelum persetujuan terakhir, karena dua dokumen
 *    yang menunggu bisa memakai sisa yang sama.
 *  - Object tanpa kantong dana (Office nonaktif, atau project/tiket tanpa
 *    alokasi) tidak diperiksa dananya.
 *  - Kebijakan bila melebihi sisa: warn (bawaan, alasan wajib) atau block, per Object.
 *  - Tiket support: dana milik tiket itu sendiri bila ada; selain itu dana kontrak Delivery Support-nya,
 *    yang dipakai bersama oleh semua tiket kontrak tersebut.
 *  - Tidak pernah menulis ke `delivery_project_costs` maupun `delivery_support_costs`.
 */
class FundService
{
    public const TYPE_BY_COST_CENTER = [
        'branch'  => FundPool::TYPE_OFFICE,
        'project' => FundPool::TYPE_PROJECT,
        'support' => FundPool::TYPE_SUPPORT,
    ];

    /** Jenis Object (office|project|support) dari sebuah baris item, atau null. */
    public function objectTypeOf(array $item): ?string
    {
        return self::TYPE_BY_COST_CENTER[$item['cost_center_type'] ?? ''] ?? null;
    }

    public function refIdOf(array $item): ?int
    {
        $id = match ($this->objectTypeOf($item)) {
            FundPool::TYPE_OFFICE  => $item['branch_id'] ?? null,
            FundPool::TYPE_PROJECT => $item['delivery_project_id'] ?? null,
            FundPool::TYPE_SUPPORT => $item['ticket_id'] ?? null,
            default                => null,
        };

        return $id ? (int) $id : null;
    }

    /**
     * Kantong dana yang berlaku untuk sebuah baris, atau null bila tidak diperiksa.
     */
    public function poolFor(array $item, Carbon $date): ?FundPool
    {
        $type = $this->objectTypeOf($item);
        $ref  = $this->refIdOf($item);

        if ($type === null || $ref === null) {
            return null;
        }

        $category = trim((string) ($item['fund_category'] ?? ''));

        if ($type === FundPool::TYPE_OFFICE) {
            return $this->officePool($ref, (string) ($item['cost_center_label'] ?? ''), $date);
        }

        $base = $this->poolsOf($type, $ref);

        // Kategori yang diminta lebih dulu, lalu kantong umum (kategori kosong).
        return (clone $base)->where('category', $category)->first()
            ?? (clone $base)->where('category', '')->first();
    }

    /**
     * Kategori yang wajib dipilih untuk sebuah project: kosong bila tidak berdana atau punya kantong umum.
     *
     * @return array<int, string>
     */
    public function requiredCategories(string $type, int $ref): array
    {
        $pools = $this->poolsOf($type, $ref)->pluck('category');

        return $pools->contains('') ? [] : $pools->filter()->unique()->values()->all();
    }

    /**
     * Query kantong yang berlaku untuk sebuah project atau tiket (semua kategorinya). Sebuah tiket tanpa dana
     * sendiri memakai dana kontrak support-nya.
     */
    public function poolsOf(string $type, int $ref)
    {
        $own = FundPool::usable()->where('object_type', $type)->where('ref_id', $ref);

        if ($type !== FundPool::TYPE_SUPPORT || (clone $own)->exists()) {
            return $own;
        }

        $contract = $this->fundedContractOf($ref);

        return $contract === null ? $own : FundPool::usable()->where('object_type', FundPool::TYPE_CONTRACT)->where('ref_id', $contract);
    }

    /** Kontrak support berdana milik sebuah tiket; bila tiket tercatat di beberapa, yang terbaru. */
    private function fundedContractOf(int $ticketId): ?int
    {
        if (!Schema::hasTable('delivery_support_activities')) {
            return null;
        }

        $contracts = DB::table('delivery_support_activities')->where('ticket_id', $ticketId)->pluck('delivery_support_id');

        if ($contracts->isEmpty()) {
            return null;
        }

        $id = FundPool::usable()->where('object_type', FundPool::TYPE_CONTRACT)->whereIn('ref_id', $contracts)->max('ref_id');

        return $id ? (int) $id : null;
    }

    /** Tiket yang saat ini mengambil dari dana sebuah kontrak. @return array<int, int> */
    private function ticketsDrawingFrom(int $contractId): array
    {
        $tickets = DB::table('delivery_support_activities')->where('delivery_support_id', $contractId)
            ->whereNotNull('ticket_id')->distinct()->pluck('ticket_id')->map(fn ($v) => (int) $v);
        $withOwnFund = FundPool::usable()->where('object_type', FundPool::TYPE_SUPPORT)->whereIn('ref_id', $tickets)->pluck('ref_id')->all();

        return $tickets->reject(fn ($id) => in_array($id, $withOwnFund, true) || $this->fundedContractOf($id) !== $contractId)
            ->values()->all();
    }

    /** Kantong bulanan Office dibuat dari pengaturan cabang; null bila dana cabang nonaktif. */
    private function officePool(int $branchId, string $label, Carbon $date): ?FundPool
    {
        $setting = OfficeSetting::where('branch_id', $branchId)->first();

        if (!$setting || !$setting->fund_active) {
            return null;
        }

        $period = $date->format('Y-m');

        $keys = ['object_type' => FundPool::TYPE_OFFICE, 'ref_id' => $branchId, 'category' => '', 'period' => $period];

        try {
            $pool = FundPool::firstOrCreate($keys, [
                'ref_label' => $label !== '' ? $label : null,
                'amount'    => $setting->monthly_amount,
                'is_active' => true,
                'status'    => FundPool::STATUS_APPROVED,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // Dua permintaan membuat kantong bulan yang sama bersamaan: yang kalah memakai yang sudah ada.
            $pool = FundPool::where($keys)->firstOrFail();
        }

        // Mengubah nominal bulanan memengaruhi bulan berjalan dan mendatang,
        // tidak menulis ulang bulan yang sudah lewat.
        if ($period >= now()->format('Y-m') && (float) $pool->amount !== (float) $setting->monthly_amount) {
            $pool->update(['amount' => $setting->monthly_amount]);
        }

        return $pool;
    }

    /**
     * @return array{allocation: float, committed: float, available: float, pending: float}
     */
    public function balance(FundPool $pool): array
    {
        $committed = (float) FundEntry::where('pool_id', $pool->id)
            ->where('status', FundEntry::STATUS_COMMITTED)
            ->sum('amount');

        $allocation = $this->allocationOf($pool);

        return [
            'allocation' => $allocation,
            'committed'  => $committed,
            'available'  => round($allocation - $committed, 2),
            'pending'    => $this->pending($pool),
        ];
    }

    /**
     * Alokasi yang berlaku. Kantong yang mengikuti rencana biaya project membaca nilainya langsung
     * dari sana (release, selain itu budget). Bila barisnya hilang atau kosong, nilai terakhir yang
     * tersimpan tetap dipakai supaya dana tidak mendadak nol.
     */
    public function allocationOf(FundPool $pool): float
    {
        if ($pool->isLinked()) {
            $linked = app(ProjectBudgetReader::class)->amountFor($pool);

            if ($linked !== null) {
                if (abs((float) $pool->amount - $linked) >= 0.005) {
                    $pool->forceFill(['amount' => $linked])->save();
                }

                return $linked;
            }
        }

        return (float) $pool->amount;
    }

    /** Jumlah dokumen yang masih menunggu untuk kantong ini. Hanya informasi, tidak mengurangi sisa. */
    private function pending(FundPool $pool): float
    {
        $contractTickets = $pool->object_type === FundPool::TYPE_CONTRACT ? ($this->ticketsDrawingFrom((int) $pool->ref_id) ?: [0]) : [];

        $query = DB::table('reimbursement_items as i')
            ->join('reimbursement_requests as r', 'r.id', '=', 'i.reimbursement_request_id')
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', ReimbursementRequest::OPEN_STATUSES);

        switch ($pool->object_type) {
            case FundPool::TYPE_OFFICE:
                $query->where('i.cost_center_type', 'branch')->where('i.branch_id', $pool->ref_id);
                if ($pool->period !== '') {
                    $query->whereBetween('r.request_date', [
                        Carbon::createFromFormat('Y-m', $pool->period)->startOfMonth()->toDateString(),
                        Carbon::createFromFormat('Y-m', $pool->period)->endOfMonth()->toDateString(),
                    ]);
                }
                break;
            case FundPool::TYPE_PROJECT:
                $query->where('i.cost_center_type', 'project')->where('i.delivery_project_id', $pool->ref_id)
                    ->whereRaw("COALESCE(i.fund_category, '') = ?", [$pool->category]);
                break;
            case FundPool::TYPE_SUPPORT:
                $query->where('i.cost_center_type', 'support')->where('i.ticket_id', $pool->ref_id)
                    ->whereRaw("COALESCE(i.fund_category, '') = ?", [$pool->category]);
                break;
            case FundPool::TYPE_CONTRACT:
                $query->where('i.cost_center_type', 'support')->whereIn('i.ticket_id', $contractTickets)
                    ->whereRaw("COALESCE(i.fund_category, '') = ?", [$pool->category]);
                break;
        }

        $total = (float) $query->sum('i.amount');

        // Cash Advance yang masih menunggu juga ditampilkan sebagai informasi.
        $advances = DB::table('cash_advances as c')
            ->whereNull('c.deleted_at')
            ->whereIn('c.status', [CashAdvance::STATUS_SUBMITTED, CashAdvance::STATUS_IN_REVIEW]);

        switch ($pool->object_type) {
            case FundPool::TYPE_OFFICE:
                $advances->where('c.cost_center_type', 'branch')->where('c.charged_branch_id', $pool->ref_id);
                if ($pool->period !== '') {
                    $advances->whereBetween('c.request_date', [
                        Carbon::createFromFormat('Y-m', $pool->period)->startOfMonth()->toDateString(),
                        Carbon::createFromFormat('Y-m', $pool->period)->endOfMonth()->toDateString(),
                    ]);
                }
                break;
            case FundPool::TYPE_PROJECT:
                $advances->where('c.cost_center_type', 'project')->where('c.charged_project_id', $pool->ref_id)
                    ->whereRaw("COALESCE(c.fund_category, '') = ?", [$pool->category]);
                break;
            case FundPool::TYPE_SUPPORT:
                $advances->where('c.cost_center_type', 'support')->where('c.charged_ticket_id', $pool->ref_id)
                    ->whereRaw("COALESCE(c.fund_category, '') = ?", [$pool->category]);
                break;
            case FundPool::TYPE_CONTRACT:
                $advances->where('c.cost_center_type', 'support')->whereIn('c.charged_ticket_id', $contractTickets)
                    ->whereRaw("COALESCE(c.fund_category, '') = ?", [$pool->category]);
                break;
        }

        return $total + (float) $advances->sum('c.amount');
    }

    /**
     * Periksa sebuah dokumen BARU (saat dikirim) terhadap sisa dana.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{blocked: ?string, warnings: array<int, array<string, mixed>>, needs_reason: bool, checked: array<int, array<string, mixed>>}
     */
    public function evaluate(array $items, Carbon $date, ObjectFlowSetting $settings): array
    {
        // Kategori harus sesuai dengan kantong yang ada. Tanpa ini, mengarang kategori (atau
        // mengosongkannya) pada Object yang hanya punya kantong berkategori melewati pemeriksaan dana.
        foreach ($items as $item) {
            if ($message = $this->categoryProblem($item, $date)) {
                return ['blocked' => $message, 'warnings' => [], 'needs_reason' => false, 'checked' => []];
            }
        }

        $demand = $this->demandByPool($items, $date);

        $blocked  = null;
        $warnings = [];
        $checked  = [];

        foreach ($demand as $row) {
            /** @var FundPool $pool */
            $pool    = $row['pool'];
            $balance = $this->balance($pool);
            $over    = round($row['amount'] - $balance['available'], 2);

            $checked[] = [
                'pool'      => $pool->label(),
                'available' => $balance['available'],
                'requested' => $row['amount'],
                'over'      => max(0.0, $over),
            ];

            if ($over <= 0) {
                continue;
            }

            if ($settings->policyFor($pool->object_type) === ObjectFlowSetting::POLICY_BLOCK) {
                // Sisa dana tidak disebut: pemohon tidak melihat dana, hanya berapa yang melebihinya.
                $blocked ??= 'The amount for ' . $pool->label() . ' exceeds the remaining fund by '
                    . ReimbursementRequest::formatRupiah($over)
                    . '. Reduce the amount or ask Finance for a larger allocation.';
            } else {
                $warnings[] = [
                    'pool'      => $pool->label(),
                    'over'      => $over,
                    'available' => $balance['available'],
                ];
            }
        }

        return [
            'blocked'      => $blocked,
            'warnings'     => $warnings,
            'needs_reason' => $warnings !== [],
            'checked'      => $checked,
        ];
    }

    /**
     * Pesan bila kategori sebuah baris tidak cocok dengan kantong dana Object-nya; null bila baik-baik saja.
     * Object tanpa kantong sama sekali tidak diperiksa dananya (itu bukan masalah kategori).
     */
    private function categoryProblem(array $item, Carbon $date): ?string
    {
        $type = $this->objectTypeOf($item);
        $ref  = $this->refIdOf($item);

        if ($type === null || $ref === null || $type === FundPool::TYPE_OFFICE) {
            return null;
        }

        $pools = $this->poolsOf($type, $ref)->pluck('category');

        if ($pools->isEmpty()) {
            return null;
        }

        $category = trim((string) ($item['fund_category'] ?? ''));

        if ($pools->contains('') || $pools->contains($category)) {
            return null;
        }

        $names = $pools->filter()->values()->implode(', ');
        $label = trim((string) ($item['cost_center_label'] ?? '')) ?: ucfirst($type);

        return $category === ''
            ? 'Choose a fund category for ' . $label . '. Available: ' . $names . '.'
            : 'The category "' . $category . '" is not set up for ' . $label . '. Available: ' . $names . '.';
    }

    /** Kunci baris kantong dana yang disentuh dokumen agar dua persetujuan tidak memakai sisa yang sama. */
    private function lockPoolsFor(array $items, Carbon $date): void
    {
        $ids = [];

        foreach ($items as $item) {
            $pool = $this->poolFor($item, $date);
            if ($pool) {
                $ids[$pool->id] = $pool->id;
            }
        }

        if ($ids !== []) {
            FundPool::whereIn('id', array_values($ids))->lockForUpdate()->get();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{pool: FundPool, amount: float}>
     */
    private function demandByPool(array $items, Carbon $date): array
    {
        $demand = [];

        foreach ($items as $item) {
            $pool = $this->poolFor($item, $date);

            if (!$pool) {
                continue;
            }

            $demand[$pool->id] ??= ['pool' => $pool, 'amount' => 0.0];
            $demand[$pool->id]['amount'] += (float) ($item['amount'] ?? 0);
        }

        return array_values($demand);
    }

    /**
     * Pemeriksaan ulang tepat sebelum persetujuan terakhir. Mengembalikan pesan
     * bila kebijakan Blokir dan sisa kini tidak cukup, selain itu null.
     */
    public function recheckForApproval(ReimbursementRequest $request, ObjectFlowSetting $settings): ?string
    {
        if ($this->alreadyCommitted($request)) {
            return null;
        }

        $items = $request->items->map(fn ($i) => $i->toArray())->all();
        $date  = Carbon::parse($request->request_date);

        $this->lockPoolsFor($items, $date);

        $result = $this->evaluate($items, $date, $settings);

        return $result['blocked']
            ? 'The remaining fund changed since this document was submitted. ' . $result['blocked']
            : null;
    }

    private function alreadyCommitted(ReimbursementRequest $request): bool
    {
        return FundEntry::where('document_type', 'reimbursement')
            ->where('document_id', $request->id)
            ->where('status', FundEntry::STATUS_COMMITTED)
            ->exists();
    }

    /**
     * Kurangi dana saat dokumen disetujui sepenuhnya. Idempoten: pemanggilan kedua
     * untuk dokumen yang sama tidak menggandakan entri.
     *
     * @return int jumlah entri yang ditulis
     */
    public function commit(ReimbursementRequest $request, int $actorId): int
    {
        if ($this->alreadyCommitted($request)) {
            return 0;
        }

        $written = 0;
        $date    = Carbon::parse($request->request_date);

        foreach ($request->items as $item) {
            $pool = $this->poolFor($item->toArray(), $date);

            if (!$pool) {
                continue;
            }

            $available = $this->balance($pool)['available'];
            $amount    = (float) $item->amount;

            FundEntry::create([
                'pool_id'         => $pool->id,
                'document_type'   => 'reimbursement',
                'document_id'     => $request->id,
                'item_id'         => $item->id,
                'amount'          => $amount,
                'status'          => FundEntry::STATUS_COMMITTED,
                'over_allocation' => $amount > $available,
                'created_by'      => $actorId,
            ]);

            $written++;
        }

        return $written;
    }

    /** Kembalikan dana sebuah dokumen Reimbursement (void oleh Finance). */
    public function release(ReimbursementRequest $request, int $actorId, string $reason): int
    {
        return $this->releaseDocument('reimbursement', (int) $request->id, $actorId, $reason);
    }

    /** Kembalikan dana dokumen modul apa pun: semua entri `committed` menjadi `voided`. */
    public function releaseDocument(string $documentType, int $documentId, int $actorId, string $reason): int
    {
        return FundEntry::where('document_type', $documentType)
            ->where('document_id', $documentId)
            ->where('status', FundEntry::STATUS_COMMITTED)
            ->update([
                'status'      => FundEntry::STATUS_VOIDED,
                'voided_at'   => now(),
                'voided_by'   => $actorId,
                'void_reason' => mb_substr($reason, 0, 255),
            ]);
    }

    // ── Ringkasan dana untuk penyetuju ──────────────────────────────────────

    /**
     * Keadaan dana yang relevan dengan sebuah Reimbursement, untuk ditampilkan
     * kepada penyetuju saat memutuskan. Hanya MEMBACA.
     *
     * @return array<int, array<string, mixed>>
     */
    public function summaryForReimbursement(ReimbursementRequest $request): array
    {
        $request->loadMissing('items');

        $state = $request->isVoided() ? 'voided' : ($request->isOpen() ? 'waiting' : ($request->status === ReimbursementRequest::STATUS_APPROVED ? 'approved' : 'closed'));

        return $this->summaryFor(
            $request->items->map(fn ($i) => $i->toArray())->all(),
            Carbon::parse($request->request_date),
            'reimbursement',
            (int) $request->id,
            $state
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function summaryForCashAdvance(CashAdvance $advance): array
    {
        $state = $advance->isVoided() ? 'voided' : ($advance->isOpen() ? 'waiting' : ($advance->status === CashAdvance::STATUS_APPROVED ? 'approved' : 'closed'));

        return $this->summaryFor([$this->itemOfCashAdvance($advance)], Carbon::parse($advance->request_date), 'cash_advance', (int) $advance->id, $state);
    }

    /**
     * Satu baris per kantong dana yang disentuh dokumen, ditambah baris untuk
     * Object yang tidak punya dana (tidak diperiksa).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function summaryFor(array $items, Carbon $date, string $documentType, int $documentId, string $state): array
    {
        $settings = ObjectFlowSetting::current();
        $groups   = [];
        $nofund   = [];

        foreach ($items as $item) {
            $pool = $this->poolFor($item, $date);
            $type = $this->objectTypeOf($item);

            if (!$pool) {
                if ($type !== null) {
                    $label = trim((string) ($item['cost_center_label'] ?? ''));
                    $nofund[$type . '|' . $label] = ['type' => $type, 'label' => $label !== '' ? $label : ucfirst($type)];
                }
                continue;
            }

            $groups[$pool->id] ??= ['pool' => $pool, 'amount' => 0.0];
            $groups[$pool->id]['amount'] += (float) ($item['amount'] ?? 0);
        }

        $rows = [];

        foreach ($groups as $g) {
            /** @var FundPool $pool */
            $pool    = $g['pool'];
            $balance = $this->balance($pool);

            $mine = (float) FundEntry::where('pool_id', $pool->id)
                ->where('document_type', $documentType)->where('document_id', $documentId)
                ->where('status', FundEntry::STATUS_COMMITTED)->sum('amount');

            $thisAmount = (float) $g['amount'];
            $waiting    = $state === 'waiting';
            $after      = $mine > 0 ? $balance['available'] : ($waiting ? round($balance['available'] - $thisAmount, 2) : null);

            $rows[] = [
                'kind'           => 'fund',
                'label'          => $pool->label(),
                'object'         => $pool->object_type,
                'allocation'     => $balance['allocation'],
                'used'           => round($balance['committed'] - $mine, 2),
                'pending_others' => max(0.0, round($balance['pending'] - ($waiting ? $thisAmount : 0), 2)),
                'this_document'  => $mine > 0 ? $mine : $thisAmount,
                'remaining_now'  => $balance['available'],
                'remaining_after' => $after,
                'over'           => $after !== null && $after < 0,
                'policy'         => $settings->policyFor($pool->object_type),
                'state'          => $state,
            ];
        }

        foreach ($nofund as $n) {
            $rows[] = ['kind' => 'nofund', 'label' => $n['label'], 'object' => $n['type'], 'state' => $state];
        }

        return $rows;
    }

    // ── Cash Advance ────────────────────────────────────────────────────────
    //
    // Satu Cash Advance = satu Object = satu entri dana. Dana dikurangi saat CA
    // disetujui sebesar nominal uang muka. Setelah Cash Advance Report disetujui
    // dan CA berstatus settled, entrinya disesuaikan menjadi nominal yang
    // sungguh dibelanjakan (reported), sehingga dana mencerminkan pemakaian nyata.

    /** CA sebagai baris item agar memakai pemeriksa dan pencari kantong yang sama. */
    public function itemOfCashAdvance(CashAdvance $advance, ?float $amount = null): array
    {
        return [
            'cost_center_type'    => $advance->cost_center_type,
            'branch_id'           => $advance->charged_branch_id,
            'delivery_project_id' => $advance->charged_project_id,
            'ticket_id'           => $advance->charged_ticket_id,
            'fund_category'       => $advance->fund_category,
            'cost_center_label'   => $advance->charged_to_label,
            'amount'              => $amount ?? (float) $advance->amount,
        ];
    }

    private function advanceCommitted(CashAdvance $advance): bool
    {
        return FundEntry::where('document_type', 'cash_advance')
            ->where('document_id', $advance->id)
            ->where('status', FundEntry::STATUS_COMMITTED)
            ->exists();
    }

    /** Pemeriksaan ulang sisa tepat sebelum persetujuan terakhir sebuah CA. */
    public function recheckAdvanceForApproval(CashAdvance $advance, ObjectFlowSetting $settings): ?string
    {
        if ($this->advanceCommitted($advance)) {
            return null;
        }

        $items = [$this->itemOfCashAdvance($advance)];
        $date  = Carbon::parse($advance->request_date);

        $this->lockPoolsFor($items, $date);

        $result = $this->evaluate($items, $date, $settings);

        return $result['blocked']
            ? 'The remaining fund changed since this cash advance was submitted. ' . $result['blocked']
            : null;
    }

    /** Kurangi dana saat CA disetujui sepenuhnya. Idempoten. */
    public function commitAdvance(CashAdvance $advance, int $actorId): int
    {
        if ($this->advanceCommitted($advance)) {
            return 0;
        }

        $item = $this->itemOfCashAdvance($advance);
        $pool = $this->poolFor($item, Carbon::parse($advance->request_date));

        if (!$pool) {
            return 0;
        }

        $available = $this->balance($pool)['available'];

        FundEntry::create([
            'pool_id'         => $pool->id,
            'document_type'   => 'cash_advance',
            'document_id'     => $advance->id,
            'item_id'         => 0,
            'amount'          => (float) $advance->amount,
            'status'          => FundEntry::STATUS_COMMITTED,
            'over_allocation' => (float) $advance->amount > $available,
            'created_by'      => $actorId,
        ]);

        return 1;
    }

    /**
     * Samakan entri dana CA dengan keadaan terbaru: nominal uang muka selama belum
     * settled, nominal yang dilaporkan sesudah settled. Idempoten; dipanggil setiap
     * kali Cash Advance Report berubah.
     */
    public function syncAdvanceEntry(CashAdvance $advance): void
    {
        $entry = FundEntry::where('document_type', 'cash_advance')
            ->where('document_id', $advance->id)
            ->where('status', FundEntry::STATUS_COMMITTED)
            ->first();

        if (!$entry) {
            return;
        }

        $settled = $advance->settlement_status === CashAdvance::SETTLE_SETTLED && $advance->reported_amount !== null;
        $target  = $settled ? (float) $advance->reported_amount : (float) $advance->amount;

        if (abs((float) $entry->amount - $target) < 0.005) {
            return;
        }

        $entry->update(['amount' => $target]);

        // Tanda "melebihi alokasi" dihitung ulang terhadap sisa tanpa entri ini.
        $remaining = $this->balance($entry->pool)['available'];
        $entry->update(['over_allocation' => $remaining < 0]);
    }
}
