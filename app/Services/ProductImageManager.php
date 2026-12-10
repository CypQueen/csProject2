<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductImageManager
{
    public function addFromRequest(Product $product, Request $request): void
    {
        $primaryPath = $request->hasFile('primary_image')
            ? $request->file('primary_image')->store('products', 'public')
            : $this->cleanUrl($request->input('primary_image_url'));

        $additionalPaths = [];
        foreach (array_merge($request->file('additional_images', []), $request->file('images', [])) as $file) {
            $additionalPaths[] = $file->store('products', 'public');
        }
        foreach ($request->input('additional_image_urls', []) as $url) {
            if ($url = $this->cleanUrl($url)) {
                $additionalPaths[] = $url;
            }
        }

        if (! $primaryPath && $additionalPaths === []) {
            return;
        }

        DB::transaction(function () use ($product, $primaryPath, $additionalPaths): void {
            $nextOrder = (int) ($product->images()->max('sort_order') ?? -1) + 1;

            if ($primaryPath) {
                $product->images()->update(['is_primary' => false]);
                $product->images()->create([
                    'path' => $primaryPath,
                    'is_primary' => true,
                    'sort_order' => $nextOrder++,
                ]);
            }

            foreach ($additionalPaths as $path) {
                $product->images()->create([
                    'path' => $path,
                    'is_primary' => false,
                    'sort_order' => $nextOrder++,
                ]);
            }

            if (! $product->images()->where('is_primary', true)->exists()) {
                $product->images()->orderBy('sort_order')->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function delete(ProductImage $image): void
    {
        DB::transaction(function () use ($image): void {
            $product = $image->product;
            $wasPrimary = $image->is_primary;

            if (! $image->isExternal()) {
                Storage::disk('public')->delete($image->path);
            }

            $image->delete();

            if ($wasPrimary) {
                $product->images()->orderBy('sort_order')->first()?->update(['is_primary' => true]);
            }
        });
    }

    private function cleanUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        return $url === '' ? null : $url;
    }
}
