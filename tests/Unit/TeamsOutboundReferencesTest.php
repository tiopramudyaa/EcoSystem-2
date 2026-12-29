<?php

namespace Tests\Unit;

use App\Services\Teams\TeamsOutboundReferences;
use App\Services\Teams\TeamsOutboxService;
use App\Services\Teams\TeamsReplyParser;
use PHPUnit\Framework\TestCase;

/**
 * Mention dan reply dari EcoSystem ke Teams (fase 4 dan 5): perakitan badan
 * pesan Graph, tanpa database dan tanpa Graph.
 */
class TeamsOutboundReferencesTest extends TestCase
{
    private const TIO  = 'aad-tio';
    private const RANI = 'aad-rani';

    private function roster(): array
    {
        return [
            self::TIO  => ['email' => 'Tio@eclectic.co.id', 'display_name' => 'Tio Pramudya Natanael Adi Wicaksono'],
            self::RANI => ['email' => 'rani@eclectic.co.id', 'display_name' => 'Rani Kusuma'],
            'aad-guest' => ['email' => null, 'display_name' => 'konsultan'],
        ];
    }

    public function test_mention_orang_di_chat_jadi_tag_at(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            'Putra · EcoSystem<br>baik, cc @Tio Pramudya ya',
            [['label' => 'Tio Pramudya', 'emails' => ['tio@eclectic.co.id']]],
            $this->roster()
        );

