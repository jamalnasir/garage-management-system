<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class ExpenseRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'description' => ['required', 'string', 'max:255'],
            'paid_to' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'tax' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except(PaymentMethod::Online)],
            'receipt' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp', 'pdf'])->max('8mb')],
        ];
    }

    public function attributes(): array
    {
        return [
            'spent_on' => 'date',
            'paid_to' => 'who was paid',
            'tax' => 'tax included',
            'method' => 'payment method',
        ];
    }

    public function expense(): array
    {
        return [
            ...$this->safe()->except(['receipt']),
            'amount' => Money::fromInput($this->validated('amount')),
            'tax' => Money::fromInput($this->validated('tax') ?? 0),
        ];
    }
}
