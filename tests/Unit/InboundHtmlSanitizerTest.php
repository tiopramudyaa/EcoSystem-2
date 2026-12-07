<?php

namespace Tests\Unit;

use App\Services\MessageHtmlSanitizerService as Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * HTML dari pihak luar (email masuk, staging, catatan Lite) dulu disimpan mentah ke
 * message_html lalu dirender lewat innerHTML di halaman tiket (XSS tersimpan di sesi staf).
 * Tidak menyentuh database.
 */
class InboundHtmlSanitizerTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function attacks(): array
    {
        return [
            'script tag'      => ['<p>hi</p><script>alert(1)</script>'],
            'img onerror'     => ['<img src=x onerror="fetch(\'/api/x\')">'],
            'svg onload'      => ['<svg onload=alert(1)></svg>'],
            'javascript href' => ['<a href="javascript:alert(1)">click</a>'],
            'data html href'  => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
            'iframe'          => ['<iframe src="https://evil.example"></iframe>'],
            'form'            => ['<form action="https://evil.example"><input name=p></form>'],
            'onclick'         => ['<p onclick="alert(1)" onmouseover="alert(2)">x</p>'],
            'style block'     => ['<style>body{display:none}</style><p>t</p>'],
            'css expression'  => ['<div style="width:expression(alert(1))">x</div>'],
            'object embed'    => ['<object data="x.swf"></object><embed src="x.swf">'],
            'svg data image'  => ['<img src="data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9YWxlcnQoMSk+">'],
        ];
    }

    #[DataProvider('attacks')]
    public function test_attack_payloads_are_neutralised(string $html): void
    {
        $out = strtolower(Sanitizer::sanitizeInbound($html));

        foreach (['<script', 'onerror', 'onload', 'onclick', 'onmouseover', 'javascript:', '<iframe', '<form',
            '<input', '<style', 'expression(', '<object', '<embed', 'data:text/html', 'data:image/svg'] as $needle) {
            $this->assertStringNotContainsString($needle, $out, "'{$needle}' lolos dari: {$html}");
        }
    }

    public function test_class_id_and_name_are_removed_so_an_email_cannot_restyle_the_app(): void
    {
        $out = Sanitizer::sanitizeInbound('<div class="fixed inset-0 z-[9999] bg-white" id="currentUser" name="x">overlay</div>');

        $this->assertStringNotContainsString('class=', $out);
        $this->assertStringNotContainsString('id=', $out);
        $this->assertStringNotContainsString('name=', $out);
        $this->assertStringContainsString('overlay', $out);
    }

    public function test_position_fixed_is_removed_from_inline_style(): void
    {
        $out = Sanitizer::sanitizeInbound('<div style="position:fixed;top:0;left:0;z-index:99999">x</div>');

        $this->assertStringNotContainsString('position', $out);
        $this->assertStringNotContainsString('z-index', $out);
    }

    public function test_links_open_in_a_new_tab_without_access_to_the_opener(): void
    {
        $out = Sanitizer::sanitizeInbound('<a href="https://example.com">x</a>');

        $this->assertStringContainsString('target="_blank"', $out);
        $this->assertStringContainsString('noopener', $out);
    }

    public function test_cid_inline_images_survive_so_attachment_replacement_still_works(): void
    {
        $out = Sanitizer::sanitizeInbound('<img src="cid:image001.png@01D9" width="120" alt="logo">');

        $this->assertStringContainsString('src="cid:image001.png@01D9"', $out);
        $this->assertStringNotContainsString('cid-placeholder', $out);
    }

    public function test_real_world_email_formatting_is_kept(): void
    {
        $html = '<div style="font-family:Calibri,sans-serif;font-size:11pt;color:#1f3864"><b>Dear Team,</b>'
            . '<table border="1" cellpadding="4" width="600" bgcolor="#f2f2f2"><tr><td align="center" colspan="2" style="background-color:#ffeeaa;padding:4px">Cell</td></tr></table>'
            . '<font face="Arial" size="3">legacy</font><ul><li>one</li></ul><blockquote>quoted</blockquote>'
            . '<a href="mailto:a@b.com">mail</a><img src="/storage/ticket-attachments/a.png"></div>';

        $out = Sanitizer::sanitizeInbound($html);

        foreach (['font-size:11pt', 'font-family:Calibri', '<table', 'bgcolor="#f2f2f2"', 'colspan="2"', 'background-color:#ffeeaa',
            '<font', '<ul>', '<blockquote>', 'mailto:a@b.com', '/storage/ticket-attachments/a.png'] as $kept) {
            $this->assertStringContainsString($kept, $out, "'{$kept}' hilang");
        }
    }

    public function test_valid_png_data_image_is_kept(): void
    {
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

        $this->assertStringContainsString('data:image/png;base64,' . $png, Sanitizer::sanitizeInbound('<img src="data:image/png;base64,' . $png . '" alt="">'));
    }

    public function test_editor_output_passes_through_unchanged(): void
    {
        $editor = Sanitizer::sanitize('<p><strong style="color: rgb(0,0,255)">@Nama</strong> hi</p>');

        $this->assertSame($editor, Sanitizer::sanitizeInbound($editor));
    }

    public function test_null_and_empty_input(): void
    {
        $this->assertSame('', Sanitizer::sanitizeInbound(null));
        $this->assertSame('', Sanitizer::sanitizeInbound(''));
    }
}
