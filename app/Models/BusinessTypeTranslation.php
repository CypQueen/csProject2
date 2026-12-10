<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BusinessTypeTranslation extends Model
{
    protected $fillable = ['locale', 'name'];
    public function businessType() { return $this->belongsTo(BusinessType::class); }
}
