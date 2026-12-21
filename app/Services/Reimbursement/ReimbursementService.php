<?php

namespace App\Services\Reimbursement;

use App\Models\Attendance\Branch;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\ObjectFund\FundEntry;
use App\Models\ObjectFund\ObjectFlowSetting;
use App\Models\Reimbursement\ReimbursementApprovalStep;
use App\Models\Reimbursement\ReimbursementItem;
use App\Models\Reimbursement\ReimbursementRequest;
use App\Models\Reimbursement\ReimbursementRequestApproval;
use App\Models\Reimbursement\ReimbursementSetting;
use App\Models\ReportingPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mesin pengajuan dan persetujuan reimbursement.
 *
 * AGNOSTIK TERHADAP TRANSPORT: menerima array biasa, bukan Request, sehingga bila
 * kelak endpoint mobile atau impor Excel dibuka, cukup menambah controller tipis
 * tanpa menyentuh aturan bisnisnya. Pola yang sama dipakai AttendanceService dan
 * OvertimeService.
 *
 * Seluruh gerbang bisnis mengembalikan ['allowed' => bool, 'reason' => string]
 * meniru PeriodService yang sudah jadi konvensi di basis kode ini.
 *
 * 🔴 `employee_id` SELALU diterima sebagai argumen dari pemanggil yang
 * mengambilnya dari sesi - tidak pernah dari badan request. Ini yang mencegah
 * seseorang mengajukan reimbursement atas nama rekannya. Satu-satunya
 * pengecualian adalah pembuatan oleh admin ("New RB"), yang menyebut karyawannya
 * secara eksplisit DAN mencatat pembuatnya di `created_by`.
 *
 * PEMBAGIAN TUGAS dengan ReimbursementTotalService: yang murni menghitung dan
 * MENANDAI ada di sana; yang MENOLAK ada di sini, karena penolakan selalu
 * menyangkut keadaan di luar item - periode terkunci, langkah persetujuan, dan
 * kebijakan batas nominal.
 */
class ReimbursementService
{
    use \App\Services\Approval\LocksApprovalStep;

    /** The largest amount one item may carry: 14 digits, so 255 items still fit the decimal(20,2) totals. */
    public const MAX_ITEM_AMOUNT = 99999999999999;

    public function __construct(private ReimbursementTotalService $totals)
    {
    }

    private function funds(): \App\Services\ObjectFund\FundService
    {
        return app(\App\Services\ObjectFund\FundService::class);
    }

    private function objectResolver(): \App\Services\ObjectFund\ObjectApproverResolver
    {
        return app(\App\Services\ObjectFund\ObjectApproverResolver::class);
    }
    // =======================================================================
    // PENGAJUAN
    // =======================================================================

    /**
     * Ajukan reimbursement.
     *
     * @param  array{request_date: string, title: string, supporting_url: ?string, items: array}  $payload
     * @param  int|null  $createdBy  Diisi HANYA bila admin membuat atas nama karyawan.
     * @return array{allowed: bool, reason: string, request: ?ReimbursementRequest}
     */
    public function submit(int $employeeId, array $payload, ?int $createdBy = null): array
    {
        $settings = ReimbursementSetting::current();
        $date     = Carbon::parse($payload['request_date'])->startOfDay();

        $gate = $this->checkDateRules($date, $settings, $createdBy !== null);
        if (!$gate['allowed']) {
            return $gate + ['request' => null];
        }

        $currency = $this->resolveCurrency($payload['currency'] ?? null);

        // Konsep Object (Project / Office / Support, dana, penyetuju otomatis)
        // hanya berlaku bila diaktifkan di pengaturan. Mati = perilaku lama.
        $objectSettings = ObjectFlowSetting::current();
        $objectMode     = (bool) $objectSettings->enabled;

        $items = $this->normaliseItems($payload['items'] ?? [], $currency, $objectMode);

        $gate = $this->checkItemRules($items, $settings);
        if (!$gate['allowed']) {
            return $gate + ['request' => null];
        }

        $evaluated = $this->totals->evaluate($items, $this->rulesFrom($settings, $payload, $currency));

        // Satu-satunya aturan item yang dapat MENOLAK, dan hanya bila pemilik
        // sistem memilih mode `block` (Keputusan D107). Batas nominal berdenominasi
        // rupiah, jadi hanya berlaku pada dokumen IDR.
        if ($currency === ReimbursementRequest::DEFAULT_CURRENCY
            && $settings->blocksOverLimit()
            && $this->totals->exceedsLimit($evaluated['total'], $settings->max_request_amount)) {

            return [
                'allowed' => false,
                'reason'  => 'The total of ' . ReimbursementRequest::formatRupiah($evaluated['total'])
                           . ' exceeds the maximum of '
                           . ReimbursementRequest::formatRupiah($settings->max_request_amount)
                           . '. Ask HR to raise the limit in Reimbursement Settings.',
                'request' => null,
            ];
        }

        // ── Konsep Object: target, dana, dan penyetuju otomatis ─────────────
        $objectSteps       = [];
        $overAllocReason   = null;
        $objectNotes       = [];

        if ($objectMode) {
            $gate = $this->checkObjectItems($items, $employeeId);
            if (!$gate['allowed']) {
                return $gate + ['request' => null];
            }

            $obj = $this->totals->chargedToObjects($items);
            $evaluated['charged_branch_id'] = $obj['branch_id'];
            $evaluated['charged_to_label']  = $obj['label'];

            $fund = $this->funds()->evaluate($items, $date, $objectSettings);

            if ($fund['blocked'] !== null) {
                return ['allowed' => false, 'reason' => $fund['blocked'], 'request' => null];
            }

            if ($fund['needs_reason']) {
                $overAllocReason = trim((string) ($payload['over_allocation_reason'] ?? ''));

                if (mb_strlen($overAllocReason) < 10) {
                    $first = $fund['warnings'][0];

                    return [
                        'allowed' => false,
                        'reason'  => 'The amount exceeds the remaining fund for ' . $first['pool'] . ' by '
                                   . ReimbursementRequest::formatRupiah($first['over'])
                                   . '. Write the reason in at least 10 characters to submit anyway.',
                        'request' => null,
                    ];
                }
            }

            $resolved = $this->objectResolver()->resolve($items, $employeeId, $objectSettings);

            if ($resolved['error'] !== null) {
                return ['allowed' => false, 'reason' => $resolved['error'], 'request' => null];
            }

            $objectSteps = $resolved['steps'];
            $objectNotes = $resolved['skipped'];
        }

        // Langkah persetujuan harus ada SEBELUM dokumen dibuat. Tanpa satu pun
        // langkah aktif, dokumen akan lahir tanpa jalan keluar - tidak dapat
        // disetujui maupun ditolak siapa pun.
        $steps = $this->activeSteps();
        if ($objectMode) {
            $types = $this->objectTypesOf($items);
            $steps = $steps->filter(fn (ReimbursementApprovalStep $st) => $st->appliesToTypes($types))->values();
        }

        // Langkah "Mark transfer done" baru berjalan sesudah dokumen disetujui, jadi ia saja tidak cukup.
        $deciding = $steps->reject(fn (ReimbursementApprovalStep $st) => $st->actionValue() === ReimbursementApprovalStep::ACTION_DONE);
        if ($deciding->isEmpty() && $objectSteps === []) {
            return [
                'allowed' => false,
                'reason'  => 'No approval step is configured yet. Ask HR to set one up in Reimbursement Settings.',
                'request' => null,
            ];
        }

        // Langkah yang dipilih pemohon WAJIB terisi, dengan kandidat langkahnya.
        // Pada konsep Object pemohon tidak memilih penyetuju sama sekali: langkah
        // konfigurasi memakai definisinya sendiri (role atau orang di Settings).
        $choices = $objectMode ? [] : $this->resolveChoices($steps, $payload['step_approver'] ?? []);
        if ($choices === null) {
            return [
                'allowed' => false,
                'reason'  => 'Choose who will act on every step marked "chosen by requester".',
                'request' => null,
            ];
        }

        // Konsep Object: bila satu "Signs as" berisi beberapa orang, pemohon memilih siapa yang menandatangani.
        if ($objectMode) {
            foreach ($steps as $st) {
                $signers = $this->signerCandidates($st, $employeeId, $settings);
                if ($signers === []) {
                    continue;
                }

                if (count($signers) === 1) {
                    $choices[$st->order_seq] = $signers[0];
                    continue;
                }

                $picked = (int) (($payload['step_signer'] ?? [])[$st->id] ?? 0);
                if (!in_array($picked, $signers, true)) {
                    return [
                        'allowed' => false,
                        'reason'  => 'Choose who signs as ' . ReimbursementApprovalStep::signLabel($st->signs_as, $st->name) . '.',
                        'request' => null,
                    ];
                }

                $choices[$st->order_seq] = $picked;
            }
        }

        // Kolom "Approver" di rekap: orang yang dipilih pada langkah bertanda
        // approver (atau langkah pilihan pertama bila tidak ada yang bertanda).
        $approverStep = $steps->first(fn ($st) => isset($choices[$st->order_seq]) && in_array($st->signs_as, ReimbursementApprovalStep::SIGNS_APPROVED_BY, true))
            ?? $steps->first(fn ($st) => isset($choices[$st->order_seq]));
        $approverId = $approverStep ? $choices[$approverStep->order_seq] : null;

        $flags = $evaluated['flags'];
        if ($objectMode) {
            $flags[] = ReimbursementRequest::FLAG_OBJECT_FLOW;
        }
        if ($createdBy !== null && $createdBy !== $employeeId) {
            $flags[] = ReimbursementRequest::FLAG_CREATED_ON_BEHALF;
        }
        // Diisi hanya oleh TimesheetReimbursementService; form biasa mengirim data tervalidasi tanpa kunci ini.
        if (!empty($payload['from_timesheet'])) {
            $flags[] = ReimbursementRequest::FLAG_FROM_TIMESHEET;
        }

        $request = DB::transaction(function () use (
            $employeeId, $createdBy, $date, $payload, $items, $evaluated, $flags, $steps, $currency, $approverId, $choices,
            $objectMode, $objectSteps, $overAllocReason, $deciding
        ) {
            $request = ReimbursementRequest::create([
                'request_no'        => $this->nextRequestNo($date),
                'employee_id'       => $employeeId,
                'created_by'        => $createdBy,
                'approver_id'       => $approverId,
                'request_date'      => $date->toDateString(),
                'title'             => $payload['title'],
                'supporting_url'    => $payload['supporting_url'] ?? null,
                'charged_branch_id' => $evaluated['charged_branch_id'],
                'charged_to_label'  => $evaluated['charged_to_label'],
                'currency'          => $currency,
                'total_amount'      => $evaluated['total'],
                'item_count'        => $evaluated['item_count'],
                'status'            => ReimbursementRequest::STATUS_SUBMITTED,
                'current_step_order' => $objectMode ? 1 : $deciding->first()->order_seq,
                'flags'             => array_values(array_unique($flags)),
                'over_allocation_reason' => $overAllocReason,
                'period_year'       => (int) $date->format('Y'),
                'period_month'      => (int) $date->format('n'),
            ]);

            $this->writeItems($request, $items);

            if ($objectMode) {
                $this->snapshotObjectSteps($request, $objectSteps, $steps, $choices);
            } else {
                $this->snapshotSteps($request, $steps, $choices);
            }

            return $request;
        });

        // Tanda tangan pemohon dari master data, bila ada (tidak menghalangi).
        $requesterSignature = $this->copySignature($employeeId, 'reimbursement-signatures/' . $request->id);
        if ($requesterSignature !== null) {
            $request->update(['requester_signature_path' => $requesterSignature]);
        }

        $fresh = $request->fresh(['items', 'approvals']);
        $firstStep = $fresh->currentApproval();
        if ($firstStep) {
            $this->notifyApprovers($fresh, $firstStep, true);
        }

        return [
            'allowed' => true,
            'reason'  => '',
            'request' => $fresh,
        ];
    }

