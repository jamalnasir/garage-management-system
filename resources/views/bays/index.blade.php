<x-layout.app title="Bays">
    <x-slot:actions>
        <a href="{{ route('planner') }}" class="btn btn-plain">Open the planner</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        A bay holds one vehicle at a time, so the planner will not let two jobs overlap in it.
    </p>

    @if ($withoutBay > 0 && $bays->where('is_active', true)->isNotEmpty())
        <p class="mb-5 text-[0.9375rem]">
            <span class="rounded bg-hivis px-1.5 font-medium">{{ $withoutBay }}</span>
            {{ Str::plural('vehicle', $withoutBay) }} in the workshop {{ $withoutBay === 1 ? 'has' : 'have' }} no bay.
            <a href="{{ route('planner') }}" class="link">Plan {{ $withoutBay === 1 ? 'it' : 'them' }}</a>
        </p>
    @endif

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="sheet">
            @if ($bays->isEmpty())
                <p class="p-6 text-ink-soft">No bays yet. Add each lift or work space so jobs can be planned into it.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($bays as $bay)
                        <li @class(['grid gap-x-5 gap-y-2 px-5 py-4 sm:grid-cols-[12rem_minmax(0,1fr)_auto] sm:items-start', 'text-ink-soft' => ! $bay->is_active])>
                            <div>
                                <p class="font-display text-xl font-semibold leading-tight">{{ $bay->name }}</p>
                                @if ($bay->notes)
                                    <p class="text-sm text-ink-soft">{{ $bay->notes }}</p>
                                @endif
                                @if ($bay->equipment_count > 0)
                                    <p class="text-sm text-ink-soft">{{ $bay->equipment_count }} {{ Str::plural('piece', $bay->equipment_count) }} of equipment</p>
                                @endif
                            </div>

                            <div class="min-w-0 text-[0.9375rem]">
                                @if (! $bay->is_active)
                                    Not in use
                                @elseif ($bay->occupants->isEmpty())
                                    <span class="text-ink-soft">Free</span>
                                @else
                                    <ul class="space-y-2">
                                        @foreach ($bay->occupants as $job)
                                            <li>
                                                <x-plate :registration="$job->vehicle->registration" />
                                                <a href="{{ route('job-cards.show', $job) }}" class="link ml-1">{{ $job->number }}</a>
                                                <span class="block text-sm text-ink-soft">
                                                    {{ $job->status->label() }}, {{ $job->technician?->name ?? 'no technician' }}@if ($job->plannedEnd()), planned until {{ $job->plannedEnd()->format('D H:i') }}@endif
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($bay->occupants->count() > 1)
                                        <p class="mt-2 text-sm"><span class="rounded bg-hivis px-1.5 font-medium">{{ $bay->occupants->count() }} vehicles</span> are assigned to this bay.</p>
                                    @endif
                                @endif
                            </div>

                            <a href="{{ route('bays.edit', $bay) }}" class="link text-sm">Change</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <form method="POST" action="{{ route('bays.store') }}" class="sheet space-y-4 p-5">
            @csrf
            <h2 class="text-xl">Add a bay</h2>

            <x-field name="name" label="Name">
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="input" placeholder="Lift 1" required>
            </x-field>

            <x-field name="notes" label="What it is for (optional)">
                <input id="notes" name="notes" type="text" value="{{ old('notes') }}" class="input" placeholder="Two-post lift, 4 tonnes">
            </x-field>

            <button class="btn btn-primary">Add bay</button>
        </form>
    </div>
</x-layout.app>
