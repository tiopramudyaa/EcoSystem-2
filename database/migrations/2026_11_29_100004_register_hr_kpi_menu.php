<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU = 'general.hr-kpi';

    public function up(): void
    {
        DB::transaction(function () {
            if (! MenuRegistrar::register('general', [self::MENU => 'HR KPI'], 79, 'page')) {
                throw new RuntimeException('The HR & General menu must exist before registering HR KPI.');
            }

            DB::table('menu')->where('slug', self::MENU)->update([
                'route_name' => 'general.hr-kpi.index',
                'icon' => 'fa-chart-pie',
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(fn () => MenuRegistrar::remove([self::MENU]));
    }
};
