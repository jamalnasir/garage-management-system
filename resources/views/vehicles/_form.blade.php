<x-field name="registration" label="Registration number" hint="Spaces and dashes are removed when saved.">
    <input id="registration" name="registration" type="text" value="{{ old('registration', $vehicle->registration) }}" class="input max-w-xs uppercase" autocapitalize="characters" required>
</x-field>

<div data-vehicle-form data-vin-url="{{ route('catalogue.vin', ['vin' => '__VIN__']) }}" class="space-y-4">
    <x-field name="vin" label="VIN or chassis number (optional)" hint="Look up fills in what the US vehicle database knows about this VIN. It works best for vehicles built for North America.">
        <div class="flex max-w-md gap-2">
            <input id="vin" name="vin" type="text" maxlength="17" value="{{ old('vin', $vehicle->vin) }}" class="input uppercase" data-vin>
            <button type="button" class="btn btn-plain" data-vin-lookup>Look up</button>
        </div>
        <p class="field-hint" role="status" data-vin-result hidden></p>
    </x-field>

    <x-vehicle-picker :make="$vehicle->make" :model="$vehicle->model" :models-url="route('catalogue.models')" />

    <p class="field-hint -mt-2">Choosing a make loads its models. Anything typed under “Not listed” is added to the vehicle list when you save.</p>


    <div class="grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_minmax(0,1fr)]">
        <x-field name="version" label="Engine or version (optional)">
            <input id="version" name="version" type="text" value="{{ old('version', $vehicle->version) }}" class="input" placeholder="1.6 TDI 105 hp" list="version-options" autocomplete="off" data-version>
            <datalist id="version-options"></datalist>
        </x-field>

        <x-field name="vehicle_type" label="Type of vehicle (optional)">
            <select id="vehicle_type" name="vehicle_type" class="input" data-vehicle-type>
                <option value="">Not recorded</option>
                @foreach (App\Enums\VehicleType::cases() as $type)
                    <option value="{{ $type->value }}" @selected(old('vehicle_type', $vehicle->vehicle_type?->value) === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </x-field>

        <x-field name="year" label="Year (optional)">
            <input id="year" name="year" type="number" min="1950" max="{{ now()->year + 1 }}" inputmode="numeric" value="{{ old('year', $vehicle->year) }}" class="input" data-year>
        </x-field>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-field name="fuel_type" label="Fuel (optional)">
            <select id="fuel_type" name="fuel_type" class="input" data-fuel>
                <option value="">Not recorded</option>
                @foreach (App\Enums\FuelType::cases() as $fuel)
                    <option value="{{ $fuel->value }}" @selected(old('fuel_type', $vehicle->fuel_type?->value) === $fuel->value)>{{ $fuel->label() }}</option>
                @endforeach
            </select>
        </x-field>

        <x-field name="transmission" label="Gearbox (optional)">
            <select id="transmission" name="transmission" class="input" data-transmission>
                <option value="">Not recorded</option>
                @foreach (App\Enums\Transmission::cases() as $gearbox)
                    <option value="{{ $gearbox->value }}" @selected(old('transmission', $vehicle->transmission?->value) === $gearbox->value)>{{ $gearbox->label() }}</option>
                @endforeach
            </select>
        </x-field>

        <x-field name="color" label="Colour (optional)">
            <input id="color" name="color" type="text" value="{{ old('color', $vehicle->color) }}" class="input">
        </x-field>
    </div>
</div>

@if ($customer->is_fleet || $vehicle->fleet_number || $vehicle->driver_name)
    <fieldset class="rounded-md border border-line p-4">
        <legend class="px-1 text-sm font-medium">Fleet vehicle</legend>

        <div class="grid gap-4 sm:grid-cols-3">
            <x-field name="fleet_number" label="Unit number (optional)" hint="What the fleet calls it, such as V12.">
                <input id="fleet_number" name="fleet_number" type="text" value="{{ old('fleet_number', $vehicle->fleet_number) }}" class="input" maxlength="30">
            </x-field>

            <x-field name="driver_name" label="Usual driver (optional)">
                <input id="driver_name" name="driver_name" type="text" value="{{ old('driver_name', $vehicle->driver_name) }}" class="input">
            </x-field>

            <x-field name="driver_phone" label="Driver's phone (optional)">
                <input id="driver_phone" name="driver_phone" type="tel" value="{{ old('driver_phone', $vehicle->driver_phone) }}" class="input">
            </x-field>
        </div>
    </fieldset>
@endif

<x-field name="notes" label="Notes (optional)">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $vehicle->notes) }}</textarea>
</x-field>
