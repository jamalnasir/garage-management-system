<x-layout.app title="Contracts">
    <x-slot:actions>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            @foreach (['active' => 'Running', 'ending' => 'Ending soon ('.$endingCount.')', 'all' => 'All'] as $key => $label)
                <a href="{{ route('contracts.index', $key === 'active' ? [] : ['show' => $key]) }}" @class(['rounded px-3 py-1.5 whitespace-nowrap', 'bg-ink text-white' => $show === $key, 'text-ink-soft hover:text-ink' => $show !== $key])>{{ $label }}</a>
            @endforeach
        </div>
    </x-slot:actions>

    @include('contracts._tabs')

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        To sell a contract, open the vehicle it is for and choose "Sell a contract".
        @if ($planCount === 0)
            There are no plans on sale yet; <a href="{{ route('contract-plans.create') }}" class="link">add one first</a>.
        @endif
    </p>

    <div class="sheet overflow-x-auto">
        @if ($contracts->isEmpty())
            <p class="p-6 text-ink-soft">
                {{ match ($show) {
                    'ending' => 'No contract ends in the next '.App\Models\Contract::RENEWAL_DAYS.' days.',
                    'all' => 'No contracts have been sold.',
                    default => 'No contracts are running.',
                } }}
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Contract</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Runs until</th>
                        <th>Left to use</th>
                        <th class="amount">Owed</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contracts as $contract)
                        @php
                            $left = $contract->services->sum(fn ($service) => $service->remaining());
                        @endphp
                        <tr @class(['text-ink-soft' => ! $contract->isActive()])>
                            <td>
                                <a href="{{ route('contracts.show', $contract) }}" class="link">{{ $contract->number }}</a>
                                <span class="block text-sm text-ink-soft">{{ $contract->name }}</span>
                            </td>
                            <td><a href="{{ route('customers.show', $contract->customer) }}" class="link">{{ $contract->customer->name }}</a></td>
                            <td><x-plate :registration="$contract->vehicle->registration" /></td>
                            <td class="whitespace-nowrap">
                                {{ $contract->ends_on->format('j M Y') }}
                                @if ($contract->endsSoon())
                                    <span class="ml-1 rounded bg-hivis px-1.5 text-sm font-medium text-ink">{{ $contract->ends_on->isToday() ? 'Ends today' : 'in '.(int) today()->diffInDays($contract->ends_on).' '.Str::plural('day', (int) today()->diffInDays($contract->ends_on)) }}</span>
                                @elseif (! $contract->isActive())
                                    <span class="block text-sm">{{ $contract->state() }}</span>
                                @endif
                            </td>
                            <td>{{ $left }} {{ Str::plural('visit', $left) }}</td>
                            <td class="amount">
                                @if ($contract->balance() > 0 && ! $contract->isCancelled())
                                    <span class="rounded bg-hivis px-1.5 font-medium text-ink">@money($contract->balance())</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $contracts->links() }}</div>
</x-layout.app>
