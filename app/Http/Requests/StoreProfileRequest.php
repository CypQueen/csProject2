<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->filled('requested_business_type') && $this->filled('business_type')) {
            $this->merge(['requested_business_type' => $this->input('business_type')]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->role?->value === 'seller' && $this->user()->sellerProfile !== null;
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'alpha_dash', 'max:160', Rule::unique('seller_profiles')->ignore($this->user()->sellerProfile)],
            'business_type_id' => ['nullable', 'integer', 'exists:business_types,id'],
            'requested_business_type' => [Rule::requiredIf(fn () => ! $this->filled('business_type_id')), 'nullable', 'string', 'max:150'],
            'deposit_instructions' => ['sometimes', 'nullable', 'string', 'max:1500'],
            'city' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'name_ar' => ['required', 'string', 'max:150'],
            'description_ar' => ['nullable', 'string', 'max:3000'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'description_en' => ['nullable', 'string', 'max:3000'],
            'logo' => ['nullable', Rule::prohibitedIf($this->filled('logo_url')), 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'logo_url' => ['nullable', Rule::prohibitedIf($this->hasFile('logo')), 'url:http,https', 'max:2048'],
            'cover' => ['nullable', Rule::prohibitedIf($this->filled('cover_url')), 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'cover_url' => ['nullable', Rule::prohibitedIf($this->hasFile('cover')), 'url:http,https', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_cover' => ['nullable', 'boolean'],
        ];
    }
}