    /**
     * Ubah dokumen yang masih berjalan (sisi HR, slug `.manage`).
     *
     * Item ditulis ulang seluruhnya, bukan ditambal satu-satu: form mengirim
     * keadaan akhir yang dikehendaki, dan mencocokkan baris lama dengan baris
     * baru satu per satu hanya menambah jalan bagi total menyimpang dari isinya.
     *
     * @return array{allowed: bool, reason: string}
     */
    public function update(ReimbursementRequest $request, array $payload, int $actorId): array
    {
        if (!$request->isEditable()) {
            return [
                'allowed' => false,
                'reason'  => 'This document is already closed and can no longer be edited.',
            ];
        }

        if ($request->hasFlag(ReimbursementRequest::FLAG_FROM_TIMESHEET)) {
            return [
                'allowed' => false,
                'reason'  => 'This document was created from timesheets, so it cannot be edited. Reject or delete it, then create it again.',
            ];
        }

        $settings = ReimbursementSetting::current();
        $currency = $this->resolveCurrency($request->currency);
        $objectDoc = $request->hasFlag(ReimbursementRequest::FLAG_OBJECT_FLOW);
        $items    = $this->normaliseItems($payload['items'] ?? [], $currency, $objectDoc);

        $gate = $this->checkItemRules($items, $settings);
        if (!$gate['allowed']) {
            return $gate;
        }

        if ($objectDoc) {
            $gate = $this->checkObjectItems($items, (int) $request->employee_id);
            if (!$gate['allowed']) {
                return $gate;
            }

            // Penyetuju dan dana dibekukan saat pengajuan menurut Object-nya. Mengganti Object lewat edit akan
            // memakai dana project / tiket / cabang yang penyetujunya tidak pernah diminta (sama dengan Cash Advance).
            if ($this->objectKeys($items) !== $this->objectKeys($request->items()->get()->toArray())) {
                return [
                    'allowed' => false,
                    'reason'  => 'The Object (office, project or ticket) cannot be changed after submission, because its approvers and fund '
                               . 'were set when it was submitted. Reject or delete this document and submit a new one.',
                ];
            }

            // IO dibekukan saat pengajuan: perubahan IO di Settings tidak menulis ulang dokumen lama.
            $frozenIo = $request->items()->get()->keyBy(fn ($item) => $this->objectKeys([$item->toArray()])[0]);
            $items    = array_map(function (array $item) use ($frozenIo) {
                $previous = $frozenIo->get($this->objectKeys([$item])[0]);

                return $previous ? array_merge($item, ['io_number' => $previous->io_number]) : $item;
            }, $items);
        }

        $evaluated = $this->totals->evaluate($items, $this->rulesFrom($settings, $payload, $currency));

        if ($objectDoc) {
            $obj = $this->totals->chargedToObjects($items);
            $evaluated['charged_branch_id'] = $obj['branch_id'];
            $evaluated['charged_to_label']  = $obj['label'];
        }
        $previousTotal = (float) $request->total_amount;

        DB::transaction(function () use ($request, $payload, $items, $evaluated, $previousTotal, $actorId) {
            $flags = $evaluated['flags'];

            // Flag netral yang tidak lahir dari item dipertahankan: ia mencatat
            // fakta historis, bukan keadaan isi dokumen saat ini.
            foreach ([
                ReimbursementRequest::FLAG_CREATED_ON_BEHALF,
                ReimbursementRequest::FLAG_SELF_APPROVED,
                ReimbursementRequest::FLAG_LOCKED_PERIOD,
                ReimbursementRequest::FLAG_OBJECT_FLOW,
            ] as $sticky) {
                if ($request->hasFlag($sticky)) {
                    $flags[] = $sticky;
                }
            }

            if (abs($evaluated['total'] - $previousTotal) > 0.001) {
                $flags[] = ReimbursementRequest::FLAG_AMOUNT_ADJUSTED;
            }

            $request->update([
                'title'             => $payload['title'] ?? $request->title,
                'supporting_url'    => $payload['supporting_url'] ?? null,
                'charged_branch_id' => $evaluated['charged_branch_id'],
                'charged_to_label'  => $evaluated['charged_to_label'],
                'total_amount'      => $evaluated['total'],
                'item_count'        => $evaluated['item_count'],
                'flags'             => array_values(array_unique($flags)),
            ]);

            $request->items()->delete();
            $this->writeItems($request, $items);
        });

        // Perubahan nominal pada dokumen yang berujung ke pembayaran harus dapat
        // ditelusuri di luar tabelnya sendiri (pola Keputusan D53).
        if (abs($evaluated['total'] - $previousTotal) > 0.001) {
            Log::info('Reimbursement amount changed by an administrator.', [
                'request_no' => $request->request_no,
                'actor_id'   => $actorId,
                'before'     => $previousTotal,
                'after'      => $evaluated['total'],
            ]);
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Hapus dokumen - SOFT DELETE beserta alasannya (Keputusan D109).
     *
     * Aplikasi acuan menghapusnya permanen; itu sengaja tidak diikuti. Dokumen
     * yang berujung ke pembayaran tidak boleh lenyap tanpa jejak: bila barisnya
     * hilang, tidak ada yang dapat menjawab dokumen mana yang hilang, siapa yang
     * menghapusnya, dan atas dasar apa.
     *
     * @return array{allowed: bool, reason: string}
     */
    public function softDelete(ReimbursementRequest $request, int $actorId, string $reason): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return [
                'allowed' => false,
                'reason'  => 'Please state why this document is being deleted.',
            ];
        }

        $wasApproved = $request->status === ReimbursementRequest::STATUS_APPROVED;

        DB::transaction(function () use ($request, $actorId, $reason) {
            $request->update([
                'deleted_by'    => $actorId,
                'delete_reason' => $reason,
            ]);

            // Dokumen yang dihapus tidak boleh menahan dana: entri dananya dikembalikan.
            if ($request->hasFlag(ReimbursementRequest::FLAG_OBJECT_FLOW)) {
                $this->funds()->release($request, $actorId, 'Document deleted: ' . $reason);
            }

            $request->delete();
        });

        // Menghapus dokumen yang SUDAH disetujui berarti menghapus dasar
        // pembayaran. Tetap diizinkan - HR yang bertanggung jawab - tetapi
        // dicatat menonjol supaya pertanyaan auditor selalu ada jawabannya.
        if ($wasApproved) {
            Log::warning('An APPROVED reimbursement document was deleted.', [
                'request_no' => $request->request_no,
                'employee_id' => $request->employee_id,
                'amount'     => (float) $request->total_amount,
                'actor_id'   => $actorId,
                'reason'     => $reason,
            ]);
        } else {
            Log::info('Reimbursement document deleted.', [
                'request_no' => $request->request_no,
                'status'     => $request->status,
                'actor_id'   => $actorId,
                'reason'     => $reason,
            ]);
        }

        return ['allowed' => true, 'reason' => ''];
    }

    // =======================================================================
    // PERSETUJUAN
    // =======================================================================

    /**
     * Bolehkah orang ini bertindak pada dokumen ini sekarang?
     *
     * Memeriksa EMPAT hal terpisah dengan pesan galat yang berbeda-beda, supaya
     * penyetuju tahu apa yang salah alih-alih menerima satu penolakan buram.
     *
     * @return array{allowed: bool, reason: string, approval: ?ReimbursementRequestApproval}
     */
    public function canAct(ReimbursementRequest $request, int $actorId, bool $canManage = false): array
    {
        if (!$request->isOpen()) {
            return [
                'allowed'  => false,
                'reason'   => 'This document is already ' . $request->status . '.',
                'approval' => null,
            ];
        }

        $approval = $request->currentApproval();

        if (!$approval || !$approval->isWaiting()) {
            return [
                'allowed'  => false,
                'reason'   => 'There is no approval step waiting on this document.',
                'approval' => null,
            ];
        }

        $settings = ReimbursementSetting::current();

        if ($this->periodLocked($request->request_date)) {
            $policy = $settings->locked_period_policy;

            if ($policy === ReimbursementSetting::LOCK_BLOCK_ALL) {
                return [
                    'allowed'  => false,
                    'reason'   => 'The reporting period for this document is locked, and the current policy blocks everyone.',
                    'approval' => null,
                ];
            }

            if ($policy === ReimbursementSetting::LOCK_BLOCK_EMPLOYEE && !$canManage) {
                return [
                    'allowed'  => false,
                    'reason'   => 'The reporting period for this document is locked. Only holders of the manage permission can act on it.',
                    'approval' => null,
                ];
            }
        }

        if (!$approval->allows($actorId, $this->roleIdsOf($actorId))) {
            return [
                'allowed'  => false,
                'reason'   => 'This document is waiting for ' . $approval->step_name . ', which you are not an approver for.',
                'approval' => null,
            ];
        }

        // Langkah dari Object (admin, PM, ticket lead, penanggung jawab Office) tidak pernah boleh disetujui pemohon
        // sendiri, termasuk bila ia pemegang role pengganti, apa pun pengaturan self-approval.
        if ($actorId === (int) $request->employee_id && $approval->origin === ReimbursementRequestApproval::ORIGIN_OBJECT) {
            return [
                'allowed'  => false,
                'reason'   => 'You cannot approve your own expense on an Object step. Another holder of this role must act.',
                'approval' => null,
            ];
        }

        if ($actorId === (int) $request->employee_id && !$settings->allow_self_approval) {
            return [
                'allowed'  => false,
                'reason'   => 'You cannot approve your own reimbursement. Self-approval is disabled in Reimbursement Settings.',
                'approval' => null,
            ];
        }

        return ['allowed' => true, 'reason' => '', 'approval' => $approval];
    }

