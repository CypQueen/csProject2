<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role->value, ['seller', 'admin'], true);
    }

    public function rules(): array
    {
        return [
            'seller_id' => [$this->user()?->role->value === 'admin' ? 'required' : 'nullable', 'exists:users,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'price' => ['required', 'decimal:0,2', 'min:0.01'],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'limits_production' => ['nullable', 'boolean'],
            'fulfillment_type' => ['nullable', 'in:ready_stock,made_to_order,preorder'],
            'supports_customization' => ['nullable', 'boolean'],
            'customization_fields' => ['nullable', 'array'],
            'customization_fields.*' => ['in:text,color,size,design,notes,reference_image,requested_date'],
            'min_preparation_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'max_preparation_days' => ['nullable', 'integer', 'gte:min_preparation_days', 'max:730'],
            'preorder_available_at' => ['nullable', 'date'],
            'occasion_ids' => ['nullable', 'array'],
            'occasion_ids.*' => ['integer', 'exists:occasions,id'],
            'is_available' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'name_ar' => ['required', 'string', 'max:180'],
            'description_ar' => ['nullable', 'string', 'max:5000'],
            'name_en' => ['nullable', 'string', 'max:180'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'primary_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'primary_image_url' => ['nullable', 'url:http,https', 'max:2048'],
            'additional_images' => ['nullable', 'array', 'max:12'],
            'additional_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'additional_image_urls' => ['nullable', 'array', 'max:12'],
            'additional_image_urls.*' => ['nullable', 'url:http,https', 'max:2048', 'distinct'],
            // Kept for backwards compatibility with existing clients and tests.
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->hasFile('primary_image') && $this->filled('primary_image_url')) {
                $validator->errors()->add('primary_image_url', __('messages.choose_primary_image_source'));
            }

            $count = count($this->file('additional_images', []))
                + count(array_filter($this->input('additional_image_urls', [])))
                + count($this->file('images', []));

            if ($count > 12) {
                $validator->errors()->add('additional_images', __('messages.too_many_product_images', ['max' => 12]));
            }
        }];
    }
}
