<?php

namespace App\Console\Commands;

use App\Models\Legal\SalesCompliance\SalesAccount;
use App\Models\Legal\SalesCompliance\SalesComplianceQuestion;
use App\Models\Legal\SalesCompliance\SalesComplianceRequest;
use App\Services\Legal\SalesComplianceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use RuntimeException;
use Throwable;

class ImportLegacySales extends Command
{
    protected $signature = 'sales:import-legacy
        {--source=/www/wwwroot/sales.eclectic.co.id : Directory of the legacy portal}
        {--files= : Directory containing recovered files if absent from the live uploads directory}
        {--apply : Write the snapshot to HCM}
        {--allow-missing-files : Store attachment metadata for missing binaries}';

    protected $description = 'Read a legacy sales snapshot and import it into Sales Compliance';

    public function handle(SalesComplianceService $workflow): int
    {
        $source = realpath($this->option('source'));
        if (!$source || !is_file($source . '/config.php')) {
            $this->error('Legacy portal configuration is unavailable.');
            return self::FAILURE;
        }

        $written = [];
        $disk = Storage::disk(SalesComplianceService::DISK);
        try {
            [$accounts, $snapshot] = $this->readSnapshot($source);
            $snapshot = array_map(collect(...), $snapshot);

            $files = [];
            $missing = [];
            foreach ($snapshot['sales_attachments'] as $file) {
                $name = basename(str_replace('\\', '/', (string) parse_url($file['filename'], PHP_URL_PATH)));
                foreach (array_filter([$source . '/uploads/sales', $this->option('files')]) as $directory) {
                    $candidate = rtrim($directory, '/') . '/' . $name;
                    if ($name !== '' && is_file($candidate) && !is_link($candidate) && filesize($candidate) === (int) $file['file_size']) {
                        $files[$file['id']] = ['path' => $candidate, 'checksum' => hash_file('sha256', $candidate)];
                        break;
                    }
                }
                if (!isset($files[$file['id']])) {
                    $missing[] = $file['id'];
                }
            }

            $this->line('Accounts: ' . count($accounts));
            foreach ($snapshot as $table => $rows) {
                $this->line($table . ': ' . $rows->count());
            }
            $this->line('Available attachment binaries: ' . count($files));
            if ($missing) {
                $this->warn('Missing or size-mismatched attachments: ' . implode(', ', $missing));
                if (!$this->option('allow-missing-files')) {
                    return self::FAILURE;
                }
            }
            if (!$this->option('apply')) {
                return self::SUCCESS;
            }

            $stats = DB::transaction(function () use ($accounts, $snapshot, $files, $workflow, $disk, &$written) {
                $accountIds = [];
                foreach ($accounts as $user) {
                    $account = SalesAccount::firstWhere('legacy_id', $user['id']);
                    if (!$account) {
                        $account = SalesAccount::create([
                            'legacy_id' => $user['id'], 'name' => $user['full_name'],
                            'email' => SalesAccount::normalizeEmail($user['email']),
                            'password' => password_get_info($user['password'])['algo']
                                ? $user['password'] : password_hash(Str::random(64), PASSWORD_BCRYPT),
                            'email_verified_at' => $user['verified_at'],
                            'created_at' => $user['created_at'], 'updated_at' => $user['updated_at'],
                        ]);
                    }
                    $accountIds[$user['id']] = $account->id;
                }

                $questionIds = [];
                $translations = [];
                $questions = $snapshot['sales_questions']->keyBy('id');
                foreach ($questions as $row) {
                    $question = SalesComplianceQuestion::firstWhere('legacy_id', $row['id'])
                        ?? SalesComplianceQuestion::whereNull('legacy_id')->where('text_id', $row['question'])->first();
                    $question ??= SalesComplianceQuestion::create($this->questionData($row) + ['is_active' => false, 'is_required' => false]);
                    if (!$question->legacy_id) {
                        $question->update(['legacy_id' => $row['id']]);
                    }
                    $questionIds[$row['id']] = $question->id;
                    $translations[$row['id']] = $question->text_en;
                }

                $answers = $snapshot['sales_answers']->groupBy('approval_id');
                $attachments = $snapshot['sales_attachments']->groupBy('approval_id');
                $logs = $snapshot['sales_approval_log']->groupBy('approval_id');
                $imported = 0;
                foreach ($snapshot['sales_approvals'] as $row) {
                    $existing = SalesComplianceRequest::firstWhere('legacy_id', $row['id']);
                    if ($existing) {
                        foreach ($attachments->get($row['id'], []) as $file) {
                            $attachment = $existing->attachments()->where('legacy_id', $file['id'])->where('path', '')->first();
                            if ($attachment && isset($files[$file['id']])) {
                                $attachment->update(['path' => $this->copyFile($existing, $files[$file['id']], $disk, $written, $file['id'])]);
                            }
                        }
                        continue;
                    }
                    $deal = $this->importRequest($row, $accountIds[$row['user_id']]);
                    foreach ($answers->get($row['id'], []) as $answer) {
                        $deal->answers()->create([
                            'question_id' => $questionIds[$answer['question_id']], 'answer' => $answer['answer'],
                            'question_snapshot' => array_replace($this->questionData($questions[$answer['question_id']]), ['text_en' => $translations[$answer['question_id']]]),
                            'created_at' => $answer['created_at'], 'updated_at' => $answer['updated_at'],
                        ]);
                    }
                    foreach ($attachments->get($row['id'], []) as $file) {
                        $path = '';
                        $local = $files[$file['id']] ?? null;
                        if ($local) {
                            $path = $this->copyFile($deal, $local, $disk, $written, $file['id']);
                        }
                        $deal->attachments()->create([
                            'legacy_id' => $file['id'], 'file_type' => Str::after($file['file_type'], 'attachment_'), 'original_name' => $file['original_name'],
                            'path' => $path, 'size' => $file['file_size'], 'mime' => $file['mime_type'],
                            'verified_at' => $file['verified_at'], 'verified_by' => $file['verified_by'],
                            'created_at' => $file['uploaded_at'], 'updated_at' => $file['uploaded_at'],
                        ]);
                    }
                    foreach ($logs->get($row['id'], []) as $log) {
                        $deal->logs()->create([
                            'from_status' => $log['from_status'], 'to_status' => $log['to_status'],
                            'note' => $log['note'], 'actor_name' => $log['changed_by'],
                            'created_at' => $log['created_at'], 'updated_at' => $log['created_at'],
                        ]);
                    }
                    if (in_array($row['status'], ['submitted', 'pending'], true)) {
                        $result = $workflow->resumeImportedReview($deal, $row['status']);
                        if (!$result['ok']) {
                            throw new RuntimeException($result['reason']);
                        }
                    }
                    $imported++;
                }

                return $imported;
            });
        } catch (Throwable $exception) {
            $disk->delete($written);
            $this->error('Import failed: ' . ($exception instanceof RuntimeException && !$exception instanceof \PDOException
                ? $exception->getMessage() : $exception::class));
            return self::FAILURE;
        }

        $this->info("New requests: {$stats}");
        return self::SUCCESS;
    }

