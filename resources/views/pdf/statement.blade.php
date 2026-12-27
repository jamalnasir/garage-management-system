@php
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement</title>
    @include('pdf._styles')
</head>
<body>
    @include('pdf._header', ['kind' => 'Statement', 'reference' => $statement->customer->name, 'date' => now()])

    <div class="label">Account of</div>
    <div><strong>{{ $statement->customer->name }}</strong></div>
    <div>{{ $statement->customer->phone }}</div>
    @if ($statement->customer->address)
        <div>{{ $statement->customer->address }}</div>
    @endif

    <table class="lines" style="margin-top: 8mm;">
        <thead>
            <tr>
                <th>Invoice</th>
                <th>Date</th>
                <th>Due</th>
                <th>Vehicle</th>
                <th class="right">Invoiced</th>
                <th class="right">Paid or credited</th>
                <th class="right">Owed</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($statement->invoices as $invoice)
                <tr>
                    <td>{{ $invoice->number }}</td>
                    <td>{{ $invoice->issued_at->format('j M Y') }}</td>
                    <td>{{ $invoice->due_on?->format('j M Y') }}{{ $invoice->isOverdue() ? ' (overdue)' : '' }}</td>
                    <td>{{ $invoice->jobCard->vehicle->registration }}</td>
                    <td class="right">{{ Money::format($invoice->total) }}</td>
                    <td class="right">{{ Money::format($invoice->amountPaid() + $invoice->amountCredited()) }}</td>
                    <td class="right">{{ Money::format($invoice->balance()) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted">Nothing is owed.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        @if ($statement->overdue() > 0)
            <tr>
                <td class="muted">Of which overdue</td>
                <td class="right">{{ Money::format($statement->overdue()) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total owed</td>
            <td class="right">{{ Money::format($statement->total()) }}</td>
        </tr>
    </table>
</body>
</html>
