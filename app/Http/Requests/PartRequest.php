<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:40', Rule::unique('parts')->ignore($this->route('part'))],
            'oem_number' => ['nullable', 'string', 'max:60'],
            'alternative_numbers' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:60', 'regex:/^[\x20-\x7E]+$/', Rule::unique('parts')->ignore($this->route('part'))],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'location' => ['nullable', 'string', 'max:60'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'sell_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'sku' => 'part number',
            'oem_number' => "manufacturer's number",
            'supplier_id' => 'supplier',
            'sell_price' => 'selling price',
        ];
    }

    public function messages(): array
    {
        return [
            'barcode.regex' => 'A barcode can only hold plain letters, digits and punctuation.',
            'barcode.unique' => 'Another part already has this barcode.',
        ];
    }

    public function part(): array
    {
        return [
            ...$this->validated(),
            'cost_price' => Money::fromInput($this->validated('cost_price')),
            'sell_price' => Money::fromInput($this->validated('sell_price')),
        ];
    }
}
