<x-layout.app title="Appointments">
    <x-slot:actions>
        <a href="{{ route('appointments.create') }}" class="btn btn-primary">Book an appointment</a>
    </x-slot:actions>

    @include('appointments._tabs')

    @if ($serviceDue > 0)
        <p class="mb-5 text-[0.9375rem]">
            <span class="rounded bg-hivis px-1.5 font-medium">{{ $serviceDue }}</span>
            {{ Str::plural('vehicle', $serviceDue) }} due for a service with no booking.
            <a href="{{ route('service-due.index') }}" class="link">Remind the owners</a>
        </p>
    @endif

    @forelse ($days as $date => $appointments)
        @php
            $day = Illuminate\Support\Carbon::parse($date);
        @endphp

        <section class="mb-6">
            <h2 class="mb-2 text-xl">
                {{ $day->isToday() ? 'Today' : ($day->isTomorrow() ? 'Tomorrow' : $day->format('l')) }}
                <span class="ml-1 font-sans text-base font-normal text-ink-soft">{{ $day->format('j F') }}</span>
                @if (($load = $capacity[$date] ?? null) && $load['available'] > 0 && $load['booked'] > 0)
                    <a href="{{ route('planner', ['date' => $date]) }}" class="ml-2 font-sans text-sm font-normal text-ink-soft hover:underline">
                        <span @class(['rounded bg-hivis px-1.5 font-medium text-ink' => $load['load'] > 100])>{{ App\Support\Capacity::hours($load['booked']) }} of {{ App\Support\Capacity::hours($load['available']) }} workshop hours planned</span>
                    </a>
                @endif
            </h2>

            <ul class="sheet divide-y divide-line">
                @foreach ($appointments as $appointment)
                    <li class="grid gap-x-5 gap-y-2 px-4 py-3 sm:grid-cols-[4rem_minmax(0,1fr)_auto] sm:items-center">
                        <span class="font-display text-xl font-semibold tabular-nums">{{ $appointment->scheduled_at->format('H:i') }}</span>

                        <div class="min-w-0">
                            <p>
                                <x-plate :registration="$appointment->vehicle->registration" />
                                <span class="ml-2 font-medium">{{ $appointment->vehicle->title }}</span>
                            </p>
                            <p class="mt-1 text-[0.9375rem]">{{ $appointment->reason }}</p>
                            @if ($appointment->planned_hours || $appointment->bay)
                                <p class="text-sm text-ink-soft">{{ collect([$appointment->planned_hours ? App\Support\Capacity::hours($appointment->planned_hours).' '.Str::plural('hour', $appointment->planned_hours) : null, $appointment->bay?->name])->filter()->implode(', ') }}</p>
                            @endif
                            <p class="text-sm text-ink-soft">{{ $appointment->customer->name }}, {{ $appointment->customer->phone }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                            <a href="{{ route('appointments.edit', $appointment) }}" class="link">Change</a>
                            <form method="POST" action="{{ route('appointments.status', $appointment) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="cancelled">
                                <button class="link cursor-pointer" data-confirm="Cancel this appointment?">Cancel</button>
                            </form>
                            <a href="{{ route('job-cards.create', ['vehicle' => $appointment->vehicle_id, 'appointment' => $appointment->id]) }}" class="btn btn-plain">Check in</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p class="sheet p-6 text-ink-soft">Nothing is booked. Book a customer in when they call, and they get the time by email.</p>
    @endforelse
</x-layout.app>
