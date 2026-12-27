<x-layout.app :title="$equipment->name">
    <x-slot:back>
        <a href="{{ route('equipment.index') }}" class="link">Equipment</a>
    </x-slot:back>

    <x-slot:actions>
        <a href="{{ route('equipment.edit', $equipment) }}" class="btn btn-plain">Edit</a>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">Next service or calibration</h2>

                <p class="mt-2">
                    @if (! $equipment->is_active)
                        <span class="text-ink-soft">Retired, so nothing is due.</span>
                    @elseif (! $equipment->next_check_on)
                        <span class="text-ink-soft">No date is set.</span>
                    @else
                        <span class="font-display text-2xl font-semibold">{{ $equipment->next_check_on->format('j F Y') }}</span>
                        @if ($equipment->isDue())
                            <span class="ml-2 rounded bg-hivis px-1.5 align-middle text-sm font-medium">{{ $equipment->next_check_on->isToday() ? 'Due today' : 'Overdue by '.$equipment->next_check_on->diffForHumans(today(), ['syntax' => Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</span>
                        @elseif ($equipment->isDueSoon())
                            <span class="ml-2 text-ink-soft">in {{ $equipment->next_check_on->diffForHumans(today(), ['syntax' => Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}</span>
                        @endif
                    @endif
                </p>

                <form method="POST" action="{{ route('equipment.checks.store', $equipment) }}" class="mt-5 space-y-4 border-t border-line pt-4">
                    @csrf
                    <h3 class="font-medium">Record a service, inspection or calibration</h3>

                    <div class="grid gap-4 sm:grid-cols-[11rem_minmax(0,1fr)]">
                        <x-field name="done_on" label="Date">
                            <input id="done_on" name="done_on" type="date" value="{{ old('done_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="input" required>
                        </x-field>

                        <x-field name="details" label="What was done">
                            <input id="details" name="details" type="text" value="{{ old('details') }}" class="input" placeholder="Annual inspection, cables and locks checked" required>
                        </x-field>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-field name="done_by" label="Who did it (optional)">
                            <input id="done_by" name="done_by" type="text" value="{{ old('done_by') }}" class="input" placeholder="Company or person">
                        </x-field>

                        <x-field name="cost" label="Cost (optional)">
                            <input id="cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost') }}" class="input">
                        </x-field>

                        <x-field name="next_check_on" label="Next due on" :hint="$equipment->check_interval_months ? 'Empty means '.$equipment->check_interval_months.' '.Str::plural('month', $equipment->check_interval_months).' after the date.' : 'Empty means no date is set.'">
                            <input id="next_check_on" name="next_check_on" type="date" value="{{ old('next_check_on') }}" class="input">
                        </x-field>
                    </div>

                    <button class="btn btn-primary">Record</button>
                </form>
            </section>

            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">History</h2>

                @if ($equipment->checks->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">Nothing has been recorded for this equipment.</p>
                @else
                    <table class="list mt-3">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>What was done</th>
                                <th>By</th>
                                <th class="amount">Cost</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($equipment->checks as $check)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $check->done_on->format('j M Y') }}</td>
                                    <td>
                                        {{ $check->details }}
                                        @if ($check->recordedBy)
                                            <span class="block text-sm text-ink-soft">Recorded by {{ $check->recordedBy->name }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $check->done_by }}</td>
                                    <td class="amount">@if ($check->cost > 0) @money($check->cost) @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($equipment->checks->sum('cost') > 0)
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="font-medium">Spent on this equipment</td>
                                    <td class="amount font-medium">@money($equipment->checks->sum('cost'))</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                @endif
            </section>
        </div>

        <aside class="sheet p-5">
            <h2 class="text-xl">Details</h2>

            <dl class="mt-3 space-y-3 text-[0.9375rem]">
                @if (! $equipment->is_active)
                    <div><dd><span class="rounded bg-bench px-1.5 font-medium">Retired</span></dd></div>
                @endif
                <div>
                    <dt class="text-sm text-ink-soft">Type</dt>
                    <dd @class(['text-ink-soft' => ! $equipment->kind])>{{ $equipment->kind ?? 'Not set' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Where it is</dt>
                    <dd @class(['text-ink-soft' => ! $equipment->bay])>{{ $equipment->bay?->name ?? 'Not in a bay' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Serial number</dt>
                    <dd @class(['text-ink-soft' => ! $equipment->serial_number])>{{ $equipment->serial_number ?? 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Bought on</dt>
                    <dd @class(['text-ink-soft' => ! $equipment->purchased_on])>{{ $equipment->purchased_on?->format('j M Y') ?? 'Not recorded' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-ink-soft">Schedule</dt>
                    <dd @class(['text-ink-soft' => ! $equipment->check_interval_months])>{{ $equipment->check_interval_months ? 'Every '.$equipment->check_interval_months.' '.Str::plural('month', $equipment->check_interval_months) : 'No regular schedule' }}</dd>
                </div>
                @if ($equipment->notes)
                    <div>
                        <dt class="text-sm text-ink-soft">Notes</dt>
                        <dd class="whitespace-pre-line">{{ $equipment->notes }}</dd>
                    </div>
                @endif
            </dl>
        </aside>
    </div>
</x-layout.app>
