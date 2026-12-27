@php
    $account = $jobCard->exists ? $jobCard->customer : $vehicle->customer;
@endphp

@if ($account->is_fleet || filled($jobCard->order_number))
    <x-field name="order_number" :label="$account->requires_order_number ? 'Customer\'s order number' : 'Customer\'s order number (optional)'" hint="Printed on the invoice." class="max-w-sm">
        <input id="order_number" name="order_number" type="text" value="{{ old('order_number', $jobCard->order_number) }}" class="input" maxlength="60" @required($account->requires_order_number)>
    </x-field>
@endif

<x-field name="complaint" label="What the customer reported" hint="Write it in the customer's own words.">
    <textarea id="complaint" name="complaint" rows="4" class="input" required>{{ old('complaint', $jobCard->complaint ?? ($appointment->reason ?? '')) }}</textarea>
</x-field>

@if ($jobCard->exists)
    <x-field name="diagnosis" label="Diagnosis" hint="What the technician found.">
        <textarea id="diagnosis" name="diagnosis" rows="4" class="input">{{ old('diagnosis', $jobCard->diagnosis) }}</textarea>
    </x-field>
@endif

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="odometer" label="Odometer reading">
        <input id="odometer" name="odometer" type="number" min="0" inputmode="numeric" value="{{ old('odometer', $jobCard->odometer) }}" class="input">
    </x-field>

    <x-field name="promised_at" label="Promised to the customer for">
        <input id="promised_at" name="promised_at" type="datetime-local" value="{{ old('promised_at', $jobCard->promised_at?->format('Y-m-d\TH:i')) }}" class="input">
    </x-field>
</div>

<x-field name="technician_id" label="Technician">
    <select id="technician_id" name="technician_id" class="input">
        <option value="">Assign later</option>
        @foreach ($technicians as $technician)
            <option value="{{ $technician->id }}" @selected((int) old('technician_id', $jobCard->technician_id) === $technician->id)>
                {{ $technician->name }}
            </option>
        @endforeach
    </select>
</x-field>

<x-optional-section title="Workshop plan" hint="Bay, start time and hours"
                    :open="filled(old('bay_id', $jobCard->bay_id ?? $appointment?->bay_id)) || filled(old('planned_start', $jobCard->planned_start)) || $appointment !== null || $errors->hasAny(['bay_id', 'planned_start', 'planned_hours'])">

    <div class="grid gap-4 sm:grid-cols-3">
        <x-field name="bay_id" label="Bay">
            <select id="bay_id" name="bay_id" class="input">
                <option value="">Decide later</option>
                @foreach ($bays as $bay)
                    <option value="{{ $bay->id }}" @selected((int) old('bay_id', $jobCard->bay_id ?? $appointment?->bay_id) === $bay->id)>{{ $bay->name }}</option>
                @endforeach
            </select>
        </x-field>

        <x-field name="planned_start" label="Work starts">
            <input id="planned_start" name="planned_start" type="datetime-local" step="900" value="{{ old('planned_start', ($jobCard->planned_start ?? $appointment?->scheduled_at)?->format('Y-m-d\TH:i')) }}" class="input">
        </x-field>

        <x-field name="planned_hours" label="Hours needed">
            <input id="planned_hours" name="planned_hours" type="number" step="0.25" min="0.25" value="{{ old('planned_hours', $jobCard->planned_hours ?? $appointment?->planned_hours) }}" class="input">
        </x-field>
    </div>
    <p class="field-hint">
        @if ($bays->isEmpty())
            No bays are set up yet. <a href="{{ route('bays.index') }}" class="link">Add them</a> to plan where vehicles go.
        @else
            A job with a start and a length counts towards that day on the planner.
        @endif
    </p>
</x-optional-section>

@if ($warrantyInvoices->isNotEmpty())
    <x-field name="warranty_invoice_id" label="Warranty return" hint="Choose the earlier invoice if the customer is back because that work has failed.">
        <select id="warranty_invoice_id" name="warranty_invoice_id" class="input">
            <option value="">No, this is new work</option>
            @foreach ($warrantyInvoices as $earlier)
                <option value="{{ $earlier->id }}" @selected((int) old('warranty_invoice_id', $jobCard->warranty_invoice_id) === $earlier->id)>
                    {{ $earlier->number }}, {{ $earlier->issued_at->format('j M Y') }}: {{ Str::limit($earlier->items->pluck('description')->implode(', '), 60) }}
                </option>
            @endforeach
        </select>
    </x-field>
@endif

@if ($insurers->isNotEmpty())
    <x-optional-section title="Insurance claim" hint="Insurer, claim number and excess"
                        :open="filled(old('insurer_id', $jobCard->insurer_id)) || $errors->hasAny(['insurer_id', 'claim_number', 'excess'])">

        <div class="grid gap-4 sm:grid-cols-3">
            <x-field name="insurer_id" label="Insurer">
                <select id="insurer_id" name="insurer_id" class="input">
                    <option value="">Not an insurance job</option>
                    @foreach ($insurers as $insurer)
                        <option value="{{ $insurer->id }}" @selected((int) old('insurer_id', $jobCard->insurer_id) === $insurer->id)>{{ $insurer->name }}</option>
                    @endforeach
                </select>
            </x-field>

            <x-field name="claim_number" label="Claim number">
                <input id="claim_number" name="claim_number" type="text" value="{{ old('claim_number', $jobCard->claim_number) }}" class="input">
            </x-field>

            <x-field name="excess" label="Policy excess">
                <input id="excess" name="excess" type="number" step="0.01" min="0" value="{{ old('excess', $jobCard->excess ? App\Support\Money::toInput($jobCard->excess) : '') }}" class="input">
            </x-field>
        </div>
        <p class="field-hint">The insurer is invoiced for the work, less the excess. The owner gets a separate invoice for the excess.</p>
    </x-optional-section>
@else
    <p class="text-sm text-ink-soft">
        Insurance job? No insurers are set up yet.
        <a href="{{ route('insurers.create') }}" class="link">Add the insurance company</a> first; it can then be chosen here.
    </p>
@endif
