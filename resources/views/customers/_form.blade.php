<x-field name="name" label="Name">
    <input id="name" name="name" type="text" value="{{ old('name', $customer->name) }}" class="input" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="phone" label="Phone">
        <input id="phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}" class="input" required>
    </x-field>

    <x-field name="email" label="Email (optional)">
        <input id="email" name="email" type="email" value="{{ old('email', $customer->email) }}" class="input">
    </x-field>
</div>

<label class="flex items-center gap-2">
    <input type="checkbox" name="accepts_messages" value="1" class="size-4 accent-petrol" @checked(old('accepts_messages', $customer->accepts_messages))>
    Happy to get text updates about their vehicle
</label>

<x-field name="address" label="Address (optional)">
    <input id="address" name="address" type="text" value="{{ old('address', $customer->address) }}" class="input">
</x-field>

<x-field name="tax_number" label="Tax registration number (optional)" hint="For business customers who need it shown on their invoices." class="max-w-sm">
    <input id="tax_number" name="tax_number" type="text" value="{{ old('tax_number', $customer->tax_number) }}" class="input">
</x-field>

<x-field name="payment_terms_days" label="Account customer: days to pay (optional)" hint="Leave empty for customers who pay when they collect the vehicle. For fleets and companies on credit, enter the agreed terms, such as 30." class="max-w-sm">
    <input id="payment_terms_days" name="payment_terms_days" type="number" min="1" max="365" value="{{ old('payment_terms_days', $customer->payment_terms_days) }}" class="input max-w-32">
</x-field>

<x-optional-section title="Fleet or company account" hint="Credit limit, discount and order numbers"
                    :open="(bool) old('is_fleet', $customer->is_fleet) || $errors->hasAny(['contact_name', 'credit_limit', 'discount_percent'])">

    <label class="flex items-start gap-2">
        <input type="checkbox" name="is_fleet" value="1" class="mt-1 size-4 accent-petrol" @checked(old('is_fleet', $customer->is_fleet))>
        <span>
            This customer runs a fleet
            <span class="block text-sm text-ink-soft">Lists them under Fleets. The fields below only apply when this is ticked.</span>
        </span>
    </label>

    <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <x-field name="contact_name" label="Who to deal with (optional)" hint="The fleet manager or accounts contact.">
            <input id="contact_name" name="contact_name" type="text" value="{{ old('contact_name', $customer->contact_name) }}" class="input">
        </x-field>

        <x-field name="credit_limit" label="Credit limit (optional)" hint="The front desk is warned at check-in when the account owes more than this.">
            <input id="credit_limit" name="credit_limit" type="number" step="0.01" min="0" value="{{ old('credit_limit', $customer->credit_limit !== null ? App\Support\Money::toInput($customer->credit_limit) : '') }}" class="input">
        </x-field>

        <x-field name="discount_percent" label="Account discount (%)" hint="Offered as the discount when a job is invoiced. Leave at 0 for none.">
            <input id="discount_percent" name="discount_percent" type="number" step="0.5" min="0" max="100" value="{{ old('discount_percent', $customer->discount_percent + 0) }}" class="input max-w-32">
        </x-field>
    </div>

    <label class="mt-4 flex items-start gap-2">
        <input type="checkbox" name="requires_order_number" value="1" class="mt-1 size-4 accent-petrol" @checked(old('requires_order_number', $customer->requires_order_number))>
        <span>
            Work needs the customer's order number
            <span class="block text-sm text-ink-soft">A job card cannot be opened for this account without one.</span>
        </span>
    </label>
</x-optional-section>

<x-field name="notes" label="Notes (optional)" hint="Anything the front desk should know, such as who usually drops the car off.">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $customer->notes) }}</textarea>
</x-field>
