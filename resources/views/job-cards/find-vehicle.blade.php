@php
    $booking = $purpose === 'appointment';
    $target = $booking ? 'appointments.create' : 'job-cards.create';
@endphp

<x-layout.app :title="$booking ? 'Book an appointment' : 'Check in a vehicle'">
    <div class="max-w-2xl">
        <form method="GET" action="{{ route($target) }}" class="flex gap-2">
            <label for="q" class="sr-only">Find the vehicle</label>
            <input id="q" name="q" type="search" value="{{ $term }}" class="input" placeholder="Registration, customer name or phone" autofocus>
            <button class="btn btn-primary">Find</button>
        </form>

        @if ($vehicles === null)
            <p class="mt-4 text-ink-soft">
                Search for the vehicle first. If the customer is new,
                <a href="{{ route('customers.create') }}" class="link">add them</a> and their vehicle.
            </p>
        @elseif ($vehicles->isEmpty())
            <div class="sheet mt-4 p-5">
                <p>Nothing on record for “{{ $term }}”.</p>
                <a href="{{ route('customers.create') }}" class="btn btn-plain mt-3">Add a new customer</a>
            </div>
        @else
            <ul class="sheet mt-4 divide-y divide-line">
                @foreach ($vehicles as $vehicle)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <x-plate :registration="$vehicle->registration" />
                            <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
                            <p class="mt-1 text-sm text-ink-soft">{{ $vehicle->customer->name }}, {{ $vehicle->customer->phone }}</p>
                        </div>
                        <a href="{{ route($target, ['vehicle' => $vehicle->id]) }}" class="btn btn-plain">{{ $booking ? 'Book' : 'Check in' }}</a>
                    </li>
                @endforeach
            </ul>

            <p class="mt-4 text-sm text-ink-soft">
                Not listed? <a href="{{ route('customers.create') }}" class="link">Add a new customer</a>.
            </p>
        @endif
    </div>
</x-layout.app>
