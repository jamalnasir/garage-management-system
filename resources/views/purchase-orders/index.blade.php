<x-layout.app title="Orders">
    <x-slot:actions>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            <a href="{{ route('purchase-orders.index') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $all, 'text-ink-soft hover:text-ink' => $all])>Waiting</a>
            <a href="{{ route('purchase-orders.index', ['all' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $all, 'text-ink-soft hover:text-ink' => ! $all])>All</a>
        </div>
        <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary">Order parts</a>
    </x-slot:actions>

    <div class="sheet overflow-x-auto">
        @if ($orders->isEmpty())
            <p class="p-6 text-ink-soft">
                {{ $all ? 'No orders yet.' : 'Nothing on order.' }} Raise an order when stock runs low, and record the delivery against it when it arrives.
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Supplier</th>
                        <th>Status</th>
                        <th>Expected</th>
                        <th class="amount">Parts</th>
                        <th class="amount">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('purchase-orders.show', $order) }}" class="link">{{ $order->number }}</a></td>
                            <td>{{ $order->supplier->name }}</td>
                            <td class="whitespace-nowrap">{{ App\Models\PurchaseOrder::LABELS[$order->status] }}</td>
                            <td class="whitespace-nowrap">
                                @if ($order->isLate())
                                    <span class="rounded bg-hivis px-1.5 font-medium">Late, due {{ $order->expected_on->format('j M') }}</span>
                                @else
                                    {{ $order->expected_on?->format('j M Y') }}
                                @endif
                            </td>
                            <td class="amount">{{ $order->items_count }}</td>
                            <td class="amount">@money($order->total)</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
</x-layout.app>
