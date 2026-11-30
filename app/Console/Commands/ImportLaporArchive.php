<?php

namespace App\Console\Commands;

use App\Models\WebReport;
use App\Services\WebReport\WebReportIntake;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImportLaporArchive extends Command
{
    protected $signature = 'lapor:import {attachments : Local directory containing source evidence} {--dry-run : Validate the snapshot and compare existing rows without writing}';

    protected $description = 'Read a JSON LAPOR snapshot from standard input and import it into Web Report';

    public function handle(WebReportIntake $intake): int
    {
        try {
            $directory = realpath($this->argument('attachments'));
            if (!$directory || !is_dir($directory)) {
                throw new RuntimeException('The source evidence directory is unavailable.');
            }
            $rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows)) {
                throw new RuntimeException('Expected a JSON list of source reports.');
            }
            $snapshot = $this->prepare($rows, $directory);
        } catch (Throwable $e) {
            $this->error('Snapshot validation failed. ' . ($e instanceof RuntimeException ? $e->getMessage() : $e::class));

            return self::FAILURE;
        }

        $lock = Cache::lock('lapor:archive-import', 900);
        if (!$lock->get()) {
            $this->error('Another LAPOR import is running.');

            return self::FAILURE;
        }

        $disk = Storage::disk(config('web-report.disk'));
        $written = [];
        $created = 0;
        $verified = 0;
        $currentId = null;
        try {
            DB::transaction(function () use ($snapshot, $disk, $intake, &$written, &$created, &$verified, &$currentId) {
                foreach ($snapshot as $id => $entry) {
                    $currentId = $id;
                    $report = WebReport::where('lapor_source_id', $id)->first();
                    if ($report) {
                        $this->verify($report, $entry, $disk);
                        ++$verified;
                    } elseif (!$this->option('dry-run')) {
                        $path = $this->copyEvidence($entry, $disk, $written);
                        $report = new WebReport($entry['fields'] + [
                            'tracking_code' => $intake->newCode(),
                            'channel' => WebReport::CHANNEL_WEB,
                            'lapor_origin' => WebReport::LAPOR_ARCHIVE,
                            'lapor_source_id' => $id,
                            'evidence_path' => $path,
                            'evidence_name' => $entry['name'],
                            'status' => 'new',
                            'lang' => 'id',
                        ]);
                        $report->created_at = $entry['date'];
                        $report->updated_at = $entry['date'];
                        $report->save();
                        DB::table('web_report_events')->insert([
                            'report_id' => $report->id,
                            'action' => 'imported',
                            'created_at' => now(),
                        ]);
                        $this->verify($report->refresh(), $entry, $disk);
                        ++$created;
                    }
                }
            });
        } catch (Throwable $e) {
            if ($written) {
                $disk->delete($written);
            }
            $this->error("LAPOR import failed at source ID {$currentId}. " . $e::class);

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        $attachments = count(array_filter(array_column($snapshot, 'name')));
        $this->info(sprintf(
            'Snapshot: %d reports, %d attachments. Inserted: %d. Existing verified: %d. Pending: %d.',
            count($snapshot), $attachments, $created, $verified, count($snapshot) - $created - $verified,
        ));

        return self::SUCCESS;
    }

    private function prepare(array $rows, string $directory): array
    {
        $snapshot = [];
        foreach ($rows as $row) {
            $id = is_array($row) ? filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if (!$id || isset($snapshot[$id])) {
                throw new RuntimeException('The snapshot contains an invalid or duplicate source ID.');
            }
            $date = $row['tanggal_lapor'] ?? null;
            $parsedDate = is_string($date) ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date) : false;
            if (!$parsedDate || $parsedDate->format('Y-m-d H:i:s') !== $date || (int) $parsedDate->format('Y') < 1000) {
                throw new RuntimeException("Invalid report date for source ID {$id}.");
            }

            $fields = [
                'reporter_name' => $row['nama_pelapor'] ?? null,
                'reporter_contact' => $row['kontak'] ?? null,
                'reported_name' => $row['nama_terlapor'] ?? null,
                'chronology' => $row['kronologi'] ?? null,
            ];
            if (!is_string($fields['reported_name']) || !is_string($fields['chronology'])
                || array_filter($fields, fn ($value) => $value !== null && !is_string($value))) {
                throw new RuntimeException("Invalid report fields for source ID {$id}.");
            }

            $name = $row['bukti'] ?? null;
            $source = $hash = null;
            if ($name !== null && $name !== '') {
                if (!is_string($name) || strlen($name) > 255 || basename($name) !== $name
                    || $name === '.' || $name === '..' || str_contains($name, '\\') || preg_match('/[\x00-\x1f\x7f]/', $name)) {
                    throw new RuntimeException("Invalid evidence filename for source ID {$id}.");
                }
                $source = $directory . DIRECTORY_SEPARATOR . $name;
                if (is_link($source) || !is_file($source) || !is_readable($source) || !($hash = hash_file('sha256', $source))) {
                    throw new RuntimeException("Evidence unavailable for source ID {$id}.");
                }
            }
            $snapshot[$id] = ['fields' => $fields, 'date' => $date, 'name' => $name ?: null, 'source' => $source, 'hash' => $hash];
        }

        return $snapshot;
    }

    private function copyEvidence(array $entry, FilesystemAdapter $disk, array &$written): ?string
    {
        if (!$entry['source']) {
            return null;
        }

        $stream = fopen($entry['source'], 'rb');
        if (!$stream) {
            throw new RuntimeException('Could not open source evidence.');
        }
        try {
            $path = config('web-report.directory') . '/archive/' . \Illuminate\Support\Str::uuid();
            $written[] = $path;
            if (!$disk->put($path, $stream)) {
                throw new RuntimeException('Could not store source evidence.');
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    private function verify(WebReport $report, array $entry, FilesystemAdapter $disk): void
    {
        if ($report->channel !== WebReport::CHANNEL_WEB || $report->lapor_origin !== WebReport::LAPOR_ARCHIVE
            || $report->created_at?->format('Y-m-d H:i:s') !== $entry['date']
            || $report->evidence_name !== $entry['name']) {
            throw new RuntimeException('Imported report metadata differs from the snapshot.');
        }
        foreach ($entry['fields'] as $key => $value) {
            if ($report->{$key} !== $value) {
                throw new RuntimeException('Imported report text differs from the snapshot.');
            }
        }
        if ($entry['hash'] === null && $report->evidence_path === null) {
            return;
        }
        if (!$entry['hash'] || !$report->evidence_path || !($stream = $disk->readStream($report->evidence_path))) {
            throw new RuntimeException('Imported evidence is unavailable.');
        }
        try {
            $checksum = hash_init('sha256');
            hash_update_stream($checksum, $stream);
            if (!hash_equals($entry['hash'], hash_final($checksum))) {
                throw new RuntimeException('Imported evidence checksum differs from the snapshot.');
            }
        } finally {
            fclose($stream);
        }
    }
}
