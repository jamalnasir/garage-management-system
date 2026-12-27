@php
    $chosen = array_map('intval', old('services', $package->exists ? $package->services->modelKeys() : []));
@endphp

<x-field name="name" label="Name" hint="As customers know it, for example Full service or Winter check.">
    <input id="name" name="name" type="text" value="{{ old('name', $package->name) }}" class="input" required>
</x-field>

<x-field name="description" label="Description (optional)">
    <input id="description" name="description" type="text" value="{{ old('description', $package->description) }}" class="input">
</x-field>

<fieldset>
    <legend class="field-label">Services included</legend>

    @if ($services->isEmpty())
        <p class="text-ink-soft">There are no priced services yet. <a href="{{ route('services.index') }}" class="link">Set up the price list</a> first.</p>
    @else
        <div class="max-h-96 space-y-3 overflow-y-auto rounded-md border border-line p-3">
            @foreach ($services as $category => $group)
                <div>
                    @if ($category !== '' || $services->count() > 1)
                        <p class="mb-1 text-sm font-medium text-ink-soft">{{ $category !== '' ? $category : 'No category' }}</p>
                    @endif
                    <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2">
                        @foreach ($group as $service)
                            <label class="flex items-start gap-2 text-[0.9375rem]">
                                <input type="checkbox" name="services[]" value="{{ $service->id }}" class="mt-1 size-4 accent-petrol" @checked(in_array($service->id, $chosen, true))>
                                <span>{{ $service->name }} <span class="text-ink-soft">@money($service->price)</span></span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @error('services')
        <p class="field-error">{{ $message }}</p>
    @enderror
</fieldset>

<x-field name="price" label="Package price for the labour" hint="One price for all the labour in the package. Parts are added at their usual prices.">
    <input id="price" name="price" type="number" step="0.01" min="0" value="{{ old('price', $package->exists ? App\Support\Money::toInput($package->price) : '') }}" class="input max-w-40" required>
</x-field>

<label class="flex items-center gap-2">
    <input type="checkbox" name="is_active" value="1" class="size-4 accent-petrol" @checked(old('is_active', $package->is_active))>
    Offered to customers
</label>
