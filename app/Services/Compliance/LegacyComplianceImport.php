<?php

namespace App\Services\Compliance;

use App\Support\Compliance\ArticleMedia;
use App\Support\Compliance\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LegacyComplianceImport
{
    private const MAP = 'compliance_legacy_imports';

    private const TABLES = [
        'categories' => 'compliance_categories',
        'articles' => 'compliance_articles',
        'rules' => 'compliance_rules',
        'sessions' => 'compliance_sessions',
        'compliance' => 'compliance_alerts',
    ];

    private const COLUMNS = [
        'categories' => ['slug', 'name', 'icon', 'color', 'description', 'sort_order', 'is_active'],
        'articles' => ['category_id', 'title', 'summary', 'content', 'tags', 'is_featured', 'is_active', 'views', 'created_at', 'updated_at'],
        'rules' => ['category_id', 'type', 'title', 'description', 'severity', 'sort_order', 'is_active', 'created_at', 'updated_at'],
        'sessions' => ['title', 'description', 'session_date', 'start_time', 'end_time', 'duration_min', 'session_type', 'status', 'facilitator', 'location', 'notes', 'recording_url', 'material_url', 'created_at', 'updated_at'],
        'compliance' => ['icon', 'title', 'description', 'color_type', 'sort_order', 'is_active', 'created_at', 'updated_at'],
    ];

    private const OPTIONS = [
        'rules' => ['severity' => 'rule_severity'],
        'sessions' => ['status' => 'session_status', 'session_type' => 'session_period'],
        'compliance' => ['color_type' => 'alert_color'],
    ];

    public function run(string $snapshot, bool $apply): array
    {
        $raw = file_get_contents($snapshot);
        $source = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (($source['version'] ?? null) !== 1 || ($source['source'] ?? null) !== 'adm.eclectic.co.id') {
            throw new RuntimeException('Unrecognized Compliance snapshot.');
        }

        $files = $this->files($source['files']);
        $data = $this->transform($source['tables'], $files);
        $batch = (string) Str::uuid();
        $createdFiles = [];
        try {
            return DB::transaction(function () use ($apply, $batch, $data, $files, $raw, &$createdFiles) {
                $result = ['batch' => $apply ? $batch : null, 'snapshot_sha256' => hash('sha256', $raw), 'entities' => []];
                $categories = [];
                foreach (self::TABLES as $entity => $table) {
                    $counts = ['source' => count($data[$entity]), 'created' => 0, 'linked' => 0, 'skipped' => 0];
                    foreach ($data[$entity] as [$key, $row, $metadata]) {
                        $existing = $this->mapping($entity, $key);
                        if ($existing !== null) {
                            $counts['skipped']++;
                            if ($entity === 'categories') {
                                $categories[$key] = (int) $existing->target_key;
                            }
                            continue;
                        }

                        $target = null;
                        if ($entity === 'categories') {
                            $target = DB::table($table)->where('slug', $row['slug'])->value('id');
                        } elseif (isset($row['category_id'])) {
                            $row['category_id'] = $categories[(string) $row['category_id']] ?? null;
                            if ($apply && !$row['category_id']) {
                                throw new RuntimeException('An imported category is unavailable.');
                            }
                        }
                        $created = $target === null;
                        $counts[$created ? 'created' : 'linked']++;
                        if ($apply) {
                            if ($created) {
                                $target = DB::table($table)->insertGetId($row);
                            }
                            $saved = DB::table($table)->find($target);
                            if (!$saved) {
                                throw new RuntimeException("Imported $entity record was not found.");
                            }
                            $this->remember($entity, $key, (string) $target, $batch, $created, $this->hash($saved), $metadata);
                        }
                        if ($entity === 'categories') {
                            $categories[$key] = $target;
                        }
                    }
                    $result['entities'][$entity] = $counts;
                }

                $media = ['source' => count($files), 'created' => 0, 'linked' => 0, 'skipped' => 0];
                $plannedMedia = [];
                foreach ($files as $path => [$name, $bytes]) {
                    if ($this->mapping('media', $path)) {
                        if (hash('sha256', Storage::disk('local')->get(ArticleMedia::DIRECTORY.$name) ?? '') !== hash('sha256', $bytes)) {
                            throw new RuntimeException('Imported media is missing or has changed.');
                        }
                        $media['skipped']++;

                        continue;
                    }
                    $created = !isset($plannedMedia[$name]) && !Storage::disk('local')->exists(ArticleMedia::DIRECTORY.$name);
                    $plannedMedia[$name] = true;
                    if ($apply) {
                        $created = ArticleMedia::put($name, $bytes);
                        if ($created) {
                            $createdFiles[] = $name;
                        }
                        $this->remember('media', $path, $name, $batch, $created, hash('sha256', $bytes), ['legacy_path' => $path]);
                    }
                    $media[$created ? 'created' : 'linked']++;
                }
                $result['entities']['media'] = $media;

                return $result;
            });
        } catch (\Throwable $error) {
            foreach ($createdFiles as $name) {
                Storage::disk('local')->delete(ArticleMedia::DIRECTORY.$name);
            }

            throw $error;
        }
    }

    public function rollback(string $batch): int
    {
        $media = [];
        $count = DB::transaction(function () use ($batch, &$media) {
            $rows = DB::table(self::MAP)->where('batch', $batch)->orderByDesc('id')->get();
            if ($rows->isEmpty()) {
                throw new RuntimeException('Unknown import batch.');
            }
            foreach ($rows as $row) {
                if (!$row->created_target) {
                    continue;
                }
                if ($row->entity === 'media') {
                    $media[] = $row->target_key;

                    continue;
                }
                $table = self::TABLES[$row->entity];
                $current = DB::table($table)->where('id', $row->target_key)->lockForUpdate()->first();
                if ($current && $this->hash($current) !== $row->fingerprint) {
                    throw new RuntimeException("An imported {$row->entity} record changed. Rollback stopped.");
                }
                if ($row->entity === 'categories'
                    && (DB::table('compliance_articles')->where('category_id', $row->target_key)->exists()
                        || DB::table('compliance_rules')->where('category_id', $row->target_key)->exists())) {
                    throw new RuntimeException('An imported category is now in use. Rollback stopped.');
                }
                DB::table($table)->delete($row->target_key);
            }

            return DB::table(self::MAP)->where('batch', $batch)->delete();
        });
        foreach ($media as $name) {
            if (!DB::table(self::MAP)->where('entity', 'media')->where('target_key', $name)->exists()
                && !DB::table('compliance_articles')->where('content', 'like', '%'.ArticleMedia::url($name).'%')->exists()) {
                Storage::disk('local')->delete(ArticleMedia::DIRECTORY.$name);
            }
        }

        return $count;
    }

    private function files(array $files): array
    {
        $result = [];
        foreach ($files as $file) {
            $path = $file['path'];
            $bytes = base64_decode($file['data'], true);
            if (!preg_match('~^/uploads/compliance_articles/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_.-]+)+$~D', $path)
                || in_array('..', explode('/', $path), true) || strlen($path) > 190 || isset($result[$path])
                || $bytes === false || hash('sha256', $bytes) !== $file['sha256']) {
                throw new RuntimeException('Invalid legacy media path or checksum.');
            }
            $result[$path] = [ArticleMedia::name($bytes, $file['mime']), $bytes];
        }

        return $result;
    }

    private function transform(array $tables, array $files): array
    {
        $paths = [];
        foreach ($files as $path => [$name]) {
            $paths[$path] = $paths['https://adm.eclectic.co.id'.$path] = ArticleMedia::url($name);
        }
        $data = [];
        $categories = array_column($tables['categories'], 'id');
        foreach (self::COLUMNS as $entity => $columns) {
            $data[$entity] = [];
            foreach ($tables[$entity] as $record) {
                $key = (string) $record['id'];
                if (!ctype_digit($key) || isset($data[$entity][$key])) {
                    throw new RuntimeException('Invalid or duplicate legacy record.');
                }
                $row = array_intersect_key($record, array_flip($columns));
                if (count($row) !== count($columns)) {
                    throw new RuntimeException("Incomplete legacy $entity record.");
                }
                if (isset($row['category_id']) && !in_array($row['category_id'], $categories)) {
                    throw new RuntimeException("A legacy $entity record has an unknown category.");
                }
                foreach (self::OPTIONS[$entity] ?? [] as $field => $list) {
                    if (!DB::table('compliance_options')->where('list', $list)->where('key', $row[$field])->exists()) {
                        throw new RuntimeException("Unmapped Compliance option in $field.");
                    }
                }
                if ($entity === 'articles') {
                    $html = strtr($row['content'], $paths);
                    $row['content'] = HtmlSanitizer::clean($html);
                    if (preg_match_all('/<iframe\b/i', $html) !== preg_match_all('/<iframe\b/i', $row['content'])
                        || preg_match_all('/<img\b/i', $html) !== preg_match_all('/<img\b/i', $row['content'])
                        || preg_match('~(?:src|href)=["\x27][^"\x27]*?/uploads/compliance_articles/~i', $row['content'])) {
                        throw new RuntimeException("Media could not be preserved for legacy article $key.");
                    }
                }
                $metadata = array_diff_key($record, array_flip($columns)) + ['id' => $key];
                $data[$entity][$key] = [$key, $row, $metadata];
            }
        }

        return $data;
    }

    private function mapping(string $entity, string $key): ?object
    {
        return DB::table(self::MAP)->where('entity', $entity)->where('source_key', $key)->first();
    }

    private function remember(string $entity, string $key, string $target, string $batch, bool $created, string $hash, array $metadata): void
    {
        DB::table(self::MAP)->insert([
            'entity' => $entity, 'source_key' => $key, 'target_key' => $target, 'batch' => $batch,
            'created_target' => $created, 'fingerprint' => $hash, 'source_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);
    }

    private function hash(object $row): string
    {
        return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
    }
}
