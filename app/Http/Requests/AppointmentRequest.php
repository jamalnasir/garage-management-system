<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PlansBay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AppointmentRequest extends FormRequest
{
    use PlansBay;

    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'after:now'],
            ...$this->bayRules($this->route('appointment')?->bay_id),
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'scheduled_at' => 'date and time',
            'reason' => 'work booked',
            'planned_hours' => 'time needed',
            'bay_id' => 'bay',
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkBayIsFree($validator, 'scheduled_at', exceptAppointment: $this->route('appointment')?->id),
        ];
    }

    public function messages(): array
    {
        return [
            'scheduled_at.after' => 'Choose a time in the future.',
        ];
    }
}
