<?php

namespace App\Exports;

use App\Models\Customer;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Export Master Business Partner, satu sheet per kelompok data.
 *
 * Kolom diidentifikasi sebagai "Sheet: Kolom" (dipakai pop-up export dan template).
 * Sheet tanpa kolom terpilih tidak dibuat. Sheet selain `Business Partner` selalu
 * diawali Customer Code dan Company Name supaya barisnya bisa dicocokkan.
 * Kolom milik satu tab detail hanya boleh diekspor oleh role yang boleh melihat
 * tab itu (customer.section.{key}.view). Credential tidak pernah diekspor.
 */
class BusinessPartnerExport implements WithMultipleSheets
{
    private const MAIN = 'Business Partner';

    /** Sheet tambahan => [key section, relasi Customer]. */
    private const RELATED = [
        'Address'        => ['address', 'addresses'],
        'Contact'        => ['contact', 'contacts'],
        'Identification' => ['identification', 'identifications'],
        'Bank Account'   => ['bank', 'banks'],
    ];

    /**
     * @param Collection<int, Customer> $partners Sudah terfilter dan terurut.
     * @param string[] $columns Nama "Sheet: Kolom" yang boleh dan dipilih.
     */
    public function __construct(private Collection $partners, private array $columns)
    {
    }

    /** @return string[] Key section yang boleh dilihat karyawan ini. */
    public static function allowedSections(?Employee $viewer): array
    {
        $keys = ['basic_data', ...array_column(self::RELATED, 0)];

        return array_values(array_filter(
            $keys,
            fn (string $key) => (bool) $viewer?->canAccessMenu("customer.section.{$key}.view")
        ));
    }

    /**
     * @param  string[]|null $sections null = semua kolom (tanpa pembatasan izin).
     * @return string[]
     */
    public static function catalog(?array $sections = null): array
    {
        $out = [];
        foreach (self::definitions() as $sheet => $columns) {
            foreach ($columns as $header => [$section]) {
                if ($sections === null || $section === null || in_array($section, $sections, true)) {
                    $out[] = "{$sheet}: {$header}";
                }
            }
        }

        return $out;
    }

    public function sheets(): array
    {
        $picked = [];
        foreach (self::definitions() as $sheet => $columns) {
            foreach ($columns as $header => [, $value]) {
                if (in_array("{$sheet}: {$header}", $this->columns, true)) {
                    $picked[$sheet][$header] = $value;
                }
            }
        }

        $this->loadRelations(array_keys($picked));

        $sheets = [];
        foreach ($picked as $sheet => $columns) {
            $getters = array_values($columns);
            $headers = array_keys($columns);
            $rows    = [];

            if ($sheet === self::MAIN) {
                foreach ($this->partners as $partner) {
                    $rows[] = array_map(fn ($value) => $value($partner), $getters);
                }
            } else {
                $relation = self::RELATED[$sheet][1];
                foreach ($this->partners as $partner) {
                    foreach ($partner->{$relation} as $record) {
                        $rows[] = [
                            $partner->customer_code,
                            $partner->basicData?->name_1,
                            ...array_map(fn ($value) => $value($record), $getters),
                        ];
                    }
                }
                $headers = ['Customer Code', 'Company Name', ...$headers];
            }

            $sheets[] = new BusinessPartnerSheet($sheet, $headers, $rows);
        }

        return $sheets;
    }

    /** Muat sekaligus hanya relasi yang benar-benar ditulis. */
    private function loadRelations(array $sheets): void
    {
        $relations = ['basicData'];
        foreach ($sheets as $sheet) {
            if ($sheet === self::MAIN) {
                array_push($relations, 'parentCustomer.basicData', 'addresses');
            } else {
                $relations[] = self::RELATED[$sheet][1];
            }
        }

        $this->partners->loadMissing($relations);

        if (in_array(self::MAIN, $sheets, true)) {
            $this->attachAccountExecutiveNames();
        }
    }

    /** `ec_account_executive` menyimpan ECI; tulis namanya seperti di layar. */
    private function attachAccountExecutiveNames(): void
    {
        $ecis = $this->partners->map(fn ($p) => $p->basicData?->ec_account_executive)->filter()->unique()->values();

        $names = $ecis->isEmpty() ? collect() : Employee::with('basicData')
            ->whereIn('eci', $ecis)
            ->get()
            ->mapWithKeys(fn ($e) => [$e->eci => $e->basicData->full_name ?? $e->eci]);

        foreach ($this->partners as $partner) {
            $eci = $partner->basicData?->ec_account_executive;
            $partner->setAttribute('account_executive_name', $eci ? ($names[$eci] ?? $eci) : null);
        }
    }

