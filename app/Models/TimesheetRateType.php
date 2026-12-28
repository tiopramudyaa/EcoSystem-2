<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tipe insentif pada Master Rate (baris matriks), mis. "Project Remote". */
class TimesheetRateType extends Model
{
    protected $table = 'timesheet_rate_types';

    protected $fillable = ['name', 'unit', 'is_selectable', 'sort_order'];

    protected $casts = [
        'is_selectable' => 'boolean',
        'sort_order'    => 'integer',
    ];
}
