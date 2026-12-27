<x-layout.app title="Parts">
    <x-slot:actions>
        <a href="{{ route('parts.labels', request()->only(['q', 'low'])) }}" class="btn btn-plain" target="_blank" rel="noopener">Print labels</a>
        <a href="{{ route('purchases.create') }}" class="btn btn-plain">Record a delivery</a>
        <a href="{{ route('parts.create') }}" class="btn btn-primary">Add a part</a>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" class="flex w-full gap-2 sm:w-auto">
            <label for="q" class="sr-only">Search parts</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" class="input min-w-0 flex-1 sm:w-72 sm:flex-none" placeholder="Name, any part number, or scan a barcode" autofocus>
            @if ($low)
                <input type="hidden" name="low" value="1">
            @endif
            <button class="btn btn-plain">Search</button>
        </form>

        @if ($lowCount > 0 || $low)
            <a href="{{ $low ? route('parts.index') : route('parts.index', ['low' => 1]) }}"
               @class(['btn', 'bg-ink text-white' => $low, 'btn-plain' => ! $low])>
                <span class="rounded bg-hivis px-1.5 text-xs font-semibold text-ink">{{ $lowCount }}</span>
                {{ $low ? 'Showing low stock only' : 'Low on stock' }}
            </a>
        @endif
    </div>

    <div class="sheet overflow-x-auto">
        @if ($parts->isEmpty())
            <p class="p-6 text-ink-soft">
                @if (request()->filled('q') || $low)
                    No part matches.
                @else
                    No parts yet. Add the parts you keep on the shelf, then record deliveries as they arrive.
                @endif
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Part</th>
                        <th>Shelf</th>
                        <th class="amount">On hand</th>
                        <th class="amount">Reorder at</th>
                        <th class="amount">Cost</th>
                        <th class="amount">Price</th>
                        <th>Supplier</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($parts as $part)
                        <tr @class(['text-ink-soft' => ! $part->is_active])>
                            <td>
                                <a href="{{ route('parts.show', $part) }}" class="link">{{ $part->name }}</a>
                                <span class="block text-sm text-ink-soft">{{ collect([$part->sku, $part->oem_number ? 'OEM '.$part->oem_number : null, $part->is_active ? null : 'No longer stocked'])->filter()->implode(', ') }}</span>
                            </td>
                            <td>{{ $part->location }}</td>
                            <td class="amount">
                                @if ($part->isLow())
                                    <span class="rounded bg-hivis px-1.5 font-medium text-ink">{{ $part->on_hand + 0 }}</span>
                                @else
                                    {{ $part->on_hand + 0 }}
                                @endif
                            </td>
                            <td class="amount text-ink-soft">{{ $part->reorder_level !== null ? $part->reorder_level + 0 : '' }}</td>
                            <td class="amount">@money($part->cost_price)</td>
                            <td class="amount">@money($part->sell_price)</td>
                            <td>{{ $part->supplier?->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $parts->links() }}</div>
</x-layout.app>
