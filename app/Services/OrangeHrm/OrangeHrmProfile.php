<?php

namespace App\Services\OrangeHrm;

use Illuminate\Support\Arr;

final class OrangeHrmProfile
{
    public const SECTIONS = [
        'personal' => ['Personal and job data', 'basic_data'],
        'contact' => ['Addresses and contacts', 'address'],
        'emergency' => ['Emergency contacts', 'hr_profile'],
        'dependents' => ['Dependents', 'family'],
        'education' => ['Education', 'education'],
        'qualifications' => ['Skills, languages and licenses', 'qualification'],
        'experience' => ['Work experience and memberships', 'qualification'],
        'immigration' => ['Immigration and identification', 'identification'],
        'contracts' => ['Source contract history', 'contract'],
        'compensation' => ['Source compensation history', 'salary'],
        'bank' => ['Direct deposit information', 'bank'],
        'tax' => ['Source tax information', 'compensation'],
        'termination_history' => ['Termination history', 'offboarding'],
        'attachments' => ['Attachments', 'attachment'],
        'attachment_references' => ['Document references', 'attachment'],
        'photos' => ['Source profile photo', 'hr_profile'],
        'custom' => ['Other source fields', 'hr_profile'],
        'insurance' => ['Source insurance and health information', 'identification', 'hr_profile'],
    ];

