<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris percakapan pada permintaan Accommodation: tulisan orang atau catatan sistem. */
class AccommodationMessage extends Model
{
    protected $table = 'accommodation_messages';

    protected $fillable = ['accommodation_request_id', 'sender_id', 'kind', 'body'];

    protected $casts = [
        'accommodation_request_id' => 'integer',
        'sender_id'                => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(AccommodationRequest::class, 'accommodation_request_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'sender_id', 'employee_id');
    }
}
