<?php

namespace App\Services\OrangeHrm;

use Closure;
use PDO;
use RuntimeException;

final class OrangeHrmSnapshot
{
    private const TABLES = [
        'employee' => 'hs_hr_employee',
        'emergency_contacts' => 'hs_hr_emp_emergency_contacts',
        'dependents' => 'hs_hr_emp_dependents',
        'education' => 'ohrm_emp_education',
        'skills' => 'hs_hr_emp_skill',
        'languages' => 'hs_hr_emp_language',
        'work_experience' => 'hs_hr_emp_work_experience',
        'memberships' => 'hs_hr_emp_member_detail',
        'licenses' => 'ohrm_emp_license',
        'immigration' => 'hs_hr_emp_passport',
        'salary' => 'hs_hr_emp_basicsalary',
        'direct_debit' => 'hs_hr_emp_directdebit',
        'contracts' => 'hs_hr_emp_contract_extend',
        'custom_fields' => 'hs_hr_custom_fields',
        'reporting' => 'hs_hr_emp_reportto',
        'locations' => 'hs_hr_emp_locations',
        'terminations' => 'ohrm_emp_termination',
        'termination_reasons' => 'ohrm_emp_termination_reason',
        'location_names' => 'ohrm_location',
        'job_titles' => 'ohrm_job_title',
        'subunits' => 'ohrm_subunit',
        'employment_statuses' => 'ohrm_employment_status',
        'nationalities' => 'ohrm_nationality',
        'education_levels' => 'ohrm_education',
        'skill_names' => 'ohrm_skill',
        'language_names' => 'ohrm_language',
        'license_names' => 'ohrm_license',
        'membership_names' => 'ohrm_membership',
        'currencies' => 'hs_hr_currency_type',
        'countries' => 'hs_hr_country',
        'job_categories' => 'ohrm_job_category',
        'work_shifts' => 'ohrm_employee_work_shift',
        'shift_names' => 'ohrm_work_shift',
        'pay_periods' => 'hs_hr_payperiod',
        'pay_grades' => 'ohrm_pay_grade',
        'reporting_methods' => 'ohrm_emp_reporting_method',
        'tax' => 'hs_hr_emp_us_tax',
    ];

    public function read(Closure $consume, ?string $localConfig = null): mixed
    {
        $localConfig ??= filled(config('orangehrm.dsn')) ? null : config('orangehrm.local_config');
        if (filled($localConfig)) {
            if (!is_file($localConfig) || !is_readable($localConfig)) {
                throw new RuntimeException('The local OrangeHRM configuration is unavailable.');
            }
            require_once $localConfig;
            $source = new \Conf();
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $source->getDbHost(), $source->getDbPort(), $source->getDbName());
            $username = $source->getDbUser();
            $password = $source->getDbPass();
        } else {
            $dsn = config('orangehrm.dsn');
            $username = config('orangehrm.username');
            $password = config('orangehrm.password');
        }

        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:') || !filled($username)) {
            throw new RuntimeException('Configure the OrangeHRM source connection.');
        }

        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
        ]);

        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

        try {
            $tables = [];
            foreach (self::TABLES as $key => $table) {
                $tables[$key] = $pdo->query("SELECT * FROM `$table`")->fetchAll();
            }

            return $consume($tables, $pdo);
        } finally {
            $pdo->exec('ROLLBACK');
        }
    }

    public function files(PDO $pdo, bool $includeContents): iterable
    {
        $attachments = $pdo->query('SELECT emp_number, eattach_id, eattach_desc, eattach_filename, eattach_size, eattach_type, screen, attached_by_name, attached_time, OCTET_LENGTH(eattach_attachment) AS bytes, SHA2(eattach_attachment, 256) AS checksum'
            .($includeContents ? ', eattach_attachment AS contents' : '').' FROM hs_hr_emp_attachment ORDER BY emp_number, eattach_id');
        while ($row = $attachments->fetch()) {
            yield ['attachment', $row];
        }
        $attachments->closeCursor();

        $photos = $pdo->query('SELECT emp_number, epic_filename, epic_type, epic_file_size, epic_file_width, epic_file_height, OCTET_LENGTH(epic_picture) AS bytes, SHA2(epic_picture, 256) AS checksum'
            .($includeContents ? ', epic_picture AS contents' : '').' FROM hs_hr_emp_picture ORDER BY emp_number');
        while ($row = $photos->fetch()) {
            yield ['photo', $row];
        }
        $photos->closeCursor();
    }
}