    /**
     * Setujui langkah yang sedang menunggu.
     *
     * @return array{allowed: bool, reason: string, completed: bool}
     */
    /**
     * Record that Finance paid an APPROVED reimbursement: when, and the transfer reference. Only an approved, not-yet-paid, not-deleted
     * document can be paid (so the amount that was approved is the amount that is paid, and nothing is paid twice). The requester is told.
     *
     * @param  array{paid_on?: ?string, reference?: ?string, note?: ?string}  $payload
     * @return array{allowed: bool, reason: string}
     */
    public function markPaid(ReimbursementRequest $request, int $actorId, array $payload = []): array
    {
        if ($request->trashed()) {
            return ['allowed' => false, 'reason' => 'This document has been deleted.'];
        }
        if ($request->isVoided()) {
            return ['allowed' => false, 'reason' => 'This reimbursement was voided on ' . $request->voided_at->format('d M Y') . ' and cannot be paid.'];
        }
        if ($request->status !== ReimbursementRequest::STATUS_APPROVED) {
            return ['allowed' => false, 'reason' => 'Only an approved reimbursement can be paid.'];
        }
        if ($request->paid_at !== null) {
            return ['allowed' => false, 'reason' => 'This reimbursement was already paid on ' . $request->paid_at->format('d M Y') . '.'];
        }

        $paidOn = !empty($payload['paid_on']) ? Carbon::parse($payload['paid_on'])->startOfDay() : now();
        if ($paidOn->isFuture()) {
            return ['allowed' => false, 'reason' => 'The payment date cannot be in the future.'];
        }

        $request->forceFill([
            'paid_at' => $paidOn, 'paid_by' => $actorId,
            'payment_reference' => $this->clip($payload['reference'] ?? null, 100), 'payment_note' => $this->clip($payload['note'] ?? null, 255),
        ])->save();
        // Paid by Finance directly: the transfer steps nobody ticked are no longer waiting for anyone.
        $this->setTransferSteps($request, [ReimbursementRequestApproval::STATUS_WAITING], ['status' => ReimbursementRequestApproval::STATUS_SKIPPED]);
        $this->notify($request, 'paid');

        return ['allowed' => true, 'reason' => ''];
    }

