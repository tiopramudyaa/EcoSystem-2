<?php

namespace Tests\Unit;

use App\Services\Teams\TeamsReplyParser;
use Tests\TestCase;

/**
 * Pembacaan quote-reply dari pesan Graph (fase 2 sinkron reply Teams ke
 * EcoSystem). Murni tanpa database.
 */
class TeamsReplyParserTest extends TestCase
{
    private function quoteReply(array $content = [], array $extra = []): array
    {
        return [
            'body' => ['contentType' => 'html', 'content' => '<attachment id="1732680000000"></attachment><p>Sudah, aman.</p>'],
            'attachments' => [array_merge([
                'id'          => '1732680000000',
                'contentType' => 'messageReference',
                'content'     => json_encode($content + [
                    'messageId'      => '1732680000000',
                    'messagePreview' => 'Sudah dicek &amp; dites?',
                    'messageSender'  => ['user' => ['id' => 'aad', 'displayName' => 'Rani Kusuma']],
                ]),
            ], $extra)],
        ];
    }

    public function test_reference_dibaca_dari_lampiran_message_reference(): void
    {
        $this->assertSame(
            ['message_id' => '1732680000000', 'sender_name' => 'Rani Kusuma', 'preview' => 'Sudah dicek & dites?'],
            TeamsReplyParser::reference($this->quoteReply())
        );
    }

    public function test_pesan_diteruskan_bukan_reply(): void
    {
        $this->assertNull(TeamsReplyParser::reference($this->quoteReply([], ['contentType' => 'forwardedMessageReference'])));
        $this->assertNull(TeamsReplyParser::reference(['attachments' => []]));
    }

    public function test_id_lampiran_dipakai_bila_content_tidak_terbaca(): void
    {
        $ref = TeamsReplyParser::reference(['attachments' => [
            ['id' => '99', 'contentType' => 'messageReference', 'content' => 'bukan json'],
        ]]);

        $this->assertSame(['message_id' => '99', 'sender_name' => '', 'preview' => ''], $ref);
    }

    public function test_tertaut_penanda_dibuang_tanpa_kutipan(): void
    {
        $message = $this->quoteReply();
        $ref = TeamsReplyParser::reference($message);

        $this->assertSame('<p>Sudah, aman.</p>', TeamsReplyParser::rewriteHtml($message['body']['content'], $ref, true));
    }

    public function test_tidak_tertaut_penanda_diganti_kutipan(): void
    {
        $message = $this->quoteReply();
        $ref = TeamsReplyParser::reference($message);

        $this->assertSame(
            '<blockquote><strong>Rani Kusuma</strong><br>Sudah dicek &amp; dites?</blockquote><p>Sudah, aman.</p>',
            TeamsReplyParser::rewriteHtml($message['body']['content'], $ref, false)
        );
    }

    public function test_kutipan_ditaruh_di_depan_bila_penanda_tidak_ada(): void
    {
        $ref = ['message_id' => '5', 'sender_name' => 'Budi', 'preview' => 'Halo'];

        $this->assertSame(
            '<blockquote><strong>Budi</strong><br>Halo</blockquote><p>Balasan</p>',
            TeamsReplyParser::rewriteHtml('<p>Balasan</p>', $ref, false)
        );
    }

    public function test_preview_panjang_dipotong(): void
    {
        $ref = ['message_id' => '5', 'sender_name' => '', 'preview' => str_repeat('a', 250)];

        $out = TeamsReplyParser::rewriteHtml('<p>x</p>', $ref, false);

        $this->assertStringContainsString(str_repeat('a', 200) . '...</blockquote>', $out);
        $this->assertStringNotContainsString(str_repeat('a', 201), $out);
    }
}
