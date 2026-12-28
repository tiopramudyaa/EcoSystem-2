<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu versi matriks rate, berlaku mulai `effective_from`. Tidak pernah diubah setelah dibuat. */
class TimesheetRateVersion extends Model
{
    protected $table = 'timesheet_rate_versions';

    protected $fillable = ['effective_from', 'note', 'created_by'];

    protected $casts = ['effective_from' => 'date'];

    public function rates(): HasMany
    {
        return $this->hasMany(TimesheetRate::class, 'version_id');
    }
}
