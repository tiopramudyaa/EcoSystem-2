<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Kolom list yang disembunyikan satu karyawan. Lihat App\Support\ListColumns.
 */
class ListColumnPreference extends Model
{
    protected $table = 'list_column_preferences';

    protected $fillable = ['employee_id', 'list_key', 'hidden'];

    protected $casts = [
        'hidden' => 'array',
    ];
}
