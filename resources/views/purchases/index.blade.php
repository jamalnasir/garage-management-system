<x-layout.app title="Deliveries">
    <x-slot:actions>
        <a href="{{ route('purchases.create') }}" class="btn btn-primary">Record a delivery</a>
    </x-slot:actions>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-ink-soft">The garage owes suppliers <span class="font-medium text-ink">@money($owed)</span> for deliveries not yet paid.</p>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            <a href="{{ route('purchases.index') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $unpaid, 'text-ink-soft hover:text-ink' => $unpaid])>All</a>
            <a href="{{ route('purchases.index', ['unpaid' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $unpaid, 'text-ink-soft hover:text-ink' => ! $unpaid])>Bills to pay</a>
        </div>
    </div>

    <div class="sheet overflow-x-auto">
        @if ($purchases->isEmpty())
            <p class="p-6 text-ink-soft">No deliveries yet. Record one when parts arrive so stock levels stay right.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Received</th>
                        <th>Supplier</th>
                        <th>Supplier's reference</th>
                        <th class="amount">Parts</th>
                        <th class="amount">Total cost</th>
                        <th>Bill</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($purchases as $purchase)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('purchases.show', $purchase) }}" class="link">{{ $purchase->received_on->format('j M Y') }}</a></td>
                            <td>{{ $purchase->supplier?->name ?? 'Not recorded' }}</td>
                            <td>{{ $purchase->reference }}</td>
                            <td class="amount">{{ $purchase->items_count }}</td>
                            <td class="amount">@money($purchase->total - $purchase->credited)</td>
                            <td class="whitespace-nowrap">
                                @if ($purchase->isPaid())
                                    <span class="text-ink-soft">Paid{{ $purchase->paid_on ? ' '.$purchase->paid_on->format('j M') : '' }}</span>
                                @else
                                    <span class="rounded bg-hivis px-1.5 font-medium">{{ $purchase->paid > 0 ? App\Support\Money::format($purchase->amountOwed()).' left to pay' : 'To pay' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $purchases->links() }}</div>
</x-layout.app>