    public function prepare(array $tables): array
    {
        $by = fn (string $table, string $key = 'emp_number') => collect($tables[$table])->groupBy($key);
        $refs = fn (string $table, string $key = 'id') => collect($tables[$table])->keyBy($key);
        $people = $refs('employee', 'emp_number');
        $terminations = $refs('terminations');
        $reasons = $refs('termination_reasons');
        $subunits = $refs('subunits');
        $locations = $refs('location_names');
        $reportingMethods = $refs('reporting_methods');
        $jobTitles = $refs('job_titles');
        $status = $refs('employment_statuses');
        $nationality = $refs('nationalities');
        $category = $refs('job_categories');
        $shifts = $refs('shift_names');
        $reporting = $by('reporting', 'erep_sub_emp_number');
        $employeeLocations = $by('locations');
        $employeeShifts = $by('work_shifts');
        $history = $by('terminations');
        $bank = $by('direct_debit', 'salary_id');
        $emergency = $by('emergency_contacts');
        $spec = [
            'dependents' => ['dependents'],
            'education' => ['education', 'education_levels', 'education_id'],
            'skills' => ['qualifications', 'skill_names', 'skill_id'],
            'languages' => ['qualifications', 'language_names', 'lang_id'],
            'licenses' => ['qualifications', 'license_names', 'license_id'],
            'work_experience' => ['experience'],
            'memberships' => ['experience', 'membership_names', 'membship_code'],
            'immigration' => ['immigration'],
            'contracts' => ['contracts'],
            'salary' => ['compensation'],
            'tax' => ['tax'],
        ];

        $profiles = [];
        foreach ($people as $number => $person) {
            if ($person['purged_at'] !== null) {
                continue;
            }

            $exit = $terminations->get($person['termination_id']);
            if ($person['termination_id'] !== null
                && ($exit === null || (int) $exit['emp_number'] !== (int) $number || self::date($exit['termination_date']) === null)) {
                throw new \RuntimeException('The OrangeHRM snapshot has an invalid termination reference.');
            }
            $unit = $subunits->get($person['work_station']);
            $parents = $unit ? $subunits->filter(fn ($ancestor) =>
                $ancestor['lft'] < $unit['lft'] && $ancestor['rgt'] > $unit['rgt'] && $ancestor['level'] > 0)->sortBy('lft')->values() : collect();
            $sites = $employeeLocations->get($number, collect())->sortBy('location_id')
                ->map(fn ($link) => Arr::only($locations->get($link['location_id'], []), ['id', 'name', 'country_code', 'city']))->values();
            $supervisors = $reporting->get($number, collect())->sortBy([
                ['erep_reporting_mode', 'asc'], ['erep_sup_emp_number', 'asc'],
            ])->map(function ($link) use ($people, $reportingMethods) {
                $supervisor = $people->get($link['erep_sup_emp_number'], []);
                return $link + [
                    'method' => $reportingMethods->get($link['erep_reporting_mode'])['name'] ?? null,
                    'supervisor_eci' => $supervisor['employee_id'] ?? null,
                    'supervisor_name' => trim(implode(' ', [$supervisor['emp_firstname'] ?? '', $supervisor['emp_middle_name'] ?? '', $supervisor['emp_lastname'] ?? ''])),
                ];
            })->values();

            $profile = [
                'personal' => [
                    'profile' => Arr::except($person, array_merge(
                        ['emp_ssn_num', 'emp_sin_num', 'emp_other_id', 'emp_dri_lice_num', 'emp_dri_lice_exp_date', 'purged_at'],
                        array_map(fn ($n) => 'custom'.$n, range(1, 10)),
                        array_filter(array_keys($person), fn ($key) => preg_match('/street|telephone|email|mobile|^(city|coun|provin)_code$|zipcode/', $key)),
                    )),
                    'job_title' => $jobTitles->get($person['job_title_code'])['job_title'] ?? null,
                    'employment_status' => $status->get($person['emp_status'])['name'] ?? null,
                    'nationality' => $nationality->get($person['nation_code'])['name'] ?? null,
                    'job_category' => $category->get($person['eeo_cat_code'])['name'] ?? null,
                    'department' => $unit['name'] ?? null,
                    'division' => $parents->first()['name'] ?? null,
                    'locations' => $sites->all(),
                    'supervisors' => $supervisors->all(),
                    'shifts' => $employeeShifts->get($number, collect())->map(fn ($link) => $shifts->get($link['work_shift_id']) ?? $link)->values()->all(),
                ],
                'contact' => Arr::only($person, array_filter(array_keys($person), fn ($key) => preg_match('/street|telephone|email|mobile|^(city|coun|provin)_code$|zipcode/', $key))),
                'emergency' => $emergency->get($number, collect())->sortBy('eec_seqno')->values()->all(),
                'termination_history' => $history->get($number, collect())->sortBy('id')->map(fn ($row) => $row + [
                    'reason' => $reasons->get($row['reason_id'])['name'] ?? null,
                    'current' => (int) $row['id'] === (int) $person['termination_id'],
                ])->values()->all(),
                'immigration' => ['additional_identifiers' => Arr::only($person, ['emp_ssn_num', 'emp_sin_num', 'emp_other_id', 'emp_dri_lice_num', 'emp_dri_lice_exp_date'])],
            ];

            foreach ($tables['custom_fields'] as $field) {
                $value = $person['custom'.$field['field_num']] ?? null;
                if (filled($value)) {
                    $section = match ((int) $field['field_num']) {
                        1 => 'emergency', 2, 3, 7 => 'immigration', 4 => 'personal',
                        5 => 'contact', 6 => 'bank', 8 => 'insurance', 9 => 'attachments', 10 => 'tax',
                        default => 'custom',
                    };
                    // Source Drive references are text. Download links come only from staged private files.
                    $section = $section === 'attachments' ? 'attachment_references' : $section;
                    $profile[$section]['custom'][$field['name']] = $value;
                    if ($section === 'immigration') {
                        $profile[$section]['custom_values'][(int) $field['field_num']] = trim((string) $value);
                    }
                }
            }

            $profiles[$number] = [
                'person' => $person,
                'sections' => $profile,
                'supervisor' => $supervisors->first()['erep_sup_emp_number'] ?? null,
                'termination' => $exit,
                'reason' => $reasons->get($exit['reason_id'] ?? null)['name'] ?? null,
            ];
        }

        foreach ($spec as $table => $definition) {
            [$target, $reference, $foreignKey] = $definition + [1 => null, 2 => null];
            $labels = $reference ? $refs($reference) : collect();
            foreach ($tables[$table] as $row) {
                $number = $row['emp_number'];
                if (!isset($profiles[$number])) {
                    continue;
                }
                if ($foreignKey !== null) {
                    $row['name'] = $labels->get($row[$foreignKey])['name'] ?? null;
                }
                $profiles[$number]['sections'][$target][$table][] = $row;
                if ($table === 'salary') {
                    foreach ($bank->get($row['id'], collect()) as $deposit) {
                        $profiles[$number]['sections']['bank']['direct_deposit'][] = $deposit;
                    }
                }
            }
        }

        return $profiles;
    }

    public static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    public static function text(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
