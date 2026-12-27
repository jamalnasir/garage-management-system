<?php

namespace App\Http\Requests;

use App\Enums\FuelType;
use App\Enums\Transmission;
use App\Enums\VehicleType;
use App\Http\Requests\Concerns\PicksVehicle;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleRequest extends FormRequest
{
    use PicksVehicle;

    protected function prepareForValidation(): void
    {
        $this->resolveVehiclePicker();

        if (is_string($this->registration)) {
            $this->merge([
                'registration' => Vehicle::normalizeRegistration($this->registration),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'registration' => [
                'required', 'string', 'max:20',
                Rule::unique('vehicles')->ignore($this->route('vehicle')),
            ],
            'make' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:60'],
            'version' => ['nullable', 'string', 'max:80'],
            'vehicle_type' => ['nullable', Rule::enum(VehicleType::class)],
            'fuel_type' => ['nullable', Rule::enum(FuelType::class)],
            'transmission' => ['nullable', Rule::enum(Transmission::class)],
            'year' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'color' => ['nullable', 'string', 'max:40'],
            'vin' => ['nullable', 'string', 'max:17'],
            'next_service_on' => ['nullable', 'date'],
            'fleet_number' => ['nullable', 'string', 'max:30'],
            'driver_name' => ['nullable', 'string', 'max:255'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'registration.unique' => 'A vehicle with this registration is already on record.',
        ];
    }

    public function attributes(): array
    {
        return [
            'version' => 'engine or version',
            'vehicle_type' => 'type of vehicle',
            'fuel_type' => 'fuel',
            'transmission' => 'gearbox',
        ];
    }
}
