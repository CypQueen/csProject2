<?php

return [
    'required' => 'The :attribute field is required.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'email' => 'The :attribute must be a valid email address.',
    'unique' => 'The :attribute has already been taken.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'current_password' => 'The current password is incorrect.',
    'min' => ['numeric' => 'The :attribute must be at least :min.', 'string' => 'The :attribute must be at least :min characters.', 'file' => 'The :attribute must be at least :min kilobytes.', 'array' => 'The :attribute must contain at least :min items.'],
    'max' => ['numeric' => 'The :attribute may not be greater than :max.', 'string' => 'The :attribute may not be greater than :max characters.', 'file' => 'The :attribute may not be greater than :max kilobytes.', 'array' => 'The :attribute may not contain more than :max items.'],
    'integer' => 'The :attribute must be an integer.', 'numeric' => 'The :attribute must be a number.',
    'decimal' => 'The :attribute must have :decimal decimal places.', 'string' => 'The :attribute must be text.',
    'boolean' => 'The :attribute field must be true or false.', 'in' => 'The selected :attribute is invalid.',
    'exists' => 'The selected :attribute is invalid.', 'alpha_dash' => 'The :attribute may only contain letters, numbers, dashes, and underscores.',
    'image' => 'The :attribute must be a valid image.', 'mimes' => 'The :attribute must be a file of type: :values.',
    'attributes' => [
        'name' => 'name', 'email' => 'email address', 'phone' => 'phone number', 'password' => 'password',
        'password_confirmation' => 'password confirmation', 'current_password' => 'current password',
        'account_type' => 'account type', 'store_name_ar' => 'Arabic store name', 'store_name_en' => 'English store name',
        'business_type' => 'business type', 'category_id' => 'category', 'slug' => 'slug', 'price' => 'price',
        'quantity' => 'quantity', 'is_available' => 'availability', 'name_ar' => 'Arabic name', 'name_en' => 'English name',
        'description_ar' => 'Arabic description', 'description_en' => 'English description', 'images.*' => 'product image',
        'image' => 'image', 'logo' => 'store logo', 'cover' => 'cover image', 'delivery_address' => 'delivery address',
        'customer_note' => 'customer note', 'payment_method' => 'payment method', 'status' => 'status',
        'locale' => 'language', 'theme' => 'theme', 'sort_order' => 'sort order',
    ],
];
