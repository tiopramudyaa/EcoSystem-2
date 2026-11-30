<?php

namespace App\Console\Commands;

use App\Models\Legal\VendorOnboarding\VendorAccount;
use App\Models\Legal\VendorOnboarding\VendorAnswer;
use App\Models\Legal\VendorOnboarding\VendorDocument;
use App\Models\Legal\VendorOnboarding\VendorDocumentField;
use App\Models\Legal\VendorOnboarding\VendorQuestion;
use App\Models\Legal\VendorOnboarding\VendorQuestionCategory;
use App\Models\Legal\VendorOnboarding\VendorRegistration;
use App\Models\Legal\VendorOnboarding\VendorStatusLog;
use App\Services\Legal\VendorOnboardingService;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;

class MigrateVendorPortal extends Command
{
    protected $signature = 'vendors:migrate-portal
        {--source-config= : Path to the legacy portal config.php}
        {--translations= : Path to the legacy portal content_translations.php}
        {--uploads=* : Legacy uploads or recovery directory, in priority order}
        {--dry-run : Check the source snapshot and attachment hashes without writing}
        {--repair-files : Only fill missing files for previously migrated document IDs}';

    protected $description = 'Adopt a read-only snapshot of the legacy vendor portal and privately copy its attachments';

    private const TABLES = ['vendors', 'vendor_question_categories', 'vendor_questions', 'vendor_doc_fields',
        'vendor_answers', 'vendor_status_log', 'vendor_documents'];

    private array $translations = [];
    private array $writtenFiles = [];

