<?php

namespace Tests\Unit;

use App\Services\Teams\TeamsMentionParser;
use Tests\TestCase;

/**
 * Pembacaan @mention dari pesan Graph (fase 1 sinkron mention Teams ke
 * EcoSystem). Murni tanpa database.
 */
class TeamsMentionParserTest extends TestCase
{
    private const RANI = '11111111-1111-1111-1111-111111111111';
    private const BUDI = '22222222-2222-2222-2222-222222222222';

    private function mention(int $id, string $text, array $mentioned): array
    {
        return ['id' => $id, 'mentionText' => $text, 'mentioned' => $mentioned];
    }

    private function user(string $aad): array
    {
        return ['user' => ['id' => $aad, 'displayName' => 'x', 'userIdentityType' => 'aadUser']];
    }

    public function test_target_orang_dan_everyone_dikenali(): void
    {
        $message = ['mentions' => [
            $this->mention(0, 'Rani', $this->user(self::RANI)),
            $this->mention(1, 'Everyone', ['conversation' => ['id' => '19:abc@thread.v2', 'conversationIdentityType' => 'chat']]),
            $this->mention(2, 'Bot', ['application' => ['id' => 'app']]),
        ]];

        $this->assertSame(
            ['0' => 'user:' . self::RANI, '1' => TeamsMentionParser::EVERYONE, '2' => null],
            TeamsMentionParser::targets($message)
        );
        $this->assertSame(['user:' . self::RANI, TeamsMentionParser::EVERYONE], TeamsMentionParser::uniqueTargets($message));
    }

    public function test_mention_terpecah_per_kata_digabung_jadi_satu_chip(): void
    {
        $message = ['mentions' => [
            $this->mention(0, 'Rani', $this->user(self::RANI)),
            $this->mention(1, 'Kusuma', $this->user(self::RANI)),
        ]];
        $html = '<p><at id="0">Rani</at>&nbsp;<at id="1">Kusuma</at> tolong cek</p>';

        $out = TeamsMentionParser::rewriteHtml($html, $message, fn () => '');

        $this->assertSame('<p><strong style="color: rgb(29, 78, 216);">@Rani Kusuma</strong> tolong cek</p>', $out);
    }

    public function test_label_dari_callback_menggantikan_teks_teams(): void
    {
        $message = ['mentions' => [$this->mention(0, 'Rani', $this->user(self::RANI))]];

        $out = TeamsMentionParser::rewriteHtml(
            '<p>Halo <at id="0">Rani</at></p>',
            $message,
            fn (?string $target) => $target === 'user:' . self::RANI ? 'Rani Kusuma Dewi' : ''
        );

        $this->assertStringContainsString('>@Rani Kusuma Dewi</strong>', $out);
    }

    public function test_dua_orang_bersebelahan_tetap_dua_chip(): void
    {
        $message = ['mentions' => [
            $this->mention(0, 'Rani', $this->user(self::RANI)),
            $this->mention(1, 'Budi', $this->user(self::BUDI)),
        ]];

        $out = TeamsMentionParser::rewriteHtml('<p><at id="0">Rani</at> <at id="1">Budi</at></p>', $message, fn () => '');

        $this->assertSame(
            '<p><strong style="color: rgb(29, 78, 216);">@Rani</strong> <strong style="color: rgb(29, 78, 216);">@Budi</strong></p>',
            $out
        );
    }

    public function test_teks_mention_di_escape(): void
    {
        $message = ['mentions' => [$this->mention(0, 'x', $this->user(self::RANI))]];

        $out = TeamsMentionParser::rewriteHtml('<at id="0">&lt;b&gt;Rani&lt;/b&gt;</at>', $message, fn () => '');

        $this->assertStringContainsString('@&lt;b&gt;Rani&lt;/b&gt;', $out);
    }

    public function test_tanpa_at_html_tidak_berubah(): void
    {
        $html = '<p>Tidak ada mention</p>';

        $this->assertSame($html, TeamsMentionParser::rewriteHtml($html, [], fn () => 'X'));
        $this->assertSame([], TeamsMentionParser::uniqueTargets([]));
    }
}
