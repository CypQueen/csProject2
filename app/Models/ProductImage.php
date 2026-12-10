<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImage extends Model
{
    protected $fillable = ['path', 'is_primary', 'sort_order'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(): ?string
    {
        if (! $this->path) {
            return null;
        }

        if (Str::startsWith($this->path, 'images/demo/')) {
            return asset($this->path);
        }

        return $this->isExternal()
            ? $this->path
            : Storage::disk('public')->url($this->path);
    }

    public function isExternal(): bool
    {
        return Str::startsWith($this->path ?? '', ['https://', 'http://']);
    }
}
