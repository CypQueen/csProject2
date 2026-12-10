<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role->value === 'customer';
    }

    public function rules(): array
    {
        return ['address_id' => ['nullable', 'integer', 'exists:addresses,id'], 'delivery_address' => ['required_without:address_id', 'nullable', 'string', 'min:10', 'max:1000'], 'delivery_phone' => ['nullable', 'string', 'max:30'], 'customer_note' => ['nullable', 'string', 'max:1000'], 'payment_method' => ['required', 'in:cash_on_delivery,bank_transfer']];
    }
}
