<?php

namespace App\Models\Reimbursement;

use App\Models\Attendance\Branch;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris biaya di dalam dokumen reimbursement - satu baris = satu nota.
 *
 * `cost_center_label` sudah DIBEKUKAN saat submit (Keputusan D105). Jangan
 * menyusunnya ulang dari relasi `branch` saat membaca: nama cabang dapat berubah
 * atau dinonaktifkan, dan dokumen yang berujung ke pembayaran harus tetap
 * terbaca persis seperti saat disetujui.
 */
class ReimbursementItem extends Model
{
    protected $table = 'reimbursement_items';

    protected $fillable = [
        'reimbursement_request_id', 'line_no', 'description',
        'cost_center_type', 'branch_id', 'delivery_project_id', 'ticket_id', 'cost_center_label', 'io_number', 'fund_category',
        'receipt_no', 'receipt_date_from', 'receipt_date_to',
        'currency', 'amount',
    ];

    protected $casts = [
        'line_no'           => 'integer',
        'branch_id'         => 'integer',
        'ticket_id'         => 'integer',
        'receipt_date_from' => 'date',
        'receipt_date_to'   => 'date',
        'amount'            => 'decimal:2',
    ];

    // ── Jenis pembebanan biaya ──────────────────────────────────────────────

    /** Dibebankan ke cabang / kantor. Satu-satunya yang aktif hari ini. */
    public const COST_CENTER_BRANCH = 'branch';

    /**
     * Dibebankan ke proyek pelanggan. Hanya dapat dipilih bila konsep Object
     * diaktifkan di pengaturan (lihat ObjectFlowSetting).
     */
    public const COST_CENTER_PROJECT = 'project';

    /** Dibebankan ke tiket support. Hanya dapat dipilih bila konsep Object diaktifkan. */
    public const COST_CENTER_SUPPORT = 'support';

    public const COST_CENTER_TYPES = [
        self::COST_CENTER_BRANCH,
        self::COST_CENTER_PROJECT,
        self::COST_CENTER_SUPPORT,
    ];

    /** Jenis yang dapat dipilih saat konsep Object NONAKTIF (perilaku lama). */
    public const SELECTABLE_COST_CENTER_TYPES = [
        self::COST_CENTER_BRANCH,
    ];

    /** Nama Object di layar untuk tiap jenis: Branch tampil sebagai Office. */
    public const OBJECT_LABELS = [
        self::COST_CENTER_BRANCH  => 'Office',
        self::COST_CENTER_PROJECT => 'Project',
        self::COST_CENTER_SUPPORT => 'Support',
    ];

    // ── Relationships ───────────────────────────────────────────────────────

    public function request()
    {
        return $this->belongsTo(ReimbursementRequest::class, 'reimbursement_request_id', 'id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id', 'id');
    }

    public function ticket()
    {
        return $this->belongsTo(\App\Models\Ticket::class, 'ticket_id', 'ticket_id');
    }

    public function objectLabel(): string
    {
        return self::OBJECT_LABELS[$this->cost_center_type] ?? ucfirst((string) $this->cost_center_type);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /** "20 Agu 2026" atau "20 Agu 2026 s.d 22 Agu 2026" bila rentangnya beda. */
    public function receiptDateLabel(): string
    {
        $from = $this->receipt_date_from?->format('d M Y');
        $to   = $this->receipt_date_to?->format('d M Y');

        if (!$from) {
            return '-';
        }

        return ($to === null || $to === $from) ? $from : $from . ' s.d ' . $to;
    }

    /** Tanggal nota untuk kolom Date pada cetakan dan Excel: satu tanggal, atau rentangnya. */
    public function exportDate(): string
    {
        $from = $this->receipt_date_from?->format('d/m/Y');
        $to   = $this->receipt_date_to?->format('d/m/Y');

        if (!$from) {
            return '-';
        }

        return ($to === null || $to === $from) ? $from : $from . ' - ' . $to;
    }

    /**
     * Baris deskripsi untuk cetakan dan Excel: "Taxi ke klien (EC-JOGJA)". Tanggalnya punya kolom sendiri.
     *
     * Kode cabang diambil dari relasi bila masih ada, dan jatuh ke
     * `cost_center_label` yang sudah dibekukan bila cabangnya sudah dihapus.
     */
    public function exportDescription(): string
    {
        $code = $this->branch?->code ?? $this->cost_center_label;

        return trim($this->description . ($code ? ' (' . $code . ')' : ''));
    }
}
