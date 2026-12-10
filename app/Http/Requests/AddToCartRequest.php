<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddToCartRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->role->value === 'customer'; }
    public function rules(): array
    {
        return [
            'quantity' => ['required','integer','min:1','max:1000'],
            'customization' => ['nullable','array'],
            'customization.text' => ['nullable','string','max:200'],
            'customization.color' => ['nullable','string','max:100'],
            'customization.size' => ['nullable','string','max:100'],
            'customization.design' => ['nullable','string','max:200'],
            'customization.notes' => ['nullable','string','max:1000'],
            'reference_image' => ['nullable','image','mimes:jpg,jpeg,png,webp','max:5120'],
            'requested_completion_date' => ['nullable','date','after_or_equal:today'],
        ];
    }
}
