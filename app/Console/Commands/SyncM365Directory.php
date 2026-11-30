<?php

namespace App\Console\Commands;

use App\Jobs\SyncM365DirectoryJob;
use App\Models\M365SyncRun;
use App\Models\M365SyncSetting;
use Illuminate\Console\Command;

class SyncM365Directory extends Command
{
    protected $signature = 'm365:sync
                            {--preview : Queue a read-only preview}
                            {--enforce : Queue a sync only when enforcement is already active}';

    protected $description = 'Queue Microsoft 365 organization identity synchronization';

    public function handle(): int
    {
        $setting = M365SyncSetting::current();
        if (! filled($setting->group_id)) {
            $this->warn('Microsoft 365 security group is not configured.');

            return self::SUCCESS;
        }
        if (M365SyncRun::query()->whereIn('status', ['queued', 'running'])->exists()) {
            $this->line('A Microsoft 365 sync is already queued or running.');

            return self::SUCCESS;
        }

        if ($this->option('preview')) {
            $action = M365SyncRun::ACTION_PREVIEW;
        } else {
            if (! $setting->isEnforced()) {
                $this->line('Microsoft 365 enforcement is paused; no sync was queued.');

                return self::SUCCESS;
            }
            $action = M365SyncRun::ACTION_SYNC;
        }

        $run = M365SyncRun::queued($action, $setting);
        SyncM365DirectoryJob::dispatch($run->id);
        $this->info("Queued Microsoft 365 {$action} run #{$run->id}.");

        return self::SUCCESS;
    }
}
