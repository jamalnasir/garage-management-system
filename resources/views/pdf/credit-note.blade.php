@php
    use App\Support\Money;

    $invoice = $creditNote->invoice;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $creditNote->number }}</title>
    @include('pdf._styles')
</head>
<body>
    @include('pdf._header', ['kind' => 'Credit note', 'reference' => $creditNote->number, 'date' => $creditNote->issued_at])

    <div class="label">Credited to</div>
    <div><strong>{{ $invoice->customer->name }}</strong></div>
    <div>{{ $invoice->customer->phone }}</div>
    @if ($invoice->customer->tax_number)
        <div class="muted">{{ $invoice->tax_label }} registration {{ $invoice->customer->tax_number }}</div>
    @endif

    <table class="lines" style="margin-top: 8mm;">
        <thead>
            <tr>
                <th>Reason</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    {{ $creditNote->reason }}
                    <div class="muted">
                        Against invoice {{ $invoice->number }} of {{ $invoice->issued_at->format('j F Y') }},
                        vehicle {{ $invoice->jobCard->vehicle->registration }}
                    </div>
                </td>
                <td class="right">{{ Money::format($creditNote->amount) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        @if ($creditNote->tax > 0)
            <tr>
                <td class="muted">Of which {{ $invoice->tax_label }} {{ $invoice->tax_rate + 0 }}%</td>
                <td class="right">{{ Money::format($creditNote->tax) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Credit</td>
            <td class="right">{{ Money::format($creditNote->amount) }}</td>
        </tr>
    </table>
</body>
</html>
