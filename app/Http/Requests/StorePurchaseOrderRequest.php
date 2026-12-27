<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends StorePurchaseRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['received_on'], $rules['reference']);

        return [
            ...$rules,
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'expected_on' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'lines.required' => 'Choose at least one part to order.',
            'lines.*.quantity.required' => 'Enter a quantity for every part.',
        ];
    }

    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'expected_on' => 'expected date',
        ];
    }
}
