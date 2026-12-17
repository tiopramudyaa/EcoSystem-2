<?php

namespace App\Models\Reimbursement;

use App\Models\EmployeeRole;
use Illuminate\Database\Eloquent\Model;

/**
 * Cetakan satu langkah persetujuan reimbursement - KONFIGURASI, bukan riwayat.
 *
 * Riwayat tiap dokumen ada di ReimbursementRequestApproval, disalin dari sini
 * saat dokumen dibuat. Lihat docblock migrasinya untuk alasan pemisahan itu, dan
 * mengapa tabelnya dibuat sendiri alih-alih menumpang overtime_approval_steps
 * (Keputusan D102).
 */
class ReimbursementApprovalStep extends Model
{
    protected $table = 'reimbursement_approval_steps';

    protected $fillable = [
        'module', 'order_seq', 'name',
        'approver_type', 'approver_role_id', 'approver_employee_ids',
        'signs_as', 'action', 'applies_to', 'requester_selectable',
        'is_active',
    ];

    protected $casts = [
        'order_seq'             => 'integer',
        'approver_role_id'      => 'integer',
        'approver_employee_ids' => 'array',
        'applies_to'            => 'array',
        'is_active'             => 'boolean',
        'requester_selectable'  => 'boolean',
    ];

    // ── Konstanta ───────────────────────────────────────────────────────────

    public const MODULE_REIMBURSEMENT = 'reimbursement';

    /** Seluruh pemegang role boleh bertindak; cukup satu di antaranya. */
    public const TYPE_ROLE = 'role';

    /** Orang-orang tertentu yang disebut namanya. */
    public const TYPE_EMPLOYEE = 'employee';

    /**
     * Atasan langsung pemohon.
     *
     * 🔴 BELUM DAPAT DIJALANKAN. Tabel `employee` tidak punya `reports_to_id`,
     * dan `employee_basic_data.direct_supervision` / `.manager` 100% NULL untuk
     * seluruh karyawan. Nilainya didaftarkan sejak awal supaya pengaktifannya
     * nanti tidak memerlukan migrasi - pilihannya dinonaktifkan di UI.
     */
    public const TYPE_DIRECT_MANAGER = 'direct_manager';

    public const TYPES = [
        self::TYPE_ROLE,
        self::TYPE_EMPLOYEE,
        self::TYPE_DIRECT_MANAGER,
    ];

    /** Tipe yang benar-benar dapat dipilih hari ini. */
    public const SELECTABLE_TYPES = [
        self::TYPE_ROLE,
        self::TYPE_EMPLOYEE,
    ];

    public const TYPE_LABELS = [
        self::TYPE_ROLE           => 'By Role',
        self::TYPE_EMPLOYEE       => 'Specific Employees',
        self::TYPE_DIRECT_MANAGER => 'Direct Manager',
    ];

    /**
     * Kolom tanda tangan pada dokumen yang diisi langkah ini. Nama yang
     * tercetak adalah orang yang bertindak pada langkahnya.
     */
    public const SIGNS_ACCOUNTING = 'accounting';
    public const SIGNS_CASHIER    = 'cashier';
    public const SIGNS_GA         = 'ga_approver';
    public const SIGNS_CONTROLLER = 'controller';
    public const SIGNS_DIREKSI    = 'direksi';

    /** Nilai lama. Tidak ditawarkan lagi, tetapi dokumen dan langkah lama masih memakainya. */
    public const SIGNS_APPROVER   = 'approver';

    /** Pilihan dropdown "Signs as" di Settings. */
    public const SIGNS_AS_OPTIONS = [
        self::SIGNS_GA         => 'GA Approver',
        self::SIGNS_CONTROLLER => 'Controller',
        self::SIGNS_DIREKSI    => 'Direksi',
        self::SIGNS_ACCOUNTING => 'Accounting',
        self::SIGNS_CASHIER    => 'Cashier',
    ];

    public const SIGNS_AS_LABELS = self::SIGNS_AS_OPTIONS + [
        self::SIGNS_APPROVER => 'Approver',
    ];

    /** Semua nilai yang mengisi kolom "Approved by"; bila lebih dari satu, langkah terakhir yang dipakai. */
    public const SIGNS_APPROVED_BY = [
        self::SIGNS_GA, self::SIGNS_CONTROLLER, self::SIGNS_DIREKSI, self::SIGNS_APPROVER,
    ];

    /** Apa yang dilakukan orang pada langkah ini. */
    public const ACTION_SIGN   = 'sign';
    /** Menyetujui atau menolak seperti biasa, tetapi tanpa tanda tangan dan tanpa kotak di dokumen cetak. */
    public const ACTION_APPROVE = 'approve';
    public const ACTION_REVIEW = 'review';
    public const ACTION_DONE   = 'done';

    public const ACTION_LABELS = [
        self::ACTION_SIGN   => 'Approve & sign',
        self::ACTION_APPROVE => 'Approve, not printed',
        self::ACTION_REVIEW => 'Review only',
        self::ACTION_DONE   => 'Mark transfer done',
    ];

    /** Jenis Object yang dapat memakai sebuah langkah. */
    public const SCOPE_LABELS = [
        'branch'  => 'Branch',
        'project' => 'Project',
        'support' => 'Support',
    ];

    /**
     * Nama yang tampil di atas kotak tanda tangan (form, detail, dokumen cetak).
     * "Direksi" tampil sebagai "Approver". Langkah dari Object tidak punya Signs as,
     * jadi labelnya diambil dari nama langkahnya ("Project Manager: X" -> "Project Manager").
     */
    public static function signLabel(?string $signsAs, ?string $stepName = null): string
    {
        if ($signsAs === self::SIGNS_DIREKSI || $signsAs === self::SIGNS_APPROVER) {
            return 'Approver';
        }

        if ($signsAs !== null && isset(self::SIGNS_AS_LABELS[$signsAs])) {
            return self::SIGNS_AS_LABELS[$signsAs];
        }

        $label = trim(explode(':', (string) $stepName, 2)[0]);

        return $label !== '' ? $label : 'Approver';
    }

    /** Apakah langkah ini dipakai oleh dokumen yang memuat jenis-jenis Object berikut. */
    public function appliesToTypes(array $types): bool
    {
        $scopes = $this->applies_to;

        return $scopes === null || $scopes === [] || $types === [] || array_intersect($scopes, $types) !== [];
    }

    public function actionValue(): string
    {
        return $this->action ?: self::ACTION_SIGN;
    }

    // ── Relationships ───────────────────────────────────────────────────────

    public function role()
    {
        return $this->belongsTo(EmployeeRole::class, 'approver_role_id', 'id');
    }

    // ── Scopes ──────────────────────────────────────────────────────────────

    public function scopeForReimbursement($query)
    {
        return $query->where('module', self::MODULE_REIMBURSEMENT);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    public function isSelectable(): bool
    {
        return in_array($this->approver_type, self::SELECTABLE_TYPES, true);
    }

    /**
     * Karyawan yang dapat bertindak pada langkah ini - kandidat dropdown bila
     * langkahnya dipilih pemohon.
     *
     * @return array<int>
     */
    public function candidateEmployeeIds(): array
    {
        if ($this->approver_type === self::TYPE_EMPLOYEE) {
            return array_values(array_unique(array_map('intval', $this->approver_employee_ids ?? [])));
        }

        if ($this->approver_type === self::TYPE_ROLE && $this->approver_role_id) {
            return \Illuminate\Support\Facades\DB::table('employee_role_assignment')
                ->where('role_id', $this->approver_role_id)
                ->pluck('employee_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->approver_type] ?? $this->approver_type;
    }
}
