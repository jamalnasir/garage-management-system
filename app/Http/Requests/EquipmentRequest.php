<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EquipmentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            // "Not listed" in the type dropdown means the type was typed in beside it.
            'kind' => $this->input('kind') === '__other' ? $this->input('kind_other') : $this->input('kind'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['nullable', 'string', 'max:60'],
            'serial_number' => ['nullable', 'string', 'max:60'],
            'bay_id' => ['nullable', 'integer', Rule::exists('bays', 'id')],
            'purchased_on' => ['nullable', 'date', 'before_or_equal:today'],
            'check_interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'next_check_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'kind' => 'type',
            'bay_id' => 'bay',
            'purchased_on' => 'purchase date',
            'check_interval_months' => 'interval',
            'next_check_on' => 'next due date',
        ];
    }
}
