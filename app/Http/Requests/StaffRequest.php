<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StaffRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Ticked skills and any typed in, as one list without repeats.
        $typed = array_map('trim', explode(',', (string) $this->input('skills_other')));
        $skills = array_values(array_unique(array_filter([...(array) $this->input('skills', []), ...$typed], 'filled')));

        $this->merge([
            'is_active' => $this->boolean('is_active'),
            // Seeing reports is an extra for service advisors; owners always can.
            'can_view_reports' => $this->input('role') === Role::Advisor->value && $this->boolean('can_view_reports'),
            'skills' => $skills,
            'commission_rate' => $this->input('commission_rate') ?? 0,
        ]);
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::enum(Role::class)],
            'skills' => ['array', 'max:20'],
            'skills.*' => ['string', 'max:40'],
            'commission_rate' => ['numeric', 'min:0', 'max:100'],
            'can_view_reports' => ['boolean'],
            'is_active' => ['boolean'],
            'password' => [$user ? 'nullable' : 'required', Password::defaults()],
        ];
    }

    public function attributes(): array
    {
        return [
            'skills.*' => 'skill',
            'commission_rate' => 'commission',
        ];
    }
}
