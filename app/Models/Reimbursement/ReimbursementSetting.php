<?php

namespace App\Models\Reimbursement;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

/**
 * Konfigurasi global sub-modul Reimbursement. Tabel satu baris.
 *
 * Selalu diambil lewat ReimbursementSetting::current() supaya kode pemanggil
 * tidak perlu tahu bahwa tabelnya hanya berisi satu baris, dan supaya
 * pembacaannya tidak berulang dalam satu request. Meniru OvertimeSetting.
 */
class ReimbursementSetting extends Model
{
    protected $table = 'reimbursement_settings';

    protected $fillable = [
        'company_name', 'use_branch_name_in_header',
        'document_title', 'paper_size', 'auto_capitalize',
        'allow_future_date', 'max_backdate_days',
        'max_items_per_request', 'min_item_amount',
        'max_request_amount', 'over_limit_policy',
        'require_title_min_chars', 'require_supporting_url',
        'supporting_url_allowed_hosts', 'require_receipt_no',
        'allow_self_approval', 'self_approval_fallback_role_id',
        'allow_approver_adjust_amount', 'locked_period_policy',
        'receipt_max_age_days', 'receipt_age_policy', 'letterhead_id',
        'updated_by',
        'ts_payee_mode', 'ts_coordinator_id', 'ts_rate_project', 'ts_rate_non_project',
        'ts_rate_office', 'ts_paid_presence', 'ts_min_hours', 'ts_count_non_working',
    ];

    protected $casts = [
        'use_branch_name_in_header'      => 'boolean',
        'auto_capitalize'                => 'boolean',
        'allow_future_date'              => 'boolean',
        'max_backdate_days'              => 'integer',
        'max_items_per_request'          => 'integer',
        'min_item_amount'                => 'decimal:2',
        'max_request_amount'             => 'decimal:2',
        'require_title_min_chars'        => 'integer',
        'require_supporting_url'         => 'boolean',
        'require_receipt_no'             => 'boolean',
        'allow_self_approval'            => 'boolean',
        'allow_approver_adjust_amount'   => 'boolean',
        'receipt_max_age_days'           => 'integer',
        'ts_coordinator_id'              => 'integer',
        'ts_rate_project'                => 'decimal:2',
        'ts_rate_non_project'            => 'decimal:2',
        'ts_rate_office'                 => 'decimal:2',
        'ts_min_hours'                   => 'decimal:2',
        'ts_count_non_working'           => 'boolean',
    ];

    // ── Reimbursement dari Timesheet ────────────────────────────────────────

    /** Satu dokumen per karyawan, dibayar ke karyawan itu. */
    public const TS_PAYEE_EACH = 'each';

    /** Satu dokumen berisi banyak karyawan, dibayar ke satu koordinator. */
    public const TS_PAYEE_ONE = 'one';

    public const TS_PAYEE_MODES = [self::TS_PAYEE_EACH, self::TS_PAYEE_ONE];

    public const TS_PRESENCE_ALL    = 'all';
    public const TS_PRESENCE_ONSITE = 'onsite';

    public const TS_PRESENCE_OPTIONS = [self::TS_PRESENCE_ALL, self::TS_PRESENCE_ONSITE];

    /** Belum bermigrasi = bagian Timesheet disembunyikan, halaman Settings tetap bisa disimpan. */
    public static function supportsTimesheet(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('reimbursement_settings', 'ts_payee_mode');
    }

    // ── Dokumen cetak ───────────────────────────────────────────────────────

    /** Ukuran kertas cetakan: [lebar mm, tinggi mm], tegak. */
    public const PAPER_SIZES = [
        'A4'     => [210, 297],
        'A5'     => [148, 210],
        'F4'     => [215, 330],
        'Letter' => [216, 279],
        'Legal'  => [216, 356],
    ];

    /** @return array{0: int, 1: int} */
    public function paperDimensions(): array
    {
        return self::PAPER_SIZES[$this->paper_size] ?? self::PAPER_SIZES['A4'];
    }

    public function documentTitle(): string
    {
        return $this->printHeading(trim((string) $this->document_title) ?: 'Reimbursement');
    }

