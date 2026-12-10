<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class BusinessType extends Model
{
    use HasTranslations;

    protected $fillable = ['slug', 'is_active', 'sort_order'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function translations() { return $this->hasMany(BusinessTypeTranslation::class); }
    public function stores() { return $this->hasMany(SellerProfile::class); }
}
