<?php

namespace App\Services\Ai\Tools;

use App\Models\Employee;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backing for the assistant's database-wide tools (list_tables, query_data,
 * aggregate_data).
 *
 * Three layers of protection, in increasing order of nuance:
 *
 *   - EXCLUDED_TABLES: framework/session/token tables. These don't hold
 *     business data - they hold live credentials (a session or personal
 *     access token row IS a working login for whoever reads it) or
 *     framework plumbing (queue/cache/migration bookkeeping). Exposing them
 *     would be an account-takeover primitive, not a data-access question.
 *     Always blocked, no exceptions.
 *   - SECRET_COLUMN_NEEDLES: column-name substrings stripped from every
 *     returned row on every table, so a secret column added to some other
 *     table in the future doesn't get exposed just because it wasn't in an
 *     exclusion list - matches app\Models\AuthUser's own $hidden intent
 *     (password / remember_token / cp_token) but applies universally.
 *   - SENSITIVE_TABLES: business-data tables gated by the menu permission
 *     slugs already used elsewhere in the app for the same data (see
 *     docs/ai-assistant-sensitive-data-policy.md for the rationale per
 *     table). Where a "my-profile.section.*" self-service slug exists
 *     (employee bank/payment/identification), an employee who only has
 *     that slug still gets to see their OWN row - authorizeQuery() forces
 *     a `self_field = current employee` filter onto the query rather than
 *     denying outright, mirroring how GetTicketsTool falls back to "my
 *     tickets" instead of refusing. Every other table not listed here
 *     stays open to any authenticated employee, same as today.
 */
