<x-layout.app title="Service due">
    <x-slot:heading>Appointments</x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('appointments.create') }}" class="btn btn-primary">Book an appointment</a>
    </x-slot:actions>

    @include('appointments._tabs')

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        Vehicles due for a service within {{ config('garage.service_reminder_days') }} days that are not booked in.
        Owners with an email address are reminded automatically each morning.
    </p>

    @error('reminder')
        <p class="mb-4 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <div class="sheet overflow-x-auto">
        @if ($vehicles->isEmpty())
            <p class="p-6 text-ink-soft">No vehicle is due. They appear here as their service date gets close.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th>Owner</th>
                        <th>Service due</th>
                        <th>Reminded</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        @php
                            $message = "Hello {$vehicle->customer->name}, your {$vehicle->make} {$vehicle->model} ({$vehicle->registration}) is due for a service. Would you like to book a time? ".config('garage.name');
                            $whatsapp = App\Support\WhatsApp::link($vehicle->customer->phone, $message);
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('vehicles.show', $vehicle) }}"><x-plate :registration="$vehicle->registration" /></a>
                                <span class="ml-2">{{ $vehicle->title }}</span>
                            </td>
                            <td>
                                {{ $vehicle->customer->name }}
                                <span class="block text-sm text-ink-soft">{{ $vehicle->customer->phone }}</span>
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($vehicle->next_service_on->isPast())
                                    <span class="rounded bg-hivis px-1.5 font-medium">{{ $vehicle->next_service_on->format('j M Y') }}</span>
                                @else
                                    {{ $vehicle->next_service_on->format('j M Y') }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-ink-soft">{{ $vehicle->service_reminded_at?->format('j M') ?? 'Not yet' }}</td>
                            <td>
                                <div class="flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-sm">
                                    @if ($vehicle->customer->email)
                                        <form method="POST" action="{{ route('vehicles.service-reminder.store', $vehicle) }}">
                                            @csrf
                                            <button class="link cursor-pointer">Email</button>
                                        </form>
                                    @endif
                                    @if ($whatsapp)
                                        <a href="{{ $whatsapp }}" class="link" target="_blank" rel="noopener">WhatsApp</a>
                                    @endif
                                    @if (! $vehicle->service_reminded_at)
                                        <form method="POST" action="{{ route('vehicles.service-reminder.update', $vehicle) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="link cursor-pointer">Mark reminded</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('appointments.create', ['vehicle' => $vehicle->id]) }}" class="btn btn-plain">Book</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $vehicles->links() }}</div>
</x-layout.app>
