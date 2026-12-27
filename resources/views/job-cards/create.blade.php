<x-layout.app title="Check in a vehicle">
    <x-slot:back>
        <a href="{{ route('job-cards.create') }}" class="link">Choose a different vehicle</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <div class="sheet mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <x-plate :registration="$vehicle->registration" class="text-lg" />
                <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
            </div>
            <p class="text-sm text-ink-soft">{{ $vehicle->customer->name }}, {{ $vehicle->customer->phone }}</p>
        </div>

        @if ($appointment)
            <p class="mb-4 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]">
                Booked for {{ $appointment->scheduled_at->format('D j M, H:i') }}: {{ $appointment->reason }}
            </p>
        @endif

        @if ($overBy = $vehicle->customer->overLimitBy($owed))
            <p class="mb-4 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]">
                <span class="font-medium">{{ $vehicle->customer->name }} is over its credit limit.</span>
                The account owes @money($owed) against a limit of @money($vehicle->customer->credit_limit), which is @money($overBy) over.
                Check with the owner before taking on more work.
            </p>
        @endif

        @if ($openJobCard)
            <p class="mb-4 rounded-md border-l-4 border-hivis bg-paper px-4 py-2.5 text-[0.9375rem]">
                This vehicle already has an open job card,
                <a href="{{ route('job-cards.show', $openJobCard) }}" class="link">{{ $openJobCard->number }}</a>.
                Add to that one unless this is separate work.
            </p>
        @endif

        <form method="POST" action="{{ route('job-cards.store') }}" class="sheet space-y-4 p-5">
            @csrf
            <input type="hidden" name="vehicle_id" value="{{ $vehicle->id }}">
            @if ($appointment)
                <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">
            @endif

            @include('job-cards._form')

            <div class="flex gap-2 pt-1">
                <button class="btn btn-primary">Open job card</button>
                <a href="{{ route('board') }}" class="btn btn-plain">Cancel</a>
            </div>
        </form>
    </div>
</x-layout.app>
