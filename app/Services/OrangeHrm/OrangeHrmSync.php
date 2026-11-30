<?php

namespace App\Services\OrangeHrm;

use App\Models\AuthUser;
use App\Services\HrProfile\EmploymentStatus;
use App\Support\OrangeHrmDirectory;
use App\Support\SchemaCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;

final class OrangeHrmSync
{
    private const FILE_PREFIX = 'orangehrm/files/';

    public function __construct(
        private OrangeHrmSnapshot $snapshot,
        private OrangeHrmIdentity $identity,
        private OrangeHrmProfile $profiles,
        private OrangeHrmNativeRecords $nativeRecords,
    ) {}

    public function run(bool $apply, array $decisions, ?string $localConfig): array
    {
        if ($apply && !SchemaCache::hasTable('orangehrm_employees')) {
            throw new RuntimeException('Run the OrangeHRM destination migrations before applying.');
        }

        $lock = Cache::lock('orangehrm-employee-sync', 7200);
        if (!$lock->get()) {
            throw new RuntimeException('Another OrangeHRM sync is running.');
        }

        $createdFiles = [];
        try {
            if ($apply && OrangeHrmDirectory::enabled()) {
                throw new RuntimeException('The initial OrangeHRM import is complete. Manage employee records in HCM.');
            }

            return $this->snapshot->read(function (array $tables, PDO $pdo) use ($apply, $decisions, &$createdFiles) {
                $profiles = $this->profiles->prepare($tables);
                $source = array_map(fn (array $profile) => $profile['person'], $profiles);
                $links = SchemaCache::hasTable('orangehrm_employees')
                    ? DB::table('orangehrm_employees')->get()->keyBy('emp_number') : collect();
                [$matches, $issues, $local] = $this->identity->plan($source, $links, $decisions);
                $present = array_fill_keys(array_filter($matches, fn ($id) => $id !== null), true);
                $past = count(array_filter($profiles, fn ($profile) => $profile['termination'] !== null));
                $summary = [
                    'current' => count($profiles) - $past,
                    'past' => $past,
                    'new' => count(array_filter($matches, fn ($id) => $id === null)),
                    'existing_to_compare' => count($present),
                    'status_changes' => count(array_filter($profiles, fn ($p, $number) =>
                        isset($matches[$number]) && ($p['termination'] !== null) !==
                            ($links->has($number) && $links[$number]->termination_id !== null),
                        ARRAY_FILTER_USE_BOTH)),
                    'outside_directory' => $local->count() - count($present),
                    'removed_since_last_sync' => $links->where('present', true)->reject(fn ($link) => isset($profiles[$link->emp_number]))->count(),
                    'identity_conflicts' => count($issues),
                    'attachments' => 0,
                    'photos' => 0,
                ];

                $stage = $apply && $issues === [];
                $fileManifest = [];
                foreach ($this->snapshot->files($pdo, $stage) as [$kind, $file]) {
                    $number = $file['emp_number'];
                    if (!isset($profiles[$number])) {
                        continue;
                    }
                    $section = $kind === 'photo' ? 'photos' : 'attachments';
                    $summary[$section]++;
                    $bytes = $file['contents'] ?? null;
                    unset($file['contents']);
                    $fileManifest[$number][] = [$kind, $file];
                    $checksum = $file['checksum'];
                    unset($file['checksum']);
                    if ((int) $file['bytes'] < 1 || !is_string($checksum)
                        || ($stage && (!is_string($bytes) || strlen($bytes) !== (int) $file['bytes']
                            || !hash_equals($checksum, hash('sha256', $bytes))))) {
                        throw new RuntimeException('An OrangeHRM file is empty or could not be read completely.');
                    }
                    if ($stage) {
                        $file += $this->stageFile($bytes, $createdFiles);
                        $file['name'] = $kind === 'photo' ? $file['epic_filename'] : $file['eattach_filename'];
                    }
                    $profiles[$number]['sections'][$section][] = $file;
                }

                $summary['source_updates'] = $this->fingerprint($profiles, $fileManifest, $matches);

                if ($stage) {
                    DB::transaction(function () use ($profiles, $matches, &$summary) {
                        $summary['updated'] = $this->persist($profiles, $matches);
                        OrangeHrmDirectory::excludeLegacyRecords();
                        DB::table('orangehrm_sync_state')->updateOrInsert(['id' => 1], [
                            'last_synced_at' => now(),
                            'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
                        ]);
                    });
                    $createdFiles = [];
                }

                return [$summary, $issues, $stage];
            }, $localConfig);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($createdFiles);
            throw $error;
        } finally {
            $lock->release();
        }
    }

