<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Occasion extends Model
{
    use HasTranslations;
    protected $fillable = ['slug', 'is_active', 'sort_order'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function translations() { return $this->hasMany(OccasionTranslation::class); }
    public function products() { return $this->belongsToMany(Product::class); }
    public function getRouteKeyName() { return 'slug'; }
}
