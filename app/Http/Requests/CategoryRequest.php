<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role->value === 'admin';
    }

    public function rules(): array
    {
        return ['slug' => ['required', 'alpha_dash', 'max:120', 'unique:categories,slug,'.($this->route('category')?->id ?? 'NULL')], 'sort_order' => ['required', 'integer', 'min:0'], 'is_active' => ['nullable', 'boolean'], 'name_ar' => ['required', 'string', 'max:150'], 'description_ar' => ['nullable', 'string', 'max:2000'], 'name_en' => ['nullable', 'string', 'max:150'], 'description_en' => ['nullable', 'string', 'max:2000'], 'image' => ['nullable', Rule::prohibitedIf(fn () => $this->filled('image_url')), 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], 'image_url' => ['nullable', Rule::prohibitedIf(fn () => $this->hasFile('image')), 'url:http,https', 'max:2048'], 'remove_image' => ['nullable', 'boolean']];
    }
}
