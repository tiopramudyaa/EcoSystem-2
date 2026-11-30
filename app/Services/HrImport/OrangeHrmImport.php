<?php

namespace App\Services\HrImport;

use App\Models\Attendance\AttendanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrangeHrmImport
{
    // IDs are for the OrangeHRM installation at hrm.eclectic.co.id.
    private const LEAVE_CODES = [
        1 => 'CTH', 2 => 'CSK', 3 => 'CML', 10 => 'CHD', 11 => 'CMN',
        12 => 'CMA', 13 => 'CKA', 14 => 'CKA', 15 => 'CIM', 16 => 'CKM',
        17 => 'CAS', 18 => 'CTU',
    ];

    private const MAX_SESSION_SECONDS = 24 * 60 * 60;

    private const LEAVE_STATUS = [
        -1 => 'rejected', 0 => 'cancelled', 1 => 'pending', 2 => 'approved', 3 => 'approved',
    ];

    private bool $apply;
    private array $counts;
    private array $conflicts;
    private string $now;

    public function run(array $snapshot, bool $apply): array
    {
        foreach (['employees', 'leave_types', 'leave_requests', 'leave_days', 'attendance'] as $key) {
            if (!isset($snapshot[$key]) || !is_array($snapshot[$key]) || !array_is_list($snapshot[$key])) {
                throw new InvalidArgumentException('Invalid OrangeHRM snapshot.');
            }
        }

        $this->apply = $apply;
        $this->conflicts = [];
        $this->now = now()->toDateTimeString();
        $this->counts = [];
        foreach (['employees', 'leave_requests', 'attendance'] as $module) {
            $this->counts[$module] = ['source' => count($snapshot[$module]), 'added' => 0, 'filled' => 0, 'existing' => 0, 'skipped' => 0];
        }

        $employees = $this->employees($snapshot['employees']);
        $this->leaves($employees, $snapshot['leave_types'], $snapshot['leave_requests'], $snapshot['leave_days']);
        $attendance = $this->attendance($employees, $snapshot['attendance']);

        return ['counts' => $this->counts, 'attendance' => $attendance, 'conflicts' => $this->conflicts];
    }

    private function employees(array $source): array
    {
        $existing = DB::table('employee')->get(['employee_id', 'eci'])->keyBy('employee_id');
        $usernames = DB::table('auth_users')->pluck('username')->map(fn ($username) => $this->key($username))->flip();
        $codes = $existing->groupBy(fn ($employee) => $this->key($employee->eci));
        $nicknames = DB::table('employee_basic_data')->pluck('nick_name')
            ->map(fn ($nickname) => $this->key($nickname))->flip();
        $addresses = DB::table('employee_address')->orderByDesc('is_primary')->orderBy('address_id')->get();
        $emails = $addresses->filter(fn ($address) => $this->key($address->email_work) !== '')
            ->groupBy(fn ($address) => $this->key($address->email_work));
        $addressesByEmployee = $addresses->groupBy('employee_id');
        $sourceRows = collect($source);
        $sourceCodes = $sourceRows->countBy(fn ($row) => $this->key($row['code']));
        $sourceEmails = $sourceRows->countBy(fn ($row) => $this->key($row['email']));
        $matches = [];
        $claims = [];
        $map = [];

        foreach ($source as $row) {
            $code = $this->key($row['code']);
            $email = $this->key($row['email']);
            $byCode = $code === '' ? collect() : ($codes[$code] ?? collect());
            $byEmail = $email === '' ? collect() : ($emails[$email] ?? collect())->unique('employee_id')->values();
            $codeId = $byCode->first()?->employee_id;
            $emailId = $byEmail->first()?->employee_id;
            if ($byCode->count() > 1 || $byEmail->count() > 1
                || ($code !== '' && $sourceCodes[$code] > 1)
                || ($email !== '' && $sourceEmails[$email] > 1)
                || ($codeId && $emailId && $codeId !== $emailId)) {
                $this->skip('employees', $row['id'], 'ambiguous employee code or work email');
                continue;
            }

            $matches[$row['id']] = $codeId ?? $emailId;
            if ($matches[$row['id']]) {
                $claims[$matches[$row['id']]][] = $row['id'];
            }
        }

        foreach ($source as $row) {
            $sourceId = $row['id'];
            if (!array_key_exists($sourceId, $matches)) {
                continue;
            }
            $employee = $matches[$sourceId];
            if ($employee && count($claims[$employee]) > 1) {
                $this->skip('employees', $sourceId, 'multiple HRM employees match one ECO employee');
                continue;
            }
            $new = !$employee;
            $code = trim((string) $row['code']);
            if ($new && ($code === '' || mb_strlen($code) > 50)) {
                $this->skip('employees', $sourceId, 'missing or invalid employee code');
                continue;
            }

            if ($new && $usernames->has($this->key($code))) {
                $this->skip('employees', $sourceId, 'employee code belongs to an existing ECO login');
                continue;
            }

            if ($new) {
                $employee = $this->apply
                    ? DB::table('employee')->insertGetId($this->timestamps(['eci' => $code, 'is_active' => (bool) $row['active']]), 'employee_id')
                    : -$sourceId;
            }
            $map[$sourceId] = $employee;

            $basic = $new ? null : DB::table('employee_basic_data')->where('employee_id', $employee)->first();
            $details = [
                'first_name' => trim($row['first_name'].' '.($row['middle_name'] ?? '')),
                'last_name' => $row['last_name'],
                'since_date' => $row['since_date'],
                'position' => $row['position'],
                'department' => $row['department'],
            ];
            $details = array_filter($details, fn ($value, $column) => filled($value) && blank($basic?->{$column}), ARRAY_FILTER_USE_BOTH);
            if (!$basic) {
                $nickname = trim((string) $row['first_name']) ?: ($code ?: $existing[$employee]->eci);
                $candidate = mb_substr($nickname, 0, 100);
                for ($suffix = 1; $nicknames->has($this->key($candidate)); $suffix++) {
                    $tag = '-'.$sourceId.($suffix > 1 ? '-'.$suffix : '');
                    $candidate = mb_substr($nickname, 0, 100 - strlen($tag)).$tag;
                }
                $nicknames->put($this->key($candidate), true);
                $details['nick_name'] = $candidate;
            }
            if ($details && $this->apply) {
                DB::table('employee_basic_data')->updateOrInsert(
                    ['employee_id' => $employee],
                    $basic ? $details + ['updated_at' => $this->now] : $this->timestamps($details),
                );
            }

            $employeeAddresses = $addressesByEmployee[$employee] ?? collect();
            $hasWorkEmail = $employeeAddresses->contains(fn ($address) => filled($address->email_work));
            $email = trim((string) $row['email']);
            $addEmail = !$hasWorkEmail && filter_var($email, FILTER_VALIDATE_EMAIL);
            if ($addEmail && $this->apply) {
                $primary = $employeeAddresses->firstWhere('is_primary', true);
                if ($primary) {
                    DB::table('employee_address')->where('address_id', $primary->address_id)
                        ->update(['email_work' => $email, 'updated_at' => $this->now]);
                } else {
                    DB::table('employee_address')->insert($this->timestamps([
                        'employee_id' => $employee, 'address_type' => 'Office', 'is_primary' => true, 'email_work' => $email,
                    ]));
                }
            }
            $this->counts['employees'][$new ? 'added' : ($details || $addEmail ? 'filled' : 'existing')]++;
        }

        return $map;
    }

    private function leaves(array $employees, array $sourceTypes, array $requests, array $days): void
    {
        $sourceTypes = array_column($sourceTypes, 'name', 'id');
        $types = DB::table('leave_permit_types')->get(['id', 'code', 'name'])->keyBy('code');
        $days = collect($days)->groupBy('request_id');
        $typeIds = [];
        foreach ($requests as $request) {
            $id = $request['id'];
            $employee = $employees[$request['employee']] ?? null;
            $sourceType = $request['type'];
            $name = $sourceTypes[$sourceType] ?? null;
            $requestDays = $days->get($id, collect());
            $chargedDays = $requestDays->reject(fn ($day) => in_array((int) $day['status'], [4, 5], true));
            if (!$employee || !$name || $chargedDays->isEmpty()
                || $chargedDays->contains(fn ($day) => empty($day['date']) || !isset(self::LEAVE_STATUS[$day['status']]))) {
                $this->skip('leave_requests', $id, 'missing employee, type, or importable leave days');
                continue;
            }

            if (!isset($typeIds[$sourceType])) {
                $archiveCode = 'HRM-'.$sourceType;
                $code = self::LEAVE_CODES[$sourceType] ?? $archiveCode;
                $type = $types[$archiveCode] ?? $types[$code] ?? null;
                if (!$type) {
                    $name = trim(strip_tags($name));
                    $typeIds[$sourceType] = $this->apply
                        ? DB::table('leave_permit_types')->insertGetId($this->timestamps([
                            'code' => $archiveCode, 'name' => $name, 'category' => 'leave', 'is_active' => false,
                        ]))
                        : -$sourceType;
                } else {
                    $typeIds[$sourceType] = $type->id;
                }
            }
            $typeId = $typeIds[$sourceType];

            // Keep source status changes in date order. Split at year boundaries because ECO
            // charges the entire application against the year of its start date.
            $segments = [];
            foreach ($chargedDays as $day) {
                $status = self::LEAVE_STATUS[$day['status']];
                $period = substr($day['date'], 0, $sourceType == 10 ? 7 : 4);
                $last = array_key_last($segments);
                if ($last === null || $segments[$last]['status'] !== $status || $segments[$last]['period'] !== $period) {
                    $segments[] = ['id' => $day['id'], 'start' => $day['date'], 'end' => $day['date'], 'total' => 0.0, 'status' => $status, 'period' => $period];
                    $last = array_key_last($segments);
                }
                $segments[$last]['end'] = $day['date'];
                $segments[$last]['total'] += (float) $day['length_days'];
            }

            $added = false;
            foreach ($segments as $segment) {
                $number = 'HRM-'.$id.'-'.$segment['id'];
                $fields = [
                    'employee_id' => $employee, 'leave_permit_type_id' => $typeId,
                    'start_date' => $segment['start'], 'end_date' => $segment['end'],
                    'total_days' => round($segment['total'], 2), 'status' => $segment['status'],
                ];
                $existing = DB::table('leave_permit_applications')->where('application_no', $number)->exists();
                $equivalent = $employee > 0 && $typeId > 0
                    && DB::table('leave_permit_applications')->where($fields)
                        ->where('application_no', 'not like', 'HRM-%')->exists();
                if ($existing || $equivalent) {
                    continue;
                }
                if ($this->apply) {
                    $application = DB::table('leave_permit_applications')->insertGetId($this->timestamps($fields + [
                        'application_no' => $number, 'reason' => 'Imported from OrangeHRM',
                        'created_at' => $request['date_applied'].' 00:00:00',
                    ]));
                    DB::table('leave_permit_logs')->insert($this->timestamps([
                        'application_id' => $application, 'action' => 'imported',
                        'notes' => 'OrangeHRM request #'.$id,
                    ]));
                }
                $added = true;
            }
            $this->counts['leave_requests'][$added ? 'added' : 'existing']++;
        }
    }

    public static function attendanceDay(array $records): array
    {
        $start = $records[0]['start'];
        $end = null;
        $intervalEnd = null;
        $seconds = 0;
        $open = false;
        foreach ($records as $record) {
            if ($record['end'] === null) {
                $open = true;
                continue;
            }

            $end = max($end ?? $record['end'], $record['end']);
            $uncoveredStart = max($intervalEnd ?? $record['start'], $record['start']);
            $seconds += max(0, $record['end'] - $uncoveredStart);
            $intervalEnd = max($intervalEnd ?? $record['end'], $record['end']);
        }

        return [
            'check_in_at' => self::localTime($start),
            'check_out_at' => $end === null ? null : self::localTime($end),
            'work_seconds' => $seconds,
            'work_minutes' => intdiv($seconds, 60),
            'day_status' => $open ? 'incomplete' : 'present',
        ];
    }

    private function attendance(array $employees, array $source): array
    {
        $groups = [];
        $longSessions = 0;
        foreach ($source as $row) {
            $employee = $employees[$row['employee']] ?? null;
            if (!$employee || !$row['entered']) {
                $this->skip('attendance', $row['id'], !$employee ? 'employee absent from matching results' : 'missing entry time');
                continue;
            }
            $start = CarbonImmutable::parse($row['entered'], 'UTC')->timestamp;
            $end = $row['exited'] ? CarbonImmutable::parse($row['exited'], 'UTC')->timestamp : null;
            if ($end !== null && $end < $start) {
                $this->skip('attendance', $row['id'], 'exit precedes entry');
                continue;
            }
            $longExit = null;
            if ($end !== null && $end - $start > self::MAX_SESSION_SECONDS) {
                $longExit = $row['exited'];
                $end = null;
                $longSessions++;
                $this->conflicts[] = [
                    'module' => 'attendance', 'source_id' => $row['id'],
                    'reason' => 'session exceeds 24 hours and is retained as incomplete',
                ];
            }
            $date = substr(self::localTime($start), 0, 10);
            $groups[$employee][$date][] = ['start' => $start, 'end' => $end, 'id' => $row['id'], 'long_exit' => $longExit];
        }

        $invalidSessions = $this->counts['attendance']['skipped'];
        $this->counts['attendance']['source'] = $invalidSessions + array_sum(array_map('count', $groups));
        $conflictingSessions = 0;

        foreach ($groups as $employee => $dates) {
            $existing = $employee < 0 ? collect() : DB::table('attendance_records')
                ->where('employee_id', $employee)->whereIn('attendance_date', array_keys($dates))
                ->when($this->apply, fn ($query) => $query->lockForUpdate())->get()->keyBy('attendance_date');

            foreach ($dates as $date => $records) {
                $row = $existing[$date] ?? null;
                $fields = self::attendanceDay($records);
                if (!$row) {
                    if ($this->apply) {
                        $metadata = ['orangehrm_record_ids' => array_column($records, 'id')];
                        $longExits = array_filter(array_column($records, 'long_exit', 'id'));
                        if ($longExits) {
                            $metadata['orangehrm_unverified_checkout_utc'] = $longExits;
                        }
                        DB::table('attendance_records')->insert($this->timestamps($fields + [
                            'employee_id' => $employee, 'attendance_date' => $date,
                            'period_year' => (int) substr($date, 0, 4), 'period_month' => (int) substr($date, 5, 2),
                            'source' => AttendanceRecord::SOURCE_ORANGEHRM,
                            'import_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                            'flags' => $longExits ? json_encode([AttendanceRecord::FLAG_ORANGEHRM_DURATION_UNVERIFIED], JSON_THROW_ON_ERROR) : null,
                        ]));
                    }
                    $this->counts['attendance']['added']++;
                    continue;
                }

                $different = ($row->check_in_at && $row->check_in_at !== $fields['check_in_at'])
                    || ($row->check_out_at && $row->check_out_at !== $fields['check_out_at']);
                if ($different || (!$row->check_in_at && !$row->check_out_at)) {
                    $conflictingSessions += count($records);
                    $this->skip('attendance', $records[0]['id'], 'ECO attendance times differ or have no matching punch');
                    continue;
                }
                if (($row->check_in_at || !$fields['check_in_at']) && ($row->check_out_at || !$fields['check_out_at'])) {
                    $this->counts['attendance']['existing']++;
                    continue;
                }
                if ($this->apply) {
                    $update = [
                        'check_in_at' => $row->check_in_at ?? $fields['check_in_at'],
                        'check_out_at' => $row->check_out_at ?? $fields['check_out_at'],
                        'updated_at' => $this->now,
                    ];
                    if (!(int) $row->work_seconds && !(int) $row->work_minutes) {
                        $update['work_seconds'] = $fields['work_seconds'];
                        $update['work_minutes'] = $fields['work_minutes'];
                    }
                    if ($row->day_status === 'incomplete' && $fields['day_status'] === 'present') {
                        $update['day_status'] = 'present';
                    }
                    DB::table('attendance_records')->where('id', $row->id)->update($update);
                }
                $this->counts['attendance']['filled']++;
            }
        }

        return [
            'source_sessions' => count($source),
            'unimportable_sessions' => $invalidSessions,
            'conflicting_sessions' => $conflictingSessions,
            'long_sessions' => $longSessions,
        ];
    }

    private static function localTime(int $timestamp): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, 'Asia/Jakarta')->toDateTimeString();
    }

    private function timestamps(array $values): array
    {
        return $values + ['created_at' => $this->now, 'updated_at' => $this->now];
    }

    private function key(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    private function skip(string $module, int $id, string $reason): void
    {
        $this->counts[$module]['skipped']++;
        $this->conflicts[] = ['module' => $module, 'source_id' => $id, 'reason' => $reason];
    }
}
