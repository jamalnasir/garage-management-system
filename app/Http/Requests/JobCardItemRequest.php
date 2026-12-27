<?php

namespace App\Http\Requests;

use App\Enums\ItemKind;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobCardItemRequest extends FormRequest
{
    /**
     * The tax box is only shown when the garage charges tax, and an
     * unticked box is not sent at all.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'taxable' => config('garage.tax_rate') > 0 ? $this->boolean('taxable') : true,
        ]);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(ItemKind::class)],
            'part_id' => ['nullable', 'integer', Rule::exists('parts', 'id'), 'prohibited_if:kind,'.ItemKind::Labour->value],
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'taxable' => ['boolean'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999', 'prohibited_if:kind,'.ItemKind::Part->value],
        ];
    }

    public function attributes(): array
    {
        return ['unit_price' => 'price', 'part_id' => 'stock part', 'hours' => 'labour hours'];
    }

    /**
     * The validated line with its price converted to minor units.
     */
    public function line(): array
    {
        return [
            ...$this->validated(),
            'part_id' => $this->validated('part_id'),
            'unit_price' => Money::fromInput($this->validated('unit_price')),
        ];
    }
}
