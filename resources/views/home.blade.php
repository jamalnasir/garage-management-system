<x-layout.app title="Today">
    <x-slot:heading>{{ now()->format('l j F') }}</x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('board') }}" class="btn btn-plain">Open the board</a>
        <a href="{{ route('job-cards.create') }}" class="btn btn-primary">Check in a vehicle</a>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="space-y-5">
            <section class="sheet" aria-labelledby="attention-heading">
                <h2 id="attention-heading" class="px-5 pt-5 text-xl">Needs attention</h2>

                @if ($attention->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">Nothing is waiting on the front desk right now.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line">
                        @foreach ($attention as $line)
                            <li>
                                <a href="{{ $line['url'] }}" class="group flex items-baseline gap-3 px-5 py-3 hover:bg-bench/50">
                                    <span class="w-9 shrink-0 text-right font-display text-2xl font-semibold tabular-nums">{{ $line['count'] }}</span>
                                    <span>
                                        <span class="group-hover:underline">{{ $line['text'] }}</span>
                                        @if ($line['detail'])
                                            <span class="block text-sm text-ink-soft">{{ $line['detail'] }}</span>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="sheet" aria-labelledby="booked-heading">
                <div class="flex flex-wrap items-baseline justify-between gap-3 px-5 pt-5">
                    <h2 id="booked-heading" class="text-xl">Booked in today</h2>
                    <a href="{{ route('appointments.index') }}" class="link text-[0.9375rem]">All appointments</a>
                </div>

                @if ($appointments->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">No more vehicles are booked in for today.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line">
                        @foreach ($appointments as $appointment)
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                                <span @class(['w-12 font-medium tabular-nums', 'text-rust' => $appointment->scheduled_at->isPast()])>{{ $appointment->scheduled_at->format('H:i') }}</span>
                                <x-plate :registration="$appointment->vehicle->registration" />
                                <span class="min-w-0 flex-1">
                                    {{ $appointment->customer->name }}
                                    @if ($appointment->reason)
                                        <span class="block truncate text-sm text-ink-soft">{{ $appointment->reason }}</span>
                                    @endif
                                </span>
                                <a href="{{ route('job-cards.create', ['vehicle' => $appointment->vehicle_id, 'appointment' => $appointment->id]) }}" class="btn btn-plain">Check in</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="space-y-5">
            <section class="sheet p-5" aria-labelledby="workshop-heading">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="workshop-heading" class="text-xl">In the workshop</h2>
                    <span class="text-[0.9375rem] text-ink-soft">{{ $inWorkshop }} {{ Str::plural('vehicle', $inWorkshop) }}</span>
                </div>

                <ul class="mt-3 space-y-2.5">
                    @foreach ($statuses as $row)
                        <li>
                            <a href="{{ route('job-cards.index', ['status' => $row['status']->value]) }}" class="group block">
                                <span class="flex items-baseline justify-between gap-3 text-[0.9375rem]">
                                    <span @class(['group-hover:underline', 'text-ink-soft' => $row['jobs'] === 0])>{{ $row['status']->label() }}</span>
                                    <span @class(['tabular-nums', 'font-medium' => $row['jobs'] > 0, 'text-ink-soft' => $row['jobs'] === 0])>{{ $row['jobs'] }}</span>
                                </span>
                                <span class="meter mt-1 block" aria-hidden="true"><span style="width: {{ $inWorkshop > 0 ? round($row['jobs'] / $inWorkshop * 100) : 0 }}%"></span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($team->isNotEmpty())
                <section class="sheet" aria-labelledby="team-heading">
                    <div class="flex items-baseline justify-between gap-3 px-5 pt-5">
                        <h2 id="team-heading" class="text-xl">Technicians</h2>
                        <a href="{{ route('attendance.index') }}" class="link text-[0.9375rem]">Attendance</a>
                    </div>
                    <ul class="mt-3 divide-y divide-line border-t border-line text-[0.9375rem]">
                        @foreach ($team as $member)
                            <li class="flex items-baseline justify-between gap-3 px-5 py-2.5">
                                <span>
                                    {{ $member['user']->name }}
                                    <span class="block text-sm text-ink-soft">
                                        @if ($member['clockedOn'])
                                            On <a href="{{ route('job-cards.show', $member['clockedOn']->jobCard) }}" class="link">{{ $member['clockedOn']->jobCard->number }}</a> since {{ $member['clockedOn']->started_at->format('H:i') }}
                                        @elseif ($member['day']?->status->isAway())
                                            <span class="rounded bg-hivis px-1.5 font-medium text-ink">{{ $member['day']->status->label() }}</span>
                                        @elseif ($member['day']?->isClockedIn())
                                            In since {{ $member['day']->clocked_in_at->format('H:i') }}, not on a job
                                        @else
                                            Not clocked in
                                        @endif
                                    </span>
                                </span>
                                <span class="whitespace-nowrap text-ink-soft">{{ $member['jobs'] }} {{ Str::plural('job', $member['jobs']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($money)
                <section class="sheet p-5" aria-labelledby="money-heading">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="money-heading" class="text-xl">Money</h2>
                        <a href="{{ route('reports') }}" class="link text-[0.9375rem]">Reports</a>
                    </div>

                    <dl class="mt-3 space-y-1.5 text-[0.9375rem]">
                        <div class="flex justify-between gap-3">
                            <dt>Invoiced today</dt>
                            <dd class="font-medium tabular-nums">@money($money['today'])</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt>This week</dt>
                            <dd class="font-medium tabular-nums">@money($money['week'])</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt>This month</dt>
                            <dd class="font-medium tabular-nums">@money($money['month'])</dd>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-line pt-2">
                            <dt>Payments taken today</dt>
                            <dd class="font-medium tabular-nums">@money($money['received'])</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt>Customers owe</dt>
                            <dd class="font-medium tabular-nums">@money($money['owedByCustomers'])</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt>Owed to suppliers</dt>
                            <dd class="font-medium tabular-nums">@money($money['owedToSuppliers'])</dd>
                        </div>
                    </dl>
                    <p class="mt-3 text-sm text-ink-soft">Invoiced amounts are before {{ strtolower(config('garage.tax_label')) }}.</p>
                </section>
            @endif
        </div>
    </div>
</x-layout.app>
