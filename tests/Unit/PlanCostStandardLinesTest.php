<?php

namespace Tests\Unit;

use App\Models\DeliveryProjectCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanCostStandardLinesTest extends TestCase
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
        foreach (['delivery_project_cost_items', 'delivery_project_cost_release_schedules'] as $table) {
            Schema::create($table, function ($t) {
                $t->id();
                $t->integer('delivery_project_cost_id');
            });
        }
    }

    private function row(array $data): int
    {
        return DB::table('delivery_project_costs')->insertGetId($data + ['delivery_projects_id' => 1, 'cost_type' => 'direct', 'order_sequence' => 1]);
    }

    public function test_adds_missing_lines_without_touching_existing_ones(): void
    {
        $parent = $this->row(['code' => '200', 'name' => 'DIRECT COST']);
        $this->row(['parent_id' => $parent, 'code' => '210', 'name' => 'External Resources', 'budget' => 500]);
        $this->row(['parent_id' => $parent, 'code' => '220', 'name' => 'Travelling']);

        $this->assertSame(4, DeliveryProjectCost::addStandardDirectLines(1));
        $this->assertSame(0, DeliveryProjectCost::addStandardDirectLines(1));
        $this->assertSame(500.0, (float) DB::table('delivery_project_costs')->where('name', 'External Resources')->value('budget'));
        $this->assertSame(0, DB::table('delivery_project_costs')->where('name', 'Traveling')->count());
    }

    public function test_skips_a_direct_cost_that_holds_its_own_values(): void
    {
        $this->row(['code' => '200', 'name' => 'DIRECT COST', 'budget' => 1000]);

        $this->assertSame(0, DeliveryProjectCost::addStandardDirectLines(1));
    }
}
