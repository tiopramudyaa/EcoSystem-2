<?php

namespace Tests\Feature;

use App\Models\DropdownConfig;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * DropdownConfig::optionsForMany() is the batch form of optionsFor(): the Employee pages ask for seven option lists at once, and
 * this must hand back exactly what seven separate optionsFor() calls would, in two queries.
 */
class DropdownConfigOptionsTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite is not loaded.');
        }
        parent::setUp();

        Schema::create('dropdown_configs', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('dropdown_config_values', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('dropdown_config_id');
            $t->string('value');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        $a = DB::table('dropdown_configs')->insertGetId(['code' => 'position', 'name' => 'Position', 'is_active' => true]);
        $b = DB::table('dropdown_configs')->insertGetId(['code' => 'division', 'name' => 'Division', 'is_active' => true]);
        $off = DB::table('dropdown_configs')->insertGetId(['code' => 'retired', 'name' => 'Retired', 'is_active' => false]);
        DB::table('dropdown_configs')->insert(['code' => 'empty', 'name' => 'Empty', 'is_active' => true]);
        DB::table('dropdown_config_values')->insert([
            ['dropdown_config_id' => $a, 'value' => 'Manager', 'sort_order' => 2, 'is_active' => true],
            ['dropdown_config_id' => $a, 'value' => 'Analyst', 'sort_order' => 1, 'is_active' => true],
            ['dropdown_config_id' => $a, 'value' => 'Zeta', 'sort_order' => 1, 'is_active' => true],
            ['dropdown_config_id' => $a, 'value' => 'Hidden', 'sort_order' => 0, 'is_active' => false],
            ['dropdown_config_id' => $b, 'value' => 'Sales', 'sort_order' => 0, 'is_active' => true],
            ['dropdown_config_id' => $off, 'value' => 'Ghost', 'sort_order' => 0, 'is_active' => true],
        ]);
    }

    public function test_the_batch_gives_exactly_what_one_call_per_code_gives(): void
    {
        $codes = ['position', 'division', 'retired', 'empty', 'no_such_code'];

        $batch = DropdownConfig::optionsForMany($codes);

        foreach ($codes as $code) {
            $this->assertSame(DropdownConfig::optionsFor($code), $batch[$code], "code $code");
        }
        $this->assertSame(['Analyst', 'Zeta', 'Manager'], $batch['position'], 'display order, inactive values left out');
        $this->assertSame([], $batch['retired'], 'an inactive config offers nothing');
    }

    public function test_the_batch_is_two_queries_whatever_the_number_of_codes(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        DropdownConfig::optionsForMany(['position', 'division', 'retired', 'empty', 'no_such_code']);

        $this->assertSame(2, $queries);
    }
}
