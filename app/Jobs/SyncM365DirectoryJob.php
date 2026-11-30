<?php

namespace App\Jobs;

use App\Models\M365SyncRun;
use App\Services\Microsoft365\M365DirectorySyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SyncM365DirectoryJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public int $runId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'm365-directory-sync';
    }

    public function handle(M365DirectorySyncService $service): void
    {
        $run = M365SyncRun::query()->find($this->runId);
        if ($run && $run->status === 'queued') {
            $service->execute($run);
        }
    }

    public function failed(?Throwable $exception): void
    {
        M365SyncRun::query()->whereKey($this->runId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'error' => mb_substr($exception?->getMessage() ?: 'The queue worker could not complete this sync.', 0, 4000),
            'completed_at' => now(),
        ]);
    }
}
