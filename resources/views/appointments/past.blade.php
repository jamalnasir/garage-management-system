<x-layout.app title="Appointments">
    <x-slot:actions>
        <a href="{{ route('appointments.create') }}" class="btn btn-primary">Book an appointment</a>
    </x-slot:actions>

    @include('appointments._tabs')

    <div class="sheet overflow-x-auto">
        @if ($appointments->isEmpty())
            <p class="p-6 text-ink-soft">No past appointments.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Vehicle</th>
                        <th>Customer</th>
                        <th>Booked for</th>
                        <th>Outcome</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($appointments as $appointment)
                        <tr>
                            <td class="whitespace-nowrap">{{ $appointment->scheduled_at->format('j M Y, H:i') }}</td>
                            <td><x-plate :registration="$appointment->vehicle->registration" /></td>
                            <td>{{ $appointment->customer->name }}</td>
                            <td>{{ $appointment->reason }}</td>
                            <td>
                                @if ($appointment->jobCard)
                                    Arrived, <a href="{{ route('job-cards.show', $appointment->jobCard) }}" class="link">{{ $appointment->jobCard->number }}</a>
                                @elseif ($appointment->isMissed())
                                    <form method="POST" action="{{ route('appointments.status', $appointment) }}" class="flex flex-wrap items-center gap-x-3">
                                        @csrf
                                        @method('PATCH')
                                        <span class="rounded bg-hivis px-1.5 text-sm font-medium">Not checked in</span>
                                        <button name="status" value="no_show" class="link cursor-pointer text-sm">Did not come</button>
                                        <button name="status" value="cancelled" class="link cursor-pointer text-sm">Cancelled</button>
                                    </form>
                                @else
                                    {{ $appointment->status->label() }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $appointments->links() }}</div>
</x-layout.app>