    /**
     * Sheet => header => [key section atau null (tampil di tabel list), pengambil nilai].
     *
     * @return array<string, array<string, array{0: ?string, 1: callable}>>
     */
    private static function definitions(): array
    {
        $basic = fn (string $field) => fn ($c) => $c->basicData?->{$field};

        // Alamat utama: bertipe Home/Primary, kalau tidak ada pakai yang pertama dibuat.
        $address = fn (string $field) => function ($c) use ($field) {
            $all = $c->addresses->sortBy('address_id');
            $main = $all->first(fn ($a) => in_array($a->address_type, ['Home', 'Primary'], true)) ?? $all->first();

            return $main?->{$field};
        };

        // Kolom sheet tambahan: [section, getter] dengan section milik sheet-nya.
        $related = function (string $section, array $fields, array $dates): array {
            $out = [];
            foreach ($fields as $header => $field) {
                $out[$header] = [$section, in_array($field, $dates, true)
                    ? fn ($r) => $r->{$field}?->format('Y-m-d')
                    : fn ($r) => $r->{$field}];
            }

            return $out;
        };
        $dates = ['entry_date', 'valid_from', 'valid_to'];

        return [
            self::MAIN => [
                'Customer Code'     => [null, fn ($c) => $c->customer_code],
                'Type'              => [null, fn ($c) => $c->type ?? Customer::TYPE_CUSTOMER],
                'Company Name'      => [null, $basic('name_1')],
                'Email'             => [null, fn ($c) => $c->email],
                'Customer Group'    => [null, $basic('customer_group')],
                'Customer Category' => [null, $basic('customer_category')],
                'Industry Sector'   => [null, $basic('industry_sector')],
                'Status'            => [null, fn ($c) => $c->basicData?->deletion_flag
                    ? 'Flagged for Deletion'
                    : ($c->basicData?->block ? 'Blocked' : 'Active')],
                'Parent Code'       => [null, fn ($c) => $c->parentCustomer?->customer_code],
                'Parent Name'       => [null, fn ($c) => $c->parentCustomer?->basicData?->name_1],

                'Title'                 => ['basic_data', $basic('title')],
                'Company Name 2'        => ['basic_data', $basic('name_2')],
                'Search Term 1'         => ['basic_data', $basic('search_term_1')],
                'Search Term 2'         => ['basic_data', $basic('search_term_2')],
                'External Number'       => ['basic_data', $basic('external_number')],
                'Email Domain'          => ['basic_data', fn ($c) => $c->domain],
                'Credit Limit Type'     => ['basic_data', $basic('credit_limit_type')],
                'EC Account Executive'  => ['basic_data', fn ($c) => $c->account_executive_name],
                'SAP Account Executive' => ['basic_data', $basic('sap_account_executive')],
                'Authorization Group'   => ['basic_data', $basic('authorization_group')],
                'Created At'            => ['basic_data', fn ($c) => $c->created_at?->format('Y-m-d H:i')],

                'Primary Street'       => ['address', $address('street')],
                'Primary City'         => ['address', $address('city')],
                'Primary Region'       => ['address', $address('region')],
                'Primary Country'      => ['address', $address('country')],
                'Primary Postal Code'  => ['address', $address('postal_code')],
                'Primary Full Address' => ['address', $address('full_address')],
            ],
            'Address' => $related('address', [
                'Address Type' => 'address_type', 'Country' => 'country', 'Region' => 'region', 'City' => 'city',
                'District' => 'district', 'Rural / Urban Village' => 'rural_urban_village', 'Street' => 'street',
                'House Number' => 'house_number', 'Building Name' => 'building_name', 'Postal Code' => 'postal_code',
                'Full Address' => 'full_address', 'Language' => 'language',
                'Cell Phone Country' => 'cell_phone_country', 'Cell Phone' => 'cell_phone',
                'Telephone Country' => 'telephone_country', 'Telephone' => 'telephone',
                'Telephone Extension' => 'telephone_extension', 'Fax Country' => 'fax_country', 'Fax' => 'fax',
                'Fax Extension' => 'fax_extension', 'Email' => 'email', 'Website' => 'website',
                'Preferred Communication' => 'preferred_communication',
                'Valid From' => 'valid_from', 'Valid To' => 'valid_to',
            ], $dates),
            'Contact' => $related('contact', [
                'Title' => 'title', 'Full Name' => 'full_name', 'Nick Name' => 'nick_name', 'Position' => 'position',
                'Department' => 'department', 'Language' => 'language', 'Entry Date' => 'entry_date',
                'Valid From' => 'valid_from', 'Valid To' => 'valid_to',
                'Cell Phone Country' => 'cell_phone_country', 'Cell Phone' => 'cell_phone',
                'Telephone Country' => 'telephone_country', 'Telephone' => 'telephone',
                'Telephone Extension' => 'telephone_extension', 'Fax Country' => 'fax_country', 'Fax' => 'fax',
                'Fax Extension' => 'fax_extension', 'Email Personal' => 'email_personal', 'Email Work' => 'email_work',
                'Website' => 'website', 'Preferred Communication' => 'preferred_communication',
            ], $dates),
            'Identification' => $related('identification', [
                'ID Type' => 'identification_type', 'Identification Number' => 'identification_number',
                'Responsible Institution' => 'responsible_institution', 'Country' => 'country', 'Region' => 'region',
                'Valid From' => 'valid_from', 'Valid To' => 'valid_to', 'Entry Date' => 'entry_date',
                'Drive Link' => 'drive_link', 'Verify Link' => 'verify_link',
            ], $dates),
            'Bank Account' => $related('bank', [
                'Bank Name' => 'bank_name', 'Bank Key' => 'bank_key', 'Account Number' => 'account_number',
                'Account Holder' => 'account_holder', 'Valid From' => 'valid_from', 'Valid To' => 'valid_to',
                'Drive Link' => 'drive_link', 'Verify Link' => 'verify_link',
            ], $dates),
        ];
    }
}
