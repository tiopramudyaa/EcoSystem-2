<?php

namespace App\Console\Commands;

use App\Services\MenuVisibilityService;
use Illuminate\Console\Command;

/** Pemulihan darurat Menu Management: semua menu kembali tampil. */
class UnhideAllMenus extends Command
{
    protected $signature = 'menu:unhide-all';

    protected $description = 'Clear every hidden/disabled menu state (Menu Management) so all menus show again';

    public function handle(MenuVisibilityService $service): int
    {
        $count = $service->clearAll();
        $this->info("{$count} menu state(s) cleared.");

        return self::SUCCESS;
    }
}
