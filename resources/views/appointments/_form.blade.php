<x-field name="scheduled_at" label="Date and time" class="max-w-xs">
    <input id="scheduled_at" name="scheduled_at" type="datetime-local" step="900"
           value="{{ old('scheduled_at', $appointment->scheduled_at?->format('Y-m-d\TH:i')) }}"
           min="{{ now()->format('Y-m-d\TH:i') }}" class="input" required>
</x-field>

<x-field name="reason" label="Work booked" hint="Shown to the customer in the confirmation, and copied to the job card at check-in.">
    <input id="reason" name="reason" type="text" value="{{ old('reason', $appointment->reason) }}" class="input" placeholder="Full service and brake check" required>
</x-field>

<div class="grid gap-4 sm:grid-cols-2">
    <x-field name="planned_hours" label="Time needed in hours (optional)" hint="Fills the day on the planner.">
        <input id="planned_hours" name="planned_hours" type="number" step="0.25" min="0.25" value="{{ old('planned_hours', $appointment->planned_hours) }}" class="input max-w-32">
    </x-field>

    @if ($bays->isNotEmpty())
        <x-field name="bay_id" label="Bay (optional)" hint="Holds the bay for this vehicle.">
            <select id="bay_id" name="bay_id" class="input">
                <option value="">Decide at check-in</option>
                @foreach ($bays as $bay)
                    <option value="{{ $bay->id }}" @selected((int) old('bay_id', $appointment->bay_id) === $bay->id)>{{ $bay->name }}</option>
                @endforeach
            </select>
        </x-field>
    @endif
</div>

<x-field name="notes" label="Notes for the workshop (optional)">
    <textarea id="notes" name="notes" rows="3" class="input">{{ old('notes', $appointment->notes) }}</textarea>
</x-field>
