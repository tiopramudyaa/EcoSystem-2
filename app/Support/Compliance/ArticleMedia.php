<?php

namespace App\Support\Compliance;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ArticleMedia
{
    public const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    public const NAME = '[a-f0-9]{64}\.(?:jpg|png|gif|webp)';
    public const DIRECTORY = 'compliance-portal/media/';

    public static function name(string $bytes, string $mime): string
    {
        $image = @getimagesizefromstring($bytes);
        if (strlen($bytes) > 8 * 1024 * 1024 || !isset(self::EXTENSIONS[$mime]) || ($image['mime'] ?? null) !== $mime) {
            throw new RuntimeException('Unsupported article image.');
        }

        return hash('sha256', $bytes).'.'.self::EXTENSIONS[$mime];
    }

    public static function put(string $name, string $bytes): bool
    {
        $disk = Storage::disk('local');
        $path = self::DIRECTORY.$name;
        if ($disk->exists($path)) {
            if (hash('sha256', $disk->get($path)) !== hash('sha256', $bytes)) {
                throw new RuntimeException('Stored compliance media checksum mismatch.');
            }

            return false;
        }
        if (!$disk->put($path, $bytes, 'private')) {
            throw new RuntimeException('Unable to write compliance media.');
        }

        return true;
    }

    public static function url(string $name): string
    {
        return '/compliance/media/'.$name;
    }
}
