<?php

namespace Tests\Unit;

use App\Models\StagingTicket;
use Tests\TestCase;

/**
 * AI Analyzer yang gagal atau macet tidak boleh menahan approve di Ticket
 * Validation. Hanya analisa yang memang masih berjalan yang menahannya.
 */
class StagingApproveWithoutAiTest extends TestCase
{
    /** @return array<string, array{0: ?string, 1: int, 2: bool}> */
    public static function states(): array
    {
        return [
            'failed'        => ['failed', 0, false],
            'never tried'   => [null, 0, false],
            'completed'     => ['completed', 0, false],
            'running'       => ['pending', 2, true],
            'stuck pending' => ['pending', 16, false],
        ];
    }

    /**
     * @dataProvider states
     */
    public function test_only_a_running_analysis_blocks_approval(?string $status, int $minutesAgo, bool $blocks): void
    {
        $staging = new StagingTicket();
        $staging->ai_analysis_status = $status;
        $staging->updated_at = now()->subMinutes($minutesAgo);

        $this->assertSame($blocks, $staging->isAiAnalysisRunning(15));
    }
}
