<x-layout.app title="Fleets">
    <x-slot:actions>
        <a href="{{ route('customers.create') }}" class="btn btn-primary">Add a customer</a>
    </x-slot:actions>

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        To add a fleet, edit the customer and open "Fleet or company account".
    </p>

    <div class="sheet overflow-x-auto">
        @if ($fleets->isEmpty())
            <p class="p-6 text-ink-soft">No fleet accounts yet.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Fleet</th>
                        <th class="amount">Vehicles</th>
                        <th class="amount">In the workshop</th>
                        <th class="amount">Service due</th>
                        <th class="amount">Owes</th>
                        <th class="amount">Credit limit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($fleets as $row)
                        @php
                            $fleet = $row['fleet'];
                            $owed = $row['statement']->total();
                            $overdue = $row['statement']->overdue();
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('fleets.show', $fleet) }}" class="link">{{ $fleet->name }}</a>
                                <span class="block text-sm text-ink-soft">{{ collect([$fleet->contact_name, $fleet->phone])->filter()->implode(', ') }}</span>
                            </td>
                            <td class="amount">{{ $fleet->vehicles_count }}</td>
                            <td class="amount">{{ $fleet->open_count ?: '' }}</td>
                            <td class="amount">
                                @if ($fleet->due_count > 0)
                                    <span class="rounded bg-hivis px-1.5 font-medium">{{ $fleet->due_count }}</span>
                                @endif
                            </td>
                            <td class="amount">
                                @if ($owed > 0)
                                    @money($owed)
                                    @if ($overdue > 0)
                                        <span class="block text-sm"><span class="rounded bg-hivis px-1.5 font-medium">@money($overdue) overdue</span></span>
                                    @endif
                                @endif
                            </td>
                            <td class="amount">
                                @if ($fleet->credit_limit !== null)
                                    @money($fleet->credit_limit)
                                    @if ($overBy = $fleet->overLimitBy($owed))
                                        <span class="block text-sm"><span class="rounded bg-hivis px-1.5 font-medium">@money($overBy) over</span></span>
                                    @endif
                                @else
                                    <span class="text-ink-soft">None</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layout.app>
