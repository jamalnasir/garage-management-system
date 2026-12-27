<x-layout.app :title="$vehicle->registration">
    <x-slot:back>
        <a href="{{ route('customers.show', $vehicle->customer) }}" class="link">{{ $vehicle->customer->name }}</a>
    </x-slot:back>

    <x-slot:heading>
        <x-plate :registration="$vehicle->registration" class="mr-3 align-middle" />
        <span class="align-middle">{{ $vehicle->title }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('vehicles.edit', $vehicle) }}" class="btn btn-plain">Edit</a>
        <a href="{{ route('appointments.create', ['vehicle' => $vehicle->id]) }}" class="btn btn-plain">Book appointment</a>
        <a href="{{ route('job-cards.create', ['vehicle' => $vehicle->id]) }}" class="btn btn-primary">Check in</a>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <section class="sheet p-5">
            <h2 class="text-xl">Details</h2>
            <dl class="mt-3 space-y-3">
                <div>
                    <dt class="text-sm text-ink-soft">Owner</dt>
                    <dd><a href="{{ route('customers.show', $vehicle->customer) }}" class="link">{{ $vehicle->customer->name }}</a></dd>
                </div>
                @if ($vehicle->fleet_number || $vehicle->driver_name)
                    <div>
                        <dt class="text-sm text-ink-soft">Fleet vehicle</dt>
                        <dd>
                            {{ collect([$vehicle->fleet_number ? 'Unit '.$vehicle->fleet_number : null, $vehicle->driver_name ? 'driver '.$vehicle->driver_name : null])->filter()->implode(', ') }}
                            @if ($vehicle->driver_phone)
                                <span class="block"><a href="tel:{{ $vehicle->driver_phone }}" class="link">{{ $vehicle->driver_phone }}</a></span>
                            @endif
                        </dd>
                    </div>
                @endif
                <div>
                    <dt class="text-sm text-ink-soft">Type</dt>
                    <dd>{{ $vehicle->vehicle_type?->label() ?? 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Engine, fuel and gearbox</dt>
                    <dd>{{ $vehicle->specification() ?: 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Colour</dt>
                    <dd>{{ $vehicle->color ?? 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">VIN or chassis number</dt>
                    <dd>{{ $vehicle->vin ?? 'Not recorded' }}</dd>
                </div>
                @if ($vehicle->notes)
                    <div>
                        <dt class="text-sm text-ink-soft">Notes</dt>
                        <dd class="whitespace-pre-line">{{ $vehicle->notes }}</dd>
                    </div>
                @endif
            </dl>

            <form method="POST" action="{{ route('vehicles.next-service', $vehicle) }}" class="mt-5 border-t border-line pt-5">
                @csrf
                @method('PUT')

                <x-field name="next_service_on" label="Next service due" hint="Set automatically when a job is delivered. Clear it to stop reminders.">
                    <input id="next_service_on" name="next_service_on" type="date" value="{{ old('next_service_on', $vehicle->next_service_on?->toDateString()) }}" class="input">
                </x-field>

                <button class="btn btn-plain mt-3">Save date</button>
            </form>

            <div class="mt-5 border-t border-line pt-5">
                <h3 class="font-medium">Maintenance contract</h3>
                @php
                    $running = $vehicle->contracts->first(fn ($contract) => $contract->isActive());
                @endphp

                @if ($running)
                    <p class="mt-1 text-[0.9375rem]">
                        <a href="{{ route('contracts.show', $running) }}" class="link">{{ $running->number }}</a>, {{ $running->name }}
                        <span class="block text-sm text-ink-soft">
                            Until {{ $running->ends_on->format('j M Y') }},
                            {{ $running->services->sum(fn ($service) => $service->remaining()) }} {{ Str::plural('visit', $running->services->sum(fn ($service) => $service->remaining())) }} left
                        </span>
                    </p>
                @else
                    <p class="mt-1 text-[0.9375rem] text-ink-soft">{{ $vehicle->contracts->isEmpty() ? 'None.' : 'None running. The last one was '.$vehicle->contracts->first()->number.'.' }}</p>
                @endif

                <a href="{{ route('contracts.create', ['vehicle' => $vehicle->id]) }}" class="btn btn-plain mt-3">{{ $running ? 'Renew the contract' : 'Sell a contract' }}</a>
            </div>
        </section>

        <section class="sheet overflow-x-auto">
            <h2 class="px-5 pt-5 text-xl">Service history</h2>
            @if ($vehicle->jobCards->isEmpty())
                <p class="p-5 text-ink-soft">This vehicle has not been in the workshop yet.</p>
            @else
                <table class="list mt-3 border-t border-line">
                    <thead>
                        <tr>
                            <th>Job card</th>
                            <th>Reported</th>
                            <th>Odometer</th>
                            <th>Status</th>
                            <th>Opened</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($vehicle->jobCards as $jobCard)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('job-cards.show', $jobCard) }}" class="link">{{ $jobCard->number }}</a></td>
                                <td class="max-w-xs truncate">{{ $jobCard->complaint }}</td>
                                <td>{{ $jobCard->odometer !== null ? number_format($jobCard->odometer) : '' }}</td>
                                <td>
                                    <x-status :status="$jobCard->status" />
                                    @if ($jobCard->invoice?->isUnderWarranty())
                                        <span class="block text-sm text-ink-soft">Guaranteed until {{ $jobCard->invoice->warranty_until->format('j M Y') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-ink-soft">{{ $jobCard->created_at->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layout.app>
