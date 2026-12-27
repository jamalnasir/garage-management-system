<x-field name="name" label="Name">
    <input id="name" name="name" type="text" value="{{ old('name', $equipment->name) }}" class="input" placeholder="Two-post lift, bay 1" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    @php
        $chosenKind = old('kind', $equipment->kind);
        $typedKind = old('kind_other', filled($chosenKind) && ! in_array($chosenKind, $kinds, true) ? $chosenKind : null);
    @endphp

    <x-field name="kind" label="Type">
        <select id="kind" name="kind" class="input" data-other-box="kind-other-box">
            <option value="">Not set</option>
            @foreach ($kinds as $kind)
                <option value="{{ $kind }}" @selected($chosenKind === $kind)>{{ $kind }}</option>
            @endforeach
            <option value="__other" @selected(filled($typedKind))>Not listed, type it in</option>
        </select>

        <div id="kind-other-box" class="mt-2">
            <label for="kind_other" class="sr-only">Type, if it is not listed</label>
            <input id="kind_other" name="kind_other" type="text" value="{{ $typedKind }}" maxlength="60" class="input" placeholder="Type, if it is not listed">
        </div>
    </x-field>

    <x-field name="serial_number" label="Serial number (optional)">
        <input id="serial_number" name="serial_number" type="text" value="{{ old('serial_number', $equipment->serial_number) }}" class="input">
    </x-field>
</div>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="bay_id" label="Where it is">
        <select id="bay_id" name="bay_id" class="input">
            <option value="">Not in a bay</option>
            @foreach ($bays as $bay)
                <option value="{{ $bay->id }}" @selected((int) old('bay_id', $equipment->bay_id) === $bay->id)>{{ $bay->name }}</option>
            @endforeach
        </select>
    </x-field>

    <x-field name="purchased_on" label="Bought on (optional)">
        <input id="purchased_on" name="purchased_on" type="date" value="{{ old('purchased_on', $equipment->purchased_on?->toDateString()) }}" max="{{ today()->toDateString() }}" class="input">
    </x-field>
</div>

<fieldset class="rounded-md border border-line p-4">
    <legend class="px-1 text-sm font-medium">Service and calibration</legend>

    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="check_interval_months" label="Due every (months)" hint="Leave empty if it has no regular schedule.">
            <input id="check_interval_months" name="check_interval_months" type="number" min="1" max="120" value="{{ old('check_interval_months', $equipment->check_interval_months) }}" class="input max-w-32">
        </x-field>

        <x-field name="next_check_on" label="Next due on" hint="Moves on by itself each time a service is recorded.">
            <input id="next_check_on" name="next_check_on" type="date" value="{{ old('next_check_on', $equipment->next_check_on?->toDateString()) }}" class="input">
        </x-field>
    </div>
</fieldset>

<x-field name="notes" label="Notes (optional)" hint="Supplier, safe working load, where the certificate is.">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $equipment->notes) }}</textarea>
</x-field>

<label class="flex items-start gap-2">
    <input type="checkbox" name="is_active" value="1" class="mt-1 size-4 accent-petrol" @checked(old('is_active', $equipment->is_active))>
    <span>
        In use
        <span class="block text-sm text-ink-soft">Untick when it is sold or scrapped. Its history is kept.</span>
    </span>
</label>
