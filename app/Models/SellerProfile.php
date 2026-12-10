<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class SellerProfile extends Model
{
    use HasFactory, HasTranslations;

    protected $fillable = ['user_id', 'slug', 'business_type', 'business_type_id', 'requested_business_type', 'business_type_request_status', 'city', 'region', 'logo_path', 'logo_url', 'cover_path', 'cover_url', 'is_active', 'approval_status', 'approval_note', 'is_verified', 'verified_at', 'deposit_instructions'];

    protected $hidden = ['deposit_instructions'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_verified' => 'boolean', 'verified_at' => 'datetime', 'deposit_instructions' => 'encrypted'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function translations()
    {
        return $this->hasMany(SellerProfileTranslation::class);
    }

    public function businessType()
    {
        return $this->belongsTo(BusinessType::class);
    }

    public function getBusinessTypeNameAttribute(): string
    {
        return $this->businessType?->translated('name') ?? $this->requested_business_type ?? $this->business_type;
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'seller_id', 'user_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'store_follows', 'seller_profile_id', 'customer_id')->withTimestamps();
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function getDisplayLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : (str_starts_with($this->logo_url ?? '', '/images/demo/') ? asset($this->logo_url) : $this->logo_url);
    }

    public function getDisplayCoverUrlAttribute(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : (str_starts_with($this->cover_url ?? '', '/images/demo/') ? asset($this->cover_url) : $this->cover_url);
    }
}
