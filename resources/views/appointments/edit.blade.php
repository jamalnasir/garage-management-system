<x-layout.app title="Change appointment">
    <x-slot:back>
        <a href="{{ route('appointments.index') }}" class="link">Appointments</a>
    </x-slot:back>

    <div class="max-w-2xl">
        <div class="sheet mb-4 flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
                <x-plate :registration="$vehicle->registration" class="text-lg" />
                <span class="ml-2 font-medium">{{ $vehicle->title }}</span>
            </div>
            <p class="text-sm text-ink-soft">{{ $vehicle->customer->name }}, {{ $vehicle->customer->phone }}</p>
        </div>

        <form method="POST" action="{{ route('appointments.update', $appointment) }}" class="sheet space-y-4 p-5">
            @csrf
            @method('PUT')

            @include('appointments._form')

            @if ($vehicle->customer->email)
                <p class="text-sm text-ink-soft">If the time changes, the customer gets a new confirmation by email.</p>
            @endif

            <div class="flex gap-2 pt-1">
                <button class="btn btn-primary">Save changes</button>
                <a href="{{ route('appointments.index') }}" class="btn btn-plain">Cancel</a>
            </div>
        </form>
    </div>
</x-layout.app>