    /** Undo a payment recorded by mistake. The reason is required and is kept in the payment note; the requester is told. */
    public function reversePayment(ReimbursementRequest $request, int $actorId, string $reason): array
    {
        if (!$request->isPaid() || $request->trashed()) {
            return ['allowed' => false, 'reason' => 'There is no payment to reverse on this document.'];
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            return ['allowed' => false, 'reason' => 'Say why the payment is reversed (at least 5 characters).'];
        }

        $was = $request->paid_at->format('d M Y') . ($request->payment_reference ? ' (' . $request->payment_reference . ')' : '');
        $request->forceFill([
            'paid_at' => null, 'paid_by' => null, 'payment_reference' => null,
            'payment_note' => $this->clip('Reversed by employee #' . $actorId . ' on ' . now()->format('d M Y') . ': ' . $reason . ' - was paid ' . $was, 255),
        ])->save();
        // The money did not go out after all, so the transfer has to be confirmed again.
        $this->setTransferSteps($request, [ReimbursementRequestApproval::STATUS_APPROVED, ReimbursementRequestApproval::STATUS_SKIPPED], [
            'status' => ReimbursementRequestApproval::STATUS_WAITING, 'acted_by' => null, 'acted_at' => null, 'notes' => null,
        ]);
        $this->notify($request, 'payment_reversed');

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Batalkan (void) dokumen yang sudah disetujui. Hanya Finance (izin bayar).
     *
     * Dana dikembalikan ke kantong dan pembatalan dicatat dengan alasan, pelaku,
     * dan waktu. Dokumen yang sudah dibayar harus dibatalkan pembayarannya lebih
     * dulu supaya catatan uang keluar tidak tertinggal.
     *
     * @return array{allowed: bool, reason: string}
     */
    public function voidApproved(ReimbursementRequest $request, int $actorId, string $reason): array
    {
        if ($request->trashed()) {
            return ['allowed' => false, 'reason' => 'This document has been deleted.'];
        }
        if ($request->isVoided()) {
            return ['allowed' => false, 'reason' => 'This reimbursement was already voided on ' . $request->voided_at->format('d M Y') . '.'];
        }
        if ($request->status !== ReimbursementRequest::STATUS_APPROVED) {
            return ['allowed' => false, 'reason' => 'Only an approved reimbursement can be voided. Use Reject for a document that is still in review.'];
        }
        if ($request->isPaid()) {
            return ['allowed' => false, 'reason' => 'This reimbursement has been paid. Reverse the payment first, then void it.'];
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            return ['allowed' => false, 'reason' => 'Say why the document is voided (at least 10 characters).'];
        }

        DB::transaction(function () use ($request, $actorId, $reason) {
            $request->forceFill([
                'voided_at'   => now(),
                'voided_by'   => $actorId,
                'void_reason' => $this->clip($reason, 255),
            ])->save();

            $this->funds()->release($request, $actorId, $reason);
            $this->setTransferSteps($request, [ReimbursementRequestApproval::STATUS_WAITING], ['status' => ReimbursementRequestApproval::STATUS_SKIPPED]);
        });

        Log::info('Reimbursement voided.', [
            'request_no' => $request->request_no,
            'actor_id'   => $actorId,
            'reason'     => $reason,
        ]);

        $this->notify($request, 'voided', $reason);

        return ['allowed' => true, 'reason' => ''];
    }

    /** @param array<int, string> $from */
    private function setTransferSteps(ReimbursementRequest $request, array $from, array $values): void
    {
        foreach ($request->approvals()->whereIn('status', $from)->get() as $step) {
            if ($step->isTransfer()) {
                $step->update($values);
            }
        }
        $request->unsetRelation('approvals');
    }

    /**
     * Tandai "transfer selesai" pada langkah Mark transfer done yang sedang menunggu (Accounting, Cashier).
     * Langkah-langkah itu berurutan; yang terakhir menjadikan dokumen Paid dan pemohon diberi tahu.
     *
     * @return array{allowed: bool, reason: string, paid: bool}
     */
    public function markTransferDone(ReimbursementRequest $request, int $actorId, ?string $notes = null): array
    {
        $refuse = fn (string $reason) => ['allowed' => false, 'reason' => $reason, 'paid' => false];

        if ($actorId === (int) $request->employee_id) {
            return $refuse('You cannot confirm the transfer of your own reimbursement.');
        }

        $result = DB::transaction(function () use ($request, $actorId, $notes, $refuse) {
            $locked = ReimbursementRequest::whereKey($request->id)->lockForUpdate()->first();
            $step   = $locked?->load('approvals')->currentTransferStep();

            if (!$step) {
                return $refuse('There is no transfer waiting to be confirmed on this document. It may already be paid, voided or not yet approved.');
            }

            if (!$step->allows($actorId, $this->roleIdsOf($actorId))) {
                return $refuse('This transfer is waiting for ' . $step->displayName() . ', which you are not assigned to.');
            }

            $step->update([
                'status'   => ReimbursementRequestApproval::STATUS_APPROVED,
                'acted_by' => $actorId,
                'acted_at' => now(),
                'notes'    => $this->clip($notes, 255),
            ]);

            $next = $locked->load('approvals')->currentTransferStep();

            if (!$next) {
                $locked->forceFill(['paid_at' => now(), 'paid_by' => $actorId])->save();
            }

            return ['allowed' => true, 'reason' => '', 'paid' => $next === null];
        });

        if ($result['allowed']) {
            $fresh = $request->fresh('approvals');

            if ($result['paid']) {
                $this->notify($fresh, 'paid');
            } elseif ($next = $fresh->currentTransferStep()) {
                $this->notifyApprovers($fresh, $next, false);
            }
        }

        return $result;
    }

    private function clip(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    public function approve(ReimbursementRequest $request, int $actorId, array $payload = [], bool $canManage = false): array
    {
        $gate = $this->canAct($request, $actorId, $canManage);

        if (!$gate['allowed']) {
            return ['allowed' => false, 'reason' => $gate['reason'], 'completed' => false];
        }

        /** @var ReimbursementRequestApproval $approval */
        $approval = $gate['approval'];

        $isObjectFlow = $request->hasFlag(ReimbursementRequest::FLAG_OBJECT_FLOW);
        $isLastStep   = !$this->nextDecidingStep($request, $approval);

        // Menyetujui = menandatangani: tanda tangan aktor dari master data
        // disalin ke langkah ini. Tanpa tanda tangan, tindakannya ditolak -
        // dokumen yang dicetak tidak boleh memuat persetujuan tanpa tanda tangan.
        // "Review only" dan "Approve, not printed" tidak menandatangani, jadi tidak memerlukan tanda tangan.
        $signs     = $approval->actionValue() === ReimbursementApprovalStep::ACTION_SIGN;
        $signature = $signs ? $this->copySignature($actorId, 'reimbursement-signatures/' . $request->id) : null;

        if ($signature === null && $signs) {
            return [
                'allowed'   => false,
                'reason'    => 'Your signature is not in the employee master data yet, so this document cannot be signed. '
                             . 'Ask HR to upload it in your employee profile.',
                'completed' => false,
            ];
        }

        try {
        $completed = DB::transaction(function () use ($request, $approval, $actorId, $payload, $signature, $isObjectFlow, $isLastStep) {
            // Dua orang yang menekan Approve bersamaan: yang kedua melihat langkah sudah berubah dan ditolak.
            $locked  = ReimbursementRequest::whereKey($request->id)->lockForUpdate()->first();
            $current = $locked ? $locked->approvals()->whereKey($approval->id)->lockForUpdate()->first() : null;

            if (!$locked || !$locked->isOpen() || !$current || !$current->isWaiting()) {
                throw new \DomainException('This document was just updated by someone else. Reload the page to see its current state.');
            }

            // Pemeriksaan ulang sisa dana tepat sebelum persetujuan terakhir, di dalam transaksi dan setelah kantong
            // dana dikunci: dokumen lain bisa saja sudah menyetujui dan memakai sisa yang sama (keputusan D4).
            if ($isObjectFlow && $isLastStep) {
                $locked->load('items');
                $message = $this->funds()->recheckForApproval($locked, ObjectFlowSetting::current());

                if ($message !== null) {
                    throw new \DomainException($message);
                }
            }

            if ($actorId === (int) $request->employee_id) {
                $this->addFlag($request, ReimbursementRequest::FLAG_SELF_APPROVED);
            }

            if ($this->periodLocked($request->request_date)) {
                $this->addFlag($request, ReimbursementRequest::FLAG_LOCKED_PERIOD);
            }

            $approval->update([
                'status'   => ReimbursementRequestApproval::STATUS_APPROVED,
                'acted_by' => $actorId,
                'acted_at' => now(),
                'notes'    => $payload['notes'] ?? null,
                'signature_path' => $signature,
                'signed_at'      => $signature !== null ? now() : null,
            ]);

            $next = $this->nextDecidingStep($request, $approval);

            if ($next) {
                $request->update([
                    'status'             => ReimbursementRequest::STATUS_IN_REVIEW,
                    'current_step_order' => $next->order_seq,
                ]);

                return false;
            }

            $request->update([
                'status'             => ReimbursementRequest::STATUS_APPROVED,
                'current_step_order' => null,
                'completed_at'       => now(),
            ]);

            // Dana berkurang saat disetujui sepenuhnya (keputusan D4).
            if ($isObjectFlow) {
                $request->loadMissing('items');
                $this->funds()->commit($request, $actorId);

                $over = FundEntry::where('document_type', 'reimbursement')
                    ->where('document_id', $request->id)
                    ->where('over_allocation', true)
                    ->exists();

                if ($over) {
                    $this->addFlag($request, ReimbursementRequest::FLAG_OVER_ALLOCATION);
                }
            }

            return true;
        });
        } catch (\DomainException $e) {
            return ['allowed' => false, 'reason' => $e->getMessage(), 'completed' => false];
        }

        if ($completed === null) {
            return ['allowed' => false, 'reason' => 'This step has already been decided. Reload the page to see the latest status.', 'completed' => false];
        }

        $this->notify($request, $completed ? 'approved' : 'progressed', $payload['notes'] ?? null);

        $fresh = $request->fresh('approvals');
        $next  = $completed ? $fresh->currentTransferStep() : $fresh->currentApproval();
        if ($next) {
            $this->notifyApprovers($request, $next, false);
        }

        return ['allowed' => true, 'reason' => '', 'completed' => $completed];
    }

    /** Langkah berikutnya yang ikut memutuskan dokumen; langkah Mark transfer done tidak termasuk. */
    private function nextDecidingStep(ReimbursementRequest $request, ReimbursementRequestApproval $after): ?ReimbursementRequestApproval
    {
        return $request->approvals()
            ->where('order_seq', '>', $after->order_seq)
            ->where('status', ReimbursementRequestApproval::STATUS_WAITING)
            ->orderBy('order_seq')
            ->get()
            ->first(fn (ReimbursementRequestApproval $step) => !$step->isTransfer());
    }

    /**
     * Tolak dokumen. Menolak satu langkah menutup seluruh dokumen.
     *
     * @return array{allowed: bool, reason: string}
     */
    public function reject(ReimbursementRequest $request, int $actorId, string $notes, bool $canManage = false): array
    {
        $gate = $this->canAct($request, $actorId, $canManage);

        if (!$gate['allowed']) {
            return ['allowed' => false, 'reason' => $gate['reason']];
        }

        /** @var ReimbursementRequestApproval $approval */
        $approval = $gate['approval'];

        $decided = DB::transaction(function () use ($request, $approval, $actorId, $notes) {
            if (!$this->lockStepStillWaiting($request, $approval)) {
                return false;
            }

            $approval->update([
                'status'   => ReimbursementRequestApproval::STATUS_REJECTED,
                'acted_by' => $actorId,
                'acted_at' => now(),
                'notes'    => $notes,
            ]);

            // Langkah yang belum dijalani ditandai `skipped`, bukan dibiarkan
            // `waiting`: dibiarkan menunggu, ia akan tampak seolah masih ada yang
            // harus bertindak pada dokumen yang sudah tertutup.
            $request->approvals()
                ->where('order_seq', '>', $approval->order_seq)
                ->where('status', ReimbursementRequestApproval::STATUS_WAITING)
                ->update(['status' => ReimbursementRequestApproval::STATUS_SKIPPED]);

            $request->update([
                'status'             => ReimbursementRequest::STATUS_REJECTED,
                'current_step_order' => null,
                'completed_at'       => now(),
            ]);

            return true;
        });

        if (!$decided) {
            return ['allowed' => false, 'reason' => 'This step has already been decided. Reload the page to see the latest status.'];
        }

        $this->notify($request, 'rejected', $notes);

        return ['allowed' => true, 'reason' => ''];
    }

    // =======================================================================
    // PEMBACAAN
    // =======================================================================

    /** Riwayat dokumen milik seorang karyawan. */
    public function history(int $employeeId, int $limit = 50): Collection
    {
        return ReimbursementRequest::forEmployee($employeeId)
            ->with(['items', 'approvals.actor.basicData', 'approvals.role'])
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Ringkasan bulan berjalan untuk kartu di halaman karyawan.
     *
     * Hanya JUMLAH DOKUMEN, tanpa total nominal. Kartu "Approved Amount"
     * dihapus dari kedua sisi mengikuti aplikasi acuan - dan angka yang tidak
     * ditampilkan tidak perlu dihitung di setiap pembukaan halaman. Nominal per
     * dokumen tetap terbaca di kolom Amount pada tabelnya.
     *
     * @return array{submitted: int, approved: int, pending: int}
     */
    public function monthlySummary(int $employeeId, int $year, int $month): array
    {
        $rows = ReimbursementRequest::forEmployee($employeeId)
            ->forPeriod($year, $month)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $count = fn (string $status) => (int) ($rows[$status]->total ?? 0);

        return [
            'submitted' => $rows->sum('total'),
            'approved'  => $count(ReimbursementRequest::STATUS_APPROVED),
            'pending'   => collect(ReimbursementRequest::OPEN_STATUSES)->sum($count),
        ];
    }

    /**
     * Id dokumen yang menjadi giliran orang ini.
     *
     * Dihitung sekali lalu dipakai untuk MENANDAI baris dan untuk MENYARING -
     * supaya penyetuju tidak perlu menebak mana yang menunggu dirinya.
     *
     * @return array<int>
     */
    public function pendingIdsFor(int $actorId): array
    {
        $roleIds = $this->roleIdsOf($actorId);

        return ReimbursementRequest::open()
            ->with('approvals')
            ->get()
            ->filter(function (ReimbursementRequest $request) use ($actorId, $roleIds) {
                $approval = $request->currentApproval();

                return $approval && $approval->isWaiting() && $approval->allows($actorId, $roleIds);
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** Langkah persetujuan yang berlaku untuk dokumen baru. */
    public function activeSteps(): Collection
    {
        return ReimbursementApprovalStep::forReimbursement()
            ->active()
            ->orderBy('order_seq')
            ->get();
    }

    /** Apakah periode pelaporan untuk tanggal ini sudah ditutup? */
    public function periodLocked($date): bool
    {
        $date   = $date instanceof Carbon ? $date : Carbon::parse($date);
        $coords = ReportingPeriod::periodFor($date);

        return ReportingPeriod::isClosed($coords['year'], $coords['month']);
    }

    /**
     * Aturan validasi untuk baris item.
     *
     * Diletakkan di service, bukan disalin ke tiap controller, karena baris item
     * divalidasi di TIGA tempat: pengajuan mandiri, form "New RB" milik admin,
     * dan Edit milik HR. Aturan yang disalin akan menyimpang cepat atau lambat,
     * dan yang menyimpang di sini berarti dokumen keuangan lolos dengan isi yang
     * tidak sah lewat salah satu pintu.
     *
     * 🔴 Urutan tanggal nota TIDAK dapat diperiksa dengan
     * `after_or_equal:items.*.receipt_date_from` - Laravel tidak menyelesaikan
     * jalur berwildcard untuk aturan pembanding field, dan mencoba mengurai
     * teks "items.*.receipt_date_from" itu sendiri sebagai tanggal. Karena itu
     * dipakai closure yang mencari field sebelahnya lewat jalur atributnya.
     *
     * @param  array  $input  Seluruh masukan, dipakai closure mencari field sebelah.
     * @return array<string, array>
     */
    public function itemRules(ReimbursementSetting $settings, array $input, ?bool $objectMode = null): array
    {
        // Konsep Object: tiap baris memilih Office / Project / Support. Hanya
        // target sesuai jenisnya yang wajib; yang lain tidak dikirim.
        // Dokumen lama (tanpa flag object_flow) tetap diedit dengan aturan lama.
        $objectMode ??= (bool) ObjectFlowSetting::current()->enabled;
        $target = $objectMode
            ? [
                'items.*.cost_center_type'    => ['required', 'string', \Illuminate\Validation\Rule::in(ReimbursementItem::COST_CENTER_TYPES)],
                'items.*.branch_id'           => ['required_if:items.*.cost_center_type,branch', 'nullable', 'integer', 'exists:branches,id'],
                'items.*.delivery_project_id' => ['required_if:items.*.cost_center_type,project', 'nullable', 'integer', 'exists:delivery_projects,id'],
                'items.*.ticket_id'           => ['required_if:items.*.cost_center_type,support', 'nullable', 'integer', 'exists:ticket,ticket_id'],
                'items.*.fund_category'       => ['nullable', 'string', 'max:60'],
                'over_allocation_reason'      => ['nullable', 'string', 'max:500'],
            ]
            : [
                'items.*.branch_id'           => ['required', 'integer', 'exists:branches,id'],
            ];

        return $target + [
            'items'                     => ['required', 'array', 'min:1'],
            'items.*.description'       => ['required', 'string', 'max:200'],
            'items.*.receipt_no'        => $settings->require_receipt_no
                                            ? ['required', 'string', 'max:50']
                                            : ['nullable', 'string', 'max:50'],
            'items.*.receipt_date_from' => ['required', 'date', $this->receiptDateRule($settings, $input)],
            'items.*.receipt_date_to'   => ['nullable', 'date', $this->dateOrderRule($input)],
            // max: the column is decimal(20,2) - an amount typed as 5e170 is still "numeric" and would crash the insert.
            'items.*.amount'            => ['required', 'numeric', 'min:0.01', 'max:' . self::MAX_ITEM_AMOUNT],
        ];
    }

    /**
     * Tanggal nota terhadap tanggal pengajuan: tidak boleh SETELAH tanggal
     * pengajuan (biaya yang belum terjadi tidak punya nota), dan - bila
     * pengaturannya `block` - tidak boleh lebih tua dari batas hari.
     * Bila pengaturannya `flag`, nota tua tetap diterima dan hanya ditandai
     * (lihat ReimbursementTotalService).
     */
    private function receiptDateRule(ReimbursementSetting $settings, array $input): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($settings, $input) {
            $requestDate = $input['request_date'] ?? null;

            if (!$value || !strtotime((string) $value)) {
                return;
            }

            $receipt = Carbon::parse($value)->startOfDay();

            // Terlepas dari tanggal pengajuan: "New RB" boleh bertanggal maju, notanya tidak.
            if ($receipt->greaterThan(Carbon::today())) {
                $fail('The receipt date cannot be later than today.');
                return;
            }

            if (!$requestDate || !strtotime((string) $requestDate)) {
                return;
            }

            $request = Carbon::parse($requestDate)->startOfDay();

            if ($receipt->greaterThan($request)) {
                $fail('The receipt date cannot be later than the request date.');
                return;
            }

            if ($settings->blocksOldReceipt()
                && $receipt->lessThan($request->copy()->subDays($settings->receipt_max_age_days))) {

                $fail('The receipt is older than ' . $settings->receipt_max_age_days
                    . ' days before the request date, which is not accepted.');
            }
        };
    }

    /** Tanggal akhir nota tidak boleh mendahului tanggal awalnya. */
    private function dateOrderRule(array $input): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($input) {
            if (!$value) {
                return;
            }

            $from = data_get($input, str_replace('receipt_date_to', 'receipt_date_from', $attribute));

            if ($from && strtotime((string) $value) < strtotime((string) $from)) {
                $fail('The second receipt date cannot be earlier than the first one.');
            }
        };
    }

    /**
     * Kotak tanda tangan dokumen: pemohon, lalu setiap langkah yang menandatangani, sesuai alur dokumen itu.
     * Langkah "Review only" dan "Mark transfer done" tidak ikut. Dipakai halaman detail, cetakan, dan Excel,
     * supaya ketiganya tidak pernah menampilkan nama yang berbeda untuk dokumen yang sama.
     *
     * @return array<int, array{label: string, name: string, image: ?string}>
     */
    public function signatureBoxes(ReimbursementRequest $request, bool $withImages = false): array
    {
        // Pemohon yang belum punya tanda tangan saat mengajukan: ambil begitu sudah diunggah di master data.
        if ($withImages && !$request->requester_signature_path) {
            $late = $this->copySignature((int) $request->employee_id, 'reimbursement-signatures/' . $request->id);
            if ($late !== null) {
                $request->update(['requester_signature_path' => $late]);
            }
        }

        $boxes = [[
            'label' => 'Requester',
            'name'  => $request->employee?->fullNameLabel() ?? '-',
            'image' => $withImages && $request->requester_signature_path ? $this->dataUri($request->requester_signature_path) : null,
        ]];

        $seen = [];

        foreach ($request->approvals->sortBy('order_seq') as $approval) {
            if ($approval->actionValue() !== ReimbursementApprovalStep::ACTION_SIGN) {
                continue;
            }

            if ($approval->actor) {
                $name = $approval->actor->fullNameLabel();
            } else {
                // Belum bertindak: bila langkahnya menyebut SATU orang, tampilkan dia.
                $ids  = array_map('intval', $approval->approver_employee_ids ?? []);
                $name = count($ids) === 1
                    ? (Employee::with('basicData')->where('employee_id', $ids[0])->first()?->fullNameLabel() ?? '-')
                    : '-';
            }

            $label = ReimbursementApprovalStep::signLabel($approval->signs_as, $approval->step_name);
            $image = $withImages && $approval->signature_path ? $this->dataUri($approval->signature_path) : null;
            $key   = $label . '|' . $name;

            // Peran dan orang yang sama (misalnya dari dua Object) cukup satu kotak.
            if ($name !== '-' && isset($seen[$key])) {
                $boxes[$seen[$key]]['image'] ??= $image;
                continue;
            }

            $seen[$key] = count($boxes);
            $boxes[]    = ['label' => $label, 'name' => $name, 'image' => $image];
        }

        return $boxes;
    }

    /** Waktu persetujuan terakhir (tanda tangan atau review); konfirmasi transfer bukan persetujuan. */
    public function lastApprovalAt(ReimbursementRequest $request): ?Carbon
    {
        return $request->approvals
            ->filter(fn ($a) => $a->status === ReimbursementRequestApproval::STATUS_APPROVED && !$a->isTransfer() && $a->acted_at)
            ->max('acted_at');
    }

    /**
     * Alur yang akan dipakai dokumen baru, untuk ditampilkan di form sebelum dikirim.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $objectSteps  hasil ObjectApproverResolver
     * @return array<int, array<string, mixed>>
     */
    public function flowPreview(array $items, array $objectSteps, int $requesterId): array
    {
        $settings = ReimbursementSetting::current();
        $labels   = ReimbursementApprovalStep::ACTION_LABELS;
        $flow     = [];

        foreach ($objectSteps as $step) {
            $action = $step['action'] ?? ReimbursementApprovalStep::ACTION_SIGN;
            $ids    = array_map('intval', $step['approver_employee_ids'] ?? []);
            $flow[] = [
                'label'        => ReimbursementApprovalStep::signLabel(null, $step['name']),
                'action'       => $action,
                'action_label' => $labels[$action],
                'step_id'      => null,
                'names'        => $ids !== [] ? $this->employeeOptions($ids)->pluck('label')->all() : [],
                'choices'      => [],
            ];
        }

        $types = $this->objectTypesOf($items);
        $steps = $this->activeSteps()->filter(fn (ReimbursementApprovalStep $st) => $st->appliesToTypes($types));
        [$transfer, $deciding] = $steps->partition(fn ($st) => $st->actionValue() === ReimbursementApprovalStep::ACTION_DONE);

        foreach ($deciding->concat($transfer) as $step) {
            $action  = $step->actionValue();
            $signers = $this->signerCandidates($step, $requesterId, $settings);
            $ids     = $signers !== [] ? $signers : $step->candidateEmployeeIds();
            $people  = $ids !== [] ? $this->employeeOptions($ids) : collect();

            $flow[] = [
                'label'        => ReimbursementApprovalStep::signLabel($step->signs_as, $step->name),
                'action'       => $action,
                'action_label' => $labels[$action],
                'step_id'      => (int) $step->id,
                'names'        => $people->pluck('label')->all(),
                'choices'      => count($signers) > 1 ? $people->values()->all() : [],
            ];
        }

        return $flow;
    }

    /**
     * Orang yang dapat menandatangani langkah ini untuk pemohon tertentu. Kosong = langkahnya tidak
     * menandatangani atau tidak menyebut nama; satu = otomatis dia; lebih = pemohon memilih.
     *
     * @return array<int>
     */
    private function signerCandidates(ReimbursementApprovalStep $step, int $requesterId, ReimbursementSetting $settings): array
    {
        if ($step->actionValue() !== ReimbursementApprovalStep::ACTION_SIGN || $step->approver_type !== ReimbursementApprovalStep::TYPE_EMPLOYEE) {
            return [];
        }

        $ids = $step->candidateEmployeeIds();
        if ($ids === []) {
            return [];
        }

        $active = Employee::whereIn('employee_id', $ids)->where('is_active', 1)->pluck('employee_id')->map(fn ($id) => (int) $id)->all();
        $ids    = array_values(array_intersect($ids, $active));

        if (!$settings->allow_self_approval) {
            $ids = array_values(array_diff($ids, [$requesterId]));
        }

        return $ids;
    }

    /**
     * Pilihan orang yang harus diisi sebelum dokumen diajukan untuk para pemohon ini (dipakai Create RB dari timesheet).
     *
     * @param  array<int>  $requesterIds
     * @param  array<int, string>  $types  jenis pembebanan yang ada (project / branch)
     * @return array<int, array{field: string, step_id: int, label: string, people: array}>
     */
    public function choosers(array $requesterIds, array $types): array
    {
        if (!$this->objectMode()) {
            return $this->activeSteps()->where('requester_selectable', true)->map(fn (ReimbursementApprovalStep $st) => [
                'field'   => 'step_approver',
                'step_id' => (int) $st->id,
                'label'   => ReimbursementApprovalStep::signLabel($st->signs_as, $st->name),
                'people'  => $this->employeeOptions($st->candidateEmployeeIds())->values()->all(),
            ])->values()->all();
        }

        $settings = ReimbursementSetting::current();
        $choosers = [];

        foreach ($this->activeSteps()->filter(fn (ReimbursementApprovalStep $st) => $st->appliesToTypes($types)) as $step) {
            $sets = array_map(fn ($id) => $this->signerCandidates($step, (int) $id, $settings), $requesterIds);
            if (!array_filter($sets, fn (array $set) => count($set) > 1)) {
                continue;
            }

            $choosers[] = [
                'field'   => 'step_signer',
                'step_id' => (int) $step->id,
                'label'   => ReimbursementApprovalStep::signLabel($step->signs_as, $step->name),
                'people'  => $this->employeeOptions(array_values(array_unique(array_merge(...$sets))))->values()->all(),
            ];
        }

        return $choosers;
    }

    /** @return array<int, string> jenis Object yang ada pada baris item */
    private function objectTypesOf(array $items): array
    {
        return collect($items)->pluck('cost_center_type')->filter()->unique()->values()->all();
    }

    /** Salin tanda tangan master data karyawan ke folder dokumen; null bila belum ada. */
    private function copySignature(int $employeeId, string $folder): ?string
    {
        $source = \App\Models\EmployeeHrProfile::signaturePathOf($employeeId);

        if (!$source) {
            return null;
        }

        $extension = pathinfo($source, PATHINFO_EXTENSION) ?: 'png';
        $target    = $folder . '/signature-' . $employeeId . '-' . now()->format('YmdHisv') . '.' . $extension;

        $content = \Illuminate\Support\Facades\Storage::disk(\App\Models\EmployeeHrProfile::FILE_DISK)->get($source);
        \Illuminate\Support\Facades\Storage::disk('local')->put($target, $content);

        return $target;
    }

    private function dataUri(string $path): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');

        return $disk->exists($path)
            ? 'data:' . $disk->mimeType($path) . ';base64,' . base64_encode($disk->get($path))
            : null;
    }

    /**
     * Baris identitas perusahaan di kepala cetakan dan Excel (Keputusan D113).
     *
     * Memakai nama cabang bila pengaturannya menghendaki DAN seluruh item berada
     * di satu cabang. Dokumen lintas cabang selalu jatuh ke nama perusahaan,
     * karena tidak ada satu cabang pun yang mewakilinya.
     */
    public function documentHeading(ReimbursementRequest $request): string
    {
        $settings = ReimbursementSetting::current();

        if ($settings->use_branch_name_in_header
            && $request->charged_branch_id
            && $request->chargedBranch) {

            return $request->chargedBranch->name;
        }

        return $settings->company_name;
    }

    /**
     * Langkah aktif yang orangnya dipilih pemohon, beserta kandidatnya.
     *
     * @return Collection<int, array{step: ReimbursementApprovalStep, options: Collection}>
     */
    public function choiceSteps(): Collection
    {
        return $this->activeSteps()
            ->filter(fn (ReimbursementApprovalStep $step) => $step->requester_selectable)
            ->map(fn (ReimbursementApprovalStep $step) => [
                'step'    => $step,
                'options' => $this->employeeOptions($step->candidateEmployeeIds() ?: [0]),
            ])
            ->values();
    }

    /**
     * Langkah aktif yang orangnya TETAP (wajib / mandatory): pada form hanya
     * ditampilkan - tanda tangan, posisi, dan nama - tidak dapat diubah pemohon.
     *
     * @return Collection<int, array{signs_as: string, position: ?string, names: array<string>}>
     */
    public function fixedSteps(): Collection
    {
        return $this->activeSteps()
            ->reject(fn (ReimbursementApprovalStep $step) => $step->requester_selectable)
            ->map(fn (ReimbursementApprovalStep $step) => [
                'signs_as' => ReimbursementApprovalStep::SIGNS_AS_LABELS[$step->signs_as] ?? $step->name,
                'position' => $step->role?->name,
                'names'    => $step->approver_type === ReimbursementApprovalStep::TYPE_EMPLOYEE
                    ? $this->employeeOptions($step->candidateEmployeeIds() ?: [0])->pluck('label')->all()
                    : [],
            ])
            ->values();
    }

    /**
     * Karyawan aktif sebagai {id, label} dengan NAMA LENGKAP, terurut.
     *
     * @param  array<int>  $ids  Kosong = semua karyawan aktif.
     * @return Collection<int, array{id: int, label: string}>
     */
    public function employeeOptions(array $ids = []): Collection
    {
        return Employee::with('basicData:basic_data_id,employee_id,nick_name,first_name,last_name')
            ->where('is_active', 1)
            ->when($ids !== [], fn ($q) => $q->whereIn('employee_id', $ids))
            ->get(['employee_id', 'eci'])
            ->map(fn (Employee $e) => [
                'id'    => (int) $e->employee_id,
                'label' => $e->fullNameLabel(),
            ])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Cabang aktif untuk dropdown item, beserta labelnya yang sudah siap dibekukan.
     *
     * @return Collection<int, array{id: int, label: string}>
     */
    /** Konsep Object aktif? Dipakai form untuk memilih tampilan. */
    public function objectMode(): bool
    {
        return (bool) ObjectFlowSetting::current()->enabled;
    }

    /** Project yang masih berjalan, untuk pilihan Object bertipe Project. */
    public function projectOptions(?int $ownerId = null): Collection
    {
        // Dengan $ownerId (form karyawan), hanya project yang boleh dibebani karyawan itu.
        $query = \App\Models\DeliveryProject::where('is_closed', 0);

        if ($ownerId !== null) {
            $policy = app(\App\Services\ObjectFund\ObjectAccessPolicy::class);
            $query  = $policy->restrict($query, 'id', $policy->scope($ownerId, 'project'));
        }

        return $query
            ->orderBy('name')
            ->get(['id', 'io_number', 'name'])
            ->map(fn ($p) => [
                'id'    => (int) $p->id,
                'label' => trim(($p->io_number ? $p->io_number . ' - ' : '') . $p->name),
                'io'    => trim((string) $p->io_number),
            ]);
    }

    public function branchOptions(): Collection
    {
        $branches = Branch::active()->orderBy('name')->get(['id', 'code', 'name']);
        $io       = app(\App\Services\ObjectFund\ObjectIoResolver::class)->forBranches($branches->pluck('id')->all());

        return $branches->map(fn (Branch $branch) => [
            'id'    => (int) $branch->id,
            'label' => $branch->code . ' - ' . $branch->name,
            'io'    => $io->get($branch->id, ''),
        ]);
    }

    // =======================================================================
    // internal
    // =======================================================================

    /** Kode mata uang yang tidak dikenal jatuh ke default, bukan disimpan apa adanya. */
    private function resolveCurrency(?string $currency): string
    {
        $currency = strtoupper(trim((string) $currency));

        return in_array($currency, ReimbursementRequest::CURRENCIES, true)
            ? $currency
            : ReimbursementRequest::DEFAULT_CURRENCY;
    }

    /**
     * Pilihan pemohon per langkah, divalidasi terhadap kandidat langkahnya.
     *
     * @param  Collection  $steps  langkah aktif
     * @param  array       $raw    [step_id => employee_id]
     * @return array<int,int>|null order_seq => employee_id; null bila ada
     *                             langkah pilihan yang kosong atau tidak sah.
     */
    private function resolveChoices(Collection $steps, array $raw): ?array
    {
        $choices = [];

        foreach ($steps as $step) {
            if (!$step->requester_selectable) {
                continue;
            }

            $picked = (int) ($raw[$step->id] ?? 0);

            if ($picked <= 0 || !in_array($picked, $step->candidateEmployeeIds(), true)) {
                return null;
            }

            $choices[$step->order_seq] = $picked;
        }

        return $choices;
    }

    /** @return array{allowed: bool, reason: string} */
    private function checkDateRules(Carbon $date, ReimbursementSetting $settings, bool $byAdmin): array
    {
        // Tanggal pengajuan tidak dibatasi maju atau mundur di sini: pengajuan mandiri
        // selalu hari ini (MyReimbursementController), "New RB" boleh tanggal apa pun.
        // Periode terkunci: karyawan tertahan, admin pemegang hak kelola tidak.
        // `byAdmin` di sini berarti dokumen dibuat lewat "New RB", yang hanya
        // dapat diakses pemegang `general.reimbursement.create`.
        if ($this->periodLocked($date)) {
            $policy = $settings->locked_period_policy;

            if ($policy === ReimbursementSetting::LOCK_BLOCK_ALL
                || ($policy === ReimbursementSetting::LOCK_BLOCK_EMPLOYEE && !$byAdmin)) {

                return [
                    'allowed' => false,
                    'reason'  => 'The reporting period for that date is already locked.',
                ];
            }
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /** @return array{allowed: bool, reason: string} */
    private function checkItemRules(array $items, ReimbursementSetting $settings): array
    {
        if ($items === []) {
            return [
                'allowed' => false,
                'reason'  => 'Add at least one reimbursement item.',
            ];
        }

        if ($settings->hasItemLimit() && count($items) > $settings->max_items_per_request) {
            return [
                'allowed' => false,
                'reason'  => 'A reimbursement can contain at most '
                           . $settings->max_items_per_request . ' items.',
            ];
        }

        if ($this->totals->sum($items) <= 0) {
            return [
                'allowed' => false,
                'reason'  => 'The total amount must be greater than zero.',
            ];
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Aturan yang diteruskan ke ReimbursementTotalService.
     *
     * Dikumpulkan di satu tempat supaya submit, edit, dan impor menilai dokumen
     * dengan aturan yang persis sama.
     */
    private function rulesFrom(ReimbursementSetting $settings, array $payload, string $currency = ReimbursementRequest::DEFAULT_CURRENCY): array
    {
        // Kedua batas nominal berdenominasi rupiah; membandingkannya dengan
        // angka USD/EUR akan menandai dokumen secara keliru.
        $isDefault = $currency === ReimbursementRequest::DEFAULT_CURRENCY;

        return [
            'max_request_amount' => $isDefault ? (float) $settings->max_request_amount : 0.0,
            'min_item_amount'    => $isDefault ? (float) $settings->min_item_amount : 0.0,
            'has_supporting_url' => trim((string) ($payload['supporting_url'] ?? '')) !== '',

            // Hanya penanda: kebijakan `block` sudah menolak di validasi.
            'receipt_max_age_days' => $settings->hasReceiptAgeLimit() && !$settings->blocksOldReceipt()
                ? (int) $settings->receipt_max_age_days : 0,
            'request_date'         => $payload['request_date'] ?? null,
        ];
    }

    /**
     * Bersihkan dan urutkan ulang baris item dari form.
     *
     * 🔴 Form mengirim item dengan kunci acak (`items[<uuid>][amount]`), BUKAN
     * indeks berurutan - kalau berurutan, menghapus baris di tengah membuat
     * indeksnya bolong dan baris berikutnya tertimpa. Nomor urut yang dilihat
     * pengguna dibangun di sini, dari urutan kedatangannya.
     *
     * Label cabang DIBEKUKAN di sini juga (Keputusan D105), sekali, saat menulis.
     */
    private function normaliseItems(array $rawItems, string $currency = ReimbursementRequest::DEFAULT_CURRENCY, bool $objectMode = false): array
    {
        $branches = Branch::withTrashed()
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        // Hanya dimuat bila konsep Object aktif: nama project dan nomor tiket
        // dibekukan ke label item saat disimpan.
        $projects = collect();
        $tickets  = collect();
        $io       = ['branch' => collect(), 'project' => collect(), 'support' => collect()];

        if ($objectMode) {
            $resolver  = app(\App\Services\ObjectFund\ObjectIoResolver::class);
            $branchIds = collect($rawItems)->pluck('branch_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();
            $projectIds = collect($rawItems)->pluck('delivery_project_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();
            $ticketIds  = collect($rawItems)->pluck('ticket_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();

            $projects = $projectIds === [] ? collect() : \App\Models\DeliveryProject::whereIn('id', $projectIds)->get(['id', 'io_number', 'name'])->keyBy('id');
            $tickets  = $ticketIds === [] ? collect() : \App\Models\Ticket::whereIn('ticket_id', $ticketIds)->get(['ticket_id', 'ticket_number'])->keyBy('ticket_id');

            // IO (asal dana) selalu ditentukan server dari Object-nya, tidak pernah dari isian form.
            $io = [
                'branch'  => $resolver->forBranches($branchIds),
                'project' => $resolver->forProjects($projectIds),
                'support' => $resolver->forTickets($ticketIds),
            ];
        }
        $items  = [];
        $lineNo = 1;

        foreach ($rawItems as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $description = trim((string) ($raw['description'] ?? ''));
            $amount      = (float) ($raw['amount'] ?? 0);

            // Baris yang sepenuhnya kosong dibuang tanpa protes: form
            // multi-baris selalu meninggalkan satu baris kosong di bawah.
            if ($description === '' && $amount <= 0) {
                continue;
            }

            $type = $objectMode && in_array($raw['cost_center_type'] ?? '', ReimbursementItem::COST_CENTER_TYPES, true)
                ? $raw['cost_center_type']
                : ReimbursementItem::COST_CENTER_BRANCH;

            $branchId = $type === ReimbursementItem::COST_CENTER_BRANCH && isset($raw['branch_id']) && $raw['branch_id'] !== ''
                ? (int) $raw['branch_id']
                : null;

            $branch = $branchId !== null ? $branches->get($branchId) : null;

            $projectId = $type === ReimbursementItem::COST_CENTER_PROJECT && !empty($raw['delivery_project_id'])
                ? (int) $raw['delivery_project_id']
                : null;
            $ticketId = $type === ReimbursementItem::COST_CENTER_SUPPORT && !empty($raw['ticket_id'])
                ? (int) $raw['ticket_id']
                : null;

            $project = $projectId !== null ? $projects->get($projectId) : null;
            $ticket  = $ticketId !== null ? $tickets->get($ticketId) : null;

            $label = match (true) {
                $type === ReimbursementItem::COST_CENTER_PROJECT => $project ? trim(($project->io_number ? $project->io_number . ' - ' : '') . $project->name) : null,
                $type === ReimbursementItem::COST_CENTER_SUPPORT => $ticket?->ticket_number,
                default                                           => $branch ? $branch->code . ' - ' . $branch->name : null,
            };

            $category = trim((string) ($raw['fund_category'] ?? ''));
            $from = trim((string) ($raw['receipt_date_from'] ?? ''));
            $to   = trim((string) ($raw['receipt_date_to'] ?? ''));

            $items[] = [
                'line_no'             => $lineNo++,
                'description'         => $description,
                'cost_center_type'    => $type,
                'branch_id'           => $branchId,
                'delivery_project_id' => $projectId,
                'ticket_id'           => $ticketId,
                'cost_center_label'   => $label,
                'io_number'           => $objectMode ? $io[$type]->get($branchId ?? $projectId ?? $ticketId) : null,
                'fund_category'       => $type !== ReimbursementItem::COST_CENTER_BRANCH && $category !== '' ? mb_substr($category, 0, 60) : null,
                'receipt_no'          => trim((string) ($raw['receipt_no'] ?? '')) ?: null,
                'receipt_date_from'   => $from,
                // Nota satu hari mengisi keduanya dengan tanggal yang sama,
                // bukan membiarkan `to` kosong - dengan begitu penyaringan
                // rentang tanggal tidak butuh cabang khusus.
                'receipt_date_to'     => $to !== '' ? $to : $from,
                'currency'            => $currency,
                'amount'              => max(0.0, round($amount, 2)),
            ];
        }

        return $items;
    }

    /**
     * The distinct Objects a set of item rows is charged to, in a stable order.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    private function objectKeys(array $items): array
    {
        $keys = array_map(fn (array $item) => match ($item['cost_center_type'] ?? null) {
            ReimbursementItem::COST_CENTER_PROJECT => 'project:' . (int) ($item['delivery_project_id'] ?? 0),
            ReimbursementItem::COST_CENTER_SUPPORT => 'support:' . (int) ($item['ticket_id'] ?? 0),
            default                                => 'office:' . (int) ($item['branch_id'] ?? 0),
        }, $items);

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    private function writeItems(ReimbursementRequest $request, array $items): void
    {
        foreach ($items as $item) {
            $request->items()->create($item);
        }
    }

    /** Salin definisi langkah ke dokumen - lihat docblock migrasinya. */
    /**
     * Berapa dokumen berjalan yang akan terkena bila satu langkah baru
     * ditambahkan pada urutan `$orderSeq`.
     *
     * Dipakai halaman Settings untuk menyebut angkanya SEBELUM tombolnya
     * ditekan - keputusan yang menyentuh dokumen berjalan tidak boleh diambil
     * tanpa tahu berapa banyak yang tersentuh.
     */
    public function countOpenRequestsBefore(int $orderSeq): int
    {
        return $this->openRequests()->count();
    }

    /** @return \Illuminate\Support\Collection<int, ReimbursementRequest> */
    private function openRequests(): Collection
    {
        return ReimbursementRequest::query()
            ->whereIn('status', ReimbursementRequest::OPEN_STATUSES)
            ->whereNotNull('current_step_order')
            ->with(['items', 'approvals'])
            ->get();
    }

    /**
     * Terapkan satu langkah persetujuan BARU ke dokumen yang sedang berjalan.
     *
     * Hanya menambah, tidak pernah menghapus atau melonggarkan: dokumen yang menunggu di langkah
     * yang dihapus bisa melompat jadi disetujui tanpa ditinjau siapa pun.
     *
     *  - HANYA dokumen berstatus terbuka, dan bila memakai konsep Object hanya yang jenis
     *    Object-nya termasuk `Used for` langkah itu
     *  - Langkah yang memutuskan masuk sesudah langkah yang sudah ada dan SEBELUM konfirmasi
     *    transfer; langkah Mark transfer done masuk paling akhir
     *  - Baris riwayat yang sudah bertindak TIDAK PERNAH ditulis ulang
     *
     * @return array{applied: int, request_nos: array<string>}
     */
    public function applyStepToOpenRequests(ReimbursementApprovalStep $step, ?int $actorId = null): array
    {
        $targets = $this->openRequests()->filter(function (ReimbursementRequest $request) use ($step) {
            return !$request->hasFlag(ReimbursementRequest::FLAG_OBJECT_FLOW)
                || $step->appliesToTypes($this->objectTypesOf($request->items->toArray()));
        });

        if ($targets->isEmpty() || !$step->is_active) {
            return ['applied' => 0, 'request_nos' => []];
        }

        $applied = [];
        $action  = $step->actionValue();

        DB::transaction(function () use ($targets, $step, $action, &$applied) {
            foreach ($targets as $request) {
                $rows     = $request->approvals()->orderBy('order_seq')->get();
                $transfer = $rows->filter(fn ($row) => $row->isTransfer());
                $seq      = (int) $rows->max('order_seq') + 1;

                if ($action !== ReimbursementApprovalStep::ACTION_DONE && $transfer->isNotEmpty()) {
                    $seq = (int) $transfer->min('order_seq');

                    // Dari belakang, supaya indeks unik (dokumen, urutan) tidak bentrok.
                    foreach ($rows->where('order_seq', '>=', $seq)->sortByDesc('order_seq') as $row) {
                        $row->update(['order_seq' => $row->order_seq + 1]);
                    }
                }

                ReimbursementRequestApproval::create([
                    'reimbursement_request_id' => $request->id,
                    'order_seq'                => $seq,
                    'step_name'                => $step->name,
                    'approver_type'            => $step->approver_type,
                    'approver_role_id'         => $step->approver_role_id,
                    'approver_employee_ids'    => $step->approver_employee_ids,
                    'signs_as'                 => $step->signs_as,
                    'action'                   => $action,
                    'status'                   => ReimbursementRequestApproval::STATUS_WAITING,
                ]);

                $this->addFlag($request, ReimbursementRequest::FLAG_WORKFLOW_EXTENDED);

                $applied[] = $request->request_no;
            }
        });

        if ($applied !== []) {
            // Dicatat supaya "kenapa dokumen ini butuh satu tanda tangan lagi?" dapat ditelusuri (pola D53).
            Log::info('Reimbursement approval step applied to in-progress documents.', [
                'actor_id'    => $actorId,
                'step_name'   => $step->name,
                'order_seq'   => $step->order_seq,
                'applied'     => count($applied),
                'request_nos' => $applied,
            ]);
        }

        return ['applied' => count($applied), 'request_nos' => $applied];
    }

    /**
     * Setiap baris harus menunjuk Object yang valid. Pesan menyebut nomor baris
     * dan apa yang harus dipilih supaya pemohon tahu langkah berikutnya.
     *
     * @return array{allowed: bool, reason: string}
     */
    private function checkObjectItems(array $items, int $ownerId): array
    {
        $policy = app(\App\Services\ObjectFund\ObjectAccessPolicy::class);

        foreach ($items as $item) {
            $line = (int) $item['line_no'];

            switch ($item['cost_center_type']) {
                case ReimbursementItem::COST_CENTER_PROJECT:
                    if (empty($item['delivery_project_id']) || $item['cost_center_label'] === null) {
                        return ['allowed' => false, 'reason' => "Line {$line}: choose the project this expense is charged to."];
                    }
                    if (!$policy->canCharge($ownerId, 'project', (int) $item['delivery_project_id'])) {
                        return ['allowed' => false, 'reason' => "Line {$line}: " . $policy->denyMessage('project', (string) $item['cost_center_label'], (int) $item['delivery_project_id'])];
                    }
                    break;

                case ReimbursementItem::COST_CENTER_SUPPORT:
                    if (empty($item['ticket_id']) || $item['cost_center_label'] === null) {
                        return ['allowed' => false, 'reason' => "Line {$line}: choose the support ticket this expense is charged to."];
                    }
                    if (!$policy->canCharge($ownerId, 'support', (int) $item['ticket_id'])) {
                        return ['allowed' => false, 'reason' => "Line {$line}: " . $policy->denyMessage('support', (string) $item['cost_center_label'], (int) $item['ticket_id'])];
                    }
                    break;

                default:
                    if (empty($item['branch_id']) || $item['cost_center_label'] === null) {
                        return ['allowed' => false, 'reason' => "Line {$line}: choose the office (branch) this expense is charged to."];
                    }
            }
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * Salin langkah ke dokumen dengan konsep Object: langkah dari Object lebih
     * dulu (nomor 1..n), disusul langkah konfigurasi (Accounting, Cashier,
     * penyetuju akhir) yang nomornya digeser sebanyak n supaya urutannya tetap.
     *
     * @param  array<int, array<string, mixed>>  $objectSteps
     */
    private function snapshotObjectSteps(ReimbursementRequest $request, array $objectSteps, Collection $configured, array $choices = []): void
    {
        $seq = 0;

        foreach ($objectSteps as $step) {
            ReimbursementRequestApproval::create([
                'reimbursement_request_id' => $request->id,
                'order_seq'                => ++$seq,
                'step_name'                => mb_substr((string) $step['name'], 0, 100),
                'approver_type'            => $step['approver_type'],
                'approver_role_id'         => $step['approver_role_id'],
                'approver_employee_ids'    => $step['approver_employee_ids'],
                'signs_as'                 => $step['signs_as'],
                'action'                   => $step['action'] ?? ReimbursementApprovalStep::ACTION_SIGN,
                'origin'                   => ReimbursementRequestApproval::ORIGIN_OBJECT,
                'status'                   => ReimbursementRequestApproval::STATUS_WAITING,
            ]);
        }

        // Langkah yang memutuskan dulu, konfirmasi transfer paling akhir, masing-masing menurut urutan di Settings.
        [$transfer, $deciding] = $configured->partition(fn (ReimbursementApprovalStep $st) => $st->actionValue() === ReimbursementApprovalStep::ACTION_DONE);

        foreach ($deciding->concat($transfer) as $step) {
            $chosen = $choices[$step->order_seq] ?? null;

            ReimbursementRequestApproval::create([
                'reimbursement_request_id' => $request->id,
                'order_seq'                => ++$seq,
                'step_name'                => $step->name,
                'approver_type'            => $chosen ? ReimbursementApprovalStep::TYPE_EMPLOYEE : $step->approver_type,
                'approver_role_id'         => $chosen ? null : $step->approver_role_id,
                'approver_employee_ids'    => $chosen ? [$chosen] : $step->approver_employee_ids,
                'signs_as'                 => $step->signs_as,
                'action'                   => $step->actionValue(),
                'status'                   => ReimbursementRequestApproval::STATUS_WAITING,
            ]);
        }
    }

    /**
     * @param  array<int,int>  $choices  order_seq langkah => employee_id pilihan pemohon
     */
    private function snapshotSteps(ReimbursementRequest $request, Collection $steps, array $choices = []): void
    {
        foreach ($steps as $step) {
            $chosen = $choices[$step->order_seq] ?? null;

            // Langkah pilihan pemohon dikunci ke SATU orang dan ikut disalin ke
            // dokumen, sehingga mengubah konfigurasi kelak tidak menggeser dokumen
            // yang berjalan.
            ReimbursementRequestApproval::create([
                'reimbursement_request_id' => $request->id,
                'order_seq'                => $step->order_seq,
                'step_name'                => $step->name,
                'approver_type'            => $chosen ? ReimbursementApprovalStep::TYPE_EMPLOYEE : $step->approver_type,
                'approver_role_id'         => $chosen ? null : $step->approver_role_id,
                'approver_employee_ids'    => $chosen ? [$chosen] : $step->approver_employee_ids,
                'signs_as'                 => $step->signs_as,
                'action'                   => $step->actionValue(),
                'status'                   => ReimbursementRequestApproval::STATUS_WAITING,
            ]);
        }
    }

    /**
     * Nomor dokumen berikutnya: RB/2026/08/00001.
     *
     * Dikunci di dalam transaksi supaya dua pengajuan bersamaan tidak mendapat
     * nomor yang sama. Indeks unik pada kolomnya menjadi jaring pengaman terakhir
     * bila penguncian gagal karena sebab di luar dugaan (Keputusan D92).
     *
     * `withTrashed()` disengaja: nomor dokumen yang sudah dihapus TIDAK boleh
     * dipakai ulang, kalau tidak dua dokumen berbeda akan memakai nomor yang sama
     * di mata auditor.
     */
    private function nextRequestNo(Carbon $date): string
    {
        $prefix = sprintf('RB/%s/%s/', $date->format('Y'), $date->format('m'));

        $last = ReimbursementRequest::withTrashed()
            ->where('request_no', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('request_no')
            ->value('request_no');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    private function addFlag(ReimbursementRequest $request, string $flag): void
    {
        $flags = $request->flags ?? [];

        if (!in_array($flag, $flags, true)) {
            $flags[] = $flag;
            $request->update(['flags' => array_values($flags)]);
        }
    }

    /** @return array<int> */
    private function roleIdsOf(int $employeeId): array
    {
        return Employee::where('employee_id', $employeeId)->first()?->getRoleIds() ?? [];
    }

    /**
     * Beri tahu karyawan perkembangan dokumennya.
     *
     * Dibungkus try/catch karena kegagalan mengirim notifikasi tidak boleh
     * membatalkan persetujuan yang sudah tersimpan - tetapi tetap dicatat ke log
     * supaya kegagalannya tidak hilang diam-diam (Keputusan D44).
     */
    private function notify(ReimbursementRequest $request, string $outcome, ?string $notes = null): void
    {
        try {
            $amount = $request->totalLabel();

            $message = match ($outcome) {
                'approved'   => "Your reimbursement {$request->request_no} ({$amount}) was approved.",
                'rejected'   => "Your reimbursement {$request->request_no} ({$amount}) was rejected.",
                'progressed' => "Your reimbursement {$request->request_no} passed a review step.",
                'paid'       => "Your reimbursement {$request->request_no} ({$amount}) has been paid" . ($request->paid_at ? ' on ' . $request->paid_at->format('d M Y') : '') . '.',
                'payment_reversed' => "The payment of your reimbursement {$request->request_no} was reversed by Finance.",
                'voided'     => "Your reimbursement {$request->request_no} ({$amount}) was voided by Finance.",
                default      => "Your reimbursement {$request->request_no} was updated.",
            };

            Notification::create([
                'employee_id'      => $request->employee_id,
                'type'             => 'reimbursement_' . $outcome,
                'from_employee_id' => session('user.id'),
                'preview'          => $message . ($notes ? ' Note: ' . $notes : ''),
                'link'             => '/general/my-reimbursement',
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to send reimbursement notification.', [
                'request_id' => $request->id,
                'outcome'    => $outcome,
                'message'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * Beri tahu penyetuju langkah yang sedang menunggu bahwa ada dokumen
     * perlu tindakan mereka. Lihat komentar method sejenis di OvertimeService
     * untuk alasan lengkap (Keputusan D44, pola yang sama di 5 modul).
     */
    private function notifyApprovers(ReimbursementRequest $request, ReimbursementRequestApproval $step, bool $isFirstStep): void
    {
        try {
            $recipients = \App\Support\ApprovalRecipients::forStep($step);
            if (empty($recipients)) {
                return;
            }

            $message = match (true) {
                $step->isTransfer() => "Reimbursement request {$request->request_no} is approved. Please make the transfer and mark it as done.",
                $isFirstStep        => "Reimbursement request {$request->request_no} needs your " . ($step->isReview() ? 'review.' : 'approval.'),
                default             => "Reimbursement request {$request->request_no} passed the previous step and now needs your " . ($step->isReview() ? 'review.' : 'approval.'),
            };

            // Pengaju dikecualikan HANYA bila self-approval dimatikan - sama
            // seperti gerbang di canAct().
            $allowSelf = ReimbursementSetting::current()->allow_self_approval;

            foreach ($recipients as $employeeId) {
                if ($employeeId === (int) $request->employee_id && !$allowSelf) {
                    continue;
                }
                Notification::create([
                    'employee_id' => $employeeId,
                    'type'        => 'reimbursement_pending_approval',
                    'from_employee_id' => $request->employee_id,   // the requester: "X sent a ... for your approval"
                    'preview'     => $message,
                    'link'        => '/general/approvals',
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify reimbursement approvers.', [
                'request_id' => $request->id,
                'message'    => $e->getMessage(),
            ]);
        }
    }
}
