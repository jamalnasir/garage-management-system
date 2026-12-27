@php
    $rows = old('services', $plan->exists ? $plan->services->map(fn ($service) => ['service_id' => $service->id, 'quantity' => $service->pivot->quantity])->all() : []);
    $rowCount = max(4, count($rows) + 1);
@endphp

<x-field name="name" label="Name" hint="As it should read to the customer, for example One year of servicing.">
    <input id="name" name="name" type="text" value="{{ old('name', $plan->name) }}" class="input" required>
</x-field>

<x-field name="description" label="Description (optional)">
    <input id="description" name="description" type="text" value="{{ old('description', $plan->description) }}" class="input">
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="price" label="Price" :hint="config('garage.tax_rate') > 0 ? (config('garage.tax_inclusive') ? 'Including '.config('garage.tax_label').'.' : 'Before '.config('garage.tax_label').'.') : null">
        <input id="price" name="price" type="number" step="0.01" min="0.01" value="{{ old('price', $plan->exists ? App\Support\Money::toInput($plan->price) : '') }}" class="input" required>
    </x-field>

    <x-field name="months" label="Runs for (months)">
        <input id="months" name="months" type="number" min="1" max="60" value="{{ old('months', $plan->months) }}" class="input max-w-32" required>
    </x-field>
</div>

<fieldset>
    <legend class="field-label">Services covered, and how many times each</legend>

    @if ($services->isEmpty())
        <p class="text-ink-soft">There are no priced services yet. <a href="{{ route('services.index') }}" class="link">Set up the price list</a> first.</p>
    @else
        <div class="space-y-2">
            @for ($i = 0; $i < $rowCount; $i++)
                <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                    <div>
                        <label for="service-{{ $i }}" class="sr-only">Service {{ $i + 1 }}</label>
                        <select id="service-{{ $i }}" name="services[{{ $i }}][service_id]" class="input">
                            <option value="">No service</option>
                            @foreach ($services as $service)
                                <option value="{{ $service->id }}" @selected((int) ($rows[$i]['service_id'] ?? 0) === $service->id)>{{ $service->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="service-quantity-{{ $i }}" class="sr-only">Times service {{ $i + 1 }} can be used</label>
                        <input id="service-quantity-{{ $i }}" name="services[{{ $i }}][quantity]" type="number" min="1" max="99" value="{{ $rows[$i]['quantity'] ?? '' }}" class="input text-right" placeholder="Times">
                    </div>
                </div>
            @endfor
        </div>
        <p class="field-hint">Need more rows? Save, then edit the plan again.</p>
    @endif

    @foreach (collect($errors->get('services'))->merge($errors->get('services.*'))->flatten()->unique() as $message)
        <p class="field-error">{{ $message }}</p>
    @endforeach
</fieldset>

<label class="flex items-start gap-2">
    <input type="checkbox" name="covers_parts" value="1" class="mt-1 size-4 accent-petrol" @checked(old('covers_parts', $plan->covers_parts))>
    <span>
        Parts are included
        <span class="block text-sm text-ink-soft">The parts each service normally uses are free too. Leave unticked to cover labour only.</span>
    </span>
</label>

@if (config('garage.tax_rate') > 0)
    <label class="flex items-center gap-2">
        <input type="checkbox" name="taxable" value="1" class="size-4 accent-petrol" @checked(old('taxable', $plan->taxable))>
        {{ config('garage.tax_label') }} applies to this plan
    </label>
@endif

<label class="flex items-center gap-2">
    <input type="checkbox" name="is_active" value="1" class="size-4 accent-petrol" @checked(old('is_active', $plan->is_active))>
    On sale
</label>
