<?php

namespace App\Models;

use App\Enums\ProductFulfillmentType;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory,HasTranslations,SoftDeletes;

    protected $fillable = ['seller_id', 'category_id', 'slug', 'price', 'quantity', 'fulfillment_type', 'supports_customization', 'customization_options', 'min_preparation_days', 'max_preparation_days', 'preorder_available_at', 'is_available', 'is_featured', 'limits_production'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'fulfillment_type' => ProductFulfillmentType::class, 'supports_customization' => 'boolean', 'customization_options' => 'array', 'preorder_available_at' => 'date', 'is_available' => 'boolean', 'is_featured' => 'boolean', 'limits_production' => 'boolean'];
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function translations()
    {
        return $this->hasMany(ProductTranslation::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true)->withDefault();
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function ratings()
    {
        return $this->hasMany(ProductRating::class);
    }

    public function scopeWithRatingSummary(Builder $query): Builder
    {
        return $query->withAvg('ratings', 'rating')->withCount('ratings');
    }

    public function wishlistedBy()
    {
        return $this->belongsToMany(User::class, 'wishlists')->withTimestamps();
    }

    public function occasions()
    {
        return $this->belongsToMany(Occasion::class);
    }

    public function scopeOrderable(Builder $q): Builder
    {
        return $q->publiclyVisible()->withAvailableQuantity();
    }

    public function scopeWithAvailableQuantity(Builder $query): Builder
    {
        return $query->where(function (Builder $stock) {
            $stock->where('quantity', '>', 0)->orWhere(fn (Builder $unlimited) => $unlimited
                ->where('fulfillment_type', '!=', ProductFulfillmentType::ReadyStock->value)
                ->where('limits_production', false));
        });
    }

    public function scopeTrackingQuantity(Builder $query): Builder
    {
        return $query->where(fn (Builder $stock) => $stock
            ->where('fulfillment_type', ProductFulfillmentType::ReadyStock->value)
            ->orWhere('limits_production', true));
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_available', true)
            ->whereHas('seller', fn ($seller) => $seller->where('status', 'active')->whereHas('sellerProfile', fn ($profile) => $profile->where('is_active', true)->where('approval_status', 'approved')))
            ->whereHas('category', fn ($category) => $category->where('is_active', true));
    }

    public function isOrderableFor(int $requestedQuantity = 1): bool
    {
        $this->loadMissing(['seller.sellerProfile', 'category']);

        return $requestedQuantity > 0
            && $this->is_available
            && (! $this->tracksQuantity() || $this->quantity >= $requestedQuantity)
            && $this->seller?->isActive()
            && $this->seller?->sellerProfile?->is_active
            && $this->seller?->sellerProfile?->approval_status === 'approved'
            && $this->category?->is_active;
    }

    public function tracksQuantity(): bool
    {
        return $this->requiresStock() || $this->limits_production === true;
    }

    public function requiresStock(): bool
    {
        return ($this->fulfillment_type ?? ProductFulfillmentType::ReadyStock) === ProductFulfillmentType::ReadyStock;
    }

    public function earliestCompletionDate()
    {
        return now()->startOfDay()->addDays((int) $this->min_preparation_days);
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }
}
