<?php

namespace Tests\Unit;

use App\Http\Controllers\DashboardController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The dashboard ticket cards come from ONE grouped query (they used to be nine separate COUNT queries on every load).
 * The numbers have to stay what nine counts would give: `total` is every row of the base query, a status without rows is 0,
 * and a status outside the nine known ones still counts toward `total`.
 */
class DashboardTicketStatsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();

        Schema::create('ticket', function (Blueprint $t) {
            $t->id('ticket_id');
            $t->string('status')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->boolean('is_hidden')->nullable();
        });
    }

    private function stats($base): array
    {
        $method = new ReflectionMethod(DashboardController::class, 'buildTicketStatusStats');
        $method->setAccessible(true);

        return $method->invoke(new DashboardController(), $base);
    }

    public function test_grouped_counts_equal_the_nine_separate_counts(): void
    {
        foreach (['open', 'open', 'inprocess', 'closed', 'closed', 'closed', 'hold', 'cancelled', 'legacy_status'] as $status) {
            DB::table('ticket')->insert(['status' => $status]);
        }
        DB::table('ticket')->insert(['status' => 'open', 'deleted_at' => now()]);   // soft-deleted: outside the base query
        DB::table('ticket')->insert(['status' => 'open', 'is_hidden' => 1]);        // hidden: outside the base query

        $base = DB::table('ticket')->whereNull('deleted_at')->whereNull('is_hidden');

        $expected = ['total' => (clone $base)->count()];
        foreach (['open', 'inprocess', 'waiting_on_customer', 'waiting_on_3rd_party', 'waiting_to_confirmation', 'hold', 'cancelled', 'closed'] as $status) {
            $expected[$status] = (clone $base)->where('status', $status)->count();
        }

        $this->assertSame($expected, $this->stats($base));
        $this->assertSame(9, $expected['total']);
        $this->assertSame(0, $expected['waiting_on_customer']);
    }

    public function test_an_empty_base_gives_zero_for_every_card(): void
    {
        $stats = $this->stats(DB::table('ticket'));

        $this->assertSame(0, $stats['total']);
        $this->assertSame(array_fill_keys(['open', 'inprocess', 'waiting_on_customer', 'waiting_on_3rd_party', 'waiting_to_confirmation', 'hold', 'cancelled', 'closed'], 0),
            array_diff_key($stats, ['total' => 1]));
    }
}
