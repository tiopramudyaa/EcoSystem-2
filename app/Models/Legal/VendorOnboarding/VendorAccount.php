<?php

namespace App\Models\Legal\VendorOnboarding;

use Illuminate\Database\Eloquent\Model;

class VendorAccount extends Model
{
    protected $guarded = [];
    protected $hidden = ['password'];
    protected $casts = ['email_verified_at' => 'datetime', 'session_version' => 'integer'];

    public function registration()
    {
        return $this->belongsTo(VendorRegistration::class, 'registration_id');
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
