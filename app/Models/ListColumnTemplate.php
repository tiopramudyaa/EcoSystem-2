<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Template kolom list milik satu karyawan (personal, tidak ada versi Global).
 * Lihat App\Support\ListColumns.
 */
class ListColumnTemplate extends Model
{
    protected $table = 'list_column_templates';

    protected $fillable = ['employee_id', 'list_key', 'name', 'hidden'];

    protected $casts = [
        'hidden' => 'array',
    ];
}
