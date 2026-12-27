<x-layout.app title="Book an appointment">
    <x-slot:back>
        <a href="{{ route('appointments.create') }}" class="link">Choose a different vehicle</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <div class="sheet mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <x-plate :registration="$vehicle->registration" class="text-lg" />
                <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
            </div>
            <p class="text-sm text-ink-soft">{{ $vehicle->customer->name }}, {{ $vehicle->customer->phone }}</p>
        </div>

        <form method="POST" action="{{ route('appointments.store') }}" class="sheet space-y-4 p-5">
            @csrf
            <input type="hidden" name="vehicle_id" value="{{ $vehicle->id }}">

            @include('appointments._form')

            <p class="text-sm text-ink-soft">
                @if ($vehicle->customer->email)
                    A confirmation goes to {{ $vehicle->customer->email }}, and a reminder the day before.
                @else
                    This customer has no email address, so they will not get a confirmation or reminder.
                @endif
            </p>

            <div class="flex gap-2 pt-1">
                <button class="btn btn-primary">Book appointment</button>
                <a href="{{ route('appointments.index') }}" class="btn btn-plain">Cancel</a>
            </div>
        </form>
    </div>
</x-layout.app>
