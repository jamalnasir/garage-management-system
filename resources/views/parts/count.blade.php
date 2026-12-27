<x-layout.app title="Stock count">
    <x-slot:back>
        <a href="{{ route('parts.index') }}" class="link">Parts</a>
    </x-slot:back>

    <x-slot:actions>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print a count sheet</button>
    </x-slot:actions>

    <p class="no-print mb-4 max-w-[70ch] text-ink-soft">
        Count what is on the shelf and type it in. Parts you leave empty are not changed. Each difference is recorded as a correction in the part's history.
    </p>

    @if ($locations->isNotEmpty())
        <form method="GET" class="no-print mb-4 flex flex-wrap items-end gap-2">
            <div>
                <label for="location" class="field-label">Shelf or bin</label>
                <select id="location" name="location" class="input w-64">
                    <option value="">All of them</option>
                    @foreach ($locations as $option)
                        <option value="{{ $option }}" @selected($option === $location)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-plain">Show</button>
        </form>
    @endif

    @if ($parts->isEmpty())
        <div class="sheet p-6 text-ink-soft">There are no parts to count{{ $location !== '' ? ' on this shelf' : '' }}.</div>
    @else
        <form method="POST" action="{{ route('stock-count.update') }}">
            @csrf

            <div class="sheet overflow-x-auto">
                <table class="list">
                    <thead>
                        <tr>
                            <th>Shelf</th>
                            <th>Part</th>
                            <th class="amount no-print">On record</th>
                            <th class="amount">Counted</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parts as $part)
                            <tr>
                                <td class="whitespace-nowrap">{{ $part->location ?? 'No shelf' }}</td>
                                <td>
                                    <label for="counted-{{ $part->id }}">{{ $part->name }}</label>
                                    <span class="block text-sm text-ink-soft">{{ $part->sku }}</span>
                                </td>
                                <td class="amount no-print">{{ $part->on_hand + 0 }}</td>
                                <td class="amount">
                                    <input id="counted-{{ $part->id }}" name="counted[{{ $part->id }}]" type="number" step="0.01" min="0" value="{{ old("counted.{$part->id}") }}" class="input count-box ml-auto w-24 text-right">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach (collect($errors->get('counted.*'))->flatten()->unique() as $message)
                <p class="field-error">{{ $message }}</p>
            @endforeach

            <div class="no-print mt-4 flex flex-wrap items-center gap-4">
                <button class="btn btn-primary">Save the count</button>
                {{ $parts->links() }}
            </div>
        </form>
    @endif
</x-layout.app>
