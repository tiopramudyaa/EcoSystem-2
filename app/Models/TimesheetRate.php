<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nilai rate untuk satu tipe dan satu grade di dalam satu versi. */
class TimesheetRate extends Model
{
    protected $table = 'timesheet_rates';

    protected $fillable = ['version_id', 'rate_type_id', 'grade_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];
}
