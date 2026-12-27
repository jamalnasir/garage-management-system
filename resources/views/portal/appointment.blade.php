<x-layout.portal title="Ask for an appointment" :back="true">
    <p class="max-w-[60ch] text-ink-soft">Tell us when suits you. We will confirm the time or offer another, usually within one working day.</p>

    <form method="POST" action="{{ route('portal.appointments.store') }}" class="sheet mt-5 space-y-4 p-5">
        @csrf

        <x-field name="vehicle_id" label="Vehicle">
            <select id="vehicle_id" name="vehicle_id" class="input" required>
                @foreach ($vehicles as $vehicle)
                    <option value="{{ $vehicle->id }}" @selected((int) old('vehicle_id') === $vehicle->id)>{{ $vehicle->registration }}, {{ $vehicle->title }}</option>
                @endforeach
            </select>
        </x-field>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="date" label="Day" :hint="$closedDays ? 'We are closed on '.Illuminate\Support\Arr::join(array_values($closedDays), ', ', ' and ').'.' : null">
                <input id="date" name="date" type="date" value="{{ old('date') }}" min="{{ $firstDate->toDateString() }}" max="{{ $lastDate->toDateString() }}" class="input" required>
            </x-field>

            <x-field name="time" label="Time">
                <select id="time" name="time" class="input" required>
                    @foreach ($times as $time)
                        <option value="{{ $time }}" @selected(old('time') === $time)>{{ $time }}</option>
                    @endforeach
                </select>
            </x-field>
        </div>

        <x-field name="reason" label="What does the car need?">
            <input id="reason" name="reason" type="text" value="{{ old('reason') }}" class="input" placeholder="Service, or a noise from the brakes" required>
        </x-field>

        <div class="flex gap-2 pt-1">
            <button class="btn btn-primary">Send the request</button>
            <a href="{{ route('portal.home') }}" class="btn btn-plain">Cancel</a>
        </div>
    </form>
</x-layout.portal>
