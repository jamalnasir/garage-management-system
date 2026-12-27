<x-layout.app title="Board">
    <x-slot:heading>In the workshop</x-slot:heading>

    <x-slot:actions>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            <a href="{{ route('board') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $mine, 'text-ink-soft hover:text-ink' => $mine])>All jobs</a>
            <a href="{{ route('board', ['mine' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $mine, 'text-ink-soft hover:text-ink' => ! $mine])>My jobs</a>
        </div>
        @can('manage-records')
            <a href="{{ route('job-cards.create') }}" class="btn btn-primary">Check in a vehicle</a>
        @endcan
    </x-slot:actions>

    @if (auth()->user()->isTechnician())
        <div class="mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 rounded-md border-l-4 border-petrol bg-paper px-4 py-2.5 text-[0.9375rem]">
            @if ($myDay?->status->isAway())
                <p>You are marked as <span class="font-medium">{{ strtolower($myDay->status->label()) }}</span> today. Speak to the front desk if that is wrong.</p>
            @elseif ($myDay?->isClockedIn())
                <p>Clocked in since <span class="font-medium tabular-nums">{{ $myDay->clocked_in_at->format('H:i') }}</span>.</p>
                <form method="POST" action="{{ route('attendance.clock-out') }}">
                    @csrf
                    <button class="btn btn-plain">End my day</button>
                </form>
            @else
                <p>{{ $myDay?->clocked_out_at ? 'You clocked out at '.$myDay->clocked_out_at->format('H:i').'.' : 'You have not clocked in today.' }}</p>
                <form method="POST" action="{{ route('attendance.clock-in') }}">
                    @csrf
                    <button class="btn btn-primary">{{ $myDay?->clocked_out_at ? 'Clock back in' : 'Start my day' }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($expectedToday->isNotEmpty())
        <p class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-[0.9375rem]">
            <a href="{{ route('appointments.index') }}" class="link">Booked in today</a>
            @foreach ($expectedToday as $appointment)
                <a href="{{ route('job-cards.create', ['vehicle' => $appointment->vehicle_id, 'appointment' => $appointment->id]) }}"
                   class="inline-flex items-center gap-2 rounded-md border border-line bg-paper py-1 pr-2.5 pl-1 hover:border-ink-soft"
                   title="Check in {{ $appointment->vehicle->registration }}">
                    <x-plate :registration="$appointment->vehicle->registration" />
                    <span class="text-ink-soft tabular-nums">{{ $appointment->scheduled_at->format('H:i') }}</span>
                </a>
            @endforeach
        </p>
    @endif

    <div class="-mx-4 overflow-x-auto px-4 pb-4 sm:-mx-8 sm:px-8" data-board>
        <div class="grid min-w-max grid-flow-col auto-cols-[17.5rem] gap-3">
            @foreach ($statuses as $status)
                @php
                    $column = $jobCards->get($status->value, collect());
                @endphp

                <section class="board-column tone-{{ $status->value }} flex min-h-[60vh] flex-col rounded-lg bg-ink/4 p-2"
                         data-status="{{ $status->value }}"
                         aria-labelledby="column-{{ $status->value }}">
                    <header class="flex items-baseline justify-between px-2 pt-1.5 pb-2.5">
                        <h2 id="column-{{ $status->value }}" class="text-[1.0625rem]">{{ $status->label() }}</h2>
                        <span class="text-sm text-ink-soft" data-count>{{ $column->count() }}</span>
                    </header>

                    <div class="flex flex-col gap-2" data-tiles>
                        @foreach ($column as $jobCard)
                            <a href="{{ route('job-cards.show', $jobCard) }}"
                               class="job-tile sheet block p-3 hover:border-ink-soft"
                               data-job
                               data-url="{{ route('job-cards.status', $jobCard) }}"
                               draggable="{{ auth()->user()->can('work', $jobCard) ? 'true' : 'false' }}">
                                <div class="flex items-center justify-between gap-2">
                                    <x-plate :registration="$jobCard->vehicle->registration" />
                                    <span class="text-sm text-ink-soft">{{ $jobCard->number }}</span>
                                </div>

                                <p class="mt-2 font-medium leading-snug">{{ $jobCard->vehicle->title }}</p>
                                <p class="text-sm text-ink-soft">{{ $jobCard->customer->name }}</p>

                                <p class="mt-2 line-clamp-2 text-sm leading-snug">{{ $jobCard->complaint }}</p>

                                <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-2 text-sm">
                                    <span @class(['truncate', 'text-ink-soft' => ! $jobCard->technician])>
                                        {{ $jobCard->technician?->name ?? 'Unassigned' }}@if ($jobCard->bay), {{ $jobCard->bay->name }}@endif
                                    </span>
                                    @if ($jobCard->promised_at)
                                        <span @class(['shrink-0', 'rounded bg-hivis px-1.5 font-medium' => $jobCard->isOverdue(), 'text-ink-soft' => ! $jobCard->isOverdue()])>
                                            {{ $jobCard->isOverdue() ? 'Late' : 'Due' }} {{ $jobCard->promised_at->format('D H:i') }}
                                        </span>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>

                    <p class="px-2 py-6 text-center text-sm text-ink-soft" data-empty @if ($column->isNotEmpty()) hidden @endif>
                        No vehicles here.
                    </p>
                </section>
            @endforeach
        </div>
    </div>
</x-layout.app>
