<x-layout.app :title="$supplier->name">
    <x-slot:back>
        <a href="{{ route('suppliers.index') }}" class="link">Suppliers</a>
    </x-slot:back>

    <x-slot:actions>
        <a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-plain">Edit</a>
        <a href="{{ route('purchase-orders.create', ['supplier' => $supplier->id]) }}" class="btn btn-plain">Order parts</a>
        <a href="{{ route('purchases.create', ['supplier' => $supplier->id]) }}" class="btn btn-primary">Record a delivery</a>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <section class="sheet p-5">
            <h2 class="text-xl">Contact</h2>
            <dl class="mt-3 space-y-3">
                <div>
                    <dt class="text-sm text-ink-soft">Phone</dt>
                    <dd>
                        @if ($supplier->phone)
                            <a href="tel:{{ $supplier->phone }}" class="link">{{ $supplier->phone }}</a>
                        @else
                            Not recorded
                        @endif
                    </dd>
                </div>
                @if ($supplier->email)
                    <div>
                        <dt class="text-sm text-ink-soft">Email</dt>
                        <dd class="break-words">{{ $supplier->email }}</dd>
                    </div>
                @endif
                @if ($supplier->address)
                    <div>
                        <dt class="text-sm text-ink-soft">Address</dt>
                        <dd>{{ $supplier->address }}</dd>
                    </div>
                @endif
                @if ($supplier->notes)
                    <div>
                        <dt class="text-sm text-ink-soft">Notes</dt>
                        <dd class="whitespace-pre-line">{{ $supplier->notes }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <div class="space-y-5">
            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">Parts they supply</h2>
                @if ($supplier->parts->isEmpty())
                    <p class="p-5 text-ink-soft">No part lists this supplier as its usual source.</p>
                @else
                    <table class="list mt-3 border-t border-line">
                        <tbody>
                            @foreach ($supplier->parts as $part)
                                <tr>
                                    <td><a href="{{ route('parts.show', $part) }}" class="link">{{ $part->name }}</a></td>
                                    <td class="amount">
                                        @if ($part->isLow())
                                            <span class="rounded bg-hivis px-1.5 font-medium">{{ $part->on_hand + 0 }} on hand</span>
                                        @else
                                            {{ $part->on_hand + 0 }} on hand
                                        @endif
                                    </td>
                                    <td class="amount">@money($part->cost_price)</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">Recent deliveries</h2>
                @if ($supplier->purchases->isEmpty())
                    <p class="p-5 text-ink-soft">No deliveries recorded from this supplier.</p>
                @else
                    <table class="list mt-3 border-t border-line">
                        <tbody>
                            @foreach ($supplier->purchases as $purchase)
                                <tr>
                                    <td><a href="{{ route('purchases.show', $purchase) }}" class="link">{{ $purchase->received_on->format('j M Y') }}</a></td>
                                    <td>{{ $purchase->reference }}</td>
                                    <td class="amount">@money($purchase->total - $purchase->credited)</td>
                                    <td class="whitespace-nowrap">
                                        @if ($purchase->isPaid())
                                            <span class="text-ink-soft">Paid</span>
                                        @else
                                            <span class="rounded bg-hivis px-1.5 font-medium">{{ $purchase->paid > 0 ? App\Support\Money::format($purchase->amountOwed()).' left to pay' : 'To pay' }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>
    </div>
</x-layout.app>
