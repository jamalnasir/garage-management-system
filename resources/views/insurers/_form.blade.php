<x-field name="name" label="Company name">
    <input id="name" name="name" type="text" value="{{ old('name', $insurer->name) }}" class="input" placeholder="Northern Mutual Insurance" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="phone" label="Claims phone">
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $insurer->phone) }}" class="input" required>
    </x-field>

    <x-field name="email" label="Claims email (optional)" hint="Invoices and statements are sent here.">
        <input id="email" name="email" type="email" value="{{ old('email', $insurer->email) }}" class="input">
    </x-field>
</div>

<x-field name="address" label="Address (optional)" hint="Printed on their invoices.">
    <input id="address" name="address" type="text" value="{{ old('address', $insurer->address) }}" class="input">
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="payment_terms_days" label="Days they take to pay" hint="Sets the due date on their invoices.">
        <input id="payment_terms_days" name="payment_terms_days" type="number" min="1" max="365" value="{{ old('payment_terms_days', $insurer->payment_terms_days) }}" class="input max-w-32" required>
    </x-field>

    <x-field name="tax_number" label="Tax registration number (optional)">
        <input id="tax_number" name="tax_number" type="text" value="{{ old('tax_number', $insurer->tax_number) }}" class="input">
    </x-field>
</div>

<x-field name="notes" label="Notes (optional)" hint="Assessor contacts, approval rules, how they want claims submitted.">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $insurer->notes) }}</textarea>
</x-field>
