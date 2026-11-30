<?php

// Run on the HRM host. Send stdout directly to the ECO import command or a private file.
require $argv[1] ?? '/www/wwwroot/hrm.eclectic.co.id/lib/confs/Conf.php';

try {
    $config = new Conf();
    $source = new PDO(
        'mysql:host='.$config->getDbHost().';port='.$config->getDbPort().';dbname='.$config->getDbName().';charset=utf8mb4',
        $config->getDbUser(),
        $config->getDbPass(),
    );
    $source->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

    $queries = [
        'employees' => 'SELECT e.emp_number AS id, e.employee_id AS code, e.emp_firstname AS first_name,
            e.emp_middle_name AS middle_name, e.emp_lastname AS last_name, e.emp_work_email AS email,
            e.joined_date AS since_date, e.termination_id IS NULL AS active,
            j.job_title AS position, u.name AS department
            FROM hs_hr_employee e LEFT JOIN ohrm_job_title j ON j.id = e.job_title_code
            LEFT JOIN ohrm_subunit u ON u.id = e.work_station ORDER BY e.emp_number',
        'leave_types' => 'SELECT id, name FROM ohrm_leave_type ORDER BY id',
        'leave_requests' => 'SELECT id, emp_number AS employee, leave_type_id AS type, date_applied
            FROM ohrm_leave_request ORDER BY id',
        'leave_days' => 'SELECT id, leave_request_id AS request_id, date, length_days, status
            FROM ohrm_leave ORDER BY leave_request_id, date, id',
        'attendance' => 'SELECT id, employee_id AS employee, punch_in_utc_time AS entered,
            punch_out_utc_time AS exited FROM ohrm_attendance_record ORDER BY employee_id, punch_in_utc_time, id',
    ];

    $snapshot = [];
    foreach ($queries as $key => $sql) {
        $snapshot[$key] = $source->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    $source->rollBack();
    echo json_encode($snapshot, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, 'OrangeHRM export failed (code '.$error->getCode().').'.PHP_EOL);
    exit(1);
}
