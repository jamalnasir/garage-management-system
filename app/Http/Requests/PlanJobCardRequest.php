<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Http\Requests\Concerns\PlansBay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlanJobCardRequest extends FormRequest
{
    use PlansBay;

    public function rules(): array
    {
        return [
            ...$this->bayRules($this->route('job_card')->bay_id),
            'planned_start' => ['nullable', 'date'],
            'technician_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('role', Role::Technician->value),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'bay_id' => 'bay',
            'planned_start' => 'start time',
            'planned_hours' => 'hours needed',
            'technician_id' => 'technician',
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkBayIsFree($validator, 'planned_start', exceptJobCard: $this->route('job_card')->id),
        ];
    }
}
