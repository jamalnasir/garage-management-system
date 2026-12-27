@php
    use App\Support\Money;
    use App\Support\Turnaround;

    $days = $period->days();
    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
    $mixTotal = $mix['labour'] + $mix['parts'];
    $owed = $unpaid->sum->balance();
    $signed = fn (int $amount) => ($amount < 0 ? '−' : '').Money::format(abs($amount));
@endphp

<x-layout.app title="Reports">
    <x-slot:heading>
        Reports
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $period->label() }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <details class="no-print relative">
            <summary class="btn btn-plain list-none">Export for accountant</summary>
            <div class="absolute right-0 z-20 mt-1.5 w-60 rounded-lg border border-line bg-paper p-1.5 text-[0.9375rem]" style="box-shadow: 0 12px 28px -8px rgb(23 33 43 / 0.35);">
                <p class="px-2.5 pt-1.5 pb-1 text-sm text-ink-soft">CSV files for this period</p>
                @foreach (['sales' => 'Sales and credit notes', 'payments' => 'Payments received', 'contracts' => 'Maintenance contracts sold', 'purchases' => 'Purchases from suppliers', 'supplier-payments' => 'Payments to suppliers', 'expenses' => 'Expenses', 'cash' => 'Petty cash book', 'tax' => config('garage.tax_label').' report'] as $dataset => $label)
                    <a href="{{ route('reports.export', ['dataset' => $dataset, ...$range]) }}" class="block rounded-md px-2.5 py-1.5 hover:bg-bench">{{ $label }}</a>
                @endforeach
            </div>
        </details>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
    </x-slot:actions>

    <x-period-picker :period="$period" route="reports" class="mb-5" />

    <div class="grid items-start gap-x-8 gap-y-5 lg:grid-cols-[11rem_minmax(0,1fr)]">
        <div class="section-nav no-print flex gap-1 overflow-x-auto pb-1 lg:sticky lg:top-5 lg:block lg:space-y-0.5 lg:overflow-visible lg:pb-0" aria-label="Report sections" data-tabs>
            @foreach (['overview' => 'Overview', 'sales' => 'Sales', 'jobs' => 'Profit by job', 'services' => 'Profit by service', 'workshop' => 'Workshop', 'turnaround' => 'Turnaround', 'owed' => 'Money owed', 'costs' => 'Costs and tax'] as $id => $label)
                <a href="#{{ $id }}" class="shrink-0">{{ $label }}</a>
            @endforeach
        </div>

        <div class="min-w-0 space-y-5">
            <h2 class="sr-only">Report</h2>
            {{-- Overview --}}
            <section class="sheet jump-target" id="overview">
                <dl class="grid divide-line sm:grid-cols-2 sm:divide-x xl:grid-cols-4">
                    <div class="p-5">
                        <dt class="text-sm text-ink-soft">Sales, before {{ strtolower(config('garage.tax_label')) }}</dt>
                        <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">@money($summary['sales'])</dd>
                        <dd class="mt-1"><x-trend :change="$change['sales']" :days="$days" /></dd>
                    </div>
                    <div class="border-t border-line p-5 sm:border-t-0">
                        <dt class="text-sm text-ink-soft">Profit after parts</dt>
                        <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">{{ $signed($summary['profit']) }}</dd>
                        <dd class="mt-1"><x-trend :change="$change['profit']" :days="$days" /></dd>
                    </div>
                    <div class="border-t border-line p-5 xl:border-t-0">
                        <dt class="text-sm text-ink-soft">Left after parts and expenses</dt>
                        <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">{{ $signed($summary['bottom_line']) }}</dd>
                        <dd class="mt-1"><x-trend :change="$change['bottom_line']" :days="$days" /></dd>
                    </div>
                    <div class="border-t border-line p-5 xl:border-t-0">
                        <dt class="text-sm text-ink-soft">Money received</dt>
                        <dd class="mt-1 font-display text-3xl font-semibold tabular-nums">@money($summary['collected'])</dd>
                        <dd class="mt-1"><x-trend :change="$change['collected']" :days="$days" /></dd>
                    </div>
                </dl>

                <dl class="grid gap-x-8 gap-y-3 border-t border-line px-5 py-4 text-[0.9375rem] sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <dt class="text-ink-soft">Invoices issued</dt>
                        <dd class="font-medium">{{ $summary['invoices'] }}@if ($summary['credited'] > 0), after @money($summary['credited']) in credit notes @endif</dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">Average invoice</dt>
                        <dd class="font-medium tabular-nums">@money($summary['average'])</dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">Customers owe</dt>
                        <dd class="font-medium tabular-nums">@money($owed) <a href="#owed" class="link no-print ml-1 text-sm font-normal">See who</a></dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">Garage owes suppliers</dt>
                        <dd class="font-medium tabular-nums">@money($summary['payables'])</dd>
                    </div>
                </dl>
            </section>

            {{-- Sales --}}
            <section class="sheet jump-target" id="sales">
                <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5">
                    <h2 class="text-xl">Sales</h2>
                    <p class="text-sm text-ink-soft">By {{ $period->chartsByMonth() ? 'month' : 'day' }}, before {{ strtolower(config('garage.tax_label')) }}</p>
                </div>

                @if ($summary['invoices'] > 0)
                    <x-bar-chart :series="$series" :label="'Sales for each '.($period->chartsByMonth() ? 'month' : 'day').' from '.$period->label()" class="px-5 pt-4 pb-2" />

                    <details class="px-5 pb-4 text-[0.9375rem]">
                        <summary class="link cursor-pointer">Show the figures as a table</summary>
                        <table class="list mt-2 max-w-md">
                            <thead>
                                <tr>
                                    <th>{{ $period->chartsByMonth() ? 'Month' : 'Day' }}</th>
                                    <th class="amount">Sales</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($series as $point)
                                    <tr>
                                        <td>{{ $point['label'] }}</td>
                                        <td class="amount">@money($point['amount'])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>

                    <div class="grid gap-x-10 gap-y-6 border-t border-line p-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                        <div>
                            <h3 class="font-medium">Where sales came from</h3>

                            @if ($mixTotal > 0)
                                {{-- Two segments with a surface gap; each is named and valued beside its swatch, so colour is never the only cue. --}}
                                <div class="mt-3 flex h-3 gap-0.5 overflow-hidden rounded-full" role="img"
                                     aria-label="Labour {{ round($mix['labour'] / $mixTotal * 100) }} percent, parts {{ round($mix['parts'] / $mixTotal * 100) }} percent">
                                    <span style="width: {{ $mix['labour'] / $mixTotal * 100 }}%; background: #2a6fbb;"></span>
                                    <span style="width: {{ $mix['parts'] / $mixTotal * 100 }}%; background: #d0711a;"></span>
                                </div>
                                <dl class="mt-3 grid grid-cols-[auto_minmax(0,1fr)_auto] items-baseline gap-x-2.5 gap-y-1.5 text-[0.9375rem]">
                                    <span class="size-2.5 rounded-sm" style="background: #2a6fbb;" aria-hidden="true"></span>
                                    <dt>Labour</dt>
                                    <dd class="amount">@money($mix['labour']) <span class="text-ink-soft">{{ round($mix['labour'] / $mixTotal * 100) }}%</span></dd>
                                    <span class="size-2.5 rounded-sm" style="background: #d0711a;" aria-hidden="true"></span>
                                    <dt>Parts</dt>
                                    <dd class="amount">@money($mix['parts']) <span class="text-ink-soft">{{ round($mix['parts'] / $mixTotal * 100) }}%</span></dd>
                                </dl>
                                <p class="mt-2 text-sm text-ink-soft">Before discounts.</p>
                            @endif

                            <h3 class="mt-6 font-medium">How customers paid</h3>
                            <dl class="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 text-[0.9375rem]">
                                @forelse ($takings as $method => $amount)
                                    <dt class="text-ink-soft">{{ App\Enums\PaymentMethod::from($method)->label() }}</dt>
                                    <dd class="amount">@money($amount)</dd>
                                @empty
                                    <dt class="text-ink-soft">No payments in this period.</dt>
                                @endforelse
                            </dl>
                        </div>

                        <div class="min-w-0">
                            <h3 class="font-medium">Best sellers</h3>
                            <table class="list mt-2 -mx-4 w-[calc(100%+2rem)]">
                                <thead>
                                    <tr>
                                        <th>Service or part</th>
                                        <th class="amount">Sold</th>
                                        <th class="amount">Sales</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($bestSellers as $seller)
                                        <tr>
                                            <td>
                                                {{ $seller->description }}
                                                <div class="meter mt-1.5"><span style="width: {{ max(2, $seller->total / max(1, $bestSellers->first()->total) * 100) }}%"></span></div>
                                            </td>
                                            <td class="amount">{{ $seller->quantity + 0 }}</td>
                                            <td class="amount">@money((int) $seller->total)</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <p class="px-5 py-6 text-ink-soft">No invoices were issued in this period.</p>
                @endif
            </section>

            {{-- Profit by job --}}
            <section class="sheet jump-target overflow-x-auto" id="jobs">
                <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5">
                    <h2 class="text-xl">Profit by job</h2>
                    <p class="text-sm text-ink-soft">Sales less the cost of stock parts used</p>
                </div>
                @if ($jobs->isEmpty())
                    <p class="p-5 text-ink-soft">Nothing was invoiced in this period.</p>
                @else
                    <table class="list mt-3 border-t border-line">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Customer</th>
                                <th>Vehicle</th>
                                <th class="amount">Sales</th>
                                <th class="amount">Parts cost</th>
                                <th class="amount">Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($jobs as $invoice)
                                @php
                                    $net = $invoice->net();
                                    $profit = $net - (int) $invoice->parts_cost;
                                @endphp
                                <tr>
                                    <td class="whitespace-nowrap">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="link">{{ $invoice->number }}</a>
                                        <span class="block text-sm text-ink-soft">{{ $invoice->issued_at->format('j M') }}</span>
                                    </td>
                                    <td>{{ $invoice->customer->name }}</td>
                                    <td><x-plate :registration="$invoice->jobCard->vehicle->registration" /></td>
                                    <td class="amount">@money($net)</td>
                                    <td class="amount">@money((int) $invoice->parts_cost)</td>
                                    <td class="amount">
                                        {{ $signed($profit) }}
                                        @if ($net > 0)
                                            <span class="block text-sm text-ink-soft">{{ round($profit / $net * 100) }}%</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="px-4 py-3 text-right font-medium">Total</td>
                                <td class="amount px-4 py-3 font-medium">@money($jobs->sum(fn ($invoice) => $invoice->net()))</td>
                                <td class="amount px-4 py-3 font-medium">@money($summary['cost'])</td>
                                <td class="amount px-4 py-3 font-medium">
                                    {{ $signed($jobs->sum(fn ($invoice) => $invoice->net()) - $summary['cost']) }}
                                    @if ($summary['margin'] !== null)
                                        <span class="block text-sm font-normal text-ink-soft">{{ $summary['margin'] }}% of sales</span>
                                    @endif
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                @endif
            </section>

            {{-- Profit by service --}}
            <section class="sheet jump-target overflow-x-auto" id="services">
                <div class="px-5 pt-5">
                    <h2 class="text-xl">Profit by service</h2>
                    <p class="mt-1 max-w-[70ch] text-[0.9375rem] text-ink-soft">What each service on the price list brought in, with the parts sold alongside it.</p>
                </div>

                @if ($serviceProfit->isEmpty())
                    <p class="px-5 pt-3 pb-5 text-ink-soft">Nothing was invoiced in this period.</p>
                @else
                    <table class="list mt-3">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th class="amount">Invoices</th>
                                <th class="amount">Hours billed</th>
                                <th class="amount">Labour</th>
                                <th class="amount">Parts sold</th>
                                <th class="amount">Parts cost</th>
                                <th class="amount">Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($serviceProfit as $row)
                                <tr @class(['text-ink-soft' => ! $row['listed']])>
                                    <td>{{ $row['name'] }}</td>
                                    <td class="amount">{{ $row['jobs'] }}</td>
                                    <td class="amount">{{ $row['hours'] > 0 ? $row['hours'] + 0 : '' }}</td>
                                    <td class="amount">@money($row['labour'])</td>
                                    <td class="amount">@if ($row['parts'] > 0) @money($row['parts']) @endif</td>
                                    <td class="amount">@if ($row['cost'] > 0) @money($row['cost']) @endif</td>
                                    <td class="amount font-medium">
                                        {{ $signed($row['profit']) }}
                                        @if ($row['margin'] !== null)
                                            <span class="block text-sm font-normal text-ink-soft">{{ $row['margin'] }}% of the price</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">
                        Price less parts cost. Technician time, discounts and credit notes are not taken off.
                    </p>
                @endif
            </section>

            {{-- Workshop --}}
            <section class="sheet jump-target" id="workshop">
                <h2 class="px-5 pt-5 text-xl">Workshop</h2>

                <dl class="grid gap-x-8 gap-y-3 px-5 pt-3 pb-4 text-[0.9375rem] sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <dt class="text-ink-soft">Vehicles handed back</dt>
                        <dd class="font-display text-2xl font-semibold tabular-nums">{{ $workshop['delivered'] }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">Average time in the workshop</dt>
                        <dd class="font-display text-2xl font-semibold tabular-nums">{{ $workshop['days'] !== null ? $workshop['days'].' '.Str::plural('day', $workshop['days']) : 'No data' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">In the workshop now</dt>
                        <dd class="font-display text-2xl font-semibold tabular-nums">
                            {{ $workshop['open'] }}
                            @if ($workshop['late'] > 0)
                                <span class="ml-1 rounded bg-hivis px-1.5 align-middle font-sans text-sm font-medium">{{ $workshop['late'] }} past the promised time</span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-ink-soft">Warranty returns</dt>
                        <dd class="font-display text-2xl font-semibold tabular-nums">{{ $summary['warranty_returns'] }}</dd>
                    </div>
                </dl>

                @if ($technicians->isEmpty())
                    <p class="border-t border-line p-5 text-ink-soft">No technician had work in this period.</p>
                @else
                    <div class="overflow-x-auto border-t border-line">
                        <table class="list">
                            <thead>
                                <tr>
                                    <th>Technician</th>
                                    <th class="amount">Jobs delivered</th>
                                    <th class="amount">Labour billed</th>
                                    <th class="amount">Hours worked</th>
                                    <th class="amount">Hours billed</th>
                                    <th class="amount">On the bench now</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($technicians as $row)
                                    <tr>
                                        <td>{{ $row['name'] }}</td>
                                        <td class="amount">{{ $row['delivered'] }}</td>
                                        <td class="amount">@money($row['labour'])</td>
                                        <td class="amount">{{ $row['worked'] > 0 ? round($row['worked'] / 60, 1) : '' }}</td>
                                        <td class="amount">
                                            {{ $row['billed'] > 0 ? $row['billed'] + 0 : '' }}
                                            @if ($row['worked'] > 0 && $row['billed'] > 0)
                                                <span class="block text-sm text-ink-soft">{{ round($row['billed'] / ($row['worked'] / 60) * 100) }}% of time worked</span>
                                            @endif
                                        </td>
                                        <td class="amount">{{ $row['open'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-line px-5 py-3 text-sm text-ink-soft">
                        Hours billed are the labour hours on invoices for each technician's jobs. Over 100% means jobs took less time than they were sold as.
                    </p>
                @endif
            </section>

            {{-- Turnaround --}}
            <section class="sheet jump-target" id="turnaround">
                <div class="px-5 pt-5">
                    <h2 class="text-xl">Turnaround</h2>
                    <p class="mt-1 max-w-[70ch] text-[0.9375rem] text-ink-soft">How long the vehicles handed back in this period took, and where the time went.</p>
                </div>

                @if ($turnaround['jobs'] === 0)
                    <p class="px-5 pt-3 pb-5 text-ink-soft">No vehicles were handed back in this period.</p>
                @else
                    <dl class="grid gap-x-8 gap-y-3 px-5 pt-4 pb-5 text-[0.9375rem] sm:grid-cols-2 xl:grid-cols-4">
                        <div>
                            <dt class="text-ink-soft">Check-in to ready</dt>
                            <dd class="font-display text-2xl font-semibold tabular-nums">{{ Turnaround::span($turnaround['toReady']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-soft">Ready to collected</dt>
                            <dd class="font-display text-2xl font-semibold tabular-nums">{{ Turnaround::span($turnaround['collection']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-ink-soft">Ready by the promised time</dt>
                            <dd class="font-display text-2xl font-semibold tabular-nums">
                                @if ($turnaround['promised'] > 0)
                                    {{ round($turnaround['onTime'] / $turnaround['promised'] * 100) }}%
                                    <span class="block font-sans text-sm font-normal text-ink-soft">{{ $turnaround['onTime'] }} of {{ $turnaround['promised'] }} {{ Str::plural('job', $turnaround['promised']) }} with a promised time</span>
                                @else
                                    No data
                                    <span class="block font-sans text-sm font-normal text-ink-soft">No job had a promised time</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-ink-soft">Vehicles counted</dt>
                            <dd class="font-display text-2xl font-semibold tabular-nums">{{ $turnaround['jobs'] }}</dd>
                        </div>
                    </dl>

                    @if ($turnaround['stages']->isNotEmpty())
                        <div class="border-t border-line px-5 py-5">
                            <h3 class="font-medium">Average time in each stage</h3>
                            <ul class="mt-3 max-w-2xl space-y-2.5 text-[0.9375rem]">
                                @foreach ($turnaround['stages'] as $stage)
                                    <li>
                                        <span class="flex items-baseline justify-between gap-3">
                                            <span>{{ $stage['status']->label() }}</span>
                                            <span class="tabular-nums">{{ Turnaround::span($stage['hours']) }} <span class="text-ink-soft">({{ $stage['share'] }}%)</span></span>
                                        </span>
                                        <span class="meter mt-1 block" aria-hidden="true"><span style="width: {{ $stage['share'] }}%"></span></span>
                                    </li>
                                @endforeach
                            </ul>
                            <p class="mt-3 max-w-[70ch] text-sm text-ink-soft">Clock time, nights and closed days included.</p>
                        </div>
                    @endif

                    <div class="overflow-x-auto border-t border-line">
                        <h3 class="px-5 pt-4 font-medium">Slowest jobs</h3>
                        <table class="list mt-2">
                            <thead>
                                <tr>
                                    <th>Job</th>
                                    <th>Vehicle</th>
                                    <th>Technician</th>
                                    <th class="amount">Check-in to ready</th>
                                    <th>Longest stage</th>
                                    <th>Against the promise</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($turnaround['slowest'] as $row)
                                    <tr>
                                        <td><a href="{{ route('job-cards.show', $row['job']) }}" class="link">{{ $row['job']->number }}</a></td>
                                        <td>{{ $row['job']->vehicle->title }}</td>
                                        <td>{{ $row['job']->technician?->name }}</td>
                                        <td class="amount">{{ Turnaround::span($row['toReady']) }}</td>
                                        <td>
                                            @if ($row['longest'])
                                                {{ $row['longest']->label() }}, {{ Turnaround::span($row['longestHours']) }}
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap">
                                            @if ($row['late'] === null)
                                                <span class="text-ink-soft">No time promised</span>
                                            @elseif ($row['late'] > 0)
                                                <span class="rounded bg-hivis px-1.5 font-medium">{{ Turnaround::span($row['late']) }} late</span>
                                            @else
                                                On time
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($turnaround['technicians']->isNotEmpty())
                        <div class="overflow-x-auto border-t border-line">
                            <h3 class="px-5 pt-4 font-medium">By technician</h3>
                            <table class="list mt-2">
                                <thead>
                                    <tr>
                                        <th>Technician</th>
                                        <th class="amount">Jobs</th>
                                        <th class="amount">Average check-in to ready</th>
                                        <th class="amount">Ready on time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($turnaround['technicians'] as $row)
                                        <tr>
                                            <td>{{ $row['name'] }}</td>
                                            <td class="amount">{{ $row['jobs'] }}</td>
                                            <td class="amount">{{ Turnaround::span($row['hours']) }}</td>
                                            <td class="amount">{{ $row['onTime'] !== null ? $row['onTime'].'%' : '' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif
            </section>

            {{-- Money owed --}}
            <section class="sheet jump-target" id="owed">
                <div class="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5">
                    <h2 class="text-xl">Money owed to the garage</h2>
                    <p class="text-sm text-ink-soft">As of today, whatever period is chosen</p>
                </div>

                @if ($unpaid->isEmpty())
                    <p class="p-5 text-ink-soft">Every invoice is paid.</p>
                @else
                    <dl class="grid gap-x-8 gap-y-4 px-5 pt-4 pb-5 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($ageing as $bucket => $amount)
                            <div>
                                <dt class="text-sm text-ink-soft">{{ $bucket }}</dt>
                                <dd class="font-medium tabular-nums">@money($amount)</dd>
                                <dd class="meter mt-1.5"><span style="width: {{ $owed > 0 ? $amount / $owed * 100 : 0 }}%"></span></dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="overflow-x-auto border-t border-line">
                        <table class="list">
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Customer</th>
                                    <th>Due</th>
                                    <th class="amount">Age</th>
                                    <th class="amount">Owed</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($unpaid as $invoice)
                                    @php
                                        $age = (int) $invoice->issued_at->diffInDays(now());
                                    @endphp
                                    <tr>
                                        <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $invoice) }}" class="link">{{ $invoice->number }}</a></td>
                                        <td>
                                            <a href="{{ route($invoice->customer->is_insurer ? 'insurers.show' : 'customers.show', $invoice->customer) }}" class="link">{{ $invoice->customer->name }}</a>
                                            <span class="block text-sm text-ink-soft">{{ $invoice->customer->phone }}</span>
                                        </td>
                                        <td class="whitespace-nowrap">{{ $invoice->due_on?->format('j M Y') }}</td>
                                        <td class="amount">
                                            @if ($invoice->isOverdue())
                                                <span class="rounded bg-hivis px-1.5 font-medium">{{ $age }} days, overdue</span>
                                            @else
                                                {{ $age }} {{ Str::plural('day', $age) }}
                                            @endif
                                        </td>
                                        <td class="amount">@money($invoice->balance())</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="px-4 py-3 text-right font-medium">Total owed</td>
                                    <td class="amount px-4 py-3 font-medium">@money($owed)</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Costs and tax --}}
            <section class="sheet jump-target" id="costs">
                <h2 class="px-5 pt-5 text-xl">Costs and {{ strtolower(config('garage.tax_label')) }}</h2>

                <div class="grid gap-x-10 gap-y-6 p-5 xl:grid-cols-2">
                    <div>
                        <h3 class="font-medium">Where the money went</h3>
                        <dl class="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 text-[0.9375rem]">
                            <dt class="text-ink-soft">Stock parts used on jobs</dt>
                            <dd class="amount">@money($summary['cost'])</dd>
                            @foreach ($expensesByCategory as $category => $amount)
                                <dt class="text-ink-soft">{{ App\Enums\ExpenseCategory::from($category)->label() }}</dt>
                                <dd class="amount">@money($amount)</dd>
                            @endforeach
                            <dt class="border-t border-line pt-2 font-medium">Total costs</dt>
                            <dd class="amount border-t border-line pt-2 font-medium">@money($summary['cost'] + $summary['expenses'])</dd>
                            <dt class="font-medium">Sales</dt>
                            <dd class="amount font-medium">@money($summary['sales'])</dd>
                            <dt class="font-medium">Left over</dt>
                            <dd class="amount font-medium">{{ $signed($summary['bottom_line']) }}</dd>
                        </dl>
                        <p class="mt-3 text-sm text-ink-soft">
                            Only as complete as the expenses entered.
                            <a href="{{ route('expenses.index') }}" class="link no-print">Record an expense</a>
                        </p>
                    </div>

                    <div>
                        <h3 class="font-medium">{{ config('garage.tax_label') }} for this period</h3>
                        @if ($summary['tax'] > 0 || config('garage.tax_rate') > 0)
                            <dl class="mt-2 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 text-[0.9375rem]">
                                <dt class="text-ink-soft">Taxable sales</dt>
                                <dd class="amount">@money($summary['taxable'])</dd>
                                <dt class="text-ink-soft">Sales with no tax</dt>
                                <dd class="amount">@money($summary['exempt'])</dd>
                                <dt class="border-t border-line pt-2 font-medium">{{ config('garage.tax_label') }} charged</dt>
                                <dd class="amount border-t border-line pt-2 font-medium">@money($summary['tax'])</dd>
                            </dl>
                            <p class="mt-3 text-sm text-ink-soft">
                                By invoice date. It is not counted as sales or profit above.
                                <a href="{{ route('reports.tax', $range) }}" class="link no-print">Open the full {{ strtolower(config('garage.tax_label')) }} report</a>
                            </p>
                        @else
                            <p class="mt-2 text-[0.9375rem] text-ink-soft">
                                The garage is not set up to charge tax.
                                <a href="{{ route('settings.edit') }}#tax" class="link no-print">Change this in Settings</a>
                            </p>
                        @endif
                    </div>
                </div>

                @if ($contracts['sold'] > 0)
                    <div class="border-t border-line p-5">
                        <h3 class="font-medium">Maintenance contracts sold</h3>
                        <dl class="mt-2 grid max-w-md grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 text-[0.9375rem]">
                            <dt class="text-ink-soft">{{ $contracts['sold'] }} {{ Str::plural('contract', $contracts['sold']) }}, before {{ strtolower(config('garage.tax_label')) }}</dt>
                            <dd class="amount">@money($contracts['price'])</dd>
                            @if ($contracts['tax'] > 0)
                                <dt class="text-ink-soft">{{ config('garage.tax_label') }} on contracts</dt>
                                <dd class="amount">@money($contracts['tax'])</dd>
                            @endif
                            <dt class="text-ink-soft">Paid so far</dt>
                            <dd class="amount">@money($contracts['paid'])</dd>
                        </dl>
                        <p class="mt-3 max-w-[70ch] text-sm text-ink-soft">
                            Contracts are not invoiced, so these are on top of the sales and {{ strtolower(config('garage.tax_label')) }} figures above.
                        </p>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-layout.app>
