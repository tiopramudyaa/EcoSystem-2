<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** The advance-notice policy of Leave & Permit: one row. */
class LeavePermitSetting extends Model
{
    protected $table = 'leave_permit_settings';

    protected $fillable = ['standard_notice_days', 'min_notice_days', 'allow_urgent_exception', 'justification_min_chars', 'updated_by'];

    protected $casts = [
        'standard_notice_days' => 'integer', 'min_notice_days' => 'integer', 'justification_min_chars' => 'integer',
        'allow_urgent_exception' => 'boolean',
    ];

    public static function current(): self
    {
        return self::query()->first() ?? self::create([]);
    }
}
