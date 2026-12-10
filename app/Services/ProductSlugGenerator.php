<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Str;

class ProductSlugGenerator
{
    public function generate(string $arabicName, ?string $englishName = null): string
    {
        $base = Str::slug($englishName ?: $arabicName);
        $base = Str::limit($base ?: 'product-'.Str::lower(Str::random(8)), 140, '');
        $candidate = $base;
        $suffix = 2;

        while (Product::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix++;
        }

        return $candidate;
    }
}
