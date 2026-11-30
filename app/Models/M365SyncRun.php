<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M365SyncRun extends Model
{
    public const ACTION_TEST = 'test';

    public const ACTION_PREVIEW = 'preview';

    public const ACTION_ACTIVATE = 'activate';

    public const ACTION_SYNC = 'sync';

    protected $table = 'm365_sync_runs';

    protected $guarded = [];

    protected $casts = [
        'counts' => 'array',
        'issues' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'requested_by_auth_user_id' => 'integer',
        'expected_preview_run_id' => 'integer',
    ];

    public static function queued(
        string $action,
        M365SyncSetting $setting,
        ?int $requestedBy = null,
        ?int $expectedPreviewRunId = null
    ): self {
        return static::query()->create([
            'action' => $action,
            'status' => 'queued',
            'requested_by_auth_user_id' => $requestedBy,
            'expected_preview_run_id' => $expectedPreviewRunId,
            'group_id' => $setting->group_id,
            'group_name' => $setting->group_name,
        ]);
    }
}
