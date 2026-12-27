<?php

namespace App\Http\Requests;

use App\Enums\ClaimStatus;
use App\Enums\Role;
use App\Http\Requests\Concerns\PlansBay;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreJobCardRequest extends FormRequest
{
    use PlansBay;

    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')],
            'order_number' => [Rule::requiredIf(fn () => (bool) $this->account()?->requires_order_number), 'nullable', 'string', 'max:60'],
            'complaint' => ['required', 'string', 'max:5000'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'promised_at' => ['nullable', 'date'],
            'planned_start' => ['nullable', 'date'],
            ...$this->bayRules($this->route('job_card')?->bay_id),
            'technician_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('role', Role::Technician->value),
            ],
            'insurer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('is_insurer', true)],
            'claim_number' => ['nullable', 'string', 'max:60'],
            'excess' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'warranty_invoice_id' => ['nullable', 'integer', Rule::exists('invoices', 'id')],
        ];
    }

    public function attributes(): array
    {
        return [
            'order_number' => "customer's order number",
            'complaint' => 'customer complaint',
            'promised_at' => 'promised time',
            'planned_start' => 'start time',
            'planned_hours' => 'hours needed',
            'bay_id' => 'bay',
            'technician_id' => 'technician',
            'insurer_id' => 'insurer',
            'excess' => 'policy excess',
            'warranty_invoice_id' => 'earlier invoice',
        ];
    }

    public function messages(): array
    {
        return [
            'order_number.required' => 'This account needs an order number from the customer before work starts.',
        ];
    }

    /**
     * The customer the job is for: the vehicle's owner at check-in, the
     * job card's customer afterwards.
     */
    private function account(): ?Customer
    {
        return $this->route('job_card')?->customer
            ?? Vehicle::with('customer')->find($this->integer('vehicle_id'))?->customer;
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkBayIsFree(
                $validator,
                'planned_start',
                exceptJobCard: $this->route('job_card')?->id,
                exceptAppointment: $this->integer('appointment_id') ?: null,
            ),
        ];
    }

    /**
     * The validated job card, with the excess in minor units and the
     * claim fields cleared when no insurer is chosen.
     */
    public function jobCard(): array
    {
        $data = $this->safe()->except(['vehicle_id']);
        $claim = filled($data['insurer_id'] ?? null);

        return [
            ...$data,
            'insurer_id' => $claim ? (int) $data['insurer_id'] : null,
            'claim_status' => $claim ? ($this->route('job_card')?->claim_status ?? ClaimStatus::Reported) : null,
            'claim_number' => $claim ? ($data['claim_number'] ?? null) : null,
            'excess' => $claim ? Money::fromInput($data['excess'] ?? 0) : 0,
        ];
    }
}
