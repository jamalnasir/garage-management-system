<x-layout.app title="Booking requests">
    <x-slot:heading>Appointments</x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('appointments.create') }}" class="btn btn-primary">Book an appointment</a>
    </x-slot:actions>

    @include('appointments._tabs')

    @unless (config('garage.booking_enabled'))
        <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
            Online booking is switched off, so customers cannot send new requests.
            @can('manage-staff')
                <a href="{{ route('settings.edit') }}" class="link">Turn it on in Settings</a>
            @endcan
        </p>
    @endunless

    @forelse ($requests as $request)
        @php
            $vehicle = $known[App\Models\Vehicle::normalizeRegistration($request->registration)] ?? null;
        @endphp

        <section class="sheet mb-4 p-5">
            <div class="grid gap-x-6 gap-y-3 lg:grid-cols-[minmax(0,1fr)_auto]">
                <div>
                    <p>
                        <x-plate :registration="App\Models\Vehicle::normalizeRegistration($request->registration)" />
                        <span class="ml-2 font-medium">{{ $request->make }} {{ $request->model }}</span>
                    </p>
                    <p class="mt-2">{{ $request->reason }}</p>
                    <p class="mt-1 text-sm text-ink-soft">
                        {{ $request->name }}, <a href="tel:{{ $request->phone }}" class="link">{{ $request->phone }}</a>@if ($request->email), {{ $request->email }}@endif
                    </p>
                    <p class="mt-1 text-sm text-ink-soft">
                        @if ($vehicle)
                            This vehicle is on record under
                            <a href="{{ route('customers.show', $vehicle->customer) }}" class="link">{{ $vehicle->customer->name }}</a>. The booking goes on their account.
                        @else
                            New vehicle. Accepting adds it and its owner to your records.
                        @endif
                        Asked {{ $request->created_at->diffForHumans() }}.
                    </p>
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <form method="POST" action="{{ route('booking-requests.accept', $request) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div>
                            <label for="scheduled-{{ $request->id }}" class="field-label">Book for</label>
                            <input id="scheduled-{{ $request->id }}" name="scheduled_at" type="datetime-local" step="900"
                                   value="{{ $request->preferred_at->format('Y-m-d\TH:i') }}" class="input" required>
                        </div>
                        <button class="btn btn-primary">Accept</button>
                    </form>
                    <form method="POST" action="{{ route('booking-requests.decline', $request) }}">
                        @csrf
                        <button class="btn btn-plain" data-confirm="Decline this request?">Decline</button>
                    </form>
                </div>
            </div>

            @if ($request->preferred_at->isPast())
                <p class="mt-3 text-sm"><span class="rounded bg-hivis px-1.5 font-medium">The time they asked for has passed.</span> Pick a new one or decline.</p>
            @endif
        </section>
    @empty
        <p class="sheet p-6 text-ink-soft">No requests waiting. Bookings made on the public page appear here for you to accept.</p>
    @endforelse

    @error('scheduled_at')
        <p class="field-error">{{ $message }}</p>
    @enderror
</x-layout.app>
