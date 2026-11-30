<?php

namespace App\Models\Legal\SalesCompliance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SalesAccount extends Model
{
    protected $table = 'sales_portal_accounts';
    protected $guarded = [];
    protected $hidden = ['password'];
    protected $casts = ['email_verified_at' => 'datetime', 'session_version' => 'integer'];

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }
}
