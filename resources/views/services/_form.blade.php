@php
    $rows = old('parts', $service->exists ? $service->parts->map(fn ($part) => ['part_id' => $part->id, 'quantity' => $part->pivot->quantity + 0])->all() : []);
    $rowCount = max(3, count($rows) + 1);
@endphp

<x-field name="name" label="Name" hint="As it should read on the estimate and invoice.">
    <input id="name" name="name" type="text" value="{{ old('name', $service->name) }}" class="input" placeholder="Front brake pad replacement" required>
</x-field>

<x-field name="category" label="Category (optional)" hint="Groups the price list, for example Brake system or Tyres and wheels.">
    <input id="category" name="category" type="text" value="{{ old('category', $service->category) }}" class="input max-w-sm" list="category-options" autocomplete="off">
    <datalist id="category-options">
        @foreach ($categories as $category)
            <option value="{{ $category }}"></option>
        @endforeach
    </datalist>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="price" label="Labour price">
        <input id="price" name="price" type="number" step="0.01" min="0" value="{{ old('price', App\Support\Money::toInput($service->price)) }}" class="input" required>
    </x-field>

    <x-field name="hours" label="Labour hours sold" hint="How long the job is charged as. Leave empty if you do not track hours.">
        <input id="hours" name="hours" type="number" step="0.01" min="0" value="{{ old('hours', $service->hours ?: null) }}" class="input">
    </x-field>
</div>

<x-field name="warranty_months" label="Guarantee on the labour, in months (optional)" :hint="'Leave empty for the garage\'s usual '.config('garage.warranty_months').' months. Enter 0 for none.'">
    <input id="warranty_months" name="warranty_months" type="number" min="0" max="120" value="{{ old('warranty_months', $service->warranty_months) }}" class="input max-w-32">
</x-field>

<fieldset>
    <legend class="field-label">Parts this job normally uses</legend>
    <p class="field-hint mt-0 mb-2">They are added to the estimate at their current selling price and taken from stock when used.</p>

    @if ($parts->isEmpty())
        <p class="text-ink-soft">There are no parts in stock yet. <a href="{{ route('parts.create') }}" class="link">Add a part</a> to include it here.</p>
    @else
        <div class="space-y-2">
            @for ($i = 0; $i < $rowCount; $i++)
                <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                    <div>
                        <label for="part-{{ $i }}" class="sr-only">Part {{ $i + 1 }}</label>
                        <select id="part-{{ $i }}" name="parts[{{ $i }}][part_id]" class="input">
                            <option value="">No part</option>
                            @foreach ($parts as $part)
                                <option value="{{ $part->id }}" @selected((int) ($rows[$i]['part_id'] ?? 0) === $part->id)>{{ $part->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="part-quantity-{{ $i }}" class="sr-only">Quantity of part {{ $i + 1 }}</label>
                        <input id="part-quantity-{{ $i }}" name="parts[{{ $i }}][quantity]" type="number" step="0.01" min="0.01" value="{{ $rows[$i]['quantity'] ?? '' }}" class="input text-right" placeholder="Qty">
                    </div>
                </div>
            @endfor
        </div>
        <p class="field-hint">Need more rows? Save, then edit the service again.</p>
    @endif

    @foreach (collect($errors->get('parts.*'))->flatten()->unique() as $message)
        <p class="field-error">{{ $message }}</p>
    @endforeach
</fieldset>

@if (config('garage.tax_rate') > 0)
    <label class="flex items-center gap-2">
        <input type="checkbox" name="taxable" value="1" class="size-4 accent-petrol" @checked(old('taxable', $service->taxable))>
        {{ config('garage.tax_label') }} applies to this service
    </label>
@endif

<label class="flex items-center gap-2">
    <input type="checkbox" name="is_active" value="1" class="size-4 accent-petrol" @checked(old('is_active', $service->is_active))>
    Offered to customers
</label>
