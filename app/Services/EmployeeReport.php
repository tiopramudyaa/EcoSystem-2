<?php

namespace App\Services;

use App\Services\HrProfile\EmploymentStatus;
use App\Support\EmployeeDirectoryEmployment;
use App\Support\OrangeHrmDirectory;
use App\Support\Offboarding\OffboardingSettlementRules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeReport
{
    public const MENU = 'general.employee-report';
    public const EXPORT = 'general.employee-report.export';
    public const BASIC = 'employee.section.basic_data.view';
    public const ADDRESS = 'employee.section.address.view';
    public const IDENTIFICATION = 'employee.section.identification.view';
    public const BANK = 'employee.section.bank.view';
    public const PROFILE = 'employee.section.hr_profile.view';
    public const OFFBOARDING = 'general.offboarding.list';

    public const SCOPES = ['current' => 'Current Employee', 'past' => 'Past Employee', 'all' => 'Keduanya'];

    private const COLUMNS = [
        'number' => ['No', self::BASIC],
        'scope' => ['Status', self::BASIC],
        'eci' => ['ID Karyawan', self::BASIC],
        'name' => ['Nama Lengkap', self::BASIC],
        'ktp' => ['NIK / KTP', self::IDENTIFICATION],
        'gender' => ['Gender', self::BASIC],
        'birth' => ['Tempat, Tanggal Lahir', self::BASIC],
        'joined' => ['Tanggal Bergabung', self::BASIC],
        'departed' => ['Tanggal Efektif Keluar', self::BASIC],
        'departure_reason' => ['Alasan Keluar', self::OFFBOARDING],
        'employment_status' => ['Status Kepegawaian', self::PROFILE],
        'organization' => ['Divisi / Departemen', self::BASIC],
        'position' => ['Posisi', self::BASIC],
        'location' => ['Home Base', self::BASIC],
        'phone' => ['No. HP', self::ADDRESS],
        'work_email' => ['Email Kerja', self::ADDRESS],
        'personal_email' => ['Email Pribadi', self::ADDRESS],
        'bpjs_employment' => ['BPJS Ketenagakerjaan', self::IDENTIFICATION],
        'bpjs_health' => ['BPJS Kesehatan', self::IDENTIFICATION],
        'account_number' => ['No. Rekening', self::BANK],
        'address' => ['Alamat', self::ADDRESS],
    ];

    private const IDENTIFIERS = [
        'ktp' => 'KTP',
        'bpjs_employment' => 'BPJS_KETENAGAKERJAAN',
        'bpjs_health' => 'BPJS_KESEHATAN',
    ];

    public function headings(array $permissions): array
    {
        return array_map(
            fn ($column) => $column[0],
            array_filter(self::COLUMNS, fn ($column) => $permissions[$column[1]] ?? false),
        );
    }

    public function options(): array
    {
        $query = $this->employees();
        if (OrangeHrmDirectory::enabled()) {
            EmployeeDirectoryEmployment::apply($query, 'all');
        }
        $people = $query->get(['b.home_base', 'b.position', 'b.division', 'b.department']);
        $uniqueOptions = fn ($field) => $people->pluck($field)->map(fn ($value) => $this->clean($value))
            ->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        $organizations = [];
        foreach (['division' => 'Divisi', 'department' => 'Departemen'] as $field => $label) {
            $counts = $people->countBy(fn ($person) => $this->clean($person->{$field}));
            $organizations[$label] = array_map(fn ($name) => [
                'key' => "$field:$name",
                'name' => $name,
                'count' => $counts[$name],
            ], $uniqueOptions($field));
        }

        return [
            'locations' => $uniqueOptions('home_base'),
            'positions' => $uniqueOptions('position'),
            'organizations' => $organizations,
        ];
    }

    public function rows(array $filters, array $permissions, bool $includeEmployeeDetails = false): Collection
    {
        $today = now()->toDateString();
        $query = $this->employees()->select([
            'e.eci', 'b.first_name', 'b.last_name', 'b.nick_name', 'b.gender', 'b.birth_place', 'b.birth_date',
            'b.since_date', 'b.division', 'b.department', 'b.position', 'b.home_base',
        ]);
        if ($includeEmployeeDetails) {
            $query->addSelect('e.employee_id', 'b.employee_type');
        }
        $hasDeparture = EmployeeDirectoryEmployment::apply($query, $filters['scope'], selectExitDate: true, includeReason: $permissions[self::OFFBOARDING]);
        $query->selectRaw($hasDeparture ? 'departure.id IS NOT NULL AS has_departed' : '0 AS has_departed');
        if ($hasDeparture && $permissions[self::OFFBOARDING]) {
            $query->addSelect('departure.reason_code', 'departure.offboarding_type');
        }

        $searchable = ['e.eci', 'b.first_name', 'b.last_name', 'b.nick_name', 'b.position', 'b.division', 'b.department', 'b.home_base'];
        if ($permissions[self::ADDRESS]) {
            $address = DB::table('employee_address as ac')
                ->whereColumn('ac.employee_id', 'e.employee_id')
                ->orderByRaw('CASE WHEN ac.valid_to IS NULL OR ac.valid_to >= ? THEN CASE WHEN ac.is_primary = 1 THEN 0 ELSE 1 END ELSE 2 END', [$today]);
            $this->joinLatest($query, 'employee_address', 'contact', 'address_id', $address, $today);
            $query->addSelect([
                'contact.cell_phone_country', 'contact.cell_phone', 'contact.email_work', 'contact.email_personal',
                'contact.street', 'contact.house_number', 'contact.rural_urban_village', 'contact.district',
                'contact.city', 'contact.region', 'contact.postal_code', 'contact.country',
            ]);
            array_push($searchable, 'contact.cell_phone', 'contact.email_work', 'contact.email_personal');
        }
        if ($permissions[self::IDENTIFICATION]) {
            foreach (self::IDENTIFIERS as $alias => $type) {
                $identity = DB::table('employee_identification as ac')
                    ->whereColumn('ac.employee_id', 'e.employee_id')
                    ->where('ac.identification_type', $type)
                    ->whereRaw("TRIM(COALESCE(ac.identification_number, '')) <> ''")
                    ->orderByRaw('CASE WHEN ac.valid_to IS NULL OR ac.valid_to >= ? THEN 0 ELSE 1 END', [$today])
                    ->orderByDesc('ac.entry_date');
                $this->joinLatest($query, 'employee_identification', $alias, 'identification_id', $identity, $today);
                $query->addSelect("$alias.identification_number as $alias");
            }
            $searchable[] = 'ktp.identification_number';
        }
        if ($permissions[self::BANK]) {
            $banks = DB::table('employee_bank as ac')
                ->whereColumn('ac.employee_id', 'e.employee_id')
                ->whereRaw("TRIM(COALESCE(ac.account_number, '')) <> ''")
                ->orderByRaw('CASE WHEN ac.valid_to IS NULL OR ac.valid_to >= ? THEN 0 ELSE 1 END', [$today]);
            $this->joinLatest($query, 'employee_bank', 'bank', 'bank_id', $banks, $today);
            $query->addSelect('bank.account_number');
        }
        if ($permissions[self::PROFILE]) {
            $query->leftJoin('employee_hr_profile as profile', 'profile.employee_id', '=', 'e.employee_id')
                ->addSelect('profile.employment_status');
        }

        $this->applyFilters($query, $filters, $searchable, $hasDeparture);
        $dateOrder = $hasDeparture ? 'COALESCE(departure.effective_date, b.since_date)' : 'b.since_date';

        return $query->orderByRaw("$dateOrder DESC")->orderBy('e.eci')->orderBy('e.employee_id')->get()
            ->map(fn ($record, $index) => $this->format($record, $index + 1, $permissions) + ($includeEmployeeDetails ? [
                'employee_id' => (int) $record->employee_id,
                'employee_type' => $record->employee_type,
            ] : []));
    }

    private function employees(): Builder
    {
        $query = DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id');
        if (OrangeHrmDirectory::enabled()) {
            return $query;
        }

        return $query->whereRaw("UPPER(TRIM(COALESCE(b.employee_type, ''))) <> 'EXTERNAL'")
            ->whereRaw("UPPER(TRIM(COALESCE(b.employee_group, ''))) NOT IN ('EXTERNAL', 'INTERNSHIP')")
            ->whereRaw("LOWER(TRIM(COALESCE(b.employee_subgroup, ''))) <> 'system'")
            ->whereRaw("LOWER(TRIM(COALESCE(b.position, ''))) NOT IN ('intern', 'internship', 'magang', 'superadmin')");
    }

    private function joinLatest(Builder $query, string $table, string $alias, string $key, Builder $candidates, string $today): void
    {
        $candidates->select("ac.$key")
            ->where(fn ($dates) => $dates->whereNull('ac.valid_from')->orWhere('ac.valid_from', '<=', $today))
            ->orderByDesc('ac.valid_from')->orderByDesc("ac.$key")->limit(1);
        $query->leftJoin("$table as $alias", fn ($join) => $join->where("$alias.$key", '=', $candidates));
    }

    private function applyFilters(Builder $query, array $filters, array $searchable, bool $hasDeparture): void
    {
        foreach (['location' => 'home_base', 'position_filter' => 'position'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->whereRaw("TRIM(b.$column) = ?", [$filters[$key]]);
            }
        }

        if (!empty($filters['subunit'])) {
            $selection = [];
            foreach ($filters['subunit'] as $value) {
                [$kind, $name] = explode(':', $value, 2);
                $selection[$kind][] = $name;
            }
            $query->where(function ($organizations) use ($selection) {
                foreach (['division', 'department'] as $kind) {
                    if (isset($selection[$kind])) {
                        $organizations->orWhereIn(DB::raw("TRIM(b.$kind)"), $selection[$kind]);
                    }
                }
            });
        }

        foreach (preg_split('/\s+/u', $filters['search'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
            $like = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($search) use ($searchable, $like) {
                foreach ($searchable as $field) {
                    $search->orWhereRaw("LOWER($field) LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }

        if (isset($filters['month'])) {
            $month = \DateTimeImmutable::createFromFormat('!Y-m', $filters['month']);
            $query->whereBetween('b.since_date', [$month->format('Y-m-d'), $month->modify('last day of this month')->format('Y-m-d')]);
        }
        foreach (['start_date' => '>=', 'end_date' => '<=', 'period_end' => '<='] as $key => $operator) {
            if (isset($filters[$key])) {
                $query->where('b.since_date', '>=', '1000-01-01')->where('b.since_date', $operator, $filters[$key]);
            }
        }
        if ($hasDeparture && isset($filters['period_start'])) {
            $query->where(fn ($period) => $period->whereNull('departure.effective_date')
                ->orWhere('departure.effective_date', '<', '1000-01-01')
                ->orWhere('departure.effective_date', '>=', $filters['period_start']));
        }
    }

    private function format(object $record, int $number, array $permissions): array
    {
        $gender = match (mb_strtolower($this->clean($record->gender))) {
            '1', 'male', 'm', 'l', 'laki-laki', 'laki laki', 'pria' => 'Pria',
            '2', 'female', 'f', 'p', 'perempuan', 'wanita' => 'Wanita',
            default => $this->clean($record->gender),
        };
        $part = fn ($value) => $this->clean($value);
        $combine = fn (array $items, string $separator) => implode($separator, array_filter(array_map($part, $items), 'strlen'));
        $type = $record->offboarding_type ?? '';
        $reason = $record->reason_code ?? '';
        $phone = $this->clean($record->cell_phone ?? '');
        if ($phone !== '' && !str_starts_with($phone, '+') && !str_starts_with($phone, '0')) {
            $phone = $combine([$record->cell_phone_country ?? '', $phone], ' ');
        }

        $row = [
            'number' => $number,
            'scope' => $record->has_departed ? 'Past' : 'Current',
            'eci' => $record->eci,
            'name' => $combine([$record->first_name, $record->last_name], ' ') ?: $record->nick_name,
            'ktp' => $record->ktp ?? null,
            'gender' => $gender,
            'birth' => $combine([$record->birth_place, $this->date($record->birth_date)], ', '),
            'joined' => $this->date($record->since_date),
            'departed' => $this->date($record->exit_effective_date),
            'departure_reason' => OffboardingSettlementRules::TERMINATION_REASONS[$reason] ?? OffboardingSettlementRules::TYPES[$type] ?? $reason,
            'employment_status' => EmploymentStatus::label($record->employment_status ?? null),
            'organization' => $combine([$record->division, $record->department], ' / '),
            'position' => $record->position,
            'location' => $record->home_base,
            'phone' => $phone,
            'work_email' => $record->email_work ?? null,
            'personal_email' => $record->email_personal ?? null,
            'bpjs_employment' => $record->bpjs_employment ?? null,
            'bpjs_health' => $record->bpjs_health ?? null,
            'account_number' => $record->account_number ?? null,
            'address' => $combine([
                $combine([$record->street ?? '', $record->house_number ?? ''], ' '),
                $record->rural_urban_village ?? '', $record->district ?? '', $record->city ?? '', $record->region ?? '',
                $record->postal_code ?? '', $record->country ?? '',
            ], ', '),
        ];

        return array_intersect_key(array_map(fn ($value) => $this->clean($value) === '' ? '—' : $this->clean($value), $row), $this->headings($permissions));
    }

    private function clean(mixed $value): string
    {
        return trim((string) $value);
    }

    private function date(?string $date): string
    {
        return $date !== null && $date >= '1000-01-01' ? $date : '';
    }
}
