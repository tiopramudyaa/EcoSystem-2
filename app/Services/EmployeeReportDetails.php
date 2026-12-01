<?php

namespace App\Services;

use App\Http\Middleware\CheckEmployeeSectionAccess;
use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EmployeeReportDetails
{
    // Only employee-facing profile data belongs in the workbook. Keep each set of columns tied to its view permission.
    private const SECTIONS = [
        'Basic Data' => ['basic_data', 'employee_basic_data', 'basic_data_id', [
            'title', 'first_name', 'last_name', 'nick_name', 'gender', 'religion', 'marital_status', 'education_level',
            'birth_place', 'birth_date', 'since_date', 'personnel_area', 'personnel_subarea', 'employee_group',
            'employee_subgroup', 'employee_type', 'position', 'division', 'department', 'current_assignment',
            'direct_supervision', 'manager', 'authorization_group', 'home_base', 'block', 'deletion_flag',
        ]],
        'Addresses' => ['address', 'employee_address', 'address_id', [
            'address_type', 'street', 'house_number', 'rural_urban_village', 'district', 'city', 'region', 'postal_code',
            'country', 'email_work', 'email_personal', 'cell_phone_country', 'cell_phone', 'telephone_country', 'telephone',
            'telephone_extension', 'fax_country', 'fax', 'fax_extension', 'language', 'preferred_communication', 'website',
            'is_primary', 'is_verified', 'valid_from', 'valid_to',
        ]],
        'Identification' => ['identification', 'employee_identification', 'identification_id', [
            'identification_type', 'identification_number', 'responsible_institution', 'country', 'region',
            'entry_date', 'valid_from', 'valid_to',
        ]],
        'Family' => ['family', 'employee_family', 'family_id', [
            'name', 'title', 'relation', 'gender', 'religion', 'country', 'birth_place', 'birth_date', 'occupation',
            'is_alive', 'valid_from', 'valid_to',
        ]],
        'Education' => ['education', 'employee_education', 'education_id', [
            'education_type', 'institute_place', 'country', 'degree', 'branch_of_study', 'final_grade', 'start_year',
            'graduation_year', 'duration_of_course', 'unit', 'valid_from', 'valid_to', 'attachment_name',
        ]],
        'Qualifications' => ['qualification', 'employee_qualification', 'qualification_id', [
            'module_id', 'qualification_type', 'language', 'qualification_level', 'first_year', 'certified',
            'dpm', 'dsm', 'valid_from', 'valid_to',
        ]],
        'Contracts' => ['contract', 'employee_contract', 'contract_id', [
            'contract_number', 'contract_name', 'contract_type', 'contract_kind', 'contract_date', 'start_date', 'end_date',
            'signed_date', 'salary', 'salary_components', 'position', 'position_type', 'department', 'work_location',
            'work_volume', 'is_active', 'lifecycle_status', 'sign_stage', 'sign_deadline', 'sign_sent_at',
            'signatory_name', 'signatory_title', 'employee_signed_at', 'approver_name', 'approver_title',
            'approver_signed_at', 'released_at', 'signed_file_name', 'origin', 'imported_at', 'notes',
        ]],
        'Bank' => ['bank', 'employee_bank', 'bank_id', [
            'bank_name', 'bank_key', 'account_holder', 'account_number', 'valid_from', 'valid_to',
        ]],
        'Payments' => ['payment', 'employee_payment', 'payment_id', [
            'amount', 'paid_at', 'payment_method', 'reference_number', 'payment_status', 'valid_to',
        ]],
        'HR Profile' => ['hr_profile', 'employee_hr_profile', 'employee_id', [
            'employment_status', 'grade_id', 'probation_end_date', 'blood_type', 'mother_maiden_name',
            'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone', 'hr_notes', 'locked_at',
        ]],
        'Compensation' => ['compensation', 'employee_hr_profile', 'employee_id', [
            'ptkp_code', 'dependents_count', 'bpjs_health_active', 'bpjs_employment_active',
            'bpjs_dependents_count', 'payroll_activated',
        ]],
        'Salary Components' => ['salary', 'employee_salary_components', 'id', [
            'name', 'kind', 'amount', 'effective_from', 'effective_to', 'is_active', 'taxable', 'bpjs_base',
            'source', 'notes',
        ]],
        'Attachments' => ['attachment', 'employee_attachment', 'attachment_id', [
            'document_type', 'document_title', 'description', 'file_name', 'file_size', 'mime_type', 'uploaded_by', 'created_at',
        ]],
        'Engagement' => ['engagement', 'employee_engagement', 'employee_id', [
            'engagement_scheme', 'vendor_partner', 'client_company', 'assignment_role', 'managed_by', 'start_date', 'end_date',
        ]],
        'Engagement Rates' => ['engagement_rate', 'employee_engagement', 'employee_id', ['rate', 'currency']],
    ];

    private const AMOUNTS = ['amount', 'salary', 'rate'];

    public function sheets(Collection $employees, Employee $actor): array
    {
        $internal = $employees->reject(fn ($employee) => $employee['employee_type'] === 'External')->keyBy('employee_id');
        $external = $employees->filter(fn ($employee) => $employee['employee_type'] === 'External')->keyBy('employee_id');
        $sheets = [];

        foreach (self::SECTIONS as $title => [$section, $table, $order, $fields]) {
            $eligible = $this->eligible($actor, $section, $internal, $external);
            if ($eligible->isEmpty()) {
                continue;
            }

            // A few optional HR sections and fields are absent from older installations.
            $existing = Schema::getColumnListing($table);
            $fields = array_values(array_intersect($fields, $existing));
            if ($fields === [] || !in_array('employee_id', $existing, true)) {
                continue;
            }

            $query = DB::table($table)->whereIntegerInRaw('employee_id', $eligible->keys()->all())->orderBy('employee_id');
            if ($order !== 'employee_id' && in_array($order, $existing, true)) {
                $query->orderBy($order);
            }

            $rows = $query->get(['employee_id', ...$fields])->map(function ($record) use ($eligible, $fields) {
                $employee = $eligible[$record->employee_id];

                return [(string) $employee['eci'], $employee['name'], ...array_map(
                    fn ($field) => $record->{$field} !== null && in_array($field, self::AMOUNTS, true)
                        ? (float) $record->{$field}
                        : ($record->{$field} === null ? null : (string) $record->{$field}),
                    $fields,
                )];
            });

            $sheets[$title] = [
                ['ECI', 'Full Name', ...array_map(Str::headline(...), $fields)],
                $rows,
            ];
        }

        return $sheets;
    }

    private function eligible(Employee $actor, string $section, Collection $internal, Collection $external): Collection
    {
        if (in_array($section, ['engagement', 'engagement_rate'], true)) {
            return $actor->canAccessMenu('external.section.engagement.view')
                && $actor->canAccessMenu("external.section.{$section}.view")
                ? $external->except($actor->employee_id)
                : collect();
        }

        $allowed = $actor->canAccessMenu("employee.section.{$section}.view") || (
            $section === 'salary' && $actor->canAccessMenu('employee.section.compensation.view')
        );
        $eligible = $allowed ? $internal : collect();

        if (in_array($section, CheckEmployeeSectionAccess::EXTERNAL_TABS, true)
            && $actor->canAccessMenu("external.section.{$section}.view")) {
            $eligible = $eligible->union($external);
        }

        return $eligible;
    }
}