    public function handle(): int
    {
        $lock = null;
        try {
            $snapshotTime = now()->toIso8601String();
            $sourcePath = $this->option('source-config');
            $repair = (bool) $this->option('repair-files');
            if (!$repair && (!$sourcePath || !is_file($sourcePath))) {
                throw new RuntimeException('Supply the legacy portal config with --source-config.');
            }
            $uploads = $this->option('uploads') ?: ($repair ? [] : [dirname($sourcePath) . '/uploads']);
            if (!$uploads) {
                throw new RuntimeException('Supply the recovery directory with --uploads.');
            }
            $uploads = array_map(function (string $path) {
                $root = realpath($path);
                if (!$root || !is_dir($root)) {
                    throw new RuntimeException('A legacy upload directory does not exist.');
                }
                return $root;
            }, $uploads);
            if ($repair) {
                $rows = ['vendor_documents' => VendorDocument::whereNotNull('legacy_id')->whereNull('path')
                    ->orderBy('legacy_id')->get(['legacy_id as id', 'legacy_filename as filename', 'size as file_size'])->toArray()];
            } else {
                $translationPath = $this->option('translations') ?: dirname($sourcePath) . '/content_translations.php';
                if (is_file($translationPath)) {
                    // A trusted local deployment file containing only the source translation catalog.
                    $this->translations = require $translationPath;
                }
                $rows = $this->snapshot($sourcePath);
                $this->checkRows($rows);
            }
            $files = [];
            $missing = [];
            foreach ($rows['vendor_documents'] as $row) {
                $file = $this->locateFile($row, $uploads);
                if ($file) {
                    $files[$row['id']] = $file;
                } else {
                    $missing[] = $row['id'];
                }
            }

            if ($repair) {
                $this->line(count($rows['vendor_documents']) . ' HCM attachment records are awaiting recovery.');
            } else {
                $this->line('Source snapshot ' . $snapshotTime);
                $this->table(['Source table', 'Rows'], collect($rows)->map(fn ($group, $name) => [$name, count($group)])->values()->all());
            }
            $this->line(count($files) . ' files found and hashed, ' . count($missing) . ' unavailable.');
            if ($missing) {
                $this->line('Unavailable legacy document IDs: ' . implode(', ', $missing));
            }
            if ($this->option('dry-run')) {
                return self::SUCCESS;
            }

            $disk = Storage::disk(VendorOnboardingService::DISK);
            // A single importer may write files at a time. A persistent lock file is private to HCM.
            $lock = fopen($disk->path('vendor-import.lock'), 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another vendor migration is active.');
            }

            $stats = DB::transaction(fn () => $repair
                ? $this->repair($files, $disk)
                : $this->import($rows, $files, $disk));
            $this->writtenFiles = [];
            foreach ($stats as $key => $count) {
                $this->line("{$key}: {$count}");
            }
            return self::SUCCESS;
        } catch (\Throwable $error) {
            if ($this->writtenFiles) {
                Storage::disk(VendorOnboardingService::DISK)->delete($this->writtenFiles);
                $this->writtenFiles = [];
            }
            // Driver errors can include source data or credentials. Keep them out of command output.
            $this->error(get_class($error) === RuntimeException::class ? $error->getMessage() : get_class($error) . ' (code ' . $error->getCode() . ')');
            return self::FAILURE;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function snapshot(string $path): array
    {
        // Parse only literal database constants. Including the legacy config would write to the source uploads directory.
        $config = [];
        foreach (file($path) as $line) {
            if (!preg_match("~^\s*define\('DB_[A-Z]+'~", $line)) {
                continue;
            }
            $values = array_values(array_filter(token_get_all('<?php ' . $line), fn ($token) =>
                is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING));
            if (count($values) === 2) {
                $config[substr($values[0][1], 1, -1)] = substr($values[1][1], 1, -1);
            }
        }
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $key) {
            if (!array_key_exists($key, $config)) {
                throw new RuntimeException('The source connection configuration is incomplete.');
            }
        }
        $pdo = new PDO(
            'mysql:host=' . $config['DB_HOST'] . ';dbname=' . $config['DB_NAME'] . ';charset=utf8mb4',
            $config['DB_USER'],
            $config['DB_PASS'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
        );
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            foreach (self::TABLES as $table) {
                $snapshot[$table] = $pdo->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
            }
            return $snapshot;
        } finally {
            $pdo->rollBack();
        }
    }

    private function checkRows(array $rows): void
    {
        $ids = fn (string $table) => array_fill_keys(array_column($rows[$table], 'id'), true);
        $vendors = $ids('vendors');
        $categories = $ids('vendor_question_categories');
        $questions = $ids('vendor_questions');
        $fields = $ids('vendor_doc_fields');
        $emails = [];
        foreach ($rows['vendors'] as $vendor) {
            $email = VendorAccount::normalizeEmail($vendor['email']);
            if ($email === '' || isset($emails[$email])) {
                throw new RuntimeException('The source contains an empty or duplicate normalized email.');
            }
            if (password_get_info($vendor['password'])['algoName'] !== 'bcrypt') {
                throw new RuntimeException('A source password hash is incompatible with portal login.');
            }
            if (!in_array($vendor['status'], ['draft', 'submitted', 'pending', 'verified', 'rejected'], true)
                || !in_array($vendor['vendor_type'], ['b2b', 'personal'], true)) {
                throw new RuntimeException('Unrecognized legacy vendor type or status.');
            }
            $emails[$email] = true;
        }

        $references = [
            'vendor_questions' => ['category_id' => $categories],
            'vendor_answers' => ['vendor_id' => $vendors, 'question_id' => $questions],
            'vendor_documents' => ['vendor_id' => $vendors, 'field_id' => $fields],
            'vendor_status_log' => ['vendor_id' => $vendors],
        ];
        foreach ($references as $table => $columns) {
            foreach ($rows[$table] as $row) {
                foreach ($columns as $column => $valid) {
                    if ($column === 'category_id' && !$row[$column]) {
                        continue;
                    }
                    if (!isset($valid[$row[$column]])) {
                        throw new RuntimeException("Orphaned {$table} row #" . $row['id'] . ' refers to ' . $column . '.');
                    }
                }
            }
        }
    }

    private function locateFile(array $row, array $roots): ?array
    {
        $name = $row['filename'];
        if (!is_string($name) || $name === '' || basename($name) !== $name || str_contains($name, '\\')) {
            return null;
        }
        foreach ($roots as $root) {
            $candidate = $root . '/' . $name;
            clearstatcache(true, $candidate);
            $path = realpath($candidate);
            if (!$path || dirname($path) !== $root || !is_file($path) || !is_readable($path)) {
                continue;
            }
            if (filesize($path) !== (int) $row['file_size']) {
                throw new RuntimeException('Size mismatch for legacy document #' . $row['id'] . '.');
            }
            $digest = hash_file('sha256', $path);
            if (!$digest) {
                throw new RuntimeException('Could not hash legacy document #' . $row['id'] . '.');
            }
            return ['path' => $path, 'digest' => $digest];
        }

        return null;
    }

    private function import(array $rows, array $files, FilesystemAdapter $disk): array
    {
        if (VendorRegistration::whereNotNull('legacy_vendor_id')->whereDoesntHave('account')->exists()) {
            throw new RuntimeException('An earlier partial import has vendor registrations without accounts. Reconcile those records before migrating.');
        }

        $firstImport = !VendorQuestion::whereNotNull('legacy_id')->exists();
        if ($firstImport) {
            $this->disableDefaultCatalog();
        }

        $categories = [];
        foreach ($rows['vendor_question_categories'] as $row) {
            $labels = $this->translated($row['name']);
            $categories[$row['id']] = VendorQuestionCategory::firstOrCreate(['legacy_id' => $row['id']], [
                'name' => $row['name'], 'name_en' => $labels['en'], 'sort_order' => $row['sort_order'], 'is_active' => $row['is_active'],
            ] + Arr::only($row, ['created_at', 'updated_at']))->id;
        }

        $questions = [];
        foreach ($rows['vendor_questions'] as $row) {
            $options = json_decode($row['options'] ?? '[]', true, flags: JSON_THROW_ON_ERROR) ?? [];
            $labels = [];
            foreach ($options as $option) {
                $labels[$option] = $this->translated($option);
            }
            $question = $this->translated($row['question']);
            $questions[$row['id']] = VendorQuestion::firstOrCreate(['legacy_id' => $row['id']], [
                'category_id' => $categories[$row['category_id']] ?? null,
                'text_en' => $question['en'], 'text_id' => $question['id'], 'options' => $options,
                'option_labels' => $labels,
            ] + Arr::only($row, ['type', 'vendor_type', 'is_required', 'sort_order', 'is_active', 'created_at']))->id;
        }

        $fields = [];
        foreach ($rows['vendor_doc_fields'] as $row) {
            $label = $this->translated($row['label']);
            $description = $this->translated($row['description'] ?? '');
            $fields[$row['id']] = VendorDocumentField::firstOrCreate(['legacy_id' => $row['id']], [
                'label_en' => $label['en'], 'label_id' => $label['id'],
                'description_en' => $description['en'] ?: null, 'description_id' => $description['id'] ?: null,
            ] + Arr::only($row, ['template_url', 'vendor_type', 'is_required', 'sort_order', 'is_active', 'created_at']))->id;
        }

        $vendors = [];
        $newVendors = 0;
        foreach ($rows['vendors'] as $row) {
            $registration = VendorRegistration::firstOrCreate(['legacy_vendor_id' => $row['id']], [
                'reference_no' => 'VND-L-' . str_pad((string) $row['id'], 6, '0', STR_PAD_LEFT),
                'source' => 'legacy', 'status' => $row['status'] === 'pending' ? 'submitted' : $row['status'],
                'completed_at' => match ($row['status']) {
                    'verified' => $row['verified_at'] ?: $row['updated_at'],
                    'rejected' => $row['updated_at'],
                    default => null,
                },
            ] + Arr::only($row, array_merge(array_keys(VendorOnboardingService::REQUIRED_B2B), [
                'created_at', 'updated_at', 'submitted_at', 'admin_note', 'vendor_type',
            ])));
            $email = VendorAccount::normalizeEmail($row['email']);
            $account = VendorAccount::firstOrCreate(['registration_id' => $registration->id], [
                'email' => $email, 'password' => $row['password'],
                'email_verified_at' => $row['email_verified'] ? ($row['email_verified_at'] ?: $row['created_at']) : null,
            ] + Arr::only($row, ['created_at', 'updated_at']));
            $vendors[$row['id']] = $registration;
            $newVendors += (int) $account->wasRecentlyCreated;
        }

        $answerCount = 0;
        foreach ($rows['vendor_answers'] as $row) {
            $registration = $vendors[$row['vendor_id']];
            // Rows under an existing registration belong to HCM after the initial migration.
            if (!$registration->wasRecentlyCreated) {
                continue;
            }
            VendorAnswer::create(['registration_id' => $registration->id, 'question_id' => $questions[$row['question_id']]]
                + Arr::only($row, ['answer', 'created_at', 'updated_at']));
            $answerCount++;
        }

        $logCount = 0;
        foreach ($rows['vendor_status_log'] as $row) {
            $registration = $vendors[$row['vendor_id']];
            if (!$registration->wasRecentlyCreated) {
                continue;
            }
            VendorStatusLog::create([
                'registration_id' => $registration->id, 'legacy_id' => $row['id'],
                'actor_name' => $row['changed_by'], 'visible_to_vendor' => true,
            ] + Arr::only($row, ['from_status', 'to_status', 'note', 'created_at']));
            $logCount++;
        }

        $documents = $copied = 0;
        foreach ($rows['vendor_documents'] as $row) {
            $registration = $vendors[$row['vendor_id']];
            $record = VendorDocument::where('legacy_id', $row['id'])->lockForUpdate()->first();
            if (!$record && !$registration->wasRecentlyCreated) {
                continue;
            }
            if (!$record) {
                $record = VendorDocument::create([
                    'legacy_id' => $row['id'], 'legacy_filename' => $row['filename'],
                    'registration_id' => $registration->id, 'field_id' => $fields[$row['field_id']],
                    'original_name' => $row['original_name'] ?: $row['filename'], 'size' => $row['file_size'],
                    'mime' => $row['mime_type'], 'review_status' => $row['status'], 'review_note' => $row['admin_note'],
                    'created_at' => $row['uploaded_at'], 'updated_at' => $row['uploaded_at'],
                ]);
                $documents++;
            } elseif ($record->legacy_filename === null) {
                VendorDocument::withoutTimestamps(fn () => $record->update(['legacy_filename' => $row['filename']]));
            }
            if (isset($files[$row['id']]) && !$record->path) {
                $this->copyFile($record, $files[$row['id']], $disk);
                $copied++;
            }
        }

        return [
            'Accounts added' => $newVendors, 'Answers added' => $answerCount, 'History rows added' => $logCount,
            'Document records added' => $documents, 'Files copied' => $copied,
            'Imported documents without files' => VendorDocument::whereNotNull('legacy_id')->whereNull('path')->count(),
        ];
    }

    private function repair(array $files, FilesystemAdapter $disk): array
    {
        $count = 0;
        foreach (VendorDocument::whereIn('legacy_id', array_keys($files))->whereNull('path')->lockForUpdate()->get() as $record) {
            $this->copyFile($record, $files[$record->legacy_id], $disk);
            $count++;
        }

        return ['Files restored' => $count];
    }

    private function copyFile(VendorDocument $record, array $file, FilesystemAdapter $disk): void
    {
        if ((int) $record->size !== filesize($file['path'])) {
            throw new RuntimeException('Recovery file size does not match legacy document #' . $record->legacy_id . '.');
        }
        $path = 'vendor-onboarding/' . $record->registration_id . '/legacy/' . $record->legacy_id . '-' . $file['digest'];
        $published = $disk->exists($path);
        if (!$published) {
            $this->writtenFiles[] = $path;
            $stream = fopen($file['path'], 'rb');
            if (!$stream) {
                throw new RuntimeException('Could not read legacy document #' . $record->legacy_id . '.');
            }
            try {
                if (!$disk->put($path, $stream, 'private')) {
                    throw new RuntimeException('Could not store legacy document #' . $record->legacy_id . '.');
                }
            } finally {
                fclose($stream);
            }
        }

        if ($disk->size($path) !== (int) $record->size || hash_file('sha256', $disk->path($path)) !== $file['digest']) {
            throw new RuntimeException('Private file checksum mismatch for legacy document #' . $record->legacy_id . '.');
        }
        $record->update(['path' => $path, 'sha256' => $file['digest']]);
    }

    private function translated(string $text): array
    {
        $key = preg_replace('/\s+/u', ' ', trim(str_replace("\u{2060}", '', $text)));
        return $this->translations[$key] ?? ['id' => $text, 'en' => $text];
    }

    private function disableDefaultCatalog(): void
    {
        foreach (require database_path('data/vendor_onboarding_questions.php') as $default) {
            VendorQuestion::whereNull('legacy_id')->whereColumn('created_at', 'updated_at')
                ->whereNull('category_id')->where('vendor_type', 'all')->where('is_required', false)
                ->where('text_en', $default['text_en'])->where('text_id', $default['text_id'])
                ->where('type', $default['type'])->where('sort_order', $default['sort_order'])
                ->get()->filter(fn ($q) => $q->options === $default['options'])->each->update(['is_active' => false]);
        }

        $labels = [
            'Business Identification Number (NIB)', 'Company Tax ID (NPWP)', 'Deed of Incorporation',
            'Latest Company Deed of Amendment', 'Company Management Structure', 'Trading Business License (SIUP)',
            'Business Domicile Certificate (SKDU)', 'National Identity Card of Directors / Commissioners (KTP)',
            'Company Profile', 'Anti-Bribery and Anti-Corruption Declaration', 'National Identity Card (KTP)', 'Tax ID (NPWP)',
            'Curriculum Vitae (CV)', 'Family Card (KK)', 'Diploma', 'Other Legal Documents',
        ];
        VendorDocumentField::whereNull('legacy_id')->whereColumn('created_at', 'updated_at')
            ->whereNull('template_url')->whereNull('description_en')->whereNull('description_id')
            ->whereIn('label_en', $labels)->update(['is_active' => false]);
    }
}