    private function copyFile(SalesComplianceRequest $deal, array $source, $disk, array &$written, int $legacyId): string
    {
        $path = "sales-compliance/{$deal->id}/" . Str::random(40);
        $stream = fopen($source['path'], 'rb');
        if (!$stream) {
            throw new RuntimeException('Cannot open attachment ID ' . $legacyId);
        }
        try {
            $written[] = $path;
            if (!$disk->put($path, $stream) || hash_file('sha256', $disk->path($path)) !== $source['checksum']) {
                throw new RuntimeException('Attachment checksum mismatch for ID ' . $legacyId);
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    private function readSnapshot(string $source): array
    {
        // Run the old portal bootstrap in its own PHP process to avoid collisions with Laravel helpers.
        $reader = <<<'PHP'
            ob_start();
            require $argv[1] . '/config.php';
            ob_end_clean();
            $db = getDB();
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            try {
                $accounts = $db->query("SELECT u.*, (SELECT MIN(t.created_at) FROM sales_email_tokens t
                    WHERE t.user_id = u.id AND t.type = 'verify' AND t.used = 1) AS verified_at
                    FROM sales_users u ORDER BY u.id")->fetchAll(PDO::FETCH_ASSOC);
                $snapshot = [];
                foreach (['sales_approvals', 'sales_questions', 'sales_answers', 'sales_attachments', 'sales_approval_log'] as $table) {
                    $snapshot[$table] = $db->query("SELECT * FROM {$table} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
                }
                echo json_encode([$accounts, $snapshot], JSON_THROW_ON_ERROR);
            } finally {
                $db->exec('ROLLBACK');
            }
            PHP;

        $process = new Process([PHP_BINARY, '-r', $reader, $source], $source, timeout: 30);
        if ($process->run() !== 0) {
            throw new RuntimeException('Could not read the legacy database snapshot.');
        }

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function questionData(array $row): array
    {
        return [
            'section' => $row['section'], 'text_id' => $row['question'], 'text_en' => $row['question'],
            'type' => $row['type'], 'options' => json_decode($row['options'] ?? 'null', true), 'sort_order' => $row['sort_order'],
        ];
    }

    private function importRequest(array $row, int $accountId): SalesComplianceRequest
    {
        $status = match ($row['status']) {
            'approved', 'rejected' => $row['status'],
            default => 'draft',
        };
        $data = array_intersect_key($row, array_flip([
            'project_name', 'customer_name', 'pic_name', 'meeting_location', 'hospitality_detail',
            'price_justification', 'payment_method', 'contract_date', 'submitted_at', 'created_at', 'updated_at',
        ]));
        $details = array_intersect_key($row, array_flip([
            'sales_name', 'sales_title', 'compliance_name', 'compliance_title', 'sign_date', 'compliance_note',
            'final_price', 'mrp_price', 'contract_value', 'documents_received', 'status',
        ]));
        foreach (['final_price', 'mrp_price', 'contract_value'] as $field) {
            $data[$field] = $this->amount($row[$field]);
        }

        return SalesComplianceRequest::create($data + [
            'legacy_id' => $row['id'], 'legacy_details' => $details,
            'request_no' => 'SCA-LEGACY-' . $row['id'], 'sales_account_id' => $accountId,
            'status' => $status, 'has_meeting' => $row['has_meeting'] === 'ya',
            'has_hospitality' => $row['has_hospitality'] === 'ya',
            'documents_received' => json_decode($row['documents_received'] ?? 'null', true) ?: [],
            'completed_at' => $status === 'approved' ? $row['approved_at'] : ($status === 'rejected' ? $row['updated_at'] : null),
        ]);
    }

    private function amount(?string $value): ?string
    {
        $value = preg_replace('/^Rp\s*|\s+/iu', '', trim($value ?? ''));
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $value)) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } elseif (preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/', $value)) {
            $value = str_replace(',', '', $value);
        } elseif (preg_match('/^\d+,\d{1,2}$/', $value)) {
            $value = str_replace(',', '.', $value);
        }

        return preg_match('/^\d{1,18}(?:\.\d{1,2})?$/', $value) ? $value : null;
    }
}
