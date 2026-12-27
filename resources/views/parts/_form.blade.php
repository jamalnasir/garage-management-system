<x-field name="name" label="Name">
    <input id="name" name="name" type="text" value="{{ old('name', $part->name) }}" class="input" placeholder="Oil filter, Corolla 2014 to 2019" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="sku" label="Part number (optional)">
        <input id="sku" name="sku" type="text" value="{{ old('sku', $part->sku) }}" class="input">
    </x-field>

    <x-field name="location" label="Shelf or bin (optional)">
        <input id="location" name="location" type="text" value="{{ old('location', $part->location) }}" class="input" placeholder="Rack B, shelf 3">
    </x-field>
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="oem_number" label="Manufacturer's number (optional)" hint="The vehicle maker's own number for this part, often called the OEM number.">
        <input id="oem_number" name="oem_number" type="text" value="{{ old('oem_number', $part->oem_number) }}" class="input">
    </x-field>

    <x-field name="alternative_numbers" label="Alternative numbers (optional)" hint="Other brands' numbers for the same part, separated by commas. Search finds them.">
        <input id="alternative_numbers" name="alternative_numbers" type="text" value="{{ old('alternative_numbers', $part->alternative_numbers) }}" class="input" placeholder="W 712/75, OC 1063">
    </x-field>
</div>

<x-field name="barcode" label="Barcode (optional)" hint="Click here and scan the code on the box. Leave empty to print a label of your own.">
    <input id="barcode" name="barcode" type="text" value="{{ old('barcode', $part->barcode) }}" class="input max-w-sm" autocomplete="off">
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="cost_price" label="Cost price" hint="What the garage pays. Updated when a delivery is recorded.">
        <input id="cost_price" name="cost_price" type="number" step="0.01" min="0" value="{{ old('cost_price', App\Support\Money::toInput($part->cost_price)) }}" class="input">
    </x-field>

    <x-field name="sell_price" label="Selling price" hint="Filled in on estimates when this part is chosen.">
        <input id="sell_price" name="sell_price" type="number" step="0.01" min="0" value="{{ old('sell_price', App\Support\Money::toInput($part->sell_price)) }}" class="input" required>
    </x-field>
</div>

<div class="grid gap-4 sm:grid-cols-2">
    @unless ($part->exists)
        <x-field name="opening_stock" label="On the shelf now" hint="Count what you have today.">
            <input id="opening_stock" name="opening_stock" type="number" step="0.01" min="0" value="{{ old('opening_stock') }}" class="input">
        </x-field>
    @endunless

    <x-field name="reorder_level" label="Reorder when down to" hint="Leave empty for parts you only buy to order.">
        <input id="reorder_level" name="reorder_level" type="number" step="0.01" min="0" value="{{ old('reorder_level', $part->reorder_level) }}" class="input">
    </x-field>

    <x-field name="warranty_months" label="Guarantee in months (optional)" :hint="'Leave empty for the garage\'s usual '.config('garage.warranty_months').' months. Enter 0 for none.'">
        <input id="warranty_months" name="warranty_months" type="number" min="0" max="120" value="{{ old('warranty_months', $part->warranty_months) }}" class="input max-w-32">
    </x-field>
</div>

<x-field name="supplier_id" label="Usual supplier (optional)">
    <select id="supplier_id" name="supplier_id" class="input max-w-sm">
        <option value="">None</option>
        @foreach ($suppliers as $supplier)
            <option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $part->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>
        @endforeach
    </select>
</x-field>

<label class="flex items-center gap-2">
    <input type="checkbox" name="is_active" value="1" class="size-4 accent-petrol" @checked(old('is_active', $part->is_active))>
    Still stocked
</label>
