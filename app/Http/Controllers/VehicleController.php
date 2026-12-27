<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleRequest;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Support\VehicleCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function create(Customer $customer): View
    {
        return view('vehicles.create', [
            'customer' => $customer,
            'vehicle' => new Vehicle,
        ]);
    }

    public function store(VehicleRequest $request, Customer $customer): RedirectResponse
    {
        $vehicle = $customer->vehicles()->create($request->validated());

        VehicleCatalogue::learn($vehicle->make, $vehicle->model, $vehicle->vehicle_type);

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Vehicle saved.');
    }

    public function show(Vehicle $vehicle): View
    {
        $vehicle->load([
            'customer',
            'jobCards' => fn ($query) => $query->with(['technician', 'invoice'])->latest(),
            'contracts.services',
        ]);

        return view('vehicles.show', ['vehicle' => $vehicle]);
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('vehicles.edit', [
            'vehicle' => $vehicle,
            'customer' => $vehicle->customer,
        ]);
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($request->validated());

        VehicleCatalogue::learn($vehicle->make, $vehicle->model, $vehicle->vehicle_type);

        return redirect()->route('vehicles.show', $vehicle)->with('status', 'Vehicle updated.');
    }
}
