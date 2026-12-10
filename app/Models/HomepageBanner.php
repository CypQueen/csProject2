<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class HomepageBanner extends Model
{
    use HasTranslations;

    protected $fillable = ['image_path', 'link', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function translations()
    {
        return $this->hasMany(HomepageBannerTranslation::class);
    }
}
