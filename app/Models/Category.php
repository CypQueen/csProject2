<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Category extends Model
{
    use HasFactory, HasTranslations;

    protected $fillable = ['slug', 'image_path', 'image_url', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function translations()
    {
        return $this->hasMany(CategoryTranslation::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function getDisplayImageUrlAttribute(): ?string
    {
        if ($this->image_url) {
            return str_starts_with($this->image_url, '/images/demo/') ? asset($this->image_url) : $this->image_url;
        }

        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }
}