class TableAccess
{
    private const EXCLUDED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
        'api_refresh_tokens',
    ];

    /**
     * SENGAJA cuma tiga kata ini, bukan tempat menambahkan needle PII lain
     * (mis. "salary") - dibuktikan lewat tinker saat audit skema ini: begitu
     * "salary" ditambahkan ke sini, stripSecrets() membuang kolom itu dari
     * SEMUA baris tanpa syarat, TERMASUK untuk employee dengan permission
     * eksplisit (employee.section.contract.view) yang seharusnya berhak
     * melihatnya lewat gerbang SENSITIVE_TABLES di bawah - needle ini jadi
     * meniadakan izin yang baru saja diberikan, bukan menambah lapisan.
     * password/token/secret aman berada di sini karena tidak ada permission
     * apa pun yang seharusnya membuat NILAI itu (bukan keberadaan barisnya)
     * layak dikembalikan ke model - beda kategori dari data bisnis seperti
     * gaji, yang harus MUNCUL begitu tabelnya berwenang, bukan selalu hilang.
     * Proteksi kolom sejenis salary ada di tingkat tabel (SENSITIVE_TABLES),
     * bukan di sini.
     */
    private const SECRET_COLUMN_NEEDLES = ['password', 'token', 'secret'];

    /**
     * @var array<string, array{self_field: ?string, self_permission: ?string, permission: string}>
     */
    private const SENSITIVE_TABLES = [
        'employee_bank' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.bank.view',
            'permission' => 'employee.section.bank.view',
        ],
        'employee_payment' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.payment.view',
            'permission' => 'employee.section.payment.view',
        ],
        'employee_identification' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.identification.view',
            'permission' => 'employee.section.identification.view',
        ],
        'employee_hr_profile' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.hr_profile.view',
            'permission' => 'employee.section.hr_profile.view',
        ],
        'timesheet_signatures' => [
            'self_field' => 'employee_id',
            'self_permission' => 'calendar.timesheets',
            'permission' => 'calendar.timesheet-review',
        ],
        // Ditambahkan setelah audit skema - employee_contract.salary adalah data
        // gaji personal persis seperti employee_payment, tapi belum pernah masuk
        // daftar ini sama sekali (celah nyata, bukan cuma kandidat "borderline").
        // HC-D32 (T4): kolom `salary` kontrak sebelumnya terbuka bagi asisten AI. Pola sama dengan
        // tabel bank/payment: pemilik hanya melihat barisnya sendiri, orang lain butuh izin seksi kontrak.
        'employee_contract' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.contract.view',
            'permission' => 'employee.section.contract.view',
        ],
        // Data pribadi anggota keluarga (nama, tanggal lahir, dll) - orangnya
        // sendiri tidak pernah memberi izin ke AI ini, jadi diperlakukan sama
        // seperti data pribadi karyawan yang lain.
        'employee_family' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.family.view',
            'permission' => 'employee.section.family.view',
        ],
        // Metadata saja (nama berkas/tipe dokumen) - tool ini tidak pernah
        // membaca isi berkasnya - tapi nama berkas bisa menyingkap isi dokumen
        // (mis. "KTP_...pdf", "Surat_Sakit_...pdf"), jadi tetap digerbang.
        'employee_attachment' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.attachment.view',
            'permission' => 'employee.section.attachment.view',
        ],
        // Payroll (Fase 3): gaji, potongan, dan pajak seluruh karyawan. Tertutup bagi asisten AI kecuali pemegang slug periode
        // payroll; belum ada padanan "slip saya" (paystub ESS), jadi tak ada akses diri sendiri.
        'payroll_periods'     => ['permission' => 'finance.payroll.periods'],
        'payroll_slips'       => ['permission' => 'finance.payroll.periods'],
        'payroll_slip_items'  => ['permission' => 'finance.payroll.periods'],
        'payroll_adjustments' => ['permission' => 'finance.payroll.periods'],
        // Komponen gaji (kotak Salary Components; sumber kebenaran gaji pokok payroll). Hanya pemegang slug
        // `employee.section.salary.view`; tanpa self_field, karyawan pun tak membacanya lewat asisten.
        'employee_salary_components' => [
            'permission' => 'employee.section.salary.view',
        ],
        // HC-D20/D21: profil HR memuat data kesehatan, kontak darurat pihak ketiga, dan data payroll
        // NONAKTIF. Slug `*.hr_profile.view` dibuat di langkah H3.4; SEBELUM itu tak seorang pun
        // memilikinya sehingga tabel tertutup untuk asisten AI (default aman, tabel juga masih kosong).
        'employee_hr_profile' => [
            'self_field' => 'employee_id',
            'self_permission' => 'my-profile.section.hr_profile.view',
            'permission' => 'employee.section.hr_profile.view',
        ],
        // HC-D47: engagement konsultan memuat TARIF. Seluruh tabel hanya terbuka bagi pemegang izin tarif;
        // konsultan sendiri tidak punya jalur (tanpa self_permission).
        'employee_engagement' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'external.section.engagement_rate.view',
        ],
        // Sales Compliance Approval: harga kontrak, MRP, jamuan, dan pernyataan compliance. Sales melihat permintaannya sendiri
        // (`employee_id`); tabel anak tidak punya kolom itu, jadi hanya terbuka bagi yang memutuskan (slug `.approve`).
        'sales_compliance_requests' => [
            'self_field' => 'employee_id',
            'self_permission' => 'legal.sales-compliance',
            'permission' => 'legal.sales-compliance.approve',
        ],
        'sales_compliance_answers' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.sales-compliance.approve'],
        'sales_compliance_attachments' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.sales-compliance.approve'],
        'sales_compliance_approvals' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.sales-compliance.approve'],
        'sales_compliance_logs' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.sales-compliance.approve'],
        // Vendor Onboarding: NPWP/NIB/rekening bank vendor, jawaban due diligence, dan jalur berkas dokumen identitas.
        'vendor_registrations' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.vendor-onboarding'],
        'vendor_documents' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.vendor-onboarding'],
        'vendor_answers' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.vendor-onboarding'],
        'vendor_approvals' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.vendor-onboarding'],
        'vendor_status_logs' => ['self_field' => null, 'self_permission' => null, 'permission' => 'legal.vendor-onboarding'],
        // HC-D65 (J3/X5): data rekrutmen (pelamar, dokumen, jadwal wawancara, kompensasi penawaran) tak punya
        // jalur "milik sendiri" - pelamar belum menjadi pegawai. Hanya pemegang izin menu rekrutmen yang bersangkutan.
        'recruitment_candidates' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.candidates',
        ],
        'recruitment_candidate_documents' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.candidates',
        ],
        'recruitment_candidate_status_histories' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.candidates',
        ],
        'recruitment_interviews' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.schedule',
        ],
        'recruitment_interview_interviewers' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.schedule',
        ],
        'recruitment_offers' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.offers',
        ],
        'recruitment_job_openings' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.jobs',
        ],
        'recruitment_job_opening_documents' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'general.recruitment.jobs',
        ],
        'customer_bank' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'customer.section.bank.view',
        ],
        'customer_credential' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'customer.section.credential.view',
        ],
        'customer_identification' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'customer.section.identification.view',
        ],
        // Catatan bebas teks tentang perubahan data customer - isinya bisa apa
        // saja tergantung siapa yang menulis, sama seperti customer_credential
        // butuh gerbang eksplisit ketimbang dibiarkan terbuka.
        'customer_history' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'customer.section.history.view',
        ],
        'customer_attachment' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'customer.section.attachment.view',
        ],
        'login_activity' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'control-center.login-log',
        ],
        'auth_users' => [
            'self_field' => null,
            'self_permission' => null,
            'permission' => 'control-center.login-log',
        ],
    ];

    // employee_history (action/description/performed_by/performed_at) SENGAJA
    // TIDAK dimasukkan ke SENSITIVE_TABLES di atas, beda dari tiga item
    // "borderline" lain yang sudah diputuskan (family/attachment/
    // customer_history). Alasannya: kebijakan ini menggerbang tiap tabel
    // dengan slug permission yang SAMA dengan yang menggerbang halaman
    // manusia untuk data itu (lihat docs/ai-assistant-sensitive-data-policy.md)
    // - tapi employee_history tidak punya halaman sama sekali (nol pemakaian
    // EmployeeHistory model di luar dirinya sendiri, dicek lewat pencarian
    // kode). Menempelkan slug yang kedengarannya cocok tapi sebenarnya tidak
    // menggerbang apa pun akan melanggar prinsip "akses AI = akses UI" itu
    // sendiri, bukan menegakkannya. Kalau tabel ini nanti benar-benar dipakai
    // UI, gerbangnya harus dibuat bersamaan dengan halamannya, lalu
    // didaftarkan di SENSITIVE_TABLES.

    /**
     * @return array<int, string>
     */
    public static function allTables(): array
    {
        $db = DB::connection()->getDatabaseName();
        $key = 'Tables_in_' . $db;

        $tables = array_map(
            fn (object $row) => $row->$key,
            DB::select('SHOW TABLES'),
        );

        $tables = array_values(array_diff($tables, self::EXCLUDED_TABLES));
        sort($tables);

        return $tables;
    }

    public static function isQueryable(string $table): bool
    {
        return !in_array($table, self::EXCLUDED_TABLES, true) && Schema::hasTable($table);
    }

    /**
     * @return array<int, string>
     */
    public static function columns(string $table): array
    {
        return Schema::getColumnListing($table);
    }

    /**
     * Enforce SENSITIVE_TABLES for one table, mutating $query in place with
     * a forced self-scope filter when that's the applicable case.
     *
     * @return array{error: string}|null null if the query may proceed (as-is
     *   or with a self-scope filter now applied to it), an error array if it
     *   must be refused outright.
     */
    public static function authorizeQuery(Employee $employee, string $table, Builder $query): ?array
    {
        $rule = self::SENSITIVE_TABLES[$table] ?? null;

        if (!$rule) {
            return null;
        }

        if ($employee->hasMenuPermission($rule['permission'])) {
            return null;
        }

        if ($rule['self_permission'] && $employee->hasMenuPermission($rule['self_permission'])) {
            $query->where($rule['self_field'], $employee->employee_id);

            return null;
        }

        return [
            'error' => "The current user doesn't have permission to view {$table} data.",
        ];
    }

    /**
     * Strip secret-shaped columns from a row (keyed array) before it's
     * returned to the model.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function stripSecrets(array $row): array
    {
        foreach (array_keys($row) as $column) {
            $lower = strtolower($column);
            foreach (self::SECRET_COLUMN_NEEDLES as $needle) {
                if (str_contains($lower, $needle)) {
                    unset($row[$column]);
                    break;
                }
            }
        }

        return $row;
    }

    /**
     * Ticket yang di-hide (Ticket::is_hidden - lihat tombol Hide/Unhide di
     * ticket/show.blade.php, permission ticket.hide) TIDAK PERNAH boleh
     * terhitung lewat query_data/aggregate_data, dan begitu juga SELURUH
     * data yang menempel padanya (SLA, mandays, attachment, message, dst) -
     * bukan cuma baris ticket itu sendiri. Dua kasus:
     *
     *   - $table === 'ticket' sendiri → whereNull('is_hidden') + whereNull('deleted_at') langsung
     *     (tiket yang dihapus/soft delete diperlakukan sama seperti yang di-hide).
     *   - tabel lain yang punya FOREIGN KEY sungguhan ke ticket.ticket_id
     *     (lihat ticketForeignKeyColumn() - 24 tabel per audit skema saat
     *     ini: ticket_message, ticket_sla, timesheets, dst) → buang baris
     *     yang ticket_id-nya menunjuk ke ticket yang sedang di-hide.
     *
     * Sengaja dibatasi ke kolom yang BENAR-BENAR constrained FK ke ticket
     * (bukan "tabel mana pun yang punya kolom bernama ticket_id") - dua
     * tabel di skema ini (notifications, ticket_reads) punya kolom
     * ticket_id tanpa FK constraint, jadi maknanya tidak bisa dipastikan
     * sama; lebih aman diam daripada menebak dan salah membuang data yang
     * tidak terkait.
     *
     * Dipanggil terpisah dari authorizeQuery() (bukan digabung) karena
     * gerbang izin per-tabel di atas bisa MENOLAK query sama sekali,
     * sedangkan ini hanya MENYARING baris - keduanya independen dan caller
     * (QueryDataTool/AggregateDataTool) memanggil dua-duanya.
     */
    public static function excludeHiddenTickets(string $table, Builder $query): void
    {
        if ('ticket' === $table) {
            $query->whereNull('is_hidden')->whereNull('deleted_at');

            return;
        }

        $column = self::ticketForeignKeyColumn($table);
        if (!$column) {
            return;
        }

        // whereNull($column) OR whereNotIn(...) - bukan whereNotIn() polos:
        // kolom FK ini nullable di beberapa tabel (mis. staging_tickets.ticket_id
        // sebelum di-approve), dan "NULL NOT IN (subquery)" di SQL adalah
        // UNKNOWN (bukan true), yang oleh MySQL diperlakukan sebagai false -
        // baris ber-ticket_id NULL akan ikut terbuang meski sama sekali tidak
        // menempel ke ticket manapun, apalagi ke yang di-hide.
        $query->where(function ($q) use ($column) {
            $q->whereNull($column)
                ->orWhereNotIn($column, function ($sub) {
                    $sub->select('ticket_id')->from('ticket')->where(function ($t) {
                        $t->whereNotNull('is_hidden')->orWhereNotNull('deleted_at');
                    });
                });
        });
    }

    /**
     * Kolom di $table yang FK-nya menunjuk ke ticket.ticket_id, kalau ada -
     * dibaca dari information_schema (bukan daftar statis digenggam tangan)
     * supaya tabel baru yang menambahkan FK ke ticket di migrasi nanti
     * otomatis ikut tersaring tanpa perlu ingat memperbarui berkas ini.
     * Di-cache per REQUEST (static, bukan Cache facade) - cukup untuk
     * menghindari query information_schema berulang dalam satu giliran
     * tool-loop yang bisa memanggil query_data/aggregate_data berkali-kali.
     */
    private static function ticketForeignKeyColumn(string $table): ?string
    {
        static $map = null;

        if (null === $map) {
            $map = [];
            foreach (DB::select(
                "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE "
                . "WHERE REFERENCED_TABLE_NAME = 'ticket' AND TABLE_SCHEMA = DATABASE()"
            ) as $row) {
                $map[$row->TABLE_NAME] = $row->COLUMN_NAME;
            }
        }

        return $map[$table] ?? null;
    }
}
