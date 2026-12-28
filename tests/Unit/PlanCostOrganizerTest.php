<?php

namespace Tests\Unit;

use App\Models\DeliveryProjectCost;
use App\Services\PlanCostOrganizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanCostOrganizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('delivery_project_costs', function ($t) {
            $t->id();
            $t->integer('delivery_projects_id');
            $t->integer('parent_id')->nullable();
            $t->string('code')->nullable();
            $t->string('name');
            $t->string('cost_type');
            $t->float('budget')->nullable();
            $t->float('release_amount')->nullable();
            $t->float('actual_amount')->nullable();
            $t->integer('order_sequence');
            $t->timestamps();
        });
        Schema::create('delivery_projects', function ($t) {
            $t->id();
            $t->timestamp('last_activity_at')->nullable();
        });
        foreach (['delivery_project_cost_items', 'delivery_project_cost_release_schedules'] as $table) {
            Schema::create($table, function ($t) {
                $t->id();
                $t->integer('delivery_project_cost_id');
            });
        }
    }

    private function row(array $d): int
    {
        static $seq = 0;

        return DB::table('delivery_project_costs')->insertGetId($d + ['delivery_projects_id' => 1, 'cost_type' => 'direct', 'order_sequence' => ++$seq]);
    }

    private function codes(?int $parent): array
    {
        return DB::table('delivery_project_costs')->where('parent_id', $parent)->orderBy('order_sequence')->pluck('code')->all();
    }

    public function test_children_are_sorted_small_to_big_and_duplicates_stay_together(): void
    {
        $p = $this->row(['code' => '100', 'name' => 'INDIRECT', 'cost_type' => 'indirect']);
        foreach (['100', '101', '107', '105', '104', '105'] as $c) {
            $this->row(['parent_id' => $p, 'code' => $c, 'name' => "n$c"]);
        }
        $changed = (new PlanCostOrganizer())->organize(1);

        $this->assertSame(['100', '101', '104', '105', '105', '107'], $this->codes($p));
        $this->assertGreaterThan(0, $changed);
        $this->assertSame(0, (new PlanCostOrganizer())->organize(1), 'second run changes nothing');
    }

    public function test_top_level_parents_are_sorted_and_non_numeric_codes_go_last(): void
    {
        $this->row(['code' => '300', 'name' => 'C']);
        $this->row(['code' => 'X-1', 'name' => 'odd']);
        $this->row(['code' => '100', 'name' => 'A', 'cost_type' => 'indirect']);
        $this->row(['code' => null, 'name' => 'blank']);
        $this->row(['code' => '200', 'name' => 'B']);
        (new PlanCostOrganizer())->organize(1);

        $this->assertSame(['100', '200', '300', 'X-1', null], $this->codes(null));
    }

    public function test_editing_a_code_to_202_moves_it_under_200_and_both_groups_stay_sorted(): void
    {
        $p100 = $this->row(['code' => '100', 'name' => 'INDIRECT', 'cost_type' => 'indirect']);
        $p200 = $this->row(['code' => '200', 'name' => 'DIRECT']);
        foreach (['101', '102', '103', '104'] as $c) {
            $this->row(['parent_id' => $p100, 'code' => $c, 'name' => "n$c", 'cost_type' => 'indirect']);
        }
        foreach (['210', '220'] as $c) {
            $this->row(['parent_id' => $p200, 'code' => $c, 'name' => "n$c"]);
        }
        $item = DeliveryProjectCost::where('code', '101')->first();
        $item->update(['code' => '202']);

        $res = (new PlanCostOrganizer())->place($item);

        $this->assertSame('200 DIRECT', $res['moved_to']);
        $this->assertSame(['102', '103', '104'], $this->codes($p100));
        $this->assertSame(['202', '210', '220'], $this->codes($p200));
        $this->assertSame('direct', DeliveryProjectCost::find($item->id)->cost_type, 'type follows the new parent');
    }

    public function test_no_matching_parent_means_the_item_stays_and_is_only_sorted(): void
    {
        $p100 = $this->row(['code' => '100', 'name' => 'INDIRECT', 'cost_type' => 'indirect']);
        $a = $this->row(['parent_id' => $p100, 'code' => '101', 'name' => 'a']);
        $this->row(['parent_id' => $p100, 'code' => '102', 'name' => 'b']);
        $item = DeliveryProjectCost::find($a);
        $item->update(['code' => '305']);

        $res = (new PlanCostOrganizer())->place($item);

        $this->assertNull($res['moved_to']);
        $this->assertSame(['102', '305'], $this->codes($p100));
    }

    public function test_a_target_parent_with_its_own_amounts_is_not_turned_into_an_aggregate(): void
    {
        $p100 = $this->row(['code' => '100', 'name' => 'INDIRECT', 'cost_type' => 'indirect']);
        $this->row(['code' => '200', 'name' => 'DIRECT', 'budget' => 5000]);
        $a = $this->row(['parent_id' => $p100, 'code' => '150', 'name' => 'a']);
        $item = DeliveryProjectCost::find($a);
        $item->update(['code' => '250']);

        $res = (new PlanCostOrganizer())->place($item);

        $this->assertNull($res['moved_to']);
        $this->assertStringContainsString('own amounts', (string) $res['note']);
        $this->assertSame($p100, (int) DeliveryProjectCost::find($a)->parent_id);
    }

    public function test_misplaced_reports_existing_rows_without_changing_them(): void
    {
        $p100 = $this->row(['code' => '100', 'name' => 'INDIRECT', 'cost_type' => 'indirect']);
        $this->row(['code' => '200', 'name' => 'DIRECT']);
        $this->row(['parent_id' => $p100, 'code' => '202', 'name' => 'stray']);
        $this->row(['parent_id' => $p100, 'code' => '101', 'name' => 'fine']);

        $m = (new PlanCostOrganizer())->misplaced(1);

        $this->assertCount(1, $m);
        $this->assertSame('202', $m[0]['code']);
        $this->assertSame('200 DIRECT', $m[0]['to']);
        $this->assertSame(['202', '101'], DB::table('delivery_project_costs')->where('parent_id', $p100)->orderBy('id')->pluck('code')->all());
    }

    public function test_head_and_numeric_parsing(): void
    {
        $this->assertSame(200, PlanCostOrganizer::head('202'));
        $this->assertSame(100, PlanCostOrganizer::head('107'));
        $this->assertSame(200, PlanCostOrganizer::head('210.5'));
        $this->assertNull(PlanCostOrganizer::head('99'));
        $this->assertNull(PlanCostOrganizer::head('A-1'));
        $this->assertSame(1000, PlanCostOrganizer::head('1001'));
        $this->assertSame(210.5, PlanCostOrganizer::numeric('210,5'));
    }
}
