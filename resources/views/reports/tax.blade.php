@php
    use App\Support\Money;

    $period = $report->period;
    $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()];
    $label = config('garage.tax_label');
    $toPay = $report->toPay();
    $sales = $report->sales();
    $months = $report->months();
    $signed = fn (int $amount) => ($amount < 0 ? '−' : '').Money::format(abs($amount));
@endphp

<x-layout.app :title="$label.' report'">
    <x-slot:back>
        <a href="{{ route('reports', $range) }}" class="link">Reports</a>
    </x-slot:back>

    <x-slot:heading>
        {{ $label }} report
        <span class="mt-1 block font-sans text-base font-normal text-ink-soft">{{ $period->label() }}</span>
    </x-slot:heading>

    <x-slot:actions>
        <a href="{{ route('reports.export', ['dataset' => 'tax', ...$range]) }}" class="btn btn-plain no-print">Download as CSV</a>
        <button type="button" class="btn btn-plain no-print" onclick="window.print()">Print</button>
    </x-slot:actions>

    <x-period-picker :period="$period" route="reports.tax" class="mb-5" />

    <div class="space-y-5">
        <section class="sheet p-5">
            <dl class="grid gap-x-8 gap-y-4 text-[0.9375rem] sm:grid-cols-3">
                <div>
                    <dt class="text-ink-soft">{{ $label }} charged to customers</dt>
                    <dd class="font-display text-2xl font-semibold tabular-nums">{{ $signed($report->taxCharged()) }}</dd>
                    <dd class="text-sm text-ink-soft">on {{ $signed($sales['taxed']) }} of sales; {{ $signed($sales['untaxed']) }} sold with none</dd>
                </div>
                <div>
                    <dt class="text-ink-soft">{{ $label }} paid on expenses</dt>
                    <dd class="font-display text-2xl font-semibold tabular-nums">@money($report->taxPaid())</dd>
                    <dd class="text-sm text-ink-soft">the amount entered as reclaimable on each expense</dd>
                </div>
                <div>
                    <dt class="text-ink-soft">{{ $toPay >= 0 ? 'To pay for the period' : 'To claim back for the period' }}</dt>
                    <dd class="font-display text-2xl font-semibold tabular-nums">@money(abs($toPay))</dd>
                </div>
            </dl>

            <p class="mt-4 max-w-[80ch] border-t border-line pt-4 text-sm text-ink-soft">
                Each document counts on its own date. {{ $label }} on supplier bills for stock is not recorded here, so add it from the bills before filing.
            </p>
        </section>

        @if ($months->count() > 1)
            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">Month by month</h2>
                <table class="list mt-3">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th class="amount">Charged</th>
                            <th class="amount">Paid on expenses</th>
                            <th class="amount">Difference</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($months as $month)
                            <tr>
                                <td>{{ $month['label'] }}</td>
                                <td class="amount">{{ $signed($month['charged']) }}</td>
                                <td class="amount">@money($month['paid'])</td>
                                <td class="amount font-medium">{{ $signed($month['charged'] - $month['paid']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @foreach (['charged' => 'Charged to customers', 'paid' => 'Paid on expenses'] as $side => $heading)
            <section class="sheet overflow-x-auto">
                <h2 class="px-5 pt-5 text-xl">{{ $heading }}</h2>

                @if ($report->{$side}->isEmpty())
                    <p class="px-5 pt-2 pb-5 text-ink-soft">{{ $side === 'charged' ? 'Nothing was invoiced in this period.' : 'No expense in this period has '.strtolower($label).' entered on it.' }}</p>
                @else
                    <table class="list mt-3">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Document</th>
                                <th>{{ $side === 'charged' ? 'Customer' : 'Paid to' }}</th>
                                <th class="amount">Before {{ strtolower($label) }}</th>
                                <th class="amount">{{ $label }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report->{$side} as $line)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $line['date']->format('j M Y') }}</td>
                                    <td class="whitespace-nowrap"><a href="{{ $line['url'] }}" class="link">{{ trim($line['kind'].' '.$line['number']) }}</a></td>
                                    <td>{{ $line['party'] }}</td>
                                    <td class="amount">{{ $signed($line['net']) }}</td>
                                    <td class="amount">{{ $signed($line['tax']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="font-medium">Total</td>
                                <td class="amount font-medium">{{ $signed((int) $report->{$side}->sum('net')) }}</td>
                                <td class="amount font-medium">{{ $signed((int) $report->{$side}->sum('tax')) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                @endif
            </section>
        @endforeach
    </div>
</x-layout.app>
