<?php

namespace App\Models\Legal\VendorOnboarding;

use Illuminate\Database\Eloquent\Model;

class VendorQuestionCategory extends Model
{
    protected $guarded = [];
    protected $casts = ['sort_order' => 'integer', 'is_active' => 'boolean'];

    public function questions()
    {
        return $this->hasMany(VendorQuestion::class, 'category_id');
    }
}
