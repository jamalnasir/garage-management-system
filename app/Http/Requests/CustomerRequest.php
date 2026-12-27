<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $fleet = $this->boolean('is_fleet');

        // The account terms only apply to a fleet, so they are cleared with the tick.
        $this->merge([
            'accepts_messages' => $this->boolean('accepts_messages'),
            'is_fleet' => $fleet,
            'requires_order_number' => $fleet && $this->boolean('requires_order_number'),
            'contact_name' => $fleet ? $this->input('contact_name') : null,
            'credit_limit' => $fleet ? $this->input('credit_limit') : null,
            'discount_percent' => $fleet ? ($this->input('discount_percent') ?? 0) : 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'accepts_messages' => ['boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:40'],
            'payment_terms_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'is_fleet' => ['boolean'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'discount_percent' => ['numeric', 'min:0', 'max:100'],
            'requires_order_number' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'contact_name' => 'contact',
            'discount_percent' => 'discount',
        ];
    }

    /**
     * The validated customer with the credit limit in minor units.
     */
    public function customer(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'credit_limit' => filled($data['credit_limit'] ?? null) ? Money::fromInput($data['credit_limit']) : null,
        ];
    }
}
