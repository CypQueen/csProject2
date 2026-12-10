<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerProfileTranslation extends Model
{
    protected $fillable = ['locale', 'name', 'description'];

    public function sellerProfile()
    {
        return $this->belongsTo(SellerProfile::class);
    }
}
