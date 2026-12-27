<?php

namespace App\Http\Controllers;

use App\Enums\FuelType;
use App\Enums\VehicleType;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Support\VehicleCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The garage's list of makes, models and versions, and the two lookups
 * the vehicle form uses.
 */
class CatalogueController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->string('q')->trim()->value();

        $makes = VehicleMake::query()
            ->withCount('models')
            ->when(filled($term), fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%{$term}%")
                ->orWhereHas('models', fn ($models) => $models->whereLike('name', "%{$term}%"))))
            ->orderBy('name')
            ->get();

        return view('catalogue.index', [
            'makes' => $makes,
            'term' => $term,
            'matches' => filled($term)
                ? VehicleModel::query()->with('make')->whereLike('name', "%{$term}%")->orderBy('name')->limit(30)->get()
                : collect(),
            'modelCount' => VehicleModel::count(),
            'empty' => VehicleMake::doesntExist(),
        ]);
    }

    public function show(VehicleMake $vehicleMake): View
    {
        $vehicleMake->load('models.versions');

        return view('catalogue.show', [
            'make' => $vehicleMake,
            'groups' => $vehicleMake->models->groupBy(fn (VehicleModel $model) => $model->vehicle_type?->value ?? ''),
            'types' => VehicleType::cases(),
            'fuels' => FuelType::cases(),
        ]);
    }

    public function loadStarterList(): RedirectResponse
    {
        $added = VehicleCatalogue::loadStarterList();

        return redirect()->route('catalogue.index')->with('status', "{$added} models added from the starter list.");
    }

    public function storeMake(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $make = VehicleMake::findOrAdd($validated['name']);

        return redirect()->route('catalogue.show', $make)->with('status', $make->wasRecentlyCreated ? "{$make->name} added." : "{$make->name} was already on the list.");
    }

    public function destroyMake(VehicleMake $vehicleMake): RedirectResponse
    {
        $vehicleMake->delete();

        return redirect()->route('catalogue.index')->with('status', "{$vehicleMake->name} and its models removed from the list. Vehicles already on record keep their details.");
    }

    public function storeModel(Request $request, VehicleMake $vehicleMake): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'vehicle_type' => ['nullable', Rule::enum(VehicleType::class)],
        ]);

        VehicleCatalogue::learn($vehicleMake->name, $validated['name'], VehicleType::tryFrom($validated['vehicle_type'] ?? ''));

        return redirect()->route('catalogue.show', $vehicleMake)->with('status', "{$validated['name']} added.");
    }

    public function updateModel(Request $request, VehicleModel $vehicleModel): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('vehicle_models')->where('vehicle_make_id', $vehicleModel->vehicle_make_id)->ignore($vehicleModel)],
            'vehicle_type' => ['nullable', Rule::enum(VehicleType::class)],
        ]);

        $vehicleModel->update($validated);

        return redirect()->route('catalogue.show', $vehicleModel->make)->with('status', "{$vehicleModel->name} updated.");
    }

    public function destroyModel(VehicleModel $vehicleModel): RedirectResponse
    {
        $make = $vehicleModel->make;

        $vehicleModel->delete();

        return redirect()->route('catalogue.show', $make)->with('status', "{$vehicleModel->name} removed.");
    }

    public function storeVersion(Request $request, VehicleModel $vehicleModel): RedirectResponse
    {
        $validated = $request->validateWithBag("version{$vehicleModel->id}", [
            'name' => ['required', 'string', 'max:80', Rule::unique('vehicle_versions')->where('vehicle_model_id', $vehicleModel->id)],
            'year_from' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'year_to' => ['nullable', 'integer', 'min:1950', 'max:'.(now()->year + 1), 'gte:year_from'],
            'fuel_type' => ['nullable', Rule::enum(FuelType::class)],
        ]);

        $vehicleModel->versions()->create($validated);

        return redirect()->to(route('catalogue.show', $vehicleModel->make)."#model-{$vehicleModel->id}")->with('status', "{$validated['name']} added to {$vehicleModel->name}.");
    }

    public function destroyVersion(VehicleVersion $vehicleVersion): RedirectResponse
    {
        $model = $vehicleVersion->model;

        $vehicleVersion->delete();

        return redirect()->to(route('catalogue.show', $model->make)."#model-{$model->id}")->with('status', 'Version removed.');
    }

    /**
     * The models of one make, for the vehicle form's suggestions.
     */
    public function models(Request $request): JsonResponse
    {
        $make = VehicleMake::named($request->string('make')->value());

        return response()->json($make
            ? $make->models()->with('versions')->get()->map(fn (VehicleModel $model) => [
                'name' => $model->name,
                'type' => $model->vehicle_type?->value,
                'versions' => $model->versions->map(fn (VehicleVersion $version) => [
                    'name' => $version->name,
                    'fuel' => $version->fuel_type?->value,
                ]),
            ])
            : []);
    }

    public function vin(string $vin): JsonResponse
    {
        $vin = strtoupper(trim($vin));

        if (! preg_match('/^[A-HJ-NPR-Z0-9]{11,17}$/', $vin)) {
            return response()->json(['message' => 'A VIN has 17 letters and digits, and never I, O or Q.'], 422);
        }

        try {
            $details = VehicleCatalogue::decodeVin($vin);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'The vehicle database could not be reached. Fill the details in by hand.'], 503);
        }

        return $details
            ? response()->json($details)
            : response()->json(['message' => 'The vehicle database does not know this VIN. Fill the details in by hand.'], 404);
    }
}
