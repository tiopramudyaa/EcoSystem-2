<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lampiran permintaan Accommodation. Berkas disimpan di disk private (local), bukan public. */
class AccommodationAttachment extends Model
{
    protected $fillable = [
        'accommodation_request_id',
        'original_name',
        'path',
        'mime',
        'size',
    ];

    protected $casts = [
        'size' => 'integer',
    ];

    public function request()
    {
        return $this->belongsTo(AccommodationRequest::class, 'accommodation_request_id');
    }
}
