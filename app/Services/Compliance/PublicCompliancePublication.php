<?php

namespace App\Services\Compliance;

use App\Support\Compliance\ArticleMedia;
use App\Support\Compliance\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PublicCompliancePublication
{
    private const FIELDS = [
        'categories' => ['id', 'name', 'slug', 'description', 'icon', 'color', 'sort_order'],
        'articles' => ['id', 'category_id', 'title', 'summary', 'content', 'tags', 'is_featured', 'views', 'updated_by', 'updated_at'],
        'rules' => ['id', 'category_id', 'title', 'description', 'type', 'severity', 'sort_order', 'updated_at'],
        'compliance' => ['id', 'title', 'description', 'icon', 'color_type', 'sort_order', 'updated_at'],
        'sessions' => ['id', 'title', 'description', 'session_date', 'start_time', 'end_time', 'duration_min', 'status', 'session_type',
            'facilitator', 'location', 'notes', 'meeting_url', 'recording_url', 'material_url', 'updated_at'],
    ];

    public function prepare(array $snapshot): array
    {
        if (($snapshot['version'] ?? null) !== 1 || ($snapshot['source'] ?? null) !== 'adm.eclectic.co.id') {
            throw new RuntimeException('Invalid Compliance snapshot.');
        }

        $links = [];
        $disk = Storage::disk('local');
        foreach ($snapshot['files'] as $file) {
            $bytes = base64_decode($file['data'], true);
            if ($bytes === false || hash('sha256', $bytes) !== $file['sha256']) {
                throw new RuntimeException('Invalid media checksum in Compliance snapshot.');
            }
            $name = ArticleMedia::name($bytes, $file['mime']);
            $stored = $disk->get(ArticleMedia::DIRECTORY.$name);
            if ($stored === null || hash('sha256', $stored) !== $file['sha256']) {
                throw new RuntimeException('An imported Compliance image is unavailable.');
            }
            foreach (['', 'https://adm.eclectic.co.id', 'https://compliance.eclectic.co.id'] as $prefix) {
                $links[$prefix.$file['path']] = ArticleMedia::url($name);
            }
        }

        $catalog = ['published_from' => $snapshot['captured_at'] ?? null, 'media' => [], 'embeds' => 0];
        $categoryIds = [];
        foreach (self::FIELDS as $key => $fields) {
            $catalog[$key] = [];
            foreach ($snapshot['tables'][$key] as $row) {
                if ($key !== 'sessions' && !(bool) $row['is_active']) {
                    continue;
                }
                if (isset($row['category_id']) && !isset($categoryIds[(int) $row['category_id']])) {
                    continue;
                }

                $projected = array_intersect_key($row, array_flip($fields));
                if ($key === 'categories') {
                    $categoryIds[(int) $row['id']] = true;
                    $projected['color'] = preg_match('/^#[a-f0-9]{6}$/iD', $row['color']) ? $row['color'] : '#0F7B6C';
                } elseif ($key === 'articles') {
                    $original = strtr($row['content'], $links);
                    $html = HtmlSanitizer::clean($original, preserveEmbedDimensions: true);
                    $count = preg_match_all('/<iframe\b/i', $html);
                    if ($count !== preg_match_all('/<iframe\b/i', $original)
                        || preg_match_all('/<img\b/i', $html) !== preg_match_all('/<img\b/i', $original)) {
                        throw new RuntimeException('A published article has unsupported media.');
                    }
                    $catalog['embeds'] += $count;
                    foreach (array_unique($links) as $link) {
                        if (str_contains($html, 'src="'.$link.'"')) {
                            $name = basename($link);
                            $catalog['media'][$name] = $name;
                            $html = str_replace('src="'.$link.'"', 'src="/compliance-public/media/'.$name.'"', $html);
                        }
                    }
                    $projected['content'] = $html;
                } elseif ($key === 'sessions') {
                    foreach (['meeting_url', 'recording_url', 'material_url'] as $field) {
                        $url = trim((string) ($row[$field] ?? ''));
                        $projected[$field] = self::externalUrl($url) ? $url : '';
                    }
                }
                $catalog[$key][] = $projected;
            }
        }

        return $catalog;
    }

    public function publish(array $catalog): void
    {
        DB::table('compliance_public_catalogs')->upsert([
            ['key' => 'active', 'catalog' => json_encode($catalog, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'published_at' => now()],
        ], ['key'], ['catalog', 'published_at']);
    }

    private static function externalUrl(string $url): bool
    {
        $parts = parse_url($url);

        return $parts && !preg_match('/[\x00-\x20\\\\]/', $url)
            && in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