    /** Judul dokumen dan nama perusahaan: kapital semua bila koreksi otomatis aktif, apa adanya bila tidak. */
    public function printHeading(string $text): string
    {
        return ($this->auto_capitalize ?? true) ? mb_strtoupper($text) : $text;
    }

    /** Judul klaim dan deskripsi item: huruf pertama dikapitalkan bila koreksi otomatis aktif. */
    public function printText(string $text): string
    {
        if (!($this->auto_capitalize ?? true) || $text === '') {
            return $text;
        }

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    // ── Kebijakan periode terkunci ──────────────────────────────────────────

    /** Penguncian periode diabaikan sepenuhnya. */
    public const LOCK_OFF = 'off';

    /** Karyawan tidak bisa; pemegang `general.reimbursement.manage` tetap bisa. */
    public const LOCK_BLOCK_EMPLOYEE = 'block_employee';

    /** Siapa pun tidak bisa. */
    public const LOCK_BLOCK_ALL = 'block_all';

    public const LOCK_POLICIES = [
        self::LOCK_OFF,
        self::LOCK_BLOCK_EMPLOYEE,
        self::LOCK_BLOCK_ALL,
    ];

    // ── Kebijakan batas nominal (Keputusan D107) ────────────────────────────
    //
    // Dua mode yang tidak tumpang tindih. Dibuat pilihan, bukan boolean, karena
    // pemilik sistem menolak perilaku setengah-setengah: "tandai gitu, reject ya
    // reject".

    /** Diterima, diberi flag, barisnya disorot di rekap. */
    public const OVER_LIMIT_FLAG = 'flag';

    /** Ditolak saat submit. */
    public const OVER_LIMIT_BLOCK = 'block';

    public const OVER_LIMIT_POLICIES = [
        self::OVER_LIMIT_FLAG,
        self::OVER_LIMIT_BLOCK,
    ];

    /** Cache per-request; bukan Cache facade, supaya perubahan langsung terasa. */
    private static ?self $cached = null;

    /**
     * Baris konfigurasi yang berlaku.
     *
     * Membuatkan baris default bila belum ada. Ini pengaman: migrasi sudah
     * menyisipkannya, tetapi database yang dipulihkan dari dump lama bisa saja
     * tidak punya, dan seluruh modul akan mati bila mengembalikan null.
     */
    public static function current(): self
    {
        if (self::$cached) {
            return self::$cached;
        }

        return self::$cached = self::first() ?? self::create([
            'locked_period_policy' => self::LOCK_BLOCK_EMPLOYEE,
            'over_limit_policy'    => self::OVER_LIMIT_FLAG,
        ]);
    }

    /** Dipanggil setelah menyimpan perubahan agar pembacaan berikutnya segar. */
    public static function forgetCache(): void
    {
        self::$cached = null;
    }

    /** Nilai 0 berarti "tanpa batas", bukan "nol". Konsisten dengan Overtime. */
    public function hasBackdateLimit(): bool
    {
        return $this->max_backdate_days > 0;
    }

    /** Nota yang lebih tua dari ini (terhadap tanggal pengajuan) ditandai atau ditolak. */
    public function hasReceiptAgeLimit(): bool
    {
        return $this->receipt_max_age_days > 0;
    }

    public function blocksOldReceipt(): bool
    {
        return $this->hasReceiptAgeLimit() && $this->receipt_age_policy === self::OVER_LIMIT_BLOCK;
    }

    public function hasItemLimit(): bool
    {
        return $this->max_items_per_request > 0;
    }

    public function hasAmountLimit(): bool
    {
        return (float) $this->max_request_amount > 0;
    }

    public function hasMinimumItemAmount(): bool
    {
        return (float) $this->min_item_amount > 0;
    }

    /** Pengajuan di atas batas ditolak, bukan sekadar ditandai? */
    public function blocksOverLimit(): bool
    {
        return $this->over_limit_policy === self::OVER_LIMIT_BLOCK;
    }

    /**
     * Host yang boleh dipakai pada tautan bukti.
     *
     * @return array<string>
     */
    public function allowedSupportingHosts(): array
    {
        return collect(explode(',', (string) $this->supporting_url_allowed_hosts))
            ->map(fn ($host) => strtolower(trim($host)))
            ->filter()
            ->values()
            ->all();
    }
}
