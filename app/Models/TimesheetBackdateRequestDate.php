<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TimesheetBackdateRequestDate extends Model
{
    public $timestamps = false;

    protected $fillable = ['backdate_request_id', 'date'];

    protected $casts = ['date' => 'date'];
}
