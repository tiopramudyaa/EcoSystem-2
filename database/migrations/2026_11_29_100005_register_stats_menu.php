<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU = 'general.stats';

    public function up(): void
    {
        DB::transaction(function () {
            if (! MenuRegistrar::register('general', [self::MENU => 'Stats'], 80, 'page')) {
                throw new RuntimeException('The HR & General menu must exist before registering Stats.');
            }

            DB::table('menu')->where('slug', self::MENU)->update([
                'route_name' => 'general.stats.index',
                'icon' => 'fa-chart-line',
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(fn () => MenuRegistrar::remove([self::MENU]));
    }
};
