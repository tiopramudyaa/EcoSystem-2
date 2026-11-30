<?php

use App\Support\MenuRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU = 'general.recruitment.performance';

    public function up(): void
    {
        DB::transaction(function () {
            if (! MenuRegistrar::register('general', [self::MENU => 'Kinerja Rekrutmen'], 78, 'page')) {
                throw new RuntimeException('The HR & General menu must exist before registering Kinerja Rekrutmen.');
            }

            DB::table('menu')->where('slug', self::MENU)->update([
                'route_name' => 'general.recruitment.performance.index',
                'icon' => 'fa-chart-bar',
            ]);
        });
    }

    public function down(): void
    {
        DB::transaction(fn () => MenuRegistrar::remove([self::MENU]));
    }
};
