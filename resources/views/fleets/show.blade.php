@php
    $period = $overview->period;
    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
    $owed = $statement->total();
    $overBy = $fleet->overLimitBy($owed);
@endphp

<x-layout.app :title="$fleet->name">
    <x-slot:back>
        <a href="{{ route('fleets.index') }}" class="link">Fleets</a>
    </x-slot:back>

    <x-slot:heading>
        {{ $fleet->name }}
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">Fleet overview, {{ $period->label() }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('fleets.export', [$fleet, ...$range]) }}" class="btn btn-plain no-print">Download as CSV</a>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
        <a href="{{ route('customers.show', $fleet) }}" class="btn btn-plain no-print">Customer page</a>
        <a href="{{ route('customers.vehicles.create', $fleet) }}" class="btn btn-primary no-print">Add a vehicle</a>
    </x-slot:actions>

    @if ($overBy)
        <p class="mb-5 rounded-md border-l-4 border-rust bg-paper px-4 py-2.5 text-[0.9375rem]">
            <span class="font-medium">Over the credit limit.</span>
            The account owes @money($owed) against a limit of @money($fleet->credit_limit), which is @money($overBy) over.
        </p>
    @endif

    <dl class="sheet mb-5 grid gap-x-8 gap-y-4 p-5 text-[0.9375rem] sm:grid-cols-2 xl:grid-cols-5">
        <div>
            <dt class="text-ink-soft">Vehicles</dt>
            <dd class="font-display text-2xl font-semibold tabular-nums">{{ $overview->rows->count() }}</dd>
        </div>
        <div>
            <dt class="text-ink-soft">In the workshop now</dt>
            <dd class="font-display text-2xl font-semibold tabular-nums">{{ $overview->inWorkshop() }}</dd>
        </div>
        <div>
            <dt class="text-ink-soft">Due a service</dt>
            <dd class="font-display text-2xl font-semibold tabular-nums">{{ $overview->serviceDue() }}</dd>
        </div>
        <div>
            <dt class="text-ink-soft">Invoiced in this period</dt>
            <dd class="font-display text-2xl font-semibold tabular-nums">@money($overview->spend())</dd>
        </div>
        <div>
            <dt class="text-ink-soft">Owes now</dt>
            <dd class="font-display text-2xl font-semibold tabular-nums">@money($owed)</dd>
            @if ($statement->overdue() > 0)
                <dd class="text-sm"><span class="rounded bg-hivis px-1.5 font-medium">@money($statement->overdue()) overdue</span></dd>
            @endif
        </div>
    </dl>

    <x-period-picker :period="$period" route="fleets.show" :params="[$fleet]" class="mb-5" />

    <div class="sheet overflow-x-auto">
        @if ($overview->rows->isEmpty())
            <p class="p-6 text-ink-soft">This fleet has no vehicles yet. <a href="{{ route('customers.vehicles.create', $fleet) }}" class="link">Add the first one</a>.</p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Unit</th>
                        <th>Vehicle</th>
                        <th>Driver</th>
                        <th>Now</th>
                        <th>Last visit</th>
                        <th>Next service</th>
                        <th class="amount">Invoices</th>
                        <th class="amount">Invoiced</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($overview->rows as $row)
                        @php
                            $vehicle = $row['vehicle'];
                            $due = $vehicle->next_service_on?->lte(today());
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap font-medium">{{ $vehicle->fleet_number }}</td>
                            <td>
                                <x-plate :registration="$vehicle->registration" />
                                <a href="{{ route('vehicles.show', $vehicle) }}" class="link ml-1">{{ $vehicle->title }}</a>
                                @if ($vehicle->contracts->isNotEmpty())
                                    <span class="block text-sm text-ink-soft">Contract {{ $vehicle->contracts->first()->number }} until {{ $vehicle->contracts->first()->ends_on->format('j M Y') }}</span>
                                @endif
                            </td>
                            <td>
                                {{ $vehicle->driver_name }}
                                @if ($vehicle->driver_phone)
                                    <span class="block text-sm"><a href="tel:{{ $vehicle->driver_phone }}" class="link">{{ $vehicle->driver_phone }}</a></span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($row['open'])
                                    <a href="{{ route('job-cards.show', $row['open']) }}" class="link">{{ $row['open']->number }}</a>
                                    <span class="block text-sm text-ink-soft">{{ $row['open']->status->label() }}</span>
                                @else
                                    <span class="text-ink-soft">On the road</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ $row['lastVisit']?->closed_at?->format('j M Y') }}</td>
                            <td class="whitespace-nowrap">
                                @if ($vehicle->next_service_on)
                                    <span @class(['rounded bg-hivis px-1.5 font-medium' => $due])>{{ $vehicle->next_service_on->format('j M Y') }}</span>
                                @endif
                            </td>
                            <td class="amount">{{ $row['visits'] ?: '' }}</td>
                            <td class="amount">@if ($row['spend'] > 0) @money($row['spend']) @endif</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="font-medium">Total for the period</td>
                        <td class="amount font-medium">{{ $overview->rows->sum('visits') }}</td>
                        <td class="amount font-medium">@money($overview->spend())</td>
                    </tr>
                </tfoot>
            </table>
        @endif
    </div>

    <div class="mt-4 max-w-[80ch] space-y-1.5 text-sm text-ink-soft">
        <p>Invoiced amounts are before {{ strtolower(config('garage.tax_label')) }} and leave out work an insurer paid for.</p>
        <p>
            {{ $fleet->isAccount() ? 'Payment terms are '.$fleet->payment_terms_days.' days.' : 'This account pays on collection.' }}
            @if ($fleet->discount_percent > 0)
                An account discount of {{ $fleet->discount_percent + 0 }}% is offered on each invoice.
            @endif
            @if ($fleet->requires_order_number)
                Every job needs the customer's order number.
            @endif
            <a href="{{ route('customers.edit', $fleet) }}" class="link no-print">Change the account terms</a>
        </p>
        @if ($owed > 0)
            <p class="no-print"><a href="{{ route('customers.statement', $fleet) }}" class="link" target="_blank" rel="noopener">Open the statement</a> for one list of every unpaid invoice.</p>
        @endif
    </div>
</x-layout.app>
