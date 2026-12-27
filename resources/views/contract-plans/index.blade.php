<x-layout.app title="Contract plans">
    <x-slot:actions>
        <a href="{{ route('contract-plans.create') }}" class="btn btn-primary">Add a plan</a>
    </x-slot:actions>

    @include('contracts._tabs')

    <p class="mb-4 max-w-[70ch] text-ink-soft">
        A customer pays once and can use each covered service a set number of times while the contract runs.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($plans->isEmpty())
            <p class="p-6 text-ink-soft">No plans yet. A typical first one is a year of servicing: two oil changes and one full inspection for a fixed price.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>Covers</th>
                        <th>Runs for</th>
                        <th class="amount">Price</th>
                        <th class="amount">Bought one by one</th>
                        <th class="amount">Running now</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plans as $plan)
                        <tr @class(['text-ink-soft' => ! $plan->is_active])>
                            <td>
                                <a href="{{ route('contract-plans.edit', $plan) }}" class="link">{{ $plan->name }}</a>
                                @if ($plan->description)
                                    <span class="block max-w-xs text-sm text-ink-soft">{{ $plan->description }}</span>
                                @endif
                                @unless ($plan->is_active)
                                    <span class="block text-sm">No longer sold</span>
                                @endunless
                            </td>
                            <td class="text-[0.9375rem]">
                                @foreach ($plan->services as $service)
                                    {{ $service->pivot->quantity }} × {{ $service->name }}<br>
                                @endforeach
                                <span class="text-sm text-ink-soft">{{ $plan->covers_parts ? 'Labour and parts' : 'Labour only, parts are charged' }}</span>
                            </td>
                            <td class="whitespace-nowrap">{{ $plan->months }} {{ Str::plural('month', $plan->months) }}</td>
                            <td class="amount">@money($plan->price)</td>
                            <td class="amount">@money($plan->usualPrice())</td>
                            <td class="amount">{{ $plan->active_count ?: '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layout.app>