        $this->assertSame('Putra · EcoSystem<br>baik, cc <at id="0">Tio Pramudya</at> ya', $out['html']);
        $this->assertSame([[
            'id'          => 0,
            'mentionText' => 'Tio Pramudya',
            'mentioned'   => ['user' => [
                'id'               => self::TIO,
                'displayName'      => 'Tio Pramudya Natanael Adi Wicaksono',
                'userIdentityType' => 'aadUser',
            ]],
        ]], $out['mentions']);
    }

    public function test_orang_yang_tidak_ada_di_chat_tetap_teks(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            'cc @Budi Santoso',
            [['label' => 'Budi Santoso', 'emails' => ['budi@eclectic.co.id']]],
            $this->roster()
        );

        $this->assertSame('cc @Budi Santoso', $out['html']);
        $this->assertSame([], $out['mentions']);
    }

    public function test_guest_dicocokkan_lewat_object_id_tercatat(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            '@Andi Konsultan tolong cek',
            [['label' => 'Andi Konsultan', 'emails' => ['andi@gmail.com']]],
            $this->roster(),
            ['andi@gmail.com' => 'aad-guest']
        );

        $this->assertSame('<at id="0">Andi Konsultan</at> tolong cek', $out['html']);
        $this->assertSame('aad-guest', $out['mentions'][0]['mentioned']['user']['id']);
    }

    public function test_nama_terpanjang_menang_dan_batas_kata_dijaga(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            '@Rani Kusuma dan @Rani, bukan @Ranita',
            [
                ['label' => 'Rani', 'emails' => ['tio@eclectic.co.id']],
                ['label' => 'Rani Kusuma', 'emails' => ['rani@eclectic.co.id']],
            ],
            $this->roster()
        );

        $this->assertSame('<at id="0">Rani Kusuma</at> dan <at id="1">Rani</at>, bukan @Ranita', $out['html']);
        $this->assertSame(self::RANI, $out['mentions'][0]['mentioned']['user']['id']);
        $this->assertSame(self::TIO, $out['mentions'][1]['mentioned']['user']['id']);
    }

    public function test_tiap_kemunculan_dapat_id_sendiri(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            '@Tio Pramudya ... @tio pramudya',
            [['label' => 'Tio Pramudya', 'emails' => ['tio@eclectic.co.id']]],
            $this->roster()
        );

        $this->assertSame('<at id="0">Tio Pramudya</at> ... <at id="1">tio pramudya</at>', $out['html']);
        $this->assertSame('tio pramudya', $out['mentions'][1]['mentionText']);
    }

    public function test_mention_role_menandai_anggotanya_di_chat(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            'mohon @Delivery Support cek',
            [['label' => 'Delivery Support', 'emails' => ['tio@eclectic.co.id', 'rani@eclectic.co.id', 'luar@eclectic.co.id'], 'role' => true]],
            $this->roster()
        );

        $this->assertSame(
            'mohon @Delivery Support (<at id="0">Tio Pramudya Natanael Adi Wicaksono</at>, <at id="1">Rani Kusuma</at>) cek',
            $out['html']
        );
        $this->assertCount(2, $out['mentions']);
    }

    public function test_nama_dengan_karakter_html_dicocokkan_versi_escape(): void
    {
        $out = TeamsOutboundReferences::applyMentions(
            'cc @R&amp;D Team',
            [['label' => 'R&D Team', 'emails' => ['rani@eclectic.co.id'], 'role' => false]],
            $this->roster()
        );

        $this->assertSame('cc <at id="0">R&amp;D Team</at>', $out['html']);
        $this->assertSame('R&D Team', $out['mentions'][0]['mentionText']);
    }

    private function original(): array
    {
        return [
            'id'   => '1797845656571',
            'from' => ['user' => ['id' => 'aad-ec-support', 'displayName' => 'EC Support']],
            'body' => ['contentType' => 'html', 'content' => '<p>System Administrator · EcoSystem<br>-----<br>tes &amp; reply</p>'],
        ];
    }

    public function test_reference_dari_pesan_graph(): void
    {
        $ref = TeamsOutboundReferences::referenceAttachment($this->original());

        $this->assertSame('1797845656571', $ref['id']);
        $this->assertSame('messageReference', $ref['contentType']);

        $content = json_decode($ref['content'], true);
        $this->assertSame('1797845656571', $content['messageId']);
        $this->assertSame('System Administrator · EcoSystem: tes & reply', $content['messagePreview']);
        $this->assertSame('aad-ec-support', $content['messageSender']['user']['id']);
        $this->assertSame('EC Support', $content['messageSender']['user']['displayName']);
    }

    public function test_reference_null_tanpa_pengirim_user(): void
    {
        $system = $this->original();
        $system['from'] = null;

        $this->assertNull(TeamsOutboundReferences::referenceAttachment($system));
    }

    public function test_reference_bisa_dibaca_balik_oleh_parser_masuk(): void
    {
        $ref = TeamsOutboundReferences::referenceAttachment($this->original());
        $parsed = TeamsReplyParser::reference(['attachments' => [$ref]]);

        $this->assertSame('1797845656571', $parsed['message_id']);
        $this->assertSame('EC Support', $parsed['sender_name']);
    }

    public function test_graph_message_dengan_mention_saja(): void
    {
        $mentions = [['id' => 0, 'mentionText' => 'Tio', 'mentioned' => ['user' => ['id' => self::TIO]]]];
        $msg = TeamsOutboxService::graphMessage('cc <at id="0">Tio</at>', [], [], $mentions);

        $this->assertSame('cc <at id="0">Tio</at>', $msg['body']['content']);
        $this->assertSame($mentions, $msg['mentions']);
        $this->assertArrayNotHasKey('attachments', $msg);
    }

    public function test_graph_message_reply_ditaruh_paling_depan(): void
    {
        $ref = TeamsOutboundReferences::referenceAttachment($this->original());
        $msg = TeamsOutboxService::graphMessage('Putra · EcoSystem<br>baik', [], [], [], $ref);

        $this->assertSame('<attachment id="1797845656571"></attachment>Putra · EcoSystem<br>baik', $msg['body']['content']);
        $this->assertSame([$ref], $msg['attachments']);
        $this->assertArrayNotHasKey('mentions', $msg);
    }

    public function test_graph_message_reply_dan_berkas_berdampingan(): void
    {
        $ref  = TeamsOutboundReferences::referenceAttachment($this->original());
        $file = ['id' => 'GUID-1', 'contentType' => 'reference', 'contentUrl' => 'https://x/a.pdf', 'name' => 'a.pdf'];
        $msg  = TeamsOutboxService::graphMessage(
            'badan',
            [['attachment_id' => 7, 'name' => 'a.pdf', 'url' => 'https://eco/a', 'copyable' => true]],
            [7 => $file],
            [],
            $ref
        );

        $this->assertSame(
            '<attachment id="1797845656571"></attachment>badan<attachment id="GUID-1"></attachment>',
            $msg['body']['content']
        );
        $this->assertSame([$ref, $file], $msg['attachments']);
    }

    public function test_graph_message_tetap_null_tanpa_berkas_mention_maupun_reply(): void
    {
        $this->assertNull(TeamsOutboxService::graphMessage('badan', [], []));
    }

    public function test_kutipan_cadangan(): void
    {
        $this->assertSame(
            '<blockquote><strong>System Administrator</strong><br>tes reply</blockquote>',
            TeamsReplyParser::quoteHtml(['sender_name' => 'System Administrator', 'preview' => 'tes reply'])
        );
    }
}
