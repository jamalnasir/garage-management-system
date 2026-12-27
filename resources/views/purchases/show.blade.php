<x-layout.app :title="'Delivery of '.$purchase->received_on->format('j M Y')">
    <x-slot:back>
        <a href="{{ route('purchases.index') }}" class="link">Deliveries</a>
    </x-slot:back>

    <section class="sheet mb-5 max-w-3xl p-5">
        @if ($purchase->isPaid())
            <p>
                @if ($purchase->paid > 0)
                    <span class="font-medium">Bill paid</span>{{ $purchase->paid_on ? ' on '.$purchase->paid_on->format('j M Y') : '' }}.
                @else
                    <span class="font-medium">Nothing to pay.</span> Everything on this delivery was sent back.
                @endif
            </p>
            @if ($purchase->creditDue() > 0)
                <p class="mt-2"><span class="rounded bg-hivis px-1.5 font-medium">The supplier owes a credit of @money($purchase->creditDue())</span> for parts sent back after they were paid for.</p>
            @endif
        @else
            <h2 class="text-xl">@money($purchase->amountOwed()) to pay</h2>
            @if ($purchase->credited > 0 || $purchase->paid > 0)
                <p class="text-sm text-ink-soft">
                    {{ collect([
                        App\Support\Money::format($purchase->total).' billed',
                        $purchase->credited > 0 ? 'less '.App\Support\Money::format($purchase->credited).' for parts sent back' : null,
                        $purchase->paid > 0 ? App\Support\Money::format($purchase->paid).' paid so far' : null,
                    ])->filter()->implode(', ') }}.
                </p>
            @endif
            <form method="POST" action="{{ route('purchases.pay', $purchase) }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                @method('PATCH')
                <div>
                    <label for="amount" class="field-label">Amount paid</label>
                    <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', App\Support\Money::toInput($purchase->amountOwed())) }}" class="input w-36" required>
                </div>
                <div>
                    <label for="paid_on" class="field-label">Paid on</label>
                    <input id="paid_on" name="paid_on" type="date" value="{{ old('paid_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="input" required>
                </div>
                <div>
                    <label for="paid_by" class="field-label">Paid by</label>
                    <select id="paid_by" name="paid_by" class="input">
                        @foreach (App\Enums\PaymentMethod::cases() as $method)
                            @continue($method === App\Enums\PaymentMethod::Online)
                            <option value="{{ $method->value }}" @selected(old('paid_by', App\Enums\PaymentMethod::BankTransfer->value) === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0 flex-1">
                    <label for="reference" class="field-label">Reference (optional)</label>
                    <input id="reference" name="reference" type="text" value="{{ old('reference') }}" class="input">
                </div>
                <button class="btn btn-primary">Record payment</button>
            </form>
            @foreach (['amount', 'paid_on', 'paid_by', 'reference'] as $field)
                @error($field)
                    <p class="field-error">{{ $message }}</p>
                @enderror
            @endforeach
        @endif

        @if ($purchase->payments->isNotEmpty())
            <ul class="mt-4 divide-y divide-line border-t border-line text-[0.9375rem]">
                @foreach ($purchase->payments as $payment)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
                        <span>
                            {{ $payment->paid_on->format('j M Y') }}, {{ $payment->method->label() }}
                            @if ($payment->reference)
                                <span class="text-ink-soft">({{ $payment->reference }})</span>
                            @endif
                        </span>
                        <span class="flex items-baseline gap-3">
                            <span class="font-medium tabular-nums">@money($payment->amount)</span>
                            @can('manage-staff')
                                <form method="POST" action="{{ route('purchases.payments.destroy', [$purchase, $payment]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="link cursor-pointer text-sm" data-confirm="Remove this payment to the supplier?">Remove</button>
                                </form>
                            @endcan
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($purchase->purchaseOrder)
            <p class="mt-3 text-sm text-ink-soft">
                Delivered against order <a href="{{ route('purchase-orders.show', $purchase->purchaseOrder) }}" class="link">{{ $purchase->purchaseOrder->number }}</a>.
            </p>
        @endif
    </section>

    <section class="sheet max-w-3xl">
        <dl class="grid gap-x-6 gap-y-3 p-5 sm:grid-cols-3">
            <div>
                <dt class="text-sm text-ink-soft">Supplier</dt>
                <dd>
                    @if ($purchase->supplier)
                        <a href="{{ route('suppliers.show', $purchase->supplier) }}" class="link">{{ $purchase->supplier->name }}</a>
                    @else
                        Not recorded
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-sm text-ink-soft">Supplier's invoice number</dt>
                <dd>{{ $purchase->reference ?? 'Not recorded' }}</dd>
            </div>
            <div>
                <dt class="text-sm text-ink-soft">Recorded by</dt>
                <dd>{{ $purchase->receivedBy?->name ?? 'Unknown' }}</dd>
            </div>
        </dl>

        <div class="overflow-x-auto border-t border-line">
            <table class="list">
                <thead>
                    <tr>
                        <th>Part</th>
                        <th class="amount">Quantity</th>
                        @if ($purchase->credited > 0)
                            <th class="amount">Sent back</th>
                        @endif
                        <th class="amount">Cost each</th>
                        <th class="amount">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($purchase->items as $item)
                        <tr>
                            <td><a href="{{ route('parts.show', $item->part) }}" class="link">{{ $item->part->name }}</a></td>
                            <td class="amount">{{ $item->quantity + 0 }}</td>
                            @if ($purchase->credited > 0)
                                <td class="amount">{{ $item->returned > 0 ? $item->returned + 0 : '' }}</td>
                            @endif
                            <td class="amount">@money($item->unit_cost)</td>
                            <td class="amount">@money($item->total)</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td colspan="{{ $purchase->credited > 0 ? 4 : 3 }}" class="text-right font-medium">Total cost</td>
                        <td class="amount font-medium">@money($purchase->total)</td>
                    </tr>
                    @if ($purchase->credited > 0)
                        <tr>
                            <td colspan="4" class="text-right text-ink-soft">Sent back</td>
                            <td class="amount">−@money($purchase->credited)</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        @if ($purchase->notes)
            <p class="max-w-[70ch] border-t border-line p-5 whitespace-pre-line text-ink-soft">{{ $purchase->notes }}</p>
        @endif
    </section>

    @if ($purchase->returns->isNotEmpty())
        <section class="sheet mt-5 max-w-3xl p-5">
            <h2 class="text-xl">Sent back to the supplier</h2>
            <ul class="mt-3 space-y-2 text-[0.9375rem]">
                @foreach ($purchase->returns as $return)
                    <li>
                        <span class="font-medium">{{ abs($return->quantity) + 0 }} × {{ $return->part->name }}</span>
                        <span class="text-ink-soft">{{ $return->created_at->format('j M Y') }}{{ $return->user ? ', '.$return->user->name : '' }}. {{ $return->note }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @php
        $returnable = $purchase->items->filter(fn ($item) => $item->returnable() > 0);
    @endphp

    @if ($returnable->isNotEmpty())
        <details class="sheet mt-5 max-w-3xl" @if ($errors->hasAny(['returns', 'returns.*', 'reason'])) open @endif>
            <summary class="cursor-pointer p-5 font-medium">Send parts back to the supplier</summary>

            <form method="POST" action="{{ route('purchases.returns.store', $purchase) }}" class="space-y-4 border-t border-line p-5">
                @csrf

                <p class="max-w-[65ch] text-ink-soft">
                    For parts that arrived wrong, damaged or are not needed. They come off the shelf and their cost comes off this bill{{ $purchase->isPaid() && $purchase->paid > 0 ? ', which is already paid, so the supplier will owe a credit' : '' }}.
                </p>

                <div class="space-y-2">
                    @foreach ($returnable as $item)
                        <div class="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-3">
                            <label for="return-{{ $item->id }}">
                                {{ $item->part->name }}
                                <span class="block text-sm text-ink-soft">{{ $item->returnable() + 0 }} can go back, {{ $item->part->on_hand + 0 }} on the shelf</span>
                            </label>
                            <input id="return-{{ $item->id }}" name="returns[{{ $item->id }}]" type="number" step="0.01" min="0" max="{{ $item->returnable() + 0 }}" value="{{ old("returns.{$item->id}") }}" class="input text-right" placeholder="0">
                        </div>
                    @endforeach
                </div>

                <x-field name="reason" label="Reason">
                    <input id="reason" name="reason" type="text" value="{{ old('reason') }}" class="input" placeholder="Wrong part supplied" required>
                </x-field>

                @foreach (collect($errors->get('returns'))->merge(collect($errors->get('returns.*'))->flatten())->unique() as $message)
                    <p class="field-error">{{ $message }}</p>
                @endforeach

                <button class="btn btn-plain">Send back</button>
            </form>
        </details>
    @endif
</x-layout.app>
