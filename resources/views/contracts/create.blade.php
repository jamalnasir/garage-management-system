<x-layout.app title="Sell a contract">
    <x-slot:back>
        <a href="{{ route('vehicles.show', $vehicle) }}" class="link">{{ $vehicle->registration }}</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <div class="sheet mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <x-plate :registration="$vehicle->registration" class="text-lg" />
                <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
            </div>
            <p class="text-sm text-ink-soft">{{ $vehicle->customer->name }}, {{ $vehicle->customer->phone }}</p>
        </div>

        @if ($current)
            <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
                This vehicle already has a contract running,
                <a href="{{ route('contracts.show', $current) }}" class="link">{{ $current->number }}</a>, until {{ $current->ends_on->format('j M Y') }}.
                A renewal usually starts the day after.
            </p>
        @endif

        @if ($plans->isEmpty())
            <p class="sheet p-6 text-ink-soft">There are no plans on sale. <a href="{{ route('contract-plans.create') }}" class="link">Add a plan</a> first.</p>
        @else
            <form method="POST" action="{{ route('contracts.store') }}" class="sheet space-y-4 p-5">
                @csrf
                <input type="hidden" name="vehicle_id" value="{{ $vehicle->id }}">

                <fieldset>
                    <legend class="field-label">Plan</legend>
                    <div class="space-y-2">
                        @foreach ($plans as $plan)
                            <label class="flex items-start gap-3 rounded-md border border-line p-3 has-checked:border-petrol has-checked:ring-1 has-checked:ring-petrol">
                                <input type="radio" name="contract_plan_id" value="{{ $plan->id }}" class="mt-1 size-4 accent-petrol" @checked((int) old('contract_plan_id', $plans->count() === 1 ? $plan->id : 0) === $plan->id) required>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-baseline justify-between gap-x-4">
                                        <span class="font-medium">{{ $plan->name }}</span>
                                        <span class="tabular-nums">@money($plan->price), {{ $plan->months }} {{ Str::plural('month', $plan->months) }}</span>
                                    </span>
                                    <span class="block text-sm text-ink-soft">
                                        {{ $plan->services->map(fn ($service) => $service->pivot->quantity.' × '.$service->name)->implode(', ') }}.
                                        {{ $plan->covers_parts ? 'Parts included.' : 'Labour only.' }}
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('contract_plan_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </fieldset>

                <x-field name="starts_on" label="Starts on" class="max-w-xs">
                    <input id="starts_on" name="starts_on" type="date" value="{{ old('starts_on', ($current ? $current->ends_on->addDay() : today())->toDateString()) }}" class="input" required>
                </x-field>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="method" label="Paid by" hint="Records payment in full. Choose Not paid yet to take the money later.">
                        <select id="method" name="method" class="input">
                            <option value="">Not paid yet</option>
                            @foreach ($methods as $method)
                                <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
                            @endforeach
                        </select>
                    </x-field>

                    <x-field name="reference" label="Payment reference (optional)">
                        <input id="reference" name="reference" type="text" value="{{ old('reference') }}" class="input">
                    </x-field>
                </div>

                <x-field name="notes" label="Notes (optional)">
                    <input id="notes" name="notes" type="text" value="{{ old('notes') }}" class="input">
                </x-field>

                @if (config('garage.tax_rate') > 0 && ! config('garage.tax_inclusive'))
                    <p class="text-sm text-ink-soft">{{ config('garage.tax_label') }} at {{ config('garage.tax_rate') + 0 }}% is added to the plan price where it applies.</p>
                @endif

                <div class="flex gap-2 pt-1">
                    <button class="btn btn-primary">Sell contract</button>
                    <a href="{{ route('vehicles.show', $vehicle) }}" class="btn btn-plain">Cancel</a>
                </div>
            </form>
        @endif
    </div>
</x-layout.app>
