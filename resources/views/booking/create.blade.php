<x-layout.guest title="Book an appointment" :wide="true">
    <x-brand />

    <h1 class="mt-6 text-3xl leading-tight">Book your car in</h1>
    <p class="mt-2 max-w-[60ch] text-ink-soft">
        Tell us about the car and when suits you. We will confirm the time or offer another, usually within one working day.
    </p>

    <form method="POST" action="{{ route('booking.store') }}" class="sheet mt-6 space-y-4 p-5">
        @csrf

        <div class="hidden" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="name" label="Your name">
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" autocomplete="name" required>
            </x-field>

            <x-field name="phone" label="Phone">
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" class="input" autocomplete="tel" required>
            </x-field>
        </div>

        <x-field name="email" label="Email (optional)" hint="We send the confirmation here.">
            <input id="email" name="email" type="email" value="{{ old('email') }}" class="input" autocomplete="email">
        </x-field>

        <x-field name="registration" label="Registration number" class="max-w-xs">
            <input id="registration" name="registration" type="text" value="{{ old('registration') }}" class="input uppercase" autocapitalize="characters" required>
        </x-field>

        <x-vehicle-picker :models-url="route('booking.models')" />

        <x-field name="reason" label="What does the car need?">
            <input id="reason" name="reason" type="text" value="{{ old('reason') }}" class="input" placeholder="Full service, or a noise from the front brakes" required>
        </x-field>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="date" label="Preferred day" :hint="$closedDays ? 'We are closed on '.Arr::join(array_values($closedDays), ', ', ' and ').'.' : null">
                <input id="date" name="date" type="date" value="{{ old('date') }}" min="{{ $firstDate->toDateString() }}" max="{{ $lastDate->toDateString() }}" class="input" required>
            </x-field>

            <x-field name="time" label="Preferred time">
                <select id="time" name="time" class="input" required>
                    @foreach ($times as $time)
                        <option value="{{ $time }}" @selected(old('time') === $time)>{{ $time }}</option>
                    @endforeach
                </select>
            </x-field>
        </div>

        <button class="btn btn-primary px-5 py-2.5 text-base">Ask for this time</button>
    </form>
</x-layout.guest>
