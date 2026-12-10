<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users'], 'phone' => ['nullable', 'string', 'max:30'], 'password' => ['required', 'confirmed', Password::min(8)], 'account_type' => ['required', 'in:customer,seller'], 'store_name_ar' => ['required_if:account_type,seller', 'nullable', 'string', 'max:150'], 'store_name_en' => ['nullable', 'string', 'max:150'], 'business_type_id' => ['nullable', 'integer', 'exists:business_types,id'], 'requested_business_type' => [Rule::requiredIf(fn () => $this->input('account_type') === 'seller' && ! $this->filled('business_type_id')), 'nullable', 'string', 'max:150']];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('requested_business_type') && $this->filled('business_type')) {
            $this->merge(['requested_business_type' => $this->input('business_type')]);
        }
        if ($this->input('account_type') === 'seller' && $this->filled('business_type_id')) {
            $this->merge(['requested_business_type' => null]);
        }
    }
}
