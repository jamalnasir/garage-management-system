<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    /**
     * The form always shows a few spare rows. Rows left empty are dropped
     * before validation so they do not raise errors.
     */
    protected function prepareForValidation(): void
    {
        $lines = collect($this->input('lines', []))
            ->filter(fn ($line) => is_array($line) && filled($line['part_id'] ?? null))
            ->values()
            ->all();

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'reference' => ['nullable', 'string', 'max:255'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.part_id' => ['required', 'integer', 'distinct', Rule::exists('parts', 'id')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'Choose at least one part that was delivered.',
            'lines.*.part_id.distinct' => 'Each part can only appear once. Add the quantities together.',
            'lines.*.quantity.required' => 'Enter the quantity delivered for every part.',
            'lines.*.unit_cost.required' => 'Enter the cost of every part.',
        ];
    }

    public function attributes(): array
    {
        return [
            'supplier_id' => 'supplier',
            'received_on' => 'delivery date',
            'lines.*.quantity' => 'quantity',
            'lines.*.unit_cost' => 'cost',
        ];
    }

    /**
     * @return list<array{part_id: int, quantity: float, unit_cost: int}>
     */
    public function lines(): array
    {
        return array_map(fn (array $line) => [
            'part_id' => (int) $line['part_id'],
            'quantity' => (float) $line['quantity'],
            'unit_cost' => Money::fromInput($line['unit_cost']),
        ], $this->validated('lines'));
    }
}
