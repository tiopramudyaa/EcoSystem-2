<?php

namespace App\Support\Compliance;

use DOMDocument;
use DOMElement;

class HtmlSanitizer
{
    private const ALLOWED = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4',
        'blockquote', 's', 'strike', 'a', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'figure', 'figcaption', 'img', 'iframe',
    ];

    private const DROP = ['script', 'style', 'head', 'template', 'svg', 'math', 'object', 'embed', 'noscript'];

    public static function clean(?string $html, bool $preserveEmbedDimensions = false): string
    {
        if (trim((string) $html) === '') {
            return '';
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }

        foreach (iterator_to_array($body->getElementsByTagName('*')) as $element) {
            $tag = $element->tagName;
            if (in_array($tag, self::DROP, true)) {
                $element->parentNode?->removeChild($element);
            } elseif (!in_array($tag, self::ALLOWED, true)) {
                $parent = $element->parentNode;
                if ($parent) {
                    while ($element->firstChild) {
                        $parent->insertBefore($element->firstChild, $element);
                    }
                    $parent->removeChild($element);
                }
            } else {
                self::allowAttributes($element, $preserveEmbedDimensions);
            }
        }

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    public static function embedUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user'], $parts['pass'])
            || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $query = [];
        parse_str($parts['query'] ?? '', $query);

        if ($host === 'docs.google.com' && preg_match('~^/presentation/d/(?:e/)?[A-Za-z0-9_-]+/(?:pubembed|embed)$~D', $path)) {
            $options = array_intersect_key($query, array_flip(['start', 'loop', 'delayms', 'slide']));
            $options = array_filter($options, fn ($value) => is_string($value) && preg_match('/^[A-Za-z0-9_.-]{1,50}$/D', $value));

            return 'https://'.$host.$path.($options === [] ? '' : '?'.http_build_query($options));
        }
        if ($host === 'drive.google.com' && preg_match('~^/file/d/([A-Za-z0-9_-]+)/(?:preview|view)/?$~D', $path, $match)) {
            $key = $query['resourcekey'] ?? null;
            $suffix = is_string($key) && preg_match('/^[A-Za-z0-9_-]+$/D', $key) ? '?resourcekey='.$key : '';

            return "https://drive.google.com/file/d/{$match[1]}/preview".$suffix;
        }
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'www.youtube-nocookie.com', 'youtu.be'], true)) {
            $id = $path === '/watch' ? ($query['v'] ?? null) : preg_replace('~^/(?:embed/|shorts/)?~', '', $path);
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
                return 'https://www.youtube-nocookie.com/embed/'.$id;
            }
        }
        if (in_array($host, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('~^/(?:video/)?([0-9]+)$~D', $path, $match)) {
            return 'https://player.vimeo.com/video/'.$match[1];
        }

        return null;
    }

    private static function allowAttributes(DOMElement $element, bool $preserveEmbedDimensions): void
    {
        $previous = [];
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $previous[$attribute->name] = trim($attribute->value);
            $element->removeAttributeNode($attribute);
        }

        if ($element->tagName === 'a') {
            $href = $previous['href'] ?? '';
            if (self::isWebUrl($href) || preg_match('~^mailto:[^\x00-\x20]+$~iD', $href)) {
                $element->setAttribute('href', $href);
                $element->setAttribute('target', '_blank');
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        } elseif ($element->tagName === 'iframe') {
            $url = self::embedUrl($previous['src'] ?? '');
            if ($url === null) {
                $element->parentNode?->removeChild($element);

                return;
            }
            $element->setAttribute('src', $url);
            $element->setAttribute('title', ($previous['title'] ?? '') ?: 'Compliance media');
            $element->setAttribute('loading', 'lazy');
            $element->setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
            $element->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            $element->setAttribute('allowfullscreen', 'allowfullscreen');
            if ($preserveEmbedDimensions) {
                foreach (['width', 'height'] as $dimension) {
                    $value = $previous[$dimension] ?? '';
                    if (preg_match('/^(?:[1-9][0-9]{0,3}|[1-9][0-9]?%|100%)$/D', $value)) {
                        $element->setAttribute($dimension, $value);
                    }
                }
            }
        } elseif ($element->tagName === 'img') {
            $url = $previous['src'] ?? '';
            if (!self::isWebUrl($url) && !preg_match('~^/compliance/media/[a-f0-9]{64}\.(?:jpg|png|gif|webp)$~D', $url)) {
                $element->parentNode?->removeChild($element);

                return;
            }
            $element->setAttribute('src', $url);
            $element->setAttribute('alt', $previous['alt'] ?? '');
            $element->setAttribute('loading', 'lazy');
            if (preg_match('/^\d{1,3}$/D', $previous['data-width'] ?? '')) {
                $width = max(20, min(100, (int) $previous['data-width']));
                $element->setAttribute('data-width', (string) $width);
                $element->setAttribute('style', "width:{$width}%");
            }
        }
    }

    private static function isWebUrl(string $url): bool
    {
        $parts = parse_url($url);

        return !preg_match('/[\x00-\x20\\\\]/', $url) && $parts
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
