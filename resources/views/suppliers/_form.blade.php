<x-field name="name" label="Name">
    <input id="name" name="name" type="text" value="{{ old('name', $supplier->name) }}" class="input" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="phone" label="Phone (optional)">
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $supplier->phone) }}" class="input">
    </x-field>

    <x-field name="email" label="Email (optional)">
        <input id="email" name="email" type="email" value="{{ old('email', $supplier->email) }}" class="input">
    </x-field>
</div>

<x-field name="address" label="Address (optional)">
    <input id="address" name="address" type="text" value="{{ old('address', $supplier->address) }}" class="input">
</x-field>

<x-field name="notes" label="Notes (optional)" hint="Account number, who to ask for, delivery days.">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $supplier->notes) }}</textarea>
</x-field>
