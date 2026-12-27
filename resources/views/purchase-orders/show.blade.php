<x-layout.app :title="'Order '.$order->number">
    <x-slot:back>
        <a href="{{ route('purchase-orders.index') }}" class="link">Orders</a>
    </x-slot:back>

    <x-slot:actions>
        <a href="{{ route('purchase-orders.pdf', $order) }}" class="btn btn-plain" target="_blank" rel="noopener">Open PDF</a>
        @if ($order->isOpen())
            <a href="{{ route('purchases.create', ['order' => $order->number]) }}" class="btn btn-primary">Record the delivery</a>
        @endif
    </x-slot:actions>

    @error('order')
        <p class="mb-5 max-w-3xl rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]" role="alert">{{ $message }}</p>
    @enderror

    <section class="sheet max-w-3xl">
        <dl class="grid gap-x-6 gap-y-3 p-5 sm:grid-cols-3">
            <div>
                <dt class="text-sm text-ink-soft">Supplier</dt>
                <dd><a href="{{ route('suppliers.show', $order->supplier) }}" class="link">{{ $order->supplier->name }}</a></dd>
            </div>
            <div>
                <dt class="text-sm text-ink-soft">Status</dt>
                <dd>
                    {{ App\Models\PurchaseOrder::LABELS[$order->status] }}
                    @if ($order->isLate())
                        <span class="ml-1 rounded bg-hivis px-1.5 text-sm font-medium">Late</span>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-sm text-ink-soft">Expected by</dt>
                <dd>{{ $order->expected_on?->format('j M Y') ?? 'No date given' }}</dd>
            </div>
        </dl>

        <div class="overflow-x-auto border-t border-line">
            <table class="list">
                <thead>
                    <tr>
                        <th>Part</th>
                        <th class="amount">Quantity</th>
                        <th class="amount">Cost each</th>
                        <th class="amount">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>
                                <a href="{{ route('parts.show', $item->part) }}" class="link">{{ $item->part->name }}</a>
                                <span class="block text-sm text-ink-soft">{{ $item->part->sku }}</span>
                            </td>
                            <td class="amount">{{ $item->quantity + 0 }}</td>
                            <td class="amount">@money($item->unit_cost)</td>
                            <td class="amount">@money($item->total)</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td colspan="3" class="text-right font-medium">Order total</td>
                        <td class="amount font-medium">@money($order->total)</td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if ($order->notes)
            <p class="max-w-[70ch] border-t border-line p-5 whitespace-pre-line text-ink-soft">{{ $order->notes }}</p>
        @endif

        @if ($order->isOpen())
            <div class="flex flex-wrap gap-2 border-t border-line p-5">
                <form method="POST" action="{{ route('purchase-orders.send', $order) }}">
                    @csrf
                    <input type="hidden" name="email" value="1">
                    <button class="btn btn-plain" @disabled(blank($order->supplier->email))
                            @if (blank($order->supplier->email)) title="Add an email address to the supplier first" @endif>
                        Email to supplier
                    </button>
                </form>
                @if ($order->status === App\Models\PurchaseOrder::DRAFT)
                    <form method="POST" action="{{ route('purchase-orders.send', $order) }}">
                        @csrf
                        <button class="btn btn-plain">Mark as sent</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('purchase-orders.cancel', $order) }}">
                    @csrf
                    <button class="btn btn-danger" data-confirm="Cancel this order?">Cancel order</button>
                </form>
            </div>
        @elseif ($order->delivery)
            <p class="border-t border-line p-5 text-[0.9375rem]">
                Received in the <a href="{{ route('purchases.show', $order->delivery) }}" class="link">delivery of {{ $order->delivery->received_on->format('j M Y') }}</a>.
            </p>
        @endif
    </section>
</x-layout.app>
