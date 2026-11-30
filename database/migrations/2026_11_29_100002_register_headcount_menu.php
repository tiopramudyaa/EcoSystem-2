<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU = 'general.headcount';

    public function up(): void
    {
        DB::transaction(function () {
            if (MenuRegistrar::register('general', [self::MENU => 'Headcount'], 16, 'page')) {
                DB::table('menu')->where('slug', self::MENU)->update([
                    'route_name' => 'general.headcount.index',
                    'icon' => 'fa-chart-bar',
                ]);
            }
        });
    }

    public function down(): void
    {
        MenuRegistrar::remove([self::MENU]);
    }
};
