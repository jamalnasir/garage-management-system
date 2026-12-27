@php
    use App\Support\Capacity;

    $today = $week[$day->toDateString()];
    $perTechnician = Capacity::hours((float) config('garage.workday_hours'));
@endphp

<x-layout.app title="Planner">
    <x-slot:heading>
        Planner
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $day->isToday() ? 'Today, ' : '' }}{{ $day->format('l j F Y') }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('planner', ['date' => $day->subWeek()->toDateString()]) }}" class="btn btn-plain">Week before</a>
        @unless ($day->isToday())
            <a href="{{ route('planner') }}" class="btn btn-plain">Today</a>
        @endunless
        <a href="{{ route('planner', ['date' => $day->addWeek()->toDateString()]) }}" class="btn btn-plain">Week after</a>
        <a href="{{ route('appointments.create') }}" class="btn btn-primary">Book an appointment</a>
    </x-slot:actions>

    @if ($errors->any())
        <div class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-3" role="alert">
            <p class="font-medium">The plan was not saved.</p>
            <ul class="mt-1 list-disc pl-5 text-[0.9375rem]">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- The week: how full each day is --}}
    <nav class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0" aria-label="Days of this week">
        <ol class="grid min-w-[46rem] grid-cols-7 gap-2">
            @foreach ($week as $date => $row)
                @php
                    $current = $date === $day->toDateString();
                    $over = $row['load'] !== null && $row['load'] > 100;
                @endphp
                <li>
                    <a href="{{ route('planner', ['date' => $date]) }}"
                       @if ($current) aria-current="date" @endif
                       @class(['block h-full rounded-lg border bg-paper px-3 py-2.5', 'border-petrol ring-1 ring-petrol' => $current, 'border-line hover:border-ink-soft' => ! $current])>
                        <span class="flex items-baseline justify-between gap-2">
                            <span class="font-medium">{{ $row['date']->format('D') }}</span>
                            <span class="text-sm text-ink-soft">{{ $row['date']->format('j M') }}</span>
                        </span>

                        @if ($row['closed'])
                            <span class="mt-2 block text-sm text-ink-soft">Closed</span>
                            @if ($row['vehicles'] > 0)
                                <span class="mt-0.5 block text-sm"><span class="rounded bg-hivis px-1.5 font-medium">{{ $row['vehicles'] }} booked</span></span>
                            @endif
                        @else
                            <span @class(['meter mt-2 block', 'is-over' => $over]) aria-hidden="true"><span style="width: {{ min(100, (int) $row['load']) }}%"></span></span>
                            <span class="mt-1.5 block text-sm tabular-nums">
                                {{ Capacity::hours($row['booked']) }} of {{ Capacity::hours($row['available']) }} h
                                @if ($over)
                                    <span class="ml-0.5 rounded bg-hivis px-1.5 font-medium">Over</span>
                                @endif
                            </span>
                            <span class="block text-sm text-ink-soft">{{ $row['vehicles'] }} {{ Str::plural('vehicle', $row['vehicles']) }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ol>
    </nav>

    <p class="mt-3 max-w-[80ch] text-sm text-ink-soft">
        @if ($technicianCount === 0)
            No technicians are set up, so there are no hours to plan against. <a href="{{ route('staff.index') }}" class="link">Add your technicians</a> under Staff.
        @else
            {{ $technicianCount }} {{ Str::plural('technician', $technicianCount) }} at {{ $perTechnician }} hours a day{{ $today['away'] > 0 ? ', '.$today['away'].' away on this day' : '' }}.
            @if ($today['unsized'] > 0)
                {{ $today['unsized'] }} of this day's {{ Str::plural('vehicle', $today['vehicles']) }} {{ $today['unsized'] === 1 ? 'has' : 'have' }} no hours set, so the day is fuller than it looks.
            @endif
        @endif
    </p>

    {{-- The chosen day, bay by bay --}}
    <h2 class="mt-7 mb-3 text-xl">{{ $day->isToday() ? 'Today' : $day->format('l') }} in the bays</h2>

    @if ($bays->isEmpty())
        <p class="sheet mb-5 p-5 text-ink-soft">
            No bays are set up. <a href="{{ route('bays.index') }}" class="link">Add your lifts and work spaces</a> to plan jobs into them.
        </p>
    @endif

    <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($sheet as $group)
            <section class="sheet" aria-labelledby="bay-heading-{{ $group['bay']?->id ?? 'none' }}">
                <header class="flex items-baseline justify-between gap-3 px-4 pt-4 pb-3">
                    <h3 id="bay-heading-{{ $group['bay']?->id ?? 'none' }}" class="font-display text-lg font-semibold">{{ $group['bay']?->name ?? 'No bay yet' }}</h3>
                    @if ($group['bay']?->notes)
                        <span class="truncate text-sm text-ink-soft">{{ $group['bay']->notes }}</span>
                    @endif
                </header>

                @if ($group['entries']->isEmpty())
                    <p class="border-t border-line px-4 py-4 text-[0.9375rem] text-ink-soft">Free all day.</p>
                @else
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($group['entries'] as $entry)
                            @php
                                $job = $entry['job'];
                                $appointment = $entry['appointment'];
                                $vehicle = ($job ?? $appointment)->vehicle;
                            @endphp
                            <li class="px-4 py-3 text-[0.9375rem]">
                                <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="font-medium tabular-nums">
                                        @if ($entry['carried'])
                                            Already here
                                        @else
                                            {{ $entry['start']->format('H:i') }}@if ($entry['end']) to {{ $entry['end']->format($entry['end']->isSameDay($entry['start']) ? 'H:i' : 'D H:i') }}@endif
                                        @endif
                                    </span>
                                    <x-plate :registration="$vehicle->registration" />
                                </p>

                                <p class="mt-1">
                                    {{ $vehicle->title }}
                                    <span class="block text-sm text-ink-soft">
                                        @if ($job)
                                            <a href="{{ route('job-cards.show', $job) }}" class="link">{{ $job->number }}</a>,
                                            {{ $job->status->label() }}, {{ $job->technician?->name ?? 'no technician' }}
                                        @else
                                            Appointment: {{ $appointment->reason }}
                                        @endif
                                    </span>
                                </p>

                                @if ($job && ! $entry['end'] && $job->status->isOpen())
                                    <p class="mt-1 text-sm"><span class="rounded bg-hivis px-1.5 font-medium">No length set</span></p>
                                @endif

                                @if ($job && $job->status->isOpen())
                                    <details class="mt-2">
                                        <summary class="link cursor-pointer text-sm">Change the plan</summary>
                                        <div class="mt-3 lg:[&_form]:grid-cols-2">
                                            @include('planner._plan', ['job' => $job, 'bare' => false])
                                        </div>
                                    </details>
                                @elseif ($appointment)
                                    <p class="mt-2 flex gap-3 text-sm">
                                        <a href="{{ route('job-cards.create', ['vehicle' => $appointment->vehicle_id, 'appointment' => $appointment->id]) }}" class="link">Check in</a>
                                        <a href="{{ route('appointments.edit', $appointment) }}" class="link">Change</a>
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>

    {{-- Jobs with no start time --}}
    <section class="sheet mt-7" aria-labelledby="unplanned-heading">
        <div class="px-5 pt-5">
            <h2 id="unplanned-heading" class="text-xl">Not planned yet</h2>
            <p class="mt-1 text-[0.9375rem] text-ink-soft">Choose a bay, technician, start time and hours for each. Hours are filled in from the estimate.</p>
        </div>

        @if ($unplanned->isEmpty())
            <p class="px-5 pt-3 pb-5 text-ink-soft">Every vehicle in the workshop has a plan.</p>
        @else
            <ul class="mt-4 divide-y divide-line border-t border-line">
                @foreach ($unplanned as $job)
                    <li class="grid gap-x-6 gap-y-3 px-5 py-4 xl:grid-cols-[17rem_minmax(0,1fr)] xl:items-end">
                        <div class="min-w-0 text-[0.9375rem]">
                            <p>
                                <x-plate :registration="$job->vehicle->registration" />
                                <a href="{{ route('job-cards.show', $job) }}" class="link ml-1">{{ $job->number }}</a>
                            </p>
                            <p class="mt-1 truncate">{{ $job->vehicle->title }}</p>
                            <p class="text-sm text-ink-soft">
                                {{ $job->status->label() }}@if ($job->promised_at), <span @class(['rounded bg-hivis px-1 font-medium text-ink' => $job->isOverdue()])>promised {{ $job->promised_at->format('D j M, H:i') }}</span>@endif
                            </p>
                        </div>

                        @include('planner._plan', ['job' => $job, 'bare' => true])
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layout.app>
