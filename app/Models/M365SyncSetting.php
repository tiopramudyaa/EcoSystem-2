<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M365SyncSetting extends Model
{
    public const MODE_DISABLED = 'disabled';

    public const MODE_PREVIEW = 'preview';

    public const MODE_ENFORCED = 'enforced';

    protected $table = 'm365_sync_settings';

    protected $guarded = [];

    protected $casts = [
        'identity_enabled' => 'boolean',
        'latest_preview_run_id' => 'integer',
        'break_glass_auth_user_id' => 'integer',
        'last_connection_test_at' => 'datetime',
        'last_connection_test_ok' => 'boolean',
    ];

    /** Container key under which MicrosoftLoginSettings keeps the row it already read in this request. */
    public const ROW_MEMO = 'm365.sync-setting.row';

    protected static function booted(): void
    {
        $forget = fn () => app()->forgetInstance(self::ROW_MEMO);
        static::saved($forget);
        static::deleted($forget);
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1], ['mode' => self::MODE_DISABLED]);
    }

    public function isManaged(): bool
    {
        return filled($this->group_id) && $this->mode !== self::MODE_DISABLED;
    }

    public function isEnforced(): bool
    {
        return filled($this->group_id) && $this->mode === self::MODE_ENFORCED;
    }

    public function breakGlassUser()
    {
        return $this->belongsTo(AuthUser::class, 'break_glass_auth_user_id');
    }

    public function latestPreview()
    {
        return $this->belongsTo(M365SyncRun::class, 'latest_preview_run_id');
    }
}
