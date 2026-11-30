<?php

namespace App\Services\OrangeHrm;

use Illuminate\Support\Facades\DB;

final class OrangeHrmNativeRecords
{
    private const SECTIONS = [
        'family' => ['employee_family', 'family_id'],
        'education' => ['employee_education', 'education_id'],
        'identification' => ['employee_identification', 'identification_id'],
    ];

    public function sync(int $employeeId, array $sections): bool
    {
        $desired = $this->records($sections);
        $previous = DB::table('orangehrm_native_records')->where('employee_id', $employeeId)->get()->groupBy('section');
        $changed = false;

        foreach (self::SECTIONS as $section => [$table, $primary]) {
            $keys = $previous->get($section, collect())->keyBy('source_key');
            foreach ($desired[$section] ?? [] as $sourceKey => $values) {
                $link = $keys->get($sourceKey);
                $records = DB::table($table)->where('employee_id', $employeeId);
                $existing = $link ? (clone $records)->where($primary, $link->record_id)->first() : null;
                if ($section === 'identification') {
                    $owner = DB::table($table)->where('identification_type', $values['identification_type'])
                        ->where('identification_number', $values['identification_number'])->first();
                    if ($owner && (int) $owner->employee_id !== $employeeId) {
                        // Keep conflicting identifiers in the restricted source profile for reconciliation.
                        if ($link) {
                            unset($desired[$section][$sourceKey]);
                        }
                        continue;
                    }
                    $existing ??= $owner;
                } else {
                    $existing ??= (clone $records)->where($values)->first();
                }

                $id = $existing?->{$primary};
                if ($id === null) {
                    $id = DB::table($table)->insertGetId($values + [
                        'employee_id' => $employeeId, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $changed = true;
                } else {
                    foreach ($values as $field => $value) {
                        if (($existing->{$field} === null) !== ($value === null) || (string) $existing->{$field} !== (string) $value) {
                            $records->where($primary, $id)->update($values + ['updated_at' => now()]);
                            $changed = true;
                            break;
                        }
                    }
                }

                if (!$link || (int) $link->record_id !== (int) $id) {
                    DB::table('orangehrm_native_records')->updateOrInsert([
                        'employee_id' => $employeeId, 'section' => $section, 'source_key' => $sourceKey,
                    ], ['record_id' => $id]);
                    $changed = true;
                }
            }

            foreach ($keys->except(array_keys($desired[$section] ?? [])) as $link) {
                DB::table('orangehrm_native_records')->where([
                    'employee_id' => $employeeId, 'section' => $section, 'source_key' => $link->source_key,
                ])->delete();
                // Records already used elsewhere in HCM are kept as history.
                $changed = true;
            }
        }

        return $changed;
    }

    private function records(array $sections): array
    {
        $records = [];
        foreach ($sections['dependents']['dependents'] ?? [] as $row) {
            $name = OrangeHrmProfile::text($row['ed_name']);
            if ($name !== null) {
                $records['family']['dependent:'.$row['ed_seqno']] = [
                    'name' => $name,
                    'relation' => OrangeHrmProfile::text($row['ed_relationship']) ?: (OrangeHrmProfile::text($row['ed_relationship_type']) ?? 'Other'),
                    'birth_date' => OrangeHrmProfile::date($row['ed_date_of_birth']),
                ];
            }
        }
        foreach ($sections['education']['education'] ?? [] as $row) {
            $startDate = OrangeHrmProfile::date($row['start_date']);
            $endDate = OrangeHrmProfile::date($row['end_date']);
            $year = preg_match('/^\d{4}$/D', (string) $row['year']) ? (int) $row['year'] : null;
            $records['education']['education:'.$row['id']] = [
                'education_type' => OrangeHrmProfile::text($row['name'] ?? null),
                'institute_place' => OrangeHrmProfile::text($row['institute']),
                'branch_of_study' => OrangeHrmProfile::text($row['major']),
                'start_year' => $startDate ? (int) substr($startDate, 0, 4) : null,
                'graduation_year' => $endDate ? (int) substr($endDate, 0, 4) : $year,
            ];
        }
        foreach ($sections['immigration']['immigration'] ?? [] as $row) {
            $number = OrangeHrmProfile::text($row['ep_passport_num']);
            if ($number !== null) {
                $records['identification']['immigration:'.$row['ep_seqno']] = [
                    'identification_type' => strcasecmp((string) $row['ep_passport_type_flg'], 'visa') === 0 ? 'VISA' : 'PASPOR',
                    'identification_number' => $number,
                    'valid_from' => OrangeHrmProfile::date($row['ep_passportissueddate']),
                    'valid_to' => OrangeHrmProfile::date($row['ep_passportexpiredate']),
                ];
            }
        }

        foreach (['2' => ['KTP', 16], '3' => ['KK', 16], '7' => ['BPJS_KETENAGAKERJAAN', null]] as $field => [$type, $length]) {
            $number = $sections['immigration']['custom_values'][$field] ?? null;
            if (is_string($number) && ctype_digit($number) && ($length === null || strlen($number) === $length)) {
                $records['identification']['custom:'.$field] = ['identification_type' => $type, 'identification_number' => $number];
            }
        }

        return $records;
    }
}
