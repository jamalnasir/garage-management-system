<x-layout.app title="Invoices">
    <x-slot:actions>
        <div class="flex rounded-md border border-line bg-paper p-0.5 text-sm font-medium">
            <a href="{{ route('invoices.index') }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => ! $outstanding, 'text-ink-soft hover:text-ink' => $outstanding])>All</a>
            <a href="{{ route('invoices.index', ['outstanding' => 1]) }}" @class(['rounded px-3 py-1.5', 'bg-ink text-white' => $outstanding, 'text-ink-soft hover:text-ink' => ! $outstanding])>Money owed</a>
        </div>
    </x-slot:actions>

    <p class="mb-4 text-ink-soft">
        Customers owe <span class="font-medium text-ink">@money($owed)</span> in total.
    </p>

    <div class="sheet overflow-x-auto">
        @if ($invoices->isEmpty())
            <p class="p-6 text-ink-soft">
                @if ($outstanding)
                    Every invoice is paid.
                @else
                    No invoices yet. Create one from a job card once the customer has approved the work.
                @endif
            </p>
        @else
            <table class="list">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Issued</th>
                        <th class="amount">Total</th>
                        <th class="amount">Balance</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $invoice) }}" class="link">{{ $invoice->number }}</a></td>
                            <td>
                                {{ $invoice->customer->name }}
                                @if ($invoice->kind !== App\Models\Invoice::STANDARD)
                                    <span class="block text-sm text-ink-soft">{{ $invoice->isExcess() ? 'Policy excess' : 'Insurance claim' }}</span>
                                @endif
                            </td>
                            <td><x-plate :registration="$invoice->jobCard->vehicle->registration" /></td>
                            <td class="whitespace-nowrap text-ink-soft">{{ $invoice->issued_at->format('j M Y') }}</td>
                            <td class="amount">@money($invoice->total - $invoice->excess_deducted)</td>
                            <td class="amount">@money($invoice->balance())</td>
                            <td class="whitespace-nowrap">
                                @if ($invoice->isOverdue())
                                    <span class="rounded bg-hivis px-1.5 font-medium">Overdue since {{ $invoice->due_on->format('j M') }}</span>
                                @else
                                    {{ $invoice->paymentStatus() }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="mt-4">{{ $invoices->links() }}</div>
</x-layout.app>
