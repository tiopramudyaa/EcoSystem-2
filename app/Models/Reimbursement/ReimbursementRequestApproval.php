<?php

namespace App\Models\Reimbursement;

use App\Models\Employee;
use App\Models\EmployeeRole;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu langkah persetujuan pada SATU dokumen reimbursement.
 *
 * Barisnya disalin dari ReimbursementApprovalStep saat dokumen dibuat, sehingga
 * mengubah konfigurasi tidak pernah mengubah dokumen yang sedang berjalan.
 */
class ReimbursementRequestApproval extends Model
{
    protected $table = 'reimbursement_request_approvals';

    protected $fillable = [
        'reimbursement_request_id', 'order_seq',
        'step_name', 'approver_type', 'approver_role_id', 'approver_employee_ids',
        'signs_as', 'action', 'origin', 'signature_path', 'signed_at',
        'status', 'acted_by', 'acted_at', 'notes',
    ];

    protected $casts = [
        'order_seq'             => 'integer',
        'approver_role_id'      => 'integer',
        'approver_employee_ids' => 'array',
        'acted_at'              => 'datetime',
        'signed_at'             => 'datetime',
    ];

    // ── Konstanta ───────────────────────────────────────────────────────────

    /** Asal langkah: Approval Workflow, atau dibentuk otomatis dari Object. */
    public const ORIGIN_WORKFLOW = 'workflow';
    public const ORIGIN_OBJECT   = 'object';

    public const STATUS_WAITING  = 'waiting';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    /**
     * Langkah yang tidak sempat dijalani karena dokumennya sudah selesai -
     * ditolak di langkah sebelumnya.
     */
    public const STATUS_SKIPPED = 'skipped';

    public const STATUSES = [
        self::STATUS_WAITING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_SKIPPED,
    ];

    // ── Relationships ───────────────────────────────────────────────────────

    public function request()
    {
        return $this->belongsTo(ReimbursementRequest::class, 'reimbursement_request_id', 'id');
    }

    public function actor()
    {
        return $this->belongsTo(Employee::class, 'acted_by', 'employee_id');
    }

    public function role()
    {
        return $this->belongsTo(EmployeeRole::class, 'approver_role_id', 'id');
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    public function actionValue(): string
    {
        return $this->action ?: ReimbursementApprovalStep::ACTION_SIGN;
    }

    public function isTransfer(): bool
    {
        return $this->actionValue() === ReimbursementApprovalStep::ACTION_DONE;
    }

    public function isReview(): bool
    {
        return $this->actionValue() === ReimbursementApprovalStep::ACTION_REVIEW;
    }

    /** Nama langkah untuk layar. Langkah "Direksi" tampil sebagai "Approver". */
    public function displayName(): string
    {
        return $this->signs_as === ReimbursementApprovalStep::SIGNS_DIREKSI ? 'Approver' : (string) $this->step_name;
    }

    /** Kata untuk status langkah ini, sesuai apa yang dilakukan orangnya. */
    public function statusWord(): string
    {
        if ($this->status === self::STATUS_APPROVED) {
            return match ($this->actionValue()) {
                ReimbursementApprovalStep::ACTION_REVIEW => 'Reviewed',
                ReimbursementApprovalStep::ACTION_DONE   => 'Transfer done',
                default                                  => 'Approved',
            };
        }

        return ucfirst((string) $this->status);
    }

    public function isWaiting(): bool
    {
        return $this->status === self::STATUS_WAITING;
    }

    /**
     * Apakah karyawan ini termasuk penyetuju yang berhak pada langkah ini?
     *
     * Hanya memeriksa DEFINISI langkah. Pemeriksaan lain - apakah langkah ini
     * yang sedang menunggu, dan apakah pemohon boleh menyetujui dirinya sendiri
     * - dikerjakan ReimbursementService, karena keduanya menyangkut keadaan
     * dokumen, bukan definisi langkahnya.
     *
     * @param  array<int>  $roleIds  Role yang dipegang karyawan tersebut.
     */
    public function allows(int $employeeId, array $roleIds): bool
    {
        return match ($this->approver_type) {
            ReimbursementApprovalStep::TYPE_ROLE
                => $this->approver_role_id !== null
                   && in_array((int) $this->approver_role_id, $roleIds, true),

            ReimbursementApprovalStep::TYPE_EMPLOYEE
                => in_array($employeeId, array_map('intval', $this->approver_employee_ids ?? []), true),

            // Belum dapat dijalankan: hierarki atasan belum ada di basis data.
            // Dikembalikan false secara eksplisit, bukan dibiarkan jatuh ke
            // default, supaya jelas ini keadaan yang disengaja.
            ReimbursementApprovalStep::TYPE_DIRECT_MANAGER => false,

            default => false,
        };
    }

    /** Ringkasan penyetuju untuk ditampilkan di layar. */
    public function approverLabel(): string
    {
        return match ($this->approver_type) {
            ReimbursementApprovalStep::TYPE_ROLE
                => $this->role?->name ?? 'Role #' . $this->approver_role_id,

            ReimbursementApprovalStep::TYPE_EMPLOYEE
                => $this->employeeLabel(),

            ReimbursementApprovalStep::TYPE_DIRECT_MANAGER => 'Direct manager (not available yet)',

            default => $this->approver_type,
        };
    }

    /** Satu orang disebut namanya; beberapa orang diringkas jumlahnya. */
    private function employeeLabel(): string
    {
        $ids = array_map('intval', $this->approver_employee_ids ?? []);

        if (count($ids) === 1) {
            $approver = $this->request?->approver;

            if ($approver && (int) $approver->employee_id === $ids[0]) {
                return $approver->fullNameLabel();
            }

            // Langkah yang dibentuk dari Object tidak memakai kolom approver
            // dokumen, jadi namanya dicari langsung.
            $employee = Employee::with('basicData')->find($ids[0]);

            if ($employee) {
                return $employee->fullNameLabel();
            }        }

        return count($ids) . ' selected employee(s)';
    }
}
