@php
    $balance = $contract->balance();
@endphp

<x-layout.app :title="$contract->number">
    <x-slot:back>
        <a href="{{ route('contracts.index') }}" class="link">Contracts</a>
    </x-slot:back>

    <x-slot:heading>
        <span class="mr-3">{{ $contract->number }}</span>
        <x-plate :registration="$contract->vehicle->registration" class="align-middle text-xl" />
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $contract->name }}, for {{ $contract->customer->name }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
        @if ($contract->isActive() || $contract->hasEnded())
            <a href="{{ route('contracts.create', ['vehicle' => $contract->vehicle_id]) }}" class="btn btn-plain no-print">Renew</a>
        @endif
    </x-slot:actions>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-5">
            <section class="sheet overflow-x-auto">
                <div class="flex flex-wrap items-baseline justify-between gap-3 px-5 pt-5">
                    <h2 class="text-xl">What it covers</h2>
                    <span class="text-[0.9375rem] text-ink-soft">{{ $contract->covers_parts ? 'Labour and the parts each service normally uses' : 'Labour only, parts are charged' }}</span>
                </div>

                <table class="list mt-3">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th class="amount">Included</th>
                            <th class="amount">Used</th>
                            <th class="amount">Left</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contract->services as $service)
                            <tr>
                                <td>{{ $service->name }}</td>
                                <td class="amount">{{ $service->quantity }}</td>
                                <td class="amount">{{ $service->used ?: '' }}</td>
                                <td class="amount font-medium">{{ $service->remaining() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">Used on</h2>

                @if ($contract->uses->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">Nothing has been used yet. When this vehicle is checked in, the covered services are offered on the job card's estimate.</p>
                @else
                    <table class="list mt-3">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Job card</th>
                                <th>Service</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($contract->uses as $use)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $use->created_at->format('j M Y') }}</td>
                                    <td><a href="{{ route('job-cards.show', $use->jobCard) }}" class="link">{{ $use->jobCard->number }}</a></td>
                                    <td>{{ $use->description }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section class="sheet">
                <h2 class="px-5 pt-5 text-xl">Payments</h2>

                @if ($contract->payments->isEmpty())
                    <p class="px-5 pt-2 pb-4 text-ink-soft">No payment has been recorded.</p>
                @else
                    <ul class="mt-3 divide-y divide-line border-t border-line text-[0.9375rem]">
                        @foreach ($contract->payments as $payment)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-2.5">
                                <span>
                                    {{ $payment->paid_at->format('j M Y') }}, {{ $payment->method->label() }}
                                    @if ($payment->reference)
                                        <span class="text-ink-soft">({{ $payment->reference }})</span>
                                    @endif
                                </span>
                                <span class="flex items-baseline gap-3">
                                    <span class="font-medium tabular-nums">@money($payment->amount)</span>
                                    @can('manage-staff')
                                        <form method="POST" action="{{ route('payments.destroy', $payment) }}" class="no-print">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link cursor-pointer text-sm" data-confirm="Remove this payment?">Remove</button>
                                        </form>
                                    @endcan
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($balance > 0 && ! $contract->isCancelled())
                    <form method="POST" action="{{ route('contracts.payments.store', $contract) }}" class="no-print flex flex-wrap items-end gap-3 border-t border-line p-5">
                        @csrf
                        <x-field name="amount" label="Amount received">
                            <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', App\Support\Money::toInput($balance)) }}" class="input w-36" required>
                        </x-field>
                        <div>
                            <label for="method" class="field-label">Paid by</label>
                            <select id="method" name="method" class="input">
                                @foreach ($methods as $method)
                                    <option value="{{ $method->value }}" @selected(old('method') === $method->value)>{{ $method->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-0 flex-1">
                            <label for="reference" class="field-label">Reference (optional)</label>
                            <input id="reference" name="reference" type="text" value="{{ old('reference') }}" class="input">
                        </div>
                        <button class="btn btn-plain">Record payment</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-5">
            <section class="sheet p-5">
                <h2 class="text-xl">Contract</h2>

                <dl class="mt-3 space-y-3 text-[0.9375rem]">
                    <div>
                        <dt class="text-sm text-ink-soft">State</dt>
                        <dd>
                            <span @class(['rounded px-1.5 font-medium', 'bg-hivis' => $contract->endsSoon() || $contract->isCancelled(), 'bg-bench' => ! $contract->endsSoon() && ! $contract->isCancelled()])>{{ $contract->state() }}</span>
                            @if ($contract->endsSoon())
                                <span class="ml-1 text-sm">ends {{ $contract->ends_on->isToday() ? 'today' : 'in '.(int) today()->diffInDays($contract->ends_on).' '.Str::plural('day', (int) today()->diffInDays($contract->ends_on)) }}</span>
                            @elseif ($contract->isCancelled())
                                <span class="ml-1 text-sm text-ink-soft">on {{ $contract->cancelled_at->format('j M Y') }}</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Runs</dt>
                        <dd>{{ $contract->starts_on->format('j M Y') }} to {{ $contract->ends_on->format('j M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Customer</dt>
                        <dd><a href="{{ route('customers.show', $contract->customer) }}" class="link">{{ $contract->customer->name }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Vehicle</dt>
                        <dd><a href="{{ route('vehicles.show', $contract->vehicle) }}" class="link">{{ $contract->vehicle->title }}</a></dd>
                    </div>
                    @if ($contract->soldBy)
                        <div>
                            <dt class="text-sm text-ink-soft">Sold by</dt>
                            <dd>{{ $contract->soldBy->name }} on {{ $contract->created_at->format('j M Y') }}</dd>
                        </div>
                    @endif
                    @if ($contract->notes)
                        <div>
                            <dt class="text-sm text-ink-soft">Notes</dt>
                            <dd>{{ $contract->notes }}</dd>
                        </div>
                    @endif
                </dl>

                <dl class="mt-4 space-y-1.5 border-t border-line pt-4 text-[0.9375rem]">
                    <div class="flex justify-between gap-3">
                        <dt>Price</dt>
                        <dd class="tabular-nums">@money($contract->price)</dd>
                    </div>
                    @if ($contract->tax > 0)
                        <div class="flex justify-between gap-3">
                            <dt>{{ config('garage.tax_label') }}</dt>
                            <dd class="tabular-nums">@money($contract->tax)</dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-3 font-medium">
                        <dt>Total</dt>
                        <dd class="tabular-nums">@money($contract->total)</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt>Paid</dt>
                        <dd class="tabular-nums">@money($contract->paid())</dd>
                    </div>
                    @if ($balance > 0)
                        <div class="flex justify-between gap-3">
                            <dt>Still owed</dt>
                            <dd class="tabular-nums"><span class="rounded bg-hivis px-1.5 font-medium">@money($balance)</span></dd>
                        </div>
                    @endif
                </dl>
            </section>

            @if (! $contract->isCancelled() && ! $contract->hasEnded())
                <form method="POST" action="{{ route('contracts.cancel', $contract) }}" class="sheet no-print p-5">
                    @csrf
                    <h2 class="font-medium">Cancel this contract</h2>
                    <p class="mt-1 text-sm text-ink-soft">Nothing more can be used on it. Payments stay on record.</p>
                    <button class="btn btn-plain mt-3" data-confirm="Cancel contract {{ $contract->number }}?">Cancel contract</button>
                </form>
            @endif
        </aside>
    </div>
</x-layout.app>