    private function fingerprint(array &$profiles, array $fileManifest, array $matches): int
    {
        $previous = SchemaCache::hasTable('orangehrm_profile_sections')
            ? DB::table('orangehrm_profile_sections')->where('section', 'sync_fingerprint')->pluck('payload', 'employee_id')
            : collect();
        $updates = 0;
        foreach ($profiles as $number => &$profile) {
            $source = [
                Arr::except($profile['sections'], ['attachments', 'photos']),
                $fileManifest[$number] ?? [],
            ];
            $hash = hash('sha256', json_encode($source, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            $profile['sections']['sync_fingerprint'] = $hash;
            $id = $matches[$number];
            if ($id !== null && (!isset($previous[$id]) || Crypt::decryptString($previous[$id]) !== json_encode($hash))) {
                $updates++;
            }
        }

        return $updates;
    }

    private function stageFile(string $contents, array &$createdFiles): array
    {
        $path = self::FILE_PREFIX.hash('sha256', $contents);
        $disk = Storage::disk('local');
        if (!$disk->exists($path)) {
            if (!$disk->put($path, $contents, ['visibility' => 'private'])) {
                throw new RuntimeException('An OrangeHRM file could not be written to private storage.');
            }
            $createdFiles[] = $path;
        }

        return ['path' => $path, 'mime' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents)];
    }

    private function persist(array $profiles, array $matches): int
    {
        $now = now();
        $existing = array_filter($matches, fn ($id) => $id !== null);
        $employees = DB::table('employee')->whereIn('employee_id', $existing)->lockForUpdate()
            ->get()->keyBy('employee_id');
        $existingBasic = DB::table('employee_basic_data')->whereIn('employee_id', $existing)
            ->get()->keyBy('employee_id');
        foreach ($profiles as $number => $profile) {
            if ($matches[$number] === null) {
                $matches[$number] = DB::table('employee')->insertGetId([
                    'eci' => trim($profile['person']['employee_id']),
                    'is_active' => $profile['termination'] === null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $updated = 0;
        DB::table('orangehrm_employees')->where('present', true)->whereNotIn('emp_number', array_keys($profiles))
            ->update(['present' => false, 'updated_at' => $now]);

        foreach ($profiles as $number => $profile) {
            $id = $matches[$number];
            $past = $profile['termination'] !== null;
            $person = $profile['person'];
            $sections = $profile['sections'];
            $employee = $employees->get($id);
            $basic = $existingBasic->get($id);
            $eci = trim($person['employee_id']);
            $changed = false;

            if ($employee && ($employee->eci !== $eci || ($past && $employee->is_active))) {
                DB::table('employee')->where('employee_id', $id)->update([
                    'eci' => $eci, 'is_active' => $past ? false : $employee->is_active, 'updated_at' => $now,
                ]);
                $changed = true;
            }

            $link = [
                'employee_id' => $id,
                'present' => true,
                'termination_id' => $person['termination_id'],
                'effective_date' => $profile['termination']['termination_date'] ?? null,
                'reason_code' => $profile['reason'],
            ];
            $changed = $this->write('orangehrm_employees', ['emp_number' => $number], $link) || $changed;

            $nick = $this->nickname($id, $person, $basic?->nick_name);
            $first = trim($person['emp_firstname'].' '.($person['emp_middle_name'] ?? ''));
            $last = OrangeHrmProfile::text($person['emp_lastname']);
            $personal = $sections['personal'];
            $employmentStatus = $this->employmentStatus($personal['employment_status']);
            $changed = $this->write('employee_basic_data', ['employee_id' => $id], [
                'first_name' => $first,
                'last_name' => $last,
                'nick_name' => $nick,
                'search_term_1' => mb_strtoupper($first),
                'search_term_2' => $last === null ? null : mb_strtoupper($last),
                'gender' => match ((int) $person['emp_gender']) { 1 => 'Male', 2 => 'Female', default => null },
                'marital_status' => OrangeHrmProfile::text($person['emp_marital_status']),
                'birth_date' => OrangeHrmProfile::date($person['emp_birthday']),
                'since_date' => OrangeHrmProfile::date($person['joined_date']),
                'employee_group' => $employmentStatus === EmploymentStatus::INTERNSHIP ? 'INTERNSHIP' : ($basic?->employee_group === 'INTERNSHIP' ? 'INTERNAL' : ($basic?->employee_group ?: 'INTERNAL')),
                'employee_type' => 'Internal',
                'position' => $personal['job_title'],
                'division' => $personal['division'],
                'department' => $personal['department'],
                'home_base' => $personal['locations'][0]['name'] ?? null,
                'direct_supervision' => $matches[$profile['supervisor']] ?? null,
            ]) || $changed;

            $changed = $this->writeAddress($id, $sections['contact']) || $changed;
            $emergency = $sections['emergency'][0] ?? [];
            $photo = $sections['photos'][0] ?? null;
            $photoPath = in_array($photo['mime'] ?? null, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
                ? $photo['path'] : null;
            $existingPhoto = DB::table('employee_hr_profile')->where('employee_id', $id)->value('photo_path');
            $hr = [
                'employment_status' => $employmentStatus,
                'emergency_contact_name' => OrangeHrmProfile::text($emergency['eec_name'] ?? null),
                'emergency_contact_relation' => OrangeHrmProfile::text($emergency['eec_relationship'] ?? null),
                'emergency_contact_phone' => OrangeHrmProfile::text(($emergency['eec_mobile_no'] ?? null) ?: ($emergency['eec_home_no'] ?? null) ?: ($emergency['eec_office_no'] ?? null)),
            ];
            if ($photoPath !== null || str_starts_with((string) $existingPhoto, self::FILE_PREFIX)) {
                $hr['photo_path'] = $photoPath;
            }
            $changed = $this->write('employee_hr_profile', ['employee_id' => $id], $hr) || $changed;

            $changed = $this->nativeRecords->sync($id, $sections) || $changed;

            $previous = DB::table('orangehrm_profile_sections')->where('employee_id', $id)->pluck('payload', 'section');
            foreach ($sections as $section => $data) {
                $payload = json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
                if (!isset($previous[$section]) || Crypt::decryptString($previous[$section]) !== $payload) {
                    DB::table('orangehrm_profile_sections')->updateOrInsert(
                        ['employee_id' => $id, 'section' => $section],
                        ['payload' => Crypt::encryptString($payload)],
                    );
                    $changed = $section !== 'sync_fingerprint' || $changed;
                }
            }
            if (DB::table('orangehrm_profile_sections')->where('employee_id', $id)->whereNotIn('section', array_keys($sections))->delete()) {
                $changed = true;
            }

            if ($past) {
                $this->revokeAccess($id);
            }
            $updated += (int) ($employee !== null && $changed);
        }

        return $updated;
    }

    private function nickname(int $id, array $person, ?string $existing): string
    {
        $candidates = [$person['emp_nick_name'], $existing, $person['emp_firstname'], $person['employee_id']];
        foreach ($candidates as $candidate) {
            $name = OrangeHrmProfile::text($candidate);
            if ($name !== null && $this->nicknameAvailable($id, $name)) {
                return $name;
            }
        }

        $base = trim($person['employee_id']).' (OrangeHRM)';
        $name = $base;
        for ($sequence = 2; !$this->nicknameAvailable($id, $name); $sequence++) {
            $name = $base.' '.$sequence;
        }

        return $name;
    }

    private function nicknameAvailable(int $id, string $name): bool
    {
        return !DB::table('employee_basic_data')->where('nick_name', $name)->where('employee_id', '!=', $id)->exists();
    }

    private function writeAddress(int $id, array $contact): bool
    {
        $street = array_filter(array_map(OrangeHrmProfile::text(...), [$contact['emp_street1'], $contact['emp_street2']]));
        $values = [
            'street' => $street ? implode(', ', $street) : null,
            'city' => OrangeHrmProfile::text($contact['city_code']),
            'region' => OrangeHrmProfile::text($contact['provin_code']),
            'country' => OrangeHrmProfile::text($contact['coun_code']),
            'postal_code' => OrangeHrmProfile::text($contact['emp_zipcode']),
            'cell_phone' => OrangeHrmProfile::text($contact['emp_mobile']),
            'telephone' => OrangeHrmProfile::text($contact['emp_hm_telephone']),
            'email_work' => OrangeHrmProfile::text($contact['emp_work_email']),
            'email_personal' => OrangeHrmProfile::text($contact['emp_oth_email']),
        ];
        $primary = DB::table('employee_address')->where('employee_id', $id)->where('is_primary', true)
            ->orderByDesc('address_id')->value('address_id');
        if ($primary !== null) {
            return $this->write('employee_address', ['address_id' => $primary], $values);
        }
        if (array_filter($values, fn ($value) => $value !== null) === []) {
            return false;
        }

        DB::table('employee_address')->insert($values + [
            'employee_id' => $id, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return true;
    }

    private function write(string $table, array $key, array $values): bool
    {
        $query = DB::table($table)->where($key);
        $old = $query->first();
        if ($old === null) {
            DB::table($table)->insert($key + $values + ['created_at' => now(), 'updated_at' => now()]);
            return true;
        }

        foreach ($values as $key => $value) {
            if (($old->{$key} === null) !== ($value === null) || (string) $old->{$key} !== (string) $value) {
                $query->update($values + ['updated_at' => now()]);
                return true;
            }
        }

        return false;
    }

    private function employmentStatus(?string $value): ?string
    {
        return match (mb_strtolower(trim((string) $value))) {
            'permanent', 'full-time permanent', 'pkwtt', 'tetap' => EmploymentStatus::PERMANENT,
            'contract', 'full-time contract', 'pkwt', 'kontrak' => EmploymentStatus::CONTRACT,
            'probation' => EmploymentStatus::PROBATION,
            'intern', 'internship', 'magang' => EmploymentStatus::INTERNSHIP,
            default => null,
        };
    }

    private function revokeAccess(int $id): void
    {
        $auth = DB::table('auth_users')->where('employee_id', $id);
        $accounts = (clone $auth)->where(fn ($account) => $account->where('is_active', true)
            ->orWhereNotNull('remember_token')->orWhereNotNull('cp_token'))->pluck('id');
        if ($accounts->isNotEmpty()) {
            $auth->whereIn('id', $accounts)->update([
                'is_active' => false, 'remember_token' => null, 'cp_token' => null,
                'cp_token_expires_at' => null, 'updated_at' => now(),
            ]);
            DB::table('sessions')->whereIn('user_id', $accounts)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', AuthUser::class)
                ->whereIn('tokenable_id', $accounts)->delete();
        }
        DB::table('push_subscriptions')->where('employee_id', $id)->delete();
    }
}
