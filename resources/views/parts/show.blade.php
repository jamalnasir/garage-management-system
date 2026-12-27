<x-layout.app :title="$part->name">
    <x-slot:back>
        <a href="{{ route('parts.index') }}" class="link">Parts</a>
    </x-slot:back>

    <x-slot:actions>
        <a href="{{ route('parts.edit', $part) }}" class="btn btn-plain">Edit</a>
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">On hand</h2>
                <p class="mt-1 font-display text-4xl font-semibold tabular-nums">{{ $part->on_hand + 0 }}</p>
                @if ($part->isLow())
                    <p class="mt-1"><span class="rounded bg-hivis px-1.5 text-sm font-medium">Low</span> <span class="text-sm text-ink-soft">Reorder level is {{ $part->reorder_level + 0 }}.</span></p>
                @elseif ($part->reorder_level !== null)
                    <p class="mt-1 text-sm text-ink-soft">Reorder when down to {{ $part->reorder_level + 0 }}.</p>
                @else
                    <p class="mt-1 text-sm text-ink-soft">Bought to order, no reorder level.</p>
                @endif

                <form method="POST" action="{{ route('parts.count', $part) }}" class="mt-5 space-y-3 border-t border-line pt-5">
                    @csrf

                    <x-field name="counted" label="Counted on the shelf" hint="Enter what is really there. The difference is recorded as a correction.">
                        <input id="counted" name="counted" type="number" step="0.01" min="0" value="{{ old('counted') }}" class="input" required>
                    </x-field>

                    <x-field name="note" label="Reason (optional)">
                        <input id="note" name="note" type="text" value="{{ old('note') }}" class="input" placeholder="Damaged, stock take">
                    </x-field>

                    <button class="btn btn-plain">Correct stock</button>
                </form>
            </section>

            <section class="sheet p-5">
                <h2 class="text-xl">Details</h2>
                <dl class="mt-3 space-y-3">
                    <div>
                        <dt class="text-sm text-ink-soft">Part number</dt>
                        <dd>{{ $part->sku ?? 'Not recorded' }}</dd>
                    </div>
                    @if ($part->oem_number)
                        <div>
                            <dt class="text-sm text-ink-soft">Manufacturer's number</dt>
                            <dd>{{ $part->oem_number }}</dd>
                        </div>
                    @endif
                    @if ($part->alternative_numbers)
                        <div>
                            <dt class="text-sm text-ink-soft">Alternative numbers</dt>
                            <dd>{{ $part->alternative_numbers }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-sm text-ink-soft">Shelf or bin</dt>
                        <dd>{{ $part->location ?? 'Not recorded' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Cost and selling price</dt>
                        <dd>@money($part->cost_price) cost, @money($part->sell_price) to the customer</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Usual supplier</dt>
                        <dd>
                            @if ($part->supplier)
                                <a href="{{ route('suppliers.show', $part->supplier) }}" class="link">{{ $part->supplier->name }}</a>
                            @else
                                None
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="sheet p-5">
                <h2 class="text-xl">Barcode label</h2>
                @if ($barcode = App\Support\Barcode::svg($part->labelCode()))
                    <div class="mt-3 max-w-56">{!! $barcode !!}</div>
                    <p class="mt-1 text-sm text-ink-soft tabular-nums">{{ $part->labelCode() }}</p>
                    <form method="GET" action="{{ route('parts.labels') }}" target="_blank" class="mt-4 flex items-end gap-3">
                        <input type="hidden" name="part" value="{{ $part->id }}">
                        <div>
                            <label for="copies" class="field-label">Labels to print</label>
                            <input id="copies" name="copies" type="number" min="1" max="60" value="{{ max(1, (int) ceil($part->on_hand)) > 60 ? 60 : max(1, (int) ceil($part->on_hand)) }}" class="input w-24">
                        </div>
                        <button class="btn btn-plain">Print labels</button>
                    </form>
                    <p class="mt-2 text-sm text-ink-soft">Scan a label in the parts search to open this page.</p>
                @else
                    <p class="mt-2 text-ink-soft">The part number has characters a barcode cannot carry. Give the part a barcode of its own to print labels.</p>
                @endif
            </section>
        </div>

        <section class="sheet overflow-x-auto">
            <h2 class="px-5 pt-5 text-xl">Stock history</h2>
            @if ($movements->isEmpty())
                <p class="p-5 text-ink-soft">Nothing has moved yet. Record a delivery to put this part on the shelf.</p>
            @else
                <table class="list mt-3 border-t border-line">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>What happened</th>
                            <th class="amount">Change</th>
                            <th class="amount">On hand after</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr>
                                <td class="whitespace-nowrap text-ink-soft">{{ $movement->created_at->format('j M Y, H:i') }}</td>
                                <td>
                                    {{ $movement->type->label() }}
                                    @if ($movement->jobCard)
                                        <a href="{{ route('job-cards.show', $movement->jobCard) }}" class="link">{{ $movement->jobCard->number }}</a>
                                    @elseif ($movement->purchase)
                                        <a href="{{ route('purchases.show', $movement->purchase) }}" class="link">delivery of {{ $movement->purchase->received_on->format('j M') }}</a>
                                    @endif
                                    <span class="block text-sm text-ink-soft">
                                        {{ $movement->note }}{{ $movement->note && $movement->user ? ', ' : '' }}{{ $movement->user?->name }}
                                    </span>
                                </td>
                                <td class="amount">{{ $movement->quantity > 0 ? '+' : '−' }}{{ abs($movement->quantity) + 0 }}</td>
                                <td class="amount">{{ $movement->balance + 0 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <div class="px-5 pb-4">{{ $movements->links() }}</div>
        </section>
    </div>
</x-layout.app>
