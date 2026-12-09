<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tautan Approve atau Reject milik satu penerima email Accommodation. Hanya hash token yang disimpan.
 */
class AccommodationReplyLink extends Model
{
    protected $hidden = ['token_hash'];

    protected $fillable = ['accommodation_request_id', 'email', 'token_hash'];

    public function request()
    {
        return $this->belongsTo(AccommodationRequest::class, 'accommodation_request_id');
    }
}
