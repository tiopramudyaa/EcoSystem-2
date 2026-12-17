<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * The main layout must not go back to compiling Tailwind in the browser. The Play CDN script plus cdnjs and a blocking
 * Google Fonts sheet were the main reason every page felt slow to open. Styles come from a stylesheet built ahead of time.
 */
class LayoutAssetsTest extends TestCase
{
    private function layout(): string
    {
        return (string) file_get_contents(resource_path('views/dashboard.blade.php'));
    }

    public function test_layout_loads_no_cdn_stylesheets_or_compiler(): void
    {
        $layout = $this->layout();

        $this->assertStringNotContainsString('cdn.tailwindcss.com', $layout);
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $layout);
        $this->assertStringNotContainsString('tailwind.config', $layout, 'the in-browser compiler is gone, so its config must be too');
        $this->assertDoesNotMatchRegularExpression('#<link[^>]+rel="stylesheet"[^>]+fonts\.googleapis\.com#', preg_replace('#<noscript>.*?</noscript>#s', '', $layout),
            'Google Fonts may only be loaded without blocking (preload + swap, or inside <noscript>)');
    }

    public function test_built_stylesheet_exists_and_is_the_last_thing_in_head(): void
    {
        $css = public_path('css/tailwind-v3.css');
        $this->assertFileExists($css, 'run `npm run build:css-v3`');
        $this->assertGreaterThan(50_000, filesize($css), 'the built stylesheet looks empty');

        $layout = $this->layout();
        $headEnd = strpos($layout, '</head>');
        $link = strpos($layout, "<link rel=\"stylesheet\" href=\"{{ asset('css/tailwind-v3.css') }}");
        $this->assertNotFalse($link, 'the layout must link the built stylesheet');
        $this->assertGreaterThan(strrpos(substr($layout, 0, $headEnd), '</style>'), $link,
            'the stylesheet has to come after every custom <style> (it takes the place the CDN used to inject its own), so utilities keep winning ties');
        $this->assertSame(0, substr_count(substr($layout, $link, $headEnd - $link), '<style'), 'nothing but the link may sit between the stylesheet and </head>');
    }
}
