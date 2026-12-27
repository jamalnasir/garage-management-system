<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'taxable' => config('garage.tax_rate') > 0 ? $this->boolean('taxable') : true,
            'parts' => collect($this->input('parts', []))
                ->filter(fn ($row) => is_array($row) && filled($row['part_id'] ?? null))
                ->values()
                ->all(),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:60'],
            'hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'taxable' => ['boolean'],
            'is_active' => ['boolean'],
            'parts' => ['array', 'max:20'],
            'parts.*.part_id' => ['required', 'integer', 'distinct', Rule::exists('parts', 'id')],
            'parts.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ];
    }

    public function attributes(): array
    {
        return [
            'hours' => 'labour hours',
            'price' => 'labour price',
            'parts.*.quantity' => 'quantity',
        ];
    }

    public function messages(): array
    {
        return [
            'parts.*.part_id.distinct' => 'Each part can only be listed once.',
            'parts.*.quantity.required' => 'Enter a quantity for every part.',
        ];
    }

    public function service(): array
    {
        return [
            'name' => $this->validated('name'),
            'category' => $this->validated('category'),
            'hours' => (float) ($this->validated('hours') ?? 0),
            'price' => Money::fromInput($this->validated('price')),
            'warranty_months' => $this->validated('warranty_months'),
            'taxable' => $this->validated('taxable'),
            'is_active' => $this->validated('is_active'),
        ];
    }

    /**
     * @return array<int, array{quantity: float}> keyed by part id
     */
    public function parts(): array
    {
        return collect($this->validated('parts'))
            ->mapWithKeys(fn (array $row) => [(int) $row['part_id'] => ['quantity' => (float) $row['quantity']]])
            ->all();
    }
}
