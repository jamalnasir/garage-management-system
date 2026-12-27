<x-layout.app title="Equipment">
    <x-slot:actions>
        @if ($retiredCount > 0 || $retired)
            <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
                <a href="{{ route('equipment.index') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $retired, 'text-ink-soft hover:text-ink' => $retired])>In use</a>
                <a href="{{ route('equipment.index', ['retired' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $retired, 'text-ink-soft hover:text-ink' => ! $retired])>Retired ({{ $retiredCount }})</a>
            </div>
        @endif
        <a href="{{ route('equipment.create') }}" class="btn btn-primary">Add equipment</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        Anything that has to be serviced, inspected or calibrated. What is due soonest comes first.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($equipment->isEmpty())
            <p class="p-6 text-ink-soft">{{ $retired ? 'Nothing has been retired.' : 'No equipment is listed yet. Add the lifts first; they are the ones an inspector asks about.' }}</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Equipment</th>
                        <th>Type</th>
                        <th>Where</th>
                        <th>Serial number</th>
                        <th>Next service or calibration</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($equipment as $item)
                        <tr>
                            <td><a href="{{ route('equipment.show', $item) }}" class="link">{{ $item->name }}</a></td>
                            <td>{{ $item->kind }}</td>
                            <td>{{ $item->bay?->name }}</td>
                            <td>{{ $item->serial_number }}</td>
                            <td class="whitespace-nowrap">
                                @if (! $item->next_check_on)
                                    <span class="text-ink-soft">No date set</span>
                                @else
                                    {{ $item->next_check_on->format('j M Y') }}
                                    @if ($item->isDue())
                                        <span class="ml-1 rounded bg-hivis px-1.5 text-sm font-medium">{{ $item->next_check_on->isToday() ? 'Due today' : 'Overdue' }}</span>
                                    @elseif ($item->isDueSoon())
                                        <span class="ml-1 text-sm text-ink-soft">in {{ (int) today()->diffInDays($item->next_check_on) }} {{ Str::plural('day', (int) today()->diffInDays($item->next_check_on)) }}</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layout.app>
